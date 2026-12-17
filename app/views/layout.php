<?php /** @var string $content @var string $title */
$u = me();
$desc = $desc ?? setting('board_description');
$canonical = $canonical ?? null;
$custom = apply_filters('nav_items', all('SELECT label,url FROM nav_items ORDER BY display_order'));
$cur = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$tab = (str_starts_with($cur, '/son-etkinlik') || str_starts_with($cur, '/yeni-profil') || str_starts_with($cur, '/son-mesajlar') || str_starts_with($cur, '/yeni-mesajlar') || str_starts_with($cur, '/neler-yeni') || str_starts_with($cur, '/haber-akisi')) ? 'new'
    : ((str_starts_with($cur, '/uyeler') || str_starts_with($cur, '/members') || str_starts_with($cur, '/online')) ? 'members' : 'forum');
$logo = setting('logo_url', '/assets/logo-genel.svg');
$icon = fn(string $n) => [
  'bell' => '<svg viewBox="0 0 24 24"><path d="M12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2zm6-6V11c0-3.1-1.6-5.6-4.5-6.3V4a1.5 1.5 0 0 0-3 0v.7C7.6 5.4 6 7.9 6 11v5l-2 2v1h16v-1l-2-2z"/></svg>',
  'mail' => '<svg viewBox="0 0 24 24"><path d="M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm9 7.2L4.6 7 4 8.1l8 5.5 8-5.5L19.4 7 12 12.2z"/></svg>',
  'search' => '<svg viewBox="0 0 24 24"><path d="M10 3a7 7 0 1 0 4.2 12.6l5 5 1.4-1.4-5-5A7 7 0 0 0 10 3zm0 2a5 5 0 1 1 0 10 5 5 0 0 1 0-10z"/></svg>',
][$n] ?? '';
$ver = fn(string $f) => @filemtime(dirname(__DIR__, 2) . '/public/assets/' . $f);
// NOT: çerez bandı metni (cookie_text) site içeriğidir; __e() uygulanır → kurulum varsayılanının çevirisi sözlükte varsa çevrilir, yöneticinin yazdığı metin aynen kalır.
?><!doctype html>
<?php if (!headers_sent()) header('Content-Language: ' . lang_meta()['html']); ?>
<html lang="<?= e(lang_meta()['html']) ?>" dir="<?= e(lang_dir()) ?>"<?= theme_html_attrs() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($canonical): ?><link rel="canonical" href="<?= e(site_url() . $canonical) ?>"><?php endif; ?>
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex,follow"><?php else: ?><meta name="robots" content="index,follow,max-snippet:-1,max-image-preview:large,max-video-preview:-1"><?php endif; ?>
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:type" content="website"><meta property="og:site_name" content="<?= e(setting('board_title')) ?>"><meta property="og:locale" content="<?= e(lang_meta()['og']) ?>">
<?php if (setting('seo_og_image')): ?><meta property="og:image" content="<?= e(setting('seo_og_image')) ?>"><meta name="twitter:card" content="summary_large_image"><?php endif; ?>
<?php foreach (['seo_google_verify' => 'google-site-verification', 'seo_bing_verify' => 'msvalidate.01', 'seo_yandex_verify' => 'yandex-verification'] as $k => $n): if (setting($k)): ?><meta name="<?= $n ?>" content="<?= e(setting($k)) ?>"><?php endif; endforeach; ?>
<link rel="alternate" type="application/rss+xml" title="<?= __e('{baslik} — son konular', ['baslik' => setting('board_title')]) ?>" href="/rss/">
<link rel="icon" href="<?= e($logo) ?>">
<?= theme_head_script() ?>
<?= theme_head_fonts() ?>
<?= $extra_head ?? '' ?>
<link rel="stylesheet" href="/assets/forum.css?v=<?= $ver('forum.css') ?>">
<?= theme_head_link() ?>
<link rel="stylesheet" href="/assets/forum2.css?v=<?= $ver('forum2.css') ?>">
<link rel="stylesheet" href="/assets/editor.css?v=<?= $ver('editor.css') ?>">
<link rel="stylesheet" href="/assets/dropzone.css?v=<?= $ver('dropzone.css') ?>">
<link rel="stylesheet" href="/assets/modal.css?v=<?= $ver('modal.css') ?>">
<link rel="stylesheet" href="/assets/warn.css?v=<?= $ver('warn.css') ?>">
<link rel="stylesheet" href="/assets/pm.css?v=<?= $ver('pm.css') ?>">
<link rel="stylesheet" href="/assets/uye.css?v=<?= $ver('uye.css') ?>">
<link rel="stylesheet" href="/assets/hesap.css?v=<?= $ver('hesap.css') ?>">
<link rel="stylesheet" href="/assets/arama.css?v=<?= $ver('arama.css') ?>">
<link rel="stylesheet" href="/assets/kart.css?v=<?= $ver('kart.css') ?>">
<?php do_action('head'); ?>
<?= slot_mark('consent_head') ?>
</head>
<body>
<?php do_action('body_top'); ?>
<?php
// Yönetim şeridi (XenForo'daki gibi sayfanın en üstünde): yönetici/moderatör ve grup izniyle moderasyon aracı olan üyeler için. Sayılar yalnızca bu üyelere hesaplanır.
$sbMod = $u && is_mod(); $sbApprove = $u && mod_can('mod_approve'); $sbWarn = $u && mod_can('mod_warn');
if ($sbMod || $sbApprove || $sbWarn):
    $sbPend = $sbApprove ? (int)val("SELECT (SELECT COUNT(*) FROM threads WHERE state='moderated') + (SELECT COUNT(*) FROM posts WHERE state='moderated')" . ($sbMod ? " + (SELECT COUNT(*) FROM users WHERE state='moderated')" : '')) : 0;
    $sbRep = $sbMod ? (int)val("SELECT COUNT(*) FROM reports WHERE state IN ('open','assigned')") : 0;
?>
<div class="staffbar"><div class="wrap">
  <?php if ($sbApprove): ?><a href="/yonetim/onay/"><?= __e('Onay listesi') ?><?php if ($sbPend): ?><b class="sb-cnt"><?= $sbPend ?></b><?php endif; ?></a><?php endif; ?>
  <?php if ($sbMod || $sbWarn): ?><div class="dd"><a href="<?= $sbMod ? '/yonetim/sikayetler/' : '/yonetim/uyarilar/' ?>"><?= __e('Moderatör') ?><?php if ($sbRep): ?><b class="sb-cnt"><?= $sbRep ?></b><?php endif; ?></a>
    <div class="dd-menu">
      <?php if ($sbMod): ?><a href="/yonetim/sikayetler/"><?= __e('Şikâyetler') ?><?php if ($sbRep): ?><b class="sb-cnt"><?= $sbRep ?></b><?php endif; ?></a><?php endif; ?>
      <?php if ($sbApprove): ?><a href="/yonetim/onay/"><?= __e('Onay kuyruğu') ?><?php if ($sbPend): ?><b class="sb-cnt"><?= $sbPend ?></b><?php endif; ?></a><?php endif; ?>
      <?php if ($sbMod): ?><a href="/yonetim/icerik/"><?= __e('Konu ve mesajlar') ?></a><a href="/yonetim/uyeler/"><?= __e('Üyeler') ?></a><?php endif; ?>
      <?php if ($sbWarn): ?><a href="/yonetim/uyarilar/"><?= __e('Uyarılar') ?></a><?php endif; ?>
      <?php if ($sbMod): ?><a href="/yonetim/yasaklar/"><?= __e('Yasaklılar') ?></a><?php endif; ?>
    </div></div><?php endif; ?>
  <?php if ($sbMod): ?><a href="/yonetim/"><?= __e('Yönetim paneli') ?></a><?php endif; ?>
</div></div>
<?php endif; ?>
<header class="hdr">
  <div class="wrap">
    <div class="hdr-top">
      <a class="logo" href="/"><img src="<?= e($logo) ?>" alt="<?= e(setting('board_title')) ?>"></a>
      <div class="hdr-note"></div>
    </div>
    <div class="navrow">
      <nav class="tabs" id="tabs">
        <a href="/"><?= __e('Ana sayfa') ?></a>
        <a class="<?= $tab === 'forum' ? 'on' : '' ?>" href="/forums/"><?= __e('Forum') ?></a>
        <div class="dd"><a class="<?= $tab === 'new' ? 'on' : '' ?>" href="/neler-yeni/"><?= __e('Neler yeni') ?></a>
          <div class="dd-menu"><a href="/son-mesajlar/"><?= __e('Yeni mesajlar') ?></a><a href="/yeni-profil-mesajlari/"><?= __e('Yeni profil mesajları') ?></a><?php if ($u): ?><a href="/haber-akisi/"><?= __e('Haber akışınız') ?></a><?php endif; ?><a href="/son-etkinlik/"><?= __e('Son aktivite') ?></a></div></div>
        <?php foreach ($custom as $n): ?><a href="<?= e($n['url']) ?>"<?= preg_match('~^https?://~', $n['url']) ? ' target="_blank" rel="noopener"' : '' ?>><?= e($n['label']) ?></a><?php endforeach; ?>
        <?php if (setting('member_list') === '1' || is_mod()): ?><div class="dd"><a class="<?= $tab === 'members' ? 'on' : '' ?>" href="/uyeler/"><?= __e('Üyeler') ?></a>
          <div class="dd-menu"><a href="/uyeler/"><?= __e('Dikkate değer üyeler') ?></a><a href="/online/"><?= __e('Şu anki ziyaretçiler') ?></a><a href="/ara/?t=profile"><?= __e('Profil mesajlarında ara') ?></a></div></div><?php endif; ?>
      </nav>
      <div class="navr">
        <?php if ($u): ?>
          <span class="ibtn-wrap" style="position:relative">
            <button class="ibtn" type="button" data-pop="alerts" title="<?= __e('Bildirimler') ?>" aria-label="<?= __e('Bildirimler') ?>"><?= $icon('bell') ?><?php if ($u['alerts_unread']): ?><b class="ibadge"><?= (int)$u['alerts_unread'] ?></b><?php endif; ?></button>
            <div class="pop" id="pop-alerts"><div class="pop-h"><span><?= __e('Bildirimler') ?></span><span><a href="/bildirimler/"><?= __e('Tümü') ?></a> · <a href="/hesap/tercihler/"><?= __e('Tercihler') ?></a></span></div><div class="pop-b" data-src="/bildirimler/pencere/"><div class="pop-empty"><?= __e('Yükleniyor…') ?></div></div></div>
          </span>
          <span class="ibtn-wrap" style="position:relative">
            <button class="ibtn" type="button" data-pop="convs" title="<?= __e('Özel mesajlar') ?>" aria-label="<?= __e('Özel mesajlar') ?>"><?= $icon('mail') ?><?php if ($u['convs_unread']): ?><b class="ibadge"><?= (int)$u['convs_unread'] ?></b><?php endif; ?></button>
            <div class="pop" id="pop-convs"><div class="pop-h"><span><?= __e('Özel mesajlar') ?></span><span><a href="/mesajlar/yeni/"><?= __e('Yeni mesaj') ?></a> · <a href="/mesajlar/"><?= __e('Tümü') ?></a></span></div><div class="pop-b" data-src="/mesajlar/pencere/"><div class="pop-empty"><?= __e('Yükleniyor…') ?></div></div></div>
          </span>
          <span class="ibtn-wrap" style="position:relative">
            <button class="ibtn uchip" type="button" data-pop="user" aria-label="<?= __e('Hesap menüsü') ?>">
              <?php if ($u['avatar_ver']): ?><img class="av" src="<?= e(avatar_url((int)$u['id'], (int)$u['avatar_ver'], 's')) ?>" alt=""><?php else: ?><span class="av ph"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1))) ?></span><?php endif; ?>
              <span class="hide-s"><?= e($u['username']) ?></span></button>
            <div class="pop menu" id="pop-user"><div class="menu-list">
              <a href="<?= e(url_user(['username' => $u['username'], 'id' => $u['id']])) ?>"><?= __e('Profilim') ?></a><a href="/hesap/"><?= __e('Hesap ayarları') ?></a><a href="/hesap/tercihler/"><?= __e('Bildirim tercihleri') ?></a>
              <a href="/yer-imleri/"><?= __e('Yer imleri') ?></a><a href="/izlenenler/"><?= __e('Takip edilen konular') ?></a><?php if (is_mod()): ?><a href="/yonetim/"><?= __e('Yönetim paneli') ?></a><?php elseif (mod_can('mod_approve')): ?><a href="/yonetim/onay/"><?= __e('Onay kuyruğu') ?></a><?php elseif (mod_can('mod_warn')): ?><a href="/yonetim/uyarilar/"><?= __e('Uyarılar') ?></a><?php endif; ?>
              <a href="/cikis/?_t=<?= e(csrf_token()) ?>"><?= __e('Çıkış yap') ?></a></div></div>
          </span>
        <?php else: ?>
          <a class="pill" href="/giris/" data-auth><?= __e('Giriş yap') ?></a><?php if (setting('registration_open', '1') === '1'): ?><a class="pill" href="/kayit/" data-auth><?= __e('Kayıt ol') ?></a><?php endif; ?>
        <?php endif; ?>
        <a class="pill" href="/ara/" title="<?= __e('Ara') ?>"><?= $icon('search') ?> <?= __e('Ara') ?></a>
      </div>
    </div>
  </div>
</header>
<div class="subnav"><div class="wrap">
  <?php if ($tab === 'new'): ?>
    <a href="/son-mesajlar/"><?= __e('Yeni mesajlar') ?></a><a href="/yeni-profil-mesajlari/"><?= __e('Yeni profil mesajları') ?></a><?php if ($u): ?><a href="/haber-akisi/"><?= __e('Haber akışınız') ?></a><?php endif; ?><a href="/son-etkinlik/"><?= __e('Son aktivite') ?></a>
  <?php else: ?>
    <a href="/son-mesajlar/"><?= __e('Yeni mesajlar') ?></a><a href="/ara/"><?= __e('Forumlarda ara') ?></a>
    <?php if ($u): ?><a href="/izlenenler/"><?= __e('Takip edilen konular') ?></a>
      <form method="post" action="/forumlar/okundu/"><?= csrf_field() ?><button type="submit"><?= __e('Tümünü okundu say') ?></button></form><?php endif; ?>
  <?php endif; ?>
</div></div>
<main class="wrap">
  <?= slot_mark('ad_slot', 'content_top') ?>
  <?php foreach (flashes() as [$ft, $fm]): ?><div class="flash <?= e($ft) ?>"><?= e($fm) ?></div><?php endforeach; ?>
  <?= slot_mark('site_notices') ?>
  <?= $content ?>
  <?= slot_mark('ad_slot', 'content_bottom') ?>
</main>
<footer class="foot">
  <div class="wrap">
    <div class="links">
      <a href="/bize-ulasin/"><?= __e('Bize ulaşın') ?></a><a href="/yardim/<?= e(setting('terms_slug', 'kullanim-kosullari')) ?>/"><?= __e('Şartlar ve kurallar') ?></a><a href="/yardim/<?= e(setting('privacy_policy_slug', 'gizlilik-politikasi')) ?>/"><?= __e('Gizlilik politikası') ?></a>
      <a href="/yardim/<?= e(setting('cookie_policy_slug', 'cerez-politikasi')) ?>/"><?= __e('Çerez politikası') ?></a><a href="/yardim/"><?= __e('Yardım') ?></a><a href="/"><?= __e('Ana sayfa') ?></a><a href="/rss/" title="RSS">RSS</a>
      <?= theme_picker_html() ?>
      <?php $__langs = lang_enabled(); if (count($__langs) > 1 && setting('lang_user_choice', '1') === '1'): $__back = e(urlencode(($_SERVER['REQUEST_URI'] ?? '/'))); ?><span class="lang-sw" aria-label="<?= __e('Dil') ?>">🌐 <?php foreach ($__langs as $__c => $__m): ?><a href="/dil/degistir/<?= e($__c) ?>/?git=<?= $__back ?>" rel="nofollow" hreflang="<?= e($__m['html']) ?>" lang="<?= e($__m['html']) ?>"<?= $__c === lang_code() ? ' aria-current="true" class="on"' : '' ?>><?= e($__m['native']) ?></a><?php endforeach; ?></span><?php endif; ?>
    </div>
    <div class="copy"><?= e(setting('footer_text')) ?> · <?= __e('Forum yazılımı: YBS Forum') ?></div>
  </div>
</footer>
<?php if (setting('cookie_banner', '1') === '1'): ?>
<div class="consent" id="consent" role="dialog" aria-label="<?= __e('Çerez tercihleri') ?>">
  <p><?= __e((string)setting('cookie_text')) ?> <a href="/yardim/<?= e(setting('cookie_policy_slug', 'cerez-politikasi')) ?>/"><?= __e('Çerez politikası') ?></a></p>
  <div class="row"><button class="btn ghost sm" type="button" data-consent="necessary"><?= __e('Yalnızca zorunlu') ?></button><button class="btn sm" type="button" data-consent="all"><?= __e('Tümünü kabul et') ?></button></div>
</div>
<?php endif; ?>
<?= slot_mark('consent_scripts') ?>
<?php do_action('footer'); ?>
<script src="/assets/i18n.js?v=<?= $ver('i18n.js') ?>" defer></script><?php if (lang_code() !== LANG_BASE): ?><script src="/dil/js/<?= e(lang_code()) ?>.js?v=<?= e(lang_version(lang_code())) ?>" defer></script><?php endif; ?>
<script src="/assets/forum.js?v=<?= $ver('forum.js') ?>" defer></script>
<?php if ($u): ?><script src="/assets/modal.js?v=<?= $ver('modal.js') ?>" defer></script><script src="/assets/ajax.js?v=<?= $ver('ajax.js') ?>" defer></script><?php endif; ?>
<?php if ($u): ?><script src="/assets/editor.js?v=<?= $ver('editor.js') ?>" defer></script><script src="/assets/dropzone.js?v=<?= $ver('dropzone.js') ?>" defer></script><script src="/assets/warn.js?v=<?= $ver('warn.js') ?>" defer></script><?php endif; ?>
<script src="/assets/lightbox.js?v=<?= $ver('lightbox.js') ?>" defer></script>
<script src="/assets/kart.js?v=<?= $ver('kart.js') ?>" data-prefix="<?= e(url_prefixes()['members']) ?>" defer></script>
<script src="/assets/uye.js?v=<?= $ver('uye.js') ?>" defer></script><script src="/assets/hesap.js?v=<?= $ver('hesap.js') ?>" defer></script><script src="/assets/arama.js?v=<?= $ver('arama.js') ?>" defer></script>
<?php if (!$u): ?><script src="/assets/auth.js?v=<?= $ver('auth.js') ?>" defer></script><?php endif; ?>
</body>
</html>
