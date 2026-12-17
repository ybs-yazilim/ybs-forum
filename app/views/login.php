<?php /** @var string $git @var string $login @var array $errors @var array $notes @var bool $overlay @var string $captcha_html */ ?>
<div class="<?= $overlay ? '' : 'auth-page' ?>"><div class="card auth-card" data-auth-mode="login">
  <div class="card-h"><?= __e('Giriş yap') ?></div><div class="card-b">
    <?php foreach ($notes as [$nt, $nm]): ?><div class="flash <?= e($nt) ?>"><?= e($nm) ?></div><?php endforeach; ?>
    <?php if (!empty($why) && ($wt = auth_why_text((string)$why)) !== ''): ?><div class="flash info"><?= e($wt) ?></div><?php endif; ?>
    <?php foreach ($errors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
    <?= auth_social_html($git) ?>
    <form method="post" action="/giris/" class="form" data-auth-form><?= csrf_field() ?><input type="hidden" name="git" value="<?= e($git) ?>">
      <label for="login"><?= __e('Kullanıcı adı veya e-posta') ?></label><input id="login" name="login" type="text" value="<?= e($login) ?>" required autofocus autocomplete="username">
      <label for="pw"><?= __e('Parola') ?></label><input id="pw" name="password" type="password" required autocomplete="current-password">
      <?= $captcha_html ?>
      <?php if (setting('honeypot', '1') === '1'): ?><div style="position:absolute;left:-9999px" aria-hidden="true"><input name="website_url" type="text" tabindex="-1" autocomplete="off"></div><?php endif; ?>
      <label class="chk-row"><input type="checkbox" name="remember" value="1" checked> <?= __e('Beni hatırla') ?></label>
      <div class="row" style="margin-top:12px"><button class="btn"><?= __e('Giriş') ?></button><a href="/parola-sifirla/"><?= __e('Parolamı unuttum') ?></a></div>
    </form>
    <?php if (setting('registration_open', '1') === '1'): ?><p class="hint" style="margin-top:14px"><?= __h('Hesabınız yok mu? {kayit}.', ['kayit' => '<a href="/kayit/?git=' . e(rawurlencode($git)) . (!empty($why) ? '&amp;why=' . e((string)$why) : '') . '" data-auth>' . __e('Kayıt olun') . '</a>']) ?></p><?php endif; ?>
  </div></div></div>
