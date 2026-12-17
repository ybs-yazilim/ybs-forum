<?php
/**
 * Üye profili (XenForo düzeni): başlık kartı + mavi sekme çubuğu + sekme içeriği. Veri ve işlemler: app/routes_x_uyeler.php · davranış: public/assets/uye.js · biçim: uye.css.
 * @var array $u @var ?array $me @var array $head @var string $tab @var bool $canView @var string $canon @var string $pane (açık sekmenin içeriği)
 */
$uid = (int)$u['id']; $name = (string)$u['username']; $seen = (int)$u['last_seen'];
$line = array_filter([(string)$head['rank'], $head['age'] !== null ? (string)$head['age'] : '']);
$hasAds = has_hook('ad_slot');
$qs = urlencode($name);
$findAll = $canon . '?sekme=gonderiler#recent-content';
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><?php if (uye_dir_open()): ?><span class="sep">›</span><a href="/uyeler/"><?= __e('Üyeler') ?></a><?php endif; ?><span class="sep">›</span><b><?= e($name) ?></b></div>
<div class="layout pf-layout<?= $hasAds ? '' : ' nosb' ?>"><div class="col-main">
<section class="pf" data-pf data-url="<?= e($canon) ?>" aria-label="<?= __e('{ad} profili', ['ad' => $name]) ?>">
  <div class="pf-card">
    <div class="pf-head">
      <div class="pf-av">
        <?= ui_avatar($uid, (int)$u['avatar_ver'], $name, 'lg', 'l') ?>
        <?php if ($head['online']): ?><span class="pf-dot" role="img" aria-label="<?= __e('Çevrimiçi') ?>" title="<?= __e('Çevrimiçi') ?>"></span><?php endif; ?>
      </div>
      <div class="pf-main">
        <div class="pf-top">
          <div class="pf-id">
            <h1 class="pf-name"><?= e($name) ?></h1>
            <?php if ($head['banners'] || $u['is_banned']): ?><div class="pf-banners">
              <?php foreach ($head['banners'] as [$bt, $bs]): ?><span class="ubn <?= e($bs) ?>"><?= e($bt) ?></span><?php endforeach; ?>
              <?php if ($u['is_banned']): ?><span class="ubn red"><?= __e('Yasaklı') ?></span><?php endif; ?>
            </div><?php endif; ?>
            <?php if ($line): ?><div class="pf-line"><?= e(implode(' · ', $line)) ?></div><?php endif; ?>
            <dl class="pf-meta">
              <div><dt><?= __e('Katılım:') ?></dt><dd><?= e(fdate((int)$u['joined_at'])) ?></dd></div>
              <?php if ($seen && $head['seeOnline']): ?><div><dt><?= __e('Son görülme:') ?></dt><dd><?= $head['now'] ? '<span class="pf-now">' . __e('Şu anda çevrimiçi') . '</span>' : e(ago($seen)) ?><?= $head['hiddenSeen'] ? ' <span class="hint">' . __e('(diğer üyelere gizli)') . '</span>' : '' ?></dd></div><?php endif; ?>
            </dl>
          </div>
          <?php if ($head['mod']): ?><div class="pf-tools">
            <details class="tools pf-mod"><summary class="pf-btn"><?= __e('Moderatör araçları') ?> <span class="pf-car" aria-hidden="true">▾</span></summary>
              <div class="tools-menu">
                <?php foreach ($head['mod'] as [$ml, $mh, $mm]): ?><a class="tools-i" href="<?= e($mh) ?>"<?= $mm ? ' data-modal' : '' ?>><?= e($ml) ?></a><?php endforeach; ?>
              </div></details>
          </div><?php endif; ?>
        </div>
        <dl class="pf-stats">
          <div><dt><?= __e('Mesajlar') ?></dt><dd><?= num((int)$u['message_count']) ?></dd></div>
          <div><dt><?= __e('Tepki puanı') ?></dt><dd><?= num((int)$u['reaction_score']) ?></dd></div>
          <div><dt title="<?= __e('Ödül puanı (kazanılan ödüllerin puanları toplamı)') ?>"><?= __e('Puanları') ?></dt><dd><?= num((int)$u['trophy_points']) ?></dd></div>
        </dl>
        <?php if ($me || $canView): ?><div class="pf-actions">
          <?php if ($me && !$head['self']): ?>
            <?php if ($head['canFollow']) echo uye_follow_form($u, $head['following']); ?>
            <?php if ($head['canIgnore']) echo uye_ignore_form($u, $head['ignoring']); ?>
            <?php if ($head['canMsg']): ?><a class="pf-btn" href="/mesajlar/yeni/?kime=<?= $qs ?>"><?= __e('Konuşma başlat') ?></a><?php endif; ?>
          <?php elseif ($me): ?><a class="pf-btn" href="/hesap/"><?= __e('Profili düzenle') ?></a><?php endif; ?>
          <?php if ($canView): ?><details class="tools pf-find"><summary class="pf-btn"><?= __e('Bul') ?> <span class="pf-car" aria-hidden="true">▾</span></summary>
            <div class="tools-menu"><a class="tools-i" href="<?= e($findAll) ?>"><?= __e('{ad} tüm içeriğini bul', ['ad' => $name]) ?></a><a class="tools-i" href="<?= e($canon . 'konular/') ?>"><?= __e('{ad} tüm konularını bul', ['ad' => $name]) ?></a></div></details><?php endif; ?>
        </div><?php endif; ?>
      </div>
    </div>
    <?php if ($canView): ?><nav class="pf-tabs" role="tablist" aria-label="<?= __e('Profil bölümleri') ?>">
      <?php foreach (UYE_TABS as $k => [$tl, $th]): $on = $k === $tab; ?>
        <a role="tab" id="pf-tab-<?= e($k) ?>" class="pf-tab<?= $on ? ' on' : '' ?>" href="<?= e($canon . '?sekme=' . $k . '#' . $th) ?>" data-tab="<?= e($k) ?>" data-hash="<?= e($th) ?>" aria-selected="<?= $on ? 'true' : 'false' ?>"<?= $on ? ' aria-controls="pf-pane-' . e($k) . '"' : '' ?>><?= __e($tl) ?></a>
      <?php endforeach; ?>
    </nav><?php endif; ?>
  </div>
  <?php if ($canView): ?><div class="pf-panes">
    <div class="pf-pane" id="pf-pane-<?= e($tab) ?>" role="tabpanel" aria-labelledby="pf-tab-<?= e($tab) ?>" data-tab="<?= e($tab) ?>"><?= $pane ?></div>
  </div>
  <?php else: ?><div class="pf-note pf-locked" role="note"><?= __e('Bu üyenin profili yalnızca belirli kişilere açık.') ?></div><?php endif; ?>
</section>
</div><?php if ($hasAds): ?><aside class="col-side"><?= slot_mark('ad_slot', 'sidebar_bottom') ?></aside><?php endif; ?></div>
