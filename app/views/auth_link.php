<?php /** @var array $l @var array $errors @var bool $hasPw */ $prov = oauth_providers()[$l['p']]['title'] ?? $l['p']; ?>
<div class="auth-page"><div class="card auth-card">
  <div class="card-h"><?= __e('{p} hesabını bağla', ['p' => $prov]) ?></div><div class="card-b">
    <?php foreach ($errors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
    <p><?= __h('{email} adresiyle kayıtlı bir hesabımız var. Güvenliğiniz için {p} hesabını bu hesaba bağlamadan önce hesabın parolasını girmeniz gerekiyor.', ['email' => '<b>' . e($l['email']) . '</b>'], ['p' => $prov]) ?></p>
    <?php if ($hasPw): ?>
    <form method="post" action="/auth/baglan/" class="form"><?= csrf_field() ?>
      <label for="pw"><?= __e('Hesabın parolası') ?></label><input id="pw" name="password" type="password" required autofocus autocomplete="current-password">
      <div class="row" style="margin-top:14px"><button class="btn"><?= __e('Bağla ve giriş yap') ?></button><a href="/parola-sifirla/"><?= __e('Parolamı unuttum') ?></a></div>
    </form>
    <?php else: ?>
    <div class="notice info"><?= __h('Bu hesapta parola tanımlı değil. {link} ile e-posta adresinize bir bağlantı gönderip parola belirleyin, sonra giriş yapın.', ['link' => '<a href="/parola-sifirla/">' . __e('“Parolamı unuttum”') . '</a>']) ?></div>
    <?php endif; ?>
    <form method="post" action="/auth/baglan/iptal/" style="margin-top:12px"><?= csrf_field() ?><button class="btn ghost sm"><?= __e('Vazgeç') ?></button></form>
  </div></div></div>
