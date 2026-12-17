<?php /** @var string $msg — pencere (modal) içinde gösterilen kısa hata/bilgi iletisi */ ?>
<h2 class="modal-title"><?= __e('Bilgi') ?></h2>
<div class="mdl-b"><p class="mdl-lead"><?= e($msg) ?></p></div>
<div class="mdl-foot"><button type="button" class="btn ghost" data-modal-close><?= __e('Kapat') ?></button></div>
