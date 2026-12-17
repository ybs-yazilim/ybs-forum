// YBS Forum — resim galerisi (lightbox, bağımlılık yok).
// Yazıdaki resimler ([data-lb] bağlantıları) tıklayınca sayfada pencerede açılır; aynı mesajdaki resimler arasında ← → tuşları, düğmeler,
// fare tekeri ya da dokunmatik kaydırma ile gezilir; resme tıklayınca gerçek boyuta geçilir (pencere içinde kaydırılabilir), Esc kapatır.
// İndirme düğmesi yalnızca üyede vardır (bağlantıda data-dl); misafire "giriş yapın" bağlantısı gösterilir (auth.js açılır pencerede açar).
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var box, stage, img, cnt, nm, act, loadEl, prevB, nextB, items = [], idx = 0, zoomed = false, lastFocus = null, tx = null, ty = null, wt = 0;

  function group(el) {
    var scope = el.closest('article') || document;
    return Array.prototype.slice.call(scope.querySelectorAll('[data-lb]'));
  }
  function build() {
    if (box) return;
    box = document.createElement('div'); box.className = 'lbx'; box.hidden = true;
    box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', YBS.t('Resim görüntüleyici'));
    box.innerHTML = '<div class="lbx-top"><span class="lbx-cnt"></span><span class="lbx-name"></span><span class="lbx-act"></span><button type="button" class="lbx-x">×</button></div>'
      + '<button type="button" class="lbx-nav lbx-prev">‹</button><button type="button" class="lbx-nav lbx-next">›</button>'
      + '<div class="lbx-stage"><div class="lbx-load"></div><img class="lbx-img" alt="" draggable="false"></div>';
    document.body.appendChild(box);
    stage = $('.lbx-stage', box); img = $('.lbx-img', box); cnt = $('.lbx-cnt', box); nm = $('.lbx-name', box); act = $('.lbx-act', box);
    loadEl = $('.lbx-load', box); prevB = $('.lbx-prev', box); nextB = $('.lbx-next', box);
    $('.lbx-x', box).setAttribute('aria-label', YBS.t('Kapat')); prevB.setAttribute('aria-label', YBS.t('Önceki resim')); nextB.setAttribute('aria-label', YBS.t('Sonraki resim'));   // çeviriler öznitelik olarak (HTML'e gömülmez)
    loadEl.textContent = YBS.t('Yükleniyor…');
    $('.lbx-x', box).addEventListener('click', close);
    prevB.addEventListener('click', function () { go(-1); });
    nextB.addEventListener('click', function () { go(1); });
    stage.addEventListener('click', function (e) {
      if (e.target === img) toggleZoom(); else if (e.target === stage || e.target === loadEl) close();
    });
    stage.addEventListener('wheel', function (e) {                 // fare tekeri: yakınlaştırılmamışken resimler arasında gezer
      if (zoomed || items.length < 2) return;
      e.preventDefault();
      var now = Date.now(); if (now - wt < 350 || Math.abs(e.deltaY) < 8) return;
      wt = now; go(e.deltaY > 0 ? 1 : -1);
    }, { passive: false });
    stage.addEventListener('touchstart', function (e) { if (e.touches.length === 1) { tx = e.touches[0].clientX; ty = e.touches[0].clientY; } else tx = null; }, { passive: true });
    stage.addEventListener('touchend', function (e) {              // dokunmatik kaydırma
      if (tx === null || zoomed || items.length < 2) return;
      var t = e.changedTouches[0], dx = t.clientX - tx, dy = t.clientY - ty; tx = null;
      if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.4) go(dx < 0 ? 1 : -1);
    }, { passive: true });
  }
  function toggleZoom() { zoomed = !zoomed; stage.classList.toggle('zoom', zoomed); if (zoomed) { stage.scrollLeft = 0; stage.scrollTop = 0; } }
  function show(i) {
    idx = (i + items.length) % items.length;
    var it = items[idx], name = it.getAttribute('data-name') || '', dl = it.getAttribute('data-dl');
    zoomed = false; stage.classList.remove('zoom'); stage.scrollLeft = 0; stage.scrollTop = 0;
    loadEl.textContent = YBS.t('Yükleniyor…'); loadEl.style.display = ''; img.style.visibility = 'hidden'; img.alt = name;
    img.onload = function () { loadEl.style.display = 'none'; img.style.visibility = ''; };
    img.onerror = function () { loadEl.textContent = YBS.t('Resim yüklenemedi.'); };
    img.src = it.getAttribute('href');
    cnt.textContent = (idx + 1) + ' / ' + items.length; nm.textContent = name;
    act.innerHTML = '';
    var a = document.createElement('a'); a.className = 'lbx-btn';
    if (dl) { a.href = dl; a.setAttribute('download', name); a.textContent = YBS.t('⬇ İndir'); }
    else { a.href = '/giris/?why=dosya&git=' + encodeURIComponent(location.pathname + location.search); a.setAttribute('data-auth', ''); a.textContent = YBS.t('⬇ İndir'); }   // misafir de aynı düğmeyi görür; tıklayınca giriş/kayıt penceresi ve açıklama çıkar
    act.appendChild(a);
    var many = items.length > 1; prevB.style.display = nextB.style.display = many ? '' : 'none';
    if (many) { new Image().src = items[(idx + 1) % items.length].getAttribute('href'); new Image().src = items[(idx - 1 + items.length) % items.length].getAttribute('href'); }
  }
  function go(d) { show(idx + d); }
  function open(i) {
    lastFocus = document.activeElement; box.hidden = false; document.documentElement.classList.add('lbx-open'); show(i);
    $('.lbx-x', box).focus();
  }
  function close() {
    if (!box || box.hidden) return;
    box.hidden = true; document.documentElement.classList.remove('lbx-open'); img.removeAttribute('src');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-lb]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault(); build(); items = group(a); open(Math.max(0, items.indexOf(a)));
  });
  document.addEventListener('keydown', function (e) {
    if (!box || box.hidden) return;
    var o = $('.ovl'); if (o && !o.hidden) return;                 // üstte giriş/kayıt penceresi açıksa tuşlar onundur
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') { go(1); e.preventDefault(); }
    else if (e.key === 'ArrowLeft') { go(-1); e.preventDefault(); }
    else if (e.key === 'Tab') {                                    // odak pencerenin içinde kalsın
      var f = Array.prototype.slice.call(box.querySelectorAll('a[href],button')).filter(function (x) { return x.offsetParent !== null; });
      if (!f.length) return;
      var first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
})();
