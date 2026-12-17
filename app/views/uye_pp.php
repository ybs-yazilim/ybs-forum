<?php
/**
 * Tek profil mesajı + yorumları. Sayfa ve AJAX yanıtları (yorum yazılınca/silinince kutu bütünüyle yenilenir) AYNI görünümü kullanır.
 * @var array $pp (profile_posts + avatar_ver) @var array $comments (profile_post_comments + avatar_ver) @var array $u profil sahibi @var ?array $me
 */
$ppid = (int)$pp['id']; $owner = (int)$u['id']; $aid = (int)$pp['user_id'];
$aurl = $aid > 0 ? url_user(['username' => (string)$pp['username'], 'id' => $aid]) : '';
$canDel = $me && uye_can_delete($me, $aid, $owner);
$canCm = $me && can('profile_post') && privacy_allows($me, $u, 'priv_post_profile');
$old = max(0, count($comments) - 3); $ign = $aid > 0 && isset(uye_ignored()[$aid]);
$one = function (array $c) use ($me, $owner, $u): string {
    $cid = (int)$c['id']; $cu = (int)$c['user_id']; $cl = $cu > 0 ? url_user(['username' => (string)$c['username'], 'id' => $cu]) : '';
    $del = $me && uye_can_delete($me, $cu, $owner)
        ? '<form class="pp-del" method="post" action="/members/duvar/yorum/' . $cid . '/sil/" data-ajax data-confirm="' . __e('Bu yorum silinsin mi?') . '">' . csrf_field() . '<button type="submit" class="pp-x" title="' . __e('Yorumu sil') . '" aria-label="' . __e('Yorumu sil') . '">' . x_icon('trash', 14) . '</button></form>' : '';
    $hide = $cu > 0 && isset(uye_ignored()[$cu]);
    return '<div class="pc" id="pc-' . $cid . '"><span class="pc-av">' . ($cl !== '' ? '<a href="' . e($cl) . '" tabindex="-1" aria-hidden="true">' : '') . ui_avatar($cu, (int)($c['avatar_ver'] ?? 0), (string)$c['username'], 'xs', 's') . ($cl !== '' ? '</a>' : '') . '</span>'
        . '<div class="pc-b"><div class="pc-h">' . ($cl !== '' ? '<a class="pc-un" href="' . e($cl) . '">' . e($c['username']) . '</a>' : '<span class="pc-un">' . e($c['username'] ?: __('Silinmiş üye')) . '</span>')
        . '<time class="pc-t" datetime="' . e(date('c', (int)$c['created_at'])) . '" title="' . e(fdatetime((int)$c['created_at'])) . '">' . e(ago((int)$c['created_at'])) . '</time>' . $del . '</div>'
        . ($hide ? '<details class="pp-ign"><summary>' . __e('Yok saydığınız üyenin yorumu gizlendi · göster') . '</summary>' : '') . '<div class="pc-m">' . BBCode::render((string)$c['message']) . '</div>' . ($hide ? '</details>' : '') . '</div></div>';
};
?>
<article class="pp" id="pp-<?= $ppid ?>" data-pp="<?= $ppid ?>">
  <span class="pp-av"><?php if ($aurl !== ''): ?><a href="<?= e($aurl) ?>" tabindex="-1" aria-hidden="true"><?php endif; ?><?= ui_avatar($aid, (int)($pp['avatar_ver'] ?? 0), (string)$pp['username'], 'm', 's') ?><?php if ($aurl !== ''): ?></a><?php endif; ?></span>
  <div class="pp-main">
    <div class="pp-head">
      <?php if ($aurl !== ''): ?><a class="pp-un" href="<?= e($aurl) ?>"><?= e($pp['username']) ?></a><?php else: ?><span class="pp-un"><?= e($pp['username'] ?: __('Silinmiş üye')) ?></span><?php endif; ?>
      <time class="pp-t" datetime="<?= e(date('c', (int)$pp['created_at'])) ?>" title="<?= e(fdatetime((int)$pp['created_at'])) ?>"><?= e(ago((int)$pp['created_at'])) ?></time>
      <?php if ($canDel): ?><form class="pp-del" method="post" action="/members/duvar/<?= $ppid ?>/sil/" data-ajax data-confirm="<?= __e('Bu profil mesajı (yorumlarıyla birlikte) silinsin mi?') ?>"><?= csrf_field() ?>
        <button type="submit" class="pp-x" title="<?= __e('Profil mesajını sil') ?>" aria-label="<?= __e('Profil mesajını sil') ?>"><?= x_icon('trash', 15) ?></button></form><?php endif; ?>
    </div>
    <?php if ($ign): ?><details class="pp-ign"><summary><?= __e('Yok saydığınız üyenin mesajı gizlendi · göster') ?></summary><?php endif; ?>
    <div class="pp-body"><?= BBCode::render((string)$pp['message']) ?></div>
    <?php if ($ign): ?></details><?php endif; ?>
    <?php if ($comments || $canCm): ?><div class="pp-cm">
      <?php if ($old > 0): ?><details class="pp-older"><summary><?= e(__n('Önceki {n} yorumu göster', 'Önceki {n} yorumu göster', $old)) ?></summary><?php foreach (array_slice($comments, 0, $old) as $c) echo $one($c); ?></details><?php endif; ?>
      <?php foreach (array_slice($comments, $old) as $c) echo $one($c); ?>
      <?php if ($canCm): ?><form class="pp-cform" method="post" action="/members/duvar/<?= $ppid ?>/yorum/" data-ajax data-done="pfcomment"><?= csrf_field() ?>
        <span class="pc-av"><?= ui_avatar((int)$me['id'], (int)$me['avatar_ver'], (string)$me['username'], 'xs', 's') ?></span>
        <label class="pf-sr" for="pc-in-<?= $ppid ?>"><?= __e('Yorum yaz') ?></label>
        <input type="text" id="pc-in-<?= $ppid ?>" name="message" maxlength="1000" placeholder="<?= __e('Yorum yaz…') ?>" autocomplete="off" required>
        <button type="submit" class="btn sm"><?= __e('Yorum yap') ?></button></form><?php endif; ?>
    </div><?php endif; ?>
  </div>
</article>
