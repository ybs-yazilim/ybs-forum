<?php /** @var array $v @var array $errors @var array $notes @var string $git @var bool $overlay @var string $captcha_html */ ?>
<div class="<?= $overlay ? '' : 'auth-page' ?>"><div class="card auth-card" data-auth-mode="register">
  <div class="card-h"><?= __e('Kayıt ol') ?></div><div class="card-b">
    <?php foreach ($notes as [$nt, $nm]): ?><div class="flash <?= e($nt) ?>"><?= e($nm) ?></div><?php endforeach; ?>
    <?php if (!empty($closed)): ?>
      <div class="flash err"><?= __e('Kayıtlar şu an kapalı.') ?></div>
      <p class="hint"><?= __h('Hesabınız varsa {giris}.', ['giris' => '<a href="/giris/?git=' . e(rawurlencode($git)) . '" data-auth>' . __e('giriş yapın') . '</a>']) ?></p>
    <?php else: ?>
    <?php if (!empty($why) && ($wt = auth_why_text((string)$why)) !== ''): ?><div class="flash info"><?= e($wt) ?></div><?php endif; ?>
    <?php foreach ($errors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
    <?php if (setting('social_signup', '1') === '1') echo auth_social_html($git); ?>
    <form method="post" action="/kayit/" class="form" data-auth-form><?= csrf_field() ?><input type="hidden" name="git" value="<?= e($git) ?>"><?= form_stamp_field() ?>
      <label for="un"><?= __e('Kullanıcı adı') ?></label><input id="un" name="username" type="text" value="<?= e($v['username'] ?? '') ?>" required minlength="<?= max(2, (int)setting('username_min', '5')) ?>" maxlength="<?= min(60, (int)setting('username_max', '25')) ?>" autocomplete="username"><div class="hint"><?= __e('{a}-{b} karakter.', ['a' => max(2, (int)setting('username_min', '5')), 'b' => min(60, (int)setting('username_max', '25'))]) ?></div>
      <label for="em"><?= __e('E-posta') ?></label><input id="em" name="email" type="email" value="<?= e($v['email'] ?? '') ?>" required autocomplete="email">
      <label for="pw"><?= __e('Parola') ?></label><input id="pw" name="password" type="password" required minlength="<?= max(6, (int)setting('password_min', '8')) ?>" autocomplete="new-password"><div class="hint"><?= __e('En az {n} karakter.', ['n' => max(6, (int)setting('password_min', '8'))]) ?></div>
      <?php if (setting('require_dob', '0') === '1'): $mn = [__('Ocak'), __('Şubat'), __('Mart'), __('Nisan'), __('Mayıs'), __('Haziran'), __('Temmuz'), __('Ağustos'), __('Eylül'), __('Ekim'), __('Kasım'), __('Aralık')]; $cy = (int)date('Y'); ?>
      <label><?= __e('Doğum tarihi') ?> <span style="color:var(--err)">*</span></label>
      <div class="row" style="gap:8px;flex-wrap:nowrap">
        <select name="dob_d" required style="max-width:96px"><option value=""><?= __e('Gün') ?></option><?php for ($i = 1; $i <= 31; $i++): ?><option value="<?= $i ?>"<?= (int)($v['dob_d'] ?? 0) === $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select>
        <select name="dob_m" required style="max-width:130px"><option value=""><?= __e('Ay') ?></option><?php foreach ($mn as $i => $nm): ?><option value="<?= $i + 1 ?>"<?= (int)($v['dob_m'] ?? 0) === $i + 1 ? ' selected' : '' ?>><?= e($nm) ?></option><?php endforeach; ?></select>
        <select name="dob_y" required style="max-width:110px"><option value=""><?= __e('Yıl') ?></option><?php for ($i = $cy; $i >= $cy - 100; $i--): ?><option value="<?= $i ?>"<?= (int)($v['dob_y'] ?? 0) === $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select>
      </div><div class="hint"><?= __e('En az {n} yaşında olmalısınız. Doğum tarihiniz profilinizde gösterilmez.', ['n' => max(0, (int)setting('min_age', '13'))]) ?></div>
      <?php endif; ?>
      <?php foreach (user_fields(true) as $uf) echo field_input_html($uf, $v['uf'][$uf['id']] ?? ''); ?>
      <?= $captcha_html ?>
      <?php if (setting('honeypot', '1') === '1'): ?><div style="position:absolute;left:-9999px" aria-hidden="true"><input name="website_url" type="text" tabindex="-1" autocomplete="off"></div><?php endif; ?>
      <label class="chk-row" style="margin-top:14px"><input type="checkbox" name="mail_news" value="1"<?= !empty($v['mail_news']) ? ' checked' : '' ?>> <?= __e('Bülten ve duyuru e-postaları almak istiyorum') ?></label>
      <div class="hint"><?= __e('İsteğe bağlıdır; istediğiniz zaman Hesap → Tercihler sayfasından kapatabilirsiniz.') ?></div>
      <div class="row" style="margin-top:16px"><button class="btn"><?= __e('Hesap oluştur') ?></button></div>
      <p class="hint"><?= __h('Kayıt olarak forum {kurallar} kabul etmiş olursunuz.', ['kurallar' => '<a href="/yardim/' . e(setting('terms_slug', 'kullanim-kosullari')) . '/">' . __e('kurallarını') . '</a>']) ?></p>
    </form>
    <p class="hint" style="margin-top:6px"><?= __h('Zaten üye misiniz? {giris}.', ['giris' => '<a href="/giris/?git=' . e(rawurlencode($git)) . (!empty($why) ? '&amp;why=' . e((string)$why) : '') . '" data-auth>' . __e('Giriş yapın') . '</a>']) ?></p>
    <?php endif; ?>
  </div></div></div>
