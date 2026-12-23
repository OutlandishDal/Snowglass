// Demo page: sends the visitor's choices to the TV in the frame, and keeps them on this device for sign-up.
(function () {
  var tv = document.getElementById('tv'), set = document.getElementById('set'), form = document.getElementById('demo'),
      file = document.getElementById('logo'), err = document.getElementById('logoErr'), noLogo = document.getElementById('noLogo'),
      origin = new URL(tv.dataset.src, location.href).origin, ready = false, timer = 0, d = { name: '', logo: '', hill: 'bigwhite', layout: 'live' };
  try { var old = JSON.parse(localStorage.getItem('sgDemo') || 'null'); if (old) for (var k in d) if (typeof old[k] === 'string') d[k] = old[k]; } catch (e) {}

  var qr = (function () { // the QR on the demo TV opens this page
    var q = qrcode(0, 'M'); q.addData('https://snowglasstv.com/demo.php'); q.make();
    var n = q.getModuleCount(), c = document.createElement('canvas'), g = c.getContext('2d'); c.width = c.height = (n + 4) * 8;
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.fillStyle = '#000';
    for (var y = 0; y < n; y++) for (var x = 0; x < n; x++) if (q.isDark(y, x)) g.fillRect((x + 2) * 8, (y + 2) * 8, 8, 8);
    return c.toDataURL('image/png');
  })();

  function keep() { try { localStorage.setItem('sgDemo', JSON.stringify(d)); } catch (e) {} }
  function send() {
    if (ready) tv.contentWindow.postMessage({ sgDemo: { name: d.name.trim() || 'Snowy Pines Lodge', logo: d.logo, hill: d.hill, layout: d.layout, qr: qr } }, origin);
  }
  function show() {
    form.elements.name.value = d.name; noLogo.hidden = !d.logo;
    ['hill', 'layout'].forEach(function (k) {
      var r = [].filter.call(form.elements[k], function (x) { return x.value === d[k]; })[0];
      if (r) r.checked = true; else d[k] = form.elements[k].value;
    });
  }
  function fit() { // the TV is always 960 x 540 inside, scaled to the space; "Bigger" on an upright phone turns it sideways
    var W = set.clientWidth, H = set.clientHeight, big = document.body.classList.contains('big'), turn = big && H > W,
        s = turn ? Math.min(H / 960, W / 540) : Math.min(W / 960, H / 540);
    tv.style.transform = turn
      ? 'translate(' + (W + 540 * s) / 2 + 'px,' + (H - 960 * s) / 2 + 'px) rotate(90deg) scale(' + s + ')'
      : 'translate(' + (W - 960 * s) / 2 + 'px,' + (H - 540 * s) / 2 + 'px) scale(' + s + ')';
  }
  function big(on) {
    document.body.classList.toggle('big', on); fit();
    document.getElementById(on ? 'small' : 'bigger').focus();
  }

  window.addEventListener('message', function (e) {
    if (e.source === tv.contentWindow && e.origin === origin && e.data && e.data.sgDemoReady) { ready = true; send(); }
  });
  form.addEventListener('submit', function (e) { e.preventDefault(); });
  form.addEventListener('input', function (e) {
    if (e.target === file) return;
    d.name = form.elements.name.value; d.hill = form.elements.hill.value; d.layout = form.elements.layout.value; keep();
    clearTimeout(timer); timer = setTimeout(send, 250);
  });
  file.addEventListener('change', function () {
    var f = file.files && file.files[0]; if (!f) return;
    var img = new Image(), url = URL.createObjectURL(f);
    img.onload = function () { // smaller copy, as PNG so see-through logos stay see-through
      var s = Math.min(1, 900 / img.naturalWidth, 400 / img.naturalHeight), c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(img.naturalWidth * s)); c.height = Math.max(1, Math.round(img.naturalHeight * s));
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
      d.logo = c.toDataURL('image/png'); err.hidden = true; keep(); show(); send();
    };
    img.onerror = function () { URL.revokeObjectURL(url); err.textContent = 'That file isn\'t a picture we can use. Try a PNG or JPG.'; err.hidden = false; };
    img.src = url;
  });
  noLogo.addEventListener('click', function () { d.logo = ''; file.value = ''; keep(); show(); send(); });
  document.getElementById('bigger').addEventListener('click', function () { big(true); });
  document.getElementById('small').addEventListener('click', function () { big(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.body.classList.contains('big')) big(false); });
  window.addEventListener('resize', fit);
  show(); fit(); tv.src = tv.dataset.src;
})();
