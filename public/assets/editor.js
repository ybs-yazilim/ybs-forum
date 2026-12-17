/*! YBS Forum — zengin metin düzenleyici (editor.js)
 *
 *  Sıfırdan yazıldı: üçüncü taraf düzenleyici/kitaplık, CDN ya da harici betik YOK. Kullanıcı biçimlenmiş metni yazarken görür (WYSIWYG);
 *  forma ise düz BBCode gider (alan: message). Sunucu (app/lib/bbcode.php) BBCode'u yine kendisi temizler ve çizer — istemci HTML'ine
 *  ASLA güvenilmez, düzenleyici yalnızca BBCode üretir.
 *
 *  Kayıpsız gidiş-dönüş:  bbToHtml()  BBCode → düzenleyici HTML'i   (sunucunun ayrıştırıcısının BİREBİR kopyası üzerinden)
 *                         htmlToBb()  düzenleyici DOM'u → BBCode
 *  Her BBCode düğümü bir öğeye karşılık gelir ve özgün açılış/kapanış etiketi öğede saklanır (data-o / data-c), böylece değiştirilmemiş
 *  içerik aynen geri yazılır. Doğal düzenlenemeyen yapılar (EK, MEDYA, TABLO, KULLANICI, RESİM, HR, bozuk listeler…) "çip" olarak
 *  özgün BBCode'larıyla (data-bb) saklanır ve olduğu gibi çıkarılır.
 *
 *  Bölümler: 1 yardımcılar · 2 ayrıştırıcı · 3 BBCode→HTML · 4 HTML→BBCode · 5 düğüm ağacı işlemleri (biçim/satır komutları)
 *            6 düzenleyici (araç çubuğu, olaylar, geri al, yapıştır, önizleme) · 7 başlatma
 */
(function (global) {
'use strict';
if (global.YBSEditor) return;
var doc = document;

/* ======================================================================= 1. YARDIMCILAR */
var MK1 = String.fromCharCode(0xFDD0), MK2 = String.fromCharCode(0xFDD1);   // geçici seçim işaretleri (Unicode "noncharacter": gerçek metinde bulunmaz)
var TS = String.fromCharCode(0xFDD2);         // etiket başı işareti (yalnızca serileştirme sırasında; fin() kaldırır)
var ZW = String.fromCharCode(0x200B);         // sıfır genişlikli boşluk (etiket birleşmesini engellemek için)
function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
function escA(s) { return esc(s).replace(/"/g, '&quot;'); }
function phpTrim(s) { return String(s).replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, ''); }
function phpInt(s) { var m = /^[ \t\n\r\v\f]*([+-]?\d+)/.exec(String(s)); return m ? parseInt(m[1], 10) : 0; }
function isNode(k) { return k !== null && typeof k === 'object' && typeof k.n === 'string'; }
function each(list, fn) { Array.prototype.forEach.call(list, fn); }
/** sunucu mb_strlen() ile aynı: UTF-16 çift karakterleri (emoji vb.) tek sayılır */
function cpLen(s) { return Array.from(String(s)).length; }
function $(s, r) { return (r || doc).querySelector(s); }
function $$(s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); }
function el(tag, cls, attrs) {
  var e = doc.createElement(tag);
  if (cls) e.className = cls;
  if (attrs) for (var k in attrs) if (Object.prototype.hasOwnProperty.call(attrs, k)) e.setAttribute(k, attrs[k]);
  return e;
}
function decodeEnt(s) {
  return String(s).replace(/&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos);/gi, function (m, e) {
    var l = e.toLowerCase();
    if (l === 'amp') return '&'; if (l === 'lt') return '<'; if (l === 'gt') return '>'; if (l === 'quot') return '"'; if (l === 'apos') return "'";
    var cp = l.charAt(1) === 'x' ? parseInt(l.slice(2), 16) : parseInt(l.slice(1), 10);
    try { return String.fromCodePoint(cp); } catch (x) { return m; }
  });
}
/** bbcode.php safeUrl() kopyası (yalnızca düzenleyicide bağlantıyı göstermek için) */
function safeUrl(u) {
  u = phpTrim(decodeEnt(u)).replace(/[\x00-\x1f\x7f]+/g, '').replace(/ /g, '%20');
  if (u === '' || u.indexOf('\\') >= 0 || u.length > 2000) return '';
  if (/^(https?:\/\/|mailto:|\/)/i.test(u)) return u;
  if (/^[\w.\-]+\.[a-z]{2,}(\/|$)/i.test(u)) return 'http://' + u;
  return '';
}
/** [IMG] için izin verilen adres: dış resim yalnızca http(s); site içi yol yalnızca resim/dosya klasörlerinden (bbcode.php) */
var IMG_OK = /^(?:https?:\/\/|\/(?:assets|attachments|avatar|eklenti-dosya)\/)/i;

/* ======================================================================= 2. AYRIŞTIRICI (bbcode.php tokenize/build kopyası) */
var KNOWN = {}; ('b i u s url email img quote code icode php html list * size color font left center right indent spoiler media attach heading table tr td th hr user plain ispoiler').split(' ').forEach(function (n) { KNOWN[n] = 1; });
var RAWT = { code: 1, icode: 1, php: 1, html: 1, plain: 1 };
// PCRE'deki \s (UTF-8 kipi kapalı) = boşluk, \t, \n, \x0B, \f, \r  — JS'deki \s Unicode boşluklarını da kapsadığı için açıkça yazıldı
var TAG_SRC = '\\[(\\/?)([a-zA-Z*]{1,12})(?:=("[^"\\]]*"|[^\\]]*?)|[ \\t\\n\\x0B\\f\\r]+([^\\]]*?))?\\]';

var MAX_TOKENS = 8000, MAX_DEPTH = 40;          // bbcode.php güvenlik sınırları: en çok 8000 etiket, en çok 40 iç içe düğüm; fazlası düz metin sayılır
function tokenize(src) {
  var out = [], pos = 0, m, cnt = 0, capped = false, re = new RegExp(TAG_SRC, 'g');
  while ((m = re.exec(src)) !== null) {
    if (cnt >= MAX_TOKENS) { capped = true; break; }
    cnt++;
    if (m.index > pos) out.push({ k: 't', raw: src.slice(pos, m.index), a: pos, b: m.index });
    var arg = m[3] !== undefined ? m[3].replace(/^"+|"+$/g, '') : (m[4] !== undefined ? m[4] : '');
    out.push({ k: m[1] === '/' ? 'c' : 'o', name: m[2].toLowerCase(), arg: arg, raw: m[0], a: m.index, b: m.index + m[0].length });
    pos = m.index + m[0].length;
  }
  if (pos < src.length) out.push({ k: 't', raw: src.slice(pos), a: pos, b: src.length, tail: capped });
  return out;
}

/** Düğüm: {n:ad, a:argüman, o:açılış etiketi, c:kapanış etiketi|null, kids:[metin|düğüm|{lit}], s,e:kaynak aralığı, src, raw?:true} */
function build(tokens, src) {
  var root = { n: '', a: '', o: '', c: null, kids: [], s: 0, e: src.length, src: src };
  var stack = [root], i = 0, n = tokens.length;
  function top() { return stack[stack.length - 1]; }
  function pop(end) { var nd = stack.pop(); nd.e = end; top().kids.push(nd); }
  while (i < n) {
    var tk = tokens[i];
    if (tk.k === 't') { top().kids.push(tk.tail ? { lit: tk.raw } : tk.raw); i++; continue; }      // etiket sınırı aşıldıysa kalan metin (içindeki etiketler dahil) aynen korunur
    if (!KNOWN[tk.name]) { top().kids.push(tk.raw); i++; continue; }          // bilinmeyen etiket: düz metin (sunucu da böyle)
    if (tk.k === 'o') {
      if (RAWT[tk.name]) {                                                    // içerik ham: kapanışa kadar topla
        var buf = '', j = i + 1, found = false;
        for (; j < n; j++) {
          if (tokens[j].k === 'c' && tokens[j].name === tk.name) { found = true; break; }
          buf += tokens[j].raw;
        }
        top().kids.push({ n: tk.name, a: tk.arg, o: tk.raw, c: found ? tokens[j].raw : null, kids: [buf], raw: true, s: tk.a, e: found ? tokens[j].b : src.length, src: src, eof: !found });
        i = found ? j + 1 : n; continue;
      }
      if (tk.name === 'hr') { top().kids.push({ n: 'hr', a: '', o: tk.raw, c: null, kids: [], s: tk.a, e: tk.b, src: src }); i++; continue; }
      if (tk.name === '*' && top().n === '*') pop(tk.a);                      // liste öğesi: önceki * 'ı kapat
      if (stack.length > MAX_DEPTH) { top().kids.push({ lit: tk.raw }); i++; continue; }     // aşırı derin yuva: açılış etiketi düz metin (aynen korunur)
      stack.push({ n: tk.name, a: tk.arg, o: tk.raw, c: null, kids: [], s: tk.a, e: -1, src: src });
      i++; continue;
    }
    var found2 = -1;                                                          // kapanış etiketi
    for (var d = stack.length - 1; d > 0; d--) { if (stack[d].n === tk.name) { found2 = d; break; } }
    if (found2 > 0) {
      while (stack.length - 1 > found2) pop(tk.a);
      stack[found2].c = tk.raw; pop(tk.b);
    } else top().kids.push({ lit: tk.raw });                                  // eşsiz kapanış etiketi: düz metin (sunucu da böyle) — çıktıda "lit" olarak işaretlenir
    i++;
  }
  while (stack.length > 1) { stack[stack.length - 1].eof = true; pop(src.length); }   // belge sonunda kapanan düğümler: kapanış etiketi yazılmaz (data-nc)
  return root;
}
function parseBb(bb) { var src = String(bb).replace(/\r\n?/g, '\n'); return build(tokenize(src), src); }

/** bbcode.php plainText() */
function plainText(kids) {
  var s = '';
  for (var i = 0; i < kids.length; i++) { var k = kids[i]; s += typeof k === 'string' ? k : (k.lit !== undefined ? k.lit : (k.cur ? '' : plainText(k.kids))); }
  return s;
}
function openName(s) { var m = /^\[([a-zA-Z*]+)/.exec(s || ''); return m ? m[1] : ''; }
function defOpen(n) { return '[' + n.n.toUpperCase() + ']'; }

/* ======================================================================= 3. BBCode → DÜZENLEYİCİ HTML'İ */
var SZ = { 1: 11, 2: 13, 3: 15, 4: 18, 5: 22, 6: 26, 7: 32 };      // bbcode.php [SIZE] eşlemesi (px)
var SZ_REV = { 11: 1, 13: 2, 15: 3, 18: 4, 22: 5, 26: 6, 32: 7 };
var COLOR_RE = /^(#[0-9a-f]{3,8}|[a-z]{3,20}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*[\d.]+\s*)?\))$/i;
var FONT_RE; try { FONT_RE = new RegExp('^[\\p{L}\\p{N}_ \\-]{2,40}$', 'u'); } catch (x) { FONT_RE = /^[\w \-]{2,40}$/; }
var MEDIA_NAMES = { youtube: 'YouTube', vimeo: 'Vimeo', dailymotion: 'Dailymotion' };

function textHtml(s) { return esc(s).replace(/\n/g, '<br>'); }
function rawOf(n) { return n.rawText !== undefined ? n.rawText : n.src.slice(n.s, n.e); }
/** data-o / data-c: açılış-kapanış etiketi öntanımlıdan farklıysa (ya da always) öğeye yazılır → aynen geri çıkar */
function dataAttrs(n, always) {
  var h = '', o = n.o || defOpen(n);
  if (always || o !== defOpen(n) || n.n === 'php' || n.n === 'html' || n.n === 'ispoiler') h += ' data-o="' + escA(o) + '"';   // php/html/ispoiler: öğenin öntanımlı etiketi [CODE]/[SPOILER] olduğundan her zaman yazılır
  if (n.c && n.c !== '[/' + openName(o) + ']') h += ' data-c="' + escA(n.c) + '"';
  if (n.eof) h += ' data-nc="1"';
  return h;
}
function chipHtml(n, cls, inner, block, title) {
  var t = block ? 'div' : 'span';
  return '<' + t + ' class="ybe-chip ' + cls + (block ? ' ybe-block' : '') + '" contenteditable="false" data-bb="' + escA(rawOf(n)) + '"' +
    (title ? ' title="' + escA(title) + '" aria-label="' + escA(title) + '"' : '') + '>' + inner + '</' + t + '>';
}
function clip(s, n) { s = String(s).replace(/\s+/g, ' ').trim(); return s.length > n ? s.slice(0, n - 1) + '…' : s; }
function listClean(n) {
  var k = n.kids, i = 0;
  if (k.length && typeof k[0] === 'string' && /^[ \t\n\r\0\x0B]*$/.test(k[0])) i = 1;
  for (; i < k.length; i++) { var x = k[i]; if (x && x.cur) continue; if (!(isNode(x) && x.n === '*' && x.o === '[*]' && !x.c && !x.raw)) return false; }
  return true;
}
function tableInfo(n) {
  var rows = 0, cols = 0, cells = [];
  (function walk(kids) {
    kids.forEach(function (x) {
      if (!isNode(x) || x.raw) return;
      if (x.n === 'tr') {
        rows++; var c = 0, row = [];
        x.kids.forEach(function (y) { if (isNode(y) && (y.n === 'td' || y.n === 'th')) { c++; row.push(clip(plainText(y.kids), 22)); } });
        cols = Math.max(cols, c); cells.push(row);
      } else walk(x.kids);
    });
  })(n.kids);
  return { rows: rows, cols: cols, cells: cells };
}
function wrapperHtml(n, ctx) { return '<span class="ybe-w"' + dataAttrs(n, true) + '>' + emitKids(n.kids, ctx) + '</span>'; }

function emitKids(kids, ctx) {
  var h = '';
  for (var i = 0; i < kids.length; i++) {
    var k = kids[i];
    if (typeof k === 'string') h += textHtml(k);
    else if (k.cur) h += (k.cur === 1 ? MK1 : MK2);
    else if (k.lit !== undefined) h += '<span class="ybe-lit" data-lit="1">' + esc(k.lit) + '</span>';
    else h += emitNode(k, ctx);
  }
  return h;
}

function emitNode(n, ctx) {
  var nm = n.n, arg = phpTrim(n.a), inner;
  switch (nm) {
    case 'b': case 'i': case 'u': case 's':
      return '<' + nm + dataAttrs(n) + '>' + emitKids(n.kids, ctx) + '</' + nm + '>';
    case 'size':
      return '<span class="ybe-f" style="font-size:' + (SZ[phpInt(arg)] || 15) + 'px"' + dataAttrs(n, true) + '>' + emitKids(n.kids, ctx) + '</span>';
    case 'color':
      return '<span class="ybe-f"' + (COLOR_RE.test(arg) ? ' style="color:' + escA(arg) + '"' : '') + dataAttrs(n, true) + '>' + emitKids(n.kids, ctx) + '</span>';
    case 'font':
      return '<span class="ybe-f"' + (FONT_RE.test(arg) ? ' style="font-family:' + escA(arg) + ',sans-serif"' : '') + dataAttrs(n, true) + '>' + emitKids(n.kids, ctx) + '</span>';
    case 'url': {
      var href = safeUrl(arg !== '' ? arg : plainText(n.kids));
      if (!href || ctx.inA) return wrapperHtml(n, ctx);
      return '<a class="ybe-a" href="' + escA(href) + '"' + dataAttrs(n, true) + '>' + emitKids(n.kids, { inA: true }) + '</a>';
    }
    case 'email': {
      var mail = arg !== '' ? arg : plainText(n.kids);
      if (!/^[^\s@<>"']+@[^\s@<>"']+\.[^\s@<>"']+$/.test(mail) || ctx.inA) return wrapperHtml(n, ctx);
      return '<a class="ybe-a ybe-mail" href="mailto:' + escA(mail) + '"' + dataAttrs(n, true) + '>' + emitKids(n.kids, { inA: true }) + '</a>';
    }
    case 'img': {
      var src = safeUrl(plainText(n.kids));
      if (IMG_OK.test(src) && !/[\s"<>]/.test(src))
        return chipHtml(n, 'ybe-img', '<img src="' + escA(src) + '" alt="" loading="lazy" referrerpolicy="no-referrer" draggable="false">', false, YBS.t('Resim'));
      return chipHtml(n, 'ybe-img ybe-bad', '<span class="ybe-ct">' + esc(YBS.t('Resim: {adres}', { adres: clip(plainText(n.kids), 40) })) + '</span>', false, YBS.t('Resim'));
    }
    case 'attach': {
      var aid = phpInt(plainText(n.kids));
      return chipHtml(n, 'ybe-attach', (aid > 0 ? '<img src="/attachments/' + aid + '/?inline=1" alt="" loading="lazy" draggable="false">' : '') + '<span class="ybe-ct">' + esc(YBS.t('Ek')) + (aid > 0 ? ' #' + aid : '') + '</span>', false, YBS.t('Ek dosyası'));
    }
    case 'media': {
      var site = arg.toLowerCase(), mid = phpTrim(plainText(n.kids));
      return chipHtml(n, 'ybe-media', '<span class="ybe-ct">' + esc(MEDIA_NAMES[site] || YBS.t('Medya')) + ' · ' + esc(clip(mid, 30)) + '</span>', false, YBS.t('{ad} videosu', { ad: MEDIA_NAMES[site] || YBS.t('Medya') }));
    }
    case 'user':
      return chipHtml(n, 'ybe-user', '<span class="ybe-ct">@' + esc(clip(plainText(n.kids).replace(/^@/, ''), 40)) + '</span>', false, YBS.t('Üye bağlantısı'));
    case 'hr': return chipHtml(n, 'ybe-hr', '<hr>', true, YBS.t('Yatay çizgi'));
    case 'table': {
      var ti = tableInfo(n), tb = '';
      ti.cells.slice(0, 4).forEach(function (r) { tb += '<tr>' + r.slice(0, 4).map(function (c) { return '<td>' + esc(c) + '</td>'; }).join('') + '</tr>'; });
      return chipHtml(n, 'ybe-tbl', '<span class="ybe-ct">' + esc(YBS.t('Tablo · {satir} satır × {sutun} sütun', { satir: ti.rows, sutun: ti.cols })) + '</span><table class="ybe-tp"><tbody>' + tb + '</tbody></table>', true, YBS.t('Tablo'));
    }
    case 'quote': {
      var who = arg !== '' ? phpTrim(arg.split(',')[0]) : '';
      return '<blockquote class="bb-quote"' + (who !== '' ? ' data-who="' + escA(who) + '"' : '') + dataAttrs(n) + '>' + emitKids(n.kids, ctx) + '</blockquote>';
    }
    case 'code': case 'php': case 'html':
      return '<div class="bb-code ybe-code"' + dataAttrs(n) + '>' + esc(n.kids[0] || '') + '<br data-ph="1"></div>';
    case 'icode': return '<code class="bb-icode"' + dataAttrs(n) + '>' + esc(n.kids[0] || '') + '</code>';
    case 'plain': return '<span class="ybe-plain"' + dataAttrs(n) + '>' + esc(n.kids[0] || '') + '</span>';
    case 'list': {
      if (!listClean(n)) return chipHtml(n, 'ybe-rawlist', '<span class="ybe-ct">' + esc(YBS.t('Liste (özel biçim)')) + '</span><span class="ybe-rawtxt">' + esc(clip(plainText(n.kids), 160)) + '</span>', true, YBS.t('Liste (düzenlenemeyen biçim)'));
      var tag = (arg !== '' && arg !== '0') ? 'ol' : 'ul', lead = '', ks = n.kids.slice();
      if (ks.length && typeof ks[0] === 'string') lead = ks.shift();
      var h = '<' + tag + ' class="bb-list ybe-list"' + (n.synth ? '' : ' data-lead="' + escA(lead) + '"') + dataAttrs(n) + '>', marks = '';
      ks.forEach(function (x) {
        if (x.cur) { marks += (x.cur === 1 ? MK1 : MK2); return; }
        h += '<li>' + marks + emitKids(x.kids, ctx) + '</li>'; marks = '';
      });
      if (marks) { if (/<\/li>$/.test(h)) h = h.slice(0, -5) + marks + '</li>'; else h += '<li>' + marks + '</li>'; }
      return h + '</' + tag + '>';
    }
    case '*': return chipHtml(n, 'ybe-orph', '<span class="ybe-ct">• ' + esc(clip(plainText(n.kids), 60)) + '</span>', false, YBS.t('Liste öğesi'));
    case 'left': case 'center': case 'right':
      return '<div class="al-' + nm + '"' + dataAttrs(n) + '>' + emitKids(n.kids, ctx) + '</div>';
    case 'indent': {
      var lv = Math.max(1, Math.min(5, phpInt(arg) || 1));
      return '<div class="indent" style="margin-left:' + (24 * lv) + 'px"' + dataAttrs(n) + '>' + emitKids(n.kids, ctx) + '</div>';
    }
    case 'heading': {
      var hl = ['1', '2', '3'].indexOf(arg) >= 0 ? +arg : 2;
      return '<div class="ybe-h ybe-h' + hl + '" data-lv="' + hl + '"' + dataAttrs(n) + '>' + emitKids(n.kids, ctx) + '</div>';
    }
    case 'spoiler': case 'ispoiler':
      return '<div class="ybe-spoiler" data-title="' + escA(arg !== '' ? arg : YBS.t('Gizli içerik')) + '"' + dataAttrs(n) + '>' + emitKids(n.kids, ctx) + '</div>';
  }
  return wrapperHtml(n, ctx);      // tr/td/th (tablo dışında) ve her şey: içeriği düzenlenebilir ama etiketleri korunan sarmalayıcı
}

function bbToHtml(bb) { return emitKids(parseBb(bb).kids, { inA: false }); }

/* ======================================================================= 4. DÜZENLEYİCİ DOM'U → BBCode */
var GENERIC_BLOCK = { DIV: 1, P: 1, SECTION: 1, ARTICLE: 1, HEADER: 1, FOOTER: 1, MAIN: 1, ASIDE: 1, NAV: 1, FIGURE: 1, FIGCAPTION: 1, ADDRESS: 1, DL: 1, DT: 1, DD: 1, CENTER: 1 };
var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEMPLATE: 1, IFRAME: 1, OBJECT: 1, EMBED: 1, HEAD: 1, META: 1, LINK: 1, SVG: 1, CANVAS: 1, VIDEO: 1, AUDIO: 1, SELECT: 1, BUTTON: 1, INPUT: 1, TEXTAREA: 1, FORM: 1, TITLE: 1 };
var SEM_CLASS = /(?:^|\s)(?:ybe-code|ybe-h|ybe-spoiler|al-left|al-center|al-right|indent|ybe-w|ybe-f|ybe-plain|ybe-list|ybe-chip|ybe-lit)(?:\s|$)/;
function isSemantic(e) { return e.hasAttribute('data-bb') || e.hasAttribute('data-lit') || e.hasAttribute('data-o') || SEM_CLASS.test(e.getAttribute('class') || ''); }
function isGenericBlock(e) { return GENERIC_BLOCK[e.tagName] === 1 && !isSemantic(e); }
function T(s) { return TS + s; }
var DANG = /^\[\/?[a-zA-Z*]{1,12}(?:=|[ \t\n\x0B\f\r])/;
/** Çıktının sonunda kapanmamış bir "[ad " öneki varsa sonraki etiketin ']' ini yutar; "[" den sonra sıfır genişlikli boşluk koyarak engellenir */
function guardTail(out) {
  var i = out.indexOf('[', out.lastIndexOf(']') + 1);
  while (i >= 0) {
    if (DANG.test(out.substr(i, 20))) { out = out.slice(0, i + 1) + ZW + out.slice(i + 1); i = out.indexOf('[', i + 2); }
    else i = out.indexOf('[', i + 1);
  }
  return out;
}
function fin(s) {
  if (s.indexOf(TS) < 0) return s;
  var parts = s.split(TS), out = parts[0];
  for (var i = 1; i < parts.length; i++) out = guardTail(out) + parts[i];
  return out;
}
/** e'den sonra (kök dahil yukarı doğru) yazılacak içerik yok mu? */
function nothingAfter(e, root) {
  for (var n = e; n && n !== root; n = n.parentNode) {
    for (var s = n.nextSibling; s; s = s.nextSibling) {
      if (s.nodeType === 3 ? s.data !== '' : (s.nodeType === 1 && !(s.tagName === 'BR' && s.hasAttribute('data-ph')))) return false;
    }
  }
  return true;
}
function closer(e, open, ctx) { return (e.hasAttribute('data-nc') && nothingAfter(e, ctx.root)) ? '' : T(closeFor(e, open)); }
var OPEN_OK = /^\[[a-zA-Z*]{1,12}(?:=[^\]]*|[ \t\n\x0B\f\r][^\]]*)?\]$/;
function okOpen(e, names) {
  var o = e.getAttribute('data-o');
  if (o && OPEN_OK.test(o) && names.indexOf(openName(o).toLowerCase()) >= 0) return o;
  return null;
}
var CLOSE_OK = /^\[\/([a-zA-Z*]{1,12})(?:=[^\]]*|[ \t\n\x0B\f\r][^\]]*)?\]$/;
function closeFor(e, open) {
  var c = e.getAttribute('data-c'), nm = openName(open), m = c ? CLOSE_OK.exec(c) : null;
  if (m && m[1].toLowerCase() === nm.toLowerCase()) return c;
  return '[/' + nm + ']';
}
/** Metindeki biçim etiketi gibi görünen dizgiler [PLAIN] ile korunur (kullanıcının yazdığı "[b]" gerçek kalın olmasın) */
function protect(run) {
  if (run.indexOf('[') < 0) return run;
  return run.replace(new RegExp(TAG_SRC, 'g'), function (m, slash, name) {
    var nm = name.toLowerCase();
    if (!KNOWN[nm]) return m;
    if (nm === 'plain' || m.toLowerCase().indexOf('[/plain') >= 0) return '[' + ZW + m.slice(1);
    return '[PLAIN]' + m + '[/PLAIN]';
  });
}
function rawText(e) {
  var s = '';
  for (var n = e.firstChild; n; n = n.nextSibling) {
    if (n.nodeType === 3) s += n.data.replace(/\r\n?/g, '\n');
    else if (n.nodeType === 1) { if (n.tagName === 'BR') { if (!n.hasAttribute('data-ph')) s += '\n'; } else s += rawText(n); }
  }
  return s;
}
function rawWrap(e, names, canon, ctx) {
  var open = okOpen(e, names) || canon, nm = openName(open).toLowerCase(), body = rawText(e);
  body = body.replace(new RegExp(TAG_SRC, 'g'), function (m, slash, name) { return (slash === '/' && name.toLowerCase() === nm) ? '[' + ZW + m.slice(1) : m; });
  return T(open) + body + closer(e, open, ctx);
}
function wrapEl(e, names, canon, ctx) {
  var open = okOpen(e, names) || canon;
  return T(open) + serKids(e, ctx) + closer(e, open, ctx);
}
function argSafe(s) { return String(s).replace(/\]/g, '%5D').replace(/"/g, '%22').replace(/[\r\n]+/g, ' '); }

function serKids(parent, ctx, dropTrailBr) {
  var out = '', run = '', pend = false, any = false, last = parent.lastChild;
  function flush() { if (run !== '') { out += protect(run); run = ''; } }
  function lastCh() { return run !== '' ? run.charAt(run.length - 1) : out.charAt(out.length - 1); }
  function sep() { if (pend) { flush(); out += '\n'; pend = false; } }
  for (var nd = parent.firstChild; nd; nd = nd.nextSibling) {
    var t = nd.nodeType;
    if (t === 3) { var d = nd.data; if (d !== '') { sep(); run += d.replace(/\r\n?/g, '\n'); any = true; } continue; }
    if (t !== 1) continue;
    var tag = nd.tagName;
    if (tag === 'BR') {
      if (nd.hasAttribute('data-ph')) continue;
      if (dropTrailBr && nd === last) continue;
      sep(); run += '\n'; any = true; continue;
    }
    if (SKIP_TAGS[tag]) continue;
    if (isGenericBlock(nd)) {                       // <div>/<p> satırı (yapıştırılan HTML ya da tarayıcının kendi eklediği satırlar)
      flush();
      if (pend) out += '\n'; else if (any && lastCh() !== '\n') out += '\n';
      out += serLine(nd, ctx); pend = true; any = true; continue;
    }
    sep(); flush();
    out += serEl(nd, ctx); any = true;
  }
  flush();
  return out;
}
function serLine(e, ctx) {
  var inner = (e.childNodes.length === 1 && e.firstChild.nodeName === 'BR') ? '' : serKids(e, ctx, true);
  if (ctx.foreign && inner !== '') {
    var al = (e.style && e.style.textAlign) || e.getAttribute('align') || (e.tagName === 'CENTER' ? 'center' : '');
    if (al === 'center' || al === 'right') return T('[' + al.toUpperCase() + ']') + inner + T('[/' + al.toUpperCase() + ']');
  }
  return inner;
}
function serEl(e, ctx) {
  if (e.hasAttribute('data-bb')) return T(e.getAttribute('data-bb'));
  if (e.hasAttribute('data-lit')) return T(e.textContent);
  switch (e.tagName) {
    case 'B': case 'STRONG': return wrapEl(e, ['b'], '[B]', ctx);
    case 'I': case 'EM': return wrapEl(e, ['i'], '[I]', ctx);
    case 'U': case 'INS': return wrapEl(e, ['u'], '[U]', ctx);
    case 'S': case 'STRIKE': case 'DEL': return wrapEl(e, ['s'], '[S]', ctx);
    case 'SPAN': return serSpan(e, ctx);
    case 'FONT': return ctx.foreign ? serFont(e, ctx) : serKids(e, ctx);
    case 'A': return serLink(e, ctx);
    case 'BLOCKQUOTE': return wrapEl(e, ['quote'], '[QUOTE]', ctx);
    case 'UL': case 'OL': return serList(e, ctx);
    case 'PRE': return rawWrap(e, ['code', 'php', 'html'], '[CODE]', ctx);
    case 'CODE': return rawWrap(e, ['icode'], '[ICODE]', ctx);
    case 'H1': case 'H2': return T('[HEADING=1]') + serKids(e, ctx) + T('[/HEADING]');
    case 'H3': return T('[HEADING=2]') + serKids(e, ctx) + T('[/HEADING]');
    case 'H4': case 'H5': case 'H6': return T('[HEADING=3]') + serKids(e, ctx) + T('[/HEADING]');
    case 'DIV': return serDiv(e, ctx);
    case 'IMG': {
      var src = e.getAttribute('src') || '';
      return IMG_OK.test(src) && !/[\s"<>\[\]]/.test(src) ? T('[IMG]') + src + T('[/IMG]') : '';
    }
    case 'HR': return T('[HR]');
    case 'TABLE': return serTable(e, ctx);
    case 'DETAILS': {
      var sm = e.querySelector('summary'), title = sm ? phpTrim(sm.textContent) : '', body = '';
      for (var c = e.firstChild; c; c = c.nextSibling) { if (c !== sm) { var w = doc.createElement('div'); w.appendChild(c.cloneNode(true)); body += serKids(w, ctx); } }
      return T('[SPOILER' + (title !== '' && title !== 'Gizli içerik' && title !== YBS.t('Gizli içerik') ? '=' + argSafe(title) : '') + ']') + body + T('[/SPOILER]');   // i18n-ok: sunucunun kaynak dildeki varsayılan başlığı (yapıştırılan sayfa metni) başlık sayılmaz
    }
    case 'LI': return serKids(e, ctx);
  }
  return serKids(e, ctx);
}
function serSpan(e, ctx) {
  if (e.classList.contains('ybe-plain')) return rawWrap(e, ['plain'], '[PLAIN]', ctx);
  var o = e.getAttribute('data-o'), nm = o ? openName(o).toLowerCase() : '';
  if (o && OPEN_OK.test(o) && KNOWN[nm] && !RAWT[nm] && nm !== 'hr') return T(o) + serKids(e, ctx) + closer(e, o, ctx);
  return ctx.foreign ? serStyled(e, ctx) : serKids(e, ctx);
}
/** Yabancı (yapıştırılan) HTML: yalnızca kalın/italik/altı çizili/üstü çizili korunur; renk, boyut, yazı tipi atılır */
function serStyled(e, ctx) {
  var st = e.style, inner = serKids(e, ctx), pre = '', post = '';
  var fw = st.fontWeight, fs = st.fontStyle, td = st.textDecorationLine || st.textDecoration || '';
  if (inner === '') return '';
  if (fw === 'bold' || fw === 'bolder' || +fw >= 600) { pre += '[B]'; post = '[/B]' + post; }
  if (fs === 'italic' || fs === 'oblique') { pre += '[I]'; post = '[/I]' + post; }
  if (/underline/.test(td)) { pre += '[U]'; post = '[/U]' + post; }
  if (/line-through/.test(td)) { pre += '[S]'; post = '[/S]' + post; }
  return T(pre) + inner + T(post);
}
function serFont(e, ctx) {
  var o = e.getAttribute('data-o');
  if (o && OPEN_OK.test(o)) return T(o) + serKids(e, ctx) + closer(e, o, ctx);
  return serKids(e, ctx);
}
function serLink(e, ctx) {
  var o = e.getAttribute('data-o'), nm = o ? openName(o).toLowerCase() : '';
  if (o && OPEN_OK.test(o) && (nm === 'url' || nm === 'email')) return T(o) + serKids(e, ctx) + closer(e, o, ctx);
  var href = (e.getAttribute('href') || '').trim(), inner = serKids(e, ctx);
  if (/^mailto:/i.test(href)) { var m = href.slice(7).split('?')[0]; return T('[EMAIL' + (inner === m ? ']' : '=' + argSafe(m) + ']')) + inner + T('[/EMAIL]'); }
  if (!/^(https?:\/\/|\/(?!\/))/i.test(href)) return inner;
  if (inner === '') return '';
  return inner === href ? T('[URL]') + href + T('[/URL]') : T('[URL=' + argSafe(href) + ']') + inner + T('[/URL]');
}
function serDiv(e, ctx) {
  var cl = e.classList;
  if (cl.contains('ybe-code')) return rawWrap(e, ['code', 'php', 'html'], '[CODE]', ctx);
  if (cl.contains('ybe-h')) { var lv = e.getAttribute('data-lv'); return wrapEl(e, ['heading'], '[HEADING=' + (/^[123]$/.test(lv) ? lv : '1') + ']', ctx); }
  if (cl.contains('ybe-spoiler')) return wrapEl(e, ['spoiler', 'ispoiler'], '[SPOILER]', ctx);
  if (cl.contains('al-left')) return wrapEl(e, ['left'], '[LEFT]', ctx);
  if (cl.contains('al-center')) return wrapEl(e, ['center'], '[CENTER]', ctx);
  if (cl.contains('al-right')) return wrapEl(e, ['right'], '[RIGHT]', ctx);
  if (cl.contains('indent')) return wrapEl(e, ['indent'], '[INDENT]', ctx);
  return serKids(e, ctx);
}
function serList(e, ctx) {
  var open = okOpen(e, ['list']) || (e.tagName === 'OL' ? '[LIST=1]' : '[LIST]');
  var fromSrc = e.hasAttribute('data-lead'), out = T(open) + (fromSrc ? e.getAttribute('data-lead') : '\n'), loose = '';
  function flushLoose() { if (loose !== '') { out += T('[*]') + loose + (fromSrc ? '' : '\n'); loose = ''; } }
  for (var c = e.firstChild; c; c = c.nextSibling) {
    if (c.nodeType === 1 && c.tagName === 'LI') { flushLoose(); out += T('[*]') + serKids(c, ctx) + (fromSrc ? '' : '\n'); }
    else if (c.nodeType === 1 && !(c.tagName === 'BR' && c.hasAttribute('data-ph'))) { var w = doc.createElement('div'); w.appendChild(c.cloneNode(true)); loose += serKids(w, ctx); }
    else if (c.nodeType === 3 && phpTrim(c.data) !== '') loose += protect(c.data);
  }
  flushLoose();
  return out + closer(e, open, ctx);
}
function serTable(e, ctx) {
  var out = T('[TABLE]') + '\n';
  each(e.querySelectorAll('tr'), function (tr) {
    out += T('[TR]') + '\n';
    each(tr.children, function (c) {
      if (c.tagName !== 'TD' && c.tagName !== 'TH') return;
      var tg = c.tagName === 'TH' ? 'TH' : 'TD';
      out += T('[' + tg + ']') + serKids(c, ctx).replace(/\n+$/, '') + T('[/' + tg + ']') + '\n';
    });
    out += T('[/TR]') + '\n';
  });
  return out + T('[/TABLE]');
}

/** Düzenleyici DOM'u (ya da HTML dizgesi) → BBCode. opt.foreign: yapıştırılan yabancı HTML (stil süzgeci açık) */
function htmlToBb(input, opt) {
  var root = input;
  if (typeof input === 'string') { root = new DOMParser().parseFromString(input, 'text/html').body; }       // etkin olmayan belge: <img onerror> gibi içerik çalışmaz (güvenlik denetçisi notu)
  return fin(serKids(root, { foreign: !!(opt && opt.foreign), root: root }));
}

/* ======================================================================= 5. DÜĞÜM AĞACI İŞLEMLERİ
 * Biçim ve satır komutları DOM'u elle değiştirmez: seçim iki işaretle (MK1/MK2) BBCode'a yazılır, BBCode ağaca çevrilir,
 * ağaçta düzenlenir ({cur:1}, {cur:2} imleç düğümleri), yeniden HTML'e çevrilip seçim işaretlerden geri kurulur.
 * Böylece her komut kayıpsız gidiş-dönüş çatısının içinde kalır ve tarayıcıdaki execCommand farklarına bağlı değildir. */
var INLINE_FMT = { b: 1, i: 1, u: 1, s: 1, size: 1, color: 1, font: 1, url: 1, email: 1 };
var CONTAINERS = { quote: 1, spoiler: 1, ispoiler: 1, left: 1, center: 1, right: 1, indent: 1, '*': 1 };
var ATOMS = { img: 1, attach: 1, media: 1, user: 1, hr: 1, table: 1 };

function mkNode(name, arg, kids) {
  return { n: name, a: arg || '', o: '[' + name.toUpperCase() + (arg ? '=' + arg : '') + ']', c: null, kids: kids || [], synth: true };
}
function cloneHdr(n) { var c = {}; for (var k in n) if (k !== 'kids' && k !== '_c') c[k] = n[k]; c.kids = []; return c; }
function isCur(k) { return k !== null && typeof k === 'object' && k.cur !== undefined; }
function isBlank(k) { return typeof k === 'string' && /^[ \t\n]*$/.test(k); }
function isNlOnly(k) { return typeof k === 'string' && /^\n+$/.test(k); }
function isEdNode(k) { return isNode(k) && !k.raw && k.rawText === undefined; }

function extractCursors(node) {
  for (var i = 0; i < node.kids.length; i++) {
    var k = node.kids[i];
    if (typeof k === 'string') {
      if (k.indexOf(MK1) < 0 && k.indexOf(MK2) < 0) continue;
      var rep = [];
      k.split(new RegExp('(' + MK1 + '|' + MK2 + ')')).forEach(function (sg) {
        if (sg === MK1) rep.push({ cur: 1 }); else if (sg === MK2) rep.push({ cur: 2 }); else if (sg !== '') rep.push(sg);
      });
      node.kids.splice.apply(node.kids, [i, 1].concat(rep));
      i += rep.length - 1;
    } else if (isEdNode(k)) extractCursors(k);
  }
}
function markCur(n) {
  var c = false;
  for (var i = 0; i < n.kids.length; i++) {
    var k = n.kids[i];
    if (isCur(k)) c = true; else if (isEdNode(k) && markCur(k)) c = true;
  }
  n._c = c; return c;
}
function findPath(node, id) {
  for (var i = 0; i < node.kids.length; i++) {
    var k = node.kids[i];
    if (isCur(k) && k.cur === id) return [{ n: node, i: i }];
    if (isEdNode(k)) { var p = findPath(k, id); if (p) { p.unshift({ n: node, i: i }); return p; } }
  }
  return null;
}
function findParent(tree, target) {
  for (var i = 0; i < tree.kids.length; i++) {
    var k = tree.kids[i];
    if (k === target) return { node: tree, idx: i };
    if (isEdNode(k)) { var r = findParent(k, target); if (r) return r; }
  }
  return null;
}
function removeCur(tree, id) { var p = findPath(tree, id); if (p) { var l = p[p.length - 1]; l.n.kids.splice(l.i, 1); } }
/** imleci bir üst düzeye çıkarır: bulunduğu düğüm imlecin iki yanına bölünür (boş yarılar atılır) */
function liftOnce(path) {
  var L = path.length; if (L < 2) return false;
  var P = path[L - 1].n, ci = path[L - 1].i, G = path[L - 2].n, gi = path[L - 2].i;
  var left = P.kids.slice(0, ci), right = P.kids.slice(ci + 1), cur = P.kids[ci], rep = [];
  if (left.length) { P.kids = left; rep.push(P); }
  rep.push(cur);
  if (right.length) { var R = cloneHdr(P); R.kids = right; rep.push(R); }
  G.kids.splice.apply(G.kids, [gi, 1].concat(rep));
  return true;
}
/** imleci, eşleşen satır içi atalardan (en üsttekine kadar) çıkarır → eşleşen düğümler imleçleri kuşatmaz */
function liftThrough(tree, id, matches) {
  for (var guard = 0; guard < 200; guard++) {
    var path = findPath(tree, id); if (!path) return;
    var top = -1;
    for (var d = path.length - 1; d >= 1; d--) {
      var nd = path[d].n; if (!INLINE_FMT[nd.n]) break;
      if (matches(nd)) top = d;
    }
    if (top < 0) return;
    for (var n = path.length - top; n > 0; n--) liftOnce(findPath(tree, id));
  }
}
function unwrapMatching(kids, matches) {
  var out = [];
  kids.forEach(function (k) {
    if (isEdNode(k) && INLINE_FMT[k.n]) { k.kids = unwrapMatching(k.kids, matches); if (matches(k)) { Array.prototype.push.apply(out, k.kids); return; } }
    out.push(k);
  });
  return out;
}
/** aralıktaki (imleç 1 → imleç 2) satır içi içeriği spec.make ile sarar; atada zaten biçim varsa dokunmaz */
function walkOn(node, st, spec, has) {
  var out = [], grp = null;
  function close() {
    if (!grp) return;
    var g = grp; grp = null;
    var head = [], tail = [];
    while (g.length && isNlOnly(g[0])) head.push(g.shift());
    while (g.length && isNlOnly(g[g.length - 1])) tail.unshift(g.pop());
    Array.prototype.push.apply(out, head);
    if (g.length && !g.every(isBlank)) { var w = spec.make(g); w.kids = unwrapMatching(w.kids, spec.matches); out.push(w); }
    else Array.prototype.push.apply(out, g);
    Array.prototype.push.apply(out, tail);
  }
  for (var i = 0; i < node.kids.length; i++) {
    var k = node.kids[i];
    if (isCur(k)) { close(); st.inR = (k.cur === 1); out.push(k); continue; }
    var inRange = st.inR || (isEdNode(k) && k._c);
    if (!inRange) { close(); out.push(k); continue; }
    if (typeof k === 'string' || k.lit !== undefined) { if (has) out.push(k); else (grp = grp || []).push(k); continue; }
    if (!isEdNode(k) || ATOMS[k.n]) { close(); out.push(k); continue; }
    if (INLINE_FMT[k.n]) {
      if (!k._c) { if (has) out.push(k); else (grp = grp || []).push(k); }
      else { close(); walkOn(k, st, spec, has || spec.matches(k)); out.push(k); }
      continue;
    }
    close(); walkOn(k, st, spec, has); out.push(k);     // blok: içine in
  }
  close();
  node.kids = out;
}
function walkOff(node, st, matches) {
  var out = [];
  for (var i = 0; i < node.kids.length; i++) {
    var k = node.kids[i];
    if (isCur(k)) { st.inR = (k.cur === 1); out.push(k); continue; }
    if (!isEdNode(k)) { out.push(k); continue; }
    if (!st.inR && !k._c) { out.push(k); continue; }
    if (st.inR && !k._c && INLINE_FMT[k.n] && matches(k)) { walkOff(k, st, matches); Array.prototype.push.apply(out, k.kids); continue; }
    walkOff(k, st, matches); out.push(k);
  }
  node.kids = out;
}
/** spec: {matches(düğüm), make(çocuklar)→düğüm, on:bool} */
function inlineOp(tree, spec) {
  markCur(tree);
  if (spec.on) { walkOn(tree, { inR: false }, spec, false); return; }
  liftThrough(tree, 1, spec.matches); liftThrough(tree, 2, spec.matches);
  markCur(tree); walkOff(tree, { inR: false }, spec.matches);
}
/** aralıktaki boş olmayan metnin biçim durumu: {any, all} */
function fmtState(tree, matches) {
  var any = false, all = true, inR = false;
  (function walk(node, has) {
    for (var i = 0; i < node.kids.length; i++) {
      var k = node.kids[i];
      if (isCur(k)) { inR = (k.cur === 1); continue; }
      if (typeof k === 'string' || (k && k.lit !== undefined)) {
        var tx = typeof k === 'string' ? k : k.lit;
        if (inR && !isBlank(tx)) { any = true; if (!has) all = false; }
        continue;
      }
      if (!isEdNode(k) || ATOMS[k.n]) continue;
      walk(k, has || (INLINE_FMT[k.n] === 1 && matches(k)));
    }
  })(tree, false);
  return { any: any, all: any && all };
}

/* ---- satır işlemleri */
function hasCursor(kids, id) {
  for (var i = 0; i < kids.length; i++) { var k = kids[i]; if (isCur(k) && k.cur === id) return true; if (isEdNode(k) && hasCursor(k.kids, id)) return true; }
  return false;
}
function explode(kids) {
  var out = [];
  kids.forEach(function (k) {
    if (isEdNode(k) && INLINE_FMT[k.n]) Array.prototype.push.apply(out, splitInlineAtNl(k)); else out.push(k);
  });
  return out;
}
function splitInlineAtNl(n) {
  var inner = explode(n.kids), res = [], cur = [];
  function flushCur() { if (cur.length) { var c = cloneHdr(n); c.kids = cur; res.push(c); cur = []; } }
  inner.forEach(function (k) {
    if (typeof k === 'string' && k.indexOf('\n') >= 0) {
      k.split('\n').forEach(function (p, i) { if (i > 0) { flushCur(); res.push('\n'); } if (p !== '') cur.push(p); });
    } else cur.push(k);
  });
  flushCur();
  return res;
}
var SWB = { quote: 1, list: 1, code: 1, php: 1, html: 1, heading: 1, left: 1, center: 1, right: 1, indent: 1, table: 1 };   // sunucunun çevresindeki satır sonunu yuttuğu bloklar
function isSwNode(k) { return isNode(k) && SWB[k.n] === 1; }
/** satırlara böler: gerçek "\n" ve blok düğümlerinin (alıntı, liste, kod, başlık, hizalama…) iki yanı satır sınırıdır (sunucu da blok yanındaki satır sonunu yutar) */
function splitLines(kids) {
  var lines = [[]], brk = false;
  function cur() { return lines[lines.length - 1]; }
  function startLine() { lines.push([]); brk = false; }
  kids.forEach(function (k) {
    if (typeof k === 'string' && k.indexOf('\n') >= 0) {
      k.split('\n').forEach(function (p, i) {
        if (i > 0) startLine(); else if (brk && p !== '') startLine();
        if (p !== '') cur().push(p);
      });
    } else if (isSwNode(k)) { if (cur().length) startLine(); cur().push(k); brk = true; }
    else { if (brk) startLine(); cur().push(k); }
  });
  return lines;
}
function joinLines(lines) {
  var out = [];
  lines.forEach(function (ln, i) { if (i) out.push('\n'); Array.prototype.push.apply(out, ln); });
  return out;
}
/** tek düğümlük satır (imleçler ve boş metin sayılmaz) */
function soleNode(line) {
  var found = null;
  for (var i = 0; i < line.length; i++) {
    var k = line[i];
    if (isCur(k) || (typeof k === 'string' && k === '')) continue;
    if (isNode(k)) { if (found) return null; found = k; } else return null;
  }
  return found;
}
function isBlankLine(line) { return line.every(function (k) { return isCur(k) || (typeof k === 'string' && /^[ \t]*$/.test(k)); }); }
/** iki imleci içeren en derin blok kapsayıcı: {node, parent, idx, list} (list: ikisini de içeren liste) */
function lineContext(tree) {
  markCur(tree);
  var p1 = findPath(tree, 1), p2 = findPath(tree, 2);
  if (!p1 || !p2) return null;
  var C = tree, parent = null, pidx = -1, dC = 0, list = null, dL = -1;
  for (var d = 0; d < p1.length && d < p2.length; d++) {
    var nd = p1[d].n;
    if (nd !== p2[d].n) break;
    if (d === 0 || CONTAINERS[nd.n]) { C = nd; dC = d; parent = d ? p1[d - 1].n : null; pidx = d ? p1[d - 1].i : -1; }
    if (nd.n === 'list') { list = nd; dL = d; }
  }
  if (list && dL < dC - (C.n === '*' ? 1 : 0)) list = null;       // üstteki başka bir liste: bu satırın listesi değil
  return { node: C, parent: parent, idx: pidx, list: list };
}
/** seçili satır aralığı: {ctx, lines, a, b}. Kapsayıcının satırları ayrıştırılır (satır içi düğümler satırlara bölünür) */
function selectedLines(tree) {
  var ctx = lineContext(tree); if (!ctx) return null;
  var C = ctx.node;
  C.kids = explode(C.kids);
  var lines = splitLines(C.kids), a = -1, b = -1;
  lines.forEach(function (ln, i) { if (a < 0 && hasCursor(ln, 1)) a = i; if (hasCursor(ln, 2)) b = i; });
  if (a < 0 || b < 0) return null;
  if (b > a) {                                     // imleç 2 bir satırın en başındaysa o satır seçime dahil değildir
    var first = lines[b].filter(function (k) { return !(typeof k === 'string' && k === ''); });
    if (first.length && isCur(first[0]) && first[0].cur === 2) b--;
  }
  return { ctx: ctx, lines: lines, a: a, b: b };
}
function commitLines(sel) { sel.ctx.node.kids = joinLines(sel.lines); }
function sigAt(arr, i, dir) { for (i += dir; i >= 0 && i < arr.length; i += dir) if (!isCur(arr[i]) && arr[i] !== '') return arr[i]; return null; }
function endsNl(k) { return typeof k === 'string' && /\n$/.test(k); }
function startsNl(k) { return typeof k === 'string' && /^\n/.test(k); }
function inlineLike(k) { return k !== null && !isSwNode(k); }
/** bir kapsayıcıyı içeriğiyle değiştirir; blok sınırı artık satır sonu sağlamayacağından, satır içi komşuluk varsa açık "\n" eklenir */
function spliceUnwrap(arr, idx, kids) {
  var p = sigAt(arr, idx, -1), n = sigAt(arr, idx, 1), rep = kids.slice();
  var f = sigAt(kids, -1, 1), l = sigAt(kids, kids.length, -1);
  if (inlineLike(p) && !endsNl(p) && f !== null && inlineLike(f) && !startsNl(f)) rep.unshift('\n');
  if (inlineLike(n) && !startsNl(n) && l !== null && inlineLike(l) && !endsNl(l)) rep.push('\n');
  arr.splice.apply(arr, [idx, 1].concat(rep));
}
function replaceInParent(sel, kids) { var ctx = sel.ctx; if (ctx.parent) spliceUnwrap(ctx.parent.kids, ctx.idx, kids); }
function textOfKids(kids) {
  var s = '';
  kids.forEach(function (k) {
    if (typeof k === 'string') s += k;
    else if (isCur(k)) return;
    else if (k.lit !== undefined) s += k.lit;
    else if (k.raw) s += k.kids[0] || '';
    else s += textOfKids(k.kids);
  });
  return s;
}
function wrapLines(sel, node) {
  node.kids = joinLines(sel.lines.slice(sel.a, sel.b + 1));
  sel.lines.splice(sel.a, sel.b - sel.a + 1, [node]);
  commitLines(sel);
}
function mapLines(sel, fn) {
  for (var i = sel.a; i <= sel.b; i++) sel.lines[i] = fn(sel.lines[i], i);
  commitLines(sel);
}
/** madde içeriğinin sonundaki tek satır sonunu (maddeler arası ayraç) atar */
function stripOneNl(kids) {
  var out = kids.slice();
  for (var i = out.length - 1; i >= 0; i--) {
    if (isCur(out[i])) continue;
    if (typeof out[i] === 'string' && /\n$/.test(out[i])) { out[i] = out[i].slice(0, -1); if (out[i] === '') out.splice(i, 1); }
    break;
  }
  return out;
}
function mkItem(kids) { var li = mkNode('*', '', kids); li.o = '[*]'; return li; }
function mkCode(text) { return { n: 'code', a: '', o: '[CODE]', c: null, kids: [text], raw: true, synth: true }; }

/* ---- komut işlevleri (ağaç üzerinde); değiştirdilerse true döner */
var FMT = {
  b: function (n) { return n.n === 'b'; }, i: function (n) { return n.n === 'i'; }, u: function (n) { return n.n === 'u'; }, s: function (n) { return n.n === 's'; },
  size: function (n) { return n.n === 'size'; }, color: function (n) { return n.n === 'color'; }, font: function (n) { return n.n === 'font'; },
  url: function (n) { return n.n === 'url'; }
};
var CLEAR_SET = { b: 1, i: 1, u: 1, s: 1, size: 1, color: 1, font: 1 };
function opToggle(tree, name) {                 // b/i/u/s: hepsi biçimliyse kaldır, değilse uygula
  var st = fmtState(tree, FMT[name]);
  inlineOp(tree, { on: !st.all, matches: FMT[name], make: function (g) { return mkNode(name, '', g); } });
  return true;
}
function opSetValue(tree, name, value) {        // size/color/font: değeri ata; value boşsa kaldır
  inlineOp(tree, { on: false, matches: FMT[name] });
  if (value !== '' && value != null) inlineOp(tree, { on: true, matches: FMT[name], make: function (g) { return mkNode(name, String(value), g); } });
  return true;
}
function opClear(tree) {
  inlineOp(tree, { on: false, matches: function (n) { return CLEAR_SET[n.n] === 1; } });
  return true;
}
function opLink(tree, addr) {                   // seçili satır içi içeriği bağlantıya sar (içerideki eski bağlantılar kalkar)
  inlineOp(tree, { on: false, matches: FMT.url });
  inlineOp(tree, { on: true, matches: FMT.url, make: function (g) { return mkNode('url', addr, g); } });
  return true;
}
function linkAtCursor(tree) {                   // imlecin içinde bulunduğu en yakın [URL] düğümü
  var p = findPath(tree, 1); if (!p) return null;
  for (var d = p.length - 1; d >= 0; d--) if (p[d].n.n === 'url') return p[d].n;
  return null;
}
function opUnlink(tree) {
  var u = linkAtCursor(tree); if (!u) return false;
  var gp = findParent(tree, u); if (!gp) return false;
  gp.node.kids.splice.apply(gp.node.kids, [gp.idx, 1].concat(u.kids));
  return true;
}
function opEditLink(tree, addr, text) {         // imleç bağlantının içindeyse adresini (ve istenirse metnini) değiştirir
  var u = linkAtCursor(tree); if (!u) return false;
  u.a = addr; u.o = '[URL=' + addr + ']'; u.c = null; u.eof = false;
  if (text != null && text !== textOfKids(u.kids)) u.kids = [{ cur: 1 }, text, { cur: 2 }];
  return true;
}
function opInsert(tree, kids) {                 // imleç 2'nin önüne içerik ekler
  var p = findPath(tree, 2); if (!p) return false;
  var l = p[p.length - 1];
  l.n.kids.splice.apply(l.n.kids, [l.i, 0].concat(kids));
  return true;
}
/** yazılan metin: bekleyen biçimlerle (pend: {b:true|false, i, u, s, color:'#..'|null, size:5|null, font}) imleç konumuna eklenir; imleç biçimli düğümün içinde kalır */
function opTypeText(tree, text, pend) {
  removeCur(tree, 2);
  ['b', 'i', 'u', 's', 'color', 'size', 'font'].forEach(function (k) {
    if (pend[k] === undefined) return;
    if (pend[k] === false || pend[k] === null) liftThrough(tree, 1, FMT[k]);
  });
  var p = findPath(tree, 1); if (!p) return false;
  var l = p[p.length - 1], inner = [text, { cur: 2 }], anc = p.map(function (x) { return x.n; });
  function hasAnc(name) { return anc.some(function (nd) { return nd.n === name; }); }
  ['b', 'i', 'u', 's'].forEach(function (k) { if (pend[k] === true && !hasAnc(k)) inner = [mkNode(k, '', inner)]; });
  if (pend.font && !hasAnc('font')) inner = [mkNode('font', String(pend.font), inner)];
  if (pend.size && !hasAnc('size')) inner = [mkNode('size', String(pend.size), inner)];
  if (pend.color && !hasAnc('color')) inner = [mkNode('color', String(pend.color), inner)];
  l.n.kids.splice.apply(l.n.kids, [l.i + 1, 0].concat(inner));
  return true;
}
function opAlign(tree, kind) {
  var sel = selectedLines(tree); if (!sel) return false;
  var C = sel.ctx.node, whole = sel.a === 0 && sel.b === sel.lines.length - 1;
  if ((C.n === 'left' || C.n === 'center' || C.n === 'right') && whole) {
    commitLines(sel);
    if (C.n === kind || kind === 'left') replaceInParent(sel, C.kids);
    else { C.n = kind; C.o = '[' + kind.toUpperCase() + ']'; C.c = null; C.eof = false; }
    return true;
  }
  if (kind === 'left') return false;                       // zaten sol: bir şey yapma
  wrapLines(sel, mkNode(kind, '', []));
  return true;
}
function opWrapBlock(tree, name, arg) {          // quote / spoiler: içindeyse kaldır, değilse sar
  var sel = selectedLines(tree); if (!sel) return false;
  var C = sel.ctx.node;
  if (C.n === name || (name === 'spoiler' && C.n === 'ispoiler')) { commitLines(sel); replaceInParent(sel, C.kids); return true; }
  wrapLines(sel, mkNode(name, arg || '', []));
  return true;
}
function opSpoilerTitle(tree, title) {           // imleç bir gizli içeriğin içindeyse başlığını değiştirir
  var ctx = lineContext(tree); if (!ctx) return false;
  var C = ctx.node; if (C.n !== 'spoiler' && C.n !== 'ispoiler') return false;
  C.n = 'spoiler'; C.a = title; C.o = '[SPOILER' + (title ? '=' + title : '') + ']'; C.c = null; C.eof = false;
  return true;
}
function opHeading(tree, level) {                // level 1-3; 0 = paragraf (başlık/kod/alıntıyı kaldırır)
  var sel = selectedLines(tree); if (!sel) return false;
  var C = sel.ctx.node, multi = sel.b > sel.a;
  if (level === 0) {
    var sn0 = !multi ? soleNode(sel.lines[sel.a]) : null;
    if (!sn0 && C.n === 'quote') { commitLines(sel); replaceInParent(sel, C.kids); return true; }
  }
  mapLines(sel, function (ln) {
    var sn = soleNode(ln);
    if (sn && sn.n === 'heading') {
      var cur = ['1', '2', '3'].indexOf(phpTrim(sn.a)) >= 0 ? +phpTrim(sn.a) : 2;
      if (level === 0 || level === cur) return sn.kids.slice();
      sn.a = String(level); sn.o = '[HEADING=' + level + ']'; sn.c = null; sn.eof = false; return ln;
    }
    if (sn && sn.n === 'code') return level === 0 ? (tree.wasCollapsed ? [sn.kids[0] || '', { cur: 1 }, { cur: 2 }] : [{ cur: 1 }, sn.kids[0] || '', { cur: 2 }]) : ln;
    if (level === 0 || (multi && isBlankLine(ln)) || (sn && (sn.raw || ATOMS[sn.n]))) return ln;
    return [mkNode('heading', String(level), ln)];
  });
  if (level === 0 && C.n === 'quote' && !multi && soleNode(sel.lines[sel.a]) === null) { /* alıntıdan çıkmak için yukarıda ele alındı */ }
  return true;
}
function opList(tree, kind) {                    // kind: 'ul' | 'ol'. Liste içindeyse: aynı türse kaldır, farklıysa türünü değiştir
  var ctx = lineContext(tree); if (!ctx) return false;
  var L = ctx.list;
  if (L) {
    var isOl = phpTrim(L.a) !== '' && phpTrim(L.a) !== '0';
    if ((kind === 'ol') === isOl) {
      var lines = [];
      L.kids.forEach(function (k) { if (isNode(k) && k.n === '*') lines.push(stripOneNl(k.kids)); });
      var gp = findParent(tree, L); if (!gp) return false;
      spliceUnwrap(gp.node.kids, gp.idx, joinLines(lines));
      return true;
    }
    L.a = kind === 'ol' ? '1' : ''; L.o = kind === 'ol' ? '[LIST=1]' : '[LIST]'; L.c = null; L.eof = false;
    return true;
  }
  var sel = selectedLines(tree); if (!sel) return false;
  var list = mkNode('list', kind === 'ol' ? '1' : '', sel.lines.slice(sel.a, sel.b + 1).map(mkItem));
  sel.lines.splice(sel.a, sel.b - sel.a + 1, [list]);
  commitLines(sel);
  return true;
}
function opCode(tree) {
  var sel = selectedLines(tree); if (!sel) return false;
  var sn = sel.a === sel.b ? soleNode(sel.lines[sel.a]) : null;
  if (sn && sn.n === 'code') { sel.lines[sel.a] = tree.wasCollapsed ? [sn.kids[0] || '', { cur: 1 }, { cur: 2 }] : [{ cur: 1 }, sn.kids[0] || '', { cur: 2 }]; commitLines(sel); return true; }
  var text = textOfKids(joinLines(sel.lines.slice(sel.a, sel.b + 1)));
  sel.lines.splice(sel.a, sel.b - sel.a + 1, [mkCode(tree.wasCollapsed ? text + MK1 + MK2 : MK1 + text + MK2)]);   // imleç/seçim ham metnin içinde işaretlenir
  commitLines(sel);
  return true;
}
function opClearBlocks(tree) {
  var sel = selectedLines(tree); if (!sel) return false;
  mapLines(sel, function (ln) {
    var sn = soleNode(ln);
    if (sn && (sn.n === 'heading' || sn.n === 'left' || sn.n === 'center' || sn.n === 'right' || sn.n === 'indent')) return sn.kids.slice();
    if (sn && sn.n === 'code') return tree.wasCollapsed ? [sn.kids[0] || '', { cur: 1 }, { cur: 2 }] : [{ cur: 1 }, sn.kids[0] || '', { cur: 2 }];
    return ln;
  });
  return true;
}

/* ======================================================================= 6. DÜZENLEYİCİ — DOM YARDIMCILARI */
function indexOf(n) { return Array.prototype.indexOf.call(n.parentNode.childNodes, n); }
function pathTo(root, n) { var p = []; while (n && n !== root) { p.unshift(indexOf(n)); n = n.parentNode; } return n === root ? p : null; }
function nodeAt(root, p) { var n = root; for (var i = 0; i < p.length; i++) n = n && n.childNodes[p[i]]; return n || null; }
function closestIn(node, sel, root) {
  var e = node && node.nodeType === 3 ? node.parentNode : node;
  while (e && e !== root) { if (e.nodeType === 1 && e.matches(sel)) return e; e = e.parentNode; }
  return null;
}
var BLOCK_TAG = { BLOCKQUOTE: 1, UL: 1, OL: 1, DIV: 1, TABLE: 1, HR: 1, PRE: 1 };
function isBlockEl(n) { return n && n.nodeType === 1 && (BLOCK_TAG[n.tagName] === 1) && !n.hasAttribute('data-ph'); }
/** sunucunun (bbcode.php) satır sonunu yuttuğu bloklar: alıntı, liste, kod, başlık, hizalama, girinti, tablo, gömülü medya */
function isSwallowBlock(n) {
  if (!n || n.nodeType !== 1) return false;
  var t = n.tagName;
  if (t === 'BLOCKQUOTE' || t === 'UL' || t === 'OL') return true;
  if (t === 'DIV') return /(?:^|\s)(?:ybe-code|ybe-h|al-left|al-center|al-right|indent|ybe-tbl)(?:\s|$)/.test(n.className);
  return t === 'SPAN' && n.classList.contains('ybe-media');
}
function skipWs(n, dir) {
  while (n && n.nodeType === 3 && /^[ \t]*$/.test(n.data)) n = dir > 0 ? n.nextSibling : n.previousSibling;
  return n;
}
function emptyText(n) { return n && n.nodeType === 3 && n.data === ''; }
function mkPh() { var p = doc.createElement('br'); p.setAttribute('data-ph', '1'); return p; }
/** DOM'u sunucunun çıktısına yaklaştırır: blokların hemen yanındaki satır sonları (sunucu yutar) gizlenir; sondaki/boş kapsayıcılara yer tutucu eklenir */
function tidy(root) {
  // 0) tarayıcının birleştirme/silme sırasında eklediği stilli boş sarmalayıcılar (span style, font) açılır
  var strays = root.querySelectorAll('span[style]:not([class]):not([data-o]),span:not([class]):not([data-o]):not([style]),font');
  if (strays.length) {
    var sel = global.getSelection ? global.getSelection() : null, sv = null;
    if (sel && sel.rangeCount && root.contains(sel.anchorNode) && root.contains(sel.focusNode)) sv = [sel.anchorNode, sel.anchorOffset, sel.focusNode, sel.focusOffset];
    each(strays, function (n) {
      var p = n.parentNode; if (!p) return;
      while (n.firstChild) p.insertBefore(n.firstChild, n);
      p.removeChild(n);
    });
    if (sv && root.contains(sv[0]) && root.contains(sv[2])) { try { sel.setBaseAndExtent(sv[0], sv[1], sv[2], sv[3]); } catch (x) { /* yoksay */ } }
  }
  // 1) sunucunun yuttuğu satır sonları (bloktan önce/sonra)
  each(root.querySelectorAll('br'), function (b) {
    if (b.hasAttribute('data-ph')) return;
    if (isSwallowBlock(skipWs(b.previousSibling, -1)) || isSwallowBlock(skipWs(b.nextSibling, 1))) b.classList.add('ybe-sw'); else b.classList.remove('ybe-sw');
  });
  // 2) ortada kalmış yer tutucuları sil (arkasından içerik geldiyse artık gerekmez)
  each(root.querySelectorAll('br[data-ph]'), function (b) {
    var nx = b.nextSibling; while (emptyText(nx)) nx = nx.nextSibling;
    if (nx) b.parentNode.removeChild(b);
  });
  // 3) kök sonu: son içerik bir blok ya da gerçek satır sonuysa imlecin durabileceği görünür bir son satır gerekir
  var tail = root.lastChild; while (emptyText(tail)) tail = tail.previousSibling;
  var hasPh = !!(tail && tail.nodeType === 1 && tail.tagName === 'BR' && tail.hasAttribute('data-ph'));
  var core = hasPh ? tail.previousSibling : tail; while (emptyText(core)) core = core.previousSibling;
  var need = !!(core && (isBlockEl(core) || (core.nodeType === 1 && core.tagName === 'BR')));
  if (need && !hasPh) root.appendChild(mkPh()); else if (!need && hasPh) root.removeChild(tail);
  // 4) kod blokları hep yer tutucuyla biter; 5) boş kapsayıcılara yer tutucu (yükseklik + imleç için)
  each(root.querySelectorAll('.ybe-code'), function (c) {
    var l = c.lastChild; if (!(l && l.nodeType === 1 && l.tagName === 'BR' && l.hasAttribute('data-ph'))) c.appendChild(mkPh());
  });
  each(root.querySelectorAll('blockquote,.ybe-spoiler,.al-left,.al-center,.al-right,.indent,.ybe-h,li'), function (c) {
    var f = c.firstChild; while (emptyText(f)) f = f.nextSibling;
    if (!f) c.appendChild(mkPh());
  });
}
/** düzenleyici alanını BBCode'dan doldurur (aynı yol gidiş-dönüş sınamasında da kullanılır) */
function loadInto(root, bb) { root.innerHTML = bbToHtml(bb); tidy(root); }
function roundTrip(bb) { var d = doc.createElement('div'); loadInto(d, bb); return htmlToBb(d); }

/** seçim sınırını işaretlenebilir bir konuma getirir (çip/ham metin içinden çıkar, liste doğrudan alt öğesi li içine girer) */
function normPoint(root, node, off, isEnd) {
  var chip = closestIn(node, '[data-bb],[data-lit]', root);
  if (chip) { var i = indexOf(chip); return [chip.parentNode, isEnd ? i + 1 : i]; }
  if (node.nodeType === 1 && (node.tagName === 'UL' || node.tagName === 'OL')) {
    var li = node.children[off];
    if (li) return [li, 0];
    var lastLi = node.lastElementChild; if (lastLi) return [lastLi, lastLi.childNodes.length];
  }
  return [node, off];
}
/** seçimi iki işaretle (MK1/MK2) BBCode'a yazar; canlı DOM'a dokunmaz (kopya üzerinde) */
function markedBb(root, r) {
  var a = normPoint(root, r.startContainer, r.startOffset, false), b = normPoint(root, r.endContainer, r.endOffset, true);
  var pa = pathTo(root, a[0]), pb = pathTo(root, b[0]);
  if (!pa || !pb) return null;
  var clone = root.cloneNode(true), ca = nodeAt(clone, pa), cb = nodeAt(clone, pb);
  if (!ca || !cb) return null;
  [[cb, b[1], MK2], [ca, a[1], MK1]].forEach(function (x) {
    if (x[0].nodeType === 3) x[0].data = x[0].data.slice(0, x[1]) + x[2] + x[0].data.slice(x[1]);
    else x[0].insertBefore(doc.createTextNode(x[2]), x[0].childNodes[x[1]] || null);
  });
  return htmlToBb(clone);
}
/** HTML'deki işaretleri bulur, siler ve seçim aralığını döndürür ({s:[düğüm,ofset], e:[…]} | null) */
function placeMarkers(root) {
  var w = doc.createTreeWalker(root, 4, null), list = [], n, s = null, e = null;
  while ((n = w.nextNode())) if (n.data.indexOf(MK1) >= 0 || n.data.indexOf(MK2) >= 0) list.push(n);
  list.forEach(function (t) {
    var d = t.data, out = '';
    for (var i = 0; i < d.length; i++) {
      var ch = d.charAt(i);
      if (ch === MK1) s = { n: t, o: out.length }; else if (ch === MK2) e = { n: t, o: out.length }; else out += ch;
    }
    t.data = out;
  });
  if (!s && !e) return null;
  s = s || e; e = e || s;
  var rs = doc.createRange(), re = doc.createRange();
  rs.setStart(s.n, s.o); rs.collapse(true); re.setStart(e.n, e.o); re.collapse(true);
  list.forEach(function (t) { if (t.data === '' && t.parentNode) t.parentNode.removeChild(t); });     // canlı aralıklar boş düğümün üstüne taşınır
  return { s: [rs.startContainer, rs.startOffset], e: [re.startContainer, re.startOffset] };
}
/** gizli sınır işaretleri çiplerin/ham öğelerin özniteliklerine sızdıysa temizler */
function sweepMarks(root) {
  each(root.querySelectorAll('[data-bb],[data-o],[data-c]'), function (e) {
    ['data-bb', 'data-o', 'data-c'].forEach(function (a) {
      var v = e.getAttribute(a);
      if (v && (v.indexOf(MK1) >= 0 || v.indexOf(MK2) >= 0)) e.setAttribute(a, v.split(MK1).join('').split(MK2).join(''));
    });
  });
}
function pointsOf(root, r) {
  var a = pathTo(root, r.startContainer), b = pathTo(root, r.endContainer);
  return a && b ? { sp: a, so: r.startOffset, ep: b, eo: r.endOffset } : null;
}
function rangeFromPoints(root, p) {
  if (!p) return null;
  var sn = nodeAt(root, p.sp), en = nodeAt(root, p.ep);
  if (!sn || !en) return null;
  var r = doc.createRange();
  try {
    r.setStart(sn, Math.min(p.so, sn.nodeType === 3 ? sn.length : sn.childNodes.length));
    r.setEnd(en, Math.min(p.eo, en.nodeType === 3 ? en.length : en.childNodes.length));
  } catch (x) { return null; }
  return r;
}
function selectRange(r) {
  var sel = global.getSelection ? global.getSelection() : null;
  if (!sel || !r) return;
  sel.removeAllRanges(); sel.addRange(r);
}

/* ---- simgeler (kendi çizimimiz: 24×24, çizgi tabanlı) */
function svg(inner, cls) { return '<svg class="ybe-ic' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' + inner + '</svg>'; }
var IC = {
  alignL: svg('<path d="M4 6h16M4 10.5h10M4 15h16M4 19.5h10"/>'),
  alignC: svg('<path d="M4 6h16M7 10.5h10M4 15h16M7 19.5h10"/>'),
  alignR: svg('<path d="M4 6h16M10 10.5h10M4 15h16M10 19.5h10"/>'),
  ul: svg('<path d="M9 7h11M9 12h11M9 17h11"/><circle cx="5" cy="7" r="1.3" class="f"/><circle cx="5" cy="12" r="1.3" class="f"/><circle cx="5" cy="17" r="1.3" class="f"/>'),
  ol: svg('<path d="M10 7h10M10 12h10M10 17h10"/><path d="M4.4 5.2l1.2-.7v4.2M4.2 10.6h2.2l-2.2 2.4h2.3M4.2 15.6h2.1l-1 1.1c1 0 1.3.5 1.3 1s-.5 1.1-1.5 1.1c-.6 0-1-.2-1.3-.5" stroke-width="1.2"/>'),
  link: svg('<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>'),
  image: svg('<rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M4 17l5-5 4 4 3-3 4 4"/>'),
  media: svg('<rect x="3" y="5" width="18" height="14" rx="3.5"/><path d="M10 9.4v5.2l4.6-2.6z" class="f"/>'),
  emoji: svg('<circle cx="12" cy="12" r="8.5"/><circle cx="9" cy="10" r="1" class="f"/><circle cx="15" cy="10" r="1" class="f"/><path d="M8.5 14c1 1.7 2.2 2.4 3.5 2.4s2.5-.7 3.5-2.4"/>'),
  spoiler: svg('<path d="M2.5 12S6 6 12 6s9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6z"/><circle cx="12" cy="12" r="2.6"/><path d="M4.5 4.5l15 15"/>'),
  preview: svg('<path d="M2.5 12S6 6 12 6s9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6z"/><circle cx="12" cy="12" r="2.6"/>'),
  undo: svg('<path d="M9 6.5L4.5 11 9 15.5"/><path d="M5 11h8.5a5.5 5.5 0 0 1 0 11H11"/>'),
  redo: svg('<path d="M15 6.5L19.5 11 15 15.5"/><path d="M19 11h-8.5a5.5 5.5 0 0 0 0 11H13"/>'),
  clear: svg('<path d="M5 6h11M10.5 6v12"/><path d="M15 14l5.5 5.5M20.5 14L15 19.5"/>'),
  source: svg('<path d="M8.5 7L3.5 12l5 5M15.5 7l5 5-5 5M13.5 5.5l-3 13"/>'),
  attach: svg('<path d="M19 11.5l-7 7a4.5 4.5 0 0 1-6.4-6.4l8-8a3 3 0 0 1 4.2 4.2l-8 8a1.5 1.5 0 0 1-2.1-2.1l6.5-6.5"/>'),
  caret: svg('<path d="M7 10l5 5 5-5"/>', 'ybe-caret')
};
var PALETTE = ['#000000', '#434343', '#666666', '#999999', '#b7b7b7', '#cccccc', '#efefef', '#ffffff',
  '#e53935', '#d81b60', '#8e24aa', '#5e35b1', '#3949ab', '#1e88e5', '#039be5', '#00acc1',
  '#00897b', '#43a047', '#7cb342', '#c0ca33', '#fdd835', '#ffb300', '#fb8c00', '#f4511e',
  '#ef9a9a', '#f48fb1', '#ce93d8', '#b39ddb', '#9fa8da', '#90caf9', '#81d4fa', '#80deea',
  '#80cbc4', '#a5d6a7', '#c5e1a5', '#e6ee9c', '#fff59d', '#ffe082', '#ffcc80', '#ffab91'];
var SIZES = [[1, YBS.t('Çok küçük')], [2, YBS.t('Küçük')], [3, YBS.t('Normal')], [4, YBS.t('Orta')], [5, YBS.t('Büyük')], [6, YBS.t('Çok büyük')], [7, YBS.t('En büyük')]];
var PARAS = [['p', YBS.t('Paragraf')], ['h1', YBS.t('Başlık 1')], ['h2', YBS.t('Başlık 2')], ['h3', YBS.t('Başlık 3')], ['quote', YBS.t('Alıntı')], ['code', YBS.t('Kod')]];
var PARA_LAB = {}; PARAS.forEach(function (x) { PARA_LAB[x[0]] = x[1]; });       // araç çubuğundaki «Paragraf biçimi» düğmesinin etiketi (menüyle aynı çeviri)
var COMMON_EMOJI = ['😀', '😃', '😄', '😁', '😆', '😅', '😂', '🤣', '😊', '😇', '🙂', '🙃', '😉', '😍', '😘', '😋', '😜', '🤔', '😐', '😏', '😴', '😢', '😭', '😡', '😱', '😎', '🤗', '🙄', '😬', '🥳',
  '👍', '👎', '👌', '✌️', '🤞', '🙏', '👏', '💪', '🤝', '👋', '❤️', '💔', '⭐', '🔥', '✅', '❌', '⚠️', '❓', '❗', '💡', '📌', '📎', '🎉', '🎯', '🚀', '☀️', '🌟', '💯'];

/* ======================================================================= 6. DÜZENLEYİCİ SINIFI */
var EDITORS = [], UID = 0;
var IS_MAC = /Mac|iPhone|iPad/.test((global.navigator && navigator.platform) || '');
function keyLabel(s) { return s ? (IS_MAC ? s.replace('Ctrl+', '⌘') : s) : ''; }       // ⌘ (U+2318) yalnızca etiket için
var TOOLS = [
  ['bold', YBS.t('Kalın'), 'Ctrl+B', '<b>B</b>'], ['italic', YBS.t('İtalik'), 'Ctrl+I', '<i>I</i>'], ['underline', YBS.t('Altı çizili'), 'Ctrl+U', '<u>U</u>'], ['strike', YBS.t('Üstü çizili'), '', '<s>S</s>'],
  '|',
  ['size', YBS.t('Yazı boyutu'), '', '<span class="ybe-tt">A<small>A</small></span>' + IC.caret, 'menu'], ['color', YBS.t('Yazı rengi'), '', '<span class="ybe-tt ybe-tcol">A</span>' + IC.caret, 'menu'],
  '|',
  ['alignL', YBS.t('Sola hizala'), '', IC.alignL], ['alignC', YBS.t('Ortala'), '', IC.alignC], ['alignR', YBS.t('Sağa hizala'), '', IC.alignR],
  '|',
  ['para', YBS.t('Paragraf biçimi'), '', '<span class="ybe-plabel">' + esc(PARA_LAB.p) + '</span>' + IC.caret, 'menu'],
  '|',
  ['ul', YBS.t('Madde listesi'), '', IC.ul], ['ol', YBS.t('Numaralı liste'), '', IC.ol],
  '|',
  ['link', YBS.t('Bağlantı'), 'Ctrl+K', IC.link], ['image', YBS.t('Resim'), '', IC.image], ['media', YBS.t('Medya (YouTube, Vimeo, Dailymotion)'), '', IC.media], ['emoji', YBS.t('Emoji'), '', IC.emoji], ['spoiler', YBS.t('Gizli içerik'), '', IC.spoiler],
  '|',
  ['undo', YBS.t('Geri al'), 'Ctrl+Z', IC.undo], ['redo', YBS.t('İleri al'), 'Ctrl+Y', IC.redo], ['clear', YBS.t('Biçimi temizle'), '', IC.clear],
  '|',
  ['preview', YBS.t('Önizleme'), '', IC.preview, 'tog'], ['source', YBS.t('Kaynak (BBCode)'), '', IC.source, 'tog'], ['attach', YBS.t('Dosya ekle'), '', IC.attach, 'dz']
];
var SRC_OK = { bold: 1, italic: 1, underline: 1, strike: 1, size: 1, color: 1, alignL: 1, alignC: 1, alignR: 1, para: 1, ul: 1, ol: 1, link: 1, image: 1, media: 1, emoji: 1, spoiler: 1, undo: 1, redo: 1, preview: 1, source: 1, attach: 1 };

function Editor(root) {
  var ta = $('textarea', root); if (!ta) return;
  this.root = root; this.ta = ta; this.form = ta.form || root.closest('form');
  this.id = ++UID; this.mode = 'wys'; this.previewOn = false; this.hist = []; this.hp = -1; this.pend = {}; this.pendAt = null;
  this.pop = null; this.lastRange = null; this.timer = 0; this.syncTimer = 0; this.busy = false; this.prevReq = 0;
  this.max = parseInt(root.getAttribute('data-max'), 10) || 60000;
  try { this.emoji = JSON.parse(root.getAttribute('data-emoji') || '[]'); } catch (x) { this.emoji = []; }
  this.build();
  EDITORS.push(this);
}
var EP = Editor.prototype;

EP.build = function () {
  var self = this, root = this.root, ta = this.ta, i;
  root.classList.add('ybe-on');
  ta.removeAttribute('required'); ta.classList.add('ybe-src'); ta.hidden = true;
  var bar = this.bar = el('div', 'ybe-bar', { role: 'toolbar', 'aria-label': YBS.t('Biçimlendirme araçları') });
  var stage = this.stage = el('div', 'ybe-stage');
  var body = this.body = el('div', 'ybe-body', { contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': YBS.t('Mesaj metni'), spellcheck: 'true', lang: YBS.lang,
    'data-placeholder': ta.getAttribute('placeholder') || YBS.t('Bir şeyler yazın') });
  var prev = this.prev = el('div', 'ybe-prev', { hidden: '', 'aria-live': 'polite' });
  this.btns = {};
  var grp = el('span', 'ybe-grp', { role: 'group' });
  for (i = 0; i < TOOLS.length; i++) {
    var t = TOOLS[i];
    if (t === '|') { bar.appendChild(grp); grp = el('span', 'ybe-grp', { role: 'group' }); continue; }
    var title = t[1] + (t[2] ? ' (' + keyLabel(t[2]) + ')' : '');
    var b = el('button', 'ybe-btn ybe-b-' + t[0] + (t[4] === 'menu' ? ' ybe-menu' : ''), { type: 'button', 'data-k': t[0], title: title, 'aria-label': t[1], tabindex: '-1' });
    if (t[4] === 'menu') { b.setAttribute('aria-haspopup', 'true'); b.setAttribute('aria-expanded', 'false'); }
    if (t[4] === 'tog') b.setAttribute('aria-pressed', 'false');
    if (t[2]) b.setAttribute('aria-keyshortcuts', t[2].replace('Ctrl', 'Control'));
    b.innerHTML = t[3];
    this.btns[t[0]] = b; grp.appendChild(b);
  }
  bar.appendChild(grp);
  bar.firstChild.firstChild.setAttribute('tabindex', '0');
  var foot = el('div', 'ybe-foot');
  this.msgEl = el('span', 'ybe-msg', { role: 'status', 'aria-live': 'polite' });
  this.countEl = el('span', 'ybe-count', { 'aria-hidden': 'true' });
  foot.appendChild(this.msgEl); foot.appendChild(this.countEl);
  root.insertBefore(bar, ta); root.insertBefore(stage, ta);
  stage.appendChild(body); stage.appendChild(prev); stage.appendChild(ta);
  root.insertBefore(foot, stage.nextSibling);
  this.attachBtn = this.btns.attach;
  this.checkDz();
  this.loadBb(ta.value); this.lastSync = ta.value;
  this.hist = []; this.hp = -1; this.record(true);
  this.bind();
  this.updateState();
  if (root.getAttribute('data-focus') === 'end') this.focusEnd(true);
};
EP.checkDz = function () {
  var has = !!(this.form && this.form.querySelector('[data-dz-area]'));
  if (this.attachBtn) this.attachBtn.hidden = !has;
};
EP.dz = function () { return this.form ? this.form.querySelector('[data-dz]') : null; };
EP.say = function (txt, bad) {
  var m = this.msgEl; m.textContent = txt || ''; m.classList.toggle('ybe-bad', !!bad);
  clearTimeout(this.msgTimer);
  if (txt) this.msgTimer = setTimeout(function () { m.textContent = ''; }, 6000);
};

/* ---- içerik */
EP.loadBb = function (bb) { loadInto(this.body, bb); this.updateEmpty(); };
EP.getBb = function () { return htmlToBb(this.body).replace(/^[ \t\n\r]+|[ \t\n\r]+$/g, ''); };
EP.hasContent = function () { var b = this.body; return !!b.querySelector('[data-bb]') || /\S/.test(b.textContent || ''); };
EP.updateEmpty = function () { this.body.classList.toggle('is-empty', !this.hasContent()); };
EP.value = function () { return this.mode === 'src' ? this.ta.value : this.getBb(); };
EP.sync = function () { if (this.mode === 'wys') { var v = this.getBb(); if (this.ta.value !== v) this.ta.value = v; this.lastSync = v; this.updateCount(v); } };
EP.updateCount = function (v) {
  v = v == null ? this.value() : v;
  var n = cpLen(v), c = this.countEl;
  c.textContent = YBS.num(n) + ' / ' + YBS.num(this.max);
  c.classList.toggle('ybe-bad', n > this.max);
};

/* ---- seçim */
EP.getRange = function () {
  var sel = global.getSelection ? global.getSelection() : null;
  if (sel && sel.rangeCount) {
    var r = sel.getRangeAt(0);
    if (this.body.contains(r.startContainer) && this.body.contains(r.endContainer)) return r;
  }
  if (this.lastRange && this.body.contains(this.lastRange.startContainer) && this.body.contains(this.lastRange.endContainer)) return this.lastRange.cloneRange();
  return null;
};
EP.focusEnd = function (quiet) {
  var b = this.body, r = doc.createRange(), n = b.lastChild;
  b.focus({ preventScroll: !!quiet });
  while (n && ((n.nodeType === 3 && n.data === '') || (n.nodeType === 1 && n.tagName === 'BR' && n.hasAttribute('data-ph')))) n = n.previousSibling;
  if (n && n.nodeType === 1 && n.tagName === 'BR' && !n.hasAttribute('data-ph')) { r.setStart(b, indexOf(n) + 1); }       // gerçek satır sonundan sonra: boş son satır
  else if (n && n.nodeType === 3) r.setStart(n, n.length);
  else r.setStart(b, n ? indexOf(n) + 1 : 0);
  r.collapse(true); selectRange(r); this.lastRange = r.cloneRange();
};
EP.restoreFocus = function () {
  if (this.mode === 'src') { this.ta.focus(); return; }
  var r = this.getRange();
  this.body.focus({ preventScroll: true });
  if (r) selectRange(r); else this.focusEnd(true);
};
EP.reveal = function () {
  var r = this.getRange(); if (!r) return;
  var rc = r.getClientRects()[0] || (r.startContainer.nodeType === 1 ? r.startContainer.getBoundingClientRect() : r.startContainer.parentNode.getBoundingClientRect());
  if (!rc) return;
  var br = this.body.getBoundingClientRect();
  if (rc.bottom > br.bottom - 4) this.body.scrollTop += rc.bottom - br.bottom + 24;
  else if (rc.top < br.top + 4) this.body.scrollTop -= br.top - rc.top + 24;
  var vh = global.innerHeight || doc.documentElement.clientHeight;
  if (rc.bottom > vh - 8) global.scrollBy(0, rc.bottom - vh + 60); else if (rc.top < 8) global.scrollBy(0, rc.top - 60);
};

/* ---- geri al / ileri al (kendi yığınımız: yapısal komutlar ağaç üzerinden DOM'u yeniden kurduğu için yerel yığın kullanılmaz) */
EP.record = function (force) {
  if (this.busy) return;
  var h = this.body.innerHTML, top = this.hist[this.hp];
  if (top && top.h === h && !force) return;
  var pts = null, r = this.getRange(); if (r) pts = pointsOf(this.body, r);
  if (top && top.h === h) { top.s = pts; return; }
  this.hist.length = this.hp + 1; this.hist.push({ h: h, s: pts });
  if (this.hist.length > 200) this.hist.shift();
  this.hp = this.hist.length - 1;
  this.updateHistBtns();
};
EP.flush = function () { if (this.timer) { clearTimeout(this.timer); this.timer = 0; this.commit(); } };
EP.commit = function () { tidy(this.body); this.record(); this.sync(); this.updateEmpty(); };
EP.restoreState = function (st) {
  this.busy = true; this.pend = {};
  this.body.innerHTML = st.h; this.updateEmpty();
  var r = rangeFromPoints(this.body, st.s);
  this.body.focus({ preventScroll: true });
  if (r) selectRange(r); else this.focusEnd(true);
  this.lastRange = this.getRange(); this.busy = false;
  this.sync(); this.updateState(); this.updateHistBtns(); this.reveal();
};
EP.undo = function () {
  if (this.mode === 'src') { this.ta.focus(); doc.execCommand('undo'); return; }
  this.flush();
  if (this.hp > 0) { this.hp--; this.restoreState(this.hist[this.hp]); }
};
EP.redo = function () {
  if (this.mode === 'src') { this.ta.focus(); doc.execCommand('redo'); return; }
  this.flush();
  if (this.hp < this.hist.length - 1) { this.hp++; this.restoreState(this.hist[this.hp]); }
};
EP.updateHistBtns = function () {
  var u = this.btns.undo, r = this.btns.redo;
  if (this.mode === 'wys') { u.disabled = this.hp <= 0; r.disabled = this.hp >= this.hist.length - 1; }
  else { u.disabled = r.disabled = false; }
};

/* ---- ağaç hattı: seçimi işaretle → ağaç → düzenle → HTML → seçimi geri kur */
EP.pipeline = function (fn, opts) {
  opts = opts || {};
  if (this.mode !== 'wys' || this.previewOn) return false;
  var r = this.getRange();
  if (!r) { this.focusEnd(true); r = this.getRange(); if (!r) return false; }
  this.flush();
  var bbm = markedBb(this.body, r); if (bbm == null) return false;
  var tree = parseBb(bbm); extractCursors(tree);
  tree.rawHit = rawHit(tree); tree.wasCollapsed = r.collapsed;
  var p1 = findPath(tree, 1), p2 = findPath(tree, 2);
  if (!(p1 && p2) && !tree.rawHit) return false;
  if (fn(tree) === false) return false;
  var html = emitKids(tree.kids, { inA: false });
  this.setContent(html, opts);
  return true;
};
EP.setContent = function (html, opts) {
  var sc = this.body.scrollTop, hadFocus = doc.activeElement === this.body || this.body.contains(doc.activeElement);
  this.busy = true;
  this.body.innerHTML = html;
  var pts = placeMarkers(this.body);
  sweepMarks(this.body); tidy(this.body); this.updateEmpty();
  this.body.focus({ preventScroll: true });
  if (pts) {
    var r = doc.createRange();
    try {
      if (opts && opts.collapse === 'end') { r.setStart(pts.e[0], pts.e[1]); r.collapse(true); }
      else if (opts && opts.collapse === 'start') { r.setStart(pts.s[0], pts.s[1]); r.collapse(true); }
      else { r.setStart(pts.s[0], pts.s[1]); r.setEnd(pts.e[0], pts.e[1]); }
      selectRange(r);
    } catch (x) { this.focusEnd(true); }
  } else this.focusEnd(true);
  this.body.scrollTop = sc;
  this.lastRange = this.getRange(); this.busy = false; this.pend = {};
  this.record(true); this.sync(); this.updateState(); this.reveal();
};
function rawHit(tree) {
  var hit = null;
  (function walk(n) {
    n.kids.forEach(function (k) {
      if (hit || !isNode(k)) return;
      if (k.raw && (k.n === 'code' || k.n === 'php' || k.n === 'html') && (k.kids[0].indexOf(MK1) >= 0 || k.kids[0].indexOf(MK2) >= 0)) { hit = k; return; }
      if (!k.raw) walk(k);
    });
  })(tree);
  return hit;
}
function unmark(s) { return s.split(MK1).join('').split(MK2).join(''); }
/** imleç ham kod bloğunun içindeyse: "Kod"/"Paragraf" komutları bloğu düz metne çevirir */
function rawToText(tree) {
  var rh = tree.rawHit; if (!rh) return false;
  var gp = findParent(tree, rh); if (!gp) return false;
  if (tree.wasCollapsed) gp.node.kids.splice(gp.idx, 1, unmark(rh.kids[0] || ''), { cur: 1 }, { cur: 2 }); else gp.node.kids.splice(gp.idx, 1, { cur: 1 }, unmark(rh.kids[0] || ''), { cur: 2 });
  return true;
}

/* ---- komutlar */
EP.cmdInline = function (name) {
  if (this.mode === 'src') { var T2 = { b: 'B', i: 'I', u: 'U', s: 'S' }[name]; return this.srcWrap('[' + T2 + ']', '[/' + T2 + ']'); }
  var r = this.getRange(); if (!r) { this.focusEnd(true); r = this.getRange(); }
  if (r && r.collapsed) { this.togglePend(name); return; }
  this.pipeline(function (t) { return opToggle(t, name); });
};
EP.inheritedFmt = function (name) {
  var r = this.getRange(); if (!r) return false;
  var sel = { b: 'b,strong', i: 'i,em', u: 'u', s: 's,strike,del' }[name];
  return !!closestIn(r.startContainer, sel, this.body);
};
EP.hasPend = function () { for (var k in this.pend) if (this.pend[k] !== undefined) return true; return false; };
EP.togglePend = function (name) {
  var cur = this.inheritedFmt(name), eff = this.pend[name] !== undefined ? this.pend[name] : cur, want = !eff;
  if (want === cur) delete this.pend[name]; else this.pend[name] = want;
  var r = this.getRange(); this.pendAt = r ? { n: r.startContainer, o: r.startOffset } : null;
  this.updateState();
};
EP.setPendValue = function (name, v) {
  this.pend[name] = v;      // v: değer ya da null (varsayılan)
  var r = this.getRange(); this.pendAt = r ? { n: r.startContainer, o: r.startOffset } : null;
  this.updateState();
};
EP.typePending = function (text) {
  var pend = this.pend, self = this;
  this.pend = {};
  var ok = this.pipeline(function (t) { return opTypeText(t, text, pend); }, { collapse: 'end' });
  return ok;
};
/** IME / mobil klavye: kelime "bileşim" (composition) olarak yazılınca bekleyen biçimler bileşim bitince yazılan metne uygulanır */
EP.applyPendToRange = function (startNode, startOff) {
  var end = this.getRange(), pend = this.pend; this.pend = {};
  if (!end || !startNode || !this.body.contains(startNode)) return;
  var r = doc.createRange();
  try { r.setStart(startNode, Math.min(startOff, startNode.nodeType === 3 ? startNode.length : startNode.childNodes.length)); r.setEnd(end.startContainer, end.startOffset); } catch (x) { return; }
  if (r.collapsed) return;
  selectRange(r);
  this.pipeline(function (t) {
    ['b', 'i', 'u', 's'].forEach(function (k) { if (pend[k] !== undefined) inlineOp(t, { on: !!pend[k], matches: FMT[k], make: function (g) { return mkNode(k, '', g); } }); });
    if (pend.size !== undefined) opSetValue(t, 'size', pend.size || '');
    if (pend.color !== undefined) opSetValue(t, 'color', pend.color || '');
    return true;
  }, { collapse: 'end' });
};
EP.cmdValue = function (name, value) {          // size / color / font
  if (this.mode === 'src') {
    if (name === 'size') return value ? this.srcWrap('[SIZE=' + value + ']', '[/SIZE]') : null;
    if (name === 'color') return value ? this.srcWrap('[COLOR=' + value + ']', '[/COLOR]') : null;
    return;
  }
  var r = this.getRange(); if (!r) { this.focusEnd(true); r = this.getRange(); }
  if (r && r.collapsed) { this.setPendValue(name, value || null); return; }
  this.pipeline(function (t) { return opSetValue(t, name, value || ''); });
};
EP.cmdAlign = function (kind) {
  if (this.mode === 'src') { if (kind === 'left') return this.srcWrap('[LEFT]', '[/LEFT]'); var K = kind.toUpperCase(); return this.srcWrap('[' + K + ']', '[/' + K + ']'); }
  this.pipeline(function (t) { return opAlign(t, kind); });
};
EP.cmdPara = function (v) {
  if (this.mode === 'src') {
    var map = { h1: ['[HEADING=1]', '[/HEADING]'], h2: ['[HEADING=2]', '[/HEADING]'], h3: ['[HEADING=3]', '[/HEADING]'], quote: ['[QUOTE]', '[/QUOTE]'], code: ['[CODE]', '[/CODE]'] };
    return map[v] ? this.srcWrap(map[v][0], map[v][1]) : null;
  }
  this.pipeline(function (t) {
    if (v === 'p') return t.rawHit ? rawToText(t) : opHeading(t, 0);
    if (v === 'h1' || v === 'h2' || v === 'h3') return t.rawHit ? false : opHeading(t, +v.charAt(1));
    if (v === 'quote') return t.rawHit ? false : opWrapBlock(t, 'quote');
    if (v === 'code') return t.rawHit ? rawToText(t) : opCode(t);
    return false;
  });
};
EP.cmdList = function (kind) {
  if (this.mode === 'src') return this.srcList(kind);
  this.pipeline(function (t) { return t.rawHit ? false : opList(t, kind); });
};
EP.cmdClear = function () {
  this.pend = {};
  var r = this.getRange(); if (!r) return;
  this.pipeline(function (t) { if (t.rawHit) return false; if (!r.collapsed) opClear(t); opClearBlocks(t); return true; });
};
EP.insertBb = function (bb, opts) {
  if (this.mode === 'src') return this.srcInsert(bb);
  var r = this.getRange(); if (!r) { this.focusEnd(true); r = this.getRange(); }
  if (r && !r.collapsed) { r.deleteContents(); selectRange(r); }
  var kids = parseBb(bb).kids;
  return this.pipeline(function (t) { return opInsert(t, kids); }, opts || { collapse: 'end' });
};
EP.insertText = function (text) {
  if (this.mode === 'src') return this.srcInsert(text);
  var r = this.getRange(); if (!r) { this.focusEnd(true); r = this.getRange(); }
  if (!r) return;
  this.flush();
  if (!r.collapsed) r.deleteContents();
  var raw = closestIn(r.startContainer, '.ybe-code,.ybe-plain,code.bb-icode', this.body), frag = doc.createDocumentFragment(), lines = String(text).replace(/\r\n?/g, '\n').split('\n');
  lines.forEach(function (ln, i) {
    if (i > 0) frag.appendChild(raw ? doc.createTextNode('\n') : doc.createElement('br'));
    if (ln !== '') frag.appendChild(doc.createTextNode(ln));
  });
  var last = frag.lastChild; r.insertNode(frag);
  if (last) { r.setStartAfter(last); r.collapse(true); } else r.collapse(false);
  selectRange(r); this.lastRange = r.cloneRange(); this.pend = {};
  this.commit(); this.reveal();
};
/** bir bloğun (alıntı, liste, başlık …) hemen altına, imlecin duracağı görünür boş bir satır açar ve imleci oraya koyar */
EP.exitBlock = function (blk) {
  var par = blk.parentNode, body = this.body, nx = blk.nextSibling, pos, b, b1, b2;
  while (emptyText(nx)) nx = nx.nextSibling;
  if (!nx) { if (par !== body) par.appendChild(mkPh()); pos = [par, indexOf(blk) + 1]; }
  else if (nx.nodeType === 1 && nx.tagName === 'BR' && !nx.hasAttribute('data-ph')) { b = doc.createElement('br'); par.insertBefore(b, nx.nextSibling); pos = [par, indexOf(b)]; }
  else if (nx.nodeType === 1 && nx.tagName === 'BR') pos = [par, indexOf(nx)];
  else { b1 = doc.createElement('br'); b2 = doc.createElement('br'); par.insertBefore(b1, nx); par.insertBefore(b2, nx); pos = [par, indexOf(b2)]; }
  tidy(body);
  var r = doc.createRange(); r.setStart(pos[0], pos[1]); r.collapse(true); selectRange(r);
  this.lastRange = r.cloneRange(); this.commit(); this.reveal();
};
/** boş liste maddesinden çıkış: madde kaldırılır; liste ortadaysa ikiye bölünür; imleç listenin dışındaki boş bir satıra konur */
EP.exitList = function (li) {
  var body = this.body, list = li.parentNode, par = list.parentNode, after = [], n = li.nextSibling;
  for (; n; n = n.nextSibling) if (n.nodeType === 1 && n.tagName === 'LI') after.push(n);
  list.removeChild(li);
  var hasBefore = !!list.querySelector('li'), l2 = null, bs, pos, k;
  if (after.length) { l2 = list.cloneNode(false); after.forEach(function (x) { l2.appendChild(x); }); par.insertBefore(l2, list.nextSibling); }
  function brs(cnt, ref) { var arr = []; for (var j = 0; j < cnt; j++) { var x = doc.createElement('br'); par.insertBefore(x, ref); arr.push(x); } return arr; }
  if (!hasBefore) {
    var idx0 = indexOf(list); par.removeChild(list);
    if (l2) { bs = brs(2, l2); pos = [par, indexOf(bs[1])]; } else pos = [par, idx0];
    tidy(body);
    var r0 = doc.createRange(); r0.setStart(pos[0], pos[1]); r0.collapse(true); selectRange(r0); this.lastRange = r0.cloneRange(); this.commit(); this.reveal(); return;
  }
  if (l2) { bs = brs(3, l2); pos = [par, indexOf(bs[1])]; tidy(body); var r1 = doc.createRange(); r1.setStart(pos[0], pos[1]); r1.collapse(true); selectRange(r1); this.lastRange = r1.cloneRange(); this.commit(); this.reveal(); return; }
  this.exitBlock(list);
};
/** satır içi ham öğenin hemen sonrasına metin yazar; imleç yeni metnin sonunda kalır (sonraki tuşlar yerel akışla devam eder) */
EP.typeAfter = function (node, text) {
  var tn = doc.createTextNode(text), r = doc.createRange();
  node.parentNode.insertBefore(tn, node.nextSibling);
  r.setStart(tn, tn.length); r.collapse(true); selectRange(r); this.lastRange = r.cloneRange();
  this.updateEmpty(); clearTimeout(this.timer); var self = this; this.timer = setTimeout(function () { self.timer = 0; self.commit(); }, 350);
};
/** Enter: satır sonu ekler (sunucu modeli: \n = <br>); listede yeni madde; kod bloğunda \n; blok sonunda çift Enter bloktan çıkarır */
EP.enter = function () {
  var r = this.getRange(); if (!r) return;
  this.flush();
  if (!r.collapsed) r.deleteContents();
  var body = this.body, node = r.startContainer;
  var code = closestIn(node, '.ybe-code', body), plain = closestIn(node, '.ybe-plain,code.bb-icode', body);
  if (code || plain) {
    var nl = doc.createTextNode('\n'); r.insertNode(nl); r.setStartAfter(nl); r.collapse(true); selectRange(r);
    this.lastRange = r.cloneRange(); this.commit(); this.reveal(); return;
  }
  var li = closestIn(node, 'li', body);
  if (li) {
    var empty = !/\S/.test(li.textContent || '') && !li.querySelector('[data-bb]');
    if (empty) { this.exitList(li); return; }                                                     // boş maddede Enter: listeden çık
    var tailR = doc.createRange(); tailR.setStart(r.startContainer, r.startOffset); tailR.setEnd(li, li.childNodes.length);
    var rest = tailR.extractContents(), nli = doc.createElement('li');
    nli.appendChild(rest); li.parentNode.insertBefore(nli, li.nextSibling);
    tidy(body); var nr = doc.createRange(); nr.setStart(nli, 0); nr.collapse(true); selectRange(nr);
    this.lastRange = nr.cloneRange(); this.commit(); this.reveal(); return;
  }
  var cont = closestIn(node, 'blockquote,.ybe-spoiler,.al-left,.al-center,.al-right,.indent', body);
  if (cont && r.startContainer === cont) {                         // boş son satırda Enter: bloktan çık (çift Enter)
    var pv = cont.childNodes[r.startOffset - 1], nxt = cont.childNodes[r.startOffset], tailEmpty = true, x;
    while (pv && emptyText(pv)) pv = pv.previousSibling;
    for (x = nxt; x; x = x.nextSibling) if (!(emptyText(x) || (x.nodeType === 1 && x.tagName === 'BR' && x.hasAttribute('data-ph')))) { tailEmpty = false; break; }
    if (tailEmpty && pv && pv.nodeType === 1 && pv.tagName === 'BR' && !pv.hasAttribute('data-ph')) {
      cont.removeChild(pv); each(cont.querySelectorAll('br[data-ph]'), function (p) { if (p.parentNode === cont) cont.removeChild(p); });
      this.exitBlock(cont); return;
    }
  }
  var hd = closestIn(node, '.ybe-h', body);
  if (hd) {                                                           // başlık tek satırlıktır: sonunda Enter başlığın altına geçer
    var tr2 = doc.createRange(); tr2.setStart(r.startContainer, r.startOffset); tr2.setEnd(hd, hd.childNodes.length);
    var tf = tr2.cloneContents();
    if (!/\S/.test(tf.textContent || '') && !tf.querySelector('[data-bb]')) { this.exitBlock(hd); return; }
  }
  var br = doc.createElement('br'); r.insertNode(br); r.setStartAfter(br); r.collapse(true);
  var parent = br.parentNode, nx = br.nextSibling; while (emptyText(nx)) nx = nx.nextSibling;
  if (!nx && parent !== body) { var ph = mkPh(); parent.appendChild(ph); }
  tidy(body);
  if (br.classList.contains('ybe-sw')) {                         // sunucunun yutacağı bir satır sonu: görünür bir değişiklik olsun diye bir tane daha
    var br2 = doc.createElement('br'); br.parentNode.insertBefore(br2, br); tidy(body);
    r.setStartAfter(br); r.collapse(true);
  }
  selectRange(r); this.lastRange = r.cloneRange();
  this.commit(); this.reveal();
};
/** bloğun başında Backspace: bloğu açar (alıntı, başlık, hizalama, gizli içerik) */
EP.backspaceAtStart = function () {
  var r = this.getRange(); if (!r || !r.collapsed) return false;
  var blk = closestIn(r.startContainer, 'blockquote,.ybe-spoiler,.ybe-h,.al-left,.al-center,.al-right,.indent', this.body);
  if (!blk) return false;
  var pre = doc.createRange(); pre.selectNodeContents(blk); pre.setEnd(r.startContainer, r.startOffset);
  var frag = pre.cloneContents();
  if (/\S/.test(frag.textContent || '') || frag.querySelector('[data-bb],br:not([data-ph])')) return false;
  var self = this, nm = blk.tagName === 'BLOCKQUOTE' ? 'quote' : blk.classList.contains('ybe-spoiler') ? 'spoiler' : blk.classList.contains('ybe-h') ? 'h' : blk.classList.contains('indent') ? 'indent' : 'align';
  return this.pipeline(function (t) {
    var ctx = lineContext(t); if (!ctx) return false;
    if (nm === 'h') return opHeading(t, 0);
    var C = ctx.node;
    if (!ctx.parent || !CONTAINERS[C.n]) return false;
    var gp = findParent(t, C); if (!gp) return false;
    spliceUnwrap(gp.node.kids, gp.idx, C.kids);
    return true;
  }, { collapse: 'start' });
};

/* ---- kaynak (BBCode) görünümünde komutlar: metin kutusuna etiket yazar */
EP.srcReplace = function (from, to, text, selFrom, selTo) {
  var ta = this.ta; ta.focus(); ta.setSelectionRange(from, to);
  var ok = false;
  try { ok = doc.execCommand('insertText', false, text); } catch (x) { ok = false; }
  if (!ok || ta.value.slice(from, from + text.length) !== text) { ta.value = ta.value.slice(0, from) + text + ta.value.slice(to); }
  ta.setSelectionRange(selFrom == null ? from + text.length : selFrom, selTo == null ? from + text.length : selTo);
  this.afterSrcEdit();
};
EP.afterSrcEdit = function () { this.autosize(); this.updateCount(); };
EP.srcWrap = function (open, close) {
  var ta = this.ta, s = ta.selectionStart, e = ta.selectionEnd, sel = ta.value.slice(s, e);
  this.srcReplace(s, e, open + sel + close, s + open.length, s + open.length + sel.length);
};
EP.srcInsert = function (text) { var ta = this.ta; this.srcReplace(ta.selectionStart, ta.selectionEnd, text); return true; };
EP.srcList = function (kind) {
  var ta = this.ta, v = ta.value, s = ta.selectionStart, e = ta.selectionEnd;
  var a = v.lastIndexOf('\n', s - 1) + 1, b = v.indexOf('\n', e); if (b < 0) b = v.length;
  var lines = v.slice(a, b).split('\n').map(function (l) { return '[*]' + l; });
  this.srcReplace(a, b, (kind === 'ol' ? '[LIST=1]' : '[LIST]') + '\n' + lines.join('\n') + '\n[/LIST]');
};
EP.autosize = function () {
  var ta = this.ta; if (this.mode !== 'src') return;
  ta.style.height = 'auto';
  var max = Math.round((global.innerHeight || 800) * 0.6);
  ta.style.height = Math.max(180, Math.min(ta.scrollHeight + 2, max)) + 'px';
  ta.style.overflowY = ta.scrollHeight + 2 > max ? 'auto' : 'hidden';
};

/* ---- araç çubuğu durumu */
EP.updateState = function () {
  if (this.updTimer) return;
  var self = this;
  this.updTimer = setTimeout(function () { self.updTimer = 0; self.updateStateNow(); }, 30);
};
EP.updateStateNow = function () {
  var b = this.btns, src = this.mode === 'src', prev = this.previewOn;
  Object.keys(b).forEach(function (k) {
    var dis = prev ? (k !== 'preview') : (src && !SRC_OK[k]);
    if (k !== 'undo' && k !== 'redo') b[k].disabled = dis; else if (prev) b[k].disabled = true;
  });
  if (prev) { this.updateHistBtns(); b.undo.disabled = b.redo.disabled = true; }
  else this.updateHistBtns();
  b.source.setAttribute('aria-pressed', src ? 'true' : 'false'); b.preview.setAttribute('aria-pressed', prev ? 'true' : 'false');
  b.source.classList.toggle('on', src); b.preview.classList.toggle('on', prev);
  if (src || prev) { ['bold', 'italic', 'underline', 'strike', 'alignL', 'alignC', 'alignR', 'ul', 'ol', 'link', 'spoiler'].forEach(function (k) { b[k].classList.remove('on'); b[k].removeAttribute('aria-pressed'); }); return; }
  var r = this.getRange(), self = this;
  if (!r) return;
  var body = this.body, n = r.startContainer;
  function eff(name, sel) { return self.pend[name] !== undefined ? !!self.pend[name] : !!closestIn(n, sel, body); }
  function tog(k, on) { b[k].classList.toggle('on', !!on); b[k].setAttribute('aria-pressed', on ? 'true' : 'false'); }
  tog('bold', eff('b', 'b,strong')); tog('italic', eff('i', 'i,em')); tog('underline', eff('u', 'u')); tog('strike', eff('s', 's,strike,del'));
  var al = closestIn(n, '.al-left,.al-center,.al-right', body);
  tog('alignL', al && al.classList.contains('al-left')); tog('alignC', al && al.classList.contains('al-center')); tog('alignR', al && al.classList.contains('al-right'));
  var li = closestIn(n, 'ul,ol', body);
  tog('ul', li && li.tagName === 'UL'); tog('ol', li && li.tagName === 'OL');
  tog('link', closestIn(n, 'a.ybe-a', body)); tog('spoiler', closestIn(n, '.ybe-spoiler', body));
  var lab = PARA_LAB.p, h = closestIn(n, '.ybe-h', body);
  if (closestIn(n, '.ybe-code', body)) lab = PARA_LAB.code; else if (h) lab = PARA_LAB['h' + (h.getAttribute('data-lv') || '1')] || PARA_LAB.h1; else if (closestIn(n, 'blockquote', body)) lab = PARA_LAB.quote;
  var pl = $('.ybe-plabel', b.para); if (pl && pl.textContent !== lab) pl.textContent = lab;
  var col = this.pend.color != null ? this.pend.color : null;
  if (!col) { var cs = closestIn(n, '.ybe-f[style*="color"]', body); col = cs ? cs.style.color : ''; }
  b.color.style.setProperty('--ybe-col', col || 'currentColor');
};

/* ---- açılır pencereler (menü / iletişim kutusu) */
EP.closePop = function (refocus) {
  var p = this.pop; if (!p) return;
  this.pop = null;
  p.trigger.setAttribute('aria-expanded', 'false');
  if (p.el.parentNode) p.el.parentNode.removeChild(p.el);
  if (refocus) { if (p.keyboard) p.trigger.focus(); else this.restoreFocus(); }
};
EP.openPop = function (key, trigger, node, o) {
  o = o || {};
  if (this.pop && this.pop.key === key) { this.closePop(true); return null; }
  this.closePop();
  var r = this.getRange(); if (r && this.mode === 'wys') this.lastRange = r.cloneRange();
  var p = el('div', 'ybe-pop ' + (o.cls || ''), { role: o.role || 'dialog', 'aria-label': o.label || '' });
  p.appendChild(node);
  this.root.appendChild(p);
  var tr = trigger.getBoundingClientRect(), wr = this.root.getBoundingClientRect(), left = tr.left - wr.left;
  p.style.top = (tr.bottom - wr.top + 4) + 'px';
  left = Math.max(0, Math.min(left, wr.width - p.offsetWidth)); p.style.left = left + 'px';
  trigger.setAttribute('aria-expanded', 'true');
  this.pop = { key: key, el: p, trigger: trigger, keyboard: !!o.keyboard };
  var self = this;
  p.addEventListener('keydown', function (e) { self.popKey(e); });
  p.addEventListener('mousedown', function (e) { if (!e.target.closest('input,textarea,select')) e.preventDefault(); });
  return p;
};
EP.popKey = function (e) {
  if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); this.closePop(true); return; }
  var p = this.pop && this.pop.el; if (!p) return;
  var items = $$('[data-item]:not([disabled])', p); if (!items.length) return;
  var cur = items.indexOf(doc.activeElement), cols = parseInt(p.getAttribute('data-cols'), 10) || 1, k = e.key, n = -1;
  if (k === 'ArrowDown') n = cur < 0 ? 0 : Math.min(items.length - 1, cur + cols);
  else if (k === 'ArrowUp') n = cur < 0 ? 0 : Math.max(0, cur - cols);
  else if (k === 'ArrowRight' && cols > 1) n = cur < 0 ? 0 : Math.min(items.length - 1, cur + 1);
  else if (k === 'ArrowLeft' && cols > 1) n = cur < 0 ? 0 : Math.max(0, cur - 1);
  else if (k === 'Home') n = 0; else if (k === 'End') n = items.length - 1;
  if (n >= 0) { e.preventDefault(); items[n].focus(); }
};
function menuItem(label, attrs, cls) {
  var b = el('button', 'ybe-mi' + (cls ? ' ' + cls : ''), { type: 'button', role: 'menuitem', 'data-item': '1', tabindex: '-1' });
  if (attrs) for (var k in attrs) b.setAttribute(k, attrs[k]);
  if (label != null) b.innerHTML = label;
  return b;
}
EP.menuSize = function (btn, kb) {
  var self = this, list = el('div', 'ybe-list-m');
  SIZES.forEach(function (s) {
    var it = menuItem('<span style="font-size:' + SZ[s[0]] + 'px;line-height:1.2">' + esc(s[1]) + '</span><small>' + SZ[s[0]] + ' px</small>', { 'data-v': s[0] });
    it.addEventListener('click', function () { self.closePop(); self.cmdValue('size', s[0] === 3 ? '' : String(s[0])); self.restoreFocus(); });
    list.appendChild(it);
  });
  var p = this.openPop('size', btn, list, { role: 'menu', label: YBS.t('Yazı boyutu'), cls: 'ybe-pop-menu', keyboard: kb });
  if (p && kb) $('[data-item]', p).focus();
};
EP.menuColor = function (btn, kb) {
  var self = this, wrap = el('div', 'ybe-colors'), grid = el('div', 'ybe-cgrid');
  PALETTE.forEach(function (c) {
    var it = menuItem(null, { 'data-v': c, title: c, 'aria-label': YBS.t('Renk {renk}', { renk: c }) }, 'ybe-sw'); it.style.background = c;
    it.addEventListener('click', function () { self.closePop(); self.cmdValue('color', c); self.restoreFocus(); });
    grid.appendChild(it);
  });
  var reset = menuItem(esc(YBS.t('Varsayılan renk')), null, 'ybe-mi-w');
  reset.addEventListener('click', function () { self.closePop(); self.cmdValue('color', ''); self.restoreFocus(); });
  var hexRow = el('form', 'ybe-hex');
  hexRow.innerHTML = '<input type="text" class="ybe-in" maxlength="7" placeholder="#RRGGBB" pattern="#?[0-9a-fA-F]{6}"><button type="submit" class="ybe-ok"></button>';
  $('input', hexRow).setAttribute('aria-label', YBS.t('Özel renk (onaltılık)')); $('button', hexRow).textContent = YBS.t('Uygula');
  hexRow.addEventListener('submit', function (e) {
    e.preventDefault();
    var v = $('input', hexRow).value.trim(); if (/^[0-9a-f]{6}$/i.test(v)) v = '#' + v;
    if (!/^#[0-9a-f]{6}$/i.test(v)) { $('input', hexRow).setAttribute('aria-invalid', 'true'); return; }
    self.closePop(); self.cmdValue('color', v.toLowerCase()); self.restoreFocus();
  });
  wrap.appendChild(grid); wrap.appendChild(reset); wrap.appendChild(hexRow);
  var p = this.openPop('color', btn, wrap, { role: 'menu', label: YBS.t('Yazı rengi'), cls: 'ybe-pop-colors', keyboard: kb });
  if (p) { p.setAttribute('data-cols', '8'); if (kb) $('[data-item]', p).focus(); }
};
EP.menuPara = function (btn, kb) {
  var self = this, list = el('div', 'ybe-list-m'), cur = $('.ybe-plabel', btn).textContent;
  PARAS.forEach(function (s) {
    var cls = s[0] === 'p' ? 'ybe-pp' : s[0].charAt(0) === 'h' ? 'ybe-ph ybe-ph' + s[0].charAt(1) : s[0] === 'code' ? 'ybe-pc' : 'ybe-pq';
    var it = menuItem('<span class="' + cls + '">' + esc(s[1]) + '</span>' + (cur === s[1] ? '<small>✓</small>' : ''), { 'data-v': s[0] });
    it.addEventListener('click', function () { self.closePop(); self.cmdPara(s[0]); self.restoreFocus(); });
    list.appendChild(it);
  });
  var p = this.openPop('para', btn, list, { role: 'menu', label: YBS.t('Paragraf biçimi'), cls: 'ybe-pop-menu', keyboard: kb });
  if (p && kb) $('[data-item]', p).focus();
};
EP.menuEmoji = function (btn, kb) {
  var self = this, wrap = el('div', 'ybe-emoji'), seen = {}, sm = [];
  this.emoji.forEach(function (r) { if (r && r.emoji && !seen[r.emoji]) { seen[r.emoji] = 1; sm.push(r); } });
  function section(title, items) {
    if (!items.length) return;
    wrap.appendChild(el('div', 'ybe-eh')).textContent = title;
    var g = el('div', 'ybe-egrid');
    items.forEach(function (it) {
      var b = menuItem(esc(it.emoji), { 'data-v': it.emoji, title: it.title ? it.title + (it.code ? ' (' + it.code + ')' : '') : it.emoji, 'aria-label': it.title || it.emoji }, 'ybe-em');
      b.addEventListener('click', function (e) {
        var keep = e.shiftKey || e.ctrlKey || e.metaKey;
        if (!keep) self.closePop(); self.restoreFocus(); self.insertText(it.emoji);
      });
      g.appendChild(b);
    });
    wrap.appendChild(g);
  }
  section(YBS.t('Forum ifadeleri'), sm.map(function (r) { return { emoji: r.emoji, title: r.title, code: r.code }; }));
  section(YBS.t('Sık kullanılanlar'), COMMON_EMOJI.filter(function (e) { return !seen[e]; }).map(function (e) { return { emoji: e, title: '', code: '' }; }));
  var p = this.openPop('emoji', btn, wrap, { role: 'dialog', label: YBS.t('Emoji seçici'), cls: 'ybe-pop-emoji', keyboard: kb });
  if (p) { p.setAttribute('data-cols', '8'); if (kb) $('[data-item]', p).focus(); }
};

/* ---- iletişim kutuları: bağlantı / resim / medya / gizli içerik */
EP.dialog = function (key, btn, title, fields, okLabel, onOk, extra) {
  var self = this, form = el('form', 'ybe-dlg', { novalidate: '' });
  form.appendChild(el('div', 'ybe-dt')).textContent = title;
  var inputs = {};
  fields.forEach(function (f) {
    var row = el('label', 'ybe-row'), sp = el('span'); sp.textContent = f.label;
    var inp = el('input', 'ybe-in', { type: 'text', name: f.name, autocomplete: 'off', spellcheck: 'false' });
    if (f.ph) inp.setAttribute('placeholder', f.ph);
    if (f.value != null) inp.value = f.value;
    row.appendChild(sp); row.appendChild(inp); form.appendChild(row); inputs[f.name] = inp;
  });
  var err = el('div', 'ybe-err', { role: 'alert' }); form.appendChild(err);
  var acts = el('div', 'ybe-acts'), ok = el('button', 'ybe-ok', { type: 'submit' }), cancel = el('button', 'ybe-cancel', { type: 'button' });
  ok.textContent = okLabel; cancel.textContent = YBS.t('İptal');
  acts.appendChild(ok);
  (extra || []).forEach(function (x) { var xb = el('button', 'ybe-cancel ybe-x', { type: 'button' }); xb.textContent = x.label; xb.addEventListener('click', function () { self.closePop(); x.fn(); }); acts.appendChild(xb); });
  acts.appendChild(cancel); form.appendChild(acts);
  cancel.addEventListener('click', function () { self.closePop(true); });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = onOk(inputs);
    if (msg) { err.textContent = msg; var bad = inputs[fields[0].name]; bad.setAttribute('aria-invalid', 'true'); bad.focus(); }
  });
  var p = this.openPop(key, btn, form, { role: 'dialog', label: title, cls: 'ybe-pop-dlg', keyboard: true });
  if (p) { var first = form.querySelector('input'); if (first) { first.focus(); first.select(); } }
  return p;
};
function normUrl(v, imgOnly) {
  v = (v || '').trim().replace(/[\x00-\x1f\x7f]+/g, '').replace(/ /g, '%20');
  if (!v || v.indexOf('\\') >= 0 || v.length > 2000) return '';
  if (/^(javascript|data|vbscript):/i.test(v)) return '';
  if (imgOnly) {                                                     // resim: dış adres yalnızca http(s); site içi yol yalnızca /assets/ /attachments/ /avatar/ /eklenti-dosya/
    if (IMG_OK.test(v)) return v;
    return /^[\w.\-]+\.[a-z]{2,}(\/[^\s]*)?$/i.test(v) ? 'https://' + v : '';
  }
  if (/^mailto:[^\s@]+@[^\s@]+$/i.test(v)) return v;
  if (/^(https?:\/\/|\/(?!\/))[^\s]*$/i.test(v)) return v;
  if (/^[\w.\-]+\.[a-z]{2,}(\/[^\s]*)?$/i.test(v)) return 'https://' + v;
  if (/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i.test(v)) return 'mailto:' + v;
  return '';
}
EP.dlgLink = function (btn) {
  var self = this, r = this.getRange(), a = r ? closestIn(r.startContainer, 'a.ybe-a', this.body) : null;
  var selText = (r && !r.collapsed) ? r.toString().replace(/\s+/g, ' ').trim() : '';
  var href = a ? (a.getAttribute('href') || '') : '', text = a ? a.textContent : selText, hasSel = !!(r && !r.collapsed);
  if (a && a.getAttribute('data-o') && /^\[url\]/i.test(a.getAttribute('data-o'))) href = a.textContent;
  var extra = a ? [{ label: YBS.t('Bağlantıyı kaldır'), fn: function () { self.restoreFocus(); self.pipeline(function (t) { return opUnlink(t); }); } }] : [];
  this.dialog('link', btn, a ? YBS.t('Bağlantıyı düzenle') : YBS.t('Bağlantı ekle'), [
    { name: 'href', label: YBS.t('Adres'), ph: 'https://…', value: href },
    { name: 'text', label: YBS.t('Görünen metin'), ph: hasSel || a ? '' : YBS.t('İsteğe bağlı'), value: text }
  ], a ? YBS.t('Kaydet') : YBS.t('Ekle'), function (f) {
    var u = normUrl(f.href.value); if (!u) return YBS.t('Geçerli bir adres girin (https://…).');
    u = u.replace(/\]/g, '%5D').replace(/"/g, '%22');
    var txt = f.text.value.trim();
    self.closePop(); self.restoreFocus();
    if (a) { self.pipeline(function (t) { return opEditLink(t, u, txt === '' ? null : txt); }, { collapse: 'end' }); return; }
    if (hasSel && (txt === '' || txt === selText)) { self.pipeline(function (t) { return opLink(t, u); }); return; }
    var shown = txt || u.replace(/^mailto:/i, '');
    self.insertBb('[URL=' + u + ']' + shown.replace(/\[/g, '[' + ZW) + '[/URL]');
  }, extra);
};
EP.dlgImage = function (btn) {
  var self = this;
  this.dialog('image', btn, YBS.t('Resim ekle'), [{ name: 'src', label: YBS.t('Resim adresi'), ph: YBS.t('https://…/resim.jpg') }], YBS.t('Ekle'), function (f) {
    var u = normUrl(f.src.value, true); if (!IMG_OK.test(u)) return YBS.t('Geçerli bir resim adresi girin (https://… ya da site içi /assets/, /attachments/ yolu).');
    u = u.replace(/\]/g, '%5D').replace(/\[/g, '%5B');
    self.closePop(); self.restoreFocus(); self.insertBb('[IMG]' + u + '[/IMG]');
  });
};
function parseMedia(v) {
  v = (v || '').trim(); var m;
  if ((m = /^(?:https?:\/\/)?(?:www\.|m\.)?(?:youtube\.com|youtube-nocookie\.com)\/(?:watch\?(?:[^#\s]*&)?v=|embed\/|shorts\/|live\/|v\/)([\w-]{6,20})/i.exec(v)) || (m = /^(?:https?:\/\/)?youtu\.be\/([\w-]{6,20})/i.exec(v))) return ['youtube', m[1]];
  if ((m = /^(?:https?:\/\/)?(?:www\.)?vimeo\.com\/(?:[\w\/]*\/)?(\d{4,12})(?:[\/?#]|$)/i.exec(v)) || (m = /^(?:https?:\/\/)?player\.vimeo\.com\/video\/(\d{4,12})/i.exec(v))) return ['vimeo', m[1]];
  if ((m = /^(?:https?:\/\/)?(?:www\.)?dailymotion\.com\/(?:embed\/)?video\/(\w{4,16})/i.exec(v)) || (m = /^(?:https?:\/\/)?dai\.ly\/(\w{4,16})/i.exec(v))) return ['dailymotion', m[1]];
  return null;
}
EP.dlgMedia = function (btn) {
  var self = this;
  this.dialog('media', btn, YBS.t('Medya ekle'), [{ name: 'u', label: YBS.t('Video adresi (YouTube, Vimeo, Dailymotion)'), ph: 'https://www.youtube.com/watch?v=…' }], YBS.t('Ekle'), function (f) {
    var m = parseMedia(f.u.value); if (!m) return YBS.t('Desteklenen adresler: YouTube, Vimeo, Dailymotion.');
    self.closePop(); self.restoreFocus(); self.insertBb('[MEDIA=' + m[0] + ']' + m[1] + '[/MEDIA]');
  });
};
EP.dlgSpoiler = function (btn) {
  var self = this, r = this.getRange(), sp = r ? closestIn(r.startContainer, '.ybe-spoiler', this.body) : null;
  var cur = sp ? (sp.getAttribute('data-title') || '') : '';
  if (cur === YBS.t('Gizli içerik')) cur = '';
  var extra = sp ? [{ label: YBS.t('Gizliliği kaldır'), fn: function () { self.restoreFocus(); self.pipeline(function (t) { return opWrapBlock(t, 'spoiler'); }); } }] : [];
  this.dialog('spoiler', btn, sp ? YBS.t('Gizli içeriği düzenle') : YBS.t('Gizli içerik'), [{ name: 't', label: YBS.t('Başlık (isteğe bağlı)'), ph: YBS.t('Gizli içerik'), value: cur }], sp ? YBS.t('Kaydet') : YBS.t('Ekle'), function (f) {
    var t = f.t.value.trim().replace(/[\]\r\n]+/g, ' ');
    self.closePop(); self.restoreFocus();
    if (self.mode === 'src') { self.srcWrap('[SPOILER' + (t ? '=' + t : '') + ']', '[/SPOILER]'); return; }
    if (sp) self.pipeline(function (tr) { return opSpoilerTitle(tr, t); });
    else self.pipeline(function (tr) { return tr.rawHit ? false : opWrapBlock(tr, 'spoiler', t); });
  }, extra);
};

/* ---- araç çubuğu tıklamaları */
EP.onTool = function (k, btn, kb) {
  var self = this;
  if (btn.disabled) return;
  var src = this.mode === 'src';
  if (!src && !this.getRange() && k !== 'preview' && k !== 'source' && k !== 'attach' && k !== 'undo' && k !== 'redo') this.focusEnd(true);
  switch (k) {
    case 'bold': this.cmdInline('b'); break;
    case 'italic': this.cmdInline('i'); break;
    case 'underline': this.cmdInline('u'); break;
    case 'strike': this.cmdInline('s'); break;
    case 'size': this.menuSize(btn, kb); return;
    case 'color': this.menuColor(btn, kb); return;
    case 'para': this.menuPara(btn, kb); return;
    case 'alignL': this.cmdAlign('left'); break;
    case 'alignC': this.cmdAlign('center'); break;
    case 'alignR': this.cmdAlign('right'); break;
    case 'ul': this.cmdList('ul'); break;
    case 'ol': this.cmdList('ol'); break;
    case 'link': if (src) { this.dlgLinkSrc(btn); } else this.dlgLink(btn); return;
    case 'image': this.dlgImage(btn); return;
    case 'media': this.dlgMedia(btn); return;
    case 'emoji': this.menuEmoji(btn, kb); return;
    case 'spoiler': this.dlgSpoiler(btn); return;
    case 'undo': this.undo(); break;
    case 'redo': this.redo(); break;
    case 'clear': this.cmdClear(); break;
    case 'preview': this.togglePreview(); return;
    case 'source': this.toggleSource(); return;
    case 'attach': this.attach(); return;
  }
  if (!this.previewOn) this.restoreFocus();
};
EP.dlgLinkSrc = function (btn) {
  var self = this, ta = this.ta, s = ta.selectionStart, e = ta.selectionEnd, sel = ta.value.slice(s, e);
  this.dialog('link', btn, YBS.t('Bağlantı ekle'), [{ name: 'href', label: YBS.t('Adres'), ph: 'https://…' }, { name: 'text', label: YBS.t('Görünen metin'), value: sel }], YBS.t('Ekle'), function (f) {
    var u = normUrl(f.href.value); if (!u) return YBS.t('Geçerli bir adres girin (https://…).');
    self.closePop(); ta.focus(); ta.setSelectionRange(s, e); self.srcInsert('[URL=' + u.replace(/\]/g, '%5D') + ']' + (f.text.value.trim() || u) + '[/URL]');
  });
};
EP.attach = function () {
  var area = this.form && this.form.querySelector('[data-dz-area]');
  if (!area) { this.say(YBS.t('Bu formda dosya yükleme kullanılamıyor.'), true); return; }
  area.click();
};
EP.sendFiles = function (files) {
  var dz = this.dz();
  if (!dz) { this.say(YBS.t('Bu formda dosya yükleme kullanılamıyor.'), true); return false; }
  dz.dispatchEvent(new CustomEvent('dz:add', { detail: { files: files } }));
  return true;
};

/* ---- kaynak görünümü / önizleme */
EP.toggleSource = function () {
  if (this.previewOn) this.togglePreview(true);
  if (this.mode === 'wys') {
    this.flush(); var bb = this.getBb();
    this.ta.value = bb; this.mode = 'src';
    this.body.hidden = true; this.ta.hidden = false; this.closePop();
    this.root.classList.add('ybe-mode-src'); this.updateStateNow(); this.autosize(); this.ta.focus(); this.updateCount(bb);
  } else {
    var v = this.ta.value; this.mode = 'wys';
    this.ta.hidden = true; this.body.hidden = false; this.root.classList.remove('ybe-mode-src'); this.ta.style.height = '';
    this.busy = true; this.loadBb(v); this.busy = false; this.pend = {};
    this.focusEnd(true); this.record(true); this.sync(); this.updateStateNow();
  }
};
EP.togglePreview = function (off) {
  var on = off === true ? false : !this.previewOn, self = this;
  if (on === this.previewOn) return;
  this.closePop();
  if (!on) {
    this.previewOn = false; this.prev.hidden = true; this.prev.innerHTML = ''; this.root.classList.remove('ybe-mode-prev');
    if (this.mode === 'wys') { this.body.hidden = false; this.restoreFocus(); } else { this.ta.hidden = false; this.ta.focus(); }
    this.updateStateNow(); return;
  }
  this.flush(); var bb = this.value();
  var perr = YBS.t('Önizleme alınamadı. Lütfen tekrar deneyin.'), pwait = esc(YBS.t('Önizleme hazırlanıyor…')), pnone = esc(YBS.t('(boş)'));       // HTML'e gömülecek çeviriler önce kaçışlanır
  this.previewOn = true; this.root.classList.add('ybe-mode-prev');
  if (this.mode === 'wys') this.body.hidden = true; else this.ta.hidden = true;
  this.prev.hidden = false; this.prev.innerHTML = '<div class="ybe-pload">' + pwait + '</div>';
  this.updateStateNow();
  var fd = new FormData(), tok = this.token();
  fd.append('_t', tok); fd.append('message', bb);
  var pm = /\/posts\/(\d+)\/duzenle/.exec(location.pathname); if (pm) fd.append('post_id', pm[1]);
  var req = ++this.prevReq;
  fetch('/onizleme/', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
    .then(function (r) { return r.json().catch(function () { return { ok: false, msg: perr }; }); })
    .then(function (j) {
      if (req !== self.prevReq || !self.previewOn) return;
      if (j && j.ok) self.prev.innerHTML = j.html || '<div class="ybe-pload">' + pnone + '</div>';
      else self.prev.innerHTML = '<div class="ybe-pload ybe-bad">' + esc((j && j.msg) || perr) + '</div>';
    })
    .catch(function () { if (req === self.prevReq) self.prev.innerHTML = '<div class="ybe-pload ybe-bad">' + esc(perr) + '</div>'; });
};
EP.token = function () {
  var t = this.form && $('input[name=_t]', this.form);
  if (!t) t = $('input[name=_t]');
  return t ? t.value : '';
};

/* ---- yapıştırma / bırakma */
function sanitizeHtmlToBb(html) {
  var d;
  try { d = new DOMParser().parseFromString(html, 'text/html'); } catch (x) { return null; }
  if (!d || !d.body) return null;
  each(d.querySelectorAll('script,style,meta,link,title,noscript,template,iframe,object,embed,svg,canvas,form,input,button,select,textarea'), function (n) { n.parentNode.removeChild(n); });
  each(d.querySelectorAll('img'), function (im) { var s = im.getAttribute('src') || ''; if (!/^https?:\/\//i.test(s)) im.parentNode.removeChild(im); });      // veri adresli (data:) resimler eklenmez
  var bb = htmlToBb(d.body, { foreign: true });
  return bb.replace(/\xa0/g, ' ').replace(/^\n+|\n+$/g, '');
}
EP.onPaste = function (e) {
  var cd = e.clipboardData; if (!cd) return;
  var files = Array.prototype.slice.call(cd.files || []);
  if (!files.length && cd.items) Array.prototype.forEach.call(cd.items, function (it) { if (it.kind === 'file') { var f = it.getAsFile(); if (f) files.push(f); } });
  if (files.length) { e.preventDefault(); this.sendFiles(files); return; }
  var html = cd.getData('text/html'), text = cd.getData('text/plain');
  if (this.mode === 'src') return;                                  // kaynak görünümünde metin kutusunun kendi yapıştırması
  e.preventDefault();
  if (closestIn((this.getRange() || {}).startContainer, '.ybe-code,.ybe-plain,code.bb-icode', this.body)) { this.insertText(text || ''); return; }
  if (html && /<(?:b|i|u|s|strong|em|a|ul|ol|li|h[1-6]|blockquote|pre|code|table|img|br|p|div|span)\b/i.test(html)) {
    var bb = sanitizeHtmlToBb(html);
    if (bb != null && bb.trim() !== '') { this.insertBb(bb); return; }
  }
  if (text) this.insertText(text);
};
EP.onDrop = function (e) {
  var dt = e.dataTransfer; if (!dt) return;
  e.preventDefault(); this.body.classList.remove('ybe-dragover');
  var files = Array.prototype.slice.call(dt.files || []);
  if (files.length) { this.sendFiles(files); return; }
  var x = e.clientX, y = e.clientY, r = null;
  if (doc.caretPositionFromPoint) { var cp = doc.caretPositionFromPoint(x, y); if (cp) { r = doc.createRange(); r.setStart(cp.offsetNode, cp.offset); r.collapse(true); } }
  else if (doc.caretRangeFromPoint) r = doc.caretRangeFromPoint(x, y);
  if (r && this.body.contains(r.startContainer)) { selectRange(r); this.lastRange = r.cloneRange(); }
  var html = dt.getData('text/html'), text = dt.getData('text/plain');
  if (html) { var bb = sanitizeHtmlToBb(html); if (bb && bb.trim() !== '') { this.insertBb(bb); return; } }
  if (text) this.insertText(text);
};

/* ---- olaylar */
EP.bind = function () {
  var self = this, body = this.body, bar = this.bar, ta = this.ta;
  // araç çubuğu: tıklama düzenleyicideki seçimi bozmasın
  bar.addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
  bar.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-k]'); if (!b) return;
    var kb = e.detail === 0;                                 // klavye ile tetiklendi (Enter/Boşluk)
    self.onTool(b.getAttribute('data-k'), b, kb);
  });
  bar.addEventListener('keydown', function (e) {           // gezinen tabindex: ← → Home End
    var k = e.key; if (k !== 'ArrowRight' && k !== 'ArrowLeft' && k !== 'Home' && k !== 'End') return;
    var list = $$('button:not([disabled])', bar).filter(function (x) { return !x.hidden && x.offsetParent !== null; });
    var cur = list.indexOf(doc.activeElement); if (cur < 0) return;
    var n = k === 'Home' ? 0 : k === 'End' ? list.length - 1 : (cur + (k === 'ArrowRight' ? 1 : -1) + list.length) % list.length;
    e.preventDefault(); $$('button', bar).forEach(function (x) { x.setAttribute('tabindex', '-1'); });
    list[n].setAttribute('tabindex', '0'); list[n].focus();
  });
  bar.addEventListener('focusin', function (e) { var b = e.target.closest('button'); if (b) { $$('button', bar).forEach(function (x) { x.setAttribute('tabindex', '-1'); }); b.setAttribute('tabindex', '0'); } self.checkDz(); });

  body.addEventListener('input', function (e) {
    if (self.busy) return;
    if (e && /^delete/.test(e.inputType || '') && !self.hasContent() && body.innerHTML !== '') { body.innerHTML = ''; var r0 = doc.createRange(); r0.setStart(body, 0); r0.collapse(true); selectRange(r0); }     // her şey silindi: boş kalan başlık/alıntı kabuklarını da at
    self.updateEmpty();
    clearTimeout(self.timer); self.timer = setTimeout(function () { self.timer = 0; self.commit(); }, 350);
    self.updateState();
  });
  body.addEventListener('beforeinput', function (e) {
    var t = e.inputType;
    if (t === 'insertParagraph' || t === 'insertLineBreak') { e.preventDefault(); self.enter(); return; }
    if (t === 'historyUndo') { e.preventDefault(); self.undo(); return; }
    if (t === 'historyRedo') { e.preventDefault(); self.redo(); return; }
    if (t === 'formatBold') { e.preventDefault(); self.cmdInline('b'); return; }
    if (t === 'formatItalic') { e.preventDefault(); self.cmdInline('i'); return; }
    if (t === 'formatUnderline') { e.preventDefault(); self.cmdInline('u'); return; }
    if (t === 'formatStrikeThrough') { e.preventDefault(); self.cmdInline('s'); return; }
    if (t === 'insertFromDrop' || t === 'deleteByDrag') { e.preventDefault(); return; }
    if (t === 'insertText' && e.data) {
      var r = self.getRange();
      if (r && r.collapsed) {
        var raw = closestIn(r.startContainer, 'span.ybe-plain,span.ybe-lit,code.bb-icode', body), RAWSEL = 'span.ybe-plain,span.ybe-lit,code.bb-icode';
        if (!raw && r.startContainer.nodeType === 1 && r.startOffset > 0) {          // imleç öğeler arasında, ham öğenin hemen ardında: tarayıcı metni içine alırdı
          var pv = r.startContainer.childNodes[r.startOffset - 1];
          if (pv && pv.nodeType === 1 && pv.matches(RAWSEL)) { e.preventDefault(); self.typeAfter(pv, e.data); return; }
        }
        if (raw) {                                                 // ham satır içi öğenin sonunda yazılan metin öğenin DIŞINA gider
          var post = doc.createRange(); post.setStart(r.startContainer, r.startOffset); post.setEnd(raw, raw.childNodes.length);
          if (post.toString() === '') { e.preventDefault(); self.typeAfter(raw, e.data); return; }
        }
        if (self.hasPend() && !closestIn(r.startContainer, '.ybe-code,.ybe-plain,code.bb-icode', body)) { e.preventDefault(); self.typePending(e.data); }
      }
    }
  });
  body.addEventListener('compositionstart', function () {
    var r = self.getRange(); self.comp = (r && r.collapsed && self.hasPend()) ? { n: r.startContainer, o: r.startOffset } : null;
  });
  body.addEventListener('compositionend', function () {
    var c = self.comp; self.comp = null;
    if (c) setTimeout(function () { self.applyPendToRange(c.n, c.o); }, 0);
  });
  body.addEventListener('keydown', function (e) { self.onKey(e); });
  ta.addEventListener('keydown', function (e) { self.onKey(e); });
  ta.addEventListener('input', function () { self.autosize(); self.updateCount(); });
  body.addEventListener('paste', function (e) { self.onPaste(e); });
  ta.addEventListener('paste', function (e) { self.onPaste(e); });
  body.addEventListener('copy', function () { /* yerel kopyalama: HTML'de data-o/data-bb korunur */ });
  body.addEventListener('cut', function () { setTimeout(function () { if (!self.busy) { self.commit(); } }, 0); });
  body.addEventListener('dragover', function (e) { if (e.dataTransfer) { e.preventDefault(); body.classList.add('ybe-dragover'); } });
  body.addEventListener('dragleave', function () { body.classList.remove('ybe-dragover'); });
  body.addEventListener('drop', function (e) { self.onDrop(e); });
  ta.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0) e.preventDefault(); });
  ta.addEventListener('drop', function (e) { var dt = e.dataTransfer; if (dt && dt.files && dt.files.length) { e.preventDefault(); self.sendFiles(Array.prototype.slice.call(dt.files)); } });
  body.addEventListener('dragstart', function (e) { e.preventDefault(); });
  body.addEventListener('click', function (e) {
    var a = e.target.closest('a');
    if (a && body.contains(a)) { e.preventDefault(); if ((e.ctrlKey || e.metaKey) && /^(https?:|mailto:|\/)/i.test(a.getAttribute('href') || '')) global.open(a.getAttribute('href'), '_blank', 'noopener'); return; }
    var chip = e.target.closest('[data-bb]');
    if (chip && body.contains(chip)) { var r = doc.createRange(); r.selectNode(chip); selectRange(r); }
  });
  body.addEventListener('focus', function () { self.checkDz(); });
  body.addEventListener('blur', function () { var r = self.getRange(); if (r) self.lastRange = r.cloneRange(); });
  body.addEventListener('error', function (e) {               // yüklenemeyen küçük resimler (ek bir resim değilse vb.): yalnızca etiket kalır
    var im = e.target; if (im && im.tagName === 'IMG') { var c = im.closest('.ybe-chip'); if (c) c.classList.add('ybe-noimg'); }
  }, true);
  body.addEventListener('load', function (e) { var im = e.target; if (im && im.tagName === 'IMG') { var c = im.closest('.ybe-chip'); if (c) c.classList.remove('ybe-noimg'); } }, true);
  if (this.form && !this.form.__ybeBound) {
    this.form.__ybeBound = true;
    this.form.addEventListener('submit', function (e) {
      for (var i = 0; i < EDITORS.length; i++) {
        var ed = EDITORS[i]; if (ed.form !== e.currentTarget || !ed.root.isConnected) continue;
        if (!ed.beforeSubmit(e)) { e.preventDefault(); e.stopImmediatePropagation(); return; }
      }
    }, true);
  }
};
EP.beforeSubmit = function (e) {
  if (this.mode === 'wys') { clearTimeout(this.timer); this.timer = 0; var v = this.getBb(); this.ta.value = v; }
  var v2 = this.ta.value;
  if (v2.trim() === '') { this.say(YBS.t('Mesaj boş olamaz.'), true); if (this.mode === 'wys') this.restoreFocus(); else this.ta.focus(); return false; }
  if (cpLen(v2) > this.max) { this.say(YBS.t('Mesaj çok uzun (en çok {n} karakter).', { n: YBS.num(this.max) }), true); return false; }
  return true;
};
EP.submit = function () {
  var f = this.form; if (!f) return;
  if (typeof f.requestSubmit === 'function') f.requestSubmit(); else { var ev = new Event('submit', { cancelable: true, bubbles: true }); if (f.dispatchEvent(ev)) f.submit(); }
};
EP.onKey = function (e) {
  var k = e.key, mod = e.ctrlKey || e.metaKey, lk = k.length === 1 ? k.toLowerCase() : k;
  if (k === 'Escape' && this.pop) { e.preventDefault(); this.closePop(true); return; }
  if (mod && !e.altKey && k === 'Enter') { e.preventDefault(); this.submit(); return; }
  var src = this.mode === 'src';
  if (mod && !e.altKey) {
    if (lk === 'b') { e.preventDefault(); this.cmdInline('b'); return; }
    if (lk === 'i') { e.preventDefault(); this.cmdInline('i'); return; }
    if (lk === 'u') { e.preventDefault(); this.cmdInline('u'); return; }
    if (lk === 'k') { e.preventDefault(); if (src) this.dlgLinkSrc(this.btns.link); else this.dlgLink(this.btns.link); return; }
    if (!src && lk === 'z') { e.preventDefault(); if (e.shiftKey) this.redo(); else this.undo(); return; }
    if (!src && lk === 'y') { e.preventDefault(); this.redo(); return; }
  }
  if (src) return;
  if (k === 'Backspace' && !mod && !e.altKey) { if (this.backspaceAtStart()) e.preventDefault(); return; }
  if (k === 'Tab' && !mod && !e.altKey && !e.shiftKey) {
    var r = this.getRange();
    if (r && closestIn(r.startContainer, '.ybe-code', this.body)) { e.preventDefault(); this.insertText('\t'); }
  }
};

/* ======================================================================= 7. BAŞLATMA */
var selTimer = 0;
doc.addEventListener('selectionchange', function () {
  clearTimeout(selTimer);
  selTimer = setTimeout(function () {
    var sel = global.getSelection(), n = sel && sel.rangeCount ? sel.getRangeAt(0).startContainer : null;
    for (var i = 0; i < EDITORS.length; i++) {
      var ed = EDITORS[i];
      if (!ed.root.isConnected) { EDITORS.splice(i--, 1); continue; }
      if (n && ed.mode === 'wys' && ed.body.contains(n)) {
        ed.lastRange = sel.getRangeAt(0).cloneRange();
        if (ed.pendAt && (ed.pendAt.n !== sel.getRangeAt(0).startContainer || ed.pendAt.o !== sel.getRangeAt(0).startOffset || !sel.isCollapsed)) { ed.pend = {}; ed.pendAt = null; }
        ed.updateStateNow();
      }
    }
  }, 40);
});
doc.addEventListener('mousedown', function (e) {                // dışarı tıklayınca açık menü/pencere kapanır
  for (var i = 0; i < EDITORS.length; i++) {
    var ed = EDITORS[i];
    if (ed.pop && !ed.pop.el.contains(e.target) && !ed.pop.trigger.contains(e.target)) ed.closePop(false);
  }
}, true);
global.addEventListener('pageshow', function () {            // geri/ileri gezintide tarayıcı metin kutusunu geri yüklemiş olabilir: düzenleyici o metinle yenilenir
  for (var i = 0; i < EDITORS.length; i++) {
    var ed = EDITORS[i];
    if (ed.mode === 'wys' && ed.root.isConnected && ed.lastSync != null && ed.ta.value !== ed.lastSync) { ed.loadBb(ed.ta.value); ed.lastSync = ed.ta.value; ed.record(true); }
  }
});
global.addEventListener('resize', function () { for (var i = 0; i < EDITORS.length; i++) if (EDITORS[i].mode === 'src') EDITORS[i].autosize(); });

/** başlatma başarısız olursa düz metin kutusu (BBCode) olduğu gibi geri verilir: yazı yazmak/göndermek hiçbir koşulda engellenmez */
function fallback(root) {
  var ta = $('textarea', root); if (!ta) return;
  var stage = $('.ybe-stage', root);
  if (stage && stage.contains(ta)) root.insertBefore(ta, stage);
  each($$('.ybe-bar,.ybe-stage,.ybe-foot,.ybe-pop', root), function (n) { if (n.parentNode) n.parentNode.removeChild(n); });
  ta.hidden = false; ta.classList.remove('ybe-src'); ta.setAttribute('required', ''); root.classList.remove('ybe-on');
}
function init(scope) {
  scope = scope || doc;
  var list = scope.nodeType === 1 && scope.matches && scope.matches('.ybe') ? [scope] : $$('.ybe', scope);
  list.forEach(function (root) {
    if (root.__ybe || root.classList.contains('ybe-on')) return;
    try { var ed = new Editor(root); if (ed.root) root.__ybe = ed; }
    catch (err) { fallback(root); if (global.console && console.error) console.error('[YBSEditor] başlatılamadı, düz metin kutusu kullanılıyor:', err); }
  });
}
global.YBSEditor = {
  __v: '1.0', init: init, bbToHtml: bbToHtml, htmlToBb: htmlToBb, parseBb: parseBb, roundTrip: roundTrip, ops: { wrapBlock: opWrapBlock, link: opLink },
  get: function (node) { var r = node && node.closest ? node.closest('.ybe') : null; return r ? r.__ybe || null : null; }
};
init(doc);
if (global.MutationObserver) {
  new MutationObserver(function (muts) {
    for (var i = 0; i < muts.length; i++) for (var j = 0; j < muts[i].addedNodes.length; j++) { var n = muts[i].addedNodes[j]; if (n.nodeType === 1 && (n.matches('.ybe') || n.querySelector('.ybe'))) init(n); }
  }).observe(doc.documentElement, { childList: true, subtree: true });
}
})(window);
