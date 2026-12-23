// "See this TV" on the dashboard: asks the TV for a picture of its screen and keeps it fresh while it is open.
// It stops by itself after two minutes, or while the page is hidden, so a forgotten tab doesn't keep a TV busy.
(function () {
  var EVERY = 3000, LIMIT = 120000, open = null;
  function remember(id) { try { if (id) sessionStorage.setItem('sgSee', id); else sessionStorage.removeItem('sgSee'); } catch (e) {} }
  function remembered() { try { return sessionStorage.getItem('sgSee'); } catch (e) { return null; } }
  function ago(s) {
    if (s < 10) return 'just now';
    if (s < 90) return Math.round(s) + ' seconds ago';
    if (s < 5400) return Math.round(s / 60) + ' minutes ago';
    if (s < 129600) return Math.round(s / 3600) + ' hours ago';
    return Math.round(s / 86400) + ' days ago';
  }
  [].forEach.call(document.querySelectorAll('.see'), function (box) {
    var btn = box.querySelector('.see-btn'), pane = box.querySelector('.see-pane'), img = box.querySelector('img'),
        link = box.querySelector('.see-pic'), msg = box.querySelector('.see-msg'), more = box.querySelector('.see-more'),
        id = box.getAttribute('data-tv'), timer = 0, run = 0, began = 0, shown = 0;
    if (!btn) return;
    function say(t) { if (msg.textContent !== t) msg.textContent = t; }
    function ask(mine) {
      if (mine !== run) return;
      if (Date.now() - began > LIMIT) { say('Paused. The picture above is no longer updating.'); more.hidden = false; return; }
      if (document.hidden) { timer = setTimeout(function () { ask(mine); }, EVERY); return; }
      var d = new FormData();
      d.append('tv', id); d.append('csrf', box.getAttribute('data-csrf'));
      fetch('screen.php', { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) {
        if (r.status === 401 || r.status === 400) throw 'You have been signed out. Reload this page and sign in again.';
        if (!r.ok) throw '';
        return r.json();
      }).then(function (s) {
        if (mine !== run) return;
        if (s.at && s.at !== shown) {
          var u = 'screen.php?tv=' + id + '&at=' + s.at, next = new Image();
          next.onload = function () { if (mine === run) { img.src = u; link.href = u; link.hidden = false; shown = s.at; tell(s); } };
          next.src = u;
        }
        tell(s);
        timer = setTimeout(function () { ask(mine); }, EVERY);
      }).catch(function (e) {
        if (mine !== run) return;
        say(typeof e === 'string' && e ? e : 'Could not reach Snowglass. Trying again…');
        if (typeof e !== 'string' || !e) timer = setTimeout(function () { ask(mine); }, EVERY);
      });
    }
    function tell(s) {
      var pill = box.parentNode.querySelector('.pill.live'); // keep the label beside the TV's name in step
      if (pill) pill.textContent = s.onScreen ? 'On screen now' : 'Snowglass is on';
      var age = s.now - shown, old = shown ? ' The picture above was taken ' + ago(age) + '.' : '';
      if (!s.onScreen) say('Snowglass isn\'t on this TV\'s screen right now. The TV may be off or showing something else.' + old);
      else if (!shown || age > 30) say('Asking the TV for a picture. This takes up to 20 seconds.' + old);
      else say('This is what the TV is showing. Picture taken ' + ago(age) + '.');
    }
    function start() {
      if (open && open !== stop) open();
      open = stop; remember(id);
      pane.hidden = false; more.hidden = true; btn.textContent = 'Hide the picture'; btn.setAttribute('aria-expanded', 'true');
      say('Asking the TV for a picture…');
      began = Date.now(); run++; clearTimeout(timer); ask(run);
    }
    function stop() {
      run++; clearTimeout(timer); open = null; remember(null);
      pane.hidden = true; btn.textContent = 'See this TV'; btn.setAttribute('aria-expanded', 'false');
    }
    btn.addEventListener('click', function () { if (pane.hidden) start(); else stop(); });
    more.addEventListener('click', start);
    // Reset and Reload save and reload this page: open the picture again, so the owner sees the TV change
    if (remembered() === id) start();
  });
})();
