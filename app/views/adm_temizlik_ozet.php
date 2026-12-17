<?php
/** Üye temizliği — özet. $cnt (never/inactive/suspect/bounce) · $cfg (bounce ayarları) · $pending · $next · $last · $info · $ipbans · $disc · $white · $ips · $log · $logging. */
$tile = fn(string $l, $n, string $href, string $cls = '', string $sub = '') => '<a class="tile ' . $cls . '" href="' . e($href) . '" style="color:inherit;text-decoration:none"><div class="l">' . e($l) . '</div><div class="n">' . ($n === null ? '…' : num((int)$n)) . '</div>' . ($sub !== '' ? '<div class="s">' . e($sub) . '</div>' : '') . '</a>';
$policy = ['off' => __('Kapalı (yalnız rapor)'), 'empty' => __('Yalnız içeriği olmayanları sil'), 'all' => __('Hepsini sil (içerik «Silinmiş üye» olarak saklanır)')][$cfg['policy']];
?>
<p class="lead"><?= e(__('Kullanılmayan ve şüpheli hesapları raporlayın, e-postası geri dönen üyeleri güvenle temizleyin, IP yasaklayın ya da üyeyi yıldırın. Hiçbir işlem onay penceresi olmadan uygulanmaz; yönetici, moderatör ve yasaklı hesaplar korumalıdır.')) ?></p>
<div class="tiles">
  <?= $tile(__('Hiç giriş yapmamış'), $cnt['never'], '/yonetim/temizlik/hic-giris/', 'warn', __('kayıttan sonra hiç dönmemiş')) ?>
  <?= $tile(__('Uzun süredir giriş yok'), $cnt['inactive'], '/yonetim/temizlik/uzun-suredir/', 'warn', __('mesajı olmayanlar')) ?>
  <?= $tile(__('Şüpheli üyeler'), $cnt['suspect'], '/yonetim/temizlik/supheli/', 'bad', $cnt['suspect'] === null ? __('taramak için açın') : __('puan eşiğinin üstü')) ?>
  <?= $tile(__('E-postası geri dönen'), $cnt['bounce'], '/yonetim/temizlik/geri-donenler/', 'bad', __('kalıcı hata')) ?>
  <?= $tile(__('Yasaklı IP'), $ipbans, '/yonetim/temizlik/yasaklar/', '', __('yönetimden verilenler')) ?>
  <?= $tile(__('Yıldırılan üye'), $disc, '/yonetim/temizlik/yasaklar/', '', '') ?>
  <?= $tile(__('Beyaz liste'), $white, '/yonetim/temizlik/beyaz-liste/', 'ok', __('yanlış alarm işaretli')) ?>
</div>
<div class="grid2">
  <section class="card"><div class="card-h"><span><?= __e('Otomatik temizlik (günlük görev)') ?></span><a href="/yonetim/ayarlar/temizlik/"><?= __e('Ayarlar') ?></a></div><div class="card-b">
    <dl class="kv">
      <dt><?= __e('E-postası geri dönenler') ?></dt><dd><?= e($policy) ?><?= $cfg['kill'] ? ' <span class="prefix red">' . e(__('ACİL DURDURMA açık')) . '</span>' : '' ?><?= $cfg['dry'] ? ' <span class="prefix orange">' . e(__('Kuru çalıştırma')) . '</span>' : '' ?></dd>
      <dt><?= __e('Bekleme süresi') ?></dt><dd><?= e(__n('{n} gün', '{n} gün', (int)$cfg['grace'])) ?> · <?= __e('son giriş koruması') ?>: <?= e(__n('{n} gün', '{n} gün', (int)$cfg['idle'])) ?> · <?= __e('çalışma başına en çok') ?> <?= num((int)$cfg['max']) ?></dd>
      <dt><?= __e('Bekleyen') ?></dt><dd><?= num($pending) ?><?= $next ? ' · ' . e(__('en erken silinme: {t}', ['t' => fdate($next)])) : '' ?></dd>
      <dt><?= __e('Son çalışma') ?></dt><dd><?= $last ? e(fdatetime($last)) : '<span class="hint">' . e(__('Henüz çalışmadı — cron: php tools/temizlik.php (günde bir)')) . '</span>' ?>
        <?php if ($info): ?><div class="hint"><?= e(__('silinen {d} · silinecek {w} · atlanan {s}', ['d' => (int)($info['deleted'] ?? 0) ?: (int)($info['would'] ?? 0), 'w' => (int)($info['wait'] ?? 0), 's' => (int)($info['skipped'] ?? 0)])) ?><?= !empty($info['dry']) ? ' · ' . e(__('KURU ÇALIŞTIRMA')) : '' ?></div><?php endif; ?></dd>
      <dt><?= __e('IP kaydı') ?></dt><dd><?= $logging ? e(__('Açık — {n} kayıt', ['n' => num((int)$ips)])) : '<span class="prefix orange">' . e(__('Kapalı')) . '</span>' ?></dd>
    </dl>
    <p class="hint"><?= __e('Günlük görev: php tools/temizlik.php  (kuru çalıştırma: --kuru · yalnız IP süre dolumu: --ip-sure · XenForo IP günlüğünü içe aktar: --ip-ice-aktar)') ?></p>
  </div></section>
  <section class="card"><div class="card-h"><span><?= __e('Son işlemler') ?></span><a href="/yonetim/temizlik/gunluk/"><?= __e('Tümü') ?></a></div>
<?php foreach ($log as $l): ?>
    <div class="alert-item"><b><?= e($l['action']) ?></b> · <?= num((int)$l['affected']) ?> · <?= e($l['username'] ?? ($l['source'] === 'cron' ? __('zamanlanmış görev') : '—')) ?> · <?= e(fdatetime((int)$l['created_at'])) ?><div class="hint"><?= e(mb_strimwidth((string)$l['detail'], 0, 140, '…')) ?></div></div>
<?php endforeach; ?>
<?php if (!$log): ?><div class="empty"><?= __e('Henüz işlem yok.') ?></div><?php endif; ?>
  </section>
</div>
