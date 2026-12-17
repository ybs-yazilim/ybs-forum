<?php
/**
 * Konu listesi sayfası. Merkez (hub) kipi: «Yeni mesajlar» — ortak sekme çubuğu + süzgeç çubuğu + yerinde «Okundu say» (app/routes_x_arama.php).
 * Merkez dışı: «Takip edilen konular» gibi basit listeler (feed_render, routes_feed.php) eski biçimiyle çalışır.
 * @var string $heading @var array $threads @var array $pg @var string $base @var array $tabs @var array $prefixes @var string $emptyMsg  — merkez: @var ?array $f @var ?string $note
 */
if (!empty($hub)):
    $okundu = me() ? '<form method="post" action="/yeni-mesajlar/okundu/" class="ar-ok" data-ajax>' . csrf_field() . '<input type="hidden" name="back" value="' . e(safe_path((string)($_SERVER['REQUEST_URI'] ?? '/son-mesajlar/'), '/son-mesajlar/')) . '">'
        . '<button type="submit" class="ar-okbtn" title="' . __e('Tüm forumları okundu olarak işaretle') . '"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm-9 14-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg> ' . __e('Okundu say') . '</button></form>' : '';
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/forums/"><?= __e('Forum') ?></a><span class="sep">›</span></div>
<div class="page-head"><h1 class="page"><?= __e('Yeni mesajlar') ?></h1><?= ar_new_thread_menu() ?></div>
<div class="layout">
<div class="col-main">
  <?= ar_hub_tabs('mesaj', $okundu) ?>
  <?= ar_thread_filterbar($f) ?>
  <?php foreach ($f['notes'] as $fn): ?><div class="ar-note"><?= e($fn) ?></div><?php endforeach; ?>
  <?= ar_view('arama_liste', ['threads' => $threads, 'pg' => $pg, 'prefixes' => $prefixes, 'emptyMsg' => $emptyMsg, 'note' => $note, 'pageUrl' => fn($p) => ar_thread_url($f, ['sayfa' => $p > 1 ? $p : ''])]) ?>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/son-mesajlar/'; $shareTitle = __('Yeni mesajlar'); require __DIR__ . '/_sidebar.php'; ?></aside>
</div>
<?php else: ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/forums/"><?= __e('Forum') ?></a><span class="sep">›</span><b><?= e($heading) ?></b></div>
<div class="page-head"><h1 class="page"><?= e($heading) ?></h1>
  <?php if (me()): ?><form method="post" action="/forumlar/okundu/"><?= csrf_field() ?><button class="btn ghost sm"><?= __e('Tümünü okundu say') ?></button></form><?php endif; ?></div>
<div class="layout">
<div class="col-main">
  <?php if ($tabs): ?><div class="tabs-sec"><?php foreach ($tabs as [$lbl, $href, $on]): ?><a class="<?= $on ? 'on' : '' ?>" href="<?= e($href) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div><?php endif; ?>
  <?= pager($pg, fn($p) => $base . 'sayfa=' . $p) ?>
  <section class="block">
    <div class="block-h row"><h2><?= e($heading) ?></h2><span class="hint"><?= e(__n('{n} konu', '{n} konu', $pg['total'])) ?></span></div>
    <?php if (!$threads): ?><div class="empty"><?= e($emptyMsg) ?></div><?php endif; ?>
    <?php foreach ($threads as $t) echo ui_thread_row($t, $prefixes, true); ?>
  </section>
  <?= pager($pg, fn($p) => $base . 'sayfa=' . $p) ?>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/son-mesajlar/'; $shareTitle = $heading; require __DIR__ . '/_sidebar.php'; ?></aside>
</div>
<?php endif; ?>
