<?php
/**
 * Dosya yükleme alanı: sürükle-bırak, tıklayıp seç, panodan yapıştır, önizleme, tek tek kaldırma, boyut/uzantı denetimi (public/assets/dropzone.js).
 * JavaScript kapalıysa düz bir dosya seçici olarak çalışır. Formda enctype="multipart/form-data" olmalı; alan adı files[] (sunucu aynı).
 * Düzenleyici (editor.js) “Dosya ekle” düğmesiyle [data-dz-area]'ya tıklar; panodan/sürükleyerek gelen dosyaları `dz:add` olayıyla bu kutuya verir.
 */
$dzMax = max(1, (int)setting('max_attach_mb', '10')); $dzPer = max(1, (int)setting('attach_per_post', '10'));
$dzList = array_values(array_filter(array_map('trim', explode(',', strtolower((string)setting('attach_exts', 'pdf,jpg,png'))))));
?>
<div class="dz" data-dz data-max-mb="<?= $dzMax ?>" data-max-files="<?= $dzPer ?>" data-exts="<?= e(implode(',', $dzList)) ?>">
  <input type="file" name="files[]" multiple class="dz-input" aria-label="<?= __e('Dosya ekle') ?>">
  <div class="dz-area" data-dz-area tabindex="0" role="button" aria-label="<?= __e('Dosya eklemek için tıklayın ya da dosyaları buraya sürükleyin') ?>">
    <span class="dz-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30"><path fill="currentColor" d="M19.35 10.04A7.49 7.49 0 0 0 12 4C9.11 4 6.6 5.64 5.35 8.04A5.994 5.994 0 0 0 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96zM14 13v4h-4v-4H7l5-5 5 5h-3z"/></svg></span>
    <span class="dz-txt">
      <b class="dz-title" data-dz-title><?= __e('Dosyaları buraya sürükleyip bırakın') ?></b>
      <span class="dz-sub"><?= __e('ya da') ?> <span class="dz-btn"><?= __e('Bilgisayarınızdan seçin') ?></span><em class="dz-or">· <?= __e('panodan yapıştırabilirsiniz') ?></em></span>
      <small class="dz-meta"><span><?= __h('En fazla {boyut}', ['boyut' => '<b>' . $dzMax . ' MB</b>']) ?></span><span><?= __h('en çok {n}', ['n' => '<b>' . e(__n('{n} dosya', '{n} dosya', $dzPer)) . '</b>']) ?></span>
        <?php foreach (array_slice($dzList, 0, 8) as $x): ?><i class="dz-chip"><?= e($x) ?></i><?php endforeach; ?><?php if (count($dzList) > 8): ?><i class="dz-chip dz-more">+<?= count($dzList) - 8 ?></i><?php endif; ?></small>
    </span>
  </div>
  <div class="dz-bar" data-dz-bar hidden><span data-dz-count></span><button type="button" class="dz-clear" data-dz-clear><?= __e('Tümünü kaldır') ?></button></div>
  <ul class="dz-list" data-dz-list></ul>
  <div class="dz-prog" aria-hidden="true"><i></i></div>
  <div class="dz-msg" data-dz-msg role="status" aria-live="polite"></div>
</div>
