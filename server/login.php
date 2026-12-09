<?php
require __DIR__ . '/inc/bootstrap.php';
if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) redirect('setup.php');
if (current_user()) redirect('./');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $key = 'login:' . client_ip();
    if (too_many($key) || too_many('email:' . strtolower($email), 12)) {
        $err = 'Too many tries. Please wait 15 minutes and try again.';
    } else {
        $st = db()->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && $u['pass_hash'] && password_verify((string)($_POST['password'] ?? ''), $u['pass_hash'])) {
            if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT))
                db()->prepare('UPDATE users SET pass_hash = ? WHERE id = ?')->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $u['id']]);
            sign_in($u);
            redirect('./');
        }
        note_attempt($key); note_attempt('email:' . strtolower($email));
        $err = 'That email and password don\'t match.';
    }
}
page_head('Sign in');
?>
<section class="card narrow">
  <h1>Sign in</h1>
  <p class="muted">Manage the Snowglass snow report on your rental's TV.</p>
  <?php if ($err) echo '<p class="flash err">', h($err), '</p>'; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Email<input type="email" name="email" required autocomplete="username" value="<?= h($_POST['email'] ?? '') ?>"></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <button>Sign in</button>
  </form>
  <p class="muted small">Forgot your password? Ask Snowglass for a new sign-in link.</p>
</section>
<?php page_foot();
