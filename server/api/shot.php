<?php
// "See this TV": while Snowglass is on the TV's screen, the app (2.8+) asks here every few seconds whether its
// owner wants a picture of it.
//   GET  api/shot.php?id=<the app's own random id>   -> {"want":false,"every":15,"cfg":"..."}
//   POST the same address, body = a JPEG of the Snowglass window -> the same answer
// want: an owner has the picture open right now. every: seconds until the app should ask again.
// cfg: changes when this TV's settings change (Reset, Reload, ...), so the app checks in at once, not in 10 min.
// The app only asks while Snowglass is on screen, and only ever pictures its own window: never what guests watch.
// A picture nobody asked for is refused. Only the newest one is kept, in data/ (private); see screen.php.
require dirname(__DIR__) . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id = (string)($_GET['id'] ?? '');
if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $id)) { http_response_code(400); exit('{"error":"bad request"}'); }
$pdo = db();
$st = $pdo->prepare('SELECT * FROM tvs WHERE device_id = ?');
$st->execute([$id]);
$t = $st->fetch();
$o = $t && $t['owner_id'] ? owner((int)$t['owner_id']) : null;
if (!$o) exit('{"want":false,"every":60}'); // not added by an owner: nobody to show a picture to
$now = time();
$want = (int)$t['shot_want'] > $now - SG_SHOT_WANT;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$want) { http_response_code(409); exit('{"error":"nobody asked"}'); }
    $in = (string)file_get_contents('php://input', false, null, 0, SG_SHOT_MAX + 1);
    if (strlen($in) > SG_SHOT_MAX) { http_response_code(413); exit('{"error":"too big"}'); }
    if (!save_shot((int)$t['id'], $in)) { http_response_code(400); exit('{"error":"not a picture"}'); }
    $pdo->prepare('UPDATE tvs SET shot_at = ?, shot_seen = ? WHERE id = ?')->execute([$now, $now, $t['id']]);
} else {
    $pdo->prepare('UPDATE tvs SET shot_seen = ? WHERE id = ?')->execute([$now, $t['id']]);
}
echo json_encode(['want' => $want, 'every' => $want ? 4 : 15, 'cfg' => tv_cfg($t, $o)]);
