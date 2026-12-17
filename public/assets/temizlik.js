// YBS Forum — Üye temizliği (yönetim paneli): toplu seçim, satır menüsü, onay penceresi açma (modal.js sözleşmesi) ve yazılı onay (SİL).
// Metin içermez: tüm iletiler sunucudan gelir (data-neterr özniteliği ya da JSON `error`). JavaScript kapalıyken formlar düz gönderilir; sunucu onay SAYFASINA yönlendirir.
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // ---- toplu seçim: sayaç + düğmelerin etkinliği
  function rows() { return $$('input[data-ucl-row]:not(:disabled)'); }
  function sync() {
    var bar = $('[data-ucl-bar]'); if (!bar) return;
    var n = rows().filter(function (c) { return c.checked; }).length, scope = $('[data-ucl-scope]', bar), all = scope && scope.checked;
    $$('[data-ucl-n]', bar).forEach(function (el) { el.textContent = n; });
    $$('[data-ucl-need]', bar).forEach(function (b) { b.disabled = !(n > 0 || all); });
    var h = $('[data-ucl-all]'); if (h) { var r = rows(); h.checked = r.length > 0 && n === r.length; h.indeterminate = n > 0 && n < r.length; }
  }
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t.matches && t.matches('[data-ucl-all]')) { rows().forEach(function (c) { c.checked = t.checked; }); sync(); return; }
    if (t.matches && t.matches('[data-ucl-row],[data-ucl-scope]')) sync();
  });

  // ---- satır işlemleri menüsü: fixed konum (tablo kaydırma kutusu kesmesin), dışarı tıklayınca / kaydırınca kapanır
  function closeMenus(except) { $$('details.ucl-menu[open]').forEach(function (d) { if (d !== except) d.open = false; }); }
  document.addEventListener('toggle', function (e) {
    var d = e.target; if (!d || !d.matches || !d.matches('details.ucl-menu') || !d.open) return;
    closeMenus(d);
    var s = $('summary', d), p = $('.ucl-pop', d); if (!s || !p) return;
    var r = s.getBoundingClientRect(), h = p.offsetHeight || 220, below = window.innerHeight - r.bottom;
    p.style.left = 'auto'; p.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
    p.style.top = (below > h + 10 ? r.bottom + 4 : Math.max(8, r.top - h - 4)) + 'px';
  }, true);
  document.addEventListener('click', function (e) { if (!e.target.closest || !e.target.closest('details.ucl-menu')) closeMenus(null); });
  window.addEventListener('scroll', function () { closeMenus(null); }, true);
  window.addEventListener('resize', function () { closeMenus(null); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenus(null); });

  // ---- işlem düğmesi → plan (JSON) → onay penceresi (modal.js)
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f.matches || !f.matches('form[data-ucl]')) return;
    var sub = e.submitter; if (!sub || sub.name !== 'act') return;
    if (!(window.YBS && YBS.modal && window.fetch && window.FormData)) return;          // betikler yoksa düz gönderim: sunucu onay sayfasına yönlendirir
    e.preventDefault();
    if (sub.getAttribute('data-busy')) return;
    var fd = new FormData(f); if (!fd.has(sub.name)) fd.append(sub.name, sub.value); else fd.set(sub.name, sub.value);
    var url = sub.getAttribute('formaction') || f.getAttribute('action'), d = sub.closest('details'); if (d) d.open = false;
    sub.setAttribute('data-busy', '1');
    fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
      .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (x) { return { ok: false, error: f.getAttribute('data-neterr') || '' }; } }); })
      .then(function (j) {
        sub.removeAttribute('data-busy');
        if (j && j.ok && j.modal) { YBS.modal.open(j.modal, sub, j.title || ''); return; }
        var m = (j && (j.error || j.msg)) || f.getAttribute('data-neterr') || '';
        if (j && j.reload) { YBS.toast && YBS.toast(m, 'err'); setTimeout(function () { location.reload(); }, 1200); return; }
        if (j && j.login) { location.href = '/giris/?git=' + encodeURIComponent(location.pathname + location.search); return; }
        if (YBS.toast) YBS.toast(m, 'err'); else location.reload();
      }, function () { sub.removeAttribute('data-busy'); if (YBS.toast) YBS.toast(f.getAttribute('data-neterr') || '', 'err'); });
  });

  // ---- onay penceresi: yazılı onay (SİL) zorunluysa gönder düğmesi kilitli kalır
  function norm(s) { return String(s || '').trim().replace(/[İıi]/g, 'I').toUpperCase(); }
  function dlgSync(f) {
    var typed = $('[data-ucl-typed]', f), btn = $('[data-ucl-submit]', f); if (!typed || !btn) return;
    var del = $('input[data-ucl-content]:checked', f), need = (parseInt(f.getAttribute('data-count') || '0', 10) >= 2) || (del && del.value === 'delete');
    var v = norm(typed.value), ok = v !== '' && (v === 'SIL' || v === 'DELETE' || v === norm(typed.getAttribute('placeholder')));      // sunucudaki ucl_typed_ok ile aynı kural: SİL / DELETE / geçerli dildeki sözcük // i18n-ok
    btn.disabled = !!(need && !ok); typed.required = !!need;
    var hint = $('[data-ucl-typed-hint]', f); if (hint) hint.style.fontWeight = need ? '600' : '';
  }
  function dlgInit(root) { $$('form[data-ucl-dlg]', root || document).forEach(dlgSync); }
  document.addEventListener('input', function (e) { var f = e.target.closest && e.target.closest('form[data-ucl-dlg]'); if (f) dlgSync(f); });
  document.addEventListener('change', function (e) { var f = e.target.closest && e.target.closest('form[data-ucl-dlg]'); if (f) dlgSync(f); });
  window.YBS = window.YBS || {}; YBS.inits = YBS.inits || []; YBS.inits.push(dlgInit);       // modal.js her pencere içeriğinden sonra YBS.init → bu
  document.addEventListener('DOMContentLoaded', function () { sync(); dlgInit(document); });
  sync();
})();
