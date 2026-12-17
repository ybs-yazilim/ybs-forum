<?php /** @var array $p */ ?>
<h1 class="page"><?= __e('Mesajı bildir') ?></h1>
<div class="card"><div class="card-b"><b><?= e($p['title']) ?></b> — <?= e($p['username']) ?><div class="hint" style="margin-top:6px"><?= e(BBCode::plain($p['message'], 300)) ?></div></div></div>
<form method="post" class="form"><?= csrf_field() ?>
  <label for="r"><?= __e('Neden bildiriyorsunuz?') ?></label><textarea id="r" name="reason" style="min-height:120px" required></textarea>
  <div class="row" style="margin-top:12px"><button class="btn danger"><?= __e('Bildir') ?></button><a href="<?= e(url_post((int)$p['id'])) ?>"><?= __e('Vazgeç') ?></a></div>
</form>
