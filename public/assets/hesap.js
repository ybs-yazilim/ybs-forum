// Hesabınız (hesap alanı) — davranışlar: mobil menü, avatarı yerinde yükleme (anlık önizleme), bağlı onay kutuları, «Değiştir» açma, onay sorusu,
// yerinde güncelleme geri çağrıları (data-done). Bağımlılık yok. ajax.js (YBS.submit / handle / toast) ve modal.js ile birlikte çalışır; olay delegasyonu kullanır,
// bu yüzden yerinde değişen bloklarda da çalışır. layout.php'ye (defer) bağlıdır; yalnızca hesap sayfalarında ([data-hs]) bir şey yapar.
(function () {
  'use strict';
  var YBS = window.YBS = window.YBS || {};
  YBS.on = YBS.on || {}; YBS.inits = YBS.inits || [];
  var root = document.documentElement;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function toast(m, t) { if (YBS.toast) YBS.toast(m, t); else window.alert(m); }

  // ---- bağlı kutular: üst kutu kapalıysa alt kutular kapanır
  function syncSub(parent) {
    var sub = document.getElementById(parent.getAttribute('data-hs-toggles')); if (!sub) return;
    var on = parent.checked; sub.classList.toggle('is-off', !on);
    $$('input[type=checkbox]', sub).forEach(function (c) { c.disabled = !on; });
  }
  // ---- başlangıç / yerinde değişen blok sonrası: JavaScript varken «Değiştir» ile açılan alanlar kapalı başlar
  function init(scope) {
    scope = scope && scope.querySelectorAll ? scope : document;
    $$('[data-hs-hide]', scope).forEach(function (el) { if (!el.__hs) { el.__hs = 1; el.hidden = true; } });
    $$('input[data-hs-toggles]', scope).forEach(syncSub);
  }
  // sayfa açılışında gösterilen okunmamış bildirimler sunucuda okundu sayıldı → başlıktaki zil rozeti de düşer
  function alertsSeen() {
    var s = $('#hs-alerts'), n = s ? parseInt(s.getAttribute('data-hs-seen') || '0', 10) : 0; if (!n) return;
    ['.ibtn[data-pop="alerts"] .ibadge', '[data-hs-badge="bildirimler"]'].forEach(function (sel) {
      var b = $(sel); if (!b) return;
      var left = (parseInt(b.textContent, 10) || 0) - n;
      if (left > 0) b.textContent = left; else if (b.parentNode) b.parentNode.removeChild(b);
    });
    s.removeAttribute('data-hs-seen');
  }
  function boot() { if (!$('[data-hs]')) return; root.classList.add('hs-js'); init(document); alertsSeen(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
  YBS.inits.push(function (el) { if ($('[data-hs]')) init(el); });

  document.addEventListener('change', function (e) { var t = e.target; if (t.matches && t.matches('input[data-hs-toggles]')) syncSub(t); });

  // ---- tıklamalar: mobil menü, «Değiştir» (kullanıcı adı alanını aç)
  document.addEventListener('click', function (e) {
    var tg = e.target.closest ? e.target.closest('[data-hs-navtoggle]') : null;
    if (tg) {
      var nav = document.getElementById('hs-nav');
      if (nav) { var open = nav.classList.toggle('open'); tg.setAttribute('aria-expanded', open ? 'true' : 'false'); }
      return;
    }
    var r = e.target.closest ? e.target.closest('[data-hs-reveal]') : null;
    if (r) {
      var t = document.getElementById(r.getAttribute('data-hs-reveal')); if (!t) return;
      e.preventDefault(); t.hidden = !t.hidden; r.setAttribute('aria-expanded', t.hidden ? 'false' : 'true');
      if (!t.hidden) { var i = $('input,select,textarea', t); if (i) { i.focus(); try { i.select(); } catch (x) {} } }
    }
  });

  // ---- hesap sayfalarındaki AJAX'sız formlarda data-confirm (ajax.js yalnızca form[data-ajax] için sorar): hesabı kapat, bağlantıyı kaldır …
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.matches || !f.matches('form[data-confirm]:not([data-ajax])') || !f.closest('[data-hs]')) return;
    if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault();
  }, true);

  // ---- avatar: resme tıklayınca dosya seçilir → anında önizleme + yerinde yükleme (hata olursa eski resim geri gelir)
  var IMG_OK = /^image\/(jpeg|png|gif|webp)$/;
  document.addEventListener('change', function (e) {
    var inp = e.target; if (!inp.matches || !inp.matches('input[data-hs-avatar]')) return;
    var f = inp.files && inp.files[0]; if (!f) return;
    if (!IMG_OK.test(f.type)) { toast(YBS.t('Geçerli bir resim seçin (JPG, PNG, GIF veya WebP).'), 'err'); inp.value = ''; return; }
    if (f.size > 5 * 1048576) { toast(YBS.t('Resim en fazla 5 MB olabilir.'), 'err'); inp.value = ''; return; }
    var form = document.getElementById(inp.getAttribute('form') || ''), pick = inp.closest('.hs-av-pick');
    if (!form || !pick) return;
    var img = $('img.av', pick), oldSrc = img ? img.getAttribute('src') : '', ph = $('span.av', pick);
    var url = window.URL && URL.createObjectURL ? URL.createObjectURL(f) : '';
    if (url) {
      if (!img) { img = document.createElement('img'); img.className = 'av lg'; img.alt = YBS.t('Avatarınız'); if (ph) ph.style.display = 'none'; pick.insertBefore(img, pick.firstChild); }
      img.src = url;
    }
    pick.classList.add('is-busy');
    function done(ok) {
      pick.classList.remove('is-busy');
      if (!ok) {
        if (img) { if (oldSrc) img.src = oldSrc; else { if (img.parentNode) img.parentNode.removeChild(img); if (ph) ph.style.display = ''; } }
        inp.value = '';
      }
      if (url) URL.revokeObjectURL(url);
    }
    if (YBS.submit) {
      var p = YBS.submit(form);
      if (p && p.then) p.then(function (ok) { done(ok === true); }, function () { done(false); }); else done(false);
    } else form.submit();
  });

  // ---- yerinde güncelleme geri çağrıları (form data-done="ad")
  YBS.on['hs-reset'] = function (j, f) {                                   // parola / e-posta / üye ekle: alanlar boşalır
    f.reset(); $$('input[data-hs-toggles]', f).forEach(syncSub);
    var i = $('input:not([type=hidden]):not([type=checkbox]),textarea', f); if (i) { try { i.focus(); } catch (x) {} }
  };
  YBS.on['hs-alerts-read'] = function () {                                 // «Okundu say»: boyalı satırlar normale döner
    $$('.hs-al.unread').forEach(function (el) { el.classList.remove('unread'); });
    var s = $('#hs-alerts'); if (s) s.removeAttribute('data-hs-seen');
  };
  YBS.on['hs-sig-cleared'] = function () {                                 // «İmzayı temizle»: düzenleyici de boşalır
    var r = $('.ybe'), ed = r && window.YBSEditor && window.YBSEditor.get ? window.YBSEditor.get(r) : null;
    if (ed && ed.loadBb) { try { ed.loadBb(''); } catch (x) {} } else { var ta = $('textarea[name=message]'); if (ta) ta.value = ''; }
  };
})();
