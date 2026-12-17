<?php /** @var array $tree @var array $stats @var array $online @var array|null $newest @var array $latest @var array $prefixes @var array $newMembers @var array $unanswered */
$un = unread_by_node(); ?>
<div class="page-head">
  <h1 class="page caps"><?= e(setting('board_title')) ?></h1>
  <a class="btn" href="/son-mesajlar/">⚡ <?= __e('Yeni mesajlar') ?></a>
</div>
<?php if (trim((string)setting('homepage_notice')) !== ''): ?><div class="notice home-notice"><?= BBCode::render((string)setting('homepage_notice')) ?></div><?php endif; ?>
<div class="layout">
  <div class="col-main">
    <?= slot_mark('ad_slot', 'forum_list_top') ?>

    <section class="block">
      <div class="block-h"><h2><?= __e('Son mesajlar') ?></h2></div>
      <?php if (!$latest): ?><div class="empty"><?= __e('Henüz konu yok.') ?></div><?php endif; ?>
      <?php foreach ($latest as $t) echo ui_thread_row($t, $prefixes, true); ?>
      <div class="block-f"><a class="btn sm" href="/son-mesajlar/"><?= __e('Daha fazlası…') ?></a></div>
    </section>
    <?php if (!empty($unanswered)): ?>
    <section class="block">
      <div class="block-h"><h2><?= __e('Cevap bekleyen sorular') ?></h2></div>
      <?php foreach ($unanswered as $t) echo ui_thread_row($t, $prefixes, true); ?>
    </section>
    <?php endif; ?>

    <?= slot_mark('ad_slot', 'before_nodes') ?>

    <?php foreach ($tree as $cat): ?>
      <section class="block">
        <div class="block-h"><h2><a href="<?= e(url_node($cat)) ?>" style="color:inherit"><?= e($cat['title']) ?></a></h2><?php if ($cat['description']): ?><p><?= e($cat['description']) ?></p><?php endif; ?></div>
        <?php if (!$cat['kids']): ?><div class="empty"><?= __e('Bu kategoride henüz forum yok.') ?></div><?php endif; ?>
        <?php foreach ($cat['kids'] as $f): $isUn = node_has_unread($f); ?>
          <div class="node<?= $isUn ? ' unread' : '' ?>">
            <div class="ic"><?= ui_bubble() ?></div>
            <div>
              <a class="nt" href="<?= e($f['type'] === 'link' && $f['link_url'] ? $f['link_url'] : url_node($f)) ?>"><?= e($f['title']) ?></a>
              <?php if ($f['description']): ?><div class="nd"><?= e($f['description']) ?></div><?php endif; ?>
              <?php if ($f['kids']): ?><div class="subforums"><?= __e('Alt forumlar:') ?>
                <?php foreach ($f['kids'] as $s): ?><a href="<?= e(url_node($s)) ?>"><?= e($s['title']) ?></a><?php endforeach; ?></div><?php endif; ?>
            </div>
            <div class="stat"><div><?= __e('Konular') ?><b><?= compact_num((int)$f['agg_threads']) ?></b></div><div><?= __e('Mesajlar') ?><b><?= compact_num((int)$f['agg_posts']) ?></b></div></div>
            <div class="last">
              <?php if ($f['last_post_id']): ?>
                <?= ui_avatar((int)$f['last_user_id'], (int)$f['last_avatar'], (string)$f['last_username'], 's', 's') ?>
                <div class="lt"><a class="t" href="<?= e(url_post((int)$f['last_post_id'])) ?>" title="<?= e($f['last_thread_title']) ?>"><?= e($f['last_thread_title']) ?></a>
                  <?= e(ago((int)$f['last_post_at'])) ?> · <?= e($f['last_username']) ?></div>
              <?php else: ?><span class="none"><?= __e('Henüz mesaj yok') ?></span><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>

    <?= slot_mark('ad_slot', 'forum_list_bottom') ?>
  </div>

  <aside class="col-side"><?php require __DIR__ . '/_sidebar.php'; ?></aside>
</div>
