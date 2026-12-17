<?php
/**
 * Üye temizliği — üye sayfası. $u · $cc (içerik sayıları) · $sup (engel listesi satırı | null) · $ips (bilinen IP'ler) · $white · $ban · $protect (silinemez nedeni) · $protectStaff · $score (şüpheli puanı + etiketler)
 * · $back · $logging · $pending (cleanup_pending satırı) · $cfg · $warn · $social.
 */
$id = (int)$u['id'];
$kv = fn(string $k, string $v) => '<dt>' . e($k) . '</dt><dd>' . $v . '</dd>';
$srcOk = $sup && $sup['reason'] === 'bounce_hard' ? ucl_bounce_source_trusted((string)$sup['source']) : null;
?>
<p class="lead"><a href="/yonetim/uye/<?= $id ?>/"><?= __e('Üye yönetimi (grup, unvan, uyarı)') ?></a> · <a href="<?= e(url_user($u)) ?>" target="_blank" rel="noopener"><?= __e('Profili aç') ?> ↗</a> · <a href="/yonetim/temizlik/supheli/?q=<?= rawurlencode((string)$u['username']) ?>"><?= __e('Şüpheli raporunda ara') ?></a></p>
<h2 style="margin:0 0 10px"><?= e($u['username']) ?> <span class="hint">#<?= $id ?></span>
  <?php if (!empty($u['is_banned'])): ?><span class="prefix red"><?= __e('Yasaklı') ?></span><?php endif; ?>
  <?php if ((int)$u['discouraged'] > 0): ?><span class="prefix orange"><?= e(__('Yıldırılıyor ({n})', ['n' => (int)$u['discouraged']])) ?></span><?php endif; ?>
  <?php if ($white): ?><span class="prefix green"><?= __e('Beyaz listede') ?></span><?php endif; ?>
  <?php if ($protectStaff): ?><span class="prefix blue"><?= __e('Yetkili hesap') ?></span><?php endif; ?></h2>
<div class="tiles">
  <div class="tile"><div class="l"><?= __e('Görünür mesaj') ?></div><div class="n"><?= num((int)$u['message_count']) ?></div></div>
  <div class="tile <?= $cc['total'] ? 'warn' : 'ok' ?>"><div class="l"><?= __e('Toplam içerik') ?></div><div class="n"><?= num((int)$cc['total']) ?></div><div class="s"><?= e(__('{p} mesaj · {t} konu · {c} özel mesaj · {w} profil mesajı', ['p' => $cc['posts'], 't' => $cc['threads'], 'c' => $cc['convs'], 'w' => $cc['wall']])) ?></div></div>
  <div class="tile <?= $score['score'] >= 50 ? 'bad' : '' ?>"><div class="l"><?= __e('Şüpheli puanı') ?></div><div class="n"><?= (int)$score['score'] ?></div><div class="s"><?= $score['labels'] ? e(implode(', ', array_map(fn($l) => ucl_label_text((string)$l[0]) . ' +' . $l[1], array_slice($score['labels'], 0, 3)))) : e(__('işaret yok')) ?></div></div>
  <div class="tile"><div class="l"><?= __e('Uyarı / sosyal giriş') ?></div><div class="n"><?= (int)$warn ?> / <?= (int)$social ?></div></div>
</div>

<div class="grid2">
<section class="card"><div class="card-h"><?= __e('Hesap bilgisi') ?></div><div class="card-b"><dl class="kv">
  <?= $kv(__('E-posta'), e($u['email']) ?: '—') ?>
  <?= $kv(__('Durum'), e(ucl_state_label((string)$u['state']))) ?>
  <?= $kv(__('Kayıt'), e(fdatetime((int)$u['joined_at']))) ?>
  <?= $kv(__('Son görülme'), (int)$u['last_seen'] ? e(fdatetime((int)$u['last_seen'])) : '—') ?>
  <?php if ($ban): ?><?= $kv(__('Yasak'), e(__('{t} tarihinde', ['t' => fdate((int)$ban['created_at'])])) . ((int)$ban['ends_at'] ? ' · ' . e(__('bitiş {t}', ['t' => fdate((int)$ban['ends_at'])])) : ' · ' . e(__('süresiz'))) . ($ban['reason'] !== '' ? ' · ' . e($ban['reason']) : '')) ?><?php endif; ?>
  <?php if ($sup): ?><?= $kv(__('E-posta engeli'), '<span class="prefix ' . ($sup['reason'] === 'bounce_hard' ? 'red' : 'orange') . '">' . e(mail_suppress_reasons()[$sup['reason']] ?? $sup['reason']) . '</span> ' . e(ucl_bounce_source_label((string)$sup['source'])) . ' · ' . e(fdate((int)$sup['created_at']))
      . ($srcOk === false ? '<div class="hint">' . e(__('Dış kaynaklı geçersiz adres — otomatik silinmez.')) . '</div>' : '')) ?><?php endif; ?>
  <?php if ($pending): ?><?= $kv(__('Geri dönen e-posta sayacı'), e(__('ilk fark edilme {t}; otomatik silinme en erken {d}', ['t' => fdate((int)$pending['since']), 'd' => fdate((int)$pending['since'] + $cfg['grace'] * 86400)]))) ?><?php endif; ?>
  <?= $kv(__('Silme durumu'), $protect !== '' ? '<span class="prefix red">' . e($protect) . '</span>' : '<span class="prefix green">' . e(__('Silinebilir')) . '</span>') ?>
</dl></div></section>

<section class="card"><div class="card-h"><?= __e('İşlemler') ?></div><div class="card-b">
  <form method="post" action="/yonetim/temizlik/onay/?one=<?= $id ?>" data-ucl data-neterr="<?= __e('Bağlantı hatası. Lütfen tekrar deneyin.') ?>" class="ucl-uyeacts"><?= csrf_field() ?><input type="hidden" name="report" value="member"><input type="hidden" name="back" value="<?= e($back) ?>">
    <button class="btn danger" name="act" value="delete"<?= $protect !== '' ? ' disabled title="' . e($protect) . '"' : '' ?>><?= __e('Sil') ?></button>
    <button class="btn warn" name="act" value="ban"<?= $protectStaff || !empty($u['is_banned']) ? ' disabled' : '' ?>><?= __e('Yasakla') ?></button>
    <?php if ((int)$u['discouraged'] > 0): ?><button class="btn ghost" name="act" value="undiscourage"><?= __e('Yıldırmayı kaldır') ?></button>
    <?php else: ?><button class="btn ghost" name="act" value="discourage"<?= $protectStaff ? ' disabled' : '' ?>><?= __e('Yıldır') ?></button><?php endif; ?>
    <?php if ($white): ?><button class="btn ghost" name="act" value="unwhitelist"><?= __e('Beyaz listeden çıkar') ?></button>
    <?php else: ?><button class="btn ghost" name="act" value="whitelist"><?= __e('Beyaz listeye al') ?></button><?php endif; ?>
  </form>
  <p class="hint" style="margin-top:10px"><?= __e('Silme: içeriği olmayan üye tamamen silinir; içeriği olanın mesajları «Silinmiş üye» adıyla saklanır (isterseniz içerik de silinir). Yönetici/moderatör, kendi hesabınız ve yasaklı hesaplar silinemez; e-posta engel listesi kaydı korunur.') ?></p>
</div></section>
</div>

<section class="card"><div class="card-h"><span><?= __e('Bilinen IP adresleri') ?></span><span class="hint"><?= $logging ? e(__('{n} adres', ['n' => count($ips)])) : e(__('IP kaydı kapalı')) ?></span></div>
<?php if (!$logging): ?><div class="empty"><?= __e('IP adresleri kaydedilmiyor (Ayarlar → Güvenlik: «Mesajlarda IP adresini kaydetme» ya da Ayarlar → Üye temizliği: «Üye IP adreslerini kaydet»).') ?></div>
<?php else: ?>
  <form method="post" action="/yonetim/temizlik/onay/" data-ucl data-neterr="<?= __e('Bağlantı hatası. Lütfen tekrar deneyin.') ?>"><?= csrf_field() ?><input type="hidden" name="report" value="member"><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="tscroll"><table class="t">
    <tr><th><?= __e('IP adresi') ?></th><th><?= __e('İlk') ?></th><th><?= __e('Son') ?></th><th><?= __e('Sayaç') ?></th><th><?= __e('Kaynak') ?></th><th><?= __e('Başka hesap') ?></th><th><?= __e('Son 30 gün aktif') ?></th><th></th></tr>
<?php foreach ($ips as $r): $shared = (int)$r['others'] >= 3 || (int)$r['active'] >= 2; ?>
    <tr<?= $shared ? ' class="ucl-shared"' : '' ?>><td><code class="mdl-ip"><?= e($r['ip']) ?></code></td><td class="nw"><?= e(fdate((int)$r['first_at'])) ?></td><td class="nw"><?= e(fdate((int)$r['last_at'])) ?></td><td><?= num((int)$r['hits']) ?></td>
      <td><?= e(['register' => __('kayıt'), 'login' => __('giriş'), 'post' => __('mesaj'), 'import' => __('içe aktarma')][$r['source']] ?? (string)$r['source']) ?></td>
      <td><?= num((int)$r['others']) ?><?= $shared ? ' ⚠' : '' ?></td><td><?= num((int)$r['active']) ?></td>
      <td><button class="btn ghost sm" name="act" value="ipban" formaction="/yonetim/temizlik/onay/?one=<?= $id ?>&amp;ip=<?= rawurlencode((string)$r['ip']) ?>"<?= $protectStaff ? ' disabled' : '' ?>><?= __e('IP yasakla') ?></button></td></tr>
<?php endforeach; ?>
<?php if (!$ips): ?><tr><td colspan="8"><div class="empty"><?= __e('Bu üye için kayıtlı IP adresi yok.') ?></div></td></tr><?php endif; ?>
  </table></div></form>
  <p class="hint" style="padding:0 18px 12px"><?= __e('⚠ = ortak IP: aynı adresi başka hesaplar da kullanıyor (okul, şirket ya da operatör ortak adresi olabilir). Yasaklamadan önce onay penceresi bunu tekrar gösterir.') ?></p>
<?php endif; ?>
</section>
