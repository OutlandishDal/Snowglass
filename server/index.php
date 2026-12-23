<?php
// Owner dashboard: branding (logo, booking link + QR), hills, and the owner's TVs.
require __DIR__ . '/inc/bootstrap.php';
$u = current_user();
if (!$u) { require __DIR__ . '/home.php'; exit; }
$pdo = db();

// Which owner: your own; the admin can open any (?o=<id>).
$oid = (int)($u['owner_id'] ?? 0);
if ($u['is_admin'] && isset($_REQUEST['o'])) $oid = (int)$_REQUEST['o'];
$o = $oid ? owner($oid) : null;
if (!$o) {
    if ($u['is_admin']) redirect('admin.php');
    page_head('Snowglass', $u);
    echo '<section class="card narrow"><h1>Almost there</h1><p>Your account isn\'t linked to a rental yet. Snowglass will set it up for you.</p></section>';
    page_foot(); exit;
}
$self = 'index.php' . ($u['is_admin'] && $oid !== (int)$u['owner_id'] ? '?o=' . $oid : '');

function bump_reload(int $oid): void {
    db()->prepare('UPDATE tvs SET reload = reload + 1 WHERE owner_id = ?')->execute([$oid]);
}
function my_tv(int $oid, int $id): array {
    $st = db()->prepare('SELECT * FROM tvs WHERE id = ? AND owner_id = ?');
    $st->execute([$id, $oid]);
    $t = $st->fetch();
    if (!$t) { http_response_code(404); exit('No such TV'); }
    return $t;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['action'] ?? '');
    try {
        if ($a === 'brand') {
            $link = clean_url((string)($_POST['link'] ?? ''));
            if (trim((string)($_POST['link'] ?? '')) !== '' && $link === '') throw new RuntimeException('That booking link doesn\'t look like a web address.');
            $logo = $o['logo']; $qr = $o['qr'];
            if (!empty($_FILES['logo']['tmp_name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
                $new = save_image($o, (string)file_get_contents($_FILES['logo']['tmp_name']), 'logo');
                remove_file($o, $logo); $logo = $new;
            } elseif (!empty($_FILES['logo']['error']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('The logo didn\'t upload. Please try a smaller image (under 4 MB).');
            }
            if (!empty($_POST['remove_logo'])) { remove_file($o, $logo); $logo = null; }
            // QR code: drawn in the browser from the link (assets/qrcode.js) and sent as a PNG.
            $qd = (string)($_POST['qr_data'] ?? '');
            if ($link === '') { remove_file($o, $qr); $qr = null; }
            elseif ($link !== $o['link'] || !$qr) {
                if (preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~', $qd, $m)) {
                    $new = save_image($o, base64_decode($m[1]), 'qr', 1200, 1200);
                    remove_file($o, $qr); $qr = $new;
                } else { remove_file($o, $qr); $qr = null; }
            }
            $pdo->prepare('UPDATE owners SET name=?, link=?, link_label=?, qr_label=?, show_qr=?, logo=?, qr=?, updated_at=? WHERE id=?')
                ->execute([mb_substr(trim((string)$_POST['name']), 0, 80), $link,
                    mb_substr(trim((string)($_POST['link_label'] ?? '')), 0, 60) ?: 'Book your stay',
                    mb_substr(trim((string)($_POST['qr_label'] ?? '')), 0, 40) ?: 'Book your stay',
                    empty($_POST['show_qr']) ? 0 : 1, $logo, $qr, time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'hills') {
            $hills = array_values(array_filter((array)($_POST['hills'] ?? []), fn($x) => isset(SG_HILLS[$x])));
            if (!$hills) throw new RuntimeException('Pick at least one hill.');
            $hill = (string)($_POST['hill'] ?? '');
            if (!in_array($hill, $hills, true)) $hill = $hills[0];
            // the start hill goes first, the rest keep the list order
            $hills = array_values(array_unique(array_merge([$hill], $hills)));
            $days = max(1, min(365, (int)($_POST['event_days'] ?? 21)));
            $pdo->prepare('UPDATE owners SET hills=?, hill=?, tour=?, cams_only=?, events=?, event_days=?, event_count=?, event_scroll=?, alerts=?, updated_at=? WHERE id=?')
                ->execute([json_encode($hills), $hill, empty($_POST['tour']) ? 0 : 1, empty($_POST['cams_only']) ? 0 : 1, empty($_POST['events']) ? 0 : 1, $days, (int)($_POST['event_count'] ?? 2) === 4 ? 4 : 2, empty($_POST['event_scroll']) ? 0 : 1,
                    empty($_POST['alerts']) ? 0 : 1, time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'screen') {
            $pdo->prepare('UPDATE owners SET layout=?, look=?, swap_every=?, ad_every=?, cam_every=?, updated_at=? WHERE id=?')
                ->execute([in_array($_POST['layout'] ?? '', ['live', 'retro', 'classic'], true) ? $_POST['layout'] : 'live',
                    ($_POST['look'] ?? '') === 'frame' ? 'frame' : 'globe', max(5, min(300, (int)($_POST['swap_every'] ?? 18))),
                    max(0, min(20, (int)($_POST['ad_every'] ?? 3))), max(3, min(120, (int)($_POST['cam_every'] ?? 8))), time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'hilllogo') {
            $id = (string)($_POST['hill'] ?? '');
            if (!isset(SG_HILLS[$id])) throw new RuntimeException('Pick a hill.');
            $hl = hill_logos($o);
            if (!empty($_POST['remove'])) { remove_file($o, $hl[$id] ?? null); unset($hl[$id]); }
            elseif (!empty($_FILES['logo']['tmp_name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
                $new = save_image($o, (string)file_get_contents($_FILES['logo']['tmp_name']), 'hill', 1200, 400);
                remove_file($o, $hl[$id] ?? null); $hl[$id] = $new;
            } else throw new RuntimeException('Choose a picture to upload.');
            $pdo->prepare('UPDATE owners SET hill_logos=?, updated_at=? WHERE id=?')->execute([json_encode($hl ?: new stdClass()), time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'map') {
            // add a map to a hill (upload or https link), or edit/move/remove one: maps[hill][index]
            $id = (string)($_POST['hill'] ?? '');
            if (!isset(SG_HILLS[$id])) throw new RuntimeException('Pick a hill.');
            $mp = owner_maps($o);
            $list = $mp[$id] ?? [];
            $k = isset($_POST['i']) ? (int)$_POST['i'] : -1;
            $op = (string)($_POST['op'] ?? 'add');
            $label = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 40) ?: 'Trail map';
            if ($op === 'add') {
                $link = trim((string)($_POST['link'] ?? ''));
                if (!empty($_FILES['map']['tmp_name']) && is_uploaded_file($_FILES['map']['tmp_name'])) {
                    $file = save_image($o, (string)file_get_contents($_FILES['map']['tmp_name']), 'map', 3840, 2160, true);
                } elseif (!empty($_FILES['map']['error']) && $_FILES['map']['error'] !== UPLOAD_ERR_NO_FILE) {
                    throw new RuntimeException('The map didn\'t upload. Please try a smaller image (under 20 MB).');
                } elseif ($link !== '') {
                    if (!preg_match('~^https://\S+\.(jpe?g|png|webp)(\?\S*)?$~i', $link)) throw new RuntimeException('A map link must be an https address of a JPG, PNG or WebP picture.');
                    $file = $link;
                } else throw new RuntimeException('Choose a map picture to upload, or paste a link to one.');
                $list[] = ['file' => $file, 'label' => $label];
            } elseif (isset($list[$k])) {
                if ($op === 'remove') { if (!preg_match('~^https://~', $list[$k]['file'])) remove_file($o, $list[$k]['file']); array_splice($list, $k, 1); }
                elseif ($op === 'label') $list[$k]['label'] = $label;
                elseif ($op === 'up' && $k > 0) [$list[$k - 1], $list[$k]] = [$list[$k], $list[$k - 1]];
                elseif ($op === 'down' && $k < count($list) - 1) [$list[$k + 1], $list[$k]] = [$list[$k], $list[$k + 1]];
            }
            if ($list) $mp[$id] = $list; else unset($mp[$id]);
            $pdo->prepare('UPDATE owners SET maps=?, updated_at=? WHERE id=?')->execute([json_encode($mp ?: new stdClass(), JSON_UNESCAPED_SLASHES), time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'mapset') {
            $pdo->prepare('UPDATE owners SET map_every=?, map_seconds=?, map_logos=?, updated_at=? WHERE id=?')
                ->execute([max(30, min(3600, (int)round((float)($_POST['map_every'] ?? 3) * 60))), max(5, min(120, (int)($_POST['map_seconds'] ?? 20))),
                    ($_POST['map_logos'] ?? '') === 'both' ? 'both' : 'owner', time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'evsrc') {
            $es = [];
            foreach ((array)($_POST['src'] ?? []) as $id => $kind) {
                if (!isset(SG_HILLS[$id])) continue;
                if ($kind === 'off') $es[$id] = false;
                elseif ($kind === 'resort') $es[$id] = 'resort';
                elseif ($kind === 'url') {
                    $u = trim((string)($_POST['src_url'][$id] ?? ''));
                    if (preg_match('~^webcal://~i', $u)) $u = preg_replace('~^webcal://~i', 'https://', $u);
                    if (!preg_match('~^https://\S+$~i', $u)) throw new RuntimeException('The events link for ' . SG_HILLS[$id] . ' must start with https://');
                    $es[$id] = $u;
                }
            }
            $pdo->prepare('UPDATE owners SET event_sources=?, updated_at=? WHERE id=?')->execute([json_encode($es ?: new stdClass(), JSON_UNESCAPED_SLASHES), time(), $oid]);
            bump_reload($oid);
            flash('Saved. Your TVs will show it within 10 minutes.');
        } elseif ($a === 'pair') {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['code'] ?? '')));
            $key = 'pair:' . $u['id'];
            if (too_many($key, 10, 3600)) throw new RuntimeException('Too many tries. Please wait an hour.');
            $st = $pdo->prepare('SELECT * FROM tvs WHERE pair_code = ? AND owner_id IS NULL AND last_seen > ? ORDER BY last_seen DESC LIMIT 1');
            $st->execute([$code, time() - 7 * 86400]);
            $t = $st->fetch();
            if (!$t) { note_attempt($key); throw new RuntimeException('No TV is showing that code. Check the code on the TV (hold OK for 3 seconds) and that the TV is online, then wait a minute and try again.'); }
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60) ?: 'TV';
            $pdo->prepare('UPDATE tvs SET owner_id=?, name=?, reload=reload+1 WHERE id=?')->execute([$oid, $name, $t['id']]);
            flash('“' . $name . '” is now yours. It switches to your page within a minute or two.');
        } elseif ($a === 'tv') {
            $t = my_tv($oid, (int)$_POST['id']);
            $mode = isset(SG_MODES[$_POST['mode'] ?? '']) ? $_POST['mode'] : $t['mode'];
            $url = $t['url'];
            if ($u['is_admin'] && isset($_POST['url'])) {
                $url = clean_url((string)$_POST['url']);
                if ($url !== '' && !str_starts_with($url, 'https://')) throw new RuntimeException('The TV address must start with https://');
            }
            $pdo->prepare('UPDATE tvs SET name=?, mode=?, url=? WHERE id=?')
                ->execute([mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60) ?: 'TV', $mode, $url, $t['id']]);
            flash('Saved. The TV picks it up within 10 minutes.');
        } elseif ($a === 'enable' || $a === 'disable') {
            $t = my_tv($oid, (int)$_POST['id']);
            $pdo->prepare('UPDATE tvs SET enabled=? WHERE id=?')->execute([$a === 'enable' ? 1 : 0, $t['id']]);
            flash($a === 'enable' ? 'Snowglass is back on for “' . $t['name'] . '”.' : 'Snowglass is off on “' . $t['name'] . '”. It stays out of the way until you turn it back on.');
        } elseif ($a === 'reset') {
            $t = my_tv($oid, (int)$_POST['id']);
            reset_tv((int)$t['id'], 'owner');
            flash('“' . $t['name'] . '” will go back to normal ' . tv_soon($t) . ': Snowglass on, guest pause cleared, your settings.');
        } elseif ($a === 'resetall') {
            $st = $pdo->prepare('SELECT id FROM tvs WHERE owner_id = ?'); $st->execute([$oid]);
            foreach ($st->fetchAll() as $t) reset_tv((int)$t['id'], 'owner');
            flash('All your TVs will go back to normal within 10 minutes.');
        } elseif ($a === 'calendar') {
            $url = trim((string)($_POST['ical_url'] ?? ''));
            if ($url !== '' && !preg_match('~^https://~i', $url)) {
                if (preg_match('~^(webcal|http)://~i', $url)) $url = preg_replace('~^(webcal|http)://~i', 'https://', $url);
                else throw new RuntimeException('The calendar link must start with https://');
            }
            $time = preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', (string)($_POST['checkout_time'] ?? '')) ? $_POST['checkout_time'] : '11:00';
            $tz = in_array($_POST['tz'] ?? '', ['America/Vancouver', 'America/Edmonton', 'America/Toronto'], true) ? $_POST['tz'] : 'America/Vancouver';
            $pdo->prepare('UPDATE owners SET ical_url=?, checkout_time=?, tz=?, auto_reset=?, ical_fetched=NULL, updated_at=? WHERE id=?')
                ->execute([$url, $time, $tz, empty($_POST['auto_reset']) ? 0 : 1, time(), $oid]);
            if ($url !== '') {
                $o2 = calendar_refresh(owner($oid), 0, true);
                if ($o2['ical_error']) throw new RuntimeException('Saved, but the calendar could not be read: ' . $o2['ical_error']);
                $n = count(json_decode($o2['ical_stays'], true) ?: []);
                // start counting checkouts from now, so saving doesn't reset the TVs straight away
                $cal = owner_calendar($o2);
                if ($cal['last']) $pdo->prepare('UPDATE tvs SET last_auto_reset = MAX(COALESCE(last_auto_reset, 0), ?) WHERE owner_id = ?')->execute([$cal['last'], $oid]);
                flash("Calendar connected: found $n stays. Your TVs go back to normal after each checkout.");
            } else flash('Calendar removed.');
        } elseif ($a === 'calsync') {
            $o2 = calendar_refresh($o, 0, true);
            if ($o2['ical_error']) throw new RuntimeException('The calendar could not be read: ' . $o2['ical_error']);
            flash('Calendar checked: ' . count(json_decode($o2['ical_stays'], true) ?: []) . ' stays.');
        } elseif ($a === 'reload') {
            $t = my_tv($oid, (int)$_POST['id']);
            $pdo->prepare('UPDATE tvs SET reload=reload+1 WHERE id=?')->execute([$t['id']]);
            flash('“' . $t['name'] . '” will reload ' . tv_soon($t) . '.');
        } elseif ($a === 'unpair') {
            $t = my_tv($oid, (int)$_POST['id']);
            $pdo->prepare('UPDATE tvs SET owner_id=NULL, url=\'\' WHERE id=?')->execute([$t['id']]);
            forget_shot((int)$t['id']);
            flash('“' . $t['name'] . '” was removed from your account.');
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
    }
    redirect($self);
}

$o = owner($oid);
$hills = owner_hills($o);
$st = $pdo->prepare('SELECT * FROM tvs WHERE owner_id = ? ORDER BY created_at');
$st->execute([$oid]);
$tvs = $st->fetchAll();
$ou = fn() => $u['is_admin'] && $oid !== (int)$u['owner_id'] ? '<input type="hidden" name="o" value="' . $oid . '">' : '';
page_head($o['name'] ?: 'Your TVs', $u);
?>
<div class="title-row">
  <h1><?= h($o['name'] ?: $o['slug']) ?></h1>
  <a class="btn ghost" href="<?= h(tv_url($o)) ?>" target="_blank" rel="noopener">Open your TV page ↗</a>
</div>

<section class="card">
  <h2>Your TVs</h2>
  <?php if (!$tvs): ?>
    <p class="muted">No TVs yet. Add one below with the code the TV shows.</p>
  <?php endif; ?>
  <?php foreach ($tvs as $t):
    $online = $t['last_seen'] && time() - $t['last_seen'] < 30 * 60; ?>
    <div class="tv <?= $t['enabled'] ? '' : 'off' ?>">
      <div class="tv-head">
        <span class="dot <?= $online ? 'on' : '' ?>" title="<?= $online ? 'Online' : 'Not heard from lately' ?>"></span>
        <strong><?= h($t['name']) ?></strong>
        <span class="muted small">checked in <?= h(ago($t['last_seen'] ? (int)$t['last_seen'] : null)) ?><?= $t['app_version'] ? ' · app ' . h($t['app_version']) : '' ?></span>
        <?php $paused = $t['guest_until'] && $t['guest_until'] > time(); ?>
        <span class="pill <?= !$t['enabled'] ? 'stop' : ($paused ? 'warn' : 'ok live') ?>"><?= !$t['enabled'] ? 'Turned off' : ($paused ? 'Paused by guest' : (tv_on_screen($t) ? 'On screen now' : 'Snowglass is on')) ?></span>
      </div>
      <?php if ($paused): ?><p class="small muted">A guest paused Snowglass on this TV until <?= h(when((int)$t['guest_until'], $o['tz'])) ?>. <b>Reset TV</b> turns it back on now.</p><?php endif; ?>
      <?php if ($t['reset_at']): ?><p class="small muted">Last reset <?= h(when((int)$t['reset_at'], $o['tz'])) ?> (<?= $t['reset_why'] === 'checkout' ? 'after checkout' : 'by you' ?>).</p><?php endif; ?>
      <div class="see" data-tv="<?= (int)$t['id'] ?>" data-csrf="<?= h(csrf()) ?>">
        <?php if (version_compare($t['app_version'] ?: '0', SG_SHOT_APP, '>=')): ?>
          <button type="button" class="see-btn" aria-expanded="false">See this TV</button>
          <div class="see-pane" hidden>
            <a class="see-pic" target="_blank" rel="noopener" title="Open the picture full size" hidden><img alt="What <?= h($t['name']) ?> is showing"></a>
            <p class="see-msg small" role="status"></p>
            <button type="button" class="see-more ghost" hidden>Keep watching</button>
            <p class="small muted">Only Snowglass itself is ever pictured, never what guests are watching.</p>
          </div>
        <?php else: ?>
          <p class="small muted">Seeing this TV's screen here needs Snowglass app <?= SG_SHOT_APP ?>. Most TVs update themselves after being turned off. If this one stays on the old version, install Snowglass on it again from snowglasstv.com/tv.</p>
        <?php endif; ?>
      </div>
      <form method="post" class="row"><?= csrf_field() . $ou() ?>
        <input type="hidden" name="action" value="tv"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
        <label>Name<input name="name" value="<?= h($t['name']) ?>" maxlength="60"></label>
        <label>Show Snowglass
          <select name="mode"><?php foreach (SG_MODES as $k => $v) echo '<option value="', $k, '"', $k === $t['mode'] ? ' selected' : '', '>', h($v), '</option>'; ?></select>
        </label>
        <?php if ($u['is_admin']): ?>
          <label class="wide">Page address <small>(admin; blank = <?= h(tv_url($o)) ?>)</small><input name="url" value="<?= h($t['url']) ?>" placeholder="<?= h(tv_url($o)) ?>"></label>
        <?php endif; ?>
        <button>Save</button>
      </form>
      <div class="actions">
        <form method="post"><?= csrf_field() . $ou() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <button name="action" value="reset" title="Snowglass on, guest pause cleared, your settings, page reloaded">Reset TV</button>
          <button name="action" value="reload" class="ghost">Reload page</button></form>
        <form method="post"><?= csrf_field() . $ou() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <?php if ($t['enabled']): ?>
            <button name="action" value="disable" class="danger" title="Snowglass stops showing on this TV until you turn it back on">Turn Snowglass off</button>
          <?php else: ?>
            <button name="action" value="enable">Turn Snowglass back on</button>
          <?php endif; ?></form>
        <form method="post" onsubmit="return confirm('Remove this TV from your account? It keeps showing its last settings until it is added again.')"><?= csrf_field() . $ou() ?>
          <input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button name="action" value="unpair" class="link">Remove</button></form>
      </div>
    </div>
  <?php endforeach; ?>
  <form method="post" class="row add"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="pair">
    <label>Code on the TV<input name="code" required placeholder="ABC-123" maxlength="9" autocomplete="off" style="text-transform:uppercase"></label>
    <label>Name<input name="name" placeholder="Living room TV" maxlength="60"></label>
    <button>Add TV</button>
  </form>
  <p class="muted small">To see a TV's code, open Snowglass on it, hold OK on the remote for 3 seconds and choose <i>Owner: manage this TV</i>. Changes reach the TV within 10 minutes.</p>
  <?php if (count($tvs) > 1): ?><form method="post"><?= csrf_field() . $ou() ?><button name="action" value="resetall" class="ghost">Reset all TVs</button></form><?php endif; ?>
</section>

<section class="card">
  <h2>Booking calendar</h2>
  <p class="muted small">Paste your calendar export link from Airbnb (Calendar → Availability → Connect calendars → Export) or VRBO (Calendar → Import/Export → Export). After every checkout your TVs go back to normal by themselves: Snowglass on, any guest pause cleared, your settings. Only the dates are used; guest names are never saved.</p>
  <form method="post" class="row"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="calendar">
    <label class="wide">Calendar link (.ics)<input name="ical_url" value="<?= h($o['ical_url']) ?>" placeholder="https://www.airbnb.ca/calendar/ical/....ics"></label>
    <label>Checkout time<input type="time" name="checkout_time" value="<?= h($o['checkout_time']) ?>"></label>
    <label>Time zone<select name="tz"><?php foreach (['America/Vancouver' => 'British Columbia', 'America/Edmonton' => 'Alberta', 'America/Toronto' => 'Eastern'] as $k => $v) echo '<option value="', $k, '"', $k === $o['tz'] ? ' selected' : '', '>', $v, '</option>'; ?></select></label>
    <label class="check"><input type="checkbox" name="auto_reset" value="1" <?= $o['auto_reset'] ? 'checked' : '' ?>> Reset TVs after each checkout</label>
    <button>Save calendar</button>
  </form>
  <?php if ($o['ical_url']):
    $cal = owner_calendar($o); $stays = json_decode($o['ical_stays'] ?: '[]', true) ?: [];
    $up = array_values(array_filter($stays, fn($x) => checkout_at($x['out'], $o['checkout_time'], $o['tz']) > time())); ?>
    <div class="cal">
      <?php if ($o['ical_error']): ?><p class="flash err">Last check failed: <?= h($o['ical_error']) ?></p><?php endif; ?>
      <p class="small"><?= $cal['current'] ? 'Guests are in now, checking out ' . h(when(checkout_at($cal['current']['out'], $o['checkout_time'], $o['tz']), $o['tz'])) . '.' : 'No guests in right now.' ?>
        <?= $cal['next'] && !$cal['current'] ? 'Next checkout ' . h(when($cal['next'], $o['tz'])) . '.' : '' ?>
        <span class="muted">Checked <?= h(ago($o['ical_fetched'] ? (int)$o['ical_fetched'] : null)) ?>.</span></p>
      <?php if ($up): ?><p class="small muted">Coming up: <?php echo h(implode(' · ', array_map(fn($x) => date('M j', strtotime($x['in'])) . '–' . date('M j', strtotime($x['out'])), array_slice($up, 0, 6)))); ?></p><?php endif; ?>
      <form method="post"><?= csrf_field() . $ou() ?><button name="action" value="calsync" class="ghost">Check calendar now</button></form>
    </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Your branding</h2>
  <form method="post" enctype="multipart/form-data" id="brand"><?= csrf_field() . $ou() ?>
    <input type="hidden" name="action" value="brand"><input type="hidden" name="qr_data" id="qr_data">
    <div class="grid2">
      <div>
        <label>Business name<input name="name" value="<?= h($o['name']) ?>" maxlength="80"></label>
        <label>Logo <small>(light artwork on a transparent background works best, about 900 × 120)</small>
          <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" id="logoIn"></label>
        <?php if ($o['logo']): ?><label class="check"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label><?php endif; ?>
        <label>Booking link<input name="link" id="link" value="<?= h($o['link']) ?>" placeholder="https://yourrental.com/book"></label>
        <label>Link text<input name="link_label" value="<?= h($o['link_label']) ?>" maxlength="60"></label>
        <label class="check"><input type="checkbox" name="show_qr" value="1" <?= $o['show_qr'] ? 'checked' : '' ?>> Show a QR code of the link on the TV, so guests can book on their phone</label>
        <label>Words beside the QR code<input name="qr_label" value="<?= h($o['qr_label']) ?>" maxlength="40"></label>
      </div>
      <div class="preview">
        <div class="pv-bar">
          <div class="pv-logo"><?php if ($o['logo']): ?><img id="logoPv" src="<?= h(file_url($o, $o['logo'])) ?>" alt=""><?php else: ?><img id="logoPv" alt="" hidden><span class="muted small" id="noLogo">No logo yet</span><?php endif; ?></div>
          <canvas id="qrPv" width="200" height="200"></canvas>
        </div>
        <p class="muted small">Preview: how your logo and QR code sit on the dark TV screen.</p>
      </div>
    </div>
    <button>Save branding</button>
  </form>
</section>

<section class="card">
  <h2>Hills</h2>
  <form method="post"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="hills">
    <p class="muted small">Guests step through these with the arrows on the remote.</p>
    <label class="check"><input type="checkbox" name="cams_only" value="1" id="camsOnly" <?= ($o['cams_only'] ?? 1) ? 'checked' : '' ?>> Only mountains with live webcams <small class="muted">(the others don't have webcams yet, so their screens aren't finished)</small></label>
    <div class="hills" id="hillPick">
      <?php foreach (SG_HILLS as $id => $nm): $cam = in_array($id, SG_CAM_HILLS, true); ?>
        <label class="check<?= $cam ? '' : ' nocam' ?>"><input type="checkbox" name="hills[]" value="<?= $id ?>" <?= in_array($id, $hills, true) ? 'checked' : '' ?>> <?= h($nm) ?><?= $cam ? ' <small class="muted">· webcams</small>' : '' ?></label>
      <?php endforeach; ?>
    </div>
    <p class="muted small" id="camsNote" hidden>Hills without webcams are skipped on the TV while this is on. If none of your hills has webcams, the TV shows all the hills that do.</p>
    <div class="row">
      <label>Start on<select name="hill"><?php foreach (SG_HILLS as $id => $nm) echo '<option value="', $id, '"', $id === $o['hill'] ? ' selected' : '', '>', h($nm), '</option>'; ?></select></label>
      <label class="check"><input type="checkbox" name="tour" value="1" <?= $o['tour'] ? 'checked' : '' ?>> Change hill by itself every 30 seconds</label>
    </div>
    <h2 style="margin-top:1.2rem">Resort news</h2>
    <p class="muted small">For hills whose resort publishes it (Big White so far).</p>
    <label class="check"><input type="checkbox" name="alerts" value="1" <?= $o['alerts'] ? 'checked' : '' ?>> Show the resort's alert bar (for example lift closures) across the top of the screen</label>
    <div class="row">
      <label class="check"><input type="checkbox" name="events" value="1" <?= $o['events'] ? 'checked' : '' ?>> Show the resort's upcoming events, taking turns with the conditions tiles</label>
      <label>Events starting within <small>(days)</small><input type="number" name="event_days" min="1" max="365" value="<?= (int)$o['event_days'] ?>"></label>
      <label>Events on the card<select name="event_count"><option value="2" <?= (int)$o['event_count'] !== 4 ? 'selected' : '' ?>>2 (larger)</option><option value="4" <?= (int)$o['event_count'] === 4 ? 'selected' : '' ?>>4 (compact)</option></select></label>
      <label class="check"><input type="checkbox" name="event_scroll" value="1" <?= $o['event_scroll'] ? 'checked' : '' ?>> Slowly scroll through all upcoming events</label>
    </div>
    <button>Save hills and news</button>
  </form>
</section>
<section class="card">
  <h2>Events for each hill</h2>
  <p class="muted small">Where the events card gets its events. <i>Default</i> uses Snowglass's source for that hill (Big White: the resort's calendar; Whistler: Tourism Whistler). You can paste your own link instead: a calendar (.ics) or a JSON events list.</p>
  <form method="post"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="evsrc">
    <?php $es = json_decode($o['event_sources'] ?: '{}', true) ?: [];
    foreach ($hills as $id):
      $v = array_key_exists($id, $es) ? $es[$id] : null;
      $kind = $v === null ? 'default' : ($v === false ? 'off' : ($v === 'resort' ? 'resort' : 'url')); ?>
      <div class="row" style="margin-bottom:.6rem">
        <label><?= h(SG_HILLS[$id]) ?><select name="src[<?= $id ?>]">
          <?php foreach (['default' => 'Default', 'resort' => 'Resort calendar', 'url' => 'My own link', 'off' => 'No events'] as $k => $lab) echo '<option value="', $k, '"', $k === $kind ? ' selected' : '', '>', $lab, '</option>'; ?>
        </select></label>
        <label class="wide" style="flex:3 1 320px">Link <small>(for “My own link”)</small><input name="src_url[<?= $id ?>]" value="<?= $kind === 'url' ? h($v) : '' ?>" placeholder="https://.../events.ics"></label>
      </div>
    <?php endforeach; ?>
    <button>Save event sources</button>
  </form>
</section>

<section class="card">
  <h2>Hill logos</h2>
  <p class="muted small">Optional: a picture shown in place of a hill's name (for example the resort's logo, light artwork on a transparent background). Hills without one show the name, like “Big White BC”.</p>
  <?php foreach (hill_logos($o) as $id => $f): ?>
    <form method="post" class="row" style="align-items:center;margin-bottom:.6rem"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="hilllogo"><input type="hidden" name="hill" value="<?= h($id) ?>">
      <span style="min-width:10rem"><?= h(SG_HILLS[$id]) ?></span>
      <span class="pv-bar" style="min-height:0;padding:.4rem .8rem"><img src="<?= h(file_url($o, $f)) ?>" alt="" style="max-height:40px"></span>
      <button name="remove" value="1" class="link">Remove</button>
    </form>
  <?php endforeach; ?>
  <form method="post" enctype="multipart/form-data" class="row add"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="hilllogo">
    <label>Hill<select name="hill"><?php foreach (SG_HILLS as $id => $nm) echo '<option value="', $id, '">', h($nm), '</option>'; ?></select></label>
    <label>Picture<input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required></label>
    <button>Upload</button>
  </form>
</section>

<section class="card">
  <h2>Maps</h2>
  <p class="muted small">Now and then the TV shows a map full screen, with your logo in the corner. A hill can have several maps (trail map, village map, Nordic trails…): they take turns, one each time. Upload a picture (JPG or PNG, landscape works best) or paste a link to one.</p>
  <?php foreach (owner_maps($o) as $id => $list): ?>
    <h3 class="small" style="margin:.8rem 0 .4rem"><?= h(SG_HILLS[$id]) ?></h3>
    <?php foreach ($list as $k => $m): $u = map_url($o, $m['file']); ?>
      <form method="post" class="row" style="align-items:center;margin-bottom:.5rem"><?= csrf_field() . $ou() ?>
        <input type="hidden" name="action" value="map"><input type="hidden" name="hill" value="<?= h($id) ?>"><input type="hidden" name="i" value="<?= $k ?>">
        <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" style="height:52px;width:92px;object-fit:cover;border-radius:6px"></a>
        <label style="flex:2 1 200px">Heading<input name="label" value="<?= h($m['label']) ?>" maxlength="40"></label>
        <button name="op" value="label" class="ghost">Save</button>
        <button name="op" value="up" class="link" <?= $k === 0 ? 'disabled' : '' ?> title="Show earlier">▲</button>
        <button name="op" value="down" class="link" <?= $k === count($list) - 1 ? 'disabled' : '' ?> title="Show later">▼</button>
        <button name="op" value="remove" class="link">Remove</button>
      </form>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <form method="post" enctype="multipart/form-data" class="row add"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="map"><input type="hidden" name="op" value="add">
    <label>Hill<select name="hill"><?php foreach (SG_HILLS as $id => $nm) echo '<option value="', $id, '">', h($nm), '</option>'; ?></select></label>
    <label>Heading<input name="label" placeholder="Trail map" maxlength="40"></label>
    <label>Picture<input type="file" name="map" accept="image/png,image/jpeg,image/webp"></label>
    <label>or link<input name="link" placeholder="https://…/map.jpg"></label>
    <button>Add map</button>
  </form>
  <form method="post" class="row add"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="mapset">
    <label>Show the map every <small>(minutes)</small><input type="number" name="map_every" min="0.5" max="60" step="0.5" value="<?= h(rtrim(rtrim(number_format($o['map_every'] / 60, 1), '0'), '.')) ?>"></label>
    <label>For <small>(seconds)</small><input type="number" name="map_seconds" min="5" max="120" value="<?= (int)$o['map_seconds'] ?>"></label>
    <label>Logos on the map<select name="map_logos"><option value="owner" <?= $o['map_logos'] !== 'both' ? 'selected' : '' ?>>Just mine</option><option value="both" <?= $o['map_logos'] === 'both' ? 'selected' : '' ?>>Mine and Snowglass</option></select></label>
    <button>Save maps</button>
  </form>
</section>

<section class="card">
  <h2>Screen</h2>
  <form method="post"><?= csrf_field() . $ou() ?><input type="hidden" name="action" value="screen">
    <div class="row">
      <label>Layout<select name="layout">
        <option value="live" <?= ($o['layout'] ?? 'live') === 'live' ? 'selected' : '' ?>>BigCams (big webcam, cards beside it)</option>
        <option value="retro" <?= ($o['layout'] ?? '') === 'retro' ? 'selected' : '' ?>>Retro TV (BigCams in an old wooden TV)</option>
        <option value="classic" <?= ($o['layout'] ?? '') === 'classic' ? 'selected' : '' ?>>Classic (scene, globe or frame, tiles)</option></select></label>
      <label>Webcam look <small>(Classic layout)</small><select name="look">
        <option value="globe" <?= $o['look'] !== 'frame' ? 'selected' : '' ?>>Snow globe</option>
        <option value="frame" <?= $o['look'] === 'frame' ? 'selected' : '' ?>>Picture frame (calmer)</option></select></label>
      <label>Panels take turns every <small>(seconds)</small><input type="number" name="swap_every" min="5" max="300" value="<?= (int)$o['swap_every'] ?>"></label>
      <label>Each webcam shows for <small>(seconds)</small><input type="number" name="cam_every" min="3" max="120" value="<?= (int)$o['cam_every'] ?>"></label>
      <label>Your logo and QR card <small>(every Nth turn; 0 = always on screen)</small><input type="number" name="ad_every" min="0" max="20" value="<?= (int)$o['ad_every'] ?>"></label>
    </div>
    <button style="margin-top:1rem">Save screen</button>
  </form>
</section>
<script src="assets/qrcode.js"></script>
<script src="assets/app.js?4"></script>
<script src="assets/screen.js?1"></script>
<?php page_foot();
