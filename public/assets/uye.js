// YBS Forum — üye profili ve Üyeler dizini (bağımlılık yok; layout.php'ye defer ile bağlıdır, ziyaretçide de çalışır).
//   1) Profil sekmeleri: yenilemesiz geçiş, içerik ilk açılışta tembel (?sekme=…&parca=1) getirilir; adres karması #profile-posts · #latest-activity · #recent-content · #about.
//      JavaScript yokken aynı bağlantılar (?sekme=…) tam sayfa açılır.
//   2) «Daha fazla göster» (a[data-pf-more]): sonraki öğeleri yerinde ekler; JavaScript yokken sayfa sayfa gezdirir.
//   3) Profil mesajı / yorum kutuları: odakta genişler, Ctrl+Enter gönderir; gönderme/silme ajax.js (form[data-ajax]) ile yerinde yapılır — burada yalnız sonuç geri çağrıları var.
//   4) «Üye bul» otomatik tamamlama: [data-member-ac] taşıyan her alan. Değer boş = virgülle ayrılmış alıcı listesi (son parça aranır); "go" = seçilen üyenin profiline gider.
(function () {
  'use strict';
  var doc = document, win = window, root = doc.documentElement;
  root.classList.add('uye-js');
  var $ = function (s, r) { return (r || doc).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); };
  var YBS = win.YBS = win.YBS || {}; YBS.on = YBS.on || {};
  function toast(m, t) { if (YBS.toast) YBS.toast(m, t); }
  function plain(e) { return e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0; }

  // ------------------------------------------------------------ 1) profil sekmeleri
  function initProfile(pf) {
    var tabs = $$('.pf-tabs [role=tab]', pf), host = $('.pf-panes', pf);
    if (!tabs.length || !host) return;
    var base = pf.getAttribute('data-url') || location.pathname;
    function byKey(k) { for (var i = 0; i < tabs.length; i++) if (tabs[i].getAttribute('data-tab') === k) return tabs[i]; return null; }
    function byHash(h) { h = String(h || '').replace(/^#/, ''); for (var i = 0; i < tabs.length; i++) if (tabs[i].getAttribute('data-hash') === h) return tabs[i]; return null; }
    function paneOf(k) { return $('.pf-pane[data-tab="' + k + '"]', host); }
    function load(k, pane, tab) {
      pane.innerHTML = '<div class="pf-load" role="status"></div>'; pane.firstChild.textContent = YBS.t('Yükleniyor…');
      fetch(base + '?sekme=' + encodeURIComponent(k) + '&parca=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { if (!r.ok) throw r.status; return r.text(); })
        .then(function (h) { pane.innerHTML = h; if (YBS.init) YBS.init(pane); })
        .catch(function () {
          pane.innerHTML = '';
          var d = doc.createElement('div'); d.className = 'pf-err'; d.appendChild(doc.createTextNode(YBS.t('İçerik yüklenemedi.') + ' '));
          var a = doc.createElement('a'); a.href = '#'; a.textContent = YBS.t('Yeniden dene');
          a.addEventListener('click', function (e) { e.preventDefault(); load(k, pane, tab); });
          d.appendChild(a); pane.appendChild(d);
        });
    }
    function select(k, push, focus) {
      var tab = byKey(k); if (!tab) return;
      tabs.forEach(function (t) { var on = t === tab; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1; });
      $$('.pf-pane', host).forEach(function (p) { p.hidden = p.getAttribute('data-tab') !== k; });
      var pane = paneOf(k);
      if (!pane) {
        pane = doc.createElement('div'); pane.className = 'pf-pane'; pane.id = 'pf-pane-' + k; pane.setAttribute('role', 'tabpanel');
        pane.setAttribute('aria-labelledby', 'pf-tab-' + k); pane.setAttribute('data-tab', k); host.appendChild(pane); tab.setAttribute('aria-controls', pane.id); load(k, pane, tab);
      }
      pane.hidden = false;
      if (push && location.hash !== '#' + tab.getAttribute('data-hash')) { try { history.pushState({ pfTab: k }, '', '#' + tab.getAttribute('data-hash')); } catch (e) { /* adres karması ayarlanamadı: sorun değil */ } }
      if (tab.scrollIntoView) { try { tab.scrollIntoView({ block: 'nearest', inline: 'nearest' }); } catch (e) {} }
      if (focus) tab.focus();
    }
    var first = tabs.filter(function (t) { return t.classList.contains('on'); })[0] || tabs[0];
    tabs.forEach(function (t) { t.tabIndex = t === first ? 0 : -1; });
    pf.addEventListener('click', function (e) {
      var a = e.target.closest('.pf-tabs [role=tab]'); if (!a || plain(e)) return;
      e.preventDefault(); select(a.getAttribute('data-tab'), true);
    });
    pf.addEventListener('keydown', function (e) {
      var a = e.target.closest && e.target.closest('.pf-tabs [role=tab]'); if (!a) return;
      var i = tabs.indexOf(a), n = tabs.length, to = -1;
      if (e.key === 'ArrowRight') to = (i + 1) % n; else if (e.key === 'ArrowLeft') to = (i + n - 1) % n; else if (e.key === 'Home') to = 0; else if (e.key === 'End') to = n - 1;
      if (to < 0) return; e.preventDefault(); select(tabs[to].getAttribute('data-tab'), true, true);
    });
    win.addEventListener('popstate', function () { var t = byHash(location.hash) || tabs[0]; select(t.getAttribute('data-tab'), false); });
    var h0 = byHash(location.hash);
    if (h0 && h0 !== first) select(h0.getAttribute('data-tab'), false);
  }
  $$('[data-pf]').forEach(initProfile);

  // ------------------------------------------------------------ 2) «Daha fazla göster»
  doc.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-pf-more]'); if (!a || plain(e)) return;
    e.preventDefault(); if (a.__busy) return;
    a.__busy = true; a.classList.add('is-busy'); a.setAttribute('aria-busy', 'true');
    var href = a.getAttribute('href');
    fetch(href + (href.indexOf('?') > -1 ? '&' : '?') + 'parca=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { if (!r.ok) throw r.status; return r.text(); })
      .then(function (h) {
        var foot = a.closest('.pf-more'), host = foot && foot.parentNode; if (!host) { location.href = href; return; }
        var tpl = doc.createElement('template'); tpl.innerHTML = h.trim();
        var nodes = Array.prototype.slice.call(tpl.content.childNodes), focusEl = null;
        host.removeChild(foot);
        nodes.forEach(function (n) { if (!focusEl && n.nodeType === 1 && !n.classList.contains('pf-more')) focusEl = n; host.appendChild(n); });
        if (focusEl) { focusEl.setAttribute('tabindex', '-1'); try { focusEl.focus({ preventScroll: true }); } catch (x) {} }
        if (YBS.init) YBS.init(host);
      })
      .catch(function () { a.__busy = false; a.classList.remove('is-busy'); a.removeAttribute('aria-busy'); toast(YBS.t('İçerik yüklenemedi. Lütfen tekrar deneyin.'), 'err'); });
  });

  // ------------------------------------------------------------ 3) profil mesajı / yorum kutuları
  doc.addEventListener('focusin', function (e) {
    var t = e.target; if (t.matches && t.matches('.pf-compose textarea')) t.closest('.pf-compose').classList.add('open');
  });
  doc.addEventListener('focusout', function (e) {
    var t = e.target; if (!(t.matches && t.matches('.pf-compose textarea'))) return;
    var f = t.closest('.pf-compose');
    setTimeout(function () { if (f && !t.value.trim() && !f.contains(doc.activeElement)) f.classList.remove('open'); }, 140);
  });
  doc.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && e.target.matches && e.target.matches('.pf-compose textarea')) {
      e.preventDefault(); var f = e.target.form; if (f && f.requestSubmit) f.requestSubmit(); else if (f) f.submit();
    }
  });
  YBS.on.pfpost = function (j, f) { var t = $('textarea', f); if (t) t.value = ''; f.classList.remove('open'); };
  YBS.on.pfcomment = function (j) { if (j && j.ppid) { var i = $('#pp-' + j.ppid + ' .pp-cform input[type=text]'); if (i) i.focus(); } };

  // «Bul» / «Moderatör araçları» menüleri: dışarı tıklama ve Esc (modal.js yalnız giriş yapmış üyede yüklenir; ikisi birlikte çalışınca zarar vermez)
  doc.addEventListener('click', function (e) { $$('.pf details.tools[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
  doc.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    $$('.pf details.tools[open]').forEach(function (d) { d.open = false; var s = $('summary', d); if (s && d.contains(doc.activeElement)) s.focus(); });
  });

  // ------------------------------------------------------------ 4) «Üye bul» otomatik tamamlama
  var AC = { box: null, list: null, input: null, items: [], idx: -1, seq: 0, timer: 0, ctl: null, cache: {} };
  function acBuild() {
    if (AC.box) return;
    var b = doc.createElement('div'); b.className = 'uyac'; b.hidden = true; b.innerHTML = '<ul role="listbox" id="uyac-list"></ul>';
    doc.body.appendChild(b); AC.box = b; AC.list = $('ul', b); AC.list.setAttribute('aria-label', YBS.t('Eşleşen üyeler'));
    b.addEventListener('mousedown', function (e) { e.preventDefault(); var li = e.target.closest('li[data-i]'); if (li) pick(parseInt(li.getAttribute('data-i'), 10)); });
  }
  function isGo(inp) { return inp.getAttribute('data-member-ac') === 'go'; }
  function token(inp) {
    var v = inp.value;
    if (isGo(inp)) return { start: 0, end: v.length, text: v.trim() };
    var pos = inp.selectionStart == null ? v.length : inp.selectionStart;
    var s = pos > 0 ? v.lastIndexOf(',', pos - 1) + 1 : 0, e = v.indexOf(',', pos); if (e < 0) e = v.length;
    return { start: s, end: e, text: v.slice(s, e).trim() };
  }
  function place() {
    if (!AC.input || !AC.box || AC.box.hidden) return;
    var r = AC.input.getBoundingClientRect();
    AC.box.style.left = Math.round(r.left + win.pageXOffset) + 'px'; AC.box.style.top = Math.round(r.bottom + win.pageYOffset + 2) + 'px'; AC.box.style.minWidth = Math.round(r.width) + 'px';
  }
  function close() {
    if (AC.box) AC.box.hidden = true;
    if (AC.input) { AC.input.setAttribute('aria-expanded', 'false'); AC.input.removeAttribute('aria-activedescendant'); }
    AC.items = []; AC.idx = -1;
  }
  function avatar(r) {
    if (r.avatar_url) { var im = doc.createElement('img'); im.className = 'av'; im.src = r.avatar_url; im.alt = ''; im.width = 26; im.height = 26; return im; }
    var s = doc.createElement('span'); s.className = 'av'; s.style.background = 'hsl(' + (((r.id * 47) + 13) % 360) + ',42%,46%)'; s.textContent = String(r.username || '?').charAt(0).toUpperCase(); return s;
  }
  function render(rows) {
    if (!rows || !rows.length || !AC.input) { close(); return; }
    acBuild(); AC.items = rows; AC.idx = -1; AC.list.innerHTML = '';
    rows.forEach(function (r, i) {
      var li = doc.createElement('li'); li.setAttribute('role', 'option'); li.id = 'uyac-o-' + i; li.setAttribute('data-i', i); li.setAttribute('aria-selected', 'false');
      var t = doc.createElement('span'), b = doc.createElement('b'); b.textContent = r.username; t.appendChild(b);
      if (r.title) { var s = doc.createElement('small'); s.textContent = r.title; t.appendChild(s); }
      li.appendChild(avatar(r)); li.appendChild(t); AC.list.appendChild(li);
    });
    AC.box.hidden = false; AC.input.setAttribute('aria-expanded', 'true'); AC.input.setAttribute('aria-controls', 'uyac-list'); place();
  }
  function mark(i) {
    var lis = $$('li', AC.list); if (!lis.length) return;
    AC.idx = (i + lis.length) % lis.length;
    lis.forEach(function (li, k) { var on = k === AC.idx; li.classList.toggle('on', on); li.setAttribute('aria-selected', on ? 'true' : 'false'); });
    AC.input.setAttribute('aria-activedescendant', 'uyac-o-' + AC.idx);
    if (lis[AC.idx].scrollIntoView) lis[AC.idx].scrollIntoView({ block: 'nearest' });
  }
  function pick(i) {
    var r = AC.items[i], inp = AC.input; if (!r || !inp) return;
    if (isGo(inp)) { location.href = r.url; return; }
    var t = token(inp), v = inp.value, head = v.slice(0, t.start).replace(/\s+$/, ''), tail = v.slice(t.end).replace(/^[\s,]+/, '');
    var out = (head ? head + ' ' : '') + r.username + ', ' + tail, caret = out.length - tail.length;
    inp.value = out; try { inp.setSelectionRange(caret, caret); } catch (e) {}
    close(); inp.focus();
  }
  function query(q) {
    var key = q.toLowerCase();
    if (AC.cache[key]) { render(AC.cache[key]); return; }
    if (AC.ctl) { try { AC.ctl.abort(); } catch (e) {} }
    var my = ++AC.seq; AC.ctl = win.AbortController ? new AbortController() : null;
    fetch('/uyeler/bul/?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' }, signal: AC.ctl ? AC.ctl.signal : undefined })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (my !== AC.seq) return; if (!j || !j.ok) { close(); return; } AC.cache[key] = j.results; render(j.results); })
      .catch(function () { /* iptal edilen / başarısız istek: öneri gösterilmez */ });
  }
  function refresh(inp) {
    AC.input = inp; var t = token(inp);
    if (t.text.length < 2) { AC.seq++; close(); return; }
    query(t.text);
  }
  doc.addEventListener('focusin', function (e) {
    var t = e.target; if (!(t.matches && t.matches('[data-member-ac]')) || t.__acReady) return;
    t.__acReady = true; t.setAttribute('role', 'combobox'); t.setAttribute('aria-autocomplete', 'list'); t.setAttribute('aria-haspopup', 'listbox'); t.setAttribute('aria-expanded', 'false');
  });
  doc.addEventListener('input', function (e) {
    var t = e.target; if (!(t.matches && t.matches('[data-member-ac]'))) return;
    clearTimeout(AC.timer); AC.input = t; AC.timer = setTimeout(function () { refresh(t); }, 160);
  });
  doc.addEventListener('keydown', function (e) {
    var t = e.target; if (!(t.matches && t.matches('[data-member-ac]'))) return;
    var open = AC.box && !AC.box.hidden && AC.input === t;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (open) { e.preventDefault(); mark(AC.idx + (e.key === 'ArrowDown' ? 1 : -1)); } else if (token(t).text.length >= 2) { e.preventDefault(); refresh(t); }
    } else if (e.key === 'Enter') {
      if (open && AC.idx >= 0) { e.preventDefault(); pick(AC.idx); }
    } else if (e.key === 'Escape') {
      if (open) { e.preventDefault(); e.stopPropagation(); close(); }
    }
  }, true);
  doc.addEventListener('focusout', function (e) {
    var t = e.target; if (t.matches && t.matches('[data-member-ac]')) setTimeout(function () { if (AC.input === t && doc.activeElement !== t) close(); }, 160);
  });
  win.addEventListener('resize', place); win.addEventListener('scroll', place, true);
})();
