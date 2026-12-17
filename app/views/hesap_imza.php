<?php
/**
 * Hesabınız → İmza: ortak zengin metin düzenleyici (_editor.php; alan adı `message` kalmak zorunda, sunucu bunu users.signature'a yazar). Kayıt: POST /hesap/imza/, yerinde.
 * Not: düzenleyici boş gönderimi reddeder; imzayı silmek için ayrı «İmzayı temizle» düğmesi (form="hs-sig-clear") vardır.
 * @var array $u @var int $max en çok karakter (Yönetim → Ayarlar → İmza en çok karakter)
 */
$message = (string)$u['signature'];
ob_start(); require __DIR__ . '/_editor.php'; $editor = (string)ob_get_clean();
$editor = preg_replace('~data-max="\d+"~', 'data-max="' . max(1, $max) . '"', $editor, 1);                       // düzenleyicinin istemci sınırı = imza sınırı
$editor = preg_replace('~(<textarea\b[^>]*?)\s+required\b~', '$1', (string)$editor, 1);                              // boş imza (silme) de gönderilebilsin
?>
<?php if ($max < 1): ?>
<section class="hs-card"><div class="hs-body"><p><?= __e('İmza özelliği şu an yönetim tarafından kapatılmış.') ?></p></div></section>
<?php else: ?>
<form method="post" action="/hesap/imza/" class="hs-card hs-form hs-vis" data-ajax novalidate>
  <?= csrf_field() ?>
  <?= hs_row(__e('İmza:'), '<div class="hs-ed">' . $editor . '</div><div class="hs-hint">' . __h('İmzanız her mesajınızın altında görünür. En çok {n} karakter (biçimlendirme kodları da sayılır).', ['n' => '<b>' . $max . '</b>']) . '</div>') ?>
  <?= hs_row(__e('Önizleme:'), hs_sig_preview((string)$u['signature'])) ?>
  <div class="hs-foot"><button type="submit" class="btn hs-save"><svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zm-5 16a3 3 0 1 1 0-6 3 3 0 0 1 0 6zm3-10H6V5h9v4z"/></svg> <?= __e('Kaydet') ?></button>
    <button type="submit" class="btn ghost" form="hs-sig-clear"><?= __e('İmzayı temizle') ?></button></div>
</form>
<form id="hs-sig-clear" method="post" action="/hesap/imza/" data-ajax data-confirm="<?= __e('İmzanız silinsin mi?') ?>" data-done="hs-sig-cleared" hidden><?= csrf_field() ?><input type="hidden" name="message" value=""><input type="hidden" name="clear" value="1"></form>
<?php endif; ?>
