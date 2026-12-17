<?php
/**
 * Kayıtlı üyeler: ad ara + sırala (ad / katılım / mesaj), sayfa başına 30. JavaScript gerekmez (GET formu).
 * @var string $cur @var array $rows @var array $pg @var string $q @var string $sort @var array $newest
 */
$sorts = ['ad' => __('Ad'), 'katilim' => __('Katılım tarihi'), 'mesaj' => __('Mesaj sayısı')];
$url = fn(int $p) => uye_dir_url('liste') . '?' . http_build_query(array_filter(['q' => $q, 'sirala' => $sort !== 'ad' ? $sort : '', 'sayfa' => $p > 1 ? $p : ''], fn($v) => $v !== ''));
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/uyeler/"><?= __e('Üyeler') ?></a><span class="sep">›</span><b><?= __e('Kayıtlı üyeler') ?></b></div>
<h1 class="page"><?= __e('Kayıtlı üyeler') ?></h1>
<div class="uy-wrap">
  <?php require __DIR__ . '/uye_nav.php'; ?>
  <div class="uy-main">
    <form method="get" action="<?= e(uye_dir_url('liste')) ?>" class="uy-filter" role="search">
      <label class="pf-sr" for="uy-q"><?= __e('Üye adı') ?></label><input type="text" id="uy-q" name="q" value="<?= e($q) ?>" placeholder="<?= __e('Üye adı ara…') ?>" maxlength="60" autocomplete="off" data-member-ac="go">
      <label class="pf-sr" for="uy-s"><?= __e('Sırala') ?></label><select id="uy-s" name="sirala" aria-label="<?= __e('Sırala') ?>"><?php foreach ($sorts as $k => $l): ?><option value="<?= e($k) ?>"<?= $sort === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <button type="submit" class="btn"><?= __e('Ara') ?></button>
    </form>
    <?= pager($pg, $url) ?>
    <section class="uy-card">
      <div class="uy-card-h"><?= $q !== '' ? e(__n('{n} üye · “{q}” araması', '{n} üye · “{q}” araması', $pg['total'], ['q' => $q])) : e(__('{n} üye', ['n' => num((int)$pg['total'])])) ?></div>
      <?php if (!$rows): ?><div class="empty"><?= __e('Aramanıza uyan üye bulunamadı.') ?></div><?php else: ?>
      <div class="uy-thead" aria-hidden="true"><span><?= __e('Üye') ?></span><span><?= __e('Katılım') ?></span><span><?= __e('Mesaj') ?></span><span><?= __e('Tepki puanı') ?></span></div>
      <ul class="uy-list uy-tbl">
        <?php foreach ($rows as $r): $t = user_title_for($r); ?>
        <li class="uy-row"><a class="uy-av" href="<?= e(uye_url($r)) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar((int)$r['id'], (int)$r['avatar_ver'], (string)$r['username'], 'm', 's') ?></a>
          <div class="uy-tx"><a class="uy-nm" href="<?= e(uye_url($r)) ?>"><?= e($r['username']) ?></a><?php if ($t !== ''): ?><div class="uy-sub"><?= e($t) ?></div><?php endif; ?></div>
          <span class="uy-c" data-l="<?= __e('Katılım') ?>"><?= e(fdate((int)$r['joined_at'])) ?></span><span class="uy-c" data-l="<?= __e('Mesaj') ?>"><?= num((int)$r['message_count']) ?></span><span class="uy-c" data-l="<?= __e('Tepki puanı') ?>"><?= num((int)$r['reaction_score']) ?></span></li>
        <?php endforeach; ?>
      </ul><?php endif; ?>
    </section>
    <?= pager($pg, $url) ?>
  </div>
  <?php require __DIR__ . '/uye_aux.php'; ?>
</div>
