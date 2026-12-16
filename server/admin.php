<?php
// Admin: owners (rentals), their sign-ins and invite links, and TVs not yet added to anyone.
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();
$pdo = db();
$link = null; // invite link to show once

function make_invite(int $uid): string {
    $t = token();
    db()->prepare('UPDATE users SET invite_token = ?, invite_expires = ? WHERE id = ?')
        ->execute([hash('sha256', $t), time() + 7 * 86400, $uid]);
    return cfg('site_url') . '/invite.php?t=' . $t;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['action'] ?? '');
    try {
        if ($a === 'owner') {
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
            if (!preg_match('/^[a-z0-9][a-z0-9-]{1,30}$/', $slug)) throw new RuntimeException('TV id: letters, digits and dashes, 2 to 31 long.');
            $st = $pdo->prepare('SELECT 1 FROM owners WHERE slug = ?'); $st->execute([$slug]);
            if ($st->fetch()) throw new RuntimeException('That TV id is taken.');
            $now = time();
            $pdo->prepare('INSERT INTO owners (slug, name, created_at, updated_at) VALUES (?, ?, ?, ?)')->execute([$slug, $name ?: $slug, $now, $now]);
            flash('Added ' . ($name ?: $slug) . '. Now add a sign-in for the owner.');
        } elseif ($a === 'user') {
            $email = trim((string)($_POST['email'] ?? ''));
            $oid = (int)($_POST['owner_id'] ?? 0);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Please enter a valid email.');
            if (!owner($oid)) throw new RuntimeException('Pick a rental.');
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $st->execute([$email]);
            if ($st->fetch()) throw new RuntimeException('That email already has a sign-in. Use “New link” beside it.');
            $pdo->prepare('INSERT INTO users (email, owner_id, created_at) VALUES (?, ?, ?)')->execute([$email, $oid, time()]);
            $link = make_invite((int)$pdo->lastInsertId());
            flash('Sign-in added. Send the owner the link below (it works once, for 7 days).');
        } elseif ($a === 'invite') {
            $link = make_invite((int)$_POST['id']);
            flash('New link made. Send it to the owner (it works once, for 7 days).');
        } elseif ($a === 'deluser') {
            if ((int)$_POST['id'] === (int)$u['id']) throw new RuntimeException('You can\'t remove your own sign-in.');
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([(int)$_POST['id']]);
            flash('Sign-in removed.');
        } elseif ($a === 'assign') {
            $oid = (int)($_POST['owner_id'] ?? 0);
            if (!owner($oid)) throw new RuntimeException('Pick a rental.');
            $pdo->prepare('UPDATE tvs SET owner_id = ?, name = ?, reload = reload + 1 WHERE id = ? AND owner_id IS NULL')
                ->execute([$oid, mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60) ?: 'TV', (int)$_POST['id']]);
            flash('TV added to the rental.');
        } elseif ($a === 'forget') {
            $pdo->prepare('DELETE FROM tvs WHERE id = ? AND owner_id IS NULL')->execute([(int)$_POST['id']]);
            flash('TV forgotten. If it is still on, it will show up again here.');
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
    }
    if (!$link) redirect('admin.php');
}

$owners = $pdo->query('SELECT o.*, (SELECT COUNT(*) FROM tvs t WHERE t.owner_id = o.id) AS n_tv,
    (SELECT MAX(last_seen) FROM tvs t WHERE t.owner_id = o.id) AS seen FROM owners o ORDER BY o.name')->fetchAll();
$users = $pdo->query('SELECT u.*, o.name AS owner_name FROM users u LEFT JOIN owners o ON o.id = u.owner_id ORDER BY u.email')->fetchAll();
$loose = $pdo->query('SELECT * FROM tvs WHERE owner_id IS NULL ORDER BY last_seen DESC LIMIT 50')->fetchAll();
$opts = '';
foreach ($owners as $o) $opts .= '<option value="' . (int)$o['id'] . '">' . h($o['name'] . ' (' . $o['slug'] . ')') . '</option>';
page_head('Admin', $u);
?>
<h1>Admin</h1>
<?php if ($link): ?>
  <section class="card"><h2>Link for the owner</h2><p><span class="code" id="inv"><?= h($link) ?></span></p>
    <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('inv').textContent);this.textContent='Copied'">Copy link</button></section>
<?php endif; ?>

<section class="card">
  <h2>Rentals</h2>
  <table><tr><th>Name</th><th>TV id</th><th>TVs</th><th>Last check-in</th><th></th></tr>
  <?php foreach ($owners as $o): ?>
    <tr><td><?= h($o['name']) ?></td><td><code><?= h($o['slug']) ?></code></td><td><?= (int)$o['n_tv'] ?></td>
      <td><?= h(ago($o['seen'] ? (int)$o['seen'] : null)) ?></td><td><a href="index.php?o=<?= (int)$o['id'] ?>">Manage</a></td></tr>
  <?php endforeach; ?>
  </table>
  <form method="post" class="row add"><?= csrf_field() ?><input type="hidden" name="action" value="owner">
    <label>Business name<input name="name" required maxlength="80"></label>
    <label>TV id <small>(short, e.g. sunpeakslodge)</small><input name="slug" required pattern="[a-z0-9][a-z0-9\-]{1,30}"></label>
    <button>Add rental</button>
  </form>
  <p class="muted"><a href="import.php">Import a rental's settings from the repo</a> (customers/&lt;TV id&gt;/config.js and its pictures).</p>
</section>

<section class="card">
  <h2>Sign-ins</h2>
  <table><tr><th>Email</th><th>Rental</th><th>Status</th><th></th></tr>
  <?php foreach ($users as $x): ?>
    <tr><td><?= h($x['email']) ?><?= $x['is_admin'] ? ' <span class="pill ok">admin</span>' : '' ?></td><td><?= h($x['owner_name'] ?? '—') ?></td>
      <td class="small muted"><?= $x['pass_hash'] ? 'signed in ' . h(ago($x['last_login'] ? (int)$x['last_login'] : null)) : 'invited, no password yet' ?></td>
      <td class="actions" style="margin:0">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button name="action" value="invite" class="ghost">New link</button></form>
        <?php if ((int)$x['id'] !== (int)$u['id']): ?>
        <form method="post" onsubmit="return confirm('Remove this sign-in?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button name="action" value="deluser" class="link">Remove</button></form>
        <?php endif; ?>
      </td></tr>
  <?php endforeach; ?>
  </table>
  <?php if ($owners): ?>
  <form method="post" class="row add"><?= csrf_field() ?><input type="hidden" name="action" value="user">
    <label>Owner's email<input type="email" name="email" required></label>
    <label>Rental<select name="owner_id"><?= $opts ?></select></label>
    <button>Add sign-in</button>
  </form>
  <p class="muted small">Snowglass doesn't send email yet: copy the link it makes and send it to the owner yourself.</p>
  <?php endif; ?>
</section>

<section class="card">
  <h2>TVs not added to a rental</h2>
  <?php if (!$loose): ?><p class="muted">None. A TV with the Snowglass app shows up here once it goes online.</p><?php endif; ?>
  <?php foreach ($loose as $t): ?>
    <form method="post" class="row" style="margin-bottom:.8rem"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
      <label>Code <span class="code"><?= h(substr($t['pair_code'], 0, 3) . '-' . substr($t['pair_code'], 3)) ?></span>
        <small>· seen <?= h(ago($t['last_seen'] ? (int)$t['last_seen'] : null)) ?> · app <?= h($t['app_version']) ?></small></label>
      <label>Name<input name="name" placeholder="Living room TV"></label>
      <label>Rental<select name="owner_id"><?= $opts ?></select></label>
      <button name="action" value="assign">Add</button>
      <button name="action" value="forget" class="link">Forget</button>
    </form>
  <?php endforeach; ?>
</section>
<?php page_foot();
