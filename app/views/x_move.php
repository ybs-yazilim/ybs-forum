<?php /** Konuyu taşı. $t · $options (HTML <option> listesi) · $owner (bildirilecek konu sahibi | null) · $back */ ?>
<h2 class="modal-title"><?= __e('Konuyu taşı') ?></h2>
<form method="post" action="/threads/<?= (int)$t['id'] ?>/tasi/" class="mdl-form" data-ajax>
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <p class="mdl-lead"><b><?= e($t['title']) ?></b></p>
    <label class="mdl-lbl" for="mv-node"><?= __e('Hedef forum') ?></label>
    <select id="mv-node" name="node_id"><?= $options ?></select>
    <?php if ($owner): ?>
    <label class="mdl-opt" style="margin-top:14px"><input type="checkbox" name="notify" value="1"> <span><?= __e('Konu sahibine bildir') ?></span></label>
    <p class="mdl-hint"><?= __e('Konuyu açan üyeye site içi bildirim (ve e-posta tercihi açıksa e-posta) gönderilir.') ?></p>
    <?php endif; ?>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn"><?= __e('Taşı') ?></button></div>
</form>
