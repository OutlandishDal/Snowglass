<?php
// An owner's branding for the TV page (tv.html?c=<id>):
//   api/customer.php?c=<id>          -> window.SG_CUSTOMER = {...};   (script tag, no CORS needed)
//   api/customer.php?c=<id>&f=json   -> the same as JSON (CORS open)
require dirname(__DIR__) . '/inc/bootstrap.php';
$json = ($_GET['f'] ?? '') === 'json';
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=60');
header('X-Content-Type-Options: nosniff');
header($json ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/javascript; charset=utf-8');
$slug = strtolower((string)($_GET['c'] ?? ''));
$o = null;
if (preg_match('/^[a-z0-9][a-z0-9-]{1,30}$/', $slug)) {
    $st = db()->prepare('SELECT * FROM owners WHERE slug = ?');
    $st->execute([$slug]);
    $o = $st->fetch() ?: null;
}
if (!$o) { http_response_code(404); exit($json ? '{"error":"not found"}' : '/* not found */'); }
$c = json_encode(customer_config($o), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
echo $json ? $c : "window.SG_CUSTOMER = $c;\n";
