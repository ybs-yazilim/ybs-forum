<?php
/**
 * Konuşma başlat (XenForo düzeni): alıcılar, başlık, editör, dosya alanı, «başkalarını davet etmeye izin ver» / «konuşmayı kilitle».
 * @var string $to @var string $subject @var string $message
 */
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/mesajlar/"><?= __e('Özel konuşmalar') ?></a></div>
<h1 class="page"><?= __e('Konuşma başlat') ?></h1>
<form method="post" enctype="multipart/form-data" class="block pm-new"><?= csrf_field() ?>
  <div class="pm-new-row"><label for="to"><?= __e('Alıcı(lar)') ?></label>
    <input id="to" name="to" type="text" value="<?= e($to) ?>" required autocomplete="off" placeholder="<?= __e('Üye adı') ?>" data-member-ac>
    <div class="hint"><?= __e('Birden fazla üyeye yazacaksanız adları virgülle ayırın (en fazla 10 kişi).') ?></div></div>
  <div class="pm-new-row"><label for="sb"><?= __e('Başlık') ?></label><input id="sb" name="subject" type="text" value="<?= e($subject) ?>" required maxlength="150" placeholder="<?= __e('Başlık…') ?>"></div>
  <div class="pm-new-row"><label><?= __e('Mesaj') ?></label><?php require __DIR__ . '/_editor.php'; ?></div>
  <?php if (can('upload') || is_mod()): ?><div class="pm-new-row"><?php require __DIR__ . '/_dropzone.php'; ?></div><?php endif; ?>
  <div class="pm-new-row pm-checks">
    <label class="wf-opt"><input type="checkbox" name="open_invite" value="1"<?= post('open_invite') === '1' ? ' checked' : '' ?>><span><?= __e('Konuşmadaki herkesin başkalarını davet etmesine izin ver') ?></span></label>
    <label class="wf-opt"><input type="checkbox" name="conversation_locked" value="1"<?= post('conversation_locked') === '1' ? ' checked' : '' ?>><span><?= __e('Konuşmayı kilitle (artık yanıt verilemez)') ?></span></label>
  </div>
  <div class="pm-reply-foot"><button type="submit" class="btn pm-send"><?= __e('Konuşma başlat') ?></button></div>
</form>
