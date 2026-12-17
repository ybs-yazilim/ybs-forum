<?php /** Kullanıcıyı yasakla. $m (id, username, is_banned) · $why (yasaklanamıyorsa neden) · $back */ ?>
<h2 class="modal-title"><?= __e('Kullanıcıyı yasakla') ?></h2>
<?php if ($why !== ''): ?>
<div class="mdl-b"><p class="mdl-lead"><?= e($why) ?></p></div><div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Kapat') ?></a></div>
<?php else: ?>
<form method="post" action="/members/<?= (int)$m['id'] ?>/yasakla/" class="mdl-form" data-ajax>
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <p class="mdl-lead"><?= __h('{u} yasaklanacak: giriş yapamaz ve yeni mesaj yazamaz.', ['u' => '<b>' . e($m['username']) . '</b>']) ?><?= $m['is_banned'] ? ' <span class="hint">' . __e('(Üye zaten yasaklı; süre/gerekçe yenilenir.)') . '</span>' : '' ?></p>
    <label class="mdl-lbl" for="bn-reason"><?= __e('Gerekçe') ?> <span class="hint"><?= __e('(üyeye gösterilmez)') ?></span></label><input type="text" id="bn-reason" name="reason" maxlength="250" autocomplete="off">
    <label class="mdl-lbl" for="bn-days"><?= __e('Süre (gün)') ?> <span class="hint"><?= __e('0 = süresiz') ?></span></label><input type="number" id="bn-days" name="days" min="0" max="3650" value="0" style="max-width:140px">
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn danger"><?= __e('Yasakla') ?></button></div>
</form>
<?php endif; ?>
