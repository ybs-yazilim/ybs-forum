<?php
/**
 * Yıldırılan üyenin içerik formlarında gösterilen doğrulama sorusu ara sayfası (yönlendirme: public/index.php → before_dispatch → ucl_discourage_gate).
 * Yıldırma nedeni ASLA söylenmez; sayfa sıradan bir güvenlik doğrulaması gibi görünür. $q (soru) · $fields (özgün POST alanları [[ad, değer]]) · $err · $action.
 */
?>
<div class="card" style="max-width:520px;margin:40px auto"><div class="card-b">
  <h1 class="page" style="font-size:20px;margin:0 0 8px"><?= __e('Güvenlik doğrulaması') ?></h1>
  <p class="hint"><?= __e('Devam etmeden önce lütfen aşağıdaki soruyu yanıtlayın. Yazdıklarınız kaybolmaz.') ?></p>
  <?php if ($err): ?><div class="flash err"><?= __e('Doğrulama sorusunun cevabı yanlış. Lütfen tekrar deneyin.') ?></div><?php endif; ?>
  <form method="post" action="<?= e($action) ?>" autocomplete="off">
    <?= csrf_field() ?>
<?php foreach ($fields as [$name, $value]): ?>
    <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
    <label for="ucl-cap"><?= __e('Doğrulama') ?>: <b><?= e($q) ?> = ?</b></label>
    <input id="ucl-cap" name="ucl_cap" type="text" inputmode="numeric" required autocomplete="off" autofocus style="max-width:160px">
    <div style="margin-top:14px"><button class="btn"><?= __e('Devam') ?></button></div>
  </form>
</div></div>
