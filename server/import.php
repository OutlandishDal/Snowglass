<?php
// Admin: copy a rental's settings from the repo's customers/<TV id>/ folder (config.js and its pictures)
// into its account here, so a TV looks the same once it switches from the repo settings to this site.
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();
const SG_REPO_RAW = 'https://raw.githubusercontent.com/OutlandishDal/Snowglass/main/customers/';

/** Downloads one file from the repo. Throws with a short reason. */
function repo_get(string $url, int $max = 25 * 1024 * 1024): string {
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40, CURLOPT_USERAGENT => 'Snowglass import',
            CURLOPT_MAXFILESIZE => $max]);
        $body = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $err = curl_error($c);
        curl_close($c);
        if ($body === false) throw new RuntimeException("Could not download $url ($err)");
        if ($code !== 200) throw new RuntimeException("$url answered HTTP $code");
        return $body;
    }
    $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40, 'user_agent' => 'Snowglass import']]), 0, $max);
    if ($body === false) throw new RuntimeException("Could not download $url");
    return $body;
}

/** Reads the object literal in a config.js (window.SG_CUSTOMER = {...}): comments, unquoted keys, 'strings'. */
function js_object(string $js): array {
    $s = strpos($js, '{');
    if ($s === false) throw new RuntimeException('config.js has no settings object.');
    $out = ''; $n = strlen($js); $depth = 0;
    for ($i = $s; $i < $n; $i++) {
        $ch = $js[$i];
        if ($ch === '/' && ($js[$i + 1] ?? '') === '/') { while ($i < $n && $js[$i] !== "\n") $i++; $out .= "\n"; continue; }
        if ($ch === '/' && ($js[$i + 1] ?? '') === '*') { $e = strpos($js, '*/', $i + 2); $i = $e === false ? $n : $e + 1; continue; }
        if ($ch === '"' || $ch === "'") {
            $str = '';
            for ($i++; $i < $n && $js[$i] !== $ch; $i++) {
                if ($js[$i] === '\\') { $i++; $str .= $js[$i] === $ch ? $ch : '\\' . $js[$i]; } else $str .= $js[$i];
            }
            $out .= json_encode(stripcslashes($str), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            continue;
        }
        if (preg_match('/[A-Za-z_$]/', $ch)) {
            preg_match('/[A-Za-z_$][A-Za-z0-9_$]*/A', $js, $m, 0, $i);
            $w = $m[0]; $i += strlen($w) - 1;
            $out .= in_array($w, ['true', 'false', 'null'], true) ? $w : json_encode($w);
            continue;
        }
        $out .= $ch;
        if ($ch === '{' || $ch === '[') $depth++;
        if ($ch === '}' || $ch === ']') { $depth--; if ($depth === 0) break; }
    }
    $out = preg_replace('/,(\s*[}\]])/', '$1', $out);
    $v = json_decode($out, true);
    if (!is_array($v)) throw new RuntimeException('Could not read config.js (' . json_last_error_msg() . ').');
    return $v;
}

$done = []; $skipped = []; $err = '';
$owners = db()->query('SELECT id, slug, name FROM owners ORDER BY name')->fetchAll();
/**
 * Copies one rental's screen settings and pictures to another. Pictures are copied into the target's own
 * folder (files/<TV id>/), so the two rentals never share a file. Not copied: the name, TV id, TVs and the
 * booking calendar (iCal link, stays, checkout time, time zone, auto reset).
 */
function copy_owner(array $from, array $to): array {
    $skip = ['id', 'slug', 'name', 'created_at', 'updated_at', 'ical_url', 'ical_stays', 'ical_fetched', 'ical_error',
        'checkout_time', 'tz', 'auto_reset'];
    $dir = cfg('files_dir');
    if (!is_dir("$dir/{$to['slug']}")) mkdir("$dir/{$to['slug']}", 0755, true);
    $cp = function (?string $f) use ($from, $to, $dir): ?string {
        if (!$f || preg_match('~^https://~', $f)) return $f;
        if (!preg_match('/^[a-z]+-[0-9a-f]+\.(png|jpg)$/', $f)) return null;
        $src = "$dir/{$from['slug']}/$f";
        if (!is_file($src)) return null;
        $new = explode('-', $f)[0] . '-' . bin2hex(random_bytes(5)) . '.' . pathinfo($f, PATHINFO_EXTENSION);
        if (!copy($src, "$dir/{$to['slug']}/$new")) throw new RuntimeException("Could not copy $f");
        return $new;
    };
    $set = []; $done = [];
    foreach ($from as $col => $v) if (!in_array($col, $skip, true) && !is_int($col)) $set[$col] = $v;
    $set['logo'] = $cp($from['logo']); if ($set['logo']) $done[] = 'logo';
    $set['qr'] = $cp($from['qr']); if ($set['qr']) $done[] = 'QR code';
    $hl = [];
    foreach (hill_logos($from) as $id => $f) if ($n = $cp($f)) { $hl[$id] = $n; $done[] = SG_HILLS[$id] . ' logo'; }
    $set['hill_logos'] = json_encode($hl);
    $mp = [];
    foreach (owner_maps($from) as $id => $list) foreach ($list as $m) if ($n = $cp($m['file'])) {
        $mp[$id][] = ['file' => $n, 'label' => $m['label']]; $done[] = SG_HILLS[$id] . ' map: ' . $m['label'];
    }
    $set['maps'] = json_encode($mp);
    // the target's old pictures go
    foreach (['logo', 'qr'] as $col) remove_file($to, $to[$col]);
    foreach (hill_logos($to) as $f) remove_file($to, $f);
    foreach (owner_maps($to) as $list) foreach ($list as $m) remove_file($to, $m['file']);
    $set['updated_at'] = time();
    $cols = implode(', ', array_map(fn($k) => "$k = ?", array_keys($set)));
    db()->prepare("UPDATE owners SET $cols WHERE id = ?")->execute([...array_values($set), $to['id']]);
    db()->prepare('UPDATE tvs SET reload = reload + 1 WHERE owner_id = ?')->execute([$to['id']]);
    $done[] = 'layout, look, links, events and other settings';
    return $done;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'copy') {
    check_csrf();
    try {
        $from = owner((int)($_POST['from'] ?? 0)); $o = owner((int)($_POST['o'] ?? 0));
        if (!$from || !$o) throw new RuntimeException('Pick both rentals.');
        if ($from['id'] === $o['id']) throw new RuntimeException('Pick two different rentals.');
        $done = copy_owner($from, $o);
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        $o = owner((int)($_POST['o'] ?? 0));
        if (!$o) throw new RuntimeException('Pick a rental.');
        $base = SG_REPO_RAW . rawurlencode($o['slug']) . '/';
        $c = js_object(repo_get($base . 'config.js', 200000));
        $pic = function (string $f, string $prefix, int $w, int $h, bool $photo = false) use ($o, $base): string {
            if (!preg_match('/^[A-Za-z0-9._-]+\.(png|jpe?g|webp)$/i', $f)) throw new RuntimeException("Odd file name: $f");
            return save_image($o, repo_get($base . rawurlencode($f)), $prefix, $w, $h, $photo);
        };
        $set = [];
        $text = ['name' => 'name', 'link' => 'link', 'linkLabel' => 'link_label', 'qrLabel' => 'qr_label', 'hill' => 'hill'];
        foreach ($text as $k => $col) if (isset($c[$k]) && is_string($c[$k])) $set[$col] = $c[$k];
        if (isset($set['hill']) && !isset(SG_HILLS[$set['hill']])) unset($set['hill']);
        $ints = ['adEvery' => 'ad_every', 'camEvery' => 'cam_every', 'mapEvery' => 'map_every', 'mapSeconds' => 'map_seconds',
            'welcomeSeconds' => 'welcome_seconds', 'eventDays' => 'event_days', 'swapEvery' => 'swap_every'];
        foreach ($ints as $k => $col) if (isset($c[$k]) && is_numeric($c[$k])) $set[$col] = (int)$c[$k];
        $bools = ['tour' => 'tour', 'camsOnly' => 'cams_only', 'events' => 'events', 'eventScroll' => 'event_scroll', 'alerts' => 'alerts'];
        foreach ($bools as $k => $col) if (isset($c[$k])) $set[$col] = $c[$k] ? 1 : 0;
        if (isset($c['eventCount'])) $set['event_count'] = (int)$c['eventCount'] === 4 ? 4 : 2;
        if (isset($c['layout'])) $set['layout'] = in_array($c['layout'], ['live', 'retro', 'classic'], true) ? $c['layout'] : 'live';
        if (isset($c['look'])) $set['look'] = $c['look'] === 'frame' ? 'frame' : 'globe';
        if (isset($c['mapLogos'])) $set['map_logos'] = $c['mapLogos'] === 'both' ? 'both' : 'owner';
        if (array_key_exists('welcome', $c)) {
            if ($c['welcome'] === false) $set['welcome'] = 0;
            else { $set['welcome'] = 1; if (is_string($c['welcome'])) $set['welcome_text'] = $c['welcome']; }
        }
        if (isset($c['hills']) && is_array($c['hills']))
            $set['hills'] = json_encode(array_values(array_filter($c['hills'], fn($x) => is_string($x) && isset(SG_HILLS[$x]))));
        if (isset($c['eventSources']) && is_array($c['eventSources'])) $set['event_sources'] = json_encode($c['eventSources']);
        if (!empty($c['logo'])) { $set['logo'] = $pic($c['logo'], 'logo', 1600, 600); $done[] = 'logo'; }
        if (!empty($c['qr'])) { $set['qr'] = $pic($c['qr'], 'qr', 1200, 1200); $set['show_qr'] = 1; $done[] = 'QR code'; }
        elseif (array_key_exists('qr', $c)) $set['show_qr'] = 0;
        if (isset($c['hillLogos']) && is_array($c['hillLogos'])) {
            $hl = [];
            foreach ($c['hillLogos'] as $id => $f) if (isset(SG_HILLS[$id]) && is_string($f)) { $hl[$id] = $pic($f, 'hill', 1200, 400); $done[] = SG_HILLS[$id] . ' logo'; }
            $set['hill_logos'] = json_encode($hl);
        }
        if (isset($c['maps']) && is_array($c['maps'])) {
            $mp = [];
            foreach ($c['maps'] as $id => $list) {
                if (!isset(SG_HILLS[$id])) continue;
                foreach (is_array($list) ? $list : [$list] as $m) {
                    if (is_string($m)) $m = ['file' => $m];
                    if (!is_array($m) || empty($m['file'])) continue;
                    $f = (string)$m['file'];
                    $file = preg_match('~^https://~', $f) ? $f : $pic($f, 'map', 3840, 2160, true);
                    $mp[$id][] = ['file' => $file, 'label' => (string)($m['label'] ?? 'Trail map')];
                    $done[] = SG_HILLS[$id] . ' map: ' . ($m['label'] ?? 'Trail map');
                }
            }
            $set['maps'] = json_encode($mp);
        }
        $known = ['name', 'link', 'linkLabel', 'qrLabel', 'hill', 'hills', 'tour', 'logo', 'qr', 'welcome', 'welcomeSeconds',
            'hillLogos', 'adEvery', 'camEvery', 'maps', 'mapEvery', 'mapSeconds', 'mapLogos', 'look', 'events', 'eventCount',
            'eventScroll', 'eventDays', 'alerts', 'swapEvery', 'eventSources', 'layout', 'camsOnly'];
        $skipped = array_values(array_diff(array_keys($c), $known));
        // replace, then tidy up the pictures the account had before
        foreach (['logo', 'qr'] as $col) if (isset($set[$col]) && $o[$col] && $o[$col] !== $set[$col]) remove_file($o, $o[$col]);
        if (isset($set['hill_logos'])) foreach (hill_logos($o) as $f) remove_file($o, $f);
        if (isset($set['maps'])) foreach (owner_maps($o) as $list) foreach ($list as $m) remove_file($o, $m['file']);
        $set['updated_at'] = time();
        $cols = implode(', ', array_map(fn($k) => "$k = ?", array_keys($set)));
        db()->prepare("UPDATE owners SET $cols WHERE id = ?")->execute([...array_values($set), $o['id']]);
        db()->prepare('UPDATE tvs SET reload = reload + 1 WHERE owner_id = ?')->execute([$o['id']]);
        $done[] = 'other settings';
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}
page_head('Import and copy', $u);
?>
<section class="card narrow">
  <h1>Import settings from the repo</h1>
  <p class="muted">Copies a rental's <code>customers/&lt;TV id&gt;/config.js</code> and its pictures (logo, QR code, hill logos,
    maps) from GitHub into its account here, replacing what the account has. Its TVs reload with the new settings.</p>
  <?php if ($err) echo '<p class="flash err">', h($err), '</p>'; ?>
  <?php if ($done): ?><p class="flash">Done: <?= h(implode(', ', $done)) ?>.<?php if ($skipped) echo ' Not on this site yet: ', h(implode(', ', $skipped)), '.'; ?>
    <a href="index.php?o=<?= (int)$o['id'] ?>">Open the rental</a></p><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Rental<select name="o"><?php foreach ($owners as $x): ?><option value="<?= (int)$x['id'] ?>"><?= h($x['name']) ?> (<?= h($x['slug']) ?>)</option><?php endforeach; ?></select></label>
    <button>Import</button>
  </form>
</section>
<section class="card narrow">
  <h2>Copy from another rental</h2>
  <p class="muted">Gives a rental its own copy of another rental's screen: layout, look, logo, QR code, booking link, hill logos,
    maps, events and timings. The pictures are copied into its own folder, so later changes to one don't touch the other.
    Its name, TVs and booking calendar stay as they are.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="copy">
    <div class="row">
    <label>Copy from<select name="from"><?php foreach ($owners as $x): ?><option value="<?= (int)$x['id'] ?>"><?= h($x['name']) ?> (<?= h($x['slug']) ?>)</option><?php endforeach; ?></select></label>
    <label>To<select name="o"><?php foreach ($owners as $i => $x): ?><option value="<?= (int)$x['id'] ?>" <?= $i === 1 ? 'selected' : '' ?>><?= h($x['name']) ?> (<?= h($x['slug']) ?>)</option><?php endforeach; ?></select></label>
    </div>
    <button>Copy</button>
  </form>
</section>
<?php page_foot();
