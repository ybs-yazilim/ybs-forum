<?php
/** «Yeni mesajlar» süzgeç çubuğu: seçili süzgeçler (✕ ile kaldırılır) + «Filtreler» açılır formu. @var array $f @var string[] $chips */
$days = ['1' => N_('Son 1 gün'), '7' => N_('Son 1 hafta'), '30' => N_('Son 1 ay'), '365' => N_('Son 1 yıl')];
?>
<div class="ar-filterbar">
  <div class="ar-chips"><span class="ar-flbl"><?= __e('Seçenekler:') ?></span><?php foreach ($chips as $c): ?> <?= $c ?><?php endforeach; ?><?php if (!$chips): ?> <span class="ar-none"><?= __e('süzgeç yok') ?></span><?php endif; ?></div>
  <details class="ar-dd ar-filters"><summary><?= __e('Filtreler') ?> <span aria-hidden="true">▾</span></summary>
    <form class="ar-dd-menu ar-fform" method="get" action="/son-mesajlar/">
      <div class="ar-dd-h"><?= __e('Konuları süz') ?></div>
      <label class="ar-chk"><input type="checkbox" name="tur" value="tum"<?= $f['all'] ? ' checked' : '' ?>> <?= __e('Okunmuş konuları da göster') ?></label>
      <?php if (me()): ?><label class="ar-chk"><input type="checkbox" name="izlenen" value="1"<?= $f['watched'] ? ' checked' : '' ?>> <?= __e('Yalnızca izlediğim konular') ?></label><?php endif; ?>
      <label for="ar-ff"><?= __e('Forum:') ?></label>
      <select id="ar-ff" name="forum"><option value=""><?= __e('Tüm forumlar') ?></option><?= ar_forum_options($f['forum'] ? [$f['forum']] : []) ?></select>
      <label for="ar-fg"><?= __e('Son güncelleme:') ?></label>
      <select id="ar-fg" name="gun"><option value=""><?= __e('Herhangi bir zaman') ?></option><?php foreach ($days as $k => $l): ?><option value="<?= $k ?>"<?= (string)$f['days'] === (string)$k ? ' selected' : '' ?>><?= __e($l) ?></option><?php endforeach; ?></select>
      <label for="ar-fb"><?= __e('Konuyu başlatan:') ?></label>
      <input type="text" id="ar-fb" name="baslatan" value="<?= e($f['starter']) ?>" maxlength="60" placeholder="<?= __e('Üye adı') ?>" autocomplete="off">
      <div class="ar-dd-f"><button class="btn sm"><?= __e('Filtrele') ?></button> <a class="btn ghost sm" href="/son-mesajlar/"><?= __e('Sıfırla') ?></a></div>
    </form>
  </details>
</div>
