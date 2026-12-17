<?php
/**
 * Üyeler dizini alt sayfaları (en çok mesaj · en yüksek tepki puanı · bugün doğum günü olanlar · yönetim kadrosu): sayfa başına 30 üye, sayı sağda.
 * @var string $cur @var string $label @var string $heading @var array $rows @var array $groups (yönetim kadrosu: grup başlığı → üyeler) @var array $pg @var array $newest @var int $start @var string $unit
 */
$row = function (array $r) use ($unit): string {
    $t = user_title_for($r); $href = uye_url($r);
    $n = isset($r['n']) && $r['n'] !== null ? '<span class="uy-n" title="' . e($unit) . '">' . num((int)$r['n']) . '</span>' : '';
    $b = ''; foreach (uye_banners($r) as [$bt, $bs]) $b .= '<span class="ubn ' . e($bs) . '">' . e($bt) . '</span>';
    return '<li class="uy-row"><a class="uy-av" href="' . e($href) . '" tabindex="-1" aria-hidden="true">' . ui_avatar((int)$r['id'], (int)$r['avatar_ver'], (string)$r['username'], 'm', 's') . '</a>'
        . '<div class="uy-tx"><a class="uy-nm" href="' . e($href) . '">' . e($r['username']) . '</a>' . ($t !== '' ? '<div class="uy-sub">' . e($t) . '</div>' : '') . ($b !== '' ? '<div class="uy-bn">' . $b . '</div>' : '') . '</div>' . $n . '</li>';
};
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/uyeler/"><?= __e('Üyeler') ?></a><span class="sep">›</span><b><?= e($label) ?></b></div>
<h1 class="page"><?= e($heading) ?></h1>
<div class="uy-wrap">
  <?php require __DIR__ . '/uye_nav.php'; ?>
  <div class="uy-main">
    <?= pager($pg, fn($p) => uye_dir_url($cur) . ($p > 1 ? '?sayfa=' . $p : '')) ?>
    <section class="uy-card">
      <?php if (!$rows): ?><div class="empty"><?= $cur === 'dogum-gunu' ? __e('Bugün doğum günü olan üye yok.') : __e('Gösterilecek üye yok.') ?></div>
      <?php elseif ($groups): foreach ($groups as $gt => $list): ?>
        <h2 class="uy-gh"><?= e($gt) ?></h2><ul class="uy-list"><?php foreach ($list as $r) echo $row($r); ?></ul>
      <?php endforeach; else: ?>
        <ul class="uy-list"><?php foreach ($rows as $r) echo $row($r); ?></ul>
      <?php endif; ?>
    </section>
    <?= pager($pg, fn($p) => uye_dir_url($cur) . ($p > 1 ? '?sayfa=' . $p : '')) ?>
  </div>
  <?php require __DIR__ . '/uye_aux.php'; ?>
</div>
