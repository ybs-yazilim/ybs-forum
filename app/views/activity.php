<?php
/**
 * Etkinlik akışı sayfası: «Son aktivite» (herkesin) ve «Haber akışınız» (takip edilen üyeler + izlenen forumlardaki yeni konular).
 * Satırlar app/views/arama_olay.php; «Daha fazla göster» sonraki grubu yerinde getirir (public/assets/arama.js), JavaScript yoksa düz bağlantıdır.
 * @var string $tab etkinlik|haber  @var string $heading  @var array $ev [items,next]  @var string $base  @var string $emptyMsg  @var ?string $prompt  @var bool $first
 */
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/neler-yeni/"><?= __e('Neler yeni') ?></a><span class="sep">›</span></div>
<div class="page-head"><h1 class="page"><?= e($heading) ?></h1></div>
<div class="layout"><div class="col-main">
  <?= ar_hub_tabs($tab) ?>
  <section class="block ar-hubblock" data-ar-feed>
  <?php if ($prompt !== null): ?>
    <div class="ar-guest"><p><?= e($prompt) ?></p><p class="row"><a class="btn" href="/giris/?git=<?= e(rawurlencode($base)) ?>" data-auth><?= __e('Giriş yap') ?></a><?php if (setting('registration_open', '1') === '1'): ?><a class="btn ghost" href="/kayit/" data-auth><?= __e('Kayıt ol') ?></a><?php endif; ?></p></div>
  <?php elseif (!$ev['items']): ?>
    <div class="empty"><?= e($emptyMsg) ?></div>
  <?php else: ?>
    <ol class="ar-events" data-ar-events><?= ar_events_html($ev['items']) ?></ol>
    <div class="ar-more" data-ar-more-box<?= $ev['next'] === '' ? ' hidden' : '' ?>>
      <a class="btn ghost" href="<?= e($base . '?onceki=' . rawurlencode($ev['next'])) ?>" data-ar-more><?= __e('Daha fazla göster') ?></a>
    </div>
    <?php if (!$first): ?><div class="ar-back"><a href="<?= e($base) ?>">← <?= __e('En yeni etkinliklere dön') ?></a></div><?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = $base; $shareTitle = $heading; require __DIR__ . '/_sidebar.php'; ?></aside></div>
