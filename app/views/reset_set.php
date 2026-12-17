<?php /** @var string $tok */ ?>
<div class="card" style="max-width:460px;margin:30px auto"><div class="card-h"><?= __e('Yeni parola belirle') ?></div><div class="card-b">
  <form method="post" class="form"><?= csrf_field() ?>
    <label for="p"><?= __e('Yeni parola') ?></label><input id="p" name="password" type="password" required minlength="8" autocomplete="new-password" autofocus>
    <div class="hint"><?= __e('En az {n} karakter.', ['n' => 8]) ?></div><div style="margin-top:14px"><button class="btn"><?= __e('Kaydet') ?></button></div></form>
</div></div>
