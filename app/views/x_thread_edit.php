<?php /** Başlığı düzenle. $t · $prefixes · $back */ ?>
<h2 class="modal-title"><?= __e('Başlığı düzenle') ?></h2>
<form method="post" action="/threads/<?= (int)$t['id'] ?>/duzenle/" class="mdl-form" data-ajax>
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <label class="mdl-lbl" for="te-title"><?= __e('Başlık') ?></label>
    <input type="text" id="te-title" name="title" value="<?= e($t['title']) ?>" required minlength="5" maxlength="150" autocomplete="off">
    <?php if (!empty($prefixes)): ?>
    <label class="mdl-lbl" for="te-prefix"><?= __e('Önek') ?></label>
    <select id="te-prefix" name="prefix_id"><option value="0">—</option><?php foreach ($prefixes as $px): ?><option value="<?= (int)$px['id'] ?>"<?= (int)$t['prefix_id'] === (int)$px['id'] ? ' selected' : '' ?>><?= e($px['title']) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn"><?= __e('Kaydet') ?></button></div>
</form>
