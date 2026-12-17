<?php
/** İP adresleri (yalnız moderatör): üyenin mesaj yazdığı farklı IP adresleri + aynı adresten yazan diğer hesaplar. $u · $hide · $rows (ip, c, first_at, last_at) · $others (ip → [user_id, username, c]) · $back */
?>
<h2 class="modal-title"><?= __e('İP adresleri') ?></h2>
<div class="mdl-b">
  <p class="mdl-lead"><?= __h('{ad} adlı üyenin mesaj yazdığı IP adresleri', ['ad' => '<b>' . e($u['username']) . '</b>']) ?></p>
  <?php if ($hide): ?><div class="mdl-note"><?= __e('Bu forumda gizlilik ayarı gereği mesaj IP adresleri gösterilmez ve kaydedilmez (Ayarlar → Mesajlarda IP adresini kaydetme).') ?></div>
  <?php elseif (!$rows): ?><div class="mdl-note"><?= __e('Bu üye için kayıtlı IP adresi yok (eski forumdan aktarılan mesajların IP adresi bulunmaz; yeni mesajlarda kaydedilir).') ?></div>
  <?php else: ?><table class="mdl-tbl uye-iptbl"><thead><tr><th><?= __e('IP adresi') ?></th><th><?= __e('Mesaj') ?></th><th><?= __e('İlk / son kullanım') ?></th><th><?= __e('Aynı adresten yazan diğer hesaplar') ?></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $o = $others[$r['ip']] ?? []; ?>
      <tr><td><code class="mdl-ip"><?= e($r['ip']) ?></code> <a class="mdl-ext" href="https://whatismyipaddress.com/ip/<?= e($r['ip']) ?>" target="_blank" rel="noopener noreferrer nofollow" title="<?= __e('IP sorgula (whois)') ?>">whois ↗</a></td>
        <td><?= num((int)$r['c']) ?></td><td class="nw"><?= e(fdate((int)$r['first_at'])) ?> / <?= e(fdate((int)$r['last_at'])) ?></td>
        <td><?php if (!$o): ?><span class="hint">—</span><?php else: foreach (array_slice($o, 0, 6) as $x): ?><a href="<?= e(url_user(['username' => (string)$x['username'], 'id' => (int)$x['user_id']])) ?>"><?= e($x['username'] ?: __('Silinmiş üye')) ?></a> <span class="hint">(<?= num((int)$x['c']) ?>)</span><br><?php endforeach; if (count($o) > 6): ?><span class="hint"><?= e(__n('+{n} hesap daha', '+{n} hesap daha', count($o) - 6)) ?></span><?php endif; endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table><?php if (count($rows) >= 40): ?><p class="hint"><?= __e('En son kullanılan 40 adres gösteriliyor.') ?></p><?php endif; ?>
  <?php endif; ?>
</div>
<div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Kapat') ?></a></div>
