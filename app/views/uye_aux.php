<?php /** Üyeler dizini — sol alt kartlar: «Üye bul» (otomatik tamamlama) + «En yeni üyeler». $newest: [id, username, avatar_ver] */ ?>
<div class="uy-aux">
  <section class="uy-box"><h3><?= __e('Üye bul') ?></h3>
    <form method="get" action="<?= e(uye_dir_url('liste')) ?>" role="search"><label class="pf-sr" for="uy-find"><?= __e('Üye adı') ?></label>
      <input type="text" id="uy-find" name="q" placeholder="<?= __e('Ad…') ?>" maxlength="60" autocomplete="off" data-member-ac="go"></form></section>
  <?php if (!empty($newest)): ?><section class="uy-box"><h3><?= __e('En yeni üyeler') ?></h3>
    <div class="uy-new"><?php foreach ($newest as $m): ?><a href="<?= e(uye_url($m)) ?>" title="<?= e($m['username']) ?>"><?= ui_avatar((int)$m['id'], (int)$m['avatar_ver'], (string)$m['username'], 'm', 'm') ?></a><?php endforeach; ?></div></section><?php endif; ?>
</div>
