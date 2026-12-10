<?php
// First run only: makes the first (admin) account. Closed as soon as any account exists.
require __DIR__ . '/inc/bootstrap.php';
if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) redirect('login.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
    $name = trim((string)($_POST['name'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Please enter a valid email.';
    elseif (strlen($pass) < 10) $err = 'Use a password of at least 10 characters.';
    elseif ($slug !== '' && !preg_match('/^[a-z0-9][a-z0-9-]{1,30}$/', $slug)) $err = 'The TV id can use letters, digits and dashes (2 to 31).';
    else {
        $pdo = db(); $now = time(); $oid = null;
        $pdo->beginTransaction();
        if ($slug !== '') {
            $pdo->prepare('INSERT INTO owners (slug, name, created_at, updated_at) VALUES (?, ?, ?, ?)')->execute([$slug, $name ?: $slug, $now, $now]);
            $oid = (int)$pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO users (email, pass_hash, owner_id, is_admin, created_at) VALUES (?, ?, ?, 1, ?)')
            ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), $oid, $now]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->commit();
        sign_in(['id' => $uid]);
        flash('Welcome! Your admin account is ready.');
        redirect('./');
    }
}
page_head('Set up');
?>
<section class="card narrow">
  <h1>Set up Snowglass</h1>
  <p class="muted">This makes the first account, which is also the admin. This page closes once it's done.</p>
  <?php if ($err) echo '<p class="flash err">', h($err), '</p>'; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Email<input type="email" name="email" required autocomplete="username" value="<?= h($_POST['email'] ?? '') ?>"></label>
    <label>Password<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <h2>Your own rental (optional)</h2>
    <label>Business name<input name="name" placeholder="BigWhiteSkiCondo.com" value="<?= h($_POST['name'] ?? '') ?>"></label>
    <label>TV id <small>(the c=… in your TV's address, e.g. bwsc)</small><input name="slug" pattern="[a-z0-9][a-z0-9\-]{1,30}" value="<?= h($_POST['slug'] ?? '') ?>"></label>
    <button>Create account</button>
  </form>
</section>
<?php page_foot();
