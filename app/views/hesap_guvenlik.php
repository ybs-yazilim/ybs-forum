<?php
/**
 * Hesabınız → Şifre ve güvenlik: parola değiştirme, e-posta değiştirme (ikisi de yerinde), bağlı hesaplar bağlantısı. İşlemler: routes_account.php.
 * @var array $u @var int $pwMin @var int $links bağlı sosyal hesap sayısı @var bool $oauth sosyal giriş yöntemi etkin mi
 */
?>
<form method="post" action="/hesap/parola/" class="hs-card hs-form" data-ajax data-done="hs-reset">
  <?= csrf_field() ?>
  <h2 class="hs-h"><?= __e('Parolayı değiştir') ?></h2>
  <?= hs_row(__e('Şimdiki parola:'), '<input class="hs-in" type="password" id="hs-p0" name="current" required autocomplete="current-password">', ['for' => 'hs-p0']) ?>
  <?= hs_row(__e('Yeni parola:'), '<input class="hs-in" type="password" id="hs-p1" name="password" required minlength="' . $pwMin . '" autocomplete="new-password"><div class="hs-hint">' . __e('En az {n} karakter. Değişince diğer cihazlardaki oturumlarınız kapanır.', ['n' => $pwMin]) . '</div>', ['for' => 'hs-p1']) ?>
  <?= hs_row(__e('Yeni parola (tekrar):'), '<input class="hs-in" type="password" id="hs-p2" name="password2" required autocomplete="new-password">', ['for' => 'hs-p2']) ?>
  <div class="hs-foot"><button type="submit" class="btn"><?= __e('Parolayı değiştir') ?></button></div>
</form>

<form method="post" action="/hesap/eposta/" class="hs-card hs-form" data-ajax data-done="hs-reset">
  <?= csrf_field() ?><input type="hidden" name="plain" value="1">
  <h2 class="hs-h"><?= __e('E-posta adresi') ?></h2>
  <?= hs_row(__e('Şu anki adres:'), hs_email_block($u, false)) ?>
  <?= hs_row(__e('Yeni e-posta:'), '<input class="hs-in" type="email" id="hs-e1" name="email" required autocomplete="email" maxlength="190">', ['for' => 'hs-e1']) ?>
  <?= hs_row(__e('Parolanız:'), '<input class="hs-in" type="password" id="hs-e2" name="current" required autocomplete="current-password"><div class="hs-hint">' . __e('Güvenlik için parolanızı yeniden girin.') . '</div>', ['for' => 'hs-e2']) ?>
  <div class="hs-foot"><button type="submit" class="btn"><?= __e('Adresi değiştir') ?></button></div>
</form>

<?php if ($oauth || $links): ?>
<section class="hs-card">
  <h2 class="hs-h"><?= __e('Bağlı hesaplar') ?></h2>
  <?= hs_row('Google / Facebook:', '<div>' . ($links ? __h('Hesabınıza {n} sosyal hesap bağlı.', ['n' => '<b>' . (int)$links . '</b>']) : __e('Henüz bağlı bir sosyal hesabınız yok.')) . '</div><div class="hs-hint">' . __e('Bağladığınız hesapla tek tıkla giriş yapabilirsiniz; parolanız geçerli kalır.') . '</div>'
      . '<p class="hs-p"><a class="btn sm ghost" href="/hesap/bagli-hesaplar/">' . __e('Bağlı hesapları yönet') . '</a></p>') ?>
</section>
<?php endif; ?>
