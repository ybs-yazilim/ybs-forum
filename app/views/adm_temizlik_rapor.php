<?php
/**
 * Üye temizliği — rapor tablosu (4 rapor). Değişkenler: $key (never|inactive|suspect|bounce) · $base (rapor adresi) · $f (süzgeç) · $rows · $total · $pg · $flags (üye → içerik sayısı) · $bounce (e-posta → true)
 * · $cfg (bounce ayarları) · $groups · $scanned (tarama zamanı) · $qs (süzgeç sorgu dizgisi) · $back · $me.
 */
$isSuspect = $key === 'suspect'; $isBounce = $key === 'bounce';
$selectOpts = fn(array $o, string $cur) => implode('', array_map(fn($k, $l) => '<option value="' . e((string)$k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($o), $o));
$sortUrl = function (string $col) use ($base, $f) { $dir = (($f['sort'] ?? '') === $col && ($f['dir'] ?? '') !== 'desc') ? 'desc' : 'asc'; return $base . '?' . http_build_query(array_diff_key($f, ['sort' => 1, 'dir' => 1, 'sayfa' => 1]) + ['sort' => $col, 'dir' => $dir]); };
$th = function (string $col, string $label) use ($sortUrl, $f) { $on = ($f['sort'] ?? '') === $col; return '<th><a href="' . e($sortUrl($col)) . '"' . ($on ? ' class="ucl-sorted"' : '') . '>' . e($label) . ($on ? (($f['dir'] ?? 'asc') === 'desc' ? ' ▾' : ' ▴') : '') . '</a></th>'; };
$def = ['never' => ['days' => '', 'slack' => '', 'msg' => 'any', 'verified' => 'any'], 'inactive' => ['months' => '', 'msg' => '0', 'points' => 'any'], 'suspect' => ['threshold' => '', 'src' => 'all'], 'bounce' => []][$key];
$lead = [
    'never' => __('Kayıt olduktan sonra bir daha giriş yapmamış (son görülme ≈ kayıt zamanı) üyeler. Yönetici/moderatör, yasaklı ve beyaz listedeki hesaplar listelenmez.'),
    'inactive' => __('Uzun süredir giriş yapmayan üyeler. Varsayılan süzgeç mesajı olmayanları gösterir; mesajı olanlar için süzgeci değiştirin.'),
    'suspect' => __('Saçma kullanıcı adı / e-posta alanları taşıyan hesaplar: puanlı sezgisel denetim (rastgele görünen ad, reklam/kumar/ilaç sözcüğü, tek kullanımlık e-posta, aşırı nokta/rakam, karışık alfabe, aynı IP’den çok hesap…). Listeye yalnızca KORUNMAYANLAR girer: yönetici/moderatör, yasaklı, beyaz listedeki, çok mesajı olan ve çok eski üyeler hiç listelenmez. Yanlış alarmı «Beyaz listeye al» ile kalıcı çıkarın.'),
    'bounce' => __('E-posta altyapısı adreslerine ulaşılamadığını (kalıcı hata) bildirdiği ve üyenin GÜNCEL e-postası hâlâ o adres olan hesaplar. Adres değişmişse üye listelenmez.'),
][$key];
?>
<p class="lead"><?= e($lead) ?></p>

<section class="card"><div class="card-b">
<form method="get" action="<?= e($base) ?>" class="ucl-filter">
<?php if ($key === 'never'): ?>
  <label><?= __e('Kayıt en az (gün önce)') ?><input type="number" name="days" min="0" max="36500" value="<?= e($f['days'] ?? (string)ucl_int('cleanup_never_days', 30, 0, 36500)) ?>"></label>
  <label><?= __e('Tolerans (dakika)') ?><input type="number" name="slack" min="0" max="1440" value="<?= e($f['slack'] ?? (string)ucl_int('cleanup_never_slack', 60, 0, 1440)) ?>"></label>
  <label><?= __e('Mesaj') ?><select name="msg"><?= $selectOpts(['any' => __('Hepsi'), '0' => __('Hiç yok'), 'le5' => __('En çok 5')], $f['msg'] ?? 'any') ?></select></label>
  <label><?= __e('E-posta') ?><select name="verified"><?= $selectOpts(['any' => __('Hepsi'), 'yes' => __('Doğrulanmış'), 'no' => __('Doğrulanmamış')], $f['verified'] ?? 'any') ?></select></label>
<?php elseif ($key === 'inactive'): ?>
  <label><?= __e('Son giriş en az (ay önce)') ?><input type="number" name="months" min="1" max="600" value="<?= e($f['months'] ?? (string)ucl_int('cleanup_inactive_months', 24, 1, 600)) ?>"></label>
  <label><?= __e('Mesaj sayısı') ?><select name="msg"><?= $selectOpts(['0' => __('Hiç yok'), 'le5' => __('En çok 5'), 'any' => __('Hepsi')], $f['msg'] ?? '0') ?></select></label>
  <label><?= __e('Ödül puanı') ?><select name="points"><?= $selectOpts(['any' => __('Hepsi'), '0' => __('Sıfır'), 'pos' => __('Var')], $f['points'] ?? 'any') ?></select></label>
  <label><?= __e('Grup') ?><select name="group"><option value=""><?= __e('Hepsi') ?></option><?php foreach ($groups as $gid => $gt): if (in_array((int)$gid, [1, 3, 4], true)) continue; ?><option value="<?= (int)$gid ?>"<?= (string)($f['group'] ?? '') === (string)$gid ? ' selected' : '' ?>><?= e($gt) ?></option><?php endforeach; ?></select></label>
<?php elseif ($isSuspect): ?>
  <label><?= __e('Puan eşiği (0-100)') ?><input type="number" name="threshold" min="0" max="100" value="<?= e($f['threshold'] ?? (string)ucl_int('cleanup_suspect_threshold', 50, 0, 100)) ?>"></label>
  <label><?= __e('Kaynak') ?><select name="src"><?= $selectOpts(['all' => __('Hepsi'), 'name' => __('Kullanıcı adı'), 'mail' => __('E-posta'), 'ip' => __('IP')], $f['src'] ?? 'all') ?></select></label>
<?php endif; ?>
  <label><?= __e('Ara (ad / e-posta)') ?><input type="search" name="q" value="<?= e($f['q'] ?? '') ?>" maxlength="100"></label>
  <span class="row"><button class="btn sm"><?= __e('Süz') ?></button><a class="btn ghost sm" href="<?= e($base) ?>"><?= __e('Sıfırla') ?></a></span>
</form>
<?php if ($isSuspect): ?>
  <form method="post" action="/yonetim/temizlik/supheli/tara/" class="ucl-rescan"><?= csrf_field() ?><span class="hint"><?= e(__('Tarama: {t} (10 dakika önbellek)', ['t' => $scanned ? fdatetime($scanned) : '—'])) ?></span> <button class="btn ghost sm"><?= __e('Yeniden tara') ?></button></form>
<?php endif; ?>
</div></section>

<form method="post" action="/yonetim/temizlik/onay/" id="ucl-form" data-ucl data-neterr="<?= __e('Bağlantı hatası. Lütfen tekrar deneyin.') ?>">
<?= csrf_field() ?>
<input type="hidden" name="report" value="<?= e($key) ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="qs" value="<?= e($qs) ?>">
<section class="card ucl-card">
  <div class="card-h"><span><?= e(__n('{n} sonuç', '{n} sonuç', $total)) ?><?php if ($total > UCL_MAX_BATCH): ?> <span class="hint">· <?= e(__('Bir işlemde en çok {n} kayıt işlenir.', ['n' => UCL_MAX_BATCH])) ?></span><?php endif; ?></span>
    <span class="hint"><?= e(__('Sayfa {p} / {n}', ['p' => $pg['page'], 'n' => $pg['pages']])) ?></span></div>
  <div class="ucl-wrap">
  <table class="t ucl-t">
    <tr>
      <th class="ucl-cb"><input type="checkbox" data-ucl-all aria-label="<?= __e('Bu sayfadakilerin hepsini seç') ?>"></th>
      <?= $th($isSuspect ? 'score' : 'username', __('Üye')) ?><?= $th('email', __('E-posta')) ?><?= $th('joined', __('Kayıt')) ?><?= $th('seen', __('Son görülme')) ?><?= $th('msg', __('Mesaj')) ?>
      <?php if ($isSuspect): ?><th><?= __e('Puan') ?></th><?php endif; ?>
      <th><?= $isBounce ? __e('Geri dönme / otomatik silme') : __e('Gerekçe') ?></th><th></th>
    </tr>
<?php if (!$rows): ?>
    <tr><td colspan="<?= $isSuspect ? 10 : 9 ?>"><div class="empty"><?= __e('Bu süzgeçle listelenecek üye yok.') ?></div></td></tr>
<?php endif; ?>
<?php foreach ($rows as $u):
    $id = (int)$u['id']; $protected = ucl_is_staff($u) || !empty($u['is_banned']); $content = (int)($flags[$id] ?? 0); $em = mb_strtolower((string)$u['email']);
    $tags = [];
    if ($key === 'never') { $tags[] = [__('Hiç giriş yok'), 'orange']; if ($u['state'] === 'email_confirm') $tags[] = [__('E-posta doğrulanmamış'), 'red']; if (!(int)$u['message_count']) $tags[] = [__('Mesajı yok'), '']; }
    elseif ($key === 'inactive') { $tags[] = [__('Son giriş {t}', ['t' => fdate((int)$u['last_seen'])]), 'orange']; if (!(int)$u['message_count']) $tags[] = [__('Mesajı yok'), '']; if ((int)$u['trophy_points'] > 0) $tags[] = [__('Ödül puanı {n}', ['n' => (int)$u['trophy_points']]), 'green']; }
    elseif ($isSuspect) foreach ($u['labels'] as [$code, $w]) $tags[] = [ucl_label_text((string)$code) . ' +' . (int)$w, $w >= 50 ? 'red' : ($w >= 25 ? 'orange' : '')];
    if (!empty($bounce[$em]) && !$isBounce) $tags[] = [__('E-postası geri döndü'), 'red'];
    if ($content > 0) $tags[] = [__('İçeriği var ({n})', ['n' => $content]), 'green'];
    if ((int)$u['discouraged'] > 0) $tags[] = [__('Yıldırılıyor ({n})', ['n' => (int)$u['discouraged']]), 'orange'];
    $st = null; $trusted = true;
    if ($isBounce) {
        $trusted = ucl_bounce_source_trusted((string)$u['sup_source']); $since = (int)($u['pending_since'] ?: time());
        $st = $trusted ? ucl_bounce_state($u, $since, $cfg, $content > 0) : ['code' => 'external', 'at' => 0, 'why' => __('Dış kaynaklı geçersiz adres — otomatik silinmez.')];
    }
?>
    <tr<?= $protected ? ' class="ucl-prot"' : '' ?>>
      <td class="ucl-cb"><input type="checkbox" name="ids[]" value="<?= $id ?>" data-ucl-row<?= $protected ? ' disabled title="' . __e('Korumalı hesap') . '"' : '' ?>></td>
      <td><a href="/yonetim/temizlik/uye/<?= $id ?>/"><b><?= e($u['username']) ?></b></a> <a class="ucl-ext" href="<?= e(url_user($u)) ?>" target="_blank" rel="noopener" title="<?= __e('Profili aç') ?>">↗</a>
        <?php if (ucl_is_staff($u)): ?><span class="prefix blue"><?= __e('Yetkili') ?></span><?php endif; ?>
        <div class="hint"><?= e(ucl_state_label((string)$u['state'])) ?><?= !empty($u['is_banned']) ? ' · ' . e(__('Yasaklı')) : '' ?></div></td>
      <td class="ucl-mail"><?= e($u['email']) ?></td>
      <td class="nw"><?= e(fdate((int)$u['joined_at'])) ?></td>
      <td class="nw"><?= (int)$u['last_seen'] ? e(fdatetime((int)$u['last_seen'])) : '—' ?></td>
      <td class="nw"><?= num((int)$u['message_count']) ?></td>
<?php if ($isSuspect): ?>
      <td><span class="ucl-score <?= $u['score'] >= 70 ? 's3' : ($u['score'] >= 50 ? 's2' : 's1') ?>"><?= (int)$u['score'] ?></span></td>
<?php endif; ?>
      <td class="ucl-tags">
<?php if ($isBounce): ?>
        <span class="prefix <?= $trusted ? 'red' : 'orange' ?>" title="<?= __e('Engel listesine yazan kaynak') ?>"><?= e(ucl_bounce_source_label((string)$u['sup_source'])) ?></span>
        <div class="hint"><?= e(__('Geri dönme: {t}', ['t' => fdate((int)$u['sup_at'])])) ?></div>
        <?php if ($st['code'] === 'wait' || $st['code'] === 'ready'): ?><div><b><?= $st['code'] === 'ready' ? __e('Sıradaki günlük çalışmada silinecek') : e(__('Silinecek: {t}', ['t' => fdate((int)$st['at'])])) ?></b></div>
        <?php else: ?><div class="hint"><?= e($st['why'] !== '' ? $st['why'] : '') ?></div><?php endif; ?>
        <?php if ($content > 0): ?><span class="prefix green"><?= e(__('İçeriği var ({n})', ['n' => $content])) ?></span><?php endif; ?>
<?php else: foreach ($tags as [$tx, $cl]): ?><span class="prefix <?= e($cl) ?>"><?= e($tx) ?></span> <?php endforeach; endif; ?>
      </td>
      <td class="ucl-acts">
<?php if (!$protected): ?>
        <details class="ucl-menu"><summary class="btn ghost sm"><?= __e('İşlemler') ?> ▾</summary>
          <div class="ucl-pop">
<?php foreach ([['delete', __('Sil'), 'danger'], ['ban', __('Yasakla'), ''], ['ipban', __('IP yasakla'), ''], [(int)$u['discouraged'] ? 'undiscourage' : 'discourage', (int)$u['discouraged'] ? __('Yıldırmayı kaldır') : __('Yıldır'), ''], ['whitelist', __('Beyaz listeye al (yanlış alarm)'), '']] as [$a, $lbl, $cls]): ?>
            <button type="submit" class="ucl-it <?= e($cls) ?>" name="act" value="<?= e($a) ?>" formaction="/yonetim/temizlik/onay/?one=<?= $id ?>"><?= e($lbl) ?></button>
<?php endforeach; ?>
            <a class="ucl-it" href="/yonetim/temizlik/uye/<?= $id ?>/"><?= __e('Üye sayfası (IP’ler, ayrıntı)') ?></a>
          </div></details>
<?php else: ?><span class="hint"><?= __e('Korumalı') ?></span><?php endif; ?>
      </td>
    </tr>
<?php endforeach; ?>
  </table>
  </div>
</section>

<div class="ucl-bar" data-ucl-bar>
  <span class="ucl-sel"><b data-ucl-n>0</b> <?= __e('seçili') ?></span>
<?php if ($total > count($rows)): ?>
  <label class="chk ucl-scope"><input type="checkbox" name="scope" value="filter" data-ucl-scope> <?= e(__('Süzgeçteki tüm sonuçları seç (ilk {n})', ['n' => min(UCL_MAX_BATCH, $total)])) ?></label>
<?php endif; ?>
  <span class="row">
<?php foreach ([['delete', __('Sil'), 'danger'], ['ban', __('Yasakla'), 'warn'], ['ipban', __('IP yasakla'), 'ghost'], ['discourage', __('Yıldır'), 'ghost'], ['whitelist', __('Beyaz listeye al'), 'ghost']] as [$a, $lbl, $cls]): ?>
    <button type="submit" class="btn sm <?= e($cls) ?>" name="act" value="<?= e($a) ?>" data-ucl-need><?= e($lbl) ?></button>
<?php endforeach; ?>
  </span>
</div>
</form>
<?= pager($pg, fn(int $p) => $base . '?' . http_build_query($f + ['sayfa' => $p])) ?>
<p class="hint"><?= __e('Her işlemden önce kaç kaydın etkileneceğini, örnek adları ve geri alınamaz uyarısını gösteren bir onay penceresi açılır; silmeden önce yedek CSV yazılır (storage/yedek).') ?></p>
