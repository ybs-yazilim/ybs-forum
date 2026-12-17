<?php
/** Çevrimiçi üye satırları (yalnızca satırlar): /online/ sayfası ve yerinde yenileme AYNI parçayı kullanır. @var array $rows @var bool $staff */
if (!$rows): ?><div class="empty"><?= __e('Şu anda çevrimiçi (görünür) üye yok.') ?></div><?php endif;
foreach ($rows as $r): $g = ar_actor($r, 'id', 'username', 'avatar_ver'); $tt = user_title_for($r); ?>
<div class="ar-on">
  <a class="ar-on-av" href="<?= e($g['url']) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar($g['id'], $g['av'], $g['name'], 'm', 's') ?></a>
  <div class="ar-on-b">
    <div class="ar-on-n"><a class="ar-u" href="<?= e($g['url']) ?>"><?= e($r['username']) ?></a>
      <?php if (!empty($r['is_admin'])): ?><span class="ar-badge"><?= __e('Yönetici') ?></span><?php elseif (!empty($r['is_mod'])): ?><span class="ar-badge"><?= __e('Moderatör') ?></span><?php endif; ?>
      <?php if ($r['hide_online']): ?><span class="ar-badge ar-badge-h" title="<?= __e('Bu üye çevrimiçi durumunu gizlemiş; yalnızca yönetim görür') ?>"><?= __e('Görünmez') ?></span><?php endif; ?></div>
    <?php $meta = array_filter([$tt, (int)$r['message_count'] > 0 ? __n('{n} mesaj', '{n} mesaj', (int)$r['message_count']) : '']); if ($meta): ?><div class="ar-on-t"><?= e(implode(' · ', $meta)) ?></div><?php endif; ?>
    <div class="ar-on-w"><?php if ($r['where_html'] !== ''): ?><span class="ar-on-act"><?= $r['where_html'] ?></span><span class="ar-sep"> · </span><?php endif; ?><?= ar_time((int)$r['last']) ?></div>
  </div>
</div>
<?php endforeach; ?>
