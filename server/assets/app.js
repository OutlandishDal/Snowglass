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
