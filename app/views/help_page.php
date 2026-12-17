<?php /** @var array $page @var string $body @var array $pages @var string $help_slug */ ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/yardim/"><?= __e('Yardım') ?></a><span class="sep">›</span><b><?= e($page['title']) ?></b></div>
<h1 class="page"><?= e($page['title']) ?></h1>
<div class="layout"><div class="col-main">
<section class="block"><div class="block-b help-body"><?= BBCode::render($body) ?></div></section>
</div>
<aside class="col-side">
  <div class="side-b"><h3><?= __e('Yardım') ?></h3><div class="sb help-nav">
    <?php foreach ($pages as $p): ?><a class="<?= $p['slug'] === $help_slug ? 'on' : '' ?>" href="/yardim/<?= e($p['slug']) ?>/"><?= e($p['title']) ?></a><?php endforeach; ?>
    <a href="/bize-ulasin/"><?= __e('Bize ulaşın') ?></a>
  </div></div>
  <?php $sbKind = 'page'; $sharePath = '/yardim/' . $help_slug . '/'; $shareTitle = $page['title']; require __DIR__ . '/_sidebar.php'; ?>
</aside></div>
