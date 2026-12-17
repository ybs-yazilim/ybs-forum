<?php
/**
 * Hesabınız → Yer imleri (eski /yer-imleri/): liste + yerinde kaldırma (POST /hesap/yer-imleri/ID/kaldir/). Yer imi EKLEME konu sayfasındaki yıldızdan (POST /posts/ID/yerimi/).
 * Kök öğe #hs-bmlist: işlem yanıtında yerinde yenilenir.
 * @var array $rows yer imi satırları (+ message, pname, title) @var array $pg sayfalama
 */
?>
<div id="hs-bmlist">
<section class="hs-card hs-lcard">
  <?php if (!$rows): ?><div class="hs-empty"><?= __e('Henüz yer imi eklemediniz. Bir mesajın altındaki yıldız simgesine tıklayarak yer imi ekleyebilirsiniz.') ?></div><?php endif; ?>
  <?php foreach ($rows as $r): ?>
  <div class="hs-bm" id="hs-bm-<?= (int)$r['post_id'] ?>">
    <div class="hs-bm-b">
      <a class="hs-bm-t" href="<?= e(url_post((int)$r['post_id'])) ?>"><?= e($r['title']) ?></a>
      <div class="hs-bm-s"><?= e(BBCode::plain((string)$r['message'], 200)) ?></div>
      <div class="hs-bm-m"><?= e(fdate((int)$r['created_at'])) ?><?= $r['pname'] !== '' ? ' · ' . e($r['pname']) : '' ?><?= trim((string)$r['note']) !== '' ? ' · <i>' . e($r['note']) . '</i>' : '' ?></div>
    </div>
    <form method="post" action="/hesap/yer-imleri/<?= (int)$r['post_id'] ?>/kaldir/" data-ajax><?= csrf_field() ?><input type="hidden" name="sayfa" value="<?= (int)$pg['page'] ?>"><button type="submit" class="btn sm ghost" title="<?= __e('Yer imini kaldır') ?>"><?= __e('Kaldır') ?></button></form>
  </div>
  <?php endforeach; ?>
</section>
<?= pager($pg, fn($p) => '/hesap/yer-imleri/?sayfa=' . $p) ?>
</div>
