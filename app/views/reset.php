<?php /** @var bool $sent */ ?>
<div class="card" style="max-width:460px;margin:30px auto"><div class="card-h"><?= __e('Parolamı unuttum') ?></div><div class="card-b">
<?php if ($sent): ?><div class="flash ok"><?= __e('E-posta adresiniz kayıtlıysa parola sıfırlama bağlantısı gönderildi. Gelen kutunuzu kontrol edin.') ?></div>
<?php else: ?>
  <form method="post" class="form"><?= csrf_field() ?>
    <label for="e"><?= __e('Kayıtlı e-posta adresi') ?></label><input id="e" name="email" type="email" required autofocus>
    <?= captcha_widget('reset') ?>
    <div style="margin-top:14px"><button class="btn"><?= __e('Bağlantı gönder') ?></button></div></form>
<?php endif; ?>
</div></div>
