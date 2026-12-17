<?php
/**
 * Özel konuşma sayfası (XenForo «Özel konuşmalar» düzeni): başlık + katılımcılar, işlem çubuğu (yıldız / okunmadı say / ayrıl), mesajlar (konu sayfasıyla aynı kutu biçimi),
 * yanıt kutusu ve sağda «Konuşma bilgisi» + «Katılımcılar» (davet). İşlemler form[data-ajax] ile yerinde çalışır (ajax.js).
 * @var array $c @var array $msgs @var array $authors @var array $groups @var array $attach @var array $pg @var array $cu @var string $message @var int $lastRead @var array $stats
 */
$me = me(); $cid = (int)$c['id']; $starter = one('SELECT * FROM users WHERE id=?', [$c['user_id']]);
$people = all("SELECT u.id,u.username FROM conversation_users cu JOIN users u ON u.id=cu.user_id WHERE cu.conversation_id=? AND cu.state<>'deleted_ignored' ORDER BY (u.id=?) DESC, u.username", [$cid, $c['user_id']]);
$lastU = (int)$c['last_user_id'] ? one('SELECT id,username FROM users WHERE id=?', [$c['last_user_id']]) : null;
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/mesajlar/"><?= __e('Özel konuşmalar') ?></a></div>
<h1 class="page pm-title"><?= e($c['title']) ?></h1>
<div class="pm-meta"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M16 11c1.7 0 3-1.3 3-3s-1.3-3-3-3-3 1.3-3 3 1.3 3 3 3zm-8 0c1.7 0 3-1.3 3-3S9.7 5 8 5 5 6.3 5 8s1.3 3 3 3zm0 2c-2.3 0-7 1.2-7 3.5V19h14v-2.5C15 14.2 10.3 13 8 13zm8 0c-.3 0-.6 0-1 .1 1.2.8 2 1.9 2 3.4V19h6v-2.5c0-2.3-4.7-3.5-7-3.5z"/></svg>
  <span><?php foreach ($people as $i => $pp): ?><?= $i ? ', ' : '' ?><a href="<?= e(url_user($pp)) ?>"><?= e($pp['username']) ?></a><?php endforeach; ?> · <?= e(fdate((int)$c['created_at'])) ?></span></div>

<div class="pm-bar">
  <?= pm_star_html($cid, (bool)$cu['starred']) ?>
  <form class="pm-act" method="post" action="/mesajlar/<?= $cid ?>/okunmadi/" data-ajax><?= csrf_field() ?><button type="submit" title="<?= __e('Bu konuşmayı okunmamış olarak işaretle') ?>"><?= __e('Okunmadı say') ?></button></form>
  <form class="pm-act" method="post" action="/mesajlar/<?= $cid ?>/ayril/" data-ajax data-confirm="<?= __e('Bu konuşmadan ayrılıyorsunuz; listenizden kaldırılır. Devam edilsin mi?') ?>"><?= csrf_field() ?><button type="submit" class="danger" title="<?= __e('Konuşmayı listenizden kaldırır') ?>"><?= __e('Konuşmadan ayrıl') ?></button></form>
</div>

<div class="pm-layout">
  <div class="pm-main">
    <?php if ($pg['pages'] > 1): ?><?= pager($pg, fn($p) => "/mesajlar/$cid/?sayfa=$p") ?><?php endif; ?>
    <section class="block msgs" id="pm-msgs">
    <?php foreach ($msgs as $i => $m):
        $a = $authors[$m['user_id']] ?? null; $files = $attach[$m['id']] ?? []; $aurl = $a ? url_user($a) : '#';
        $n = (int)$pg['offset'] + $i + 1; $new = (int)$m['created_at'] > $lastRead && (int)$m['user_id'] !== (int)$me['id'];
    ?>
      <article class="msg-box<?= $new ? ' is-new' : '' ?>" id="pm-<?= (int)$m['id'] ?>">
        <aside class="user-col">
          <a href="<?= e($aurl) ?>"><?= ui_avatar((int)$m['user_id'], (int)($a['avatar_ver'] ?? 0), (string)($a['username'] ?? $m['username']), 'md', 'm') ?></a>
          <?php if ($a): ?>
            <a class="un" href="<?= e($aurl) ?>"><?= e($a['username']) ?></a>
            <?php $ut = user_title_for($a); if ($ut !== ''): ?><div class="ut"><?= e($ut) ?></div><?php endif; ?>
            <?php foreach (user_banners($a, $groups) as [$bt, $bs]): ?><span class="ubn <?= e($bs) ?>"><?= e($bt) ?></span><?php endforeach; ?>
          <?php else: ?><span class="un" style="color:var(--text)"><?= e($m['username'] ?: __('Silinmiş üye')) ?></span><?php endif; ?>
        </aside>
        <div class="msg-main">
          <div class="msg-head"><span><?= e(ago((int)$m['created_at'])) ?><?= $new ? ' <b class="pm-newb">' . __e('Yeni') . '</b>' : '' ?></span><span class="acts"><a class="pnum" href="/mesajlar/<?= $cid ?>/<?= $pg['pages'] > 1 ? '?sayfa=' . (int)$pg['page'] : '' ?>#pm-<?= (int)$m['id'] ?>">#<?= $n ?></a></span></div>
          <div class="msg-body"><?= BBCode::render($m['message'], array_column($files, null, 'id')) ?></div>
          <?php if ($files): ?><div class="attach-list"><b><?= __e('Ekler ({n})', ['n' => count($files)]) ?></b><div class="filegrid"><?php foreach ($files as $f): ?><?= str_starts_with((string)$f['mime'], 'image/') ? attach_image_link((int)$f['id'], $f, false) : attach_file_link((int)$f['id'], $f, true) ?><?php endforeach; ?></div></div><?php endif; ?>
          <div class="msg-foot"><div class="mf-l"></div>
            <div class="mf-r"><?php if ($c['is_open']): ?><a href="/mesajlar/<?= $cid ?>/?<?= $pg['pages'] > 1 ? 'sayfa=' . (int)$pg['page'] . '&amp;' : '' ?>alinti=<?= (int)$m['id'] ?>#cevap" title="<?= __e('Bu mesajı alıntılayarak yanıtla') ?>"><?= __e('+ Alıntı') ?></a><a href="#cevap" data-pm-reply><?= __e('Cevapla') ?></a><?php endif; ?></div></div>
        </div>
      </article>
    <?php endforeach; ?>
    </section>
    <?php if ($pg['pages'] > 1): ?><?= pager($pg, fn($p) => "/mesajlar/$cid/?sayfa=$p") ?><?php endif; ?>
    <span id="son"></span>

    <?php if ($c['is_open']): ?>
    <section class="block pm-reply" id="cevap">
      <div class="pm-reply-av"><?= ui_avatar((int)$me['id'], (int)$me['avatar_ver'], (string)$me['username'], 'md', 'm') ?></div>
      <form method="post" action="/mesajlar/<?= $cid ?>/cevap/" enctype="multipart/form-data" class="pm-reply-form"><?= csrf_field() ?>
        <?php require __DIR__ . '/_editor.php'; ?>
        <?php if (can('upload') || is_mod()) require __DIR__ . '/_dropzone.php'; ?>
        <div class="pm-reply-foot"><button type="submit" class="btn pm-send"><?= __e('Cevap yaz') ?></button></div>
      </form>
    </section>
    <?php else: ?><div class="pm-locked">🔒 <?= __e('Bu konuşma kilitli; artık yanıt yazılamaz.') ?></div><?php endif; ?>
  </div>

  <aside class="pm-side">
    <section class="card pm-side-card"><div class="card-h"><?= __e('Konuşma bilgisi') ?></div><div class="pm-side-b">
      <dl class="pm-info">
        <dt><?= __e('Katılımcılar') ?></dt><dd><?= (int)$stats['people'] ?></dd>
        <dt><?= __e('Cevaplar') ?></dt><dd><?= (int)$stats['replies'] ?></dd>
        <dt><?= __e('Son yanıt tarihi') ?></dt><dd><?= e(fdate((int)$c['last_message_at'])) ?></dd>
        <?php if ($lastU): ?><dt><?= __e('Son cevap') ?></dt><dd><a href="<?= e(url_user($lastU)) ?>"><?= e($lastU['username']) ?></a></dd><?php endif; ?>
      </dl></div></section>
    <section class="card pm-side-card"><div class="card-h"><?= __e('Konuşma katılımcıları') ?></div><?= pm_members_html($c, $me) ?></section>
  </aside>
</div>
<script>(function(){var r=document.querySelector('[data-pm-reply]');document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('[data-pm-reply]');if(!a)return;var b=document.getElementById('cevap');if(!b)return;e.preventDefault();b.scrollIntoView({behavior:'smooth',block:'center'});setTimeout(function(){var f=b.querySelector('[contenteditable=true],textarea');if(f)f.focus();},350);});if(location.hash==='#cevap'){var f=document.querySelector('#cevap textarea,#cevap [contenteditable=true]');if(f&&f.value&&f.value.indexOf('[quote')===0){setTimeout(function(){f.focus();try{f.setSelectionRange(f.value.length,f.value.length);}catch(x){}},400);}}})();</script>
