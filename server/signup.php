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
/** What the visitor chose on demo.php (mountain, layout, logo) comes along into the new account. */
function keep_demo(int $oid): void {
    $hill = (string)($_POST['demo_hill'] ?? '');
    if (in_array($hill, SG_CAM_HILLS, true)) {
        $hills = array_values(array_unique(array_merge([$hill], owner_hills(owner($oid)))));
        db()->prepare('UPDATE owners SET hill = ?, hills = ? WHERE id = ?')->execute([$hill, json_encode($hills), $oid]);
    }
    if (in_array($_POST['demo_layout'] ?? '', ['live', 'retro', 'classic'], true))
        db()->prepare('UPDATE owners SET layout = ? WHERE id = ?')->execute([$_POST['demo_layout'], $oid]);
    if (preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~', (string)($_POST['demo_logo'] ?? ''), $m)) {
        try {
            $f = save_image(owner($oid), (string)base64_decode($m[1]), 'logo');
            db()->prepare('UPDATE owners SET logo = ? WHERE id = ?')->execute([$f, $oid]);
        } catch (RuntimeException $e) { /* the account still works; the logo can be added on the dashboard */ }
    }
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
            keep_demo($oid);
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
    <?php if (isset($_GET['demo'])): ?><input type="hidden" name="demo_hill"><input type="hidden" name="demo_layout"><input type="hidden" name="demo_logo">
    <p class="muted small" id="demoNote" hidden>The logo, mountain and layout from your demo come with you.</p><?php endif; ?>
    <button>Create account</button>
  </form>
  <p class="muted small">Already have one? <a href="login.php">Sign in</a>.</p>
</section>
<?php if (isset($_GET['demo'])): ?><script>
(function () {
  try {
    var d = JSON.parse(localStorage.getItem('sgDemo') || 'null'), f = document.forms[0]; if (!d) return;
    if (!f.elements.name.value) f.elements.name.value = d.name || '';
    f.elements.demo_hill.value = d.hill || ''; f.elements.demo_layout.value = d.layout || ''; f.elements.demo_logo.value = d.logo || '';
    document.getElementById('demoNote').hidden = false;
  } catch (e) {}
})();
</script><?php endif; ?>
<?php page_foot();
