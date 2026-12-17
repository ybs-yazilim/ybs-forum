<?php
/** Kenar çubuğu. Değişkenler: $sbKind ('home'|'page'), $stats, $online, $newMembers, $sharePath, $shareTitle */
$sbKind = $sbKind ?? 'home';
$sharePath = $sharePath ?? '/';
$shareTitle = $shareTitle ?? setting('board_title');
?>
<?php if ($sbKind === 'home' && !empty($stats)): ?>
<div class="side-b"><h3><?= __e('Forum istatistikleri') ?></h3><div class="sb"><dl>
  <dt><?= __e('Konular:') ?></dt><dd><?= num($stats['threads']) ?></dd>
  <dt><?= __e('Mesajlar:') ?></dt><dd><?= num($stats['posts']) ?></dd>
  <dt><?= __e('Kullanıcılar:') ?></dt><dd><?= num($stats['members']) ?></dd>
  <?php if (!empty($newest)): ?><dt><?= __e('Son üye:') ?></dt><dd><a href="<?= e(url_user($newest)) ?>"><?= e($newest['username']) ?></a></dd><?php endif; ?>
</dl></div></div>
<?php endif; ?>

<div class="side-b"><h3><?= __e('Sosyal ağlar') ?></h3><div class="sb"><div class="shares"><?= ui_share($sharePath, $shareTitle) ?></div></div></div>

<?php if ($sbKind === 'home' && !empty($online)): ?>
<div class="side-b"><h3><?= __e('Çevrimiçi üyeler ({n})', ['n' => count($online)]) ?></h3><div class="sb"><div class="mini-list">
  <?php foreach (array_slice($online, 0, 18) as $o): ?><a href="<?= e(url_user($o)) ?>"><?= ui_avatar((int)$o['id'], (int)$o['avatar_ver'], (string)$o['username'], 'xs', 's') ?><?= e($o['username']) ?></a><?php endforeach; ?>
</div></div></div>
<?php endif; ?>

<?php if ($sbKind === 'home' && !empty($newMembers)): ?>
<div class="side-b"><h3><?= __e('En yeni üyeler') ?></h3><div class="sb"><div class="mini-av">
  <?php foreach ($newMembers as $m): ?><a href="<?= e(url_user($m)) ?>" title="<?= e($m['username']) ?>"><?= ui_avatar((int)$m['id'], (int)$m['avatar_ver'], (string)$m['username'], 'm', 'm') ?></a><?php endforeach; ?>
</div></div></div>
<?php endif; ?>

<?= slot_mark('ad_slot', 'sidebar_bottom') ?>
