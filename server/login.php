<?php
require __DIR__ . '/inc/bootstrap.php';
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
page_head('Sign in', null, true);
$email = (string)($_POST['email'] ?? '');
?>
<section class="signin">
  <a href="./"><img class="signin-logo" src="assets/logo.png" alt="Snowglass TV"></a>
  <h1>Sign in</h1>
  <?php if ($err) echo '<p class="flash err" role="alert">', h($err), '</p>'; ?>
  <form method="post"><?= csrf_field() ?>
    <label for="email">Email</label>
    <input type="email" id="email" name="email" required autocomplete="username" autocapitalize="none" spellcheck="false" enterkeyhint="next" value="<?= h($email) ?>"<?= $email === '' ? ' autofocus' : '' ?>>
    <label for="password">Password</label>
    <div class="pw">
      <input type="password" id="password" name="password" required autocomplete="current-password" enterkeyhint="go"<?= $email !== '' ? ' autofocus' : '' ?>>
      <button type="button" id="showPw" aria-controls="password" aria-label="Show password" hidden>Show</button>
    </div>
    <button>Sign in</button>
  </form>
  <details><summary>Forgot password?</summary><p>Ask Snowglass for a new sign-in link. It lets you choose a new password.</p></details>
  <p class="signin-new">New here? <a href="signup.php">Create a free account</a></p>
</section>
<script>
(function () {
  var b = document.getElementById('showPw'), p = document.getElementById('password');
  function show(on) {
    p.type = on ? 'text' : 'password';
    b.textContent = on ? 'Hide' : 'Show';
    b.setAttribute('aria-label', on ? 'Hide password' : 'Show password');
  }
  b.hidden = false;
  b.onclick = function () { show(p.type === 'password'); p.focus(); };
  p.form.addEventListener('submit', function () { show(false); });
})();
</script>
<?php page_foot(true);
