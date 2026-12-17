<?php
/**
 * Üye kartı (hover) — XenForo'nun "member tooltip"i: avatar, ad, grup etiketleri, ünvan · yaş · konum, katılım / son görülme, üç sayaç, düğmeler.
 * Veri: app/routes_x_kart.php (uye_head_ctx profil sayfasıyla ortaktır) · davranış: public/assets/kart.js · biçim: kart.css.
 * @var array $u @var ?array $me @var array $head @var bool $canView @var string $canon @var string $loc
 */
$uid = (int)$u['id']; $name = (string)$u['username']; $seen = (int)$u['last_seen'];
$line = array_filter([(string)$head['rank'], $head['age'] !== null ? (string)$head['age'] : '', $loc !== '' ? __('Konum {konum}', ['konum' => $loc]) : '']);
$qs = urlencode($name);
?>
<div class="mk-card" data-mk-uid="<?= $uid ?>" role="dialog" aria-label="<?= __e('{ad} — üye kartı', ['ad' => $name]) ?>" tabindex="-1">
  <div class="mk-head">
    <a class="mk-av" href="<?= e($canon) ?>" tabindex="-1" aria-hidden="true" data-nocard><?= ui_avatar($uid, (int)$u['avatar_ver'], $name, 'lg', 'l') ?><?php if ($head['online']): ?><span class="mk-dot" title="<?= __e('Çevrimiçi') ?>"></span><?php endif; ?></a>
    <div class="mk-main">
      <a class="mk-name" href="<?= e($canon) ?>" data-nocard><?= e($name) ?></a>
      <?php if ($head['banners'] || $u['is_banned']): ?><div class="mk-banners">
        <?php foreach ($head['banners'] as [$bt, $bs]): ?><span class="ubn <?= e($bs) ?>"><?= e($bt) ?></span><?php endforeach; ?>
        <?php if ($u['is_banned']): ?><span class="ubn red"><?= __e('Yasaklı') ?></span><?php endif; ?>
      </div><?php endif; ?>
      <?php if ($canView && $line): ?><div class="mk-line"><?= e(implode(' · ', $line)) ?></div><?php endif; ?>
      <?php if ($canView): ?><dl class="mk-meta">
        <div><dt><?= __e('Katılım:') ?></dt><dd><?= e(fdate((int)$u['joined_at'])) ?></dd></div>
        <?php if ($seen && $head['seeOnline']): ?><div><dt><?= __e('Son görülme:') ?></dt><dd><?= $head['now'] ? '<span class="mk-now">' . __e('Şu anda çevrimiçi') . '</span>' : e(ago($seen)) ?></dd></div><?php endif; ?>
      </dl><?php endif; ?>
    </div>
    <?php if ($head['mod']): ?><details class="mk-gear">
      <summary title="<?= __e('Moderatör araçları') ?>" aria-label="<?= __e('Moderatör araçları') ?>"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M9.4 1.5l.3 1.6c.4.1.8.3 1.1.5l1.4-.8 1.4 2.4-1.2 1c.1.4.1.8.1 1.2s0 .8-.1 1.2l1.2 1-1.4 2.4-1.4-.8c-.3.2-.7.4-1.1.5l-.3 1.6H6.6l-.3-1.6c-.4-.1-.8-.3-1.1-.5l-1.4.8-1.4-2.4 1.2-1C3.5 8.8 3.5 8.4 3.5 8s0-.8.1-1.2l-1.2-1 1.4-2.4 1.4.8c.3-.2.7-.4 1.1-.5l.3-1.6h2.8zM8 5.6a2.4 2.4 0 100 4.8 2.4 2.4 0 000-4.8z"/></svg><span class="mk-car" aria-hidden="true">▾</span></summary>
      <div class="mk-menu"><?php foreach ($head['mod'] as [$ml, $mh, $mm]): ?><a href="<?= e($mh) ?>"<?= $mm ? ' data-modal' : '' ?>><?= e($ml) ?></a><?php endforeach; ?></div>
    </details><?php endif; ?>
  </div>
  <?php if ($canView): ?><dl class="mk-stats">
    <div><dt><?= __e('Mesajlar') ?></dt><dd><?= num((int)$u['message_count']) ?></dd></div>
    <div><dt><?= __e('Tepki puanı') ?></dt><dd><?= num((int)$u['reaction_score']) ?></dd></div>
    <div><dt><?= __e('Puanları') ?></dt><dd><?= num((int)$u['trophy_points']) ?></dd></div>
  </dl><?php else: ?><p class="mk-note"><?= __e('Bu üyenin profili yalnızca belirli kişilere açık.') ?></p><?php endif; ?>
  <?php if ($me): ?><div class="mk-act">
    <?php if (!$head['self']): ?>
      <?php if ($head['canFollow']): ?><button type="button" class="mk-btn<?= $head['following'] ? ' on' : '' ?>" data-mk="follow" data-url="/members/<?= $uid ?>/takip/" aria-pressed="<?= $head['following'] ? 'true' : 'false' ?>"><?= $head['following'] ? __e('Takibi bırak') : __e('Takip et') ?></button><?php endif; ?>
      <?php if ($head['canIgnore']): ?><button type="button" class="mk-btn<?= $head['ignoring'] ? ' on' : '' ?>" data-mk="ignore" data-url="/members/<?= $uid ?>/yoksay/" aria-pressed="<?= $head['ignoring'] ? 'true' : 'false' ?>" data-confirm="<?= __e('{ad} yok sayılsın mı? Bu üyenin size ilettiği bildirimler artık gelmez.', ['ad' => $name]) ?>"><?= $head['ignoring'] ? __e('Yok sayma') : __e('Yok say') ?></button><?php endif; ?>
      <?php if ($head['canMsg']): ?><a class="mk-btn" href="/mesajlar/yeni/?kime=<?= $qs ?>"><?= __e('Konuşma başlat') ?></a><?php endif; ?>
    <?php else: ?><a class="mk-btn" href="/hesap/"><?= __e('Profili düzenle') ?></a><?php endif; ?>
  </div><?php endif; ?>
</div>
