<?php
/** Üye temizliği — yasaklı IP'ler ve yıldırılanlar. $bans (ip_bans + üye adı/veren adı) · $manual (Ayarlar → Güvenlik'ten elle girilen satırlar) · $users (yıldırılan üyeler) · $now · $own (kendi IP'n) · $back. */
?>
<p class="lead"><?= e(__('Yönetimden verilen süreli IP yasakları ve yıldırılan adresler/üyeler. IP yasakları «Ayarlar → Güvenlik → Siteye girişi yasaklı IP adresleri» listesine işaretli bir blok olarak yansır; süresi dolanlar kendiliğinden düşer.')) ?></p>

<section class="card"><div class="card-h"><span><?= __e('IP yasağı ya da yıldırması ekle') ?></span><span class="hint"><?= e(__('Sizin IP adresiniz: {ip} (yasaklanamaz)', ['ip' => $own])) ?></span></div><div class="card-b">
  <form method="post" action="/yonetim/temizlik/onay/" class="row" data-ucl data-neterr="<?= __e('Bağlantı hatası. Lütfen tekrar deneyin.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="ipban"><input type="hidden" name="report" value="ips"><input type="hidden" name="back" value="<?= e($back) ?>">
    <input type="text" name="custom" placeholder="<?= __e('203.0.113.9 ya da 203.0.113.0/24') ?>" maxlength="200" required style="max-width:340px" autocomplete="off">
    <button class="btn"><?= __e('Devam') ?></button>
    <span class="hint"><?= __e('Yasaklamadan önce o adresi kullanan diğer hesaplar gösterilir; ortak IP (NAT) uyarısı onay ister.') ?></span>
  </form>
</div></section>

<section class="card"><div class="card-h"><span><?= e(__('Yönetimden verilen yasaklar ve yıldırmalar ({n})', ['n' => count($bans)])) ?></span></div>
  <div class="tscroll"><table class="t">
    <tr><th><?= __e('Adres / aralık') ?></th><th><?= __e('Tür') ?></th><th><?= __e('Gerekçe') ?></th><th><?= __e('Üye') ?></th><th><?= __e('Veren') ?></th><th><?= __e('Başlangıç') ?></th><th><?= __e('Bitiş') ?></th><th></th></tr>
<?php foreach ($bans as $b): $exp = (int)$b['expires_at']; $gone = $exp > 0 && $exp <= $now; ?>
    <tr><td><code class="mdl-ip"><?= e($b['ip']) ?></code></td>
      <td><span class="prefix <?= $b['kind'] === 'ban' ? 'red' : 'orange' ?>"><?= $b['kind'] === 'ban' ? __e('Yasak') : __e('Yıldırma') ?></span></td>
      <td><?= e($b['reason']) ?></td><td><?= $b['username'] ? '<a href="/yonetim/temizlik/uye/' . (int)$b['user_id'] . '/">' . e($b['username']) . '</a>' : '—' ?></td><td><?= e($b['by_name'] ?? '—') ?></td>
      <td class="nw"><?= e(fdate((int)$b['created_at'])) ?></td>
      <td class="nw"><?= $exp ? e(fdatetime($exp)) . ($gone ? ' <span class="hint">(' . e(__('süresi doldu')) . ')</span>' : '') : e(__('Kalıcı')) ?></td>
      <td><?= adm_btn('/yonetim/temizlik/ip/kaldir/' . (int)$b['id'] . '/', e(__('Kaldır')), [], 'ghost sm', __('Bu kayıt kaldırılsın mı?')) ?></td></tr>
<?php endforeach; ?>
<?php if (!$bans): ?><tr><td colspan="8"><div class="empty"><?= __e('Yönetimden verilmiş IP yasağı ya da yıldırması yok.') ?></div></td></tr><?php endif; ?>
  </table></div>
</section>

<section class="card"><div class="card-h"><span><?= e(__('Elle girilen IP yasakları ({n})', ['n' => count($manual)])) ?></span><a href="/yonetim/ayarlar/guvenlik/"><?= __e('Ayarlar → Güvenlik') ?></a></div><div class="card-b">
<?php if ($manual): ?>
  <details><summary><?= __e('Listeyi göster') ?></summary><p class="ucl-manual"><?php foreach (array_slice($manual, 0, 300) as $m): ?><code class="mdl-ip"><?= e($m) ?></code> <?php endforeach; ?><?= count($manual) > 300 ? '… +' . (count($manual) - 300) : '' ?></p></details>
  <p class="hint"><?= __e('Bu satırlar bu sayfadan değiştirilmez; Ayarlar → Güvenlik sayfasından düzenlenir.') ?></p>
<?php else: ?><span class="hint"><?= __e('Elle girilmiş yasak yok.') ?></span><?php endif; ?>
</div></section>

<form method="post" action="/yonetim/temizlik/onay/" data-ucl data-neterr="<?= __e('Bağlantı hatası. Lütfen tekrar deneyin.') ?>"><?= csrf_field() ?><input type="hidden" name="report" value="ips"><input type="hidden" name="back" value="<?= e($back) ?>">
<section class="card"><div class="card-h"><span><?= e(__('Yıldırılan üyeler ({n})', ['n' => count($users)])) ?></span></div>
  <div class="tscroll"><table class="t">
    <tr><th><?= __e('Üye') ?></th><th><?= __e('Düzey') ?></th><th><?= __e('Son görülme') ?></th><th><?= __e('Mesaj') ?></th><th></th></tr>
<?php foreach ($users as $u): ?>
    <tr><td><a href="/yonetim/temizlik/uye/<?= (int)$u['id'] ?>/"><b><?= e($u['username']) ?></b></a><div class="hint"><?= e($u['email']) ?></div></td>
      <td><span class="prefix orange"><?= e(ucl_discourage_label((int)$u['discouraged'])) ?></span></td><td class="nw"><?= (int)$u['last_seen'] ? e(fdatetime((int)$u['last_seen'])) : '—' ?></td><td><?= num((int)$u['message_count']) ?></td>
      <td><button type="submit" class="btn ghost sm" name="act" value="undiscourage" formaction="/yonetim/temizlik/onay/?one=<?= (int)$u['id'] ?>"><?= __e('Yıldırmayı kaldır') ?></button></td></tr>
<?php endforeach; ?>
<?php if (!$users): ?><tr><td colspan="5"><div class="empty"><?= __e('Yıldırılan üye yok. Raporlardan ya da üye sayfasından «Yıldır» ile eklenir.') ?></div></td></tr><?php endif; ?>
  </table></div>
</section>
</form>
