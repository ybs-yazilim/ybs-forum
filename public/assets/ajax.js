// YBS Forum — yerinde (sayfayı yenilemeden) işlem katmanı (bağımlılık yok).
//   YBS.post(url, FormData|{alan: değer|[liste]})  → Promise<json>   (CSRF alanı + X-Requested-With: fetch + Accept: application/json otomatik)
//   YBS.toast(ileti, 'ok'|'err', ms)               → ekranın altında kaybolan bildirim (aria-live)
//   YBS.swap(el, html) · YBS.remove(el) · YBS.region(ad, html) · YBS.renumber({mesajNo: sıra})
//   YBS.handle(json, bağlam)                       → sunucu yanıtını sayfaya uygular (aşağıdaki sözleşme)
// Etiketleme: <form data-ajax [data-confirm="…"] [data-done="ad"]> fetch ile gönderilir; JavaScript yoksa düz POST + yönlendirme çalışır.
// SÖZLEŞME — JSON yanıtı: {ok:true, msg|message?, redirect?, reload?, html?, replace:[{sel,html}], remove:[sel], regions:{ad:html}, pos:{id:no}, title?, url?}
//            {ok:false, error | errors:[…], reload?, login?}. Pencere (modal.js) içindeki form: ok → pencere kapanır (html varsa pencerede gösterilir),
//            ok:false → pencerede hata kutusu, pencere açık kalır.
(function () {
  'use strict';
  var YBS = window.YBS = window.YBS || {};
  var root = document.documentElement; root.classList.add('xjs');
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // ---- istek
  YBS.csrf = function () { if (window.YBS_CSRF) return window.YBS_CSRF; var i = $('input[name=_t]'); return i ? i.value : ''; };
  function toFD(d) {
    if (typeof FormData !== 'undefined' && d instanceof FormData) return d;
    var fd = new FormData();
    Object.keys(d || {}).forEach(function (k) {
      var v = d[k];
      if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); });
      else if (v !== undefined && v !== null) fd.append(k, v);
    });
    return fd;
  }
  YBS.post = function (url, data) {
    var fd = toFD(data); if (!fd.has('_t')) fd.append('_t', YBS.csrf());
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
      .then(function (r) {
        return r.text().then(function (t) {
          var j;
          try { j = JSON.parse(t); } catch (e) {
            j = { ok: false, error: r.status === 400 ? YBS.t('Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.') : r.status === 403 ? YBS.t('Bu işlem için izniniz yok.') : r.status === 429 ? YBS.t('Çok fazla istek gönderdiniz. Biraz bekleyip tekrar deneyin.') : YBS.t('İşlem tamamlanamadı (beklenmeyen sunucu yanıtı).') };
          }
          if (j && typeof j === 'object') j._status = r.status;
          return j;
        });
      });
  };

  // ---- bildirim (toast)
  var tbox;
  YBS.toast = function (msg, type, ms) {
    if (!msg) return;
    if (!tbox) { tbox = document.createElement('div'); tbox.className = 'ybs-toasts'; tbox.setAttribute('aria-live', 'polite'); tbox.setAttribute('role', 'status'); document.body.appendChild(tbox); }
    var t = document.createElement('div'); t.className = 'ybs-toast ' + (type === 'err' ? 'err' : 'ok');
    var s = document.createElement('span'); s.textContent = msg;
    var x = document.createElement('button'); x.type = 'button'; x.className = 'ybs-toast-x'; x.setAttribute('aria-label', YBS.t('Kapat')); x.textContent = '×';
    t.appendChild(s); t.appendChild(x); tbox.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('in'); });
    var gone = false;
    function dismiss() { if (gone) return; gone = true; t.classList.remove('in'); t.classList.add('out'); setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 260); }
    x.addEventListener('click', dismiss);
    setTimeout(dismiss, ms || (type === 'err' ? 6500 : 4000));
    while (tbox.children.length > 4) tbox.removeChild(tbox.firstChild);
  };
  // sayfa değişecekse (yönlendirme/yenileme) bildirim bir sonraki sayfada gösterilir
  function toastNext(msg, type) { try { sessionStorage.setItem('ybs-toast', JSON.stringify({ m: msg, t: type || 'ok' })); } catch (e) {} }

  // ---- DOM yardımcıları
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  YBS.remove = function (el) {
    if (!el || !el.parentNode) return;
    if (reduce) { el.parentNode.removeChild(el); return; }
    el.style.overflow = 'hidden'; el.style.height = el.offsetHeight + 'px'; el.style.transition = 'height .22s ease, opacity .22s ease, margin .22s ease, padding .22s ease, border-width .22s ease';
    void el.offsetHeight;
    requestAnimationFrame(function () { el.style.height = '0'; el.style.opacity = '0'; el.style.marginTop = el.style.marginBottom = '0'; el.style.paddingTop = el.style.paddingBottom = '0'; el.style.borderWidth = '0'; });
    setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 280);
  };
  function parse(html) { var tpl = document.createElement('template'); tpl.innerHTML = String(html).trim(); return tpl.content.firstElementChild; }
  YBS.swap = function (el, html) {
    if (!el) return null;
    var n = html ? parse(html) : null;
    if (!n) { YBS.remove(el); return null; }
    var hadFocus = el.contains(document.activeElement);
    el.replaceWith(n); n.classList.add('ybs-new'); setTimeout(function () { n.classList.remove('ybs-new'); }, 1400);
    YBS.init(n);
    if (hadFocus) { var f = $('a[data-quick-edit], .md-btn, summary', n) || $('button:not([disabled]), a[href]', n); if (f) f.focus(); }
    return n;
  };
  YBS.region = function (name, html) {
    $$('[data-region="' + name + '"]').forEach(function (el) {
      var n = parse(html); if (!n) return;
      var hadFocus = el.contains(document.activeElement);
      el.replaceWith(n); YBS.init(n);
      if (hadFocus) { var f = $('summary, button:not([disabled]), a[href]', n); if (f) f.focus(); }
    });
  };
  YBS.renumber = function (map) {
    Object.keys(map || {}).forEach(function (id) {
      var a = $('article.msg-box[data-post="' + id + '"]'); if (!a) return;
      a.setAttribute('data-pos', map[id]); var n = $('.pnum', a); if (n) n.textContent = '#' + map[id];
    });
  };
  // dinamik eklenen içerik için ilk yükleme düzeltmeleri (forum.js yalnızca sayfa açılışında çalışır)
  YBS.inits = YBS.inits || [];
  YBS.init = function (el) {
    $$('.bb-quote', el).forEach(function (q) {
      var body = $('.bq-body', q); if (!body || q.__c) return; q.__c = 1;
      if (body.scrollHeight > 170) {
        q.classList.add('collapsed'); var more = document.createElement('div'); more.className = 'bq-more'; more.textContent = YBS.t('Genişletmek için tıkla ...'); q.appendChild(more);
        more.addEventListener('click', function () { q.classList.remove('collapsed'); if (more.parentNode) more.parentNode.removeChild(more); });
      }
    });
    if (window.YBSEditor && window.YBSEditor.init && el.querySelector && el.querySelector('textarea[name=message]')) { try { window.YBSEditor.init(el); } catch (e) {} }
    YBS.inits.forEach(function (f) { try { f(el); } catch (e) {} });
  };

  // ---- yanıtı uygula
  YBS.on = YBS.on || {};
  YBS.handle = function (j, ctx) {
    if (!j || typeof j !== 'object') return false;
    var M = YBS.modal, inModal = !!(ctx && M && M.has && M.has(ctx));
    if (j.ok === false) {
      var m = j.error || (j.errors && j.errors.join(' ')) || YBS.t('İşlem tamamlanamadı.');
      if (j.reload) { YBS.toast(m, 'err'); setTimeout(function () { location.reload(); }, 1400); return false; }
      if (j.login) { YBS.toast(m, 'err'); setTimeout(function () { location.href = '/giris/?git=' + encodeURIComponent(location.pathname + location.search); }, 1400); return false; }
      if (inModal) M.error(ctx, j.errors || m); else YBS.toast(m, 'err');
      return false;
    }
    var msg = j.message || j.msg;
    if (inModal) { if (j.html) M.html(j.html); else M.close(); }
    if (j.regions) Object.keys(j.regions).forEach(function (k) { YBS.region(k, j.regions[k]); });
    (j.replace || []).forEach(function (r) { var el = $(r.sel); if (el) YBS.swap(el, r.html); });
    (j.remove || []).forEach(function (sel) { YBS.remove($(sel)); });
    if (j.pos) YBS.renumber(j.pos);
    if (j.title) document.title = j.title;
    if (j.url && history.replaceState) { try { history.replaceState(null, '', j.url); } catch (e) {} }
    if (j.redirect) { if (msg) toastNext(msg); location.href = j.redirect; return true; }
    if (j.reload) { if (msg) toastNext(msg); location.reload(); return true; }
    if (msg) YBS.toast(msg, 'ok');
    var cb = ctx && ctx.getAttribute && ctx.getAttribute('data-done');
    if (cb && YBS.on[cb]) { try { YBS.on[cb](j, ctx); } catch (e) {} }
    return true;
  };

  // ---- form[data-ajax]: fetch ile gönder (pencere içinde de dışında da)
  YBS.submit = function (f, submitter) {
    if (f.__busy) return;
    f.__busy = true;
    var btns = $$('button, input[type=submit]', f).filter(function (b) { return !b.disabled; });
    btns.forEach(function (b) { b.disabled = true; });
    f.classList.add('is-busy');
    var data = new FormData(f);
    if (submitter && submitter.name && !data.has(submitter.name)) data.append(submitter.name, submitter.value);
    var url = f.getAttribute('action') || location.pathname + location.search;
    return YBS.post(url, data).then(function (j) { done(); return YBS.handle(j, f); }, function () {
      done(); var m = YBS.t('Bağlantı hatası. İnternet bağlantınızı kontrol edip tekrar deneyin.');
      if (YBS.modal && YBS.modal.has(f)) YBS.modal.error(f, m); else YBS.toast(m, 'err');
    });
    function done() { f.__busy = false; f.classList.remove('is-busy'); btns.forEach(function (b) { b.disabled = false; }); }
  };
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f.matches || !f.matches('form[data-ajax]') || e.defaultPrevented) return;
    if (f.getAttribute('data-confirm') && !window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); return; }
    e.preventDefault(); YBS.submit(f, e.submitter);
  });

  // ---- yerinde güncelleme geri çağrıları (form data-done="ad")
  YBS.on.bookmark = function (j, f) {                                   // yer imi: yıldız yerinde değişir
    var b = $('button', f); if (!b) return;
    b.classList.toggle('on', !!j.on); b.setAttribute('aria-pressed', j.on ? 'true' : 'false'); if (j.icon) b.innerHTML = j.icon; if (j.tip) b.title = j.tip;
  };
  YBS.on.watch = function (j, f) {                                      // konu takibi: düğme yazısı yerinde değişir
    var b = $('button', f); if (!b) return;
    b.classList.toggle('on', !!j.on); b.setAttribute('aria-pressed', j.on ? 'true' : 'false'); var s = $('span', b); if (s) s.textContent = j.label || (j.on ? YBS.t('Takibi bırak') : YBS.t('Takip et'));
  };
  YBS.onReaction = function (btn, j) {                                  // forum.js tepki seçicisi çağırır: düğme + tepki özeti yerinde
    btn.textContent = j.label || YBS.t('👍 Beğen');
    var art = btn.closest('article.msg-box'); if (!art) return;
    var old = $('.react-bar', art); if (old) old.parentNode.removeChild(old);
    if (j.bar) { var n = parse(j.bar), foot = $('.msg-foot', art); if (n) { if (foot) foot.parentNode.insertBefore(n, foot); else art.querySelector('.msg-main').appendChild(n); } }
  };

  // ---- bir sonraki sayfada gösterilecek bildirim
  document.addEventListener('DOMContentLoaded', function () {
    try { var h = sessionStorage.getItem('ybs-toast'); if (h) { sessionStorage.removeItem('ybs-toast'); var o = JSON.parse(h); YBS.toast(o.m, o.t); } } catch (e) {}
  });
})();
