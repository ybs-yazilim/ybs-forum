<?php /** @var string $content @var string $title @var array $menu @var string $path */
$u = me();
$pending = (int)val("SELECT (SELECT COUNT(*) FROM reports WHERE state IN ('open','assigned')) + (SELECT COUNT(*) FROM threads WHERE state='moderated') + (SELECT COUNT(*) FROM posts WHERE state='moderated') + (SELECT COUNT(*) FROM users WHERE state='moderated')");
$openReports = (int)val("SELECT COUNT(*) FROM reports WHERE state IN ('open','assigned')");
?><!doctype html>
<html lang="<?= e(lang_meta()['html']) ?>" dir="<?= e(lang_dir()) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?></title>
<script>try{var t=localStorage.getItem('ybsf-tema');if(t)document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
<link rel="stylesheet" href="/assets/admin.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/admin.css') ?>">
</head>
<body class="adm">
<aside class="a-side" id="aside">
  <a class="a-brand" href="<?= is_mod() ? '/yonetim/' : '/' ?>"><span class="lg">ISO</span><span><?= e(setting('board_title', 'Forum')) ?><small><?= __e('Yönetim Paneli') ?></small></span></a>
  <nav class="a-nav">
    <?php foreach ($menu as $group => $items):
      // yetki süzgeci: 'admin' → yönetici · 'mod' → moderatör/yönetici · 'cap:mod_xxx' → grup izniyle verilen moderasyon aracı (moderatörde de görünür)
      $vis = array_values(array_filter($items, function ($it) { $pm = (string)$it[3]; return $pm === 'admin' ? is_admin() : ($pm === 'mod' ? is_mod() : (str_starts_with($pm, 'cap:') ? mod_can(substr($pm, 4)) : true)); }));
      if (!$vis) continue; ?>
      <h6><?= e(__((string)$group)) ?></h6>
      <?php foreach ($vis as [$href, $label, $icon, $perm]):
        $on = $path === $href || ($href !== '/yonetim/' && str_starts_with($path, rtrim($href, '/'))); ?>
        <a class="<?= $on ? 'on' : '' ?>" href="<?= e($href) ?>"><span class="ic"><?= adm_icon((string)$icon) ?></span><?= e(__((string)$label)) ?>
          <?php if ($href === '/yonetim/onay/' && $pending - $openReports > 0): ?><span class="cnt"><?= $pending - $openReports ?></span><?php endif; ?>
          <?php if ($href === '/yonetim/sikayetler/' && $openReports > 0): ?><span class="cnt"><?= $openReports ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="a-side-foot"><?= __e('YBS Forum · yönetim') ?></div>
</aside>
<div class="a-main">
  <header class="a-top">
    <button class="a-burger" onclick="document.getElementById('aside').classList.toggle('open')" aria-label="<?= __e('Menü') ?>">☰</button>
    <span class="ttl"><?= e($heading ?? $title) ?></span><span class="sp"></span>
    <div class="tool">
      <a class="btn ghost sm" href="/" target="_blank"><?= __e('Foruma git') ?> ↗</a>
      <button type="button" class="btn ghost sm" id="themebtn">◐ <?= __e('Tema') ?></button>
      <span class="u"><span class="av"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1))) ?></span><?= e($u['username']) ?></span>
      <a class="btn ghost sm" href="/cikis/?_t=<?= e(csrf_token()) ?>"><?= __e('Çıkış') ?></a>
    </div>
  </header>
  <main class="a-content">
    <?php foreach (flashes() as [$ft, $fm]): ?><div class="flash <?= e($ft) ?>"><?= e($fm) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
<script>
document.getElementById('themebtn').addEventListener('click',function(){var c=document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark';document.documentElement.setAttribute('data-theme',c);try{localStorage.setItem('ybsf-tema',c)}catch(e){}});
document.addEventListener('submit',function(e){var f=e.target;if(f.dataset.confirm&&!confirm(f.dataset.confirm))e.preventDefault();});
</script>
</body>
</html>
