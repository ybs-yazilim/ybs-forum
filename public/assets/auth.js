// YBS Forum — giriş/kayıt açılır penceresi ve CAPTCHA yükleyici (bağımlılık yok).
// Başlıktaki "Giriş yap" / "Kayıt ol" bağlantıları (data-auth) pencerede açılır; JavaScript kapalıysa ya da orta tıklamayla
// aynı bağlantılar tam sayfa olarak çalışır. reCAPTCHA / Turnstile betikleri yalnızca CAPTCHA gerektiren bir form göründüğünde yüklenir.
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var ovl, box, lastFocus, busy = false;

  // ------------------------------------------------------------ CAPTCHA
  var scripts = {};
  function loadScript(src, key) {
    if (!scripts[key]) scripts[key] = new Promise(function (ok, no) {
      var s = document.createElement('script'); s.src = src; s.async = true; s.onload = ok; s.onerror = no; document.head.appendChild(s);
    });
    return scripts[key];
  }
  function theme() { return document.documentElement.getAttribute('data-mode') === 'dark' ? 'dark' : 'light'; }
  function failed(el) { return function () { var h = document.createElement('div'); h.className = 'hint'; h.textContent = YBS.t('Güvenlik doğrulaması yüklenemedi. Sayfayı yenileyip tekrar deneyin.'); el.textContent = ''; el.appendChild(h); }; }
  function v3src(key) { return 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key); }
  function initCaptcha(root) {
    $$('[data-captcha]', root).forEach(function (el) {
      if (el.getAttribute('data-ready')) return; el.setAttribute('data-ready', '1');
      var t = el.getAttribute('data-captcha'), key = el.getAttribute('data-sitekey');
      if (t === 'recaptcha_v2') loadScript('https://www.google.com/recaptcha/api.js?render=explicit', 'rc2').then(function () {
        window.grecaptcha.ready(function () { window.grecaptcha.render(el, { sitekey: key, theme: theme() }); });
      }, failed(el));
      else if (t === 'turnstile') loadScript('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', 'ts').then(function () {
        window.turnstile.render(el, { sitekey: key, theme: 'auto' });
      }, failed(el));
      else if (t === 'recaptcha_v3') loadScript(v3src(key), 'rc3');
    });
  }
  // reCAPTCHA v3: gönderimden hemen önce görünmez belirteç alınır
  function withCaptcha(form) {
    var v3 = $('[data-captcha=recaptcha_v3]', form); if (!v3) return Promise.resolve();
    var key = v3.getAttribute('data-sitekey');
    return loadScript(v3src(key), 'rc3').then(function () {
      return new Promise(function (ok, no) {
        window.grecaptcha.ready(function () {
          window.grecaptcha.execute(key, { action: v3.getAttribute('data-action') || 'submit' }).then(function (tok) {
            var i = $('input[name=captcha_token]', form);
            if (!i) { i = document.createElement('input'); i.type = 'hidden'; i.name = 'captcha_token'; form.appendChild(i); }
            i.value = tok; ok();
          }, no);
        });
      });
    });
  }

  // ------------------------------------------------------------ açılır pencere
  function here() {
    var p = location.pathname + location.search;
    return /^\/(giris|kayit|auth)\//.test(p) ? '/' : p;
  }
  function withGit(href) {
    var u = new URL(href, location.origin);
    if (!u.searchParams.get('git') || u.searchParams.get('git') === '/') u.searchParams.set('git', here());
    return u.pathname + u.search;
  }
  function build() {
    if (ovl) return;
    ovl = document.createElement('div'); ovl.className = 'ovl'; ovl.hidden = true;
    ovl.setAttribute('role', 'dialog'); ovl.setAttribute('aria-modal', 'true'); ovl.setAttribute('aria-label', YBS.t('Giriş ve kayıt'));
    ovl.innerHTML = '<div class="ovl-card"><button type="button" class="ovl-x">×</button><div class="ovl-body"></div></div>';
    $('.ovl-x', ovl).setAttribute('aria-label', YBS.t('Kapat'));
    document.body.appendChild(ovl); box = $('.ovl-body', ovl);
    ovl.addEventListener('mousedown', function (e) { if (e.target === ovl) close(); });
    $('.ovl-x', ovl).addEventListener('click', close);
    box.addEventListener('submit', onSubmit);
  }
  function show(html) {
    box.innerHTML = html;
    if ($('[data-reload]', box)) { location.reload(); return; }
    initCaptcha(box);
    var f = $('input:not([type=hidden]):not([type=checkbox])', box); if (f) f.focus();
  }
  function load(url) {
    var ld = document.createElement('div'); ld.className = 'ovl-load'; ld.textContent = YBS.t('Yükleniyor…'); box.textContent = ''; box.appendChild(ld);
    fetch(url, { credentials: 'same-origin', headers: { 'X-Overlay': '1' } })
      .then(function (r) { return r.text(); }).then(show)
      .catch(function () { location.href = url; });             // pencere açılamazsa tam sayfaya git
  }
  function open(url) {
    build(); lastFocus = document.activeElement; ovl.hidden = false; document.documentElement.classList.add('ovl-open'); load(url);
  }
  var standalone = false;                                        // /giris/ ya da /kayit/ adresi doğrudan açıldıysa kart pencereye taşınır
  function close() {
    if (!ovl || ovl.hidden) return;
    if (standalone) { location.href = '/'; return; }
    ovl.hidden = true; document.documentElement.classList.remove('ovl-open');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  function onSubmit(e) {
    var f = e.target.closest('form[data-auth-form]'); if (!f) return;
    e.preventDefault(); if (busy) return; busy = true;
    var btn = $('button:not([type=button])', f); if (btn) btn.disabled = true;
    withCaptcha(f).then(function () {
      return fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'X-Overlay': '1', 'Accept': 'application/json' } });
    }).then(function (r) { return r.json(); }).then(function (j) {
      busy = false;
      if (j.ok) {
        if (!j.redirect) { location.reload(); return; }
        var a = new URL(j.redirect, location.origin);
        if (a.pathname + a.search === location.pathname + location.search) location.reload(); else location.href = j.redirect;
      } else if (j.html) show(j.html);
      else location.reload();                                    // oturum süresi dolmuş: sayfayı yenile
    }).catch(function () { busy = false; f.submit(); });         // olmazsa düz (tam sayfa) gönderim
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-auth]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    var url = withGit(a.getAttribute('href'));
    if (ovl && !ovl.hidden) load(url); else open(url);
  });
  document.addEventListener('keydown', function (e) {
    if (!ovl || ovl.hidden) return;
    if (e.key === 'Escape') { close(); return; }
    if (e.key !== 'Tab') return;                                 // odak pencerenin içinde kalsın
    var f = $$('a[href],button:not([disabled]),input:not([type=hidden]):not([disabled]),select,textarea', ovl).filter(function (x) { return x.offsetParent !== null; });
    if (!f.length) return;
    var first = f[0], last = f[f.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  // ------------------------------------------------------------ doğrudan /giris/ ve /kayit/ adresi: kart açılır pencere olarak gösterilir
  // (sunucunun çizdiği hata iletileri ve girilen değerler korunur; JavaScript yoksa sayfa olduğu gibi çalışır)
  var page = $('.auth-page'), pcard = page && $('.auth-card[data-auth-mode]', page);
  if (pcard) {
    standalone = true; build();
    var cb = $('.card-b', pcard);                                // oturum bayrakları ("giriş yapmalısınız") da pencerenin içine alınır
    if (cb) $$('main .flash').forEach(function (f) { if (!pcard.contains(f)) cb.insertBefore(f, cb.firstChild); });
    box.innerHTML = ''; box.appendChild(pcard); page.style.display = 'none';
    ovl.hidden = false; document.documentElement.classList.add('ovl-open');
    var fi = $('input:not([type=hidden]):not([type=checkbox])', box); if (fi) fi.focus();
  }
  // ------------------------------------------------------------ tam sayfa formları (/parola-sifirla/, /bize-ulasin/) ve CAPTCHA
  initCaptcha(standalone ? box : document);
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.closest || f.closest('.ovl') || !$('[data-captcha=recaptcha_v3]', f)) return;
    e.preventDefault();
    withCaptcha(f).then(function () { f.submit(); }, function () { f.submit(); });
  });
})();
