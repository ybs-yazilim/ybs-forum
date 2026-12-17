<?php
/** Yeni profil mesajları (en yeni önce). Yalnızca üst düzey profil mesajları listelenir; yorum/yanıt profil sayfasındadır. @var array $rows @var array $pg */
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/neler-yeni/"><?= __e('Neler yeni') ?></a><span class="sep">›</span></div>
<div class="page-head"><h1 class="page"><?= __e('Yeni profil mesajları') ?></h1></div>
<div class="layout"><div class="col-main">
  <?= ar_hub_tabs('profil') ?>
  <?= pager($pg, fn($p) => '/yeni-profil-mesajlari/' . ($p > 1 ? '?sayfa=' . $p : '')) ?>
  <section class="block ar-hubblock">
    <?php if (!$rows): ?><div class="empty"><?= __e('Henüz profil mesajı yok.') ?></div><?php endif; ?>
    <?php foreach ($rows as $r): echo ar_view('arama_pp_satir', ['r' => $r]); endforeach; ?>
  </section>
  <?= pager($pg, fn($p) => '/yeni-profil-mesajlari/' . ($p > 1 ? '?sayfa=' . $p : '')) ?>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/yeni-profil-mesajlari/'; $shareTitle = __('Yeni profil mesajları'); require __DIR__ . '/_sidebar.php'; ?></aside></div>
