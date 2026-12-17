<?php
/**
 * Tek mesaj kutusu — konu sayfası (thread.php) ve AJAX yanıtları (routes_x_moderasyon.php x_post_html) AYNI görünümü kullanır.
 * $c: p t a groups files rx myrx bookmarked rtypes me mod canWarn threadPath plain   ($plain: silinmiş mesaj yer tutucusunun içindeki salt okunur kopya)
 */
$p = $c['p']; $t = $c['t']; $a = $c['a']; $groups = $c['groups']; $files = $c['files']; $rx = $c['rx']; $myrx = $c['myrx']; $rtypes = $c['rtypes']; $me = $c['me']; $mod = $c['mod'];
$canWarn = $c['canWarn']; $plain = !empty($c['plain']); $pid = (int)$p['id']; $isFirst = (int)$t['first_post_id'] === $pid;
$inlined = [];
foreach ($files as $f) if (str_contains($p['message'], '[ATTACH') && preg_match('~\[attach[^\]]*\]\s*' . $f['id'] . '\s*\[/attach\]~i', $p['message'])) $inlined[$f['id']] = 1;
$loose = array_filter($files, fn($f) => !isset($inlined[$f['id']]));
$aurl = $a ? url_user($a) : '#';
$here = $c['threadPath'] . '#post-' . $pid; $bk = '?back=' . rawurlencode($here);
$dlv = ($me && !$plain) ? x_post_delete_level($me, $p) : '';
$canReply = $me && can('reply') && ($t['is_open'] || $mod);
?>
<article class="msg-box<?= $p['state'] === 'moderated' ? ' unapproved' : '' ?>"<?= $plain ? '' : ' id="post-' . $pid . '"' ?> data-post="<?= $pid ?>" data-pos="<?= (int)$p['position'] + 1 ?>" data-state="<?= e($p['state']) ?>">
  <aside class="user-col">
    <a href="<?= e($aurl) ?>"><?= ui_avatar((int)$p['user_id'], (int)($a['avatar_ver'] ?? 0), (string)($a['username'] ?? $p['username']), 'md', 'm') ?></a>
    <?php if ($a): ?>
      <a class="un" href="<?= e($aurl) ?>"><?= e($a['username']) ?></a>
      <?php $ut = user_title_for($a); if ($ut !== ''): ?><div class="ut"><?= e($ut) ?></div><?php endif; ?>
      <?php foreach (user_banners($a, $groups) as [$bt, $bs]): ?><span class="ubn <?= e($bs) ?>"><?= e($bt) ?></span><?php endforeach; ?>
    <?php else: ?><span class="un" style="color:var(--text)"><?= e($p['username'] ?: __('Silinmiş üye')) ?></span><?php endif; ?>
  </aside>
  <div class="msg-main">
    <div class="msg-head"><span><?= e(ago((int)$p['created_at'])) ?></span>
      <span class="acts">
      <?php if (!$plain): ?>
        <?php if ($me): ?><button type="button" class="ic-btn" data-copy-link="<?= e(site_url() . $here) ?>" title="<?= __e('Bağlantıyı kopyala') ?>" aria-label="<?= __e('Mesajın bağlantısını kopyala') ?>"><?= x_icon('share') ?></button>
        <?php else: ?><a class="ic-btn" href="<?= e(url_post($pid)) ?>" title="<?= __e('Bu mesajın bağlantısı') ?>" aria-label="<?= __e('Bu mesajın bağlantısı') ?>"><?= x_icon('share') ?></a><?php endif; ?>
        <?php if ($me && can('bookmark')): ?><form method="post" action="/posts/<?= $pid ?>/yerimi/" data-ajax data-done="bookmark" class="bm-form"><?= csrf_field() ?>
          <button class="ic-btn bm<?= $c['bookmarked'] ? ' on' : '' ?>" title="<?= $c['bookmarked'] ? __e('Yer imini kaldır') : __e('Yer imi ekle') ?>" aria-label="<?= __e('Yer imi') ?>" aria-pressed="<?= $c['bookmarked'] ? 'true' : 'false' ?>"><?= x_icon($c['bookmarked'] ? 'star-fill' : 'star') ?></button></form><?php endif; ?>
        <?php if ($p['state'] === 'visible'): ?><a class="pnum" href="<?= e(url_post($pid)) ?>">#<?= (int)$p['position'] + 1 ?></a><?php endif; ?>
      <?php endif; ?>
      </span></div>
    <?php if ($p['state'] === 'moderated'): ?><div class="flash err" style="margin:10px 14px 0"><?= __e('Bu mesaj onay bekliyor.') ?></div><?php endif; ?>
    <div class="msg-body"><?= apply_filters('post_html', BBCode::render($p['message'], array_column($files, null, 'id')), $p) ?></div>
    <?php if ((int)$p['edit_count'] > 0): ?><div class="msg-edited"><?= __e('Son düzenleme: {t}', ['t' => fdatetime((int)$p['edited_at'])]) ?><?= $p['edit_reason'] !== '' ? ' · ' . __e('Sebep: {r}', ['r' => $p['edit_reason']]) : '' ?></div><?php endif; ?>
    <?php if ($p['warning_message']): ?><?= warn_notice_html((string)$p['warning_message']) ?><?php endif; ?>
    <?php if ($loose): ?><div class="attach-list"><b><?= __e('Ekler ({n})', ['n' => count($loose)]) ?></b><div class="filegrid">
      <?php foreach ($loose as $f): ?><?= str_starts_with((string)$f['mime'], 'image/') ? attach_image_link((int)$f['id'], $f, false) : attach_file_link((int)$f['id'], $f, true) ?><?php endforeach; ?></div></div><?php endif; ?>
    <?php if ($a && signatures_visible(me()) && can('use_signature', $a) && trim((string)$a['signature']) !== ''): ?><div class="msg-sig"><?= BBCode::render($a['signature']) ?></div><?php endif; ?>
    <?= x_react_bar($rx, $rtypes) ?>
    <?php if ($me && !$plain): ?>
    <div class="msg-foot">
      <div class="mf-l">
        <?php if ($mod && !$isFirst): ?><label class="mod-sel" title="<?= __e('Denetleme için seçin') ?>"><input type="checkbox" value="<?= $pid ?>" data-inline-sel aria-label="<?= __e('Denetleme için seçin') ?>"></label><?php endif; ?>
        <?php if ((int)$me['id'] !== (int)$p['user_id'] && can('report')): ?><a href="/posts/<?= $pid ?>/bildir/" data-modal><?= __e('Bildir') ?></a><?php endif; ?>
        <?php if (edit_allowed($me, $p)): ?><a href="/posts/<?= $pid ?>/duzenle/" data-quick-edit="<?= $pid ?>"><?= __e('Düzenle') ?></a><?php endif; ?>
        <?php if ($mod && (int)$p['edit_count'] > 0): ?><a href="/posts/<?= $pid ?>/gecmis/" data-modal><?= __e('Geçmiş') ?></a><?php endif; ?>
        <?php if ($dlv !== '' && !($isFirst && !$mod)): ?><a href="<?= $isFirst ? '/threads/' . (int)$t['id'] . '/sil/' : '/posts/' . $pid . '/sil/' ?><?= e($bk) ?>" data-modal><?= __e('Sil') ?></a><?php endif; ?>
        <?php if ($mod): ?><a href="/posts/<?= $pid ?>/ip/" data-modal>IP</a><?php endif; ?>
        <?php if ($a && ($mod || $canWarn) && (int)$a['id'] !== (int)$me['id'] && ($mod || !($a['is_admin'] || $a['is_mod']))): ?><a href="/posts/<?= $pid ?>/warn/" data-modal><?= __e('Uyar') ?></a><?php endif; ?>
      </div>
      <div class="mf-r">
        <?php if (can('react')): ?><span style="position:relative"><button type="button" data-react="<?= $pid ?>" class="rbtn"><?= e(x_react_label($myrx ? ($rtypes[$myrx] ?? null) : null)) ?></button></span><?php endif; ?>
        <?php if ($canReply): ?><button type="button" class="mq" data-mquote="<?= $pid ?>" aria-pressed="false" title="<?= __e('Cevaba eklemek üzere bu mesajı alıntıya ekle') ?>"><?= __e('+ Alıntı') ?></button>
          <a href="/threads/<?= (int)$t['id'] ?>/cevap/?alinti=<?= $pid ?>" data-reply="<?= $pid ?>"><?= __e('Cevapla') ?></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</article>
