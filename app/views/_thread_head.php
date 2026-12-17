<?php /** Konu başlığı + künye (AJAX ile yenilenen bölge: data-region="head"). $t $prefix $mod … (x_thread_ctx) */ ?>
<div class="thread-head" data-region="head">
  <h1 class="page"><?= ui_prefix($prefix) ?><?= e($t['title']) ?></h1>
  <div class="page-meta">
    <span>👤 <a href="<?= e(url_user(['username' => (string)$t['username'], 'id' => (int)$t['user_id']])) ?>"><?= e($t['username']) ?></a></span>
    <span>🕒 <?= e(ago((int)$t['created_at'])) ?></span>
    <span>👁 <?= e(__n('{n} görüntüleme', '{n} görüntüleme', (int)$t['view_count'])) ?></span><span>💬 <?= e(__n('{n} yanıt', '{n} yanıt', (int)$t['reply_count'])) ?></span>
    <?php if (!$t['is_open']): ?><span class="tbadge lock">🔒 <?= __e('Kilitli') ?></span><?php endif; ?>
    <?php if ($t['sticky']): ?><span class="tbadge pin">📌 <?= __e('Sabit') ?></span><?php endif; ?>
    <?php if ($t['state'] === 'moderated'): ?><span class="tbadge wait">⏳ <?= __e('Onay bekliyor') ?></span><?php endif; ?>
    <?php if ($t['state'] === 'deleted'): ?><span class="tbadge del">🗑 <?= __e('Silinmiş') ?></span><?php endif; ?>
  </div>
</div>
