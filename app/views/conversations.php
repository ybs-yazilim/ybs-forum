<?php
/**
 * Özel konuşmalar listesi (gelen kutusu): yıldız/okunmamış süzgeci, her satırda başlatan avatarı, katılımcılar, cevap sayısı ve son yanıt.
 * @var array $convs @var array $pg @var array $people @var array $users @var string $f
 */
$me = me();
$tab = fn(string $k, string $l) => '<a class="pm-tab' . ($f === $k ? ' on' : '') . '" href="/mesajlar/' . ($k !== '' ? '?f=' . $k : '') . '">' . $l . '</a>';
$av = fn(?array $u, string $fallback) => ui_avatar((int)($u['id'] ?? 0), (int)($u['avatar_ver'] ?? 0), (string)($u['username'] ?? $fallback), 'sm', 's');
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a></div>
<div class="pm-top"><h1 class="page"><?= __e('Özel konuşmalar') ?></h1><a class="btn pm-new-btn" href="/mesajlar/yeni/">✎ <?= __e('Konuşma başlat') ?></a></div>
<div class="pm-tabs"><?= $tab('', __e('Tümü')) ?><?= $tab('okunmamis', __e('Okunmamış')) ?><?= $tab('yildizli', __e('Yıldızlı')) ?></div>
<?php if ($pg['pages'] > 1): ?><?= pager($pg, fn($p) => '/mesajlar/?' . ($f !== '' ? "f=$f&" : '') . 'sayfa=' . $p) ?><?php endif; ?>
<section class="block pm-list">
<?php if (!$convs): ?><div class="empty"><?= $f === 'okunmamis' ? __e('Okunmamış konuşmanız yok.') : ($f === 'yildizli' ? __e('Yıldızlı konuşmanız yok.') : __e('Henüz özel konuşmanız yok. Bir üyeye mesaj göndermek için «Konuşma başlat» düğmesini kullanın.')) ?></div><?php endif; ?>
<?php foreach ($convs as $c):
    $unread = (int)$c['last_message_at'] > (int)$c['last_read_at'] && ((int)$c['last_user_id'] !== (int)$me['id'] || (int)$c['last_read_at'] === 0);
    $st = $users[(int)$c['user_id']] ?? ['id' => 0, 'username' => $c['username'], 'avatar_ver' => 0]; $lu = $users[(int)$c['last_user_id']] ?? ['id' => 0, 'username' => $c['last_username'], 'avatar_ver' => 0];
    $pp = $people[(int)$c['id']] ?? []; $names = array_map(fn($r) => (int)$r['id'] === (int)$me['id'] ? __('Siz') : $r['username'], array_slice($pp, 0, 4));
?>
  <article class="pm-row<?= $unread ? ' unread' : '' ?>">
    <a class="pm-av" href="/mesajlar/<?= (int)$c['id'] ?>/" tabindex="-1" aria-hidden="true"><?= $av($st, (string)$c['username']) ?></a>
    <div class="pm-mid">
      <a class="pm-t" href="/mesajlar/<?= (int)$c['id'] ?>/"><?php if ($c['starred']): ?><span class="pm-star" title="<?= __e('Yıldızlı') ?>">★</span> <?php endif; ?><?= e($c['title']) ?></a>
      <div class="pm-sub"><?= e($c['username']) ?> · <?= e(implode(', ', $names)) ?><?= count($pp) > 4 ? ' +' . (count($pp) - 4) : '' ?> · <?= e(fdate((int)$c['created_at'])) ?></div>
    </div>
    <div class="pm-stat"><div><span><?= __e('Cevaplar') ?></span><b><?= num((int)$c['reply_count']) ?></b></div><div><span><?= __e('Katılımcılar') ?></span><b><?= count($pp) ?></b></div></div>
    <div class="pm-last"><span class="d"><?= e(ago((int)$c['last_message_at'])) ?></span><span class="who"><a href="/mesajlar/<?= (int)$c['id'] ?>/"><?= e($c['last_username']) ?></a></span></div>
    <a class="pm-lav" href="/mesajlar/<?= (int)$c['id'] ?>/" tabindex="-1" aria-hidden="true"><?= $av($lu, (string)$c['last_username']) ?></a>
  </article>
<?php endforeach; ?>
</section>
<?php if ($pg['pages'] > 1): ?><?= pager($pg, fn($p) => '/mesajlar/?' . ($f !== '' ? "f=$f&" : '') . 'sayfa=' . $p) ?><?php endif; ?>
