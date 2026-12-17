<?php
/** Konu listesi bölgesi (#ar-list): sayfa ve «Okundu say» yanıtı (yerinde değişim) AYNI parçayı kullanır. @var array $threads @var array $pg @var array $prefixes @var string $emptyMsg @var string $note @var callable $pageUrl */ ?>
<div id="ar-list" data-region="ar-list">
  <?= pager($pg, $pageUrl) ?>
  <section class="block ar-hubblock">
    <?php if ($note !== ''): ?><div class="ar-info"><?= e($note) ?></div><?php endif; ?>
    <?php if (!$threads): ?><div class="empty"><?= e($emptyMsg) ?></div><?php endif; ?>
    <?php foreach ($threads as $t) echo ui_thread_row($t, $prefixes, true); ?>
  </section>
  <?= pager($pg, $pageUrl) ?>
</div>
