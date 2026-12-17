<?php
/** Silme penceresi (XenForo «Mesajı sil» / «Konuyu sil»). $kind: post|thread|posts · $level: full|own|queue · $action · $author (bildirilecek yazar | null) · $already · $back · $count · $ids · $tid */
$isThread = $kind === 'thread'; $multi = $kind === 'posts'; $tid = (int)($tid ?? 0);
$hardNote = $isThread ? __('Bu seçeneğin seçilmesi, konuyu kalıcı olarak ve geri dönüşü olmayan bir şekilde silecektir.') : ($multi ? __('Bu seçeneğin seçilmesi, mesajları kalıcı olarak ve geri dönüşü olmayan bir şekilde silecektir.') : __('Bu seçeneğin seçilmesi, mesajı kalıcı olarak ve geri dönüşü olmayan bir şekilde silecektir.'));
// «{n} mesaj seçildi.» cümlesinde sayı kalın yazılır: {n} yerine geçici bir işaret konur, çoğul seçilir, işaret <b>sayı</b> ile değişir
$selN = fn(int $n): string => str_replace("\x01", '<b>' . $n . '</b>', e(__n('{n} mesaj seçildi.', '{n} mesaj seçildi.', $n, ['n' => "\x01"])));
?>
<h2 class="modal-title"><?= $isThread ? __e('Konuyu sil') : ($multi ? __e('Mesajları sil') : __e('Mesajı sil')) ?></h2>
<form method="post" action="<?= e($action) ?>" class="mdl-form mdl-del" data-ajax<?= $multi ? ' data-done="inline"' : '' ?>>
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
  <?php if ($multi): ?><input type="hidden" name="act" value="sil"><input type="hidden" name="tid" value="<?= $tid ?>"><?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= (int)$i ?>"><?php endforeach; ?><?php endif; ?>
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <?php if ($level === 'full'): ?>
      <?php if ($multi): ?><p class="mdl-lead"><?= $selN((int)$count) ?></p><?php endif; ?>
      <fieldset class="mdl-fs"><legend><?= __e('Silme türü:') ?></legend>
        <label class="mdl-opt"><input type="radio" name="mode" value="soft" data-del-mode<?= $already ? ' disabled' : ' checked' ?>> <span><?= __e('Sadece görünürlükten kaldır') ?></span></label>
        <div class="mdl-sub"><input type="text" name="reason" maxlength="255" placeholder="<?= __e('Sebep…') ?>" aria-label="<?= __e('Silme sebebi') ?>" autocomplete="off"<?= $already ? ' disabled' : '' ?>></div>
        <label class="mdl-opt"><input type="radio" name="mode" value="hard" data-del-mode<?= $already ? ' checked' : '' ?>> <span><?= __e('Kalıcı olarak sil') ?></span></label>
        <p class="mdl-hint mdl-sub"><?= e($hardNote) ?><?= $isThread ? ' ' . __e('Konudaki tüm mesajlar, ekler ve anket de silinir.') : '' ?></p>
      </fieldset>
      <?php if ($author): ?>
      <div class="mdl-notify">
        <label class="mdl-opt"><input type="checkbox" name="notify" value="1" data-del-notify> <span><?= $multi ? __e('Bu eylemi yazarlara bildir. Sebep:') : __e('Bu eylemi yazara bildir. Sebep:') ?></span></label>
        <input type="text" name="notify_reason" maxlength="150" placeholder="<?= __e('İsteğe bağlı') ?>" aria-label="<?= __e('Bildirim sebebi') ?>" autocomplete="off">
        <p class="mdl-hint"><?= __e('İçerik sahibi artık içeriği görüntüleyemese bile burada belirteceğiniz mesajı görebilecektir.') ?></p>
      </div>
      <?php endif; ?>
    <?php else: ?>
      <p class="mdl-lead"><?= $level === 'own' ? __e('Mesajınız yayından kaldırılacak.') : __e('Onay bekleyen mesaj yayından kaldırılacak.') ?></p>
      <label class="mdl-lbl" for="del-reason"><?= __e('Sebep') ?> <span class="hint"><?= __e('(isteğe bağlı)') ?></span></label>
      <input type="text" id="del-reason" name="reason" maxlength="255" placeholder="<?= __e('Sebep…') ?>" autocomplete="off">
    <?php endif; ?>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn danger"><?= x_icon('trash') ?> <?= __e('Sil') ?></button></div>
</form>
