<?php
/** Şu anki ziyaretçiler. @var array $rows @var int $total @var int $hidden @var array $pg @var string $tab @var int $window @var bool $staff @var int $members */
$tabs = ['herkes' => [N_('Herkes'), '/online/'], 'uyeler' => [N_('Kullanıcılar'), '/online/?t=uyeler']];
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><?php if (setting('member_list') === '1' || is_mod()): ?><a href="/uyeler/"><?= __e('Kullanıcılar') ?></a><span class="sep">›</span><?php endif; ?></div>
<div class="page-head"><h1 class="page"><?= __e('Şu anki ziyaretçiler') ?></h1></div>
<div class="layout"><div class="col-main">
  <nav class="ar-stabs ar-otabs" aria-label="<?= __e('Ziyaretçi türü') ?>"><?php foreach ($tabs as $k => [$l, $u]): ?><a class="ar-stab<?= $tab === $k ? ' on' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?> href="<?= e($u) ?>"><?= __e($l) ?></a><?php endforeach; ?></nav>
  <section class="block ar-onblock" data-ar-online data-src="/online/?<?= e(http_build_query(array_filter(['t' => $tab === 'uyeler' ? 'uyeler' : '', 'sayfa' => $pg['page'] > 1 ? $pg['page'] : '']))) ?>" data-refresh="60"><div id="ar-online-rows"><?= ar_view('arama_online_liste', ['rows' => $rows, 'staff' => $staff]) ?></div></section>
  <?= pager($pg, fn($p) => '/online/?' . ($tab === 'uyeler' ? 't=uyeler&' : '') . 'sayfa=' . $p) ?>
</div>
<aside class="col-side"><?= ar_view('arama_online_ist', ['total' => $total, 'hidden' => $hidden, 'window' => $window, 'members' => $members, 'staff' => $staff]) ?><?php $sbKind = 'page'; $sharePath = '/online/'; $shareTitle = __('Şu anki ziyaretçiler'); require __DIR__ . '/_sidebar.php'; ?></aside></div>
