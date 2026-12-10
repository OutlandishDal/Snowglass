<?php
// Booking calendar (Airbnb / VRBO / Booking.com iCal export): find the checkouts, so a TV can be put
// back to normal (Snowglass on, owner's settings, guest pause cleared) after each stay.
// Only the stay dates are kept: guest names in the feed (VRBO puts them in SUMMARY) are never stored.
declare(strict_types=1);

/** Downloads an iCal feed. Throws with a short reason. */
function ical_fetch(string $url): string {
    $p = parse_url($url);
    if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) throw new RuntimeException('The calendar link must start with https://');
    // don't let the server be pointed at private addresses
    $ips = @gethostbynamel($p['host']) ?: [];
    if (!$ips) throw new RuntimeException('Could not find ' . $p['host']);
    foreach ($ips as $ip)
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
            throw new RuntimeException('That calendar address is not allowed.');
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => 'Snowglass calendar sync',
            CURLOPT_MAXFILESIZE => 2 * 1024 * 1024]);
        $body = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $err = curl_error($c);
        curl_close($c);
        if ($body === false) throw new RuntimeException('Could not download the calendar (' . $err . ')');
        if ($code !== 200) throw new RuntimeException('The calendar site answered HTTP ' . $code);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 12, 'user_agent' => 'Snowglass calendar sync', 'follow_location' => 1]]);
        $body = @file_get_contents($url, false, $ctx, 0, 2 * 1024 * 1024);
        if ($body === false) throw new RuntimeException('Could not download the calendar.');
    }
    if (strpos($body, 'BEGIN:VCALENDAR') === false) throw new RuntimeException('That link is not an iCal calendar (.ics).');
    return $body;
}

/**
 * Stays in an iCal feed as [['in' => 'YYYY-MM-DD', 'out' => 'YYYY-MM-DD'], ...], sorted.
 * Airbnb and VRBO give all-day events: DTEND is the checkout day.
 */
function ical_stays(string $ics, string $tz): array {
    $ics = preg_replace("/\r?\n[ \t]/", '', $ics); // unfold long lines
    $zone = new DateTimeZone($tz);
    $stays = [];
    foreach (preg_split('/BEGIN:VEVENT/', $ics) as $k => $ev) {
        if ($k === 0) continue;
        $ev = explode('END:VEVENT', $ev)[0];
        $in = ical_date($ev, 'DTSTART', $zone);
        $out = ical_date($ev, 'DTEND', $zone);
        if (!$in) continue;
        if (!$out || $out <= $in) $out = $in;
        if (preg_match('/^STATUS:CANCELLED/mi', $ev)) continue;
        $stays[] = ['in' => $in, 'out' => $out];
    }
    usort($stays, fn($a, $b) => strcmp($a['in'], $b['in']));
    return $stays;
}
function ical_date(string $ev, string $prop, DateTimeZone $zone): ?string {
    if (!preg_match('/^' . $prop . '([^:\r\n]*):([0-9]{8})(T([0-9]{6})(Z?))?/mi', $ev, $m)) return null;
    if (empty($m[3])) return substr($m[2], 0, 4) . '-' . substr($m[2], 4, 2) . '-' . substr($m[2], 6, 2);
    $src = !empty($m[5]) ? new DateTimeZone('UTC') : $zone;
    if (empty($m[5]) && preg_match('/TZID=([^;:]+)/i', $m[1], $t)) { try { $src = new DateTimeZone($t[1]); } catch (Exception $e) { } }
    $d = DateTime::createFromFormat('YmdHis', $m[2] . $m[4], $src);
    return $d ? $d->setTimezone($zone)->format('Y-m-d') : null;
}

/** Unix time of the checkout on a day ('YYYY-MM-DD') at the owner's checkout time. */
function checkout_at(string $day, string $time, string $tz): int {
    if (!preg_match('/^\d{1,2}:\d{2}$/', $time)) $time = '11:00';
    return (new DateTime("$day $time", new DateTimeZone($tz)))->getTimestamp();
}

/**
 * From the stays: the latest checkout at or before $now, the next checkout after $now, and the stay
 * going on now (if any). Back-to-back stays still count: the TV resets between guests.
 */
function calendar_state(array $stays, string $time, string $tz, int $now): array {
    $last = null; $next = null; $current = null;
    foreach ($stays as $s) {
        $out = checkout_at($s['out'], $time, $tz);
        if ($out <= $now) { if ($last === null || $out > $last) $last = $out; }
        elseif ($next === null || $out < $next) $next = $out;
        $inAt = checkout_at($s['in'], '15:00', $tz); // typical check-in; only used to say "guests in now"
        if ($inAt <= $now && $now < $out) $current = $s;
    }
    return ['last' => $last, 'next' => $next, 'current' => $current];
}

/** Refreshes the owner's calendar if it is older than $maxAge seconds. Returns the owner row (updated). */
function calendar_refresh(array $o, int $maxAge = 1800, bool $force = false): array {
    if (empty($o['ical_url'])) return $o;
    if (!$force && $o['ical_fetched'] && time() - (int)$o['ical_fetched'] < $maxAge) return $o;
    $err = '';
    $stays = json_decode($o['ical_stays'] ?: '[]', true) ?: [];
    try {
        $stays = ical_stays(ical_fetch($o['ical_url']), $o['tz']);
        // keep it small: stays that ended in the last 30 days and the next year
        $from = date('Y-m-d', time() - 30 * 86400); $to = date('Y-m-d', time() + 400 * 86400);
        $stays = array_values(array_filter($stays, fn($s) => $s['out'] >= $from && $s['in'] <= $to));
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
    db()->prepare('UPDATE owners SET ical_stays = ?, ical_fetched = ?, ical_error = ? WHERE id = ?')
        ->execute([json_encode($stays), time(), $err, $o['id']]);
    $o['ical_stays'] = json_encode($stays); $o['ical_fetched'] = time(); $o['ical_error'] = $err;
    return $o;
}

function owner_calendar(array $o, ?int $now = null): array {
    $stays = json_decode($o['ical_stays'] ?: '[]', true) ?: [];
    return calendar_state($stays, $o['checkout_time'] ?: '11:00', $o['tz'] ?: 'America/Vancouver', $now ?? time());
}
