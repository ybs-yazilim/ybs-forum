<?php
/** @var array $t @var array $node @var array $crumbs @var array $posts @var array $pg @var array $authors @var array $groups
 *  @var array $attach @var array $rx @var array $myrx @var array $rtypes @var array|null $poll @var array|null $prefix @var bool $watching @var array $allForums @var array $bookmarked */
$me = me(); $mod = is_mod(); $canStick = mod_can('mod_stick'); $canApprove = mod_can('mod_approve'); $canWarn = mod_can('mod_warn');   // $mod: tam moderasyon · diğerleri: grup izniyle verilen tekil araçlar
$threadPath = url_thread($t, $pg['page']);
$crumbHtml = x_crumbs_html($crumbs);
$tc = x_thread_ctx($t, $node, $crumbs, $prefix, true);        // başlık / araç çubuğu / şeritler: AJAX yanıtlarıyla AYNI görünümler (_thread_head.php, _thread_bar.php, _thread_banner.php)
$delIds = []; foreach ($posts as $dp) if ($dp['state'] === 'deleted' && (int)$dp['deleted_by'] > 0) $delIds[] = (int)$dp['deleted_by'];
$delNames = $delIds ? x_names($delIds) : [];
?>
<script>document.documentElement.classList.add('xjs')</script>
<?= $crumbHtml ?>
<?= x_view('_thread_head', $tc) ?>
<?= x_view('_thread_banner', $tc) ?>
<div style="height:12px"></div>

<div class="layout">
<div class="col-main">
<?= slot_mark('ad_slot', 'thread_top', ['node' => (int)$t['node_id'], 'thread' => (int)$t['id']]) ?>
<?= slot_mark('thread_ai', (int)$t['id']) ?>

<?php if ($poll): ?>
<section class="block"><div class="poll">
  <b><?= e($poll['question']) ?></b>
  <form method="post" action="/threads/<?= (int)$t['id'] ?>/oy/"><?= csrf_field() ?>
  <?php foreach ($poll['options'] as $o): $pct = $poll['total_votes'] ? round($o['votes'] * 100 / $poll['total_votes']) : 0; ?>
    <div class="opt">
      <?php if ($poll['can_vote']): ?><label style="display:flex;gap:8px;margin:0;font-weight:400"><input type="<?= $poll['max_votes'] == 1 ? 'radio' : 'checkbox' ?>" name="opt[]" value="<?= (int)$o['id'] ?>" style="width:auto;min-height:0"> <?= e($o['text']) ?></label>
      <?php else: ?><div><?= e($o['text']) ?> <span class="hint">— <?= e(__n('{n} oy (%{p})', '{n} oy (%{p})', (int)$o['votes'], ['p' => $pct])) ?></span></div><div class="bar"><i style="width:<?= $pct ?>%"></i></div><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($poll['can_vote']): ?><button class="btn sm"><?= __e('Oy ver') ?></button><?php endif; ?>
  </form>
  <div class="hint" style="margin-top:6px"><?= e(__n('{n} kişi oy kullandı', '{n} kişi oy kullandı', (int)$poll['voter_count'])) ?><?= $poll['closed'] ? ' · ' . __e('Anket kapandı') : '' ?></div>
</div></section>
<?php endif; ?>

<?= pager($pg, fn($pp) => url_thread($t, $pp)) ?>

<?= x_view('_thread_bar', $tc) ?>

<section class="block msgs" data-posts>
<?php foreach ($posts as $pi => $p):
    $ctx = ['p' => $p, 't' => $t, 'a' => $authors[$p['user_id']] ?? null, 'groups' => $groups, 'files' => $attach[$p['id']] ?? [], 'rx' => $rx[$p['id']] ?? [], 'myrx' => $myrx[$p['id']] ?? null,
        'bookmarked' => isset($bookmarked[$p['id']]), 'rtypes' => $rtypes, 'me' => $me, 'mod' => $mod, 'canWarn' => $canWarn, 'threadPath' => $threadPath, 'plain' => false, 'by' => $delNames[(int)$p['deleted_by']] ?? ''];
?>
<?= $p['state'] === 'deleted' ? ($mod ? x_view('_post_deleted', ['c' => $ctx]) : '') : x_view('_post', ['c' => $ctx]) ?>
<?php if (($pi + 1) % 5 === 0 && $pi + 1 < count($posts)): ?><?= slot_mark('ad_slot', 'between_posts', ['node' => (int)$t['node_id'], 'i' => $pi + 1]) ?><?php endif; ?>
<?php endforeach; ?>
</section>
<?= slot_mark('ad_slot', 'thread_bottom', ['node' => (int)$t['node_id'], 'thread' => (int)$t['id']]) ?>

<?= pager($pg, fn($pp) => url_thread($t, $pp)) ?>

<?php if (!$me): ?>
<div class="reply-guest"><div class="box"><?= __h('Cevap yazmak için {giris} yada {kayit}.', ['giris' => '<a href="/giris/?git=' . urlencode($threadPath) . '">' . __e('giriş yap') . '</a>', 'kayit' => '<a href="/kayit/">' . __e('kayıt ol') . '</a>']) ?></div></div>
<?php elseif (!$t['is_open'] && !$mod): ?><div class="reply-guest"><div class="box">🔒 <?= __e('Bu konu yanıtlara kapalı.') ?></div></div><?php endif; ?>


<?php if ($me && can('reply') && ($t['is_open'] || $mod)): ?>
<section class="block" id="cevap"><div class="block-h"><h4><?= __e('Hızlı yanıt') ?></h4></div><div class="block-b">
  <form method="post" action="/threads/<?= (int)$t['id'] ?>/cevap/" enctype="multipart/form-data" class="form wide"><?= csrf_field() ?>
    <?php require __DIR__ . '/_editor.php'; ?>
    <?php if (can('upload') || $mod) require __DIR__ . '/_dropzone.php'; ?>
    <div class="row" style="margin-top:10px"><button class="btn"><?= __e('Yanıtla') ?></button></div>
  </form>
</div></section>
<?php endif; ?>

<div class="share-bar"><span><?= __e('Paylaş:') ?></span><?= ui_share($threadPath, $t['title']) ?></div>
<?= $crumbHtml ?>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = $threadPath; $shareTitle = $t['title']; require __DIR__ . '/_sidebar.php'; ?></aside>
</div>
<?php if ($mod): ?>
<div class="ib" data-ib hidden role="region" aria-label="<?= __e('Toplu moderasyon') ?>">
  <div class="ib-in">
    <span class="ib-lbl"><?= __h('Mesajlar ({n})', ['n' => '<b data-ib-n>0</b>']) ?></span>
    <label class="ib-all"><input type="checkbox" data-ib-all> <?= __e('Tümünü seç') ?></label>
    <select data-ib-act aria-label="<?= __e('Eylem seçin') ?>"><option value=""><?= __e('Eylem seçin…') ?></option><option value="sil"><?= __e('Sil') ?></option><option value="onayla"><?= __e('Onayla') ?></option><option value="onay-kaldir"><?= __e('Onayı kaldır') ?></option><option value="tasi"><?= __e('Taşı…') ?></option></select>
    <button type="button" class="btn sm" data-ib-go><?= __e('İşlem yap') ?></button>
    <button type="button" class="ib-x" data-ib-close aria-label="<?= __e('Denetim çubuğunu kapat') ?>" title="<?= __e('Kapat') ?>">×</button>
  </div>
</div>
<?php endif; ?>
<script>window.RTYPES = <?= json_encode(array_values($rtypes), JSON_UNESCAPED_UNICODE) ?>;window.THREAD_ID=<?= (int)$t['id'] ?>;<?= $me ? 'window.YBS_CSRF=' . json_encode(csrf_token()) . ';' : '' ?></script>
