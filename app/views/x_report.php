<?php /** Mesajı bildir (pencere). $p (konu başlığı title ile) · $cats · $back */ ?>
<h2 class="modal-title"><?= __e('Mesajı bildir') ?></h2>
<form method="post" action="/posts/<?= (int)$p['id'] ?>/bildir/" class="mdl-form" data-ajax>
  <?= csrf_field() ?>
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <div class="mdl-quote"><b><?= e($p['title']) ?></b> — <?= e($p['username']) ?><div class="hint"><?= e(BBCode::plain((string)$p['message'], 220)) ?></div></div>
    <label class="mdl-lbl" for="rp-cat"><?= __e('Neden bildiriyorsunuz?') ?></label>
    <select id="rp-cat" name="category"><option value=""><?= __e('Kategori seçin (isteğe bağlı)…') ?></option><?php foreach ($cats as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
    <label class="mdl-lbl" for="rp-reason"><?= __e('Ayrıntı') ?></label>
    <textarea id="rp-reason" name="reason" rows="4" maxlength="1000" placeholder="<?= __e('Sorunu kısaca anlatın…') ?>" style="min-height:96px"></textarea>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn danger"><?= __e('Bildir') ?></button></div>
</form>
