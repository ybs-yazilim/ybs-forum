// YBS Forum — gelişmiş arama, «Neler yeni» merkezi ve çevrimiçi sayfası davranışları (bağımlılık yok). layout.php'ye defer ile bağlıdır; ajax.js/modal.js yoksa (ziyaretçi) da çalışır.
//  • Arama formu: sekmeler (Her şeyi ara / Konuları ara / Profil mesajlarında ara) SAYFA YENİLENMEDEN alan setini değiştirir; gg/aa/yyyy tarih alanları + takvim düğmesi.
//  • «Daha fazla göster» (son aktivite / haber akışı): sonraki grup JSON parçası olarak yerinde eklenir; JavaScript yoksa/başarısızsa düz bağlantı olarak çalışır.
//  • /online/: liste dakikada bir yerinde yenilenir. Süzgeç/denetim açılır menüleri: dışarı tıklama + Esc. Personel için sonuç satırlarında «denetleme için seç».
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var pad = function (n) { n = String(n); return n.length < 2 ? '0' + n : n; };
  // Tarih alanı biçimi: sunucu etkin dilin tarih biçimini alanın placeholder'ına yazar («gg/aa/yyyy», «dd/mm/yyyy», «gg.aa.yyyy» …); alan sırası ve ayraç oradan okunur (bulunamazsa gg/aa/yyyy).
  function dateFmt() {
    var inp = $('.ar-date input[type=text]'), ph = inp ? (inp.getAttribute('placeholder') || '') : '';
    var pos = [['d', ph.indexOf(YBS.t('gg'))], ['m', ph.indexOf(YBS.t('aa'))], ['y', ph.indexOf(YBS.t('yyyy'))]];
    if (pos.some(function (p) { return p[1] < 0; })) return { order: ['d', 'm', 'y'], sep: '/' };
    pos.sort(function (a, b) { return a[1] - b[1]; });
    return { order: pos.map(function (p) { return p[0]; }), sep: (ph.match(/[^A-Za-z0-9À-￿]/) || ['/'])[0] };
  }
  function toISO(s) {                                                   // alanın biçiminde (ya da yyyy-aa-gg) yazılan tarih → yyyy-aa-gg; geçersizse ''
    s = (s || '').trim(); var f = dateFmt(), m = s.match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/);
    if (m) return m[3] + '-' + pad(f.order[0] === 'm' ? m[1] : m[2]) + '-' + pad(f.order[0] === 'm' ? m[2] : m[1]);
    m = s.match(/^(\d{4})([\/.\-])(\d{1,2})\2(\d{1,2})$/);
    if (m && (m[2] === '-' || f.order[0] === 'y')) { var yd = f.order[0] === 'y' && f.order[1] === 'd'; return m[1] + '-' + pad(yd ? m[4] : m[3]) + '-' + pad(yd ? m[3] : m[4]); }
    return '';
  }
  function fromISO(iso) { var p = iso.split('-'), v = { d: p[2], m: p[1], y: p[0] }, f = dateFmt(); return f.order.map(function (k) { return v[k]; }).join(f.sep); }     // yyyy-aa-gg → alanın biçimi
  function say(msg) {                                                   // ekran okuyucu duyurusu
    var l = $('.ar-live'); if (!l) { l = document.createElement('div'); l.className = 'ar-live'; l.setAttribute('role', 'status'); l.setAttribute('aria-live', 'polite'); document.body.appendChild(l); }
    l.textContent = ''; setTimeout(function () { l.textContent = msg; }, 30);
  }

  // ---------------------------------------------------------------- arama formu: sekmeler (sayfa yenilenmez)
  (function () {
    var box = $('.ar-sbox'), form = box && $('form[data-ar-form]', box); if (!form) return;
    var hid = $('input[name=t]', form), tabs = $$('[data-ar-tab]', box);
    function apply(t) {
      hid.value = t;
      tabs.forEach(function (a) { var on = a.getAttribute('data-ar-tab') === t; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
      $$('[data-ar-for]', form).forEach(function (el) {
        var show = el.getAttribute('data-ar-for').split(' ').indexOf(t) > -1;
        if (el.tagName === 'OPTION') {
          el.hidden = !show; el.disabled = !show;
          if (!show && el.selected) { var r = $('option[value=relevance]', el.parentNode); if (r) r.selected = true; }
        } else el.hidden = !show;
      });
    }
    box.addEventListener('click', function (e) {
      var a = e.target.closest('[data-ar-tab]'); if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
      e.preventDefault(); apply(a.getAttribute('data-ar-tab'));
      try { var u = new URL(location.href); u.searchParams.set('t', hid.value); history.replaceState(null, '', u.pathname + u.search); } catch (x) {}
      var q = $('#ar-q'); if (q) q.focus();
    });
  })();

  // ---------------------------------------------------------------- tarih alanları: dilin tarih biçimi (varsayılan gg/aa/yyyy) + takvim
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ar-cal]'); if (!b) return;
    e.preventDefault();
    var id = b.getAttribute('data-ar-cal'), txt = document.getElementById(id), nat = $('[data-ar-native="' + id + '"]');
    if (!txt || !nat) return;
    nat.value = toISO(txt.value);
    if (nat.showPicker) { try { nat.showPicker(); return; } catch (x) {} }
    nat.style.cssText = 'opacity:1;pointer-events:auto;width:150px;height:34px;position:static;margin-left:6px'; nat.focus();      // eski tarayıcı: yerel tarih alanını göster
  });
  document.addEventListener('change', function (e) {
    var n = e.target; if (!n.matches || !n.matches('[data-ar-native]') || !n.value) return;
    var txt = document.getElementById(n.getAttribute('data-ar-native')); if (txt) { txt.value = fromISO(n.value); txt.focus(); }
  });
  document.addEventListener('focusout', function (e) {                   // 25.11.2026 / 2026-11-25 → 25/11/2026 (alanın biçimine)
    var t = e.target; if (!t.matches || !t.matches('.ar-date input[type=text]')) return;
    var iso = toISO(t.value); if (iso) t.value = fromISO(iso);
  });

  // ---------------------------------------------------------------- açılır menüler (süzgeç / denetim): dışarı tıklama + Esc
  document.addEventListener('click', function (e) { $$('details.ar-dd[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    $$('details.ar-dd[open]').forEach(function (d) { d.open = false; var s = $('summary', d); if (s) s.focus(); });
  });

  // ---------------------------------------------------------------- «Daha fazla göster» (etkinlik akışı)
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-ar-more]'); if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    var list = $('[data-ar-events]'); if (!list) return;                // liste yoksa düz bağlantı çalışsın
    e.preventDefault();
    if (a.classList.contains('is-busy')) return;
    var old = a.textContent; a.classList.add('is-busy'); a.setAttribute('aria-disabled', 'true'); a.textContent = YBS.t('Yükleniyor…');
    fetch(a.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok) throw new Error('yanıt');
        var tpl = document.createElement('template'); tpl.innerHTML = j.html; var first = null, n = 0;
        Array.prototype.slice.call(tpl.content.children).forEach(function (li) { li.classList.add('ar-new'); list.appendChild(li); first = first || li; n++; });
        if (j.next) { var u = new URL(a.href, location.href); u.searchParams.set('onceki', j.next); a.href = u.pathname + u.search; a.textContent = old; a.classList.remove('is-busy'); a.removeAttribute('aria-disabled'); }
        else { var bx = a.closest('[data-ar-more-box]'); if (bx) bx.hidden = true; }
        say(n === 1 ? YBS.t('1 etkinlik daha yüklendi.') : YBS.t('{n} etkinlik daha yüklendi.', { n: n }));
        if (first) { first.setAttribute('tabindex', '-1'); try { first.focus({ preventScroll: true }); } catch (x) {} }
      })
      .catch(function () { location.href = a.href; });                   // ağ/yanıt hatası: aynı grubu sayfa olarak aç
  });

  // ---------------------------------------------------------------- /online/: liste dakikada bir yerinde yenilenir
  (function () {
    var box = $('[data-ar-online]'); if (!box) return;
    var iv = (parseInt(box.getAttribute('data-refresh'), 10) || 60) * 1000, src = box.getAttribute('data-src'), busy = false;
    setInterval(function () {
      if (document.hidden || busy || !src) return;
      busy = true;
      fetch(src, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) return;
          var rows = document.getElementById('ar-online-rows'); if (rows) rows.innerHTML = j.html;
          var st = document.getElementById('ar-online-stats');
          if (st && j.stats) { var t = document.createElement('template'); t.innerHTML = j.stats.trim(); if (t.content.firstElementChild) st.replaceWith(t.content.firstElementChild); }
        })
        .catch(function () {})
        .then(function () { busy = false; });
    }, iv);
  })();

  // ---------------------------------------------------------------- personel: sonuçlarda «denetleme için seç» (silme penceresi ve onay mevcut /posts/toplu/ uçlarıdır)
  (function () {
    var menu = $('[data-ar-modmenu]'); if (!menu) return;
    var root = document.documentElement, bar = $('[data-ar-ib]'), on = false, pending = '';
    function boxes() { return $$('input[data-ar-sel]'); }
    function picked() { return boxes().filter(function (b) { return b.checked; }).map(function (b) { return b.value; }); }
    function sync() {
      var ids = picked(), show = on || ids.length > 0;
      boxes().forEach(function (b) { b.hidden = !on && !b.checked; var li = b.closest('li'); if (li) li.classList.toggle('ar-picked', b.checked); });
      if (bar) bar.hidden = !show;
      root.classList.toggle('ar-ib-on', show);
      $$('[data-ar-ib-n]').forEach(function (n) { n.textContent = ids.length; });
      var t = $('[data-ar-mod-toggle]', menu); if (t) { t.setAttribute('aria-pressed', on ? 'true' : 'false'); t.textContent = (on ? '☑' : '☐') + ' ' + YBS.t('Denetleme için seç'); }
      var all = $('[data-ar-mod-all]', menu); if (all) all.hidden = !on;
    }
    menu.addEventListener('click', function (e) {
      if (e.target.closest('[data-ar-mod-toggle]')) { on = !on; if (!on) boxes().forEach(function (b) { b.checked = false; }); sync(); menu.open = false; }
      else if (e.target.closest('[data-ar-mod-all]')) { boxes().forEach(function (b) { b.checked = true; }); sync(); menu.open = false; }
    });
    document.addEventListener('change', function (e) { if (e.target.matches && e.target.matches('input[data-ar-sel]')) sync(); });
    if (bar) bar.addEventListener('click', function (e) {
      if (e.target.closest('[data-ar-ib-close]')) { on = false; boxes().forEach(function (b) { b.checked = false; }); sync(); return; }
      var go = e.target.closest('[data-ar-ib-go]'); if (!go) return;
      var act = ($('[data-ar-ib-act]', bar) || {}).value, ids = picked(), Y = window.YBS || {};
      if (!ids.length) { if (Y.toast) Y.toast(YBS.t('Önce en az bir yanıt seçin.'), 'err'); return; }
      if (!act) { if (Y.toast) Y.toast(YBS.t('Önce bir eylem seçin.'), 'err'); return; }
      pending = act;
      if (act === 'sil') { if (Y.modal) Y.modal.open('/posts/toplu/sil/?ids=' + ids.join(',') + '&back=' + encodeURIComponent(location.pathname + location.search), go, YBS.t('Mesajları sil')); return; }
      go.disabled = true;
      Y.post('/posts/toplu/', { act: act, ids: ids }).then(function (j) { go.disabled = false; Y.handle(j); sync(); }, function () { go.disabled = false; if (Y.toast) Y.toast(YBS.t('Bağlantı hatası. Lütfen tekrar deneyin.'), 'err'); });
    });
    // mesaj kutusu yerine sonuç satırının durumu yerinde güncellenir (sunucu yanıtı konu sayfasındaki mesaj kutusunu döndürür)
    if (window.YBS && YBS.swap && !YBS.swap.__ar) {
      var orig = YBS.swap;
      YBS.swap = function (el, html) {
        if (!el || !el.closest || !el.closest('[data-ar-results]')) return orig.apply(this, arguments);
        var h = $('.ar-r-t', el);
        if (pending === 'onayla') { el.classList.remove('ar-modq'); $$('.prefix.orange', el).forEach(function (p) { p.parentNode.removeChild(p); }); }
        else { el.classList.add('ar-del'); if (h && !$('.prefix.red', h)) { var sp = document.createElement('span'); sp.className = 'prefix red'; sp.textContent = YBS.t('Silindi'); h.appendChild(document.createTextNode(' ')); h.appendChild(sp); } }
        var cb = $('input[data-ar-sel]', el); if (cb) cb.checked = false;
        sync(); return el;
      };
      YBS.swap.__ar = 1;
    }
    sync();
  })();
})();
