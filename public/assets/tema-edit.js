/* Tema düzenleyici (Yönetim → Görünüm → Temalar): renk seçici ↔ hex alanı eşleme, CANLI önizleme (iframe'e değişken yazar), WCAG AA kontrast uyarısı.
   Kontrast/karışım formülleri app/lib/theme.php ile AYNIDIR. Çevrilmiş iletiler sunucudan JSON (#tm-data) ile gelir. */
(function () {
  'use strict';
  var dEl = document.getElementById('tm-data'), form = document.getElementById('tema-form'), fr = document.getElementById('tm-frame');
  if (!dEl || !form || !fr) return;
  var D = JSON.parse(dEl.textContent), dirty = false, raf = 0;
  var list = document.getElementById('tm-aa'), sum = document.getElementById('tm-aa-sum'), warn = document.getElementById('tm-aa-warn');

  function norm(h) {
    h = String(h || '').trim().toLowerCase();
    if (/^#[0-9a-f]{3}$/.test(h)) h = '#' + h[1] + h[1] + h[2] + h[2] + h[3] + h[3];
    return /^#[0-9a-f]{6}$/.test(h) ? h : null;
  }
  function rgb(h) { return [parseInt(h.substr(1, 2), 16), parseInt(h.substr(3, 2), 16), parseInt(h.substr(5, 2), 16)]; }
  function hex(c) { return '#' + c.map(function (v) { return ('0' + v.toString(16)).slice(-2); }).join(''); }
  function lin(v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }
  function lum(c) { return 0.2126 * lin(c[0]) + 0.7152 * lin(c[1]) + 0.0722 * lin(c[2]); }
  function ratio(a, b) { var l1 = lum(a), l2 = lum(b); if (l1 < l2) { var t = l1; l1 = l2; l2 = t; } return (l1 + 0.05) / (l2 + 0.05); }
  function mix(a, p, b) { return [0, 1, 2].map(function (i) { return Math.round(a[i] * p / 100 + b[i] * (100 - p) / 100); }); }
  function $$(s) { return Array.prototype.slice.call(form.querySelectorAll(s)); }

  // formdaki güncel değerler: renk → '#rrggbb' (geçersizse null), ölçü → 'Npx', yazı tipi → yığın, gölge → metin
  function vals() {
    var v = {};
    $$('[data-var]').forEach(function (el) {
      var n = el.getAttribute('data-var');
      if (el.type === 'color') return;
      if (el.classList.contains('tm-hex')) v[n] = norm(el.value);
      else if (el.classList.contains('tm-range')) v[n] = el.value + 'px';
      else if (el.tagName === 'SELECT') { var o = el.options[el.selectedIndex]; v[n] = (o && o.getAttribute('data-stack')) || (o && o.value) || ''; }
      else v[n] = el.value;
    });
    return v;
  }
  function modeNow() { var m = form.querySelector('input[name=mod]:checked'); return m ? m.value : 'light'; }

  function apply() {
    var doc; try { doc = fr.contentDocument; } catch (e) { return; }
    if (!doc || !doc.documentElement || !doc.body) return;
    var root = doc.documentElement, v = vals();
    Object.keys(v).forEach(function (k) { if (v[k]) root.style.setProperty(k, v[k]); });
    root.style.colorScheme = modeNow(); root.setAttribute('data-mode', modeNow());
  }

  function contrast() {
    var v = vals(), der = {};
    Object.keys(D.derived).forEach(function (n) {
      var d = D.derived[n]; if (v[d[1]] && v[d[2]]) der[n] = hex(mix(rgb(v[d[1]]), d[0], rgb(v[d[2]])));
    });
    var col = function (k) { return k.charAt(0) === '-' ? v[k] : der[k]; };
    var bad = 0; list.innerHTML = '';
    D.pairs.forEach(function (p) {
      var f = col(p[1]), b = col(p[2]); if (!f || !b) return;
      var r = ratio(rgb(f), rgb(b)); if (r >= p[3]) return;
      bad++;
      var li = document.createElement('li'); li.className = 'bad';
      var sw = document.createElement('span'); sw.className = 'tm-sw'; sw.textContent = 'Aa'; sw.style.color = f; sw.style.background = b;
      var tx = document.createElement('span'); tx.appendChild(document.createTextNode(p[0] + ' — '));
      var bb = document.createElement('b'); bb.textContent = (Math.round(r * 100) / 100).toString().replace('.', ',') + ':1'; tx.appendChild(bb);
      li.appendChild(sw); li.appendChild(tx); list.appendChild(li);
    });
    if (!bad) { var ok = document.createElement('li'); ok.className = 'ok'; ok.textContent = '✓ ' + D.t.ok; list.appendChild(ok); sum.textContent = ''; if (warn) { warn.hidden = true; warn.textContent = ''; } }
    else { sum.textContent = D.t.bad.replace('{n}', String(bad)); if (warn) { warn.hidden = false; warn.textContent = '⚠ ' + D.t.bad.replace('{n}', String(bad)); } }
  }

  function schedule() { if (raf) return; raf = requestAnimationFrame(function () { raf = 0; apply(); contrast(); }); }

  form.addEventListener('input', function (e) {
    var el = e.target, n = el.getAttribute('data-var');
    if (el.classList.contains('tm-pick')) {
      var t = form.querySelector('.tm-hex[data-var="' + n + '"]'); if (t) { t.value = el.value; t.classList.remove('bad'); }
    } else if (el.classList.contains('tm-hex')) {
      var h = norm(el.value); el.classList.toggle('bad', !h && el.value !== '');
      var p = form.querySelector('.tm-pick[data-var="' + n + '"]'); if (p && h) p.value = h;
    } else if (el.classList.contains('tm-range')) {
      var o = el.parentNode.querySelector('.tm-out'); if (o) o.textContent = el.value + 'px';
    } else if (el.classList.contains('tm-shsel')) {
      var tx = form.querySelector('.tm-shtxt'); if (tx && el.value) tx.value = el.value;
    } else if (el.classList.contains('tm-shtxt')) {
      var sel = form.querySelector('.tm-shsel'); if (sel) { sel.value = ''; for (var i = 0; i < sel.options.length; i++) if (sel.options[i].value === el.value) sel.selectedIndex = i; }
    }
    dirty = true; schedule();
  });
  form.addEventListener('change', function () { dirty = true; schedule(); });
  form.addEventListener('submit', function () { dirty = false; });
  fr.addEventListener('load', schedule);
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = D.t.leave; } });
  schedule();
})();
