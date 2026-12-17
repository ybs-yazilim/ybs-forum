<?php /** @var array $pages */ ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><b><?= __e('Yardım') ?></b></div>
<h1 class="page"><?= __e('Yardım') ?></h1>
<p class="lead"><?= __e('Forumu kullanırken ihtiyaç duyabileceğiniz tüm bilgiler burada.') ?></p>
<div class="layout"><div class="col-main">
<section class="block"><div class="block-h"><h2><?= __e('Yardım konuları') ?></h2></div>
  <?php foreach ($pages as $p): ?><a class="help-link" href="/yardim/<?= e($p['slug']) ?>/"><?= e($p['title']) ?></a><?php endforeach; ?>
  <a class="help-link" href="/bize-ulasin/"><?= __e('Bize ulaşın') ?></a>
</section></div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/yardim/'; $shareTitle = __('Yardım'); require __DIR__ . '/_sidebar.php'; ?></aside></div>
