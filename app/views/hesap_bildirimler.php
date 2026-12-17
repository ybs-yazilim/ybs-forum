<?php
/**
 * Hesabınız → Bildirimler (eski /bildirimler/): okunmamış satırlar boyalı, «Okundu say» yerinde, sayfalama. Metinler alert_text() (routes_social.php).
 * @var array $alerts bildirim satırları (+ avatar_ver) @var array $pg sayfalama
 */
$unread = 0; foreach ($alerts as $a) if (!(int)$a['read_at']) $unread++;
?>
<div class="hs-bar">
  <a class="hs-lnk" href="/hesap/tercihler/"><?= __e('Bildirim tercihleri') ?></a>
  <form method="post" action="/hesap/bildirimler/okundu/" data-ajax data-done="hs-alerts-read"><?= csrf_field() ?><input type="hidden" name="back" value="/hesap/bildirimler/<?= $pg['page'] > 1 ? '?sayfa=' . (int)$pg['page'] : '' ?>"><button type="submit" class="btn ghost sm"><?= __e('Okundu say') ?></button></form>
</div>
<section class="hs-card hs-alist" id="hs-alerts" data-hs-seen="<?= $unread ?>">
  <?php if (!$alerts): ?><div class="hs-empty"><?= __e('Henüz bildiriminiz yok.') ?></div><?php endif; ?>
  <?php foreach ($alerts as $a): [$html, $href] = alert_text($a); ?>
  <div class="hs-al<?= (int)$a['read_at'] ? '' : ' unread' ?>">
    <a class="hs-al-av" href="<?= e((int)$a['from_user_id'] ? url_user(['username' => (string)$a['from_username'], 'id' => (int)$a['from_user_id']]) : $href) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar((int)$a['from_user_id'], (int)($a['avatar_ver'] ?? 0), (string)$a['from_username'], 's', 's') ?></a>
    <div class="hs-al-b"><a class="hs-al-t" href="<?= e($href) ?>"><?= $html ?></a><time datetime="<?= e(date('c', (int)$a['created_at'])) ?>"><?= e(ago((int)$a['created_at'])) ?></time></div>
  </div>
  <?php endforeach; ?>
</section>
<?= pager($pg, fn($p) => '/hesap/bildirimler/?sayfa=' . $p) ?>
