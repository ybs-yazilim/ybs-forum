<?php
/** «Neler yeni» özet sayfası: yeni mesajlar + yeni profil mesajları + son aktivite kısa listeleri. @var array $threads @var array $prefixes @var array $pp @var array $ev */
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span></div>
<div class="page-head"><h1 class="page"><?= __e('Neler yeni') ?></h1></div>
<div class="layout"><div class="col-main">
  <?= ar_hub_tabs('ozet') ?>
  <section class="block ar-hubblock ar-sec"><div class="block-h row"><h2><?= __e('Yeni mesajlar') ?></h2><a href="/son-mesajlar/"><?= __e('Tümünü göster') ?></a></div>
    <?php if (!$threads): ?><div class="empty"><?= __e('Henüz konu yok.') ?></div><?php endif; ?>
    <?php foreach ($threads as $t) echo ui_thread_row($t, $prefixes, true); ?></section>
  <section class="block ar-hubblock ar-sec"><div class="block-h row"><h2><?= __e('Yeni profil mesajları') ?></h2><a href="/yeni-profil-mesajlari/"><?= __e('Tümünü göster') ?></a></div>
    <?php if (!$pp): ?><div class="empty"><?= __e('Henüz profil mesajı yok.') ?></div><?php endif; ?>
    <?php foreach ($pp as $r) echo ar_view('arama_pp_satir', ['r' => $r]); ?></section>
  <section class="block ar-hubblock ar-sec"><div class="block-h row"><h2><?= __e('Son aktivite') ?></h2><a href="/son-etkinlik/"><?= __e('Tümünü göster') ?></a></div>
    <?php if (!$ev['items']): ?><div class="empty"><?= __e('Gösterilecek etkinlik yok.') ?></div><?php else: ?><ol class="ar-events"><?= ar_events_html($ev['items']) ?></ol><?php endif; ?></section>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/neler-yeni/'; $shareTitle = __('Neler yeni'); require __DIR__ . '/_sidebar.php'; ?></aside></div>
