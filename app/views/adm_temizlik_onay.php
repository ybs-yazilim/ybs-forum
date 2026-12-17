<?php
/**
 * Üye temizliği — onay penceresi (modal.js sözleşmesi: <h2 class="modal-title"> + form[data-ajax]). Her toplu işlemden ÖNCE gösterilir: kaç kayıt, örnek adlar, geri alınamaz uyarısı, gerekirse yazarak onay.
 * Değişkenler: $p (plan) · $tok · $act · $label · $users (üye no → satır) · $skip ([[no, ad, neden]]) · $flags (üye no → içerik sayısı; silmede) · $ips (IP seçenekleri; ipban) · $custom (elle girilen IP'ler) · $back · $own (kendi IP'n) · $cfg.
 */
$n = count($users); $sample = array_slice($users, 0, 10, true); $nContent = $act === 'delete' ? count(array_filter($flags, fn($c) => $c > 0)) : 0;
$btn = ['delete' => ['danger', __('Kalıcı olarak sil')], 'ban' => ['warn', __('Yasakla')], 'ipban' => ['warn', __('IP adresini yasakla')], 'discourage' => ['warn', __('Yıldır')], 'undiscourage' => ['ok', __('Yıldırmayı kaldır')], 'whitelist' => ['ok', __('Beyaz listeye al')], 'unwhitelist' => ['ok', __('Beyaz listeden çıkar')]][$act] ?? ['', __('Uygula')];
$needTyped = $act === 'delete';
?>
<h2 class="modal-title"><?= e($label) ?></h2>
<form method="post" action="/yonetim/temizlik/uygula/" class="mdl-form ucl-dlg" data-ajax data-ucl-dlg data-count="<?= (int)$n ?>" data-act="<?= e($act) ?>">
  <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($tok) ?>">
  <div class="mdl-b">
    <span class="mdl-hist" hidden></span><?php /* modal.js: .mdl-hist içeren parça geniş (760 px) pencerede açılır; IP ve örnek tabloları sığsın */ ?>
    <div class="mdl-err" role="alert" hidden></div>
<?php if ($n > 0): ?>
    <p class="mdl-lead"><?= e(match ($act) {
        'delete' => __n('{n} üye KALICI olarak silinecek.', '{n} üye KALICI olarak silinecek.', $n), 'ban' => __n('{n} üye yasaklanacak: giriş yapamaz ve yeni mesaj yazamaz.', '{n} üye yasaklanacak: giriş yapamaz ve yeni mesaj yazamaz.', $n),
        'ipban' => __n('{n} üyenin bilinen IP adresleri aşağıda; yasaklanacak adresleri seçin.', '{n} üyenin bilinen IP adresleri aşağıda; yasaklanacak adresleri seçin.', $n),
        'discourage' => __n('{n} üye yıldırılacak.', '{n} üye yıldırılacak.', $n), 'undiscourage' => __n('{n} üyenin yıldırması kaldırılacak.', '{n} üyenin yıldırması kaldırılacak.', $n),
        'whitelist' => __n('{n} üye beyaz listeye alınacak (raporlarda bir daha listelenmez, otomatik silinmez).', '{n} üye beyaz listeye alınacak (raporlarda bir daha listelenmez, otomatik silinmez).', $n),
        default => __n('{n} üye beyaz listeden çıkarılacak.', '{n} üye beyaz listeden çıkarılacak.', $n) }) ?></p>
    <table class="mdl-tbl ucl-sample"><thead><tr><th><?= __e('Örnek adlar') ?><?= $n > 10 ? ' <span class="hint">(' . e(__('ilk 10 / {n}', ['n' => $n])) . ')</span>' : '' ?></th><th><?= __e('E-posta') ?></th><th><?= __e('Mesaj') ?></th><?php if ($act === 'delete'): ?><th><?= __e('İçerik') ?></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($sample as $id => $u): ?>
      <tr><td><b><?= e($u['username']) ?></b> <span class="hint">#<?= (int)$id ?></span></td><td><?= e($u['email']) ?></td><td><?= num((int)$u['message_count']) ?></td><?php if ($act === 'delete'): ?><td><?= (int)($flags[$id] ?? 0) > 0 ? e(__('var ({n})', ['n' => (int)$flags[$id]])) : '—' ?></td><?php endif; ?></tr>
<?php endforeach; ?>
    </tbody></table>
<?php endif; ?>
<?php if ($skip): ?>
    <div class="mdl-note"><b><?= e(__n('{n} kayıt atlanacak (korumalı ya da uygun değil):', '{n} kayıt atlanacak (korumalı ya da uygun değil):', count($skip))) ?></b>
      <ul class="ucl-skip"><?php foreach (array_slice($skip, 0, 6) as [$sid, $sname, $why]): ?><li><b><?= e($sname) ?></b> — <?= e($why) ?></li><?php endforeach; ?><?php if (count($skip) > 6): ?><li>… +<?= count($skip) - 6 ?></li><?php endif; ?></ul></div>
<?php endif; ?>

<?php if ($act === 'delete'): ?>
    <fieldset class="mdl-fs"><legend><?= __e('İçerik politikası') ?></legend>
      <label class="mdl-opt"><input type="radio" name="content" value="auto" checked data-ucl-content> <span><?= __e('Otomatik: içeriği olmayan üye tamamen silinir; içeriği olanın mesajları «Silinmiş üye» adıyla saklanır') ?><?= $nContent ? ' <span class="hint">(' . e(__('{n} üyenin içeriği var', ['n' => $nContent])) . ')</span>' : '' ?></span></label>
      <label class="mdl-opt"><input type="radio" name="content" value="anonymize" data-ucl-content> <span><?= __e('Her zaman içeriği «Silinmiş üye» adıyla sakla') ?></span></label>
      <label class="mdl-opt"><input type="radio" name="content" value="delete" data-ucl-content> <span><?= __e('İçeriği de sil: üyenin mesajları ve konuları kalıcı silinir (başkalarının yanıtladığı konular ve özel mesajlar anonimleştirilerek saklanır)') ?></span></label>
    </fieldset>
    <label class="mdl-lbl" for="ucl-reason"><?= __e('Gerekçe') ?> <span class="hint">(<?= __e('yedek dosyasına ve günlüğe yazılır') ?>)</span></label>
    <input type="text" id="ucl-reason" name="reason" maxlength="250" autocomplete="off">
    <div class="mdl-note ucl-warn"><?= __e('Bu işlem GERİ ALINAMAZ. Silmeden önce her üyenin adı, e-postası, kayıt/son giriş tarihi ve mesaj sayısı storage/yedek/silinen-uyeler-GÜN.csv dosyasına yazılır; yazılamazsa silinmez. e-posta engel listesi (bülten çıkışı / geri dönen adres) kayıtları SİLİNMEZ.') ?></div>
    <label class="mdl-lbl" for="ucl-typed"><?= __e('Onaylamak için kutuya SİL yazın') ?> <span class="hint" data-ucl-typed-hint>(<?= __e('2 ya da daha fazla üye veya içerik silme için zorunlu') ?>)</span></label>
    <input type="text" id="ucl-typed" name="confirm_text" autocomplete="off" placeholder="<?= __e('SİL') ?>" data-ucl-typed>
<?php elseif ($act === 'ban'): ?>
    <label class="mdl-lbl" for="ucl-reason"><?= __e('Gerekçe') ?> <span class="hint">(<?= __e('üyeye gösterilmez') ?>)</span></label><input type="text" id="ucl-reason" name="reason" maxlength="250" autocomplete="off">
    <label class="mdl-lbl" for="ucl-days"><?= __e('Süre (gün)') ?> <span class="hint"><?= __e('0 = süresiz') ?></span></label><input type="number" id="ucl-days" name="days" min="0" max="3650" value="0" style="max-width:140px">
<?php elseif ($act === 'discourage'): ?>
    <label class="mdl-lbl" for="ucl-level"><?= __e('Yıldırma düzeyi') ?></label>
    <select id="ucl-level" name="level" style="max-width:260px"><?php foreach ([1, 2, 3] as $l): ?><option value="<?= $l ?>"<?= $l === 2 ? ' selected' : '' ?>><?= e(ucl_discourage_label($l)) ?></option><?php endforeach; ?></select>
    <table class="mdl-tbl ucl-eff"><thead><tr><th><?= __e('Etki') ?></th><?php foreach ([1, 2, 3] as $l): ?><th><?= $l ?></th><?php endforeach; ?></tr></thead><tbody>
      <tr><td><?= __e('Her gönderimde gecikme (sn)') ?></td><?php foreach ([1, 2, 3] as $l): $d = ucl_discourage_profile($l)['delay']; ?><td><?= (int)$d[0] ?>–<?= (int)$d[1] ?></td><?php endforeach; ?></tr>
      <tr><td><?= __e('«Sunucu meşgul» sayfası olasılığı') ?></td><?php foreach ([1, 2, 3] as $l): ?><td>%<?= (int)ucl_discourage_profile($l)['busy'] ?></td><?php endforeach; ?></tr>
      <tr><td><?= __e('Yeni konu / mesaj onay kuyruğuna düşer (başkaları görmez)') ?></td><?php foreach ([1, 2, 3] as $l): ?><td><?= ucl_discourage_profile($l)['moderate'] ? '✓' : '—' ?></td><?php endforeach; ?></tr>
      <tr><td><?= __e('Yeni özel konuşma alıcıya gösterilmez') ?></td><?php foreach ([1, 2, 3] as $l): ?><td><?= ucl_discourage_profile($l)['hide_pm'] ? '✓' : '—' ?></td><?php endforeach; ?></tr>
      <tr><td><?= __e('İçerik formlarında her gönderimde doğrulama sorusu') ?></td><?php foreach ([1, 2, 3] as $l): ?><td>✓</td><?php endforeach; ?></tr>
      <tr><td><?= __e('Başkalarına bildirim / e-posta üretmez') ?></td><?php foreach ([1, 2, 3] as $l): ?><td>✓</td><?php endforeach; ?></tr>
      <tr><td><?= __e('Saatte en çok gönderim (hız sınırı)') ?></td><?php foreach ([1, 2, 3] as $l): ?><td><?= (int)ucl_discourage_profile($l)['rate'] ?></td><?php endforeach; ?></tr>
    </tbody></table>
    <p class="mdl-hint"><?= __e('Yıldırılan üyeye hiçbir açıklama gösterilmez; site normal çalışır, yalnızca yavaş ve hatalı bir deneyim yaşar. Yönetici ve moderatörler yıldırılamaz.') ?></p>
    <label class="mdl-lbl" for="ucl-reason"><?= __e('Gerekçe') ?> <span class="hint">(<?= __e('yalnız yönetim günlüğüne') ?>)</span></label><input type="text" id="ucl-reason" name="reason" maxlength="250" autocomplete="off">
<?php elseif ($act === 'whitelist'): ?>
    <label class="mdl-lbl" for="ucl-reason"><?= __e('Not') ?> <span class="hint">(<?= __e('isteğe bağlı') ?>)</span></label><input type="text" id="ucl-reason" name="reason" maxlength="250" autocomplete="off">
<?php elseif ($act === 'ipban'): ?>
    <?php if ($ips): ?>
    <table class="mdl-tbl ucl-ips"><thead><tr><th></th><th><?= __e('IP adresi') ?></th><th><?= __e('Üye') ?></th><th><?= __e('Başka hesap') ?></th><th><?= __e('Son 30 gün aktif') ?></th></tr></thead><tbody>
<?php foreach ($ips as $r): $shared = $r['others'] >= 3 || $r['active'] >= 2; $isOwn = $own !== '' && $r['ip'] === $own; ?>
      <tr<?= $shared ? ' class="ucl-shared"' : '' ?>><td><input type="checkbox" name="ips[]" value="<?= e($r['ip']) ?>"<?= (!$r['public'] || $isOwn) ? ' disabled' : '' ?><?= (string)($p['ip'] ?? '') === $r['ip'] ? ' checked' : '' ?>></td>
        <td><code class="mdl-ip"><?= e($r['ip']) ?></code><?php if (!$r['public']): ?> <span class="hint"><?= __e('özel/yerel — yasaklanamaz') ?></span><?php elseif ($isOwn): ?> <span class="hint"><?= __e('sizin adresiniz — yasaklanamaz') ?></span><?php endif; ?>
          <div class="hint"><?= e(fdate((int)$r['last_at'])) ?></div></td>
        <td><?= e(implode(', ', array_slice($r['users'], 0, 3))) ?><?= count($r['users']) > 3 ? ' +' . (count($r['users']) - 3) : '' ?></td>
        <td><?= num((int)$r['others']) ?><?= $shared ? ' ⚠' : '' ?></td><td><?= num((int)$r['active']) ?></td></tr>
<?php endforeach; ?>
    </tbody></table>
    <?php elseif ($n > 0): ?><div class="mdl-note"><?= __e('Seçilen üyeler için kayıtlı IP adresi yok (IP kayıtları kayıt, giriş ve mesaj yazarken tutulur; «Mesajlarda IP adresini kaydetme» açıksa hiç tutulmaz). Aşağıya adres/aralık yazabilirsiniz.') ?></div>
    <?php endif; ?>
    <label class="mdl-lbl" for="ucl-custom"><?= __e('Adres ya da aralık yazın') ?> <span class="hint"><?= __e('örn. 203.0.113.9 veya 203.0.113.0/24 (IPv4 en çok /24, IPv6 en çok /48)') ?></span></label>
    <input type="text" id="ucl-custom" name="custom_ip" maxlength="200" autocomplete="off" value="<?= e(implode(' ', array_map(fn($c) => $c['raw'], array_filter($custom, fn($c) => $c['bad'] === '')))) ?>">
<?php foreach ($custom as $c): ?>
    <div class="mdl-note<?= $c['bad'] !== '' ? ' ucl-bad' : '' ?>"><code class="mdl-ip"><?= e($c['ip']) ?></code> — <?= $c['bad'] !== '' ? e($c['bad']) : e(__('{n} hesap bu adresi/aralığı kullanmış (son 30 günde aktif onaylı üye: {a}).', ['n' => $c['users'], 'a' => $c['active']])) ?></div>
<?php endforeach; ?>
    <fieldset class="mdl-fs" style="margin-top:12px"><legend><?= __e('Tür') ?></legend>
      <label class="mdl-opt"><input type="radio" name="kind" value="ban" checked> <span><?= __e('Yasakla: bu adresten siteye hiç girilemez') ?></span></label>
      <label class="mdl-opt"><input type="radio" name="kind" value="discourage"> <span><?= __e('Yıldır: bu adresten gelen gönderimler yavaşlar (yasak değil)') ?></span></label>
    </fieldset>
    <label class="mdl-lbl" for="ucl-days"><?= __e('Süre (gün)') ?> <span class="hint"><?= __e('0 = kalıcı; süresi dolan yasak kendiliğinden düşer') ?></span></label><input type="number" id="ucl-days" name="days" min="0" max="3650" value="30" style="max-width:140px">
    <label class="mdl-lbl" for="ucl-reason"><?= __e('Gerekçe') ?></label><input type="text" id="ucl-reason" name="reason" maxlength="250" autocomplete="off">
    <label class="mdl-opt ucl-ack"><input type="checkbox" name="ack_shared" value="1"> <span><?= __e('Ortak IP uyarısını anladım: bu adres okul, şirket ya da operatör (NAT) adresi olabilir ve başka kişileri de engelleyebilir.') ?></span></label>
    <p class="mdl-hint"><?= __e('Kendi IP adresiniz, yönetici/moderatörlerin bilinen adresleri ve özel/yerel aralıklar yasaklanamaz.') ?></p>
<?php else: ?>
    <p class="mdl-hint"><?= __e('Bu işlem geri alınabilir.') ?></p>
<?php endif; ?>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn <?= e($btn[0]) ?>" data-ucl-submit><?= e($btn[1]) ?></button></div>
</form>
