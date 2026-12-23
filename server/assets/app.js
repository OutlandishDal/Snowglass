// Owner dashboard: live preview of the logo and the booking-link QR code; the QR code is
// drawn here (qrcode.js, MIT) and sent with the form as a PNG, so the server needs no QR library.
(function () {
  var link = document.getElementById('link'), cv = document.getElementById('qrPv'),
      out = document.getElementById('qr_data'), form = document.getElementById('brand');
  if (!link || !cv) return;
  function draw() {
    var v = link.value.trim(), g = cv.getContext('2d');
    g.clearRect(0, 0, cv.width, cv.height);
    if (!v) { cv.hidden = true; return ''; }
    if (!/^https?:\/\//i.test(v)) v = 'https://' + v;
    var q = qrcode(0, 'M'); q.addData(v); q.make();
    var n = q.getModuleCount(), quiet = 2, cell = Math.floor(cv.width / (n + quiet * 2)),
        off = Math.floor((cv.width - cell * n) / 2);
    g.fillStyle = '#fff'; g.fillRect(0, 0, cv.width, cv.height);
    g.fillStyle = '#000';
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c)) g.fillRect(off + c * cell, off + r * cell, cell, cell);
    cv.hidden = false;
    // a bigger copy for the TV, crisp at any size
    var big = document.createElement('canvas'), bc = Math.max(8, Math.floor(600 / (n + quiet * 2))),
        size = bc * (n + quiet * 2), bg = big.getContext('2d');
    big.width = big.height = size;
    bg.fillStyle = '#fff'; bg.fillRect(0, 0, size, size); bg.fillStyle = '#000';
    for (r = 0; r < n; r++) for (c = 0; c < n; c++) if (q.isDark(r, c)) bg.fillRect((c + quiet) * bc, (r + quiet) * bc, bc, bc);
    return big.toDataURL('image/png');
  }
  link.addEventListener('input', draw);
  draw();
  form.addEventListener('submit', function () { out.value = draw() || ''; });
  var li = document.getElementById('logoIn'), pv = document.getElementById('logoPv'), none = document.getElementById('noLogo');
  if (li && pv) li.addEventListener('change', function () {
    var f = li.files && li.files[0]; if (!f) return;
    pv.src = URL.createObjectURL(f); pv.hidden = false; if (none) none.hidden = true;
  });
})();

// Hills card: with "Only mountains with live webcams" ticked, grey out the hills without webcams and show the note
(function () {
  var c = document.getElementById('camsOnly'), p = document.getElementById('hillPick'), n = document.getElementById('camsNote');
  if (!c || !p) return;
  function f() { p.classList.toggle('camsonly', c.checked); if (n) n.hidden = !c.checked; }
  c.addEventListener('change', f); f();
})();

// Every card has its own Save button and saving reloads the page. So nothing typed in another card gets lost:
// saving one settings card first saves the other changed ones too. Anything else half filled in (a TV code, an
// upload) makes the browser ask before the page is left.
(function () {
  var SETTINGS = { tv: 1, calendar: 1, brand: 1, hills: 1, evsrc: 1, mapset: 1, screen: 1 };
  var forms = [].slice.call(document.querySelectorAll('main form')), busy = false;
  if (!forms.length || !window.fetch || !window.FormData || !window.DOMParser) return;
  function kind(f) { var a = f.querySelector('input[type=hidden][name=action]'); return a ? a.value : ''; }
  function snap(f) {
    return [].map.call(f.querySelectorAll('input:not([type=hidden]),select,textarea'), function (e) {
      return e.type === 'checkbox' || e.type === 'radio' ? e.checked : e.value;
    }).join('\n');
  }
  forms.forEach(function (f) { f.sgWas = snap(f); });
  function changed(f) { return snap(f) !== f.sgWas; }
  function say(form, text) {
    var p = document.getElementById('saveErr') || document.createElement('p');
    p.id = 'saveErr'; p.className = 'flash err'; p.setAttribute('role', 'alert'); p.textContent = text;
    form.parentNode.insertBefore(p, form); p.scrollIntoView({ block: 'center' });
  }
  function save(f) {
    // lets the branding card draw its QR code into the form, as it does on a normal save
    f.dispatchEvent(new Event('submit', { cancelable: true }));
    return fetch(location.href, { method: 'POST', body: new FormData(f), credentials: 'same-origin' }).then(function (r) {
      return r.text().then(function (t) {
        var d = new DOMParser().parseFromString(t, 'text/html'), e = d.querySelector('main > .flash.err');
        if (e) throw { form: f, text: e.textContent };
        if (!r.ok || !d.querySelector('main > .flash')) throw { form: f, text: 'This card could not be saved. Reload the page and try again.' };
        f.sgWas = snap(f);
      });
    });
  }
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented) return;
    if (busy) { e.preventDefault(); return; }
    var others = SETTINGS[kind(form)] ? forms.filter(function (f) { return f !== form && SETTINGS[kind(f)] && changed(f); }) : [];
    if (!others.length) { form.sgWas = snap(form); return; }
    e.preventDefault();
    var bad = others.filter(function (f) { return !f.checkValidity(); })[0];
    if (bad) { bad.reportValidity(); return; }
    busy = true;
    others.reduce(function (p, f) { return p.then(function () { return save(f); }); }, Promise.resolve()).then(function () {
      busy = false; form.sgWas = snap(form);
      form.dispatchEvent(new Event('submit', { cancelable: true })); form.submit();
    }).catch(function (x) {
      busy = false;
      say(x && x.form || form, x && x.text || 'Could not reach Snowglass, so nothing more was saved. Check your connection and try again.');
    });
  });
  window.addEventListener('beforeunload', function (e) { if (forms.some(changed)) { e.preventDefault(); e.returnValue = ''; } });
})();
