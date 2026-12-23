<?php
// The picture of an owner's TV, for the "See this TV" part of the dashboard (assets/screen.js). Signed-in owner only.
//   POST tv=<id>          -> asks the TV for a picture (repeated while the picture is open) and says how it stands
//   GET  ?tv=<id>&at=<t>  -> the newest picture
require __DIR__ . '/inc/bootstrap.php';
header('Cache-Control: private, no-store');
$u = current_user();
if (!$u) { http_response_code(401); exit('Signed out'); }
$st = db()->prepare('SELECT * FROM tvs WHERE id = ? AND owner_id IS NOT NULL');
$st->execute([(int)($_REQUEST['tv'] ?? 0)]);
$t = $st->fetch();
if (!$t || (!$u['is_admin'] && (int)$t['owner_id'] !== (int)$u['owner_id'])) { http_response_code(404); exit('No such TV'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $now = time();
    db()->prepare('UPDATE tvs SET shot_want = ? WHERE id = ?')->execute([$now, $t['id']]);
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode([
        'at' => $t['shot_at'] && is_file(shot_file((int)$t['id'])) ? (int)$t['shot_at'] : 0,
        'now' => $now,
        'onScreen' => tv_on_screen($t),
    ]));
}
$f = shot_file((int)$t['id']);
if (!$t['shot_at'] || !is_file($f)) { http_response_code(404); exit('No picture yet'); }
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
readfile($f);
