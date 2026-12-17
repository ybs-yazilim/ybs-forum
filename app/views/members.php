<?php
/**
 * Üyeler dizini — genel bakış «Dikkate değer üyeler» (XenForo düzeni): sol menü, «Üye bul», «En yeni üyeler»; ana alanda her blokta ilk 5 üye + «Daha fazlasını gör…».
 * @var string $cur @var array $top (msg, react, bday, staff: [id, username, avatar_ver, n]) @var array $newest
 */
$blocks = [['msg', __('En çok mesaj'), 'en-cok-mesaj'], ['react', __('En yüksek tepki puanı'), 'en-yuksek-tepki'], ['bday', __('Bugün doğum günü olanlar'), 'dogum-gunu'], ['staff', __('Yönetim kadrosu'), 'yonetim-kadrosu']];
$any = false; foreach ($blocks as [$bk]) if (!empty($top[$bk])) $any = true;
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><b><?= __e('Üyeler') ?></b></div>
<h1 class="page"><?= __e('Dikkate değer üyeler') ?></h1>
<div class="uy-wrap">
  <?php require __DIR__ . '/uye_nav.php'; ?>
  <div class="uy-main">
    <section class="uy-card">
      <?php if (!$any): ?><div class="empty"><?= __e('Gösterilecek üye yok.') ?></div><?php endif; ?>
      <div class="uy-grid">
      <?php foreach ($blocks as [$bk, $bl, $bs]): if (empty($top[$bk])) continue; ?>
        <section class="uy-blk" aria-labelledby="uy-h-<?= e($bk) ?>">
          <h3 id="uy-h-<?= e($bk) ?>"><a href="<?= e(uye_dir_url($bs)) ?>"><?= e($bl) ?></a></h3>
          <ol class="uy-top">
            <?php foreach ($top[$bk] as $r): ?><li><a class="uy-av" href="<?= e(uye_url($r)) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar((int)$r['id'], (int)$r['avatar_ver'], (string)$r['username'], 'xs', 's') ?></a><a class="uy-nm" href="<?= e(uye_url($r)) ?>"><?= e($r['username']) ?></a><?php if ($r['n'] !== null): ?><span class="uy-n"><?= num((int)$r['n']) ?></span><?php endif; ?></li><?php endforeach; ?>
          </ol>
          <a class="uy-more" href="<?= e(uye_dir_url($bs)) ?>"><?= __e('Daha fazlasını gör…') ?></a>
        </section>
      <?php endforeach; ?>
      </div>
    </section>
  </div>
  <?php require __DIR__ . '/uye_aux.php'; ?>
</div>
