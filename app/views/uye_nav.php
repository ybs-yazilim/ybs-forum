<?php /** Üyeler dizini — sol menü kartı (XenForo «Kullanıcılar»). $cur: '' (genel bakış) | UYE_DIR anahtarı | 'liste' */
$nav = ['' => [__('Genel bakış'), '/uyeler/']];
foreach (UYE_DIR as $k => [$l]) $nav[$k] = [__($l), uye_dir_url($k)];
$nav['liste'] = [__('Kayıtlı üyeler'), uye_dir_url('liste')];
?>
<nav class="uy-nav" aria-label="<?= __e('Üyeler dizini') ?>">
  <h2><?= __e('Kullanıcılar') ?></h2>
  <ul><?php foreach ($nav as $k => [$l, $href]): $on = (string)$k === (string)$cur; ?><li><a href="<?= e($href) ?>"<?= $on ? ' class="on" aria-current="page"' : '' ?>><?= e($l) ?></a></li><?php endforeach; ?></ul>
</nav>
