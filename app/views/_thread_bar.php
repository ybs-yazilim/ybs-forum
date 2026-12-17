<?php
/** Konu üstü sağ araç çubuğu: [denetim kipi] [Takip et] [••• Daha fazla seçenek] — AJAX ile yenilenen bölge: data-region="tbar". (x_thread_ctx değişkenleri) */
$id = (int)$t['id']; $items = [];
if ($canEdit) $items[] = ['m', __('Başlığı düzenle'), "/threads/$id/duzenle/"];
if ($mod) $items[] = ['p', $t['is_open'] ? __('Konuyu kilitle') : __('Kilidi aç'), "/threads/$id/kilit/"];
if ($canStick) $items[] = ['p', $t['sticky'] ? __('Sabitlemeyi kaldır') : __('Konuyu sabitle'), "/threads/$id/sabit/"];
if ($canApprove && $t['state'] === 'moderated') $items[] = ['p', __('Konuyu onayla'), "/threads/$id/onayla/"];
if ($mod) { $items[] = $t['state'] === 'deleted' ? ['p', __('Konuyu geri yükle'), "/threads/$id/geri-yukle/"] : ['m', __('Konuyu sil'), "/threads/$id/sil/"]; }
if ($mod) { $items[] = ['m', __('Konuyu taşı'), "/threads/$id/tasi/"]; if ((int)$t['user_id'] > 0) $items[] = ['m', __('Kullanıcıyı yasakla'), '/members/' . (int)$t['user_id'] . '/yasakla/']; $items[] = ['m', __('Moderatör eylemleri'), "/threads/$id/gunluk/"]; }
?>
<div class="thread-bar" data-region="tbar">
  <?php if ($mod): ?><button type="button" class="tb-btn tb-sel" data-ib-toggle aria-pressed="false" title="<?= __e('Denetim için seçilen öğe sayısı') ?>" aria-label="<?= __e('Denetim kipi: seçilen mesaj sayısı') ?>"><?= x_icon('check', 18) ?><span class="tb-n" data-ib-badge hidden>0</span></button><?php endif; ?>
  <?php if ($me): ?><form method="post" action="/threads/<?= $id ?>/izle/" data-ajax data-done="watch" class="tb-form"><?= csrf_field() ?>
    <button class="tb-btn tb-watch<?= $watching ? ' on' : '' ?>" aria-pressed="<?= $watching ? 'true' : 'false' ?>"><?= x_icon('eye', 17) ?> <span><?= $watching ? __e('Takibi bırak') : __e('Takip et') ?></span></button></form><?php endif; ?>
  <?php if ($items || $mod): ?>
  <details class="tools">
    <summary class="tb-btn" aria-label="<?= __e('Daha fazla seçenek') ?>" title="<?= __e('Daha fazla seçenek') ?>"><?= x_icon('dots', 18) ?></summary>
    <div class="tools-menu"><div class="tools-h"><?= __e('Daha fazla seçenek') ?></div>
      <?php foreach ($items as [$kind, $label, $href]): ?>
        <?php if ($kind === 'm'): ?><a class="tools-i" href="<?= e($href) ?>" data-modal><?= e($label) ?></a>
        <?php else: ?><form method="post" action="<?= e($href) ?>" data-ajax><?= csrf_field() ?><button class="tools-i"><?= e($label) ?></button></form><?php endif; ?>
      <?php endforeach; ?>
      <?php if ($mod): ?><button type="button" class="tools-i" data-ib-toggle aria-pressed="false"><span class="tools-cb" aria-hidden="true">☐</span> <?= __e('Denetleme için seç') ?></button><?php endif; ?>
    </div>
  </details>
  <?php endif; ?>
</div>
