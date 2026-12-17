<?php /** Konu şeritleri (silinmiş / onay bekliyor) — AJAX ile yenilenen bölge: data-region="banner". */ ?>
<div class="thread-banners" data-region="banner">
<?php if ($t['state'] === 'deleted' && $mod): ?>
  <div class="tbanner del" role="status">
    <span class="md-ic"><?= x_icon('trash', 20) ?></span>
    <span class="tb-txt"><b><?= __e('Bu konu silindi.') ?></b>
      <?php if ((int)$t['deleted_by'] > 0 || (int)$t['deleted_at'] > 0): ?><?= __h('Silen {u}', ['u' => '<b>' . e($delBy !== '' ? $delBy : __('bilinmiyor')) . '</b>']) ?> · <?= e(fdate((int)$t['deleted_at'])) ?><?= $t['delete_reason'] !== '' ? ' · ' . __e('Sebep: {r}', ['r' => $t['delete_reason']]) : '' ?><?php endif; ?></span>
    <span class="md-acts">
      <form method="post" action="/threads/<?= (int)$t['id'] ?>/geri-yukle/" data-ajax class="md-form"><?= csrf_field() ?><button class="md-btn md-undo"><?= __e('Geri yükle') ?></button></form>
      <a class="md-btn" href="/threads/<?= (int)$t['id'] ?>/sil/" data-modal title="<?= __e('Kalıcı olarak sil') ?>"><?= __e('Kalıcı sil') ?></a>
    </span>
  </div>
<?php endif; ?>
<?php if ($t['state'] === 'moderated'): ?><div class="tbanner wait" role="status"><span class="tb-txt"><b><?= __e('Bu konu onay bekliyor.') ?></b> <?= __e('Onaylanana kadar yalnızca yazarı ve moderatörler görebilir.') ?></span></div><?php endif; ?>
</div>
