<?php
/** Paylaşılan IP'ler (yalnız moderatör): bu üyeyle aynı IP adresinden mesaj yazan diğer hesaplar. $u · $hide · $rows (user_id, username, c, last_at, ips) · $back */
?>
<h2 class="modal-title"><?= htmlspecialchars(__("Paylaşılan IP'ler"), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
<div class="mdl-b">
  <p class="mdl-lead"><?= __h('{ad} ile aynı IP adreslerinden mesaj yazan hesaplar', ['ad' => '<b>' . e($u['username']) . '</b>']) ?></p>
  <?php if ($hide): ?><div class="mdl-note"><?= __e('Bu forumda gizlilik ayarı gereği mesaj IP adresleri gösterilmez ve kaydedilmez (Ayarlar → Mesajlarda IP adresini kaydetme).') ?></div>
  <?php elseif (!$rows): ?><div class="mdl-note"><?= __e('Bu üyeyle IP adresi paylaşan başka hesap bulunamadı.') ?></div>
  <?php else: ?><table class="mdl-tbl uye-iptbl"><thead><tr><th><?= __e('Üye') ?></th><th><?= __e('Mesaj') ?></th><th><?= __e('Son') ?></th><th><?= __e('Ortak IP adresleri') ?></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $ips = array_filter(explode(',', (string)$r['ips'])); ?>
      <tr><td><a href="<?= e(url_user(['username' => (string)$r['username'], 'id' => (int)$r['user_id']])) ?>"><?= e($r['username'] ?: __('Silinmiş üye')) ?></a></td><td><?= num((int)$r['c']) ?></td><td class="nw"><?= e(fdate((int)$r['last_at'])) ?></td>
        <td><?php foreach (array_slice($ips, 0, 4) as $ip): ?><code class="mdl-ip"><?= e($ip) ?></code> <?php endforeach; if (count($ips) > 4): ?><span class="hint">+<?= count($ips) - 4 ?></span><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table><?php if (count($rows) >= 50): ?><p class="hint"><?= __e('İlk 50 hesap gösteriliyor.') ?></p><?php endif; ?>
  <?php endif; ?>
</div>
<div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Kapat') ?></a></div>
