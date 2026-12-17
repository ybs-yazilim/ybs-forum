<?php
/**
 * Hesabınız → Gizlilik: çevrimiçi durumu / etkinlik / doğum günü kutuları, e-posta kutusu, beş gizlilik seçimi (lib/privacy.php) — yerinde kaydedilir (POST /hesap/gizlilik/).
 * Altta KVKK/GDPR bölümleri: verilerimi indir (POST /hesap/veri-indir/) ve hesabımı kapat (POST /hesap/kapat/) — routes_account.php.
 * @var array $u
 */
$uid = (int)$u['id']; $on = hs_flag($uid, 'show_online_status'); $bd = hs_flag($uid, 'show_birthday');
?>
<form method="post" action="/hesap/gizlilik/" class="hs-card hs-form" data-ajax>
  <?= csrf_field() ?>
  <?= hs_row(__e('Gizlilik seçenekleri:'),
        hs_check('show_online_status', __e('Çevrimiçi durumumu göster'), $on, ['hint' => __e('Seçim yapılır ise, başkalarının çevrimiçi olup olmadığınızı görmesini sağlarsınız.'), 'toggles' => 'hs-sub-on',
            'sub' => hs_check('show_current_activity', __e('Mevcut etkinliğimi göster'), $on && hs_flag($uid, 'show_current_activity'), ['disabled' => !$on, 'hint' => __e('Seçim yapılır ise, başkalarının hangi sayfayı görüntülediğinizi görmesini sağlarsınız.')])])
      . hs_check('show_birthday', __e('Doğum gününü ve ayını göster'), $bd, ['toggles' => 'hs-sub-bd',
            'sub' => hs_check('show_birth_year', __e('Doğum yılını göster'), $bd && hs_flag($uid, 'show_birth_year'), ['disabled' => !$bd, 'hint' => __e('Seçim yapılır ise, diğer kullanıcıların yaşınızı görmesini sağlarsınız.')])])) ?>
  <?= hs_row(__e('E-posta seçenekleri:'), hs_mail_news_block($u)) ?>
  <div class="hs-h"><?= __e('Gizlilik tercihleriniz') ?></div>
  <?php foreach (PRIVACY_KEYS as $k => [$label]): ?>
  <?= hs_row(__e($label), hs_select($k, privacy_levels(), privacy_value($uid, $k), ['id' => 'hs-' . $k]), ['for' => 'hs-' . $k]) ?>
  <?php endforeach; ?>
  <div class="hs-foot"><button type="submit" class="btn hs-save"><svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zm-5 16a3 3 0 1 1 0-6 3 3 0 0 1 0 6zm3-10H6V5h9v4z"/></svg> <?= __e('Kaydet') ?></button></div>
</form>

<section class="hs-card">
  <h2 class="hs-h"><?= __e('Verilerimi indir') ?></h2>
  <div class="hs-body"><p><?= __e('Hesabınıza ait profil bilgilerinizi ve yazdığınız mesajları JSON dosyası olarak indirebilirsiniz (KVKK/GDPR veri taşınabilirliği).') ?></p>
    <form method="post" action="/hesap/veri-indir/"><?= csrf_field() ?><button class="btn"><?= __e('Verilerimi indir') ?></button></form></div>
</section>

<?php if ($u['is_admin'] || $u['is_mod']): ?>
<section class="hs-card">
  <h2 class="hs-h"><?= __e('Hesabı kapat') ?></h2>
  <div class="hs-body"><p class="hs-hint"><?= __e('Yönetici ve moderatör hesapları buradan kapatılamaz.') ?></p></div>
</section>
<?php else: ?>
<section class="hs-card">
  <h2 class="hs-h"><?= __e('Hesabımı kapat') ?></h2>
  <form method="post" action="/hesap/kapat/" class="hs-form" data-confirm="<?= __e('Hesabınız kalıcı olarak kapatılacak. Emin misiniz?') ?>">
    <?= csrf_field() ?>
    <div class="hs-body"><p><?= __e('Hesabınızı kapattığınızda giriş yapamazsınız; e-posta adresiniz, profil bilgileriniz ve fotoğrafınız silinir. Daha önce yazdığınız mesajlar tartışmaların bütünlüğü için forumda kalır.') ?></p></div>
    <?= hs_row(__e('Parolanız:'), '<input class="hs-in" type="password" id="hs-cp" name="current" required autocomplete="current-password">', ['for' => 'hs-cp']) ?>
    <?= hs_row('', '<div class="hs-opt"><label class="hs-chk" for="hs-conf"><input type="checkbox" id="hs-conf" name="onay" value="1" required><span>' . __e('Hesabımı kapatmak istediğimi onaylıyorum.') . '</span></label></div>') ?>
    <div class="hs-foot"><button type="submit" class="btn danger"><?= __e('Hesabı kapat') ?></button></div>
  </form>
</section>
<?php endif; ?>
