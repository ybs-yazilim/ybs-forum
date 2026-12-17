// YBS Forum — arayüz metinleri (dil paketi). Kaynak dil Türkçe'dir: YBS.t('Türkçe metin', {ad: değer}) → etkin dildeki karşılığı; çeviri yoksa kaynak metin döner.
//   Metin DEĞİŞKEN içeremez (ayıklama aracı yalnız düz metni bulur): YBS.t('{n} dosya seçildi', {n: 3}).
//   Sözlük (window.YBS_L) sunucudan /dil/js/<kod>.js ile gelir; yalnız YBS.t('…') ile geçen metinleri içerir. Türkçe'de sözlük yoktur.
(function () {
  'use strict';
  var Y = window.YBS = window.YBS || {};
  var has = Object.prototype.hasOwnProperty;
  Y.lang = document.documentElement.getAttribute('lang') || 'tr';
  Y.t = function (s, v) {
    var d = window.YBS_L, t = d && has.call(d, s) ? d[s] : s;
    if (v && t.indexOf('{') > -1) t = t.replace(/\{([A-Za-z0-9_]+)\}/g, function (m, k) { return has.call(v, k) ? String(v[k]) : m; });
    return t;
  };
  // sayı biçimi: etkin dilin ayraçlarıyla (tarayıcı yerelleştirmesi kullanılır)
  Y.num = function (n) { try { return new Intl.NumberFormat(Y.lang).format(n); } catch (e) { return String(n); } };
})();
