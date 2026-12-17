<?php
/** «<ad> tüm konularını bul»: üyenin açtığı konular (ortak konu satırı). $u · $pg · $base · $threads · $prefixes */
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><?php if (uye_dir_open()): ?><span class="sep">›</span><a href="/uyeler/"><?= __e('Üyeler') ?></a><?php endif; ?><span class="sep">›</span><a href="<?= e(url_user($u)) ?>"><?= e($u['username']) ?></a><span class="sep">›</span><b><?= __e('Konular') ?></b></div>
<h1 class="page"><?= __e('{ad} adlı üyenin konuları', ['ad' => $u['username']]) ?></h1>
<?= pager($pg, fn($p) => $base . ($p > 1 ? '?sayfa=' . $p : '')) ?>
<section class="block">
  <div class="block-h row"><h2><?= __e('Konular') ?></h2><span class="hint"><?= e(__n('{n} konu', '{n} konu', $pg['total'])) ?></span></div>
  <?php if (!$threads): ?><div class="empty"><?= __e('{ad} henüz konu açmamış.', ['ad' => $u['username']]) ?></div><?php endif; ?>
  <?php foreach ($threads as $t) echo ui_thread_row($t, $prefixes, true); ?>
</section>
<?= pager($pg, fn($p) => $base . ($p > 1 ? '?sayfa=' . $p : '')) ?>
