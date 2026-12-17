<?php /** @var int $code @var string $msg */ ?>
<div class="card" style="max-width:560px;margin:40px auto;text-align:center"><div class="card-b" style="padding:40px">
  <div style="font-size:64px;font-weight:700;color:var(--c4)"><?= (int)$code ?></div>
  <p><?= e($msg) ?></p><a class="btn" href="/"><?= __e('Ana sayfaya dön') ?></a>
</div></div>
