<?php
/**
 * Hesabınız — ortak yerleşim: ekmek kırıntısı, sayfa başlığı, SOL MENÜ (XenForo'daki gibi) ve içerik. Sayfa içerikleri app/views/hesap_*.php, işlevler app/routes_x_hesap.php.
 * @var string $tab     etkin menü maddesi (hs_nav anahtarı)
 * @var string $html    sayfa içeriği (HTML)
 * @var string $heading sayfa başlığı
 */
$groups = hs_nav($tab); $cur = '';
foreach ($groups as $g) foreach ($g['items'] as $it) if ($it['on']) $cur = $it['label'];
if ($cur === '') $cur = $heading;
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/hesap/"><?= __e('Hesabınız') ?></a><span class="sep">›</span><span><?= e($heading) ?></span></div>
<h1 class="page"><?= e($heading) ?></h1>
<div class="hs" data-hs>
  <aside class="hs-side">
    <button type="button" class="hs-navbtn" data-hs-navtoggle aria-expanded="false" aria-controls="hs-nav"><span><?= __e('Hesap menüsü') ?></span><b><?= e($cur) ?></b></button>
    <nav class="hs-nav" id="hs-nav" aria-label="<?= __e('Hesap menüsü') ?>">
      <?php foreach ($groups as $g): ?>
      <div class="hs-ng">
        <h2 class="hs-nh"><?= e($g['title']) ?></h2>
        <?php foreach ($g['items'] as $it): ?>
        <a href="<?= e($it['href']) ?>"<?= $it['on'] ? ' aria-current="page" class="on"' : '' ?>><?= e($it['label']) ?><?php if (!empty($it['badge'])): ?><b class="hs-nb" data-hs-badge="<?= e($it['key']) ?>"><?= (int)$it['badge'] ?></b><?php endif; ?></a>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </nav>
    <div class="hs-out"><a href="/cikis/?_t=<?= e(csrf_token()) ?>"><?= __e('Çıkış yap') ?></a></div>
  </aside>
  <div class="hs-main" id="hs-main"><?= $html ?></div>
</div>
