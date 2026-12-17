// YBS Forum — üye kartı (hover): bir üyenin adının ya da avatarının üzerine gelince küçük bilgi penceresi açılır (XenForo'daki "member tooltip").
//   • Sitedeki TÜM profil bağlantılarına kendiliğinden bağlanır (konu satırı, mesaj yazarı, kenar çubuğu, çevrimiçi/yeni üyeler, özel mesajlar, arama…):
//     bağlantı adresi  /<üye öneki>/ad.ID/  biçimindeyse (sorgu dizgisi YOK) kart  /<üye öneki>/ad.ID/kart/  adresinden getirilir (app/routes_x_kart.php).
//   • Açılma ~0,45 sn gecikmeyle, kapanma ~0,3 sn gecikmeyle olur; kartın üzerine gelinirse açık kalır. Escape ya da bir yere tıklamak kapatır.
//   • Dokunmatik ekranda açılmaz (bağlantı doğrudan profile gider). Klavyeyle odaklanınca (yalnız :focus-visible) da açılır.
//   • Takip et / Yok say düğmeleri yerinde çalışır (YBS.post — ajax.js); başarıda kart önbelleği silinir.
//   • HTML yalnız kendi sunucumuzdan gelir ve orada kaçışlanır; kart içeriği başka bir kaynaktan alınmaz.
(function () {
  'use strict';
  var script = document.currentScript;
  var prefix = (script && script.getAttribute('data-prefix') || 'uyeler').replace(/[^a-zA-Z0-9-]/g, '') || 'uyeler';
  if (!window.fetch || !window.matchMedia || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

  var re = new RegExp('^/' + prefix + '/[^/]*\\.(\\d+)/?$');
  var SKIP = '.mk, .crumbs, .mdl, .pop, .menu-list, [data-nocard]';                // kartın kendisi, ekmek kırıntısı, pencereler, üst menü açılırları
  var SHOW_MS = 450, SWITCH_MS = 160, HIDE_MS = 300, TTL = 60000;
  var cache = {}, inflight = {};
  var card = null, cur = null, token = 0, showT = 0, hideT = 0, mx = 0, my = 0;

  function profileId(a) {
    if (!a || a.tagName !== 'A' || !a.href) return 0;
    if (a.origin !== location.origin || a.search) return 0;                       // ?sekme=… gibi sorgulu bağlantılar (profil sekmeleri) kart açmaz
    if (a.closest(SKIP)) return 0;
    var m = re.exec(a.pathname);
    return m ? parseInt(m[1], 10) : 0;
  }

  function fetchCard(a, id) {
    var c = cache[id];
    if (c && Date.now() - c.t < TTL) return Promise.resolve(c.html);
    if (inflight[id]) return inflight[id];
    var url = a.pathname.replace(/\/?$/, '/') + 'kart/';
    inflight[id] = fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.ok ? r.text() : ''; })
      .then(function (t) {
        delete inflight[id];
        var ok = t && t.indexOf('class="mk-card"') > -1;                            // giriş sayfası vb. yönlendirmeler karta karışmasın
        if (ok) cache[id] = { t: Date.now(), html: t };
        return ok ? t : '';
      }, function () { delete inflight[id]; return ''; });
    return inflight[id];
  }

  function pickRect(a) {
    var rs = a.getClientRects();
    if (!rs.length) return a.getBoundingClientRect();
    for (var i = 0; i < rs.length; i++) {                                           // çok satırlı bağlantıda imlecin bulunduğu parça
      var r = rs[i];
      if (mx >= r.left - 2 && mx <= r.right + 2 && my >= r.top - 2 && my <= r.bottom + 2) return r;
    }
    return rs[0];
  }

  function place(a, w) {
    var r = pickRect(a), sx = window.pageXOffset, sy = window.pageYOffset;
    var vw = document.documentElement.clientWidth, vh = window.innerHeight, gap = 9;
    var cw = w.offsetWidth, ch = w.offsetHeight;
    var room = { up: r.top - gap - 6, down: vh - r.bottom - gap - 6 };
    var up = room.up >= ch || room.up >= room.down;                                 // XenForo gibi önce üstte; yer yoksa ve altı genişse altta
    var left = Math.max(8, Math.min(r.left - 16, vw - cw - 8));
    var top = up ? r.top - ch - gap : r.bottom + gap;
    w.style.left = Math.round(left + sx) + 'px';
    w.style.top = Math.round(top + sy) + 'px';
    var ax = Math.max(22, Math.min(r.left + r.width / 2 - left, cw - 22));          // ok işareti bağlantının ortasına baksın
    w.style.setProperty('--mk-ax', Math.round(ax) + 'px');
    w.classList.add(up ? 'up' : 'down');
  }

  function show(a, html) {
    close(true);
    var w = document.createElement('div');
    w.className = 'mk'; w.innerHTML = html;
    w.style.left = '0'; w.style.top = '0';
    document.body.appendChild(w);
    card = w; cur = a;
    place(a, w);
    window.requestAnimationFrame(function () { if (card === w) w.classList.add('in'); });
  }

  function close(now) {
    clearTimeout(hideT); clearTimeout(showT);
    var w = card; card = null; cur = null;
    if (!w) return;
    if (now) { if (w.parentNode) w.parentNode.removeChild(w); return; }
    w.classList.remove('in');
    setTimeout(function () { if (w.parentNode) w.parentNode.removeChild(w); }, 150);
  }

  function enter(a, id) {
    clearTimeout(hideT);
    if (card && cur === a) return;
    clearTimeout(showT);
    var tk = ++token;
    showT = setTimeout(function () {
      fetchCard(a, id).then(function (html) { if (tk === token && html && document.body.contains(a)) show(a, html); });
    }, card ? SWITCH_MS : SHOW_MS);
  }

  function leave() {
    clearTimeout(showT); token++;                                                  // bekleyen açılışı iptal et
    clearTimeout(hideT);
    if (card) hideT = setTimeout(function () { close(false); }, HIDE_MS);
  }

  document.addEventListener('mouseover', function (e) {
    mx = e.clientX; my = e.clientY;
    var t = e.target; if (!t || !t.closest) return;
    var a = t.closest('a'), id = profileId(a);
    if (id) { enter(a, id); return; }
    if (card && card.contains(t)) { clearTimeout(hideT); return; }               // kartın üzerinde: açık kalsın
    if (card || showT) leave();
  }, true);
  document.documentElement.addEventListener('mouseleave', leave);

  document.addEventListener('focusin', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a') : null, id = profileId(a);
    if (!id) return;
    var vis = false; try { vis = a.matches(':focus-visible'); } catch (x) { vis = false; }
    if (vis) { var r = a.getBoundingClientRect(); mx = r.left + r.width / 2; my = r.top + r.height / 2; enter(a, id); }
  });
  document.addEventListener('focusout', function (e) { if (cur && e.target === cur) leave(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && card) close(false); });
  document.addEventListener('mousedown', function (e) { if (card && !card.contains(e.target) && !(cur && cur.contains(e.target))) close(true); }, true);
  window.addEventListener('resize', function () { close(true); });
  window.addEventListener('pagehide', function () { close(true); });

  // ---- kart içi işlemler
  function setBtn(b, on, labels) { b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.classList.toggle('on', on); b.textContent = labels[on ? 1 : 0]; }

  document.addEventListener('click', function (e) {
    var t = e.target; if (!t || !t.closest) return;
    var item = t.closest('.mk-menu a');
    if (item) { setTimeout(function () { close(true); }, 0); return; }              // pencere (modal) açan moderatör işlemleri: kart kapansın
    var b = t.closest('.mk-card [data-mk]');
    if (!b) return;
    e.preventDefault();
    var Y = window.YBS;
    if (!Y || !Y.post || b.disabled) return;
    var kind = b.getAttribute('data-mk'), on = b.getAttribute('aria-pressed') === 'true';
    var q = b.getAttribute('data-confirm');
    if (q && !on && !window.confirm(q)) return;
    var uid = parseInt(b.closest('.mk-card').getAttribute('data-mk-uid'), 10);
    b.disabled = true;
    Y.post(b.getAttribute('data-url'), {}).then(function (j) {
      b.disabled = false;
      if (!j || j.ok === false) { if (Y.handle) Y.handle(j); return; }
      delete cache[uid];
      var w = b.closest('.mk-card');
      if (kind === 'follow') setBtn(b, !on, [YBS.t('Takip et'), YBS.t('Takibi bırak')]);
      else { setBtn(b, !on, [YBS.t('Yok say'), YBS.t('Yok sayma')]); if (!on) { var f = w.querySelector('[data-mk=follow]'); if (f) setBtn(f, false, [YBS.t('Takip et'), YBS.t('Takibi bırak')]); } }
      // aynı üyenin profil sayfası açıksa oradaki düğmeler de güncellensin; başka üyeninki ise yalnız bildirim (yanlış formun üzerine yazılmasın)
      var pf = document.querySelector(kind === 'follow' ? '[data-pf-follow]' : '[data-pf-ignore]');
      var same = pf && (pf.getAttribute('action') || '') === b.getAttribute('data-url');
      if (same && Y.handle) Y.handle(j); else if (Y.toast) Y.toast(j.msg || j.message || YBS.t('Tamamlandı.'), 'ok');
    }, function () { b.disabled = false; if (Y.toast) Y.toast(YBS.t('İşlem tamamlanamadı. Bağlantınızı kontrol edin.'), 'err'); });
  });
})();
