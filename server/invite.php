<?php
// Invite / password-reset link: invite.php?t=<token>. Lets the person choose a password.
require __DIR__ . '/inc/bootstrap.php';
$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$u = null;
if ($t !== '' && !too_many('invite:' . client_ip(), 20, 3600)) {
    $st = db()->prepare('SELECT * FROM users WHERE invite_token = ? AND invite_expires > ?');
    $st->execute([hash('sha256', $t), time()]);
    $u = $st->fetch() ?: null;
    if (!$u) note_attempt('invite:' . client_ip());
}
$err = '';
if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $p = (string)($_POST['password'] ?? '');
    if (strlen($p) < 10) $err = 'Use a password of at least 10 characters.';
    elseif ($p !== (string)($_POST['password2'] ?? '')) $err = 'The two passwords are different.';
    else {
        db()->prepare('UPDATE users SET pass_hash = ?, invite_token = NULL, invite_expires = NULL WHERE id = ?')
            ->execute([password_hash($p, PASSWORD_DEFAULT), $u['id']]);
        sign_in($u);
        flash('Your password is set. Welcome to Snowglass!');
        redirect('./');
    }
}
page_head('Choose a password');
?>
<section class="card narrow">
<?php if (!$u): ?>
  <h1>This link has expired</h1>
  <p>Sign-in links work for 7 days and only once. Ask Snowglass for a new one, or <a href="login.php">sign in</a>.</p>
<?php else: ?>
  <h1>Choose a password</h1>
  <p class="muted">For <?= h($u['email']) ?></p>
  <?php if ($err) echo '<p class="flash err">', h($err), '</p>'; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="t" value="<?= h($t) ?>">
    <input type="email" name="email" value="<?= h($u['email']) ?>" autocomplete="username" hidden>
    <label>New password<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <label>Same again<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
    <button>Save and sign in</button>
  </form>
<?php endif; ?>
</section>
<?php page_foot();
