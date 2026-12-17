// YBS Forum — küçük yardımcılar (bağımlılık yok)
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var csrfEl = $('input[name=_t]');
  var csrf = csrfEl ? csrfEl.value : '';
  function setCookie(n, v, days) { document.cookie = n + '=' + encodeURIComponent(v) + ';path=/;max-age=' + (days * 86400) + ';samesite=lax'; }
  function getCookie(n) { var m = document.cookie.match(new RegExp('(?:^|; )' + n + '=([^;]*)')); return m ? decodeURIComponent(m[1]) : ''; }
  function detach(el) { if (el && el.parentNode) el.parentNode.removeChild(el); }
  function popMsg(el, text) { var d = document.createElement('div'); d.className = 'pop-empty'; d.textContent = text; el.textContent = ''; el.appendChild(d); }      // açılır pencerede «yükleniyor / yüklenemedi» iletisi (çeviri textContent ile, HTML olarak değil)

  // ---- tema seçici (alt bilgi; app/lib/theme.php): ziyaretçide tarayıcı belleği + çerez, üyede ayrıca POST /tema/sec/<slug>/ (hesaba kaydolur)
  var tbtn = document.getElementById('tema-btn'), tmenu = document.getElementById('tema-menu');
  function themeMark() {
    if (!tmenu) return;
    var cur = document.documentElement.getAttribute('data-theme') || '';
    $$('.tpick-i', tmenu).forEach(function (b) { b.setAttribute('aria-checked', b.dataset.tema === cur ? 'true' : 'false'); });
  }
  function themeSet(slug, mode, hdr) {
    var de = document.documentElement; de.setAttribute('data-theme', slug); de.setAttribute('data-mode', mode || 'light'); themeMark();
    var m = document.querySelector('meta[name=theme-color]'); if (m && /^#[0-9a-f]{6}$/i.test(hdr || '')) m.setAttribute('content', hdr);      // adres çubuğu rengi tema başlığına uysun
  }
  function themeMenu(open) {
    if (!tmenu) return;
    tmenu.hidden = !open; tbtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) { themeMark(); var c = $('.tpick-i[aria-checked=true]', tmenu) || $('.tpick-i', tmenu); if (c) c.focus(); }
  }
  if (tbtn && tmenu) {
    tbtn.addEventListener('click', function (e) { e.preventDefault(); themeMenu(tmenu.hidden); });
    document.addEventListener('click', function (e) { if (!tmenu.hidden && !e.target.closest('#tema-pick')) themeMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !tmenu.hidden) { themeMenu(false); tbtn.focus(); } });
    tmenu.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      var items = $$('.tpick-i', tmenu), i = items.indexOf(document.activeElement);
      e.preventDefault(); items[(i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus();
    });
    tmenu.addEventListener('click', function (e) {
      var b = e.target.closest('.tpick-i'); if (!b) return;
      themeSet(b.dataset.tema, b.dataset.mode, b.dataset.hdr);
      try { localStorage.setItem('ybsf-theme', b.dataset.tema); } catch (x) {}
      setCookie('ybsf_theme', b.dataset.tema, 365);
      themeMenu(false);
      var f = b.closest('form');
      if (f) {           // üye: seçim hesaba da yazılır (JavaScript yoksa form düz POST olarak gider ve sayfa yenilenir)
        e.preventDefault();
        fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).catch(function () {});
      }
    });
    window.addEventListener('storage', function (e) {      // başka sekmede tema değişince bu sekme de uysun
      if (e.key !== 'ybsf-theme' || !e.newValue) return;
      var b = $('.tpick-i[data-tema="' + e.newValue.replace(/[^a-z0-9-]/g, '') + '"]', tmenu); if (b) themeSet(b.dataset.tema, b.dataset.mode, b.dataset.hdr);
    });
    themeMark();
  }

  // ---- açılır pencereler (bildirim / mesaj / üye menüsü)
  var openPop = null;
  function closePop() { if (openPop) { openPop.classList.remove('open'); openPop = null; } }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pop]');
    if (!b) { if (!e.target.closest('.pop')) closePop(); return; }
    e.preventDefault();
    var pop = document.getElementById('pop-' + b.dataset.pop);
    if (!pop) return;
    if (openPop === pop) { closePop(); return; }
    closePop(); pop.classList.add('open'); openPop = pop;
    var body = $('.pop-b[data-src]', pop);
    if (body) {
      popMsg(body, YBS.t('Yükleniyor…'));
      fetch(body.dataset.src, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.text(); })
        .then(function (h) { body.innerHTML = h; var bd = $('.ibadge', b); if (bd && b.dataset.pop === 'alerts') detach(bd); })
        .catch(function () { popMsg(body, YBS.t('Yüklenemedi.')); });
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePop(); });

  // ---- menü açılır (dokunmatik)
  $$('.dd > a').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (window.matchMedia('(hover:none)').matches) {
        var d = a.parentNode;
        if (!d.classList.contains('open')) { e.preventDefault(); d.classList.add('open'); }
      }
    });
  });

  // (editör düğmeleri artık public/assets/editor.js içinde)

  // ---- tepki seçici
  var rpop;
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-react]');
    if (rpop && (!b || b.dataset.react !== rpop.dataset.for)) { detach(rpop); rpop = null; }
    if (!b || !window.RTYPES) return;
    ev.preventDefault();
    if (rpop) return;
    rpop = document.createElement('div'); rpop.className = 'react-pop'; rpop.dataset.for = b.dataset.react; rpop.style.display = 'flex';
    window.RTYPES.forEach(function (r) {
      var x = document.createElement('button'); x.type = 'button'; x.textContent = r.emoji; x.title = r.title;
      x.onclick = function () {
        var fd = new FormData(); fd.append('_t', csrf); fd.append('reaction_id', r.id);
        // yerinde güncelleme: sayfa yenilenmez (ajax.js YBS.onReaction); ajax.js yoksa eski davranış
        fetch('/posts/' + b.dataset.react + '/tepki', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
          .then(function (res) { return res.json(); })
          .then(function (j) {
            if (j.ok) { if (window.YBS && window.YBS.onReaction) { window.YBS.onReaction(b, j); detach(rpop); rpop = null; } else location.reload(); }
            else { var em = j.error || j.msg || YBS.t('İşlem yapılamadı'); if (window.YBS && window.YBS.toast) window.YBS.toast(em, 'err'); else alert(em); }
          })
          .catch(function () { if (window.YBS && window.YBS.toast) window.YBS.toast(YBS.t('Bağlantı hatası. Lütfen tekrar deneyin.'), 'err'); });
      };
      rpop.appendChild(x);
    });
    b.parentNode.style.position = 'relative'; b.parentNode.appendChild(rpop);
    rpop.style.top = '-44px'; rpop.style.left = '0';
  });

  // ---- uzun alıntıları daralt: "Genişletmek için tıkla ..."
  $$('.bb-quote').forEach(function (q) {
    var body = $('.bq-body', q); if (!body) return;
    if (body.scrollHeight > 170) {
      q.classList.add('collapsed');
      var more = document.createElement('div'); more.className = 'bq-more'; more.textContent = YBS.t('Genişletmek için tıkla ...');
      q.appendChild(more);
      more.addEventListener('click', function () { q.classList.remove('collapsed'); detach(more); });
    }
  });

  // ---- bağlantı kopyala
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-copy]'); if (!c) return; e.preventDefault();
    var txt = c.dataset.copy;
    (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject()).then(function () { c.title = YBS.t('Kopyalandı ✓'); }, function () { prompt(YBS.t('Bağlantıyı kopyalayın:'), txt); });
  });

  // ---- çerez bildirimi
  var cb = document.getElementById('consent');
  if (cb && !getCookie('ybsf_consent')) { setTimeout(function () { cb.classList.add('show'); }, 600); }
  $$('[data-consent]').forEach(function (b) {
    b.addEventListener('click', function () {
      var ch = b.dataset.consent; setCookie('ybsf_consent', ch, 180); cb.classList.remove('show');
      var fd = new FormData(); fd.append('choice', ch); fetch('/cerez-onay/', { method: 'POST', body: fd, credentials: 'same-origin' });
      if (ch === 'all') setTimeout(function () { location.reload(); }, 150);
    });
  });

  // ---- duyuruyu kapat
  $$('.notice .x').forEach(function (x) {
    x.addEventListener('click', function () {
      var n = x.closest('.notice'); var id = n.dataset.notice; var cur = getCookie('ybsn');
      setCookie('ybsn', cur ? cur + ',' + id : id, 365); detach(n);
    });
  });

  // ---- konu görüntülenme sayacı (önbellekli sayfalarda da çalışır)
  if (window.THREAD_ID) { try { fetch('/sayac/' + window.THREAD_ID + '/', { method: 'POST', credentials: 'same-origin', keepalive: true }); } catch (e) {} }
})();
