<?php /** @var array $node @var array $crumbs @var array $kids @var array $threads @var array $pg @var array $prefixes @var array $types @var int $fType @var bool $fOpen @var string $fq */
$un = unread_by_node();
$crumbHtml = '<div class="crumbs"><a href="/">' . __e('Ana sayfa') . '</a><span class="sep">›</span><a href="/forums/">' . __e('Forum') . '</a>';
foreach ($crumbs as $c) $crumbHtml .= '<span class="sep">›</span><a href="' . e(url_node($c)) . '">' . e($c['title']) . '</a>';
$crumbHtml .= '<span class="sep">›</span></div>';
?>
<?= $crumbHtml ?>
<div class="page-head">
  <div><h1 class="page"><?= e($node['title']) ?></h1>
  <?php if ($node['description']): ?><div class="page-meta"><?= e($node['description']) ?></div><?php endif; ?></div>
  <div class="row">
    <?php if (me() && $node['type'] === 'forum'): ?><form method="post" action="/forums/<?= (int)$node['id'] ?>/okundu/"><?= csrf_field() ?><button class="btn ghost sm"><?= __e('Bu forumu okundu say') ?></button></form><?php endif; ?>
    <?php if ($node['type'] === 'forum' && $node['allow_posting'] && can('post_thread')): ?><a class="btn" href="/yeni-konu/<?= (int)$node['id'] ?>/"><?= __e('+ Yeni konu aç') ?></a><?php endif; ?>
  </div>
</div>

<div class="layout">
<div class="col-main">
<?= slot_mark('ad_slot', 'node_top', ['node' => (int)$node['id']]) ?>

<?php if ($kids): ?>
<section class="block"><div class="block-h"><h2><?= __e('Alt forumlar') ?></h2></div>
  <?php foreach ($kids as $f): $isUn = !empty($un[(int)$f['id']]); ?>
  <div class="node<?= $isUn ? ' unread' : '' ?>"><div class="ic"><?= ui_bubble() ?></div>
    <div><a class="nt" href="<?= e(url_node($f)) ?>"><?= e($f['title']) ?></a><div class="nd"><?= e($f['description'] ?? '') ?></div></div>
    <div class="stat"><div><?= __e('Konular') ?><b><?= compact_num((int)$f['thread_count']) ?></b></div><div><?= __e('Mesajlar') ?><b><?= compact_num((int)$f['post_count']) ?></b></div></div>
    <div class="last"><?php if ($f['last_post_id']): ?><?= ui_avatar((int)$f['last_user_id'], (int)($f['last_avatar'] ?? 0), (string)$f['last_username'], 's', 's') ?><div class="lt"><a class="t" href="<?= e(url_post((int)$f['last_post_id'])) ?>"><?= e($f['last_thread_title']) ?></a><?= e(ago((int)$f['last_post_at'])) ?> · <?= e($f['last_username']) ?></div><?php else: ?><span class="none"><?= __e('Henüz mesaj yok') ?></span><?php endif; ?></div>
  </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($node['type'] === 'forum'): ?>
<?php if ($types): $f = fn(array $q): string => url_node($node) . ($q ? '?' . http_build_query($q) : ''); ?>
<div class="row" style="gap:6px;flex-wrap:wrap;margin:0 0 12px" role="navigation" aria-label="<?= __e('Konuları süz') ?>">
  <a class="btn sm<?= $fq === '' ? '' : ' ghost' ?>" href="<?= e($f([])) ?>"><?= __e('Tümü') ?></a>
  <?php foreach ($types as $px): ?><a class="btn sm<?= $fType === (int)$px['id'] ? '' : ' ghost' ?>" rel="nofollow" href="<?= e($f(['etiket' => (int)$px['id']])) ?>"><?= e($px['title']) ?></a><?php endforeach; ?>
  <a class="btn sm<?= $fOpen ? '' : ' ghost' ?>" rel="nofollow" href="<?= e($f(['cevapsiz' => 1])) ?>"><?= __e('Cevap bekleyenler') ?></a>
</div>
<?php endif; ?>
<?= pager($pg, fn($p) => url_node($node, $p) . $fq) ?>
<section class="block">
  <div class="block-h row"><h2><?= e($node['title']) ?></h2><span class="hint"><?= e(__n('{n} konu', '{n} konu', $pg['total'])) ?></span></div>
  <?php if (!$threads): ?><div class="empty"><?= $fq === '' ? __e('Bu forumda henüz konu yok.') : __e('Bu süzgece uyan konu yok.') ?></div><?php endif; ?>
  <?php foreach ($threads as $t) echo ui_thread_row($t, $prefixes, false); ?>
</section>
<?= pager($pg, fn($p) => url_node($node, $p) . $fq) ?>
<?php endif; ?>
<?= $crumbHtml ?>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = url_node($node); $shareTitle = $node['title']; require __DIR__ . '/_sidebar.php'; ?></aside>
</div>
