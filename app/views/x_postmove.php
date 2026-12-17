<?php /** Seçili mesajları taşı. $ids · $back */ ?>
<h2 class="modal-title"><?= __e('Mesajları taşı') ?></h2>
<form method="post" action="/posts/toplu/tasi/" class="mdl-form" data-ajax data-done="inline">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="tid" value="<?= (int)($tid ?? 0) ?>">
  <?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= (int)$i ?>"><?php endforeach; ?>
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <p class="mdl-lead"><?= str_replace("\x01", '<b>' . count($ids) . '</b>', e(__n('{n} mesaj seçildi.', '{n} mesaj seçildi.', count($ids), ['n' => "\x01"]))) ?> <?= __e('Bir konunun ilk mesajı taşınamaz (atlanır).') ?></p>
    <label class="mdl-opt"><input type="radio" name="target" value="old" checked data-pm-target> <span><?= __e('Var olan bir konuya taşı') ?></span></label>
    <div class="mdl-sub"><input type="text" name="thread" placeholder="<?= __e('Konu adresi ya da numarası') ?>" aria-label="<?= __e('Hedef konu') ?>" autocomplete="off"></div>
    <label class="mdl-opt"><input type="radio" name="target" value="new" data-pm-target> <span><?= __e('Yeni konu oluştur') ?></span></label>
    <div class="mdl-sub"><input type="text" name="title" maxlength="150" placeholder="<?= __e('Yeni konunun başlığı') ?>" aria-label="<?= __e('Yeni konu başlığı') ?>" autocomplete="off"></div>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn"><?= __e('Taşı') ?></button></div>
</form>
