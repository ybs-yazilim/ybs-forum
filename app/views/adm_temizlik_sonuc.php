<?php
/** Üye temizliği — önceki işlemin sonuç kartı. $r: title · msg · done · names · skipped ([[no, ad, neden]]) · mode (silmede biçim sayıları). */
$skipped = $r['skipped'] ?? []; $names = $r['names'] ?? [];
?>
<section class="card ucl-result">
  <div class="card-h"><span><?= e($r['title'] ?? __('İşlem sonucu')) ?></span><span class="hint"><?= e(__('Bu kart yalnızca bir kez gösterilir.')) ?></span></div>
  <div class="card-b">
    <p><b><?= e((string)($r['msg'] ?? '')) ?></b></p>
<?php if (!empty($r['mode'])): ?>
    <p class="hint"><?= e(implode(' · ', array_map(fn($m, $c) => ['full' => __('tamamen silinen'), 'anonymized' => __('içeriği «Silinmiş üye» olarak saklanan'), 'content_deleted' => __('içeriği de silinen')][$m] . ': ' . $c, array_keys($r['mode']), $r['mode']))) ?></p>
<?php endif; ?>
<?php if ($names): ?><p class="hint"><?= e(__('İşlenenler:')) ?> <?= e(implode(', ', array_slice($names, 0, 30))) ?><?= count($names) >= 30 ? '…' : '' ?></p><?php endif; ?>
<?php if ($skipped): ?>
    <details open><summary><b><?= e(__n('{n} kayıt atlandı', '{n} kayıt atlandı', (int)($r['skipped_total'] ?? count($skipped)))) ?></b><?= (int)($r['skipped_total'] ?? 0) > count($skipped) ? ' <span class="hint">(' . e(__('ilk {n} gösteriliyor', ['n' => count($skipped)])) . ')</span>' : '' ?></summary>
      <ul class="ucl-skip"><?php foreach (array_slice($skipped, 0, 40) as [$sid, $sname, $why]): ?><li><b><?= e($sname) ?></b> — <?= e($why) ?></li><?php endforeach; ?></ul></details>
<?php endif; ?>
  </div>
</section>
