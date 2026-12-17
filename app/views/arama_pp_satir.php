<?php
/** Tek profil mesajı kartı (XenForo «Yeni profil mesajları»): sol sütunda yazarın avatarı, sağda ad · tarih, metin, altta yorum bağlantısı. @var array $r */
$a = ar_actor($r); $o = ['id' => (int)$r['profile_user_id'], 'username' => (string)$r['oname']]; $ou = url_user($o); $anchor = $ou . '#profil-mesaji-' . (int)$r['id'];
$other = (int)$r['profile_user_id'] !== (int)$r['user_id'];
?>
<article class="ar-pp" id="profil-mesaji-<?= (int)$r['id'] ?>">
  <div class="ar-pp-av"><?php if ($a['url'] !== ''): ?><a href="<?= e($a['url']) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar($a['id'], $a['av'], $a['name'], 'm', 'm') ?></a><?php else: ?><?= ui_avatar($a['id'], $a['av'], $a['name'], 'm', 'm') ?><?php endif; ?></div>
  <div class="ar-pp-b">
    <div class="ar-pp-h"><?= ar_actor_link($a) ?><?php if ($other): ?> <span class="ar-pp-to" aria-label="<?= __e('profiline yazdı') ?>">→ <a href="<?= e($ou) ?>"><?= e($r['oname']) ?></a></span><?php endif; ?> <span class="ar-sep">·</span> <a class="ar-pp-d" href="<?= e($anchor) ?>"><?= ar_time((int)$r['created_at']) ?></a></div>
    <div class="ar-pp-t"><?= BBCode::render((string)$r['message']) ?></div>
    <div class="ar-pp-f"><a class="ar-pp-cm" href="<?= e($anchor) ?>"><?= (int)$r['comments'] > 0 ? e(__n('{n} yorum', '{n} yorum', (int)$r['comments'])) : __e('Yorum yok') ?></a><a class="ar-pp-w" href="<?= e($anchor) ?>"><?= __e('Bir yorum yaz…') ?></a></div>
  </div>
</article>
