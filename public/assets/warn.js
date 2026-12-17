// YBS Forum — uyarı formu davranışı (app/views/warn.php). Olay delegasyonu: pencereye (modal.js) sonradan eklense de çalışır; bağımlılık yok.
// Tür seçince puan/süre/konuşma metni dolar, kutular ilgili alanları açıp kapatır, +/− düğmeleri sayıyı değiştirir.
// Gönderim ajax.js'e aittir (form[data-ajax]): pencerede mesaj kutusu yerinde yenilenir, tam sayfada ilgili sayfaya gidilir; JavaScript yoksa düz POST çalışır.
(function () {
  'use strict';
  function $(r, s) { return r.querySelector(s); }
  function form(t) { return t && t.closest ? t.closest('form[data-warn]') : null; }
  function fld(f, n) { return f.elements[n] || null; }
  function steps(box) { return box ? box.querySelectorAll('.wf-step') : []; }

  function syncPoints(f) {
    var on = fld(f, 'points_enable').checked, i = fld(f, 'points'); i.disabled = !on;
    Array.prototype.forEach.call(steps(i.parentNode), function (b) { b.disabled = !on; });
  }
  function syncExpiry(f) {
    var on = fld(f, 'expiry_enable').checked, i = fld(f, 'expiry_value'), s = fld(f, 'expiry_unit'); i.disabled = !on; s.disabled = !on;
    Array.prototype.forEach.call(steps(i.parentNode), function (b) { b.disabled = !on; });
  }
  function syncConv(f, focus) {
    var on = fld(f, 'start_conversation').checked, box = $(f, '[data-wf-conv]'); if (!box) return;
    box.hidden = !on;
    ['conversation_title', 'conversation_message', 'open_invite', 'conversation_locked'].forEach(function (n) { var e = fld(f, n); if (e) e.disabled = !on; });
    if (on) {
      var t = fld(f, 'conversation_title');
      if (!t.value) { var r = f.querySelector('input[name=warning_definition_id]:checked'); t.value = r && r.value !== '0' ? r.dataset.title : fld(f, 'custom_title').value; }
      if (focus) t.focus();
    }
  }
  function syncAction(f, focus) {
    var r = f.querySelector('input[name=content_action]:checked'), v = r ? r.value : '';
    [['delete_reason', 'delete'], ['public_warning', 'public']].forEach(function (p) {
      var e = fld(f, p[0]); if (!e) return; e.disabled = v !== p[1]; if (focus && v === p[1]) e.focus();
    });
  }
  function splitDays(d) {
    var u = [[365, 'years'], [30, 'months'], [7, 'weeks']];
    for (var i = 0; i < u.length; i++) if (d % u[i][0] === 0) return [d / u[i][0], u[i][1]];
    return [d, 'days'];
  }
  function onType(f, r) {
    var custom = fld(f, 'custom_title'), isCustom = r.value === '0';
    custom.disabled = !isCustom; if (!isCustom) custom.value = ''; else custom.focus();
    if (isCustom) return;
    fld(f, 'points_enable').checked = true; syncPoints(f); fld(f, 'points').value = r.dataset.points || '1';
    var days = parseInt(r.dataset.days || '0', 10), ee = fld(f, 'expiry_enable');
    if (days > 0) { var s = splitDays(days); ee.checked = true; syncExpiry(f); fld(f, 'expiry_value').value = s[0]; fld(f, 'expiry_unit').value = s[1]; }
    else { ee.checked = false; syncExpiry(f); }
    var ct = fld(f, 'conversation_title'), cm = fld(f, 'conversation_message'), msg = r.dataset.msg || '';
    ct.value = r.dataset.title || ''; cm.value = msg;
    if (msg.trim() !== '') { fld(f, 'start_conversation').checked = true; syncConv(f, false); }
  }

  document.addEventListener('change', function (e) {
    var t = e.target, f = form(t); if (!f) return;
    switch (t.name) {
      case 'warning_definition_id': onType(f, t); break;
      case 'points_enable': syncPoints(f); break;
      case 'expiry_enable': syncExpiry(f); break;
      case 'start_conversation': syncConv(f, true); break;
      case 'content_action': syncAction(f, true); break;
    }
  });
  document.addEventListener('input', function (e) {                       // özel başlık yazılırken konuşma başlığı (elle değiştirilmediyse) onu izler
    var t = e.target, f = form(t); if (!f) return;
    if (t.name === 'custom_title') { var ct = fld(f, 'conversation_title'); if (ct && !ct.dataset.touched) ct.value = t.value; }
    else if (t.name === 'conversation_title') t.dataset.touched = '1';
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.wf-step'); if (!b || b.disabled) return;
    var i = b.parentNode.querySelector('input'); if (!i) return; e.preventDefault();
    var min = i.min !== '' ? +i.min : 0, max = i.max !== '' ? +i.max : 9999, v = parseInt(i.value || '0', 10) || 0;
    i.value = Math.max(min, Math.min(max, v + (b.dataset.dir === 'up' ? 1 : -1))); i.dispatchEvent(new Event('input', { bubbles: true }));
  });
})();
