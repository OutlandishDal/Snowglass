<?php
// Snowglass owner site: shared setup for every page.
// Settings can be changed in inc/config.php on the host (not in the repo); see config.sample.php.
declare(strict_types=1);

$CFG = [
    'data_dir'  => dirname(__DIR__) . '/data',            // SQLite database (keep it private)
    'files_dir' => dirname(__DIR__) . '/files',           // uploaded logos and QR codes (public)
    'site_url'  => 'https://snowglasstv.com',                 // this site, no trailing slash
    'tv_page'   => 'https://tv.snowglasstv.com/tv.html', // the page TVs show
];
if (is_file(__DIR__ . '/config.php')) {
    $over = require __DIR__ . '/config.php';
    if (is_array($over)) $CFG = array_merge($CFG, $over);
}
require_once __DIR__ . '/calendar.php';

const SG_HILLS = [
    'bigwhite' => 'Big White', 'whistler' => 'Whistler Blackcomb', 'sunpeaks' => 'Sun Peaks',
    'silverstar' => 'SilverStar', 'revelstoke' => 'Revelstoke', 'apex' => 'Apex Mountain',
    'kickinghorse' => 'Kicking Horse', 'red' => 'RED Mountain', 'whitewater' => 'Whitewater',
    'fernie' => 'Fernie Alpine', 'kimberley' => 'Kimberley', 'panorama' => 'Panorama',
    'mtwash' => 'Mt Washington', 'cypress' => 'Cypress Mountain', 'grouse' => 'Grouse Mountain',
    'seymour' => 'Mt Seymour', 'powderking' => 'Powder King', 'shames' => 'Shames Mountain',
    'lakelouise' => 'Lake Louise', 'sunshine' => 'Sunshine Village', 'norquay' => 'Mt Norquay',
    'marmot' => 'Marmot Basin', 'nakiska' => 'Nakiska', 'castle' => 'Castle Mountain',
];
// hills with live webcams on the TV page (CAMS in tv.html); keep the two lists in step
const SG_CAM_HILLS = ['bigwhite', 'whistler', 'sunpeaks', 'silverstar', 'revelstoke', 'seymour'];
const SG_MODES = [
    'wake' => 'Every time the TV turns on',
    'boot' => 'Only after a power cut or restart',
    'off'  => 'Never by itself (guests open it from Apps)',
];

function cfg(string $k) { global $CFG; return $CFG[$k]; }

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = cfg('data_dir');
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    if (!is_file("$dir/.htaccess")) file_put_contents("$dir/.htaccess", "Require all denied\n");
    $pdo = new PDO('sqlite:' . $dir . '/snowglass.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void {
    $v = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($v < 1) {
        $pdo->exec("
        CREATE TABLE owners (
            id INTEGER PRIMARY KEY,
            slug TEXT NOT NULL UNIQUE,          -- the c=<id> in the TV address
            name TEXT NOT NULL DEFAULT '',
            link TEXT NOT NULL DEFAULT '',
            link_label TEXT NOT NULL DEFAULT 'Book your stay',
            qr_label TEXT NOT NULL DEFAULT 'Book your stay',
            show_qr INTEGER NOT NULL DEFAULT 1,
            hill TEXT NOT NULL DEFAULT 'bigwhite',
            hills TEXT NOT NULL DEFAULT '[\"bigwhite\",\"whistler\",\"sunpeaks\"]',
            tour INTEGER NOT NULL DEFAULT 0,
            logo TEXT,                          -- file name in files/<slug>/
            qr TEXT,
            created_at INTEGER NOT NULL,
            updated_at INTEGER NOT NULL
        );
        CREATE TABLE users (
            id INTEGER PRIMARY KEY,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            pass_hash TEXT,
            owner_id INTEGER REFERENCES owners(id) ON DELETE SET NULL,
            is_admin INTEGER NOT NULL DEFAULT 0,
            invite_token TEXT,
            invite_expires INTEGER,
            created_at INTEGER NOT NULL,
            last_login INTEGER
        );
        CREATE TABLE tvs (
            id INTEGER PRIMARY KEY,
            device_id TEXT NOT NULL UNIQUE,     -- random id the TV app made for itself
            pair_code TEXT NOT NULL,
            owner_id INTEGER REFERENCES owners(id) ON DELETE SET NULL,
            name TEXT NOT NULL DEFAULT 'TV',
            mode TEXT NOT NULL DEFAULT 'wake',
            enabled INTEGER NOT NULL DEFAULT 1,
            reload INTEGER NOT NULL DEFAULT 1,
            url TEXT NOT NULL DEFAULT '',       -- blank = the owner's normal Snowglass page
            app_version TEXT NOT NULL DEFAULT '',
            last_seen INTEGER,
            created_at INTEGER NOT NULL
        );
        CREATE INDEX tvs_pair ON tvs(pair_code);
        CREATE TABLE attempts (k TEXT NOT NULL, at INTEGER NOT NULL);
        CREATE INDEX attempts_k ON attempts(k, at);
        PRAGMA user_version = 1;");
    }
    if ($v < 2) {
        // resort news on the TV: events card now and then, and the resort's alert bar
        $pdo->exec("
        ALTER TABLE owners ADD COLUMN events INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE owners ADD COLUMN event_every INTEGER NOT NULL DEFAULT 18;
        ALTER TABLE owners ADD COLUMN event_seconds INTEGER NOT NULL DEFAULT 18;
        ALTER TABLE owners ADD COLUMN alerts INTEGER NOT NULL DEFAULT 1;
        PRAGMA user_version = 2;");
    }
    if ($v < 3) {
        // look of the webcam, startup welcome screen, chart/forecast swap time
        $pdo->exec("
        ALTER TABLE owners ADD COLUMN look TEXT NOT NULL DEFAULT 'globe';
        ALTER TABLE owners ADD COLUMN welcome INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE owners ADD COLUMN welcome_text TEXT NOT NULL DEFAULT 'Welcome to';
        ALTER TABLE owners ADD COLUMN welcome_seconds INTEGER NOT NULL DEFAULT 10;
        ALTER TABLE owners ADD COLUMN swap_every INTEGER NOT NULL DEFAULT 18;
        PRAGMA user_version = 3;");
    }
    if ($v < 4) {
        // pictures shown in place of hill names: {"bigwhite":"hill-....png"}
        $pdo->exec("ALTER TABLE owners ADD COLUMN hill_logos TEXT NOT NULL DEFAULT '{}'; PRAGMA user_version = 4;");
    }
    if ($v < 5) {
        // events card: only events starting within this many days
        $pdo->exec("ALTER TABLE owners ADD COLUMN event_days INTEGER NOT NULL DEFAULT 21; PRAGMA user_version = 5;");
    }
    if ($v < 6) {
        // owner's logo/QR card takes the forecast spot every Nth beat (0 = always on screen); seconds per webcam
        $pdo->exec("ALTER TABLE owners ADD COLUMN ad_every INTEGER NOT NULL DEFAULT 3;
            ALTER TABLE owners ADD COLUMN cam_every INTEGER NOT NULL DEFAULT 8; PRAGMA user_version = 6;");
    }
    if ($v < 7) {
        // booking calendar (iCal) for automatic resets at checkout; guest pause and remote reset per TV
        $pdo->exec("
        ALTER TABLE owners ADD COLUMN ical_url TEXT NOT NULL DEFAULT '';
        ALTER TABLE owners ADD COLUMN checkout_time TEXT NOT NULL DEFAULT '11:00';
        ALTER TABLE owners ADD COLUMN tz TEXT NOT NULL DEFAULT 'America/Vancouver';
        ALTER TABLE owners ADD COLUMN auto_reset INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE owners ADD COLUMN ical_stays TEXT NOT NULL DEFAULT '[]';
        ALTER TABLE owners ADD COLUMN ical_fetched INTEGER;
        ALTER TABLE owners ADD COLUMN ical_error TEXT NOT NULL DEFAULT '';
        ALTER TABLE tvs ADD COLUMN reset INTEGER NOT NULL DEFAULT 0;
        ALTER TABLE tvs ADD COLUMN reset_at INTEGER;
        ALTER TABLE tvs ADD COLUMN reset_why TEXT NOT NULL DEFAULT '';
        ALTER TABLE tvs ADD COLUMN last_auto_reset INTEGER;
        ALTER TABLE tvs ADD COLUMN guest_until INTEGER;
        PRAGMA user_version = 7;");
    }
    if ($v < 8) {
        // events card: 2 or 4 rows, optional slow scroll through all upcoming events
        $pdo->exec("ALTER TABLE owners ADD COLUMN event_count INTEGER NOT NULL DEFAULT 2;
            ALTER TABLE owners ADD COLUMN event_scroll INTEGER NOT NULL DEFAULT 0; PRAGMA user_version = 8;");
    }
    if ($v < 9) {
        // full-screen trail map per hill now and then
        $pdo->exec("ALTER TABLE owners ADD COLUMN maps TEXT NOT NULL DEFAULT '{}';
            ALTER TABLE owners ADD COLUMN map_every INTEGER NOT NULL DEFAULT 180;
            ALTER TABLE owners ADD COLUMN map_seconds INTEGER NOT NULL DEFAULT 20;
            ALTER TABLE owners ADD COLUMN map_logos TEXT NOT NULL DEFAULT 'owner'; PRAGMA user_version = 9;");
    }
    if ($v < 10) {
        // events source per hill: {"whistler":"https://...","bigwhite":"resort","apex":false}; missing = default
        $pdo->exec("ALTER TABLE owners ADD COLUMN event_sources TEXT NOT NULL DEFAULT '{}'; PRAGMA user_version = 10;");
    }
    if ($v < 11) {
        // screen layout: 'live' (BigCams, the default), 'retro' (BigCams in an old TV) or 'classic'
        $pdo->exec("ALTER TABLE owners ADD COLUMN layout TEXT NOT NULL DEFAULT 'live'; PRAGMA user_version = 11;");
    }
    if ($v < 12) {
        // hill rotation only through mountains with live webcams (on by default: hills without cams aren't finished)
        $pdo->exec("ALTER TABLE owners ADD COLUMN cams_only INTEGER NOT NULL DEFAULT 1; PRAGMA user_version = 12;");
    }
    if ($v < 13) {
        // "See this TV": when an owner last asked for a picture, when the newest one was taken, and when the app
        // last asked (it only asks while Snowglass is on the screen)
        $pdo->exec("ALTER TABLE tvs ADD COLUMN shot_want INTEGER;
            ALTER TABLE tvs ADD COLUMN shot_at INTEGER;
            ALTER TABLE tvs ADD COLUMN shot_seen INTEGER; PRAGMA user_version = 13;");
    }
}

// ---------- sessions, sign-in, CSRF ----------
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('sg');
    session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => is_https(),
        'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30));
    session_start();
}
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function current_user(): ?array {
    start_session();
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return null;
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function require_user(): array {
    $u = current_user();
    if (!$u) { header('Location: login.php'); exit; }
    return $u;
}
function require_admin(): array {
    $u = require_user();
    if (!$u['is_admin']) { http_response_code(403); exit('Not allowed'); }
    return $u;
}
function sign_in(array $u): void {
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([time(), $u['id']]);
}
function csrf(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function check_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400); exit('This form expired. Go back, reload the page and try again.');
    }
}
/** Simple brake on password guessing: at most $max tries per key in $window seconds. */
function too_many(string $key, int $max = 8, int $window = 900): bool {
    $pdo = db();
    $pdo->prepare('DELETE FROM attempts WHERE at < ?')->execute([time() - 86400]);
    $st = $pdo->prepare('SELECT COUNT(*) FROM attempts WHERE k = ? AND at > ?');
    $st->execute([$key, time() - $window]);
    return (int)$st->fetchColumn() >= $max;
}
function note_attempt(string $key): void {
    db()->prepare('INSERT INTO attempts (k, at) VALUES (?, ?)')->execute([$key, time()]);
}
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '?'; }

// ---------- helpers ----------
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash(?string $msg = null, string $kind = 'ok') {
    start_session();
    if ($msg !== null) { $_SESSION['flash'] = [$kind, $msg]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function redirect(string $to): void { header('Location: ' . $to); exit; }
function token(int $bytes = 24): string { return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '='); }
function clean_url(string $u): string {
    $u = trim($u);
    if ($u === '') return '';
    if (!preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    return filter_var($u, FILTER_VALIDATE_URL) && preg_match('~^https?://[^/\s]+\.[^/\s]+~i', $u) ? $u : '';
}
function owner(int $id): ?array {
    $st = db()->prepare('SELECT * FROM owners WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function owner_hills(array $o): array {
    $l = json_decode($o['hills'] ?: '[]', true);
    return array_values(array_filter(is_array($l) ? $l : [], fn($x) => isset(SG_HILLS[$x])));
}
function hill_logos(array $o, string $col = 'hill_logos'): array {
    $l = json_decode($o[$col] ?? '{}', true);
    return is_array($l) ? array_filter($l, fn($f, $id) => isset(SG_HILLS[$id]) && is_string($f), ARRAY_FILTER_USE_BOTH) : [];
}
/** Maps per hill: {"bigwhite":[{"file":"map-1.jpg" or "https://...","label":"Trail map"}, ...]} (older: one file name). */
function owner_maps(array $o): array {
    $l = json_decode($o['maps'] ?? '{}', true);
    $out = [];
    foreach (is_array($l) ? $l : [] as $id => $v) {
        if (!isset(SG_HILLS[$id])) continue;
        $list = [];
        foreach (is_array($v) ? $v : [$v] as $m) {
            if (is_string($m)) $m = ['file' => $m];
            if (!is_array($m) || empty($m['file'])) continue;
            $list[] = ['file' => (string)$m['file'], 'label' => (string)($m['label'] ?? '') ?: 'Trail map'];
        }
        if ($list) $out[$id] = $list;
    }
    return $out;
}
function map_url(array $o, string $f): string { return preg_match('~^https://~', $f) ? $f : file_url($o, $f); }
function file_url(array $o, ?string $f): ?string {
    return $f ? cfg('site_url') . '/files/' . rawurlencode($o['slug']) . '/' . rawurlencode($f) : null;
}
/** The page a TV of this owner shows (unless the TV has its own address). */
function tv_url(array $o): string { return cfg('tv_page') . '?c=' . rawurlencode($o['slug']); }
/** Ask a TV to go back to normal: Snowglass on, guest pause cleared, owner's settings, page reloaded. */
function reset_tv(int $id, string $why): void {
    db()->prepare('UPDATE tvs SET reset = reset + 1, reload = reload + 1, enabled = 1, guest_until = NULL, reset_at = ?, reset_why = ? WHERE id = ?')
        ->execute([time(), $why, $id]);
}
// ---------- pictures of a TV's screen ("See this TV") ----------
const SG_SHOT_APP = '2.8';          // first app version that can send one
const SG_SHOT_WANT = 20;            // an owner's page asks every 3 s; after this many seconds nobody is looking
const SG_SHOT_MAX = 1024 * 1024;
function shot_file(int $tv): string { return cfg('data_dir') . '/shots/' . $tv . '.jpg'; }
/** The app asks every 15 s while Snowglass is on the screen. */
function tv_on_screen(array $t): bool { return (int)$t['shot_seen'] > time() - 50; }
/** How soon a TV hears about a change. */
function tv_soon(array $t): string { return tv_on_screen($t) ? 'in about 15 seconds' : 'within 10 minutes'; }
/** Changes whenever the settings api/tv.php sends this TV change. */
function tv_cfg(array $t, array $o): string {
    return substr(md5(json_encode([$t['name'], $t['mode'], (int)$t['enabled'], $t['url'] ?: tv_url($o), (int)$t['reload'], (int)$t['reset']])), 0, 12);
}
/** Keeps a TV's newest picture, re-drawn so nothing but the picture itself is stored. False if it isn't a JPEG. */
function save_shot(int $tv, string $bytes): bool {
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 2000 || $info[1] > 2000) return false;
    if (function_exists('imagecreatefromstring')) {
        $im = @imagecreatefromstring($bytes);
        if (!$im) return false;
        ob_start(); imagejpeg($im, null, 82); $bytes = (string)ob_get_clean();
    }
    $f = shot_file($tv);
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0700, true);
    $tmp = $f . '.' . bin2hex(random_bytes(4)); // written aside first, so nobody is sent half a picture
    return file_put_contents($tmp, $bytes) !== false && rename($tmp, $f);
}
/** A TV that leaves (or joins) an account takes no picture along. */
function forget_shot(int $tv): void {
    @unlink(shot_file($tv));
    db()->prepare('UPDATE tvs SET shot_want = NULL, shot_at = NULL WHERE id = ?')->execute([$tv]);
}
function when(?int $t, string $tz = 'America/Vancouver'): string {
    if (!$t) return '';
    $d = (new DateTime('@' . $t))->setTimezone(new DateTimeZone($tz));
    return $d->format('D M j, g:i a');
}
function ago(?int $t): string {
    if (!$t) return 'never';
    $s = time() - $t;
    if ($s < 90) return 'just now';
    if ($s < 5400) return round($s / 60) . ' min ago';
    if ($s < 129600) return round($s / 3600) . ' h ago';
    return round($s / 86400) . ' days ago';
}

/** Saves an uploaded or drawn image as a clean PNG in files/<slug>/. Returns the file name or throws. */
function save_image(array $o, string $bytes, string $prefix, int $maxW = 1600, int $maxH = 600, bool $photo = false): string {
    $maxMb = $photo ? 20 : 4;
    if (strlen($bytes) > $maxMb * 1024 * 1024) throw new RuntimeException("That image is over $maxMb MB.");
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true))
        throw new RuntimeException('Please use a PNG, JPG or WebP image.');
    $dir = cfg('files_dir') . '/' . $o['slug'];
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = $prefix . '-' . substr(bin2hex(random_bytes(6)), 0, 10) . ($photo ? '.jpg' : '.png');
    if (function_exists('imagecreatefromstring') && ($im = @imagecreatefromstring($bytes))) {
        // Re-draw the picture: strips anything hidden in the file and keeps it a sensible size.
        $w = imagesx($im); $hh = imagesy($im);
        $k = min(1, $maxW / $w, $maxH / $hh);
        $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($hh * $k));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false); imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $hh);
        if ($photo) imagejpeg($out, "$dir/$name", 86); else imagepng($out, "$dir/$name", 9);
    } else {
        if ($info[2] !== ($photo ? IMAGETYPE_JPEG : IMAGETYPE_PNG)) throw new RuntimeException('Please upload a ' . ($photo ? 'JPG' : 'PNG') . ' (this server cannot convert images).');
        file_put_contents("$dir/$name", $bytes);
    }
    return $name;
}
function remove_file(array $o, ?string $f): void {
    if ($f && preg_match('/^[a-z]+-[0-9a-f]+\.(png|jpg)$/', $f)) @unlink(cfg('files_dir') . '/' . $o['slug'] . '/' . $f);
}

/** Customer settings in the shape tv.html reads (window.SG_CUSTOMER). */
function customer_config(array $o): array {
    $c = ['name' => $o['name'], 'link' => $o['link'], 'linkLabel' => $o['link_label'],
        'hill' => $o['hill'], 'hills' => owner_hills($o), 'tour' => (bool)$o['tour'],
        'camsOnly' => (bool)($o['cams_only'] ?? 1),
        'events' => (bool)$o['events'], 'eventDays' => (int)$o['event_days'],
        'eventCount' => (int)$o['event_count'] === 4 ? 4 : 2, 'eventScroll' => (bool)$o['event_scroll'],
        'adEvery' => (int)$o['ad_every'], 'camEvery' => (int)$o['cam_every'],
        'alerts' => (bool)$o['alerts'], 'look' => $o['look'] === 'frame' ? 'frame' : 'globe',
        'layout' => in_array($o['layout'] ?? 'live', ['live', 'retro', 'classic'], true) ? ($o['layout'] ?? 'live') : 'live',
        'welcome' => $o['welcome'] ? $o['welcome_text'] : false, 'welcomeSeconds' => (int)$o['welcome_seconds'],
        'swapEvery' => (int)$o['swap_every']];
    $hl = [];
    foreach (hill_logos($o) as $id => $f) $hl[$id] = file_url($o, $f);
    if ($hl) $c['hillLogos'] = $hl;
    $es = json_decode($o['event_sources'] ?? '{}', true);
    if (is_array($es) && $es) $c['eventSources'] = $es;
    $mp = [];
    foreach (owner_maps($o) as $id => $list)
        if ($list) $mp[$id] = array_map(fn($m) => ['file' => map_url($o, $m['file']), 'label' => $m['label']], $list);
    if ($mp) $c['maps'] = $mp;
    $c['mapEvery'] = (int)$o['map_every']; $c['mapSeconds'] = (int)$o['map_seconds'];
    $c['mapLogos'] = $o['map_logos'] === 'both' ? 'both' : 'owner';
    if ($o['logo']) $c['logo'] = file_url($o, $o['logo']);
    if ($o['qr'] && $o['show_qr'] && $o['link']) { $c['qr'] = file_url($o, $o['qr']); $c['qrLabel'] = $o['qr_label']; }
    return $c;
}

// ---------- page frame ----------
/** $bare = just the page's own content (sign-in): no top bar, and page_foot(true) leaves out the footer. */
function page_head(string $title, ?array $u = null, bool $bare = false): void {
    $f = flash();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">',
        '<title>', h($title), ' · Snowglass</title><link rel="stylesheet" href="assets/style.css?8">',
        '<link rel="icon" href="assets/icon.png"></head>';
    if ($bare) {
        echo '<body class="bare"><main>';
        if ($f) echo '<p class="flash ', h($f[0]), '">', h($f[1]), '</p>';
        return;
    }
    echo '<body><header class="top"><a class="brand" href="./">',
        '<img class="wordmark" src="assets/logo.png" alt="Snowglass TV"></a>';
    if ($u) {
        echo '<nav>';
        if ($u['is_admin']) echo '<a href="admin.php">Admin</a>';
        echo '<a href="account.php">', h($u['email']), '</a><form method="post" action="logout.php">', csrf_field(),
            '<button class="link">Sign out</button></form></nav>';
    }
    echo '</header><main>';
    if ($f) echo '<p class="flash ', h($f[0]), '">', h($f[1]), '</p>';
}
function page_foot(bool $bare = false): void {
    if ($bare) { echo '</main></body></html>'; return; }
    echo '</main><footer>Snowglass · live snow reports for your guests\' TV</footer></body></html>';
}
