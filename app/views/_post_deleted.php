<?php
/** Silinmiş mesaj yer tutucusu (YALNIZ moderatör görür): «Silen {kullanıcı} · {gg/aa/yyyy} · Sebep: …» + Göster / Geri yükle. $c: _post.php bağlamı + by (silen kullanıcı adı) */
$p = $c['p']; $pid = (int)$p['id']; $known = (int)$p['deleted_by'] > 0 || (int)$p['deleted_at'] > 0;
?>
<div class="msg-deleted" id="post-<?= $pid ?>" data-post="<?= $pid ?>" data-state="deleted">
  <div class="md-bar">
    <span class="md-ic"><?= x_icon('trash', 18) ?></span>
    <span class="md-info"><?php if ($known): ?><?= __h('Silen {u}', ['u' => '<b>' . e($c['by'] !== '' ? $c['by'] : __('bilinmiyor')) . '</b>']) ?> · <?= e(fdate((int)$p['deleted_at'])) ?><?= $p['delete_reason'] !== '' ? ' · ' . __e('Sebep: {r}', ['r' => $p['delete_reason']]) : '' ?><?php else: ?><?= __e('Silinmiş mesaj') ?><?php endif; ?>
      <span class="md-by">· <?= __e('yazan: {u}', ['u' => $p['username'] ?: __('Silinmiş üye')]) ?></span></span>
    <span class="md-acts">
      <button type="button" class="md-btn" data-md-toggle aria-expanded="false" aria-controls="md-body-<?= $pid ?>"><?= __e('Göster') ?></button>
      <form method="post" action="/posts/<?= $pid ?>/geri-yukle/" data-ajax class="md-form"><?= csrf_field() ?><button class="md-btn md-undo"><?= __e('Geri yükle') ?></button></form>
      <a class="md-btn" href="/posts/<?= $pid ?>/sil/?back=<?= e(rawurlencode($c['threadPath'] . '#post-' . $pid)) ?>" data-modal title="<?= __e('Kalıcı olarak sil') ?>"><?= __e('Kalıcı sil') ?></a>
    </span>
  </div>
  <div class="md-body" id="md-body-<?= $pid ?>" hidden><?= x_view('_post', ['c' => array_merge($c, ['plain' => true])]) ?></div>
</div>
