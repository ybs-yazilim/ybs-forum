<?php
/**
 * Hesabınız → Yok sayılanlar: ada göre ekle (üye adı otomatik tamamlama: data-member-ac → uye.js) + listeden yerinde kaldır. Tablo: ignores.
 * @var string $list liste kutusu HTML (#hs-ignlist)
 */
?>
<form method="post" action="/hesap/yok-sayilanlar/" class="hs-card hs-form" data-ajax data-done="hs-reset">
  <?= csrf_field() ?>
  <?= hs_row(__e('Üye ekle:'), '<div class="hs-addrow"><input class="hs-in" id="hs-ign" name="username" type="text" maxlength="400" autocomplete="off" placeholder="' . __e('Üye adı (birden fazla ise virgülle ayırın)') . '" data-member-ac required><button type="submit" class="btn">' . __e('Yok say') . '</button></div>'
      . '<div class="hs-hint">' . __e('Yok saydığınız üyelerden yanıt, alıntı, tepki, takip ve profil mesajı bildirimi almazsınız. Yönetici ve moderatörler yok sayılamaz.') . '</div>', ['for' => 'hs-ign']) ?>
</form>
<section class="hs-card hs-lcard"><h2 class="hs-h"><?= __e('Yok saydığınız üyeler') ?></h2><?= $list ?></section>
