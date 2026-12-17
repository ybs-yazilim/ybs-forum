<?php /** IP bilgisi (yalnız moderatör). $p · $t · $hide · $ip · $others · $back */ ?>
<h2 class="modal-title"><?= __e('IP bilgisi') ?></h2>
<div class="mdl-b">
  <dl class="mdl-kv">
    <dt><?= __e('Mesaj') ?></dt><dd><?= e($p['username'] ?: __('Silinmiş üye')) ?> · <?= e(fdatetime((int)$p['created_at'])) ?><?php if ($t): ?> · <a href="<?= e(url_post((int)$p['id'])) ?>"><?= e(mb_strimwidth((string)$t['title'], 0, 60, '…')) ?></a><?php endif; ?></dd>
    <dt><?= __e('IP adresi') ?></dt>
    <dd><?php if ($ip !== ''): ?><code class="mdl-ip"><?= e($ip) ?></code> <a class="mdl-ext" href="https://whatismyipaddress.com/ip/<?= e($ip) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= __e('IP sorgula (whois) ↗') ?></a><?php else: ?><span class="hint">—</span><?php endif; ?></dd>
  </dl>
  <?php if ($hide): ?><div class="mdl-note"><?= __e('Bu forumda gizlilik ayarı gereği mesaj IP adresleri gösterilmez ve kaydedilmez (Ayarlar → Mesajlarda IP adresini kaydetme).') ?></div>
  <?php elseif ($ip === ''): ?><div class="mdl-note"><?= __e('Bu mesaj için IP adresi kayıtlı değil (eski forumdan aktarılmış ya da kayıt anında IP saklanmamış olabilir).') ?></div>
  <?php else: ?>
    <h3 class="mdl-h3"><?= __e('Aynı IP adresinden mesaj yazan diğer hesaplar') ?></h3>
    <?php if (!$others): ?><p class="hint"><?= __e('Bu IP adresinden başka hesap mesaj yazmamış.') ?></p>
    <?php else: ?><table class="mdl-tbl"><thead><tr><th><?= __e('Üye') ?></th><th><?= __e('Mesaj') ?></th><th><?= __e('Son') ?></th></tr></thead><tbody>
      <?php foreach ($others as $o): ?><tr><td><a href="<?= e(url_user(['username' => (string)$o['username'], 'id' => (int)$o['user_id']])) ?>"><?= e($o['username'] ?: __('Silinmiş üye')) ?></a></td><td><?= num((int)$o['c']) ?></td><td><?= e(fdate((int)$o['last_at'])) ?></td></tr><?php endforeach; ?>
    </tbody></table><?php if (count($others) >= 30): ?><p class="hint"><?= __e('İlk 30 hesap gösteriliyor.') ?></p><?php endif; ?><?php endif; ?>
  <?php endif; ?>
</div>
<div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Kapat') ?></a></div>
