<?php
// Public sign-up: anyone can make an account with their own rental (its own TV id, settings and picture folder).
require __DIR__ . '/inc/bootstrap.php';
if (current_user()) redirect('./');
$err = '';
/** A free TV id from the rental's name: "Upland Lodge" -> upland-lodge, upland-lodge-2, ... */
function free_slug(string $name): string {
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : '') ?: $name)), '-');
    $s = substr($s, 0, 24) ?: 'rental';
    if (strlen($s) < 2) $s .= '-tv';
    $st = db()->prepare('SELECT 1 FROM owners WHERE slug = ?');
    for ($i = 1, $try = $s; ; $try = $s . '-' . ++$i) { $st->execute([$try]); if (!$st->fetch()) return $try; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
    $key = 'signup:' . client_ip();
    if (!empty($_POST['website'])) $err = 'Please try again.';                       // filled only by bots
    elseif (too_many($key, 5, 86400)) $err = 'Too many new accounts from here today. Please try again tomorrow.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Please enter a valid email.';
    elseif (strlen($pass) < 10) $err = 'Use a password of at least 10 characters.';
    elseif ($name === '') $err = 'Please give your rental a name.';
    else {
        $pdo = db();
        $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ?'); $st->execute([$email]);
        if ($st->fetch()) $err = 'That email already has an account. Please sign in.';
        else {
            note_attempt($key);
            $now = time();
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO owners (slug, name, link_label, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([free_slug($name), $name, 'Book your stay', $now, $now]);
            $oid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO users (email, pass_hash, owner_id, is_admin, created_at) VALUES (?, ?, ?, 0, ?)')
                ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), $oid, $now]);
            $uid = (int)$pdo->lastInsertId();
            $pdo->commit();
            sign_in(['id' => $uid]);
            flash('Welcome! Next: add your TV below. On the TV, hold OK for 3 seconds and choose "Owner: manage this TV" to see its code.');
            redirect('./');
        }
    }
}
page_head('Create your account');
?>
<section class="card narrow">
  <h1>Create your account</h1>
  <p class="muted">Free. You'll get your own page to set up Snowglass on your rental's TVs.</p>
  <?php if ($err) echo '<p class="flash err">', h($err), '</p>'; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Email<input type="email" name="email" required autocomplete="username" value="<?= h($_POST['email'] ?? '') ?>"></label>
    <label>Password <small>(10 characters or more)</small><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <label>Your rental's name <small>(shown on the TV, e.g. Upland Lodge)</small><input name="name" required maxlength="80" value="<?= h($_POST['name'] ?? '') ?>"></label>
    <label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
    <button>Create account</button>
  </form>
  <p class="muted small">Already have one? <a href="login.php">Sign in</a>.</p>
</section>
<?php page_foot();
