<?php
declare(strict_types=1);
/**
 * Zengin metin düzenleyicinin (public/assets/editor.js) sunucu parçaları.
 *   POST /onizleme/          BBCode → sunucunun çıktısı (BBCode::render) — düzenleyicideki "Önizleme" düğmesi
 *   GET  /editor/emoji.json  forum ifadeleri (smilies tablosu) — emoji seçici için (düzenleyici bunları sayfaya da gömer)
 * Kural: düzenleyici istemcide yalnızca BBCode üretir; HTML'e asla güvenilmez, her çıktı BBCode::render() ile sunucuda çizilir.
 */

/** Önizleme: giriş şart, CSRF, kullanıcı başına dakikada en çok 60 istek, en çok 100.000 karakter. */
route('POST', '/onizleme/', function () {
    $_SERVER['HTTP_X_OVERLAY'] = '1';                       // csrf_check() başarısız olursa HTML sayfası yerine JSON dönsün
    csrf_check();
    $u = me();
    if (!$u) json_out(['ok' => false, 'msg' => __('Önizleme için giriş yapmalısınız.')], 401);
    if (!rate_limit('onizleme:' . (int)$u['id'], 60, 60)) json_out(['ok' => false, 'msg' => __('Çok sık önizleme istediniz; lütfen birkaç saniye bekleyin.')], 429);
    $msg = $_POST['message'] ?? '';
    if (!is_string($msg)) json_out(['ok' => false, 'msg' => __('Geçersiz istek.')], 400);
    if (mb_strlen($msg) > 100000) json_out(['ok' => false, 'msg' => __('Mesaj önizleme için çok uzun.')], 413);
    // mesaj düzenleniyorsa: yazıya bağlı ekler de görünsün (yalnızca düzenleme yetkisi olan üyeye)
    $att = [];
    $pid = (int)($_POST['post_id'] ?? 0);
    if ($pid > 0 && ($p = one('SELECT * FROM posts WHERE id=?', [$pid])) && edit_allowed($u, $p)) {
        foreach (all('SELECT * FROM attachments WHERE post_id=?', [$pid]) as $a) $att[(int)$a['id']] = $a;
    }
    json_out(['ok' => true, 'html' => BBCode::render($msg, $att)]);
});

/** İfade (smilies) listesi: kod, emoji, başlık. */
route('GET', '/editor/emoji.json', function () {
    $rows = [];
    try { $rows = all('SELECT code, emoji, title FROM smilies ORDER BY id'); } catch (Throwable) {}
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: private, max-age=3600');
    echo json_encode(['ok' => true, 'smilies' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
});
