<?php
/** Bu konunun moderasyon günlüğü. $t · $rows (mod_log + username) · $back */
$lab = ['thread_delete' => __('Konu silindi (görünürlükten kaldırıldı)'), 'thread_hard_delete' => __('Konu kalıcı silindi'), 'thread_undelete' => __('Konu geri yüklendi'), 'thread_sabit' => __('Sabitleme değiştirildi'), 'thread_kilit' => __('Kilit değiştirildi'),
    'thread_onayla' => __('Konu onaylandı'), 'thread_tasi' => __('Konu taşındı'), 'thread_edit' => __('Başlık düzenlendi'), 'post_delete' => __('Mesaj silindi (görünürlükten kaldırıldı)'), 'post_hard_delete' => __('Mesaj kalıcı silindi'),
    'post_undelete' => __('Mesaj geri yüklendi'), 'post_edit' => __('Mesaj düzenlendi'), 'post_revert' => __('Mesaj eski sürüme döndürüldü'), 'post_approve' => __('Mesaj onaylandı'), 'post_unapprove' => __('Mesajın onayı kaldırıldı'), 'post_move' => __('Mesajlar taşındı')];
?>
<h2 class="modal-title"><?= __e('Moderatör eylemleri') ?></h2>
<div class="mdl-b">
  <p class="mdl-lead"><b><?= e($t['title']) ?></b></p>
  <?php if (!$rows): ?><p class="hint"><?= __e('Bu konu için kayıtlı moderatör eylemi yok.') ?></p>
  <?php else: ?><table class="mdl-tbl"><thead><tr><th><?= __e('Tarih') ?></th><th><?= __e('Moderatör') ?></th><th><?= __e('Eylem') ?></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td class="nw"><?= e(fdatetime((int)$r['created_at'])) ?></td><td><?= e((string)$r['username'] ?: '—') ?></td><td><?= e($lab[$r['action']] ?? $r['action']) ?><?= $r['detail'] !== '' ? '<div class="hint">' . e((string)$r['detail']) . '</div>' : '' ?></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
</div>
<div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Kapat') ?></a></div>
