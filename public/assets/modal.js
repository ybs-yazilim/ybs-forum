// YBS Forum — açılır pencere (modal) yöneticisi + moderasyon arayüzü (bağımlılık yok). ajax.js'ten ÖNCE yüklenir; YBS yardımcılarını yalnız olay anında kullanır.
//
// PENCERE SÖZLEŞMESİ
//   <a href="/adres/" data-modal>…</a>  ya da  data-modal="/adres/"   → adres `X-Overlay: 1` başlığıyla fetch edilir; dönen HTML PARÇASI (yerleşimsiz) pencerede gösterilir.
//     Başlık: parçadaki ilk <h2 class="modal-title"> (çerçevenin başlık çubuğuna taşınır); yoksa bağlantının metni.
//     Parçadaki <form data-ajax> fetch ile (Accept: application/json) gönderilir; JSON: {ok:true, msg|message?, redirect?, reload?, html?} → bildirim/yönlendirme/yenileme,
//     {ok:false, error | errors:[…]} → pencerede hata kutusu, pencere AÇIK kalır. Pencere: Esc / arka plan / × ile kapanır, odak içeride döner, küçük ekranda alttan açılır.
//     [data-modal-close] kapatır. data-fallback="/adres": pencere açılamazsa (404/ağ hatası) bu adrese gidilir. Ctrl/⌘/Shift-tıklama bağlantıyı yeni sekmede açar.
//   JavaScript kapalıyken bağlantılar tam sayfa açılır (sunucu aynı içeriği sayfa olarak verir).
(function () {
  'use strict';
  var YBS = window.YBS = window.YBS || {};
  var root = document.documentElement;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }          // çeviri paketi güvenilmez veridir: HTML'e gömülen her çeviri kaçışlanır

  // ------------------------------------------------------------ pencere
  var ovl, dlg, ttl, body, lastFocus = null, seq = 0, kbd = false;
  function build() {
    if (ovl) return;
    ovl = document.createElement('div'); ovl.className = 'mdl-ovl'; ovl.hidden = true;
    ovl.innerHTML = '<div class="mdl-dialog" role="dialog" aria-modal="true" aria-labelledby="mdl-ttl" tabindex="-1"><div class="mdl-head"><h2 class="mdl-ttl" id="mdl-ttl"></h2>'
      + '<button type="button" class="mdl-x" data-modal-close>×</button></div><div class="mdl-body" aria-live="polite"></div></div>';
    $('.mdl-x', ovl).setAttribute('aria-label', YBS.t('Kapat'));
    document.body.appendChild(ovl);
    dlg = ovl.firstChild; ttl = $('#mdl-ttl', ovl); body = $('.mdl-body', ovl);
    ovl.addEventListener('mousedown', function (e) { if (e.target === ovl) close(); });
    ovl.addEventListener('click', function (e) { var c = e.target.closest('[data-modal-close]'); if (c) { e.preventDefault(); close(); } });
  }
  function isOpen() { return !!ovl && !ovl.hidden; }
  function focusFirst() {
    var coarse = window.matchMedia && matchMedia('(pointer:coarse)').matches, f = null;
    if (!coarse) f = $('[autofocus]', body) || $('input[type=radio]:checked, input[type=checkbox], input:not([type=hidden]):not([type=radio]):not([disabled]), textarea, select', body);
    if (!f) f = $('.mdl-foot .btn', body);
    (f || dlg).focus();
  }
  function setHtml(html, fallbackTitle) {
    body.innerHTML = html;
    var h = $('h2.modal-title', body);
    if (h) { ttl.textContent = h.textContent; h.parentNode.removeChild(h); } else if (fallbackTitle) ttl.textContent = fallbackTitle;
    dlg.classList.toggle('wide', !!$('.mdl-hist', body));
    if (YBS.init) YBS.init(body);
    focusFirst();
  }
  function open(url, trigger, title) {
    build(); lastFocus = trigger || document.activeElement;
    ovl.hidden = false; root.classList.add('mdl-open'); ttl.textContent = title || ''; dlg.classList.remove('wide');
    var ld = document.createElement('div'); ld.className = 'mdl-load'; ld.setAttribute('role', 'status'); ld.textContent = YBS.t('Yükleniyor…'); body.textContent = ''; body.appendChild(ld);
    var my = ++seq, fb = trigger && trigger.getAttribute && trigger.getAttribute('data-fallback');
    fetch(url, { credentials: 'same-origin', headers: { 'X-Overlay': '1' } })
      .then(function (r) { return r.text().then(function (t) { return { status: r.status, text: t }; }); })
      .then(function (r) {
        if (my !== seq) return;
        if ((r.status === 404 && fb) || /<html[\s>]/i.test(r.text)) { location.href = (r.status === 404 && fb) ? fb : url; return; }       // yerleşimli tam sayfa geldiyse (oturum/izin) sayfaya git
        setHtml(r.text, title);
      })
      .catch(function () {
        if (my !== seq) return;
        if (fb) { location.href = fb; return; }
        var lead = esc(YBS.t('Pencere açılamadı. Bağlantınızı kontrol edip tekrar deneyin.')), closeTxt = esc(YBS.t('Kapat'));
        setHtml('<div class="mdl-b"><p class="mdl-lead">' + lead + '</p></div><div class="mdl-foot"><button type="button" class="btn ghost" data-modal-close>' + closeTxt + '</button></div>', title || YBS.t('Hata'));
      });
  }
  function close() {
    if (!isOpen()) return;
    seq++; ovl.hidden = true; root.classList.remove('mdl-open'); body.innerHTML = '';
    if (lastFocus && document.contains(lastFocus) && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
  }
  function showError(ctx, m) {
    var f = (ctx && ctx.closest && ctx.closest('form')) || body, box = $('.mdl-err', f);
    if (!box) { box = document.createElement('div'); box.className = 'mdl-err'; box.setAttribute('role', 'alert'); var b = $('.mdl-b', f) || f; b.insertBefore(box, b.firstChild); }
    box.innerHTML = ''; box.hidden = false;
    (Array.isArray(m) ? m : [m]).forEach(function (x) { var d = document.createElement('div'); d.textContent = x; box.appendChild(d); });
    if (box.scrollIntoView) box.scrollIntoView({ block: 'nearest' });
  }
  YBS.modal = { open: open, close: close, isOpen: isOpen, has: function (el) { return !!(body && el && body.contains(el)); }, error: showError, html: function (h) { if (body) setHtml(h); } };

  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-modal]'); if (!a || e.defaultPrevented) return;
    if (a.tagName === 'A' && (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)) return;
    var url = a.getAttribute('data-modal') || a.getAttribute('href'); if (!url) return;
    e.preventDefault();
    var d = a.closest('details.tools'); if (d) d.open = false;
    open(url, a, (a.textContent || '').replace(/\s+/g, ' ').trim());
  });
  document.addEventListener('keydown', function (e) {
    kbd = true;
    if (!isOpen()) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }
    if (e.key !== 'Tab') return;
    var f = $$('a[href],button:not([disabled]),input:not([type=hidden]):not([disabled]),select:not([disabled]),textarea:not([disabled]),summary,[tabindex]:not([tabindex="-1"])', dlg).filter(function (x) { return x.offsetParent !== null; });
    if (!f.length) { e.preventDefault(); dlg.focus(); return; }
    var first = f[0], last = f[f.length - 1];
    if (e.shiftKey && (document.activeElement === first || document.activeElement === dlg)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });
  document.addEventListener('mousedown', function () { kbd = false; });

  // silme penceresi: kalıcı silme seçilince düğme koyulaşır
  document.addEventListener('change', function (e) {
    var el = e.target; if (!body || !body.contains(el)) return;
    if (el.matches('[data-del-mode]')) { var f = el.closest('form'); if (f) f.classList.toggle('is-hard', el.value === 'hard' && el.checked); }
    if (el.matches('[data-del-notify]') && el.checked && !('ontouchstart' in window)) { var nr = $('input[name=notify_reason]', el.closest('form')); if (nr) nr.focus(); }
    if (el.matches('[data-pm-target]')) { var inp = $('input[name=' + (el.value === 'new' ? 'title' : 'thread') + ']', el.closest('form')); if (inp && !('ontouchstart' in window)) inp.focus(); }
  });

  // ------------------------------------------------------------ konu araçları menüsü (details.tools): dışarı tıklama, Esc, ok tuşları
  document.addEventListener('click', function (e) { $$('details.tools[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
  document.addEventListener('keydown', function (e) {
    var d = $('details.tools[open]'); if (!d || isOpen()) return;
    if (e.key === 'Escape') { d.open = false; var s = $('summary', d); if (s) s.focus(); return; }
    if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(e.key) < 0) return;
    var items = $$('.tools-i', d); if (!items.length) return; e.preventDefault();
    var i = items.indexOf(document.activeElement);
    i = e.key === 'Home' ? 0 : e.key === 'End' ? items.length - 1 : e.key === 'ArrowDown' ? (i + 1) % items.length : (i <= 0 ? items.length - 1 : i - 1);
    items[i].focus();
  });
  document.addEventListener('toggle', function (e) {                       // klavyeyle açıldıysa ilk maddeye odaklan
    var d = e.target; if (d && d.matches && d.matches('details.tools') && d.open && kbd) { var f = $('.tools-i', d); if (f) f.focus(); }
  }, true);
  document.addEventListener('click', function (e) {                        // yerinde işlem yapan menü maddesi tıklanınca menü kapanır
    var i = e.target.closest('.tools-i'); if (!i) return; var d = i.closest('details.tools'); if (d && !i.hasAttribute('data-ib-toggle')) setTimeout(function () { d.open = false; }, 0);
  });

  // ------------------------------------------------------------ silinmiş mesaj yer tutucusu: Göster / Gizle
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-md-toggle]'); if (!b) return;
    var w = b.closest('.msg-deleted'), pane = w && $('.md-body', w); if (!pane) return;
    var show = pane.hidden; pane.hidden = !show; w.classList.toggle('open', show); b.setAttribute('aria-expanded', show ? 'true' : 'false'); b.textContent = show ? YBS.t('Gizle') : YBS.t('Göster');
  });

  // ------------------------------------------------------------ mesaj bağlantısını kopyala
  function copyText(t) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(t);
    return new Promise(function (ok, no) {
      var ta = document.createElement('textarea'); ta.value = t; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;top:-1000px;opacity:0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy') ? ok() : no(); } catch (x) { no(); }
      document.body.removeChild(ta);
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy-link]'); if (!b) return; e.preventDefault();
    var t = b.getAttribute('data-copy-link');
    copyText(t).then(function () { YBS.toast && YBS.toast(YBS.t('Mesajın bağlantısı kopyalandı.')); }, function () { window.prompt(YBS.t('Bağlantıyı kopyalayın:'), t); });
  });

  // ------------------------------------------------------------ denetim kipi (inline moderation): seçili mesajlar + sabit koyu mavi çubuk
  var mode = false;
  function selected() { return $$('input[data-inline-sel]:checked').map(function (i) { return i.value; }); }
  function ibSync() {
    var bar = $('[data-ib]'); if (!bar) return;
    var ids = selected(), on = mode || ids.length > 0, boxes = $$('input[data-inline-sel]');
    bar.hidden = !on; root.classList.toggle('ib-on', on);
    $$('[data-ib-n]').forEach(function (n) { n.textContent = ids.length; });
    $$('[data-ib-badge]').forEach(function (n) { n.textContent = ids.length; n.hidden = ids.length === 0; });
    $$('[data-ib-toggle]').forEach(function (t) {
      t.setAttribute('aria-pressed', on ? 'true' : 'false'); t.classList.toggle('on', on);
      var c = $('.tools-cb', t); if (c) c.textContent = on ? '☑' : '☐';
    });
    var all = $('[data-ib-all]', bar); if (all) all.checked = boxes.length > 0 && ids.length === boxes.length;
    boxes.forEach(function (b) { var a = b.closest('article.msg-box'); if (a) a.classList.toggle('selected', b.checked); });
  }
  YBS.inits = YBS.inits || []; YBS.inits.push(ibSync);
  YBS.on = YBS.on || {}; YBS.on.inline = function () { ibSync(); };
  document.addEventListener('change', function (e) {
    if (e.target.matches('input[data-inline-sel]')) { ibSync(); return; }
    if (e.target.matches('[data-ib-all]')) { $$('input[data-inline-sel]').forEach(function (b) { b.checked = e.target.checked; }); ibSync(); }
  });
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-ib-toggle]');
    if (t) { mode = !(mode || selected().length > 0); if (!mode) $$('input[data-inline-sel]').forEach(function (b) { b.checked = false; }); ibSync(); var d = t.closest('details.tools'); if (d) d.open = false; return; }
    if (e.target.closest('[data-ib-close]')) { mode = false; $$('input[data-inline-sel]').forEach(function (b) { b.checked = false; }); ibSync(); return; }
    var go = e.target.closest('[data-ib-go]'); if (!go) return;
    var act = ($('[data-ib-act]') || {}).value, ids = selected(), tid = window.THREAD_ID || '', back = location.pathname + location.search;
    if (!ids.length) { YBS.toast && YBS.toast(YBS.t('Önce en az bir mesaj seçin.'), 'err'); return; }
    if (!act) { YBS.toast && YBS.toast(YBS.t('Önce bir eylem seçin.'), 'err'); return; }
    var q = '?ids=' + ids.join(',') + '&tid=' + tid + '&back=' + encodeURIComponent(back);
    if (act === 'sil') { open('/posts/toplu/sil/' + q, go, YBS.t('Mesajları sil')); return; }
    if (act === 'tasi') { open('/posts/toplu/tasi/' + q, go, YBS.t('Mesajları taşı')); return; }
    go.disabled = true;
    YBS.post('/posts/toplu/', { act: act, ids: ids, tid: tid }).then(function (j) { go.disabled = false; YBS.handle(j); ibSync(); }, function () { go.disabled = false; YBS.toast(YBS.t('Bağlantı hatası. Lütfen tekrar deneyin.'), 'err'); });
  });

  // ------------------------------------------------------------ çoklu alıntı: «+ Alıntı» seçer, «Cevapla» seçilenleri hızlı yanıta ekler
  function mqKey() { return 'ybs-mq-' + (window.THREAD_ID || 0); }
  function mqGet() { try { return JSON.parse(sessionStorage.getItem(mqKey()) || '[]'); } catch (e) { return []; } }
  function mqSet(a) { try { sessionStorage.setItem(mqKey(), JSON.stringify(a)); } catch (e) {} }
  function mqSync() { var a = mqGet(); $$('[data-mquote]').forEach(function (b) { var on = a.indexOf(b.getAttribute('data-mquote')) > -1; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.textContent = on ? YBS.t('✓ Alıntı') : YBS.t('+ Alıntı'); }); }
  YBS.inits.push(mqSync);
  document.addEventListener('DOMContentLoaded', mqSync);
  document.addEventListener('click', function (e) {
    var q = e.target.closest('[data-mquote]');
    if (q) { var id = q.getAttribute('data-mquote'), a = mqGet(), i = a.indexOf(id); if (i > -1) a.splice(i, 1); else a.push(id); mqSet(a); mqSync(); if (i < 0 && YBS.toast) YBS.toast(YBS.t('Alıntı seçildi. Birden fazla mesaj seçip herhangi birinin «Cevapla» düğmesine basabilirsiniz.'), 'ok', 3200); return; }
    var r = e.target.closest('[data-reply]'); if (!r || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    var ids = mqGet(), me = r.getAttribute('data-reply'); if (ids.indexOf(me) < 0) ids.push(me);
    ids.sort(function (x, y) { return x - y; });
    var ta = $('#cevap textarea[name=message]');
    if (!ta) { if (ids.length > 1) { e.preventDefault(); location.href = '/threads/' + (window.THREAD_ID || 0) + '/cevap/?alinti=' + ids.join(','); } return; }       // hızlı yanıt yoksa tam sayfa editör
    e.preventDefault();
    fetch('/threads/' + (window.THREAD_ID || 0) + '/alinti/?ids=' + ids.join(','), { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (j) {
      if (!j.ok) { YBS.toast(j.error || YBS.t('Alıntı eklenemedi.'), 'err'); return; }
      ta.value = (ta.value.trim() ? ta.value.replace(/\s*$/, '\n\n') : '') + j.text; mqSet([]); mqSync();
      ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length);
      var box = $('#cevap'); if (box && box.scrollIntoView) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, function () { location.href = r.getAttribute('href'); });
  });

  // ------------------------------------------------------------ hızlı düzenleme: mesaj gövdesi yerinde editöre dönüşür (Kaydet → kutu yenilenir, Vazgeç → eski hali). JavaScript yoksa «Düzenle» tam sayfa açılır.
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-qe-cancel]');
    if (c) { var box = c.closest('.qe'); if (box) { var art = box.closest('article.msg-box'); box.parentNode.removeChild(box); var b = art && $('.msg-body', art); if (b) b.hidden = false; } return; }
    var a = e.target.closest('[data-quick-edit]'); if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault();
    var art2 = $('#post-' + a.getAttribute('data-quick-edit')); if (!art2 || $('.qe', art2)) { var t = art2 && $('.qe textarea', art2); if (t) t.focus(); return; }
    fetch(a.getAttribute('href'), { credentials: 'same-origin', headers: { 'X-Overlay': '1' } })
      .then(function (r) { return r.text().then(function (h) { return { ok: r.ok, h: h }; }); })
      .then(function (r) {
        if (!r.ok || /<html[\s>]/i.test(r.h)) { location.href = a.getAttribute('href'); return; }
        var body2 = $('.msg-body', art2), box2 = document.createElement('div'); box2.className = 'qe'; box2.innerHTML = r.h;
        body2.hidden = true; body2.parentNode.insertBefore(box2, body2.nextSibling);
        if (YBS.init) YBS.init(box2);
        var ta = $('textarea[name=message]', box2); if (ta) { ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }
      }, function () { location.href = a.getAttribute('href'); });
  });
  document.addEventListener('keydown', function (e) {                       // Esc: açık hızlı düzenlemeyi kapat (pencere/menü açık değilse)
    if (e.key !== 'Escape' || isOpen()) return;
    var q = document.activeElement && document.activeElement.closest && document.activeElement.closest('.qe'); if (q) { var c2 = $('[data-qe-cancel]', q); if (c2) c2.click(); }
  });

  document.addEventListener('DOMContentLoaded', ibSync);
})();
