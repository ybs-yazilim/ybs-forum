<?php
/**
 * Hesabınız → Alınan tepkiler: kim hangi tepkiyle hangi mesajınıza tepki verdi (en yeni üstte), tür süzgeci + sayfalama.
 * @var array $rows @var array $pg @var array $types reaction_types (kimlik ⇒ satır) @var array $counts [tür ⇒ adet] @var int $total @var int $tur süzülen tür (0 = tümü)
 */
$url = fn(int $t, int $p = 1) => '/hesap/tepkiler/' . ($t || $p > 1 ? '?' . http_build_query(array_filter(['tur' => $t, 'sayfa' => $p > 1 ? $p : 0])) : '');
?>
<?php if ($total > 0): ?>
<div class="hs-tabs" role="navigation" aria-label="<?= __e('Tepki türleri') ?>">
  <a href="<?= e($url(0)) ?>"<?= !$tur ? ' class="on" aria-current="page"' : '' ?>><?= __e('Tümü') ?> <b><?= num($total) ?></b></a>
  <?php foreach ($types as $id => $t): if (empty($counts[$id])) continue; ?>
  <a href="<?= e($url((int)$id)) ?>"<?= $tur === (int)$id ? ' class="on" aria-current="page"' : '' ?> title="<?= e(__((string)$t['title'])) ?>"><?= e($t['emoji']) ?> <b><?= num((int)$counts[$id]) ?></b></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<section class="hs-card hs-lcard">
  <?php if (!$rows): ?><div class="hs-empty"><?= __e('Henüz bir tepki almadınız.') ?></div><?php endif; ?>
  <?php foreach ($rows as $r): $t = $types[(int)$r['reaction_id']] ?? ['emoji' => '👍', 'title' => __('Tepki')]; $who = (string)($r['username'] ?? ''); ?>
  <div class="hs-rx">
    <span class="hs-rx-av"><?= ui_avatar((int)($r['uid'] ?? 0), (int)($r['avatar_ver'] ?? 0), $who !== '' ? $who : __('Silinmiş üye'), 's', 's') ?></span>
    <div class="hs-rx-b">
      <div class="hs-rx-t"><?= __h('{kim}, {konu} konusundaki mesajınıza {tepki} tepkisi verdi.', [
        'kim' => $who !== '' ? '<a href="' . e(url_user(['username' => $who, 'id' => (int)$r['uid']])) . '"><b>' . e($who) . '</b></a>' : '<b>' . __e('Silinmiş üye') . '</b>',
        'konu' => '<a href="' . e(url_post((int)$r['post_id'])) . '">“' . e($r['ttitle']) . '”</a>',
        'tepki' => '<span class="hs-rx-e" title="' . e(__((string)$t['title'])) . '">' . e($t['emoji']) . ' ' . e(__((string)$t['title'])) . '</span>']) ?></div>
      <div class="hs-rx-s"><?= e(BBCode::plain((string)$r['message'], 140)) ?></div>
      <time datetime="<?= e(date('c', (int)$r['created_at'])) ?>"><?= e(ago((int)$r['created_at'])) ?></time>
    </div>
  </div>
  <?php endforeach; ?>
</section>
<?= pager($pg, fn($p) => $url($tur, $p)) ?>
