<?php
/**
 * Hesabınız → Kişisel detaylar (XenForo'daki sıra: kullanıcı adı, e-posta, e-posta seçenekleri, avatar, özel başlık, doğum tarihi, konum …). Kayıt: POST /hesap/ (routes_x_hesap.php), yerinde (data-ajax).
 * Avatar yükleme/kaldırma ayrı formlardır (aşağıda, form="…" ile bağlanır; iç içe form olmaz).
 * @var array $u @var array $uvals @var array $missing @var bool $canTitle
 */
$uid = (int)$u['id']; $bd = hs_flag($uid, 'show_birthday');
?>
<form method="post" action="/hesap/" class="hs-card hs-form" data-ajax>
  <?= csrf_field() ?>
  <?php if ($missing): ?><div class="hs-warn" role="alert"><?= __e('Profilinizde doldurmanız gereken alanlar var:') ?> <b><?= e(implode(', ', $missing)) ?></b></div><?php endif; ?>
  <?= hs_row(__e('Kullanıcı adı:'), hs_username_block($u)) ?>
  <?= hs_row(__e('E-posta:'), hs_email_block($u)) ?>
  <?= hs_row(__e('E-posta seçenekleri:'), hs_mail_news_block($u)) ?>
  <?= hs_row(__e('Avatar:'), hs_avatar_block($u)) ?>
  <?php if ($canTitle): ?>
  <?= hs_row(__e('Özel başlık:'), '<input class="hs-in" id="hs-title" name="title" value="' . e($u['title']) . '" maxlength="100" autocomplete="off"><div class="hs-hint">' . __e('Belirtilirse, mesajlarınızda adınızın altında görünür. Boş bırakırsanız rütbe ünvanınız kullanılır.') . '</div>', ['for' => 'hs-title']) ?>
  <?php endif; ?>
  <?= hs_row(__e('Doğum tarihi:'), hs_dob_block($u)) ?>
  <?= hs_row('', hs_check('show_birthday', __e('Doğum gününü ve ayını göster'), $bd, ['toggles' => 'hs-sub-bd',
        'sub' => hs_check('show_birth_year', __e('Doğum yılını göster'), $bd && hs_flag($uid, 'show_birth_year'), ['disabled' => !$bd, 'hint' => __e('Seçim yapılır ise, diğer kullanıcıların yaşınızı görmesini sağlarsınız.')])])) ?>
  <?= hs_row(__e('Konum:'), '<input class="hs-in" id="hs-loc" name="location" value="' . e($u['location']) . '" maxlength="100" autocomplete="off">', ['for' => 'hs-loc']) ?>
  <?= hs_row(__e('Web sitesi:'), '<input class="hs-in" id="hs-web" name="website" type="url" value="' . e($u['website']) . '" maxlength="200" placeholder="https://" autocomplete="url">', ['for' => 'hs-web']) ?>
  <?= hs_row(__e('Hakkında:'), '<textarea class="hs-in" id="hs-about" name="about" maxlength="1000" rows="5">' . e($u['about']) . '</textarea>', ['for' => 'hs-about']) ?>
  <?php foreach (user_fields() as $uf) if ((int)$uf['editable']) echo hs_field_row($uf, $uvals[(int)$uf['id']] ?? ''); ?>
  <div class="hs-foot"><button type="submit" class="btn hs-save"><svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zm-5 16a3 3 0 1 1 0-6 3 3 0 0 1 0 6zm3-10H6V5h9v4z"/></svg> <?= __e('Kaydet') ?></button></div>
</form>
<form id="hs-avatar-form" method="post" action="/hesap/avatar/" enctype="multipart/form-data" data-ajax hidden><?= csrf_field() ?></form>
<form id="hs-avatar-del" method="post" action="/hesap/avatar/sil/" data-ajax data-confirm="<?= __e('Profil fotoğrafınız kaldırılsın mı?') ?>" hidden><?= csrf_field() ?></form>
