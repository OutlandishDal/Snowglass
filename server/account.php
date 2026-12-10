<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_user();
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $p = (string)($_POST['password'] ?? '');
    if (!password_verify((string)($_POST['current'] ?? ''), (string)$u['pass_hash'])) $err = 'Your current password is wrong.';
    elseif (strlen($p) < 10) $err = 'Use a password of at least 10 characters.';
    else {
        db()->prepare('UPDATE users SET pass_hash = ? WHERE id = ?')->execute([password_hash($p, PASSWORD_DEFAULT), $u['id']]);
        flash('Password changed.');
        redirect('account.php');
    }
}
page_head('Account', $u);
?>
<section class="card narrow">
  <h1>Your account</h1>
  <p class="muted"><?= h($u['email']) ?></p>
  <?php if ($err) echo '<p class="flash err">', h($err), '</p>'; ?>
  <form method="post"><?= csrf_field() ?>
    <input type="email" value="<?= h($u['email']) ?>" autocomplete="username" hidden>
    <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <button>Change password</button>
  </form>
</section>
<?php page_foot();
