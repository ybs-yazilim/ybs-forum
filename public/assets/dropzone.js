// YBS Forum — sürükle-bırak dosya alanı (bağımlılık yok).
// Biçim: app/views/_dropzone.php (.dz[data-dz] > input.dz-input + [data-dz-area] + [data-dz-list] …). Form aynı kalır: seçilen dosyalar
// <input name="files[]"> içine DataTransfer ile yazılır, sunucu hiçbir şey fark etmez. JavaScript yoksa düz dosya seçici çalışır.
// Genişletme: `dz:add` olayı ({detail:{files:[File…]}}) — düzenleyici panodan/sürüklemeyle gelen dosyaları bu olayla verir; window.YBSDrop.init(kök) sonradan eklenen formlar içindir.
(function () {
  'use strict';
  var TYPE = { doc: 'word', docx: 'word', dot: 'word', dotx: 'word', rtf: 'word', odt: 'word', xls: 'excel', xlsx: 'excel', xlsm: 'excel', csv: 'excel', ods: 'excel',
    ppt: 'ppt', pptx: 'ppt', pps: 'ppt', ppsx: 'ppt', odp: 'ppt', pdf: 'pdf', zip: 'zip', rar: 'zip', '7z': 'zip', tar: 'zip', gz: 'zip', txt: 'txt' };
  var THUMB = /^(jpe?g|png|gif|webp|bmp)$/;
  var canDT = (function () { try { return !!new DataTransfer(); } catch (e) { return false; } })();

  function ext(n) { var i = n.lastIndexOf('.'); return i < 0 ? '' : n.slice(i + 1).toLowerCase(); }
  var DEC = (function () { try { var p = new Intl.NumberFormat(YBS.lang).formatToParts(1.5); for (var i = 0; i < p.length; i++) if (p[i].type === 'decimal') return p[i].value; } catch (e) { /* eski tarayıcı */ } return '.'; })();   // ondalık ayraç etkin dilden (tr: «1,5», en: «1.5»)
  function fmt(b) { return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', DEC) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function el(tag, cls, txt) { var x = document.createElement(tag); if (cls) x.className = cls; if (txt != null) x.textContent = txt; return x; }
  function hasFiles(e) { var t = e.dataTransfer && e.dataTransfer.types; if (!t) return false; for (var i = 0; i < t.length; i++) if (t[i] === 'Files') return true; return false; }
  var CLIP_BAD; try { CLIP_BAD = new RegExp('[^\\p{L}\\p{N}_-]+', 'gu'); } catch (e) { CLIP_BAD = /[^\w-]+/g; }
  function clipName() { return YBS.t('pano').replace(CLIP_BAD, '-').replace(/^-+|-+$/g, '') || 'pano'; }       // panodan yapıştırılan resmin dosya adı öneki (çeviri dosya adı için güvenli hâle getirilir)
  function stamp() { var d = new Date(), p = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()); }

  function init(dz) {
    if (dz.__dz) return; var input = dz.querySelector('.dz-input'), area = dz.querySelector('[data-dz-area]'), list = dz.querySelector('[data-dz-list]'),
      bar = dz.querySelector('[data-dz-bar]'), cnt = dz.querySelector('[data-dz-count]'), msg = dz.querySelector('[data-dz-msg]'), title = dz.querySelector('[data-dz-title]'),
      clear = dz.querySelector('[data-dz-clear]'), form = dz.closest('form');
    if (!input || !area || !list) return;
    var maxMb = parseFloat(dz.dataset.maxMb) || 10, maxBytes = maxMb * 1048576, maxFiles = parseInt(dz.dataset.maxFiles, 10) || 10,
        exts = (dz.dataset.exts || '').split(',').filter(Boolean), items = [], seq = 0, msgTimer = 0, titleText = title ? title.textContent : '';
    dz.classList.add('dz-js'); dz.__dz = { add: add, items: function () { return items.map(function (i) { return i.file; }); } };

    function say(lines) {
      msg.textContent = ''; clearTimeout(msgTimer); if (!lines.length) return;
      lines.slice(0, 4).forEach(function (l) { msg.appendChild(el('div', '', l)); });
      msgTimer = setTimeout(function () { msg.textContent = ''; }, 8000);
    }
    function sync() {
      if (!canDT) return;
      try { var dt = new DataTransfer(); items.forEach(function (i) { dt.items.add(i.file); }); input.files = dt.files; } catch (e) { /* eski tarayıcı: yerel seçici */ }
    }
    function add(files) {
      var errs = [], full = false;
      Array.prototype.forEach.call(files || [], function (f) {
        if (!f || !f.name) return;
        var x = ext(f.name);
        if (exts.length && exts.indexOf(x) < 0) { errs.push(YBS.t('“{ad}” türü desteklenmiyor (izinli: {izinli}).', { ad: f.name, izinli: exts.join(', ') })); return; }
        if (!f.size) { errs.push(YBS.t('“{ad}” boş bir dosya.', { ad: f.name })); return; }
        if (f.size > maxBytes) { errs.push(YBS.t('“{ad}” çok büyük ({boyut}); en fazla {mb} MB yükleyebilirsiniz.', { ad: f.name, boyut: fmt(f.size), mb: maxMb })); return; }
        var key = f.name + '|' + f.size + '|' + f.lastModified;
        for (var k = 0; k < items.length; k++) if (items[k].key === key) return;           // aynı dosya iki kez eklenmez
        if (items.length >= maxFiles) { if (!full) { full = true; errs.push(YBS.t('En fazla {n} dosya ekleyebilirsiniz.', { n: maxFiles })); } return; }
        items.push({ file: f, key: key, id: ++seq, url: '' });
      });
      sync(); render(); say(errs);
    }
    function remove(it, node) {
      var go = function () { if (it.url) URL.revokeObjectURL(it.url); items.splice(items.indexOf(it), 1); sync(); render(); };
      if (node && !window.matchMedia('(prefers-reduced-motion:reduce)').matches) { node.classList.add('dz-out'); setTimeout(go, 150); } else go();
    }
    function render() {
      list.textContent = '';
      var total = 0;
      items.forEach(function (it) {
        total += it.file.size; var x = ext(it.file.name), li = el('li', 'dz-item'), th = el('span', 'dz-thumb');
        if (THUMB.test(x)) { if (!it.url) it.url = URL.createObjectURL(it.file); var im = el('img'); im.src = it.url; im.alt = ''; th.appendChild(im); }
        else { var ic = el('span', 'fi-ico t-' + (TYPE[x] || 'file'), x ? x.slice(0, 4).toUpperCase() : YBS.t('DOSYA')); th.appendChild(ic); }
        var info = el('span', 'dz-info'); info.appendChild(el('span', 'dz-name', it.file.name)); info.title = it.file.name;
        info.appendChild(el('span', 'dz-size', fmt(it.file.size) + (x ? ' · ' + x.toUpperCase() : '')));
        var rm = el('button', 'dz-x', '×'); rm.type = 'button'; rm.setAttribute('aria-label', YBS.t('“{ad}” dosyasını kaldır', { ad: it.file.name })); rm.title = YBS.t('Kaldır');
        rm.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); remove(it, li); });
        li.appendChild(th); li.appendChild(info); li.appendChild(rm); list.appendChild(li);
      });
      if (bar) { bar.hidden = !items.length; }
      if (cnt) {                                                                                   // «<b>3</b> dosya · <b>1,2 MB</b>»: çeviri yer tutucularından parçalanır (HTML'e hiçbir şey gömülmez)
        cnt.textContent = '';
        YBS.t('{n} dosya · {boyut}').split(/(\{n\}|\{boyut\})/).forEach(function (seg) {
          if (seg === '{n}') cnt.appendChild(el('b', '', String(items.length)));
          else if (seg === '{boyut}') cnt.appendChild(el('b', '', fmt(total)));
          else if (seg) cnt.appendChild(document.createTextNode(seg));
        });
      }
    }

    area.addEventListener('click', function () { input.click(); });
    area.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
    input.addEventListener('change', function () { if (!canDT) { items = []; } add(input.files); });                // seçici yalnızca yeni seçimi verir; öncekilerle birleştirilir
    if (clear) clear.addEventListener('click', function () { items.forEach(function (i) { if (i.url) URL.revokeObjectURL(i.url); }); items = []; sync(); render(); say([]); });
    dz.addEventListener('dz:add', function (e) { add((e.detail && e.detail.files) || []); });

    var over = 0;
    function setOver(on) { area.classList.toggle('dz-over', on); if (title) title.textContent = on ? YBS.t('Bırakın, hemen ekleyelim') : titleText; }
    dz.addEventListener('dragenter', function (e) { if (hasFiles(e)) { e.preventDefault(); over++; setOver(true); } });
    dz.addEventListener('dragover', function (e) { if (hasFiles(e)) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; } });
    dz.addEventListener('dragleave', function (e) { if (hasFiles(e) && --over <= 0) { over = 0; setOver(false); } });
    dz.addEventListener('drop', function (e) { if (!hasFiles(e)) return; e.preventDefault(); e.stopPropagation(); over = 0; setOver(false); clearHot(); add(e.dataTransfer.files); });

    if (form) form.addEventListener('submit', function (e) {                                 // gönderirken çift tıklamayı engelle, ilerleme şeridini göster
      if (e.defaultPrevented || !items.length) return;
      if (form.__dzSending) { e.preventDefault(); return; }
      form.__dzSending = true; dz.classList.add('dz-busy');
      setTimeout(function () { Array.prototype.forEach.call(form.querySelectorAll('button:not([type=button]),input[type=submit]'), function (b) { b.disabled = true; b.dataset.dzLabel = b.textContent; if (b.tagName === 'BUTTON') b.textContent = YBS.t('Gönderiliyor…'); }); }, 0);
    });
    window.addEventListener('pageshow', function (e) {                                       // geri tuşuyla dönülürse düğmeler yeniden açılır
      if (!e.persisted || !form || !form.__dzSending) return; form.__dzSending = false; dz.classList.remove('dz-busy');
      Array.prototype.forEach.call(form.querySelectorAll('button[data-dz-label]'), function (b) { b.disabled = false; b.textContent = b.dataset.dzLabel; });
    });
    render();
  }

  // dosya sürüklenirken sayfadaki tüm alanlar belirginleşir; forma bırakılan dosya o formun alanına gider; sayfa dosyaya yönlenmez
  var depth = 0;
  function zones() { return document.querySelectorAll('.dz-js'); }
  function clearHot() { depth = 0; Array.prototype.forEach.call(zones(), function (z) { z.classList.remove('dz-hot'); }); }
  function zoneOf(e) { var f = e.target && e.target.closest ? e.target.closest('form') : null; return f ? f.querySelector('.dz-js') : null; }
  document.addEventListener('dragenter', function (e) { if (!hasFiles(e) || !zones().length) return; depth++; Array.prototype.forEach.call(zones(), function (z) { z.classList.add('dz-hot'); }); });
  document.addEventListener('dragleave', function (e) { if (hasFiles(e) && --depth <= 0) clearHot(); });
  document.addEventListener('dragend', clearHot);
  document.addEventListener('dragover', function (e) { if (hasFiles(e) && zones().length) { e.preventDefault(); if (zoneOf(e)) e.dataTransfer.dropEffect = 'copy'; } });
  document.addEventListener('drop', function (e) {
    if (!hasFiles(e) || !zones().length) return;
    e.preventDefault(); clearHot(); var z = zoneOf(e); if (z && z.__dz) z.__dz.add(e.dataTransfer.files);
  });
  // panodaki resim (ekran görüntüsü vb.) formun dosya alanına eklenir; metin yapıştırma etkilenmez
  document.addEventListener('paste', function (e) {
    var cd = e.clipboardData; if (!cd || !cd.files || !cd.files.length) return;
    var z = zoneOf(e); if (!z || !z.__dz) return;
    var onlyFiles = true; for (var i = 0; i < cd.types.length; i++) if (cd.types[i] !== 'Files') onlyFiles = false;
    var out = Array.prototype.map.call(cd.files, function (f, k) { return /^image\./i.test(f.name) ? new File([f], clipName() + '-' + stamp() + (k ? '-' + (k + 1) : '') + '.' + (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg'), { type: f.type }) : f; });
    if (onlyFiles) e.preventDefault();
    z.__dz.add(out);
  });

  function initAll(root) { Array.prototype.forEach.call((root || document).querySelectorAll('[data-dz]'), init); }
  window.YBSDrop = { init: initAll };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { initAll(); }); else initAll();
})();
