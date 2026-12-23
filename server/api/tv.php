<?php
// The Snowglass TV app checks in here every 10 minutes:
//   GET api/tv.php?id=<the app's own random id>&code=<pairing code it shows>&v=<app version>
//   (&guest=<unix time> while a guest has paused Snowglass on the TV until then, 0 when not)
// Answers {"paired":false,"code":...} until an owner adds the TV with that code, then the TV's settings:
//   {"paired":true,"mode":"wake|boot|off","enabled":true,"url":"https://...","reload":3,"reset":1,
//    "pauseUntil":1765000000,"name":"...","cfg":"..."}
// reset: when it changes, the TV goes back to normal (Snowglass on, guest pause cleared, owner's mode,
// page reloaded with fresh settings). It changes when the owner presses Reset, and at each checkout in
// the owner's booking calendar. pauseUntil: how long a guest's "pause" on the TV lasts (next checkout).
// cfg: changes with these settings; api/shot.php sends it too, so a TV on screen notices a change in seconds.
require dirname(__DIR__) . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id = (string)($_GET['id'] ?? '');
$code = strtoupper((string)($_GET['code'] ?? ''));
$ver = substr(preg_replace('/[^0-9A-Za-z.\-]/', '', (string)($_GET['v'] ?? '')), 0, 20);
if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $id) || !preg_match('/^[A-Z0-9]{6}$/', $code)) {
    http_response_code(400); exit('{"error":"bad request"}');
}
$pdo = db();
$st = $pdo->prepare('SELECT * FROM tvs WHERE device_id = ?');
$st->execute([$id]);
$t = $st->fetch();
$now = time();
if (!$t) {
    $k = 'newtv:' . client_ip();
    if (too_many($k, 30, 86400)) { http_response_code(429); exit('{"error":"slow down"}'); }
    note_attempt($k);
    $pdo->prepare('INSERT INTO tvs (device_id, pair_code, app_version, last_seen, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$id, $code, $ver, $now, $now]);
    exit(json_encode(['paired' => false, 'code' => $code]));
}
$guest = isset($_GET['guest']) ? (int)$_GET['guest'] : null;
$pdo->prepare('UPDATE tvs SET last_seen = ?, app_version = ?, pair_code = ?, guest_until = ? WHERE id = ?')
    ->execute([$now, $ver, $code, $guest === null ? $t['guest_until'] : ($guest > $now ? $guest : null), $t['id']]);
$o = $t['owner_id'] ? owner((int)$t['owner_id']) : null;
if (!$o) exit(json_encode(['paired' => false, 'code' => $code]));
// booking calendar: after each checkout, put the TV back to normal once
$pause = 0;
if ($o['ical_url']) {
    $o = calendar_refresh($o);
    $cal = owner_calendar($o, $now);
    $pause = (int)($cal['next'] ?? 0);
    if ($o['auto_reset'] && $cal['last'] && $cal['last'] > (int)$t['last_auto_reset'] && $cal['last'] > (int)$t['created_at']) {
        reset_tv((int)$t['id'], 'checkout');
        $pdo->prepare('UPDATE tvs SET last_auto_reset = ? WHERE id = ?')->execute([$cal['last'], $t['id']]);
    }
    $st->execute([$id]);
    $t = $st->fetch();
}
echo json_encode([
    'paired' => true,
    'name' => $t['name'],
    'mode' => $t['mode'],
    'enabled' => (bool)$t['enabled'],
    'url' => $t['url'] ?: tv_url($o),
    'reload' => (int)$t['reload'],
    'reset' => (int)$t['reset'],
    'pauseUntil' => $pause,
    'cfg' => tv_cfg($t, $o),
], JSON_UNESCAPED_SLASHES);
