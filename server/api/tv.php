<?php
// The Snowglass TV app checks in here every 10 minutes:
//   GET api/tv.php?id=<the app's own random id>&code=<pairing code it shows>&v=<app version>
// Answers {"paired":false,"code":...} until an owner adds the TV with that code, then the TV's settings:
//   {"paired":true,"mode":"wake|boot|off","enabled":true,"url":"https://...","reload":3,"name":"..."}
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
$pdo->prepare('UPDATE tvs SET last_seen = ?, app_version = ?, pair_code = ? WHERE id = ?')->execute([$now, $ver, $code, $t['id']]);
$o = $t['owner_id'] ? owner((int)$t['owner_id']) : null;
if (!$o) exit(json_encode(['paired' => false, 'code' => $code]));
echo json_encode([
    'paired' => true,
    'name' => $t['name'],
    'mode' => $t['mode'],
    'enabled' => (bool)$t['enabled'],
    'url' => $t['url'] ?: tv_url($o),
    'reload' => (int)$t['reload'],
], JSON_UNESCAPED_SLASHES);
