<?php
/**
 * Hesabınız → Takip ettiklerim / Takipçilerim (iki sekme). Takibi bırakma/takip etme yerinde (POST /hesap/takip-ettiklerim/ID/{takip|birak}/).
 * @var string $tabs sekme çubuğu HTML (#hs-tabs) @var string $list liste kutusu HTML (#hs-ulist) @var string $tab following|followers
 */
?>
<?= $tabs ?>
<section class="hs-card hs-lcard"><?= $list ?></section>
<?php if ($tab === 'following'): ?><p class="hs-hint hs-pad"><?= __e('Gizlilik ayarlarınızdaki «{secenek}» seçeneği bu listeye göre çalışır: yalnızca burada yer alan üyeler o bilgilere erişebilir.', ['secenek' => __('Takip ettiğim kullanıcılar')]) ?></p><?php endif; ?>
