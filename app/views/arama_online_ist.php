<?php
/** «Kullanıcı istatistikleri» kutusu (yerinde yenilenir). @var int $total @var int $hidden @var int $window @var int $members @var bool $staff */ ?>
<div class="side-b" id="ar-online-stats"><h3><?= __e('Kullanıcı istatistikleri') ?></h3><div class="sb">
  <dl><dt><?= __e('Çevrimiçi üyeler:') ?></dt><dd><?= num($total) ?></dd>
  <?php if ($staff): ?><dt><?= __e('Görünmez (yalnızca yönetim):') ?></dt><dd><?= num($hidden) ?></dd><?php endif; ?>
  <dt><?= __e('Toplam üye:') ?></dt><dd><?= num($members) ?></dd></dl>
  <p class="hint ar-onhint"><?= e(__n('Son {n} dakika içinde etkin olan üyeler. Yalnızca giriş yapmış üyeler izlenir.', 'Son {n} dakika içinde etkin olan üyeler. Yalnızca giriş yapmış üyeler izlenir.', (int)$window)) ?></p>
</div></div>
