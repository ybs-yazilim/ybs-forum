<?php
/**
 * Zengin metin düzenleyici (public/assets/editor.js + editor.css). Bu parça yalnızca <textarea name="message"> ve gerekli verileri üretir;
 * JavaScript onu yerinde bir WYSIWYG düzenleyiciye çevirir, forma yine düz BBCode (message alanı) gider.
 * JavaScript kapalıysa ya da yüklenemezse düz metin kutusu (BBCode) olarak çalışmaya devam eder.
 * @var string|null $message  ön dolum (alıntı / düzenleme)
 */
$ybeMsg = (string)($message ?? '');
$ybeEmoji = [];
try { $ybeEmoji = all('SELECT code, emoji, title FROM smilies ORDER BY id'); } catch (Throwable) {}
?>
<div class="ybe" data-ybe data-max="60000"<?= $ybeMsg !== '' ? ' data-focus="end"' : '' ?> data-emoji="<?= e(json_encode($ybeEmoji, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]') ?>">
  <textarea name="message" id="message" required placeholder="<?= __e('Bir şeyler yazın') ?>" rows="9"><?= e($ybeMsg) ?></textarea>
  <div class="hint ybe-hint"><?= __e('Biçimlendirme için araç çubuğunu kullanın; BBCode yazmak isterseniz «Kaynak» düğmesine basın. Ctrl+Enter ile gönderebilirsiniz.') ?></div>
</div>
