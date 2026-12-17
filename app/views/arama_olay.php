<?php
/** Etkinlik satırları (yalnızca <li> listesi): son aktivite / haber akışı sayfası ile «Daha fazla göster» yanıtı AYNI biçimi kullanır. @var array $items */
foreach ($items as $ev): $a = $ev['actor']; $st = (string)($ev['state'] ?? 'visible'); ?>
<li class="ar-ev ar-ev-<?= e($ev['type']) ?><?= $st === 'deleted' ? ' ar-del' : '' ?>" data-ev="<?= e($ev['type'] . ':' . $ev['id']) ?>">
  <?php if ($a['url'] !== ''): ?><a class="ar-ev-av" href="<?= e($a['url']) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar($a['id'], $a['av'], $a['name'], 's', 's') ?></a><?php else: ?><span class="ar-ev-av"><?= ui_avatar($a['id'], $a['av'], $a['name'], 's', 's') ?></span><?php endif; ?>
  <div class="ar-ev-b">
    <div class="ar-ev-t"><?= $ev['html'] ?><?php if ($st === 'moderated'): ?> <span class="prefix orange"><?= __e('Onay bekliyor') ?></span><?php elseif ($st === 'deleted'): ?> <span class="prefix red"><?= __e('Silindi') ?></span><?php endif; ?></div>
    <?php if ($ev['snip'] !== ''): ?><div class="ar-ev-s"><?= e($ev['snip']) ?></div><?php endif; ?>
    <div class="ar-ev-d"><?= ar_time((int)$ev['ts']) ?></div>
  </div>
</li>
<?php endforeach; ?>
