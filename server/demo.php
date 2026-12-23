<?php
// Free demo, no account: a real Snowglass TV page (tv.html?demo=1) in a small TV, with the visitor's own rental
// name, logo, mountain and layout. Nothing is sent to the server; "Put this on my TV" carries it into sign-up.
require __DIR__ . '/inc/bootstrap.php';
$tv = cfg('tv_page') . '?demo=1&setup=0&remote=0&swapsec=10&hill=bigwhite&hills=' . implode(',', SG_CAM_HILLS);
page_head('Try it on your rental\'s TV');
?>
<style>
.top{position:static}
.demo{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:1.3rem;align-items:start}
.demo h1{margin-bottom:.3rem}
.tvbox{position:sticky;top:.6rem;z-index:1}
.tvset{position:relative;aspect-ratio:16/9;border:8px solid #05080f;border-radius:14px;background:#05080f;box-shadow:0 14px 40px #000a;overflow:hidden}
.tvset p{position:absolute;inset:0;display:grid;place-items:center;margin:0;color:var(--muted);text-align:center}
.tvset iframe{position:absolute;left:0;top:0;width:960px;height:540px;border:0;transform-origin:0 0}
.tvbar{display:flex;justify-content:space-between;align-items:center;gap:.8rem;margin:.6rem 0 0}
.tvbar p{margin:0}.tvbar button{flex:none}
#small{display:none}
body.big{overflow:hidden}
body.big .tvbox{position:static}
body.big .tvset{position:fixed;inset:0;z-index:20;border:0;border-radius:0;aspect-ratio:auto;background:#000}
body.big #small{display:block;position:fixed;z-index:21;right:max(12px,env(safe-area-inset-right));bottom:max(12px,env(safe-area-inset-bottom))}
.pick{display:flex;flex-wrap:wrap;gap:.5rem;margin:.3rem 0 1rem}
.pick label{position:relative;margin:0}
.pick input{position:absolute;opacity:0;inset:0;width:100%;height:100%;margin:0;cursor:pointer}
.pick span{display:block;min-height:44px;padding:.6rem .9rem;border:1px solid var(--line);border-radius:99px;color:var(--ink);background:#0b1426}
.pick input:checked+span{background:var(--accent);border-color:var(--accent);color:#06203a;font-weight:600}
.pick input:focus-visible+span{outline:2px solid var(--accent);outline-offset:2px}
fieldset{border:0;padding:0;margin:0}legend{padding:0;font-size:.92rem;color:var(--muted)}
.go{display:block;text-align:center}
@media(max-width:820px){main{padding:1rem}.demo{gap:1rem}}
@media(max-width:620px),(max-width:820px) and (orientation:portrait){.demo{grid-template-columns:minmax(0,1fr)}.tvbox{top:0;margin:0 -1rem;padding:.6rem 1rem;background:var(--bg);box-shadow:0 8px 16px #0008}}
</style>
<h1>See it with your rental's name</h1>
<p class="muted">Free, no account needed. This is the real TV screen, with live webcams.</p>
<div class="demo">
  <div class="tvbox">
    <div class="tvset" id="set"><p>Starting the TV…</p><iframe id="tv" title="Snowglass TV demo" data-src="<?= h($tv) ?>"></iframe></div>
    <button type="button" id="small">Close</button>
    <div class="tvbar"><p class="muted small">On your TV, your card takes turns with the other cards.</p><button type="button" class="ghost" id="bigger">Bigger</button></div>
  </div>
  <form class="card" id="demo">
    <label>Your rental's name<input name="name" maxlength="80" placeholder="Snowy Pines Lodge" autocomplete="organization"></label>
    <label>Your logo <small>(optional)</small><input type="file" id="logo" accept="image/png,image/jpeg,image/webp"></label>
    <p class="flash err" id="logoErr" role="alert" hidden></p>
    <p id="noLogo" hidden><button type="button" class="link">Remove logo</button></p>
    <fieldset><legend>Mountain</legend><div class="pick">
      <?php foreach (SG_CAM_HILLS as $i => $id): ?><label><input type="radio" name="hill" value="<?= $id ?>" <?= $i ? '' : 'checked' ?>><span><?= h(SG_HILLS[$id]) ?></span></label><?php endforeach; ?>
    </div></fieldset>
    <fieldset><legend>Layout</legend><div class="pick">
      <?php foreach (['live' => 'BigCams', 'retro' => 'Retro TV', 'classic' => 'Classic'] as $k => $v): ?><label><input type="radio" name="layout" value="<?= $k ?>" <?= $k === 'live' ? 'checked' : '' ?>><span><?= $v ?></span></label><?php endforeach; ?>
    </div></fieldset>
    <a class="btn go" href="signup.php?demo=1">Put this on my TV</a>
    <p class="muted small" style="margin:.8rem 0 0">Next: a free account, then the app on your Android TV, Google TV or Fire TV.</p>
  </form>
</div>
<script src="assets/qrcode.js"></script>
<script src="assets/demo.js?1"></script>
<?php page_foot();
