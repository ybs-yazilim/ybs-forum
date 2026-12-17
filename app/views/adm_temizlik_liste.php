<?php
/** Üye temizliği — beyaz liste ve işlem günlüğü listeleri. $kind (white|log) · $rows · $pg · $base. */
?>
<?php if ($kind === 'white'): ?>
<p class="lead"><?= e(__('«Yanlış alarm» olarak işaretlenen üyeler: raporlarda listelenmez ve otomatik silinmez. Buradan çıkarılan üye raporlarda yeniden görünebilir.')) ?></p>
<section class="card"><div class="tscroll"><table class="t">
  <tr><th><?= __e('Üye') ?></th><th><?= __e('E-posta') ?></th><th><?= __e('Mesaj') ?></th><th><?= __e('Ekleyen') ?></th><th><?= __e('Tarih') ?></th><th><?= __e('Not') ?></th><th></th></tr>
<?php foreach ($rows as $r): ?>
  <tr><td><?= $r['username'] !== null ? '<a href="/yonetim/temizlik/uye/' . (int)$r['user_id'] . '/"><b>' . e($r['username']) . '</b></a>' : '<span class="hint">' . e(__('silinmiş üye')) . ' #' . (int)$r['user_id'] . '</span>' ?></td>
    <td><?= e((string)($r['email'] ?? '')) ?></td><td><?= num((int)($r['message_count'] ?? 0)) ?></td><td><?= e((string)($r['by_name'] ?? '—')) ?></td><td class="nw"><?= e(fdate((int)$r['created_at'])) ?></td><td><?= e($r['note']) ?></td>
    <td><?= adm_btn('/yonetim/temizlik/beyaz-liste/kaldir/' . (int)$r['user_id'] . '/', e(__('Listeden çıkar')), [], 'ghost sm', __('Üye beyaz listeden çıkarılsın mı?')) ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7"><div class="empty"><?= __e('Beyaz listede üye yok.') ?></div></td></tr><?php endif; ?>
</table></div></section>
<?php else: ?>
<p class="lead"><?= e(__('Üye temizliği modülünün toplu işlemleri (kim, ne, kaç, ne zaman). Üye başına ayrıntı Yönetim → Sistem → Yönetim günlüğündedir; silinen üyelerin yedek satırları storage/yedek/silinen-uyeler-GÜN.csv dosyalarındadır.')) ?></p>
<section class="card"><div class="tscroll"><table class="t">
  <tr><th><?= __e('Tarih') ?></th><th><?= __e('Kim') ?></th><th><?= __e('İşlem') ?></th><th><?= __e('Kaç') ?></th><th><?= __e('Kaynak') ?></th><th><?= __e('Ayrıntı') ?></th></tr>
<?php foreach ($rows as $r): ?>
  <tr><td class="nw"><?= e(fdatetime((int)$r['created_at'])) ?></td><td><?= e($r['username'] ?? ($r['source'] === 'cron' ? __('zamanlanmış görev') : '—')) ?></td><td><b><?= e($r['action']) ?></b></td><td><?= num((int)$r['affected']) ?></td><td><?= e($r['source']) ?></td><td><?= e($r['detail']) ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6"><div class="empty"><?= __e('Henüz kayıt yok.') ?></div></td></tr><?php endif; ?>
</table></div></section>
<?php endif; ?>
<?= pager($pg, fn(int $p) => $base . '?sayfa=' . $p) ?>
