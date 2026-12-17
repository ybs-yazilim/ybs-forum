<?php /** Hızlı düzenleme (mesaj gövdesinin yerinde editörü). $p · $message · $first (konu başlığı tam düzenleyicide) */ ?>
<form method="post" action="/posts/<?= (int)$p['id'] ?>/duzenle/" class="qe-form" data-ajax>
  <?= csrf_field() ?>
  <?php ob_start(); require __DIR__ . '/_editor.php'; echo str_replace('id="message"', 'id="qe-msg-' . (int)$p['id'] . '"', (string)ob_get_clean()); ?>
  <label class="qe-lbl" for="qe-why-<?= (int)$p['id'] ?>"><?= __e('Düzenleme nedeni') ?> <span class="hint"><?= __e('(isteğe bağlı)') ?></span></label>
  <input type="text" id="qe-why-<?= (int)$p['id'] ?>" name="edit_reason" maxlength="255" autocomplete="off" placeholder="<?= __e('Örn. yazım hatası düzeltildi') ?>">
  <div class="qe-act"><button type="submit" class="btn sm"><?= __e('Kaydet') ?></button><button type="button" class="btn sm ghost" data-qe-cancel><?= __e('Vazgeç') ?></button><a class="qe-full" href="/posts/<?= (int)$p['id'] ?>/duzenle/"><?= __e('Tam düzenleyici') ?><?= $first ? ' ' . __e('(başlık, önek)') : '' ?></a></div>
</form>
