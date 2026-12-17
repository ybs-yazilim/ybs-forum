<?php
/**
 * Profil sekmesi içeriği (sayfa içinde ve uye.js'in getirdiği parçada AYNI görünüm). $tab · $u · $me · $page · $items (true: yalnız «daha fazla göster» ile gelen yeni öğeler)
 * profil-mesajlari: $posts $cm $more $compose · aktivite: $events $more · gonderiler: $posts $more · hakkinda: $bd $fields $idents $identHidden $canMsg $location $site $about $sig $groups $trophies
 */
$base = url_user($u); $uid = (int)$u['id']; $name = (string)$u['username']; $items = !empty($items); $more = !empty($more);
$av = ui_avatar($uid, (int)$u['avatar_ver'], $name, 's', 's');
$time = fn(int $t) => '<time datetime="' . e(date('c', $t)) . '" title="' . e(fdatetime($t)) . '">' . e(ago($t)) . '</time>';
$link = fn(string $href, string $text) => '<a href="' . e($href) . '">' . e($text) . '</a>';
$me_link = '<a href="' . e($base) . '" data-nocard>' . e($name) . '</a>';        // sayfadaki üyenin kendi adı: hover kartı açılmaz (zaten onun profilindeyiz)
/** «Daha fazla göster» altlığı: JavaScript yokken aynı bağlantılar sayfa sayfa gezdirir. */
$foot = function (string $tabKey) use ($base, $page, $items, $more): string {
    if (!$more && ($items || $page < 2)) return '';
    $h = '<div class="pf-more">';
    if ($page > 1 && !$items) $h .= '<a class="btn ghost sm" rel="prev" href="' . e($base . '?sekme=' . $tabKey . ($page > 2 ? '&sayfa=' . ($page - 1) : '')) . '">' . __e('‹ Önceki') . '</a>';
    if ($more) $h .= '<a class="btn sm" rel="next" data-pf-more href="' . e($base . '?sekme=' . $tabKey . '&sayfa=' . ($page + 1)) . '">' . __e('Daha fazla göster') . '</a>';
    return $h . '</div>';
};

if ($tab === 'profil-mesajlari'):
    $list = x_view('uye_wall_list', ['u' => $u, 'me' => $me, 'posts' => $posts, 'cm' => $cm, 'more' => $more, 'page' => $page, 'items' => $items]);
    if ($items) { echo $list; return; } ?>
<div class="pf-wall">
  <?php if ($compose === 'yes'): ?>
  <form class="pf-compose" method="post" action="/members/<?= $uid ?>/duvar/" data-ajax data-done="pfpost"><?= csrf_field() ?>
    <span class="pf-compose-av"><?= ui_avatar((int)$me['id'], (int)$me['avatar_ver'], (string)$me['username'], 'm', 's') ?></span>
    <div class="pf-compose-box">
      <label class="pf-sr" for="pf-msg"><?= __e('Profil mesajı') ?></label>
      <textarea id="pf-msg" name="message" rows="1" maxlength="2000" placeholder="<?= __e('Bir şey yaz…') ?>" required></textarea>
      <div class="pf-compose-foot"><span class="hint"><?= __e('Ctrl + Enter ile gönderebilirsiniz.') ?></span><button type="submit" class="btn sm"><?= __e('Gönder') ?></button></div>
    </div>
  </form>
  <?php elseif ($compose === 'guest'): ?><div class="pf-note"><?= __h('Profile mesaj yazmak için {giris}.', ['giris' => '<a href="/giris/?git=' . urlencode($base) . '" data-auth>' . __e('giriş yapın') . '</a>']) ?></div>
  <?php elseif ($compose === 'private'): ?><div class="pf-note"><?= __e('Bu üyenin profiline yalnızca belirli kişiler mesaj yazabilir.') ?></div>
  <?php endif; ?>
  <?= $list ?>
</div>
<?php elseif ($tab === 'aktivite'):
    if (!$items): ?><div class="pf-block"><div class="pf-evs"><?php endif;
    foreach ($events as $ev):
        $who = $me_link;
        $tg = $ev['k'] === 'wall' || $ev['k'] === 'comment' ? ($ev['tid'] === $uid ? '' : $link(url_user(['username' => $ev['target'], 'id' => $ev['tid']]), $ev['target'])) : '';
        $text = match ($ev['k']) {
            'thread' => __h('{ad}, {konu} başlıklı konuyu başlattı.', ['ad' => $who, 'konu' => $link($ev['href'], $ev['title'])]),
            'reply' => __h('{ad}, {konu} başlıklı konuya cevap yazdı.', ['ad' => $who, 'konu' => $link($ev['href'], $ev['title'])]),
            'wall' => $tg === '' ? __h('{ad} kendi profiline bir mesaj yazdı.', ['ad' => $who]) : __h('{ad}, {hedef} adlı üyenin profiline bir mesaj yazdı.', ['ad' => $who, 'hedef' => $tg]),
            default => $tg === '' ? __h('{ad} kendi profilindeki bir mesaja yorum yazdı.', ['ad' => $who]) : __h('{ad}, {hedef} adlı üyenin profilindeki bir mesaja yorum yazdı.', ['ad' => $who, 'hedef' => $tg]),
        }; ?>
  <article class="pf-ev">
    <a class="pf-ev-av" href="<?= e($base) ?>" tabindex="-1" aria-hidden="true" data-nocard><?= $av ?></a>
    <div class="pf-ev-b">
      <div class="pf-ev-t"><?= $text ?></div>
      <?php if ($ev['snip'] !== ''): ?><div class="pf-ev-s"><?= e($ev['snip']) ?></div><?php endif; ?>
      <div class="pf-ev-d"><?= $time((int)$ev['at']) ?></div>
    </div>
  </article>
<?php endforeach;
    if (!$events && !$items): ?><div class="pf-empty"><?= __e('Henüz bir aktivite yok.') ?></div><?php endif;
    echo $foot('aktivite');
    if (!$items): ?></div></div><?php endif;

elseif ($tab === 'gonderiler'):
    if (!$items): ?><div class="pf-block"><div class="pf-evs"><?php endif;
    foreach ($posts as $p):
        $first = (int)$p['first_post_id'] === (int)$p['id']; $purl = url_post((int)$p['id']);
        $nd = url_node(['id' => (int)$p['nid'], 'type' => (string)$p['ntype'], 'slug' => (string)$p['nslug'], 'node_name' => (string)$p['nname'], 'title' => (string)$p['ntitle']]); ?>
  <article class="pf-ev pf-post">
    <a class="pf-ev-av" href="<?= e($base) ?>" tabindex="-1" aria-hidden="true" data-nocard><?= $av ?></a>
    <div class="pf-ev-b">
      <a class="pf-pt" href="<?= e($purl) ?>"><?= e($p['title']) ?></a>
      <div class="pf-ev-s"><?= e(uye_snippet((string)$p['message'])) ?></div>
      <div class="pf-pm"><a href="<?= e($base) ?>" data-nocard><?= e($name) ?></a><span aria-hidden="true">·</span><a href="<?= e($purl) ?>"><?= $first ? __e('Konu') : __e('Mesaj #{n}', ['n' => (int)$p['position'] + 1]) ?></a><span aria-hidden="true">·</span><?= $time((int)$p['created_at']) ?>
        <?php if ($first): ?><span aria-hidden="true">·</span><span><?= __e('Cevaplar: {n}', ['n' => num((int)$p['reply_count'])]) ?></span><?php endif; ?><span aria-hidden="true">·</span><span><?= __h('Forum: {forum}', ['forum' => '<a href="' . e($nd) . '">' . e($p['ntitle']) . '</a>']) ?></span></div>
    </div>
  </article>
<?php endforeach;
    if (!$posts && !$items): ?><div class="pf-empty"><?= __e('{ad} henüz mesaj yazmamış.', ['ad' => $name]) ?></div><?php endif;
    echo $foot('gonderiler');
    if (!$items): ?></div></div><?php endif;

else: /* hakkinda */ ?>
<div class="pf-block pf-about">
  <?php if ($bd || $fields || $location !== '' || $site !== '' || $groups): ?>
  <dl class="pf-kv">
    <?php if ($bd): ?><dt><?= __e('Doğum günü') ?></dt><dd><?= e($bd['text']) ?><?= $bd['age'] !== null ? ' <span class="hint">' . __e('(Yaş: {n})', ['n' => (int)$bd['age']]) . '</span>' : '' ?></dd><?php endif; ?>
    <?php if ($location !== ''): ?><dt><?= __e('Konum') ?></dt><dd><?= e($location) ?></dd><?php endif; ?>
    <?php if ($site !== ''): ?><dt><?= __e('Web sitesi') ?></dt><dd><a href="<?= e($site) ?>" rel="nofollow ugc noopener" target="_blank"><?= e(mb_strimwidth((string)preg_replace('~^https?://~i', '', $site), 0, 60, '…')) ?></a></dd><?php endif; ?>
    <?php foreach ($fields as [$ft, $fh]): ?><dt><?= e($ft) ?></dt><dd><?= $fh ?></dd><?php endforeach; ?>
    <?php if ($groups): ?><dt><?= __e('Kullanıcı grubu') ?></dt><dd><?= e(implode(', ', $groups)) ?></dd><?php endif; ?>
  </dl>
  <?php endif; ?>
  <?php if ($about !== ''): ?><h3 class="pf-sh"><?= __e('Hakkında') ?></h3><div class="pf-abt msg-body"><?= BBCode::render($about) ?></div><?php endif; ?>
  <?php if ($idents || $canMsg || $identHidden): ?>
  <h3 class="pf-sh"><?= __e('İletişim') ?></h3>
  <dl class="pf-kv">
    <?php foreach ($idents as [$ft, $fh]): ?><dt><?= e($ft) ?></dt><dd><?= $fh ?></dd><?php endforeach; ?>
    <?php if ($identHidden): ?><dt><?= __e('Kimlikler') ?></dt><dd><span class="hint"><?= __e('Bu üye iletişim bilgilerini yalnızca belirli kişilerle paylaşıyor.') ?></span></dd><?php endif; ?>
    <?php if ($canMsg): ?><dt><?= __e('Konuşma') ?></dt><dd><a href="/mesajlar/yeni/?kime=<?= urlencode($name) ?>"><?= __e('Konuşma başlat') ?></a></dd><?php endif; ?>
  </dl>
  <?php endif; ?>
  <?php if ($sig !== ''): ?><h3 class="pf-sh"><?= __e('İmza') ?></h3><div class="pf-sig msg-body"><?= BBCode::render($sig) ?></div><?php endif; ?>
  <h3 class="pf-sh"><?= __e('Geçerli ödüller') ?></h3>
  <?php if (!$trophies): ?><p class="hint pf-none"><?= __e('Henüz kazanılmış ödül yok.') ?></p>
  <?php else: ?><ul class="pf-tro">
    <?php foreach ($trophies as $t): ?><li><span class="pf-tro-n"><?= num((int)$t['points']) ?></span><span class="pf-tro-b"><b><?= e($t['title']) ?></b><?php if ((string)$t['description'] !== ''): ?><span><?= e($t['description']) ?></span><?php endif; ?></span><time class="pf-tro-d" datetime="<?= e(date('c', (int)$t['awarded_at'])) ?>"><?= e(fdate((int)$t['awarded_at'])) ?></time></li><?php endforeach; ?>
  </ul><?php endif; ?>
</div>
<?php endif; ?>
