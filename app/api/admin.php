<?php
declare(strict_types=1);
/**
 * Yönetim → Entegrasyon (API) sayfalarının kodu (yollar: app/routes_adm_entegrasyon.php; yalnız o sayfalar açılınca yüklenir). Önek: apia_.
 * Yalnız yönetici; POST'larda CSRF yönlendiricide yapılır; işlemler mod_log ile günlüklenir (KİŞİSEL VERİ ve gizli anahtar günlüğe YAZILMAZ).
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/sync.php';

// ================================================================ ortak parçalar
function apia_tabs(string $cur): string
{
    return adm_tabs([['keys', __('Anahtarlar'), '/yonetim/entegrasyon/'], ['sync', __('Eşitleme (itme)'), '/yonetim/entegrasyon/esitleme/'], ['export', __('Dışa aktarım'), '/yonetim/entegrasyon/disa-aktar/']], $cur);
}
/** gg/aa/yyyy → o günün son anı (unix); boş → 0; geçersiz → null. */
function apia_date_in(string $s): ?int
{
    $s = trim($s); if ($s === '') return 0;
    if (!preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~', $s, $m) || !checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return null;
    return mktime(23, 59, 59, (int)$m[2], (int)$m[1], (int)$m[3]);
}
/** Kapsam onay kutuları. $allowed: gösterilecek kapsamlar. */
function apia_scope_boxes(string $name, array $checked, array $allowed): string
{
    $h = '';
    foreach (api_scope_defs() as $k => $label) if (in_array($k, $allowed, true))
        $h .= '<label style="display:flex;gap:9px;align-items:flex-start;margin:7px 0;font-weight:400"><input type="checkbox" name="' . e($name) . '[]" value="' . e($k) . '"' . (in_array($k, $checked, true) ? ' checked' : '')
            . ' style="width:auto;height:auto;margin-top:4px"><span><code>' . e($k) . '</code> — ' . e(__($label)) . '</span></label>';
    return $h;
}
function apia_post_scopes(string $name, array $allowed): array
{
    $in = $_POST[$name] ?? []; $o = [];
    foreach (is_array($in) ? $in : [] as $s) if (is_string($s) && in_array($s, $allowed, true)) $o[] = $s;
    return api_scopes_normalize($o);
}
function apia_code_badge(int $c): string { return '<span class="badge2 ' . ($c >= 500 ? 'red' : ($c >= 400 ? 'orange' : 'green')) . '">' . $c . '</span>'; }
function apia_tiles(array $t): string
{
    $h = '<div class="tiles">'; foreach ($t as [$l, $n, $cls, $s]) $h .= '<div class="tile ' . e($cls) . '"><div class="l">' . e($l) . '</div><div class="n" style="font-size:22px">' . e((string)$n) . '</div>' . ($s !== '' ? '<div class="s">' . e($s) . '</div>' : '') . '</div>';
    return $h . '</div>';
}
function apia_nostore(): void { header('Cache-Control: no-store'); header('Pragma: no-cache'); }
/** Bir kez gösterilen gizli değer kutusu (yeni anahtar / yeni imza gizli anahtarı). */
function apia_reveal_card(string $title, string $secret, string $note, string $extra = ''): string
{
    return '<section class="card" style="border:2px solid var(--a-warn)"><div class="card-h">' . e($title) . '</div><div class="card-b"><p>' . e($note) . '</p>'
        . '<pre class="code" id="apia-secret" style="user-select:all">' . e($secret) . '</pre>'
        . '<button class="btn" type="button" onclick="var t=document.getElementById(\'apia-secret\').textContent;if(navigator.clipboard){navigator.clipboard.writeText(t)}else{var r=document.createRange();r.selectNode(document.getElementById(\'apia-secret\'));getSelection().removeAllRanges();getSelection().addRange(r);document.execCommand(\'copy\')}this.textContent=this.dataset.ok" data-ok="' . e(__('Kopyalandı')) . '">' . e(__('Kopyala')) . '</button>'
        . $extra . '</div></section>';
}

// ================================================================ 1) ANAHTARLAR
function apia_page_keys(?array $reveal): void
{
    api_schema_ensure(); $now = time(); if ($reveal) apia_nostore();
    $keys = all('SELECT * FROM api_keys ORDER BY (iptal>0), id DESC'); $base = site_url() . '/api/v1';
    $use = []; foreach (all('SELECT key_id, COUNT(*) n, SUM(code>=400) e FROM api_log WHERE created_at>? GROUP BY key_id', [$now - 86400]) as $r) $use[(int)$r['key_id']] = $r;
    $active = count(array_filter($keys, fn($k) => api_key_state_error($k) === null)); $tot = array_sum(array_map(fn($r) => (int)$r['n'], $use)); $err = array_sum(array_map(fn($r) => (int)$r['e'], $use));
    $h = '<h1 class="page">' . __e('Entegrasyon (API)') . '</h1><p class="lead">' . __e('Dış sistemlerin (ERP/CRM, YBS «Reklam Yönetimi») forum üyelerine ve e-posta engel listesine güvenli erişimi. Anahtar başına kapsam, IP izni, bitiş tarihi ve hız sınırı verilir. Bültenden çıkan, geçersiz ya da rızasız adresler pazarlama listesine ASLA girmez; API\'den engel kaldırılamaz.') . '</p>' . apia_tabs('keys');
    if ($reveal) {
        $curl = 'curl -H "Authorization: Bearer ' . $reveal['key'] . '" ' . $base . '/ping';
        $h .= apia_reveal_card($reveal['rotated'] ? __('Anahtar yenilendi — eski anahtar artık ÇALIŞMAZ') : __('Yeni anahtar oluşturuldu'), $reveal['key'],
            __('Bu anahtar yalnızca ŞİMDİ gösterilir; sunucuda yalnız özeti saklanır ve bir daha görüntülenemez. Güvenli bir yere kaydedin. Kaybederseniz «Yenile» ile yenisini üretin.'),
            '<p style="margin:14px 0 4px">' . e(__('Hemen deneyin:')) . '</p><pre class="code" style="user-select:all">' . e($curl) . '</pre>');
    }
    if (api_cfg('api_enabled') !== '1') $h .= '<section class="card" style="border:2px solid var(--a-err)"><div class="card-b"><b>' . __e('API şu an KAPALI.') . '</b> ' . __e('/api/v1/ adresi (ping dahil) yalnızca 503 verir; anahtar oluşturabilirsiniz ama kullanılamaz. Açmak için aşağıdaki «Genel ayarlar» bölümünde «API\'yi etkinleştir» kutusunu işaretleyip kaydedin.') . '</div></section>';
    $h .= apia_tiles([[__('Etkin anahtar'), $active, '', ''], [__('Son 24 saat istek'), num($tot), 'ok', ''], [__('Son 24 saat hata (4xx/5xx)'), num($err), $err ? 'warn' : '', ''],
        [__('API durumu'), api_cfg('api_enabled') === '1' ? __('Etkin') : __('Devre dışı'), api_cfg('api_enabled') === '1' ? 'ok' : 'bad', api_cfg('api_require_https') === '1' ? __('HTTPS zorunlu') : __('HTTPS zorunlu DEĞİL')]]);
    // ---- nasıl bağlanırım
    $h .= '<section class="card"><div class="card-h">' . __e('Nasıl bağlanırım?') . '</div><div class="card-b"><p>' . __e('Taban adres:') . ' <code>' . e($base) . '/</code> · ' . __e('Kimlik doğrulama yalnızca başlıkla yapılır (adrese yazılan anahtar REDDEDİLİR):') . '</p>'
        . '<pre class="code">curl -H "Authorization: Bearer &lt;' . e(__('ANAHTAR')) . '&gt;" ' . e($base) . '/ping
curl -H "Authorization: Bearer &lt;' . e(__('ANAHTAR')) . '&gt;" "' . e($base) . '/members?limit=100"
curl -H "Authorization: Bearer &lt;' . e(__('ANAHTAR')) . '&gt;" "' . e($base) . '/marketing/contacts"
curl -H "Authorization: Bearer &lt;' . e(__('ANAHTAR')) . '&gt;" "' . e($base) . '/changes?since_id=0"
curl -X POST -H "Authorization: Bearer &lt;' . e(__('ANAHTAR')) . '&gt;" -H "Content-Type: application/json" -d \'{"items":[{"email":"kisi@ornek.com","reason":"unsubscribed","source":"ybs"}]}\' ' . e($base) . '/suppressions</pre>'
        . '<p class="hint">' . __e('Tam belge (kapsamlar, hata kodları, sayfalama, artımlı eşitleme, imza doğrulama örnekleri): docs/API.md — İngilizce kısa özet: docs/API.en.md.') . '</p></div></section>';
    // ---- genel ayarlar
    $fieldOpts = '<option value="0">' . __e('Otomatik (başlığı «soyad» içeren alan)') . '</option>'; foreach (user_fields() as $f) $fieldOpts .= '<option value="' . (int)$f['id'] . '"' . ((int)api_cfg('api_name_field') === (int)$f['id'] ? ' selected' : '') . '>' . e((string)$f['title']) . '</option>';
    $h .= '<section class="card"><div class="card-h">' . __e('Genel ayarlar') . '</div><div class="card-b"><form method="post" action="/yonetim/entegrasyon/ayar/" class="form">' . csrf_field()
        . adm_sw('api_enabled', __e('API\'yi etkinleştir'), api_cfg('api_enabled') === '1', __e('Kapalıyken (varsayılan) /api/v1/ yalnızca 503 verir. Sonradan kapatmak acil durum anahtarıdır: tüm anahtarlar anında devre dışı kalır.'))
        . adm_sw('api_require_https', __e('HTTPS zorunlu'), api_cfg('api_require_https') === '1', __e('Anahtar düz HTTP ile gönderilemesin. localhost / 127.0.0.1 hariçtir. Yalnız yerel denemede kapatın.'))
        . '<label>' . __e('Pazarlama listesinde ad kaynağı') . '</label><select name="api_mkt_name"><option value="profile"' . (api_cfg('api_mkt_name') === 'profile' ? ' selected' : '') . '>' . __e('Profildeki ad-soyad alanı (yoksa kullanıcı adı)') . '</option><option value="username"'
        . (api_cfg('api_mkt_name') === 'username' ? ' selected' : '') . '>' . __e('Yalnız kullanıcı adı') . '</option></select>'
        . '<label>' . __e('Ad-soyad alanı') . '</label><select name="api_name_field">' . $fieldOpts . '</select>'
        . '<label>' . __e('Aynı adresten başarısız kimlik denemesi sınırı (10 dakikada)') . '</label><input type="number" name="api_fail_max" min="3" max="100" value="' . (int)api_cfg('api_fail_max') . '" style="max-width:140px">'
        . '<div class="hint">' . __e('Sınır aşılınca o IP adresi 10 dakika kilitlenir (kaba kuvvet koruması).') . '</div>'
        . '<div class="savebar"><button class="btn">' . __e('Kaydet') . '</button></div></form></div></section>';
    // ---- anahtar listesi
    $h .= '<section class="card"><div class="card-h">' . __e('Anahtarlar') . '</div><div class="tscroll"><table class="t"><tr><th>' . __e('Ad') . '</th><th>' . __e('Anahtar') . '</th><th>' . __e('Kapsamlar') . '</th><th>' . __e('IP izin listesi') . '</th><th>' . __e('Geçerlilik sonu') . '</th><th>' . __e('Son kullanım zamanı') . '</th><th>' . __e('24 saat') . '</th><th>' . __e('Sınır') . '</th><th>' . __e('Durum') . '</th><th></th></tr>';
    foreach ($keys as $k) {
        $id = (int)$k['id']; $st = api_key_state_error($k);
        $badge = $st === 'revoked_key' ? '<span class="badge2 red">' . __e('İptal edildi') . '</span>' : ($st === 'expired_key' ? '<span class="badge2 orange">' . __e('Süresi doldu') . '</span>' : '<span class="badge2 green">' . __e('Geçerli') . '</span>');
        $sc = ''; foreach (api_key_scopes($k) as $s) $sc .= '<span class="badge2' . ($s === 'members:profile' || $s === 'suppressions:write' ? ' orange' : '') . '" style="margin:1px 2px 1px 0">' . e($s) . '</span>';
        $ips = trim((string)$k['ip_izin']) !== '' ? e(implode(', ', preg_split('~\s+~', trim((string)$k['ip_izin'])) ?: [])) : '<span class="hint">' . __e('her adres') . '</span>';
        $u = $use[$id] ?? null;
        $act = $st === null ? adm_btn('/yonetim/entegrasyon/anahtar/' . $id . '/yenile/', __e('Anahtarı yenile'), [], 'ghost sm', __('Anahtar yenilensin mi? ESKİ ANAHTAR HEMEN ÇALIŞMAZ; yenisi bir kez gösterilir.'))
            . ' ' . adm_btn('/yonetim/entegrasyon/anahtar/' . $id . '/iptal/', __e('Anahtarı iptal et'), [], 'danger sm', __('Anahtar iptal edilsin mi? Bu anahtarı kullanan sistem erişimini hemen kaybeder; geri alınamaz.')) : '';
        $h .= '<tr><td><b>' . e((string)$k['ad']) . '</b></td><td><code>' . e((string)$k['key_prefix']) . '…</code></td><td>' . $sc . '</td><td>' . $ips . '</td><td class="nw">' . ((int)$k['bitis'] ? e(fdate((int)$k['bitis'])) : '<span class="hint">' . __e('süresiz geçerli') . '</span>')
            . '</td><td class="nw">' . ((int)$k['son_kullanim'] ? e(fdatetime((int)$k['son_kullanim'])) . '<div class="hint">' . e((string)$k['son_ip']) . '</div>' : '<span class="hint">' . __e('hiç kullanılmadı') . '</span>') . '</td><td class="nw">' . ($u ? num((int)$u['n']) . ((int)$u['e'] ? ' <span class="badge2 orange">' . __e('{n} hata', ['n' => num((int)$u['e'])]) . '</span>' : '') : '0')
            . '</td><td class="nw">' . __e('{n}/dk', ['n' => num((int)$k['dakika_limiti'])]) . '</td><td>' . $badge . '</td><td class="nw">' . $act . '</td></tr>';
    }
    if (!$keys) $h .= '<tr><td colspan="10"><div class="empty">' . __e('Henüz anahtar yok. Aşağıdan oluşturun.') . '</div></td></tr>';
    $h .= '</table></div></section>';
    // ---- yeni anahtar
    $h .= '<section class="card"><div class="card-h">' . __e('Yeni anahtar oluştur') . '</div><div class="card-b"><form method="post" action="/yonetim/entegrasyon/anahtar/ekle/" class="form">' . csrf_field()
        . '<label>' . __e('Ad (anahtarı kullanacak sistem)') . '</label><input name="ad" required maxlength="80" placeholder="' . e(__('örn. YBS Reklam Yönetimi')) . '">'
        . '<label>' . __e('Kapsamlar (en az ayrıcalık: yalnız gerekeni verin)') . '</label>' . apia_scope_boxes('sc', ['members:read'], array_keys(api_scope_defs()))
        . '<div class="hint">' . __e('Üye e-postası ya da profil alanı vermek için «Üye listesi» kapsamı da gerekir (kendiliğinden eklenir). Turuncu kapsamlar kişisel veri/yazma yetkisi taşır.') . '</div>'
        . '<label>' . __e('İzinli IP adresleri (isteğe bağlı)') . '</label><textarea name="ip_izin" rows="3" placeholder="203.0.113.10&#10;198.51.100.0/24"></textarea><div class="hint">' . __e('Satır başına bir IP ya da CIDR. Boş = her adresten. Yalnız YBS sunucusunun çıkış adresini yazmanız önerilir.') . '</div>'
        . '<label>' . __e('Bitiş tarihi (isteğe bağlı)') . '</label><input name="bitis" maxlength="10" placeholder="' . e(__('gg/aa/yyyy')) . '" style="max-width:180px">'
        . '<label>' . __e('Dakikada en çok istek') . '</label><input type="number" name="dakika" min="1" max="6000" value="120" style="max-width:140px">'
        . '<div class="savebar"><button class="btn">' . __e('Anahtar oluştur') . '</button></div></form></div></section>';
    // ---- son 100 istek
    $h .= '<section class="card"><div class="card-h"><span>' . __e('Son 100 istek') . '</span><span class="hint">' . __e('Kişisel veri YOK: yol (sorgusuz), kod, süre, anahtar, IP') . '</span></div><div class="tscroll"><table class="t"><tr><th>' . __e('Zaman') . '</th><th>' . __e('Anahtar') . '</th><th>' . __e('İstek') . '</th><th>' . __e('Kod') . '</th><th>' . __e('Süre') . '</th><th>IP</th></tr>';
    foreach (all('SELECT l.*, k.ad, k.key_prefix FROM api_log l LEFT JOIN api_keys k ON k.id=l.key_id ORDER BY l.id DESC LIMIT 100') as $r)
        $h .= '<tr><td class="nw">' . e(fdate((int)$r['created_at']) . ' ' . date('H:i:s', (int)$r['created_at'])) . '</td><td>' . ((int)$r['key_id'] ? e((string)$r['ad']) . ' <code>' . e((string)$r['key_prefix']) . '…</code>' : '<span class="hint">—</span>')
            . '</td><td><code>' . e((string)$r['method'] . ' ' . (string)$r['path']) . '</code></td><td>' . apia_code_badge((int)$r['code']) . '</td><td class="nw">' . (int)$r['ms'] . ' ms</td><td class="nw">' . e((string)$r['ip']) . '</td></tr>';
    $h .= '</table></div></section>';
    admin_page(N_('Entegrasyon (API)'), $h);
}
function apia_save_general(): void
{
    api_schema_ensure();
    api_cfg_set('api_enabled', post('api_enabled') === '1' ? '1' : '0'); api_cfg_set('api_require_https', post('api_require_https') === '1' ? '1' : '0');
    api_cfg_set('api_mkt_name', post('api_mkt_name') === 'username' ? 'username' : 'profile'); api_cfg_set('api_name_field', (string)max(0, (int)post('api_name_field')));
    api_cfg_set('api_fail_max', (string)max(3, min(100, (int)post('api_fail_max'))));
    mod_log('api_settings', 'settings', 0, 'enabled=' . api_cfg('api_enabled') . ' https=' . api_cfg('api_require_https') . ' name=' . api_cfg('api_mkt_name'));
    flash(__('Ayarlar kaydedildi.')); redirect('/yonetim/entegrasyon/');
}
function apia_key_add(): void
{
    api_schema_ensure(); $errs = []; $name = mb_substr(post('ad'), 0, 80);
    if ($name === '') $errs[] = __('Anahtara bir ad verin.');
    $sc = apia_post_scopes('sc', array_keys(api_scope_defs())); if (!$sc) $errs[] = __('En az bir kapsam seçin.');
    [$ips, $bad] = api_ip_list_parse(post('ip_izin')); if ($bad) $errs[] = __('Geçersiz IP/CIDR: {x}', ['x' => implode(', ', array_slice($bad, 0, 5))]);
    $exp = apia_date_in(post('bitis')); if ($exp === null) $errs[] = __('Bitiş tarihi gg/aa/yyyy biçiminde olmalı.'); elseif ($exp > 0 && $exp < time()) $errs[] = __('Bitiş tarihi geçmişte olamaz.');
    $per = post('dakika') === '' ? 120 : (int)post('dakika'); if ($per < 1 || $per > 6000) $errs[] = __('Dakikalık sınır 1 ile 6000 arasında olmalı.');
    if ($errs) { foreach ($errs as $e) flash($e, 'err'); redirect('/yonetim/entegrasyon/'); }
    $r = api_key_create($name, $sc, $ips, (int)$exp, $per, (int)(me()['id'] ?? 0));
    mod_log('api_key_create', 'api_key', $r['id'], mb_substr($name . ' · ' . implode(',', $sc), 0, 480));             // anahtarın KENDİSİ günlüğe yazılmaz
    apia_page_keys(['key' => $r['key'], 'rotated' => false]);
}
function apia_key_revoke(int $id): void
{
    $k = one('SELECT * FROM api_keys WHERE id=?', [$id]);
    if (!$k) flash(__('Anahtar bulunamadı.'), 'err'); elseif (api_key_revoke($id)) { mod_log('api_key_revoke', 'api_key', $id, (string)$k['ad']); flash(__('Anahtar iptal edildi.')); } else flash(__('Anahtar zaten iptal edilmiş.'), 'err');
    redirect('/yonetim/entegrasyon/');
}
function apia_key_rotate(int $id): void
{
    $k = one('SELECT * FROM api_keys WHERE id=?', [$id]);
    if (!$k) { flash(__('Anahtar bulunamadı.'), 'err'); redirect('/yonetim/entegrasyon/'); }
    $new = api_key_rotate($id); if ($new === null) { flash(__('İptal edilmiş anahtar yenilenemez; yeni bir anahtar oluşturun.'), 'err'); redirect('/yonetim/entegrasyon/'); }
    mod_log('api_key_rotate', 'api_key', $id, (string)$k['ad']);
    apia_page_keys(['key' => $new, 'rotated' => true]);
}

// ================================================================ 2) EŞİTLEME (İTME)
/** Teslimat/eşitleme hata kodunun okunur metni. */
function apia_err_text(string $c): string
{
    return match (true) {
        $c === '' => '', $c === 'timeout' => __('zaman aşımı (10 sn)'), $c === 'connect_failed' => __('bağlanılamadı'), $c === 'tls_error' => __('TLS/sertifika hatası'), $c === 'response_too_large' => __('yanıt çok büyük'),
        $c === 'redirect_not_followed' => __('yönlendirme alındı (izlenmez)'), $c === 'curl_missing' => __('sunucuda cURL eklentisi yok'), str_starts_with($c, 'http_') => __('HTTP {c} yanıtı', ['c' => substr($c, 5)]),
        default => api_ssrf_message($c),
    };
}
function apia_sync_result_text(array $r): string
{
    $s = (string)($r['status'] ?? '');
    return match ($s) {
        'ok' => __('Eşitleme tamamlandı: {n} paket gönderildi.', ['n' => (int)($r['sent'] ?? 0)]),
        'nothing' => __('Gönderilecek yeni değişiklik yok.'),
        'waiting' => __('Yeniden deneme zamanı henüz gelmedi (artan bekleme).'),
        'blocked_dead' => __('Teslim edilemeyen (ölü) paket var; önce «yeniden dene» ya da «atla» deyin.'),
        'halted' => __('Eşitleme ACİL DURDURULMUŞ; önce yeniden başlatın.'),
        'not_configured' => __('Hedef adres tanımlı değil.'),
        'no_secret' => __('Gizli anahtar tanımlı değil.'),
        'busy' => __('Başka bir eşitleme çalışıyor.'),
        'error' => __('Hata: {e}', ['e' => apia_err_text((string)($r['error'] ?? ''))]),
        'dry' => __('Kuru çalıştırma (hiçbir şey gönderilmedi, imleç değişmedi): {c} değişiklik · {m} üye · {u} pazarlama kişisi eklenir/güncellenir · {r} çıkarılır · {s} engel kaydı · yaklaşık {b} paket.',
            ['c' => $r['changes'] ?? 0, 'm' => $r['members'] ?? 0, 'u' => $r['upsert'] ?? 0, 'r' => $r['remove'] ?? 0, 's' => $r['suppressions'] ?? 0, 'b' => $r['batches'] ?? 0]),
        default => $s,
    };
}
function apia_page_sync(?string $reveal): void
{
    api_schema_ensure(); $now = time(); if ($reveal !== null) apia_nostore();
    $st = api_sync_status(); $halt = api_cfg('api_sync_halt') === '1'; $en = api_cfg('api_sync_enabled') === '1'; $sc = api_sync_scopes(); $last = $st['last'];
    $h = '<h1 class="page">' . __e('Entegrasyon (API)') . '</h1><p class="lead">' . __e('YBS çekmeye ek olarak, forum belirlenen zamanlarda değişiklikleri YBS sistemine KENDİSİ gönderebilir (imzalı toplu istek, yeniden deneme, teslimat günlüğü). İki mod birlikte çalışır; itme isteğe bağlıdır.') . '</p>' . apia_tabs('sync');
    if ($reveal !== null) $h .= apia_reveal_card(__('Yeni imza gizli anahtarı'), $reveal, __('İstekleri imzalamak için kullanılır (HMAC-SHA256). YBS alıcısına şimdi girin: bu değer bir daha gösterilmez.'));
    $h .= apia_tiles([[__('Durum'), $halt ? __('ACİL DURDURULDU') : ($en ? __('Etkin') : __('Devre dışı')), $halt ? 'bad' : ($en ? 'ok' : ''), api_cfg('api_sync_url') === '' ? __('hedef adres yok') : ''],
        [__('Bekleyen değişiklik'), num($st['pending_changes']), $st['pending_changes'] ? 'warn' : 'ok', __('akış no {a} / {b}', ['a' => $st['cursor'], 'b' => $st['latest']])],
        [__('Son çalışma'), $last ? fdatetime((int)$last['at']) : '—', $last && in_array($last['status'] ?? '', ['error', 'blocked_dead'], true) ? 'bad' : '', $last ? apia_sync_result_text($last) : ''],
        [__('Sonraki çalışma'), $st['next'] ? fdatetime((int)$st['next']) : '—', '', '']]);
    if ($st['dead']) {
        $h .= '<section class="card" style="border:2px solid var(--a-err)"><div class="card-h">' . __e('Teslim edilemeyen paketler (ölü mektup) — akış DURDU') . '</div><div class="card-b"><p>' . __e('Paket 6 denemede de teslim edilemedi. Alıcı sorununu giderip «Yeniden dene» deyin; ya da paketi «Atla» (YBS eksik kalanı GET /members ve /changes ile çekebilir).') . '</p>';
        foreach (all("SELECT * FROM api_push WHERE state='dead' ORDER BY id") as $b)
            $h .= '<div class="row" style="margin:6px 0"><code>' . e((string)$b['batch']) . '</code> <span class="hint">' . e(__('{n} değişiklik · {s} engel kaydı · son hata: {e}', ['n' => (int)$b['n_changes'], 's' => (int)$b['n_sup'], 'e' => apia_err_text((string)$b['error'])])) . '</span> '
                . adm_btn('/yonetim/entegrasyon/esitleme/paket/' . (int)$b['id'] . '/yeniden/', __e('Yeniden dene'), [], 'sm') . ' '
                . adm_btn('/yonetim/entegrasyon/esitleme/paket/' . (int)$b['id'] . '/atla/', __e('Atla'), [], 'danger sm', __('Bu paket ATLANSIN mı? İçindeki değişiklikler alıcıya itilmez (alıcı GET ile çekebilir).')) . '</div>';
        $h .= '</div></section>';
    }
    // ---- eylemler
    $h .= '<section class="card"><div class="card-b"><div class="row">'
        . adm_btn('/yonetim/entegrasyon/esitleme/calistir/', __e('Şimdi eşitle'), ['mod' => 'now'], '', __('Bekleyen değişiklikler şimdi YBS sistemine gönderilsin mi?'))
        . adm_btn('/yonetim/entegrasyon/esitleme/calistir/', __e('Kuru çalıştırma'), ['mod' => 'dry'], 'ghost')
        . adm_btn('/yonetim/entegrasyon/esitleme/durdur/', $halt ? __e('Eşitlemeyi yeniden başlat') : __e('ACİL DURDUR'), ['ac' => $halt ? '0' : '1'], $halt ? '' : 'danger', $halt ? '' : __('Tüm itme işlemi durdurulsun mu? (API çekme etkilenmez.)'))
        . '</div><p class="hint" style="margin-top:8px">' . __e('Kuru çalıştırma hiçbir şey göndermez ve imleci değiştirmez; yalnız sayıları gösterir. Zamanlanmış çalışma için sunucuda cron gerekir:') . ' <code>*/5 * * * * php ' . e(dirname(__DIR__, 2)) . '/tools/api_sync.php</code></p></div></section>';
    // ---- ayarlar
    $tzOpts = ''; foreach (DateTimeZone::listIdentifiers() as $tz) $tzOpts .= '<option value="' . e($tz) . '"' . ($tz === api_cfg('api_sync_tz') ? ' selected' : '') . '>' . e($tz) . '</option>';
    $ivOpts = ''; foreach ([1, 3, 6, 12, 24] as $i) $ivOpts .= '<option value="' . $i . '"' . ((int)api_cfg('api_sync_interval_h') === $i ? ' selected' : '') . '>' . e(__('Her {n} saatte', ['n' => $i])) . '</option>';
    $mode = api_cfg('api_sync_mode') === 'times' ? 'times' : 'interval';
    $h .= '<section class="card"><div class="card-h">' . __e('İtme ayarları') . '</div><div class="card-b"><form method="post" action="/yonetim/entegrasyon/esitleme/kaydet/" class="form">' . csrf_field()
        . adm_sw('api_sync_enabled', __e('Zamanlanmış eşitleme etkin'), $en, __e('Kapalıyken yalnızca elle «Şimdi eşitle» çalışır.'))
        . '<label>' . __e('Hedef adres (YBS alıcı uç noktası)') . '</label><input type="url" name="api_sync_url" value="' . e(api_cfg('api_sync_url')) . '" maxlength="500" placeholder="https://ybs.ornek.com/forum-esitleme">'
        . '<div class="hint">' . __e('Yalnız http(s); genel internet adresleri için https zorunludur (http yalnızca özel ağda). Adres çözümlenir ve çözülen her IP denetlenir; bağlantı-yerel/metadata (169.254.0.0/16, fe80::/10 …) adresleri HER ZAMAN reddedilir; yönlendirme izlenmez; zaman aşımı 10 sn.') . '</div>'
        . adm_sw('api_sync_allow_private', __e('Özel ağa izin ver (DİKKAT)'), api_cfg('api_sync_allow_private') === '1', __e('YBS yerel ağdaysa (192.168.x.x, 10.x.x.x, localhost) işaretleyin. Bu kutu açıkken forum, iç ağınızdaki adreslere istek atabilir: yalnız hedefi siz belirlediğiniz için kabul edin; adresi tanımadığınız kimsenin değiştirebildiği bir yerden almayın.'))
        . '<label>' . __e('İmza gizli anahtarı') . '</label><div class="row"><span class="badge2 ' . (api_cfg('api_sync_secret') !== '' ? 'green' : 'red') . '">' . (api_cfg('api_sync_secret') !== '' ? __e('gizli anahtar tanımlı') : __e('gizli anahtar tanımlı değil')) . '</span>'
        . '<input type="password" name="api_sync_secret" autocomplete="new-password" placeholder="' . e(__('boş = değişmez (en az 16 karakter)')) . '" style="max-width:340px"></div>'
        . '<label>' . __e('İtilecek veri (en az ayrıcalık)') . '</label>' . apia_scope_boxes('sc', $sc, ['members:read', 'members:email', 'members:profile', 'marketing:read', 'suppressions:read'])
        . '<div class="hint">' . __e('«Pazarlama kişileri» yalnız DOĞRU adresleri taşır; «engel listesi» alıcıya yalnız EKLENMESİ için bildirilir. İlk açılışta değişiklik akışı «şimdi»den başlar; mevcut engel listesinin tamamı ilk itmede gider.') . '</div>'
        . '<label>' . __e('Zamanlama') . '</label>'
        . '<label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="radio" name="api_sync_mode" value="interval" style="width:auto;height:auto"' . ($mode === 'interval' ? ' checked' : '') . '> ' . __e('Düzenli aralıkla') . ' <select name="api_sync_interval_h" style="max-width:200px">' . $ivOpts . '</select></label>'
        . '<label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="radio" name="api_sync_mode" value="times" style="width:auto;height:auto"' . ($mode === 'times' ? ' checked' : '') . '> ' . __e('Belirli saatlerde') . ' <input name="api_sync_times" value="' . e(api_cfg('api_sync_times')) . '" placeholder="09:00, 18:30" style="max-width:240px"></label>'
        . '<label>' . __e('Saat dilimi (belirli saatler için)') . '</label><select name="api_sync_tz" style="max-width:320px">' . $tzOpts . '</select>'
        . '<div class="savebar"><button class="btn">' . __e('Kaydet') . '</button></div></form>'
        . '<div class="row">' . adm_btn('/yonetim/entegrasyon/esitleme/anahtar-uret/', __e('Yeni imza gizli anahtarı üret'), [], 'ghost sm', __('Yeni gizli anahtar üretilsin mi? Eskisi geçersiz olur; alıcıda da güncellemeniz gerekir.')) . '</div></div></section>';
    // ---- alıcı doğrulama örneği
    $h .= '<section class="card"><div class="card-h">' . __e('Alıcı (YBS) için imza doğrulama') . '</div><div class="card-b"><p>' . __e('Her istek «X-YBS-Signature: t=<unix>, v1=<hex>» başlığı taşır; hex = HMAC-SHA256(gizli_anahtar, t + "." + ham_gövde). Alıcı |şimdi − t| ≤ 300 sn kabul etmeli ve karşılaştırmayı sabit zamanlı yapmalıdır. 2xx yanıt = teslim edildi. Python / Java örnekleri: docs/API.md.') . '</p><pre class="code">'
        . e('$hdr = $_SERVER[\'HTTP_X_YBS_SIGNATURE\'] ?? \'\';  $body = file_get_contents(\'php://input\');
if (!preg_match(\'/^t=(\d+),\s*v1=([0-9a-f]{64})$/\', $hdr, $m)) { http_response_code(401); exit; }
if (abs(time() - (int)$m[1]) > 300) { http_response_code(401); exit; }            // replay protection
if (!hash_equals(hash_hmac(\'sha256\', $m[1] . \'.\' . $body, $GIZLI_ANAHTAR), $m[2])) { http_response_code(401); exit; }
$paket = json_decode($body, true);  /* handle it; ignore a repeated "batch" id */  http_response_code(200);') . '</pre></div></section>';
    // ---- teslimat günlüğü
    $h .= '<section class="card"><div class="card-h"><span>' . __e('Teslimat günlüğü (son 50 paket)') . '</span><span class="hint">' . __e('Kişisel veri YOK: yalnız sayılar ve aralıklar') . '</span></div><div class="tscroll"><table class="t"><tr><th>' . __e('Oluşturulma zamanı') . '</th><th>' . __e('Eşitleme paketi') . '</th><th>' . __e('Akış aralığı') . '</th><th>' . __e('Değişiklik sayısı') . '</th><th>' . __e('Engel kaydı') . '</th><th>' . __e('Deneme sayısı') . '</th><th>' . __e('Durum') . '</th><th>' . __e('Kod') . '</th><th>' . __e('Süre') . '</th><th>' . __e('Hata / sonraki deneme') . '</th></tr>';
    $names = ['pending' => [__('Bekliyor'), 'orange'], 'sent' => [__('Teslim edildi'), 'green'], 'dead' => [__('Teslim edilemedi (ölü)'), 'red'], 'skipped' => [__('Atlandı'), '']];
    foreach (all('SELECT * FROM api_push ORDER BY id DESC LIMIT 50') as $b)
        $h .= '<tr><td class="nw">' . e(fdatetime((int)$b['created_at'])) . '</td><td><code>' . e(substr((string)$b['batch'], 0, 8)) . '</code></td><td class="nw">' . (int)$b['from_id'] . ' → ' . (int)$b['to_id'] . '</td><td>' . (int)$b['n_changes'] . '</td><td>' . (int)$b['n_sup']
            . '</td><td>' . (int)$b['attempts'] . '/' . API_SYNC_MAX_TRIES . '</td><td><span class="badge2 ' . e($names[$b['state']][1] ?? '') . '">' . e($names[$b['state']][0] ?? (string)$b['state']) . '</span></td><td>' . ((int)$b['code'] ? apia_code_badge((int)$b['code']) : '—')
            . '</td><td class="nw">' . (int)$b['ms'] . ' ms</td><td>' . e(apia_err_text((string)$b['error'])) . ($b['state'] === 'pending' && (int)$b['next_try'] ? ' <span class="hint">→ ' . e(fdatetime((int)$b['next_try'])) . '</span>' : '') . '</td></tr>';
    $h .= '</table></div></section>';
    admin_page(N_('Entegrasyon (API)'), $h);
}
function apia_sync_save(): void
{
    api_schema_ensure(); $errs = []; $oldUrl = trim(api_cfg('api_sync_url')); $allowPriv = post('api_sync_allow_private') === '1';
    $url = trim(post('api_sync_url'));
    if ($url !== '') { $c = api_ssrf_check($url, $allowPriv); if (!$c['ok']) { $errs[] = api_ssrf_message($c['error']); $url = $oldUrl; } }
    $secret = post('api_sync_secret'); if ($secret !== '' && (strlen($secret) < 16 || strlen($secret) > 200)) $errs[] = __('Gizli anahtar en az 16 karakter olmalı (boş bırakırsanız değişmez).');
    $mode = post('api_sync_mode') === 'times' ? 'times' : 'interval'; $iv = (int)post('api_sync_interval_h'); if (!in_array($iv, [1, 3, 6, 12, 24], true)) $iv = 6;
    $times = api_sync_times_parse(post('api_sync_times')); if ($mode === 'times' && !$times) $errs[] = __('Belirli saatler için en az bir geçerli saat girin (örn. 09:00, 18:30).');
    $tz = post('api_sync_tz'); if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) $tz = 'Europe/Istanbul';
    $sc = apia_post_scopes('sc', ['members:read', 'members:email', 'members:profile', 'marketing:read', 'suppressions:read']); if (!$sc) $errs[] = __('İtilecek veriden en az birini seçin.');
    foreach ($errs as $e) flash($e, 'err');
    if ($errs && !$sc) redirect('/yonetim/entegrasyon/esitleme/');
    $before = api_cfg('api_sync_enabled') . '|' . api_cfg('api_sync_mode') . '|' . api_cfg('api_sync_interval_h') . '|' . api_cfg('api_sync_times') . '|' . api_cfg('api_sync_tz');
    api_cfg_set('api_sync_enabled', post('api_sync_enabled') === '1' ? '1' : '0'); api_cfg_set('api_sync_allow_private', $allowPriv ? '1' : '0'); api_cfg_set('api_sync_url', $url);
    if ($secret !== '' && strlen($secret) >= 16 && strlen($secret) <= 200) api_cfg_set('api_sync_secret', $secret);
    api_cfg_set('api_sync_scopes', implode(',', $sc)); api_cfg_set('api_sync_mode', $mode); api_cfg_set('api_sync_interval_h', (string)$iv); api_cfg_set('api_sync_times', implode(', ', $times) ?: api_cfg('api_sync_times')); api_cfg_set('api_sync_tz', $tz);
    if ($url !== '' && $oldUrl === '' && (int)api_cfg('api_sync_cursor') === 0) { api_scan_if_stale(); api_cfg_set('api_sync_cursor', (string)api_changes_latest()); }     // ilk açılış: değişiklik akışı «şimdi»den başlar
    if ($before !== api_cfg('api_sync_enabled') . '|' . api_cfg('api_sync_mode') . '|' . api_cfg('api_sync_interval_h') . '|' . api_cfg('api_sync_times') . '|' . api_cfg('api_sync_tz')) api_sync_reset_slot();
    mod_log('api_sync_save', 'sync', 0, 'enabled=' . api_cfg('api_sync_enabled') . ' mode=' . $mode . ' scopes=' . implode(',', $sc) . ' private=' . ($allowPriv ? '1' : '0'));          // adres ve gizli anahtar günlüğe yazılmaz
    if (!$errs) flash(__('Eşitleme ayarları kaydedildi.')); else flash(__('Diğer ayarlar kaydedildi; yukarıdaki hatalı alanlar değiştirilmedi.'), 'err');
    redirect('/yonetim/entegrasyon/esitleme/');
}
function apia_sync_secret_new(): void
{
    api_schema_ensure(); $s = bin2hex(random_bytes(32)); api_cfg_set('api_sync_secret', $s); mod_log('api_sync_secret', 'sync', 0, 'signing secret regenerated');
    apia_page_sync($s);
}
function apia_sync_run_now(): void
{
    api_schema_ensure(); $dry = post('mod') === 'dry';
    if (!$dry && api_cfg('api_sync_halt') === '1') { flash(apia_sync_result_text(['status' => 'halted']), 'err'); redirect('/yonetim/entegrasyon/esitleme/'); }
    $r = api_sync_run(['dry' => $dry, 'force' => true, 'budget' => 20]);
    mod_log('api_sync_run', 'sync', 0, ($dry ? 'dry ' : 'now ') . (string)($r['status'] ?? '') . ' sent=' . (int)($r['sent'] ?? 0));
    flash(apia_sync_result_text($r), in_array($r['status'], ['error', 'blocked_dead', 'halted', 'not_configured', 'no_secret', 'busy'], true) ? 'err' : 'ok');
    redirect('/yonetim/entegrasyon/esitleme/');
}
function apia_sync_halt(): void
{
    api_schema_ensure(); $on = post('ac') === '1'; api_cfg_set('api_sync_halt', $on ? '1' : '0'); if (!$on) api_sync_reset_slot();
    mod_log('api_sync_halt', 'sync', 0, $on ? 'halted' : 'resumed'); flash($on ? __('Eşitleme ACİL DURDURULDU. API çekme (GET) etkilenmez.') : __('Eşitleme yeniden başlatıldı.'));
    redirect('/yonetim/entegrasyon/esitleme/');
}
function apia_sync_batch(int $id, string $op): void
{
    $b = one("SELECT * FROM api_push WHERE id=? AND state='dead'", [$id]);
    if (!$b) { flash(__('Paket bulunamadı ya da ölü değil.'), 'err'); redirect('/yonetim/entegrasyon/esitleme/'); }
    if ($op === 'yeniden') { q("UPDATE api_push SET state='pending', attempts=0, next_try=0, error='', done_at=0 WHERE id=? AND state='dead'", [$id]); flash(__('Paket yeniden kuyruğa alındı; «Şimdi eşitle» ya da bir sonraki çalıştırmada denenir.')); }
    else {
        q("UPDATE api_push SET state='skipped', done_at=? WHERE id=? AND state='dead'", [time(), $id]);
        if ((int)$b['to_id'] > (int)api_cfg('api_sync_cursor')) api_cfg_set('api_sync_cursor', (string)(int)$b['to_id']);
        if ((string)$b['sup_to'] !== '') api_cfg_set('api_sync_sup_cursor', (string)$b['sup_to']);
        flash(__('Paket atlandı; akış devam edecek. YBS eksik kalanı GET /members ve /changes ile çekebilir.'));
    }
    mod_log('api_sync_batch', 'sync', $id, $op);
    redirect('/yonetim/entegrasyon/esitleme/');
}

// ================================================================ 3) MANUEL DIŞA AKTARIM (yedek yol)
function apia_page_export(): void
{
    api_schema_ensure(); $n = (int)val('SELECT COUNT(*) FROM users');
    $h = '<h1 class="page">' . __e('Entegrasyon (API)') . '</h1><p class="lead">' . __e('API ya da eşitleme kullanılamıyorsa üyeleri elle indirin. Aynı değişmezler geçerlidir: pazarlama listesine yalnız DOĞRU adresler girer. Her indirme yönetim günlüğüne yazılır; dosya kişisel veri içerir — güvenle saklayın.') . '</p>' . apia_tabs('export');
    $h .= '<section class="card"><div class="card-h">' . __e('Üyeleri indir') . ' <span class="hint">(' . e(__n('{n} üye', '{n} üye', $n)) . ')</span></div><div class="card-b"><form method="post" action="/yonetim/entegrasyon/disa-aktar/uyeler/" class="form">' . csrf_field()
        . '<label>' . __e('Biçim') . '</label><div class="row"><label style="font-weight:400"><input type="radio" name="format" value="csv" checked style="width:auto;height:auto"> CSV (Excel)</label><label style="font-weight:400"><input type="radio" name="format" value="json" style="width:auto;height:auto"> JSON</label></div>'
        . '<label>' . __e('CSV ayracı') . '</label><select name="delim" style="max-width:220px"><option value=";">' . __e('Noktalı virgül (Türkçe Excel)') . '</option><option value=",">' . __e('Virgül') . '</option></select>'
        . '<label>' . __e('İçerik') . '</label><div class="hint">' . __e('Her zaman: kimlik no, kullanıcı adı, durum, rol, gruplar, tarihler, sayaçlar, pazarlama durumu (e-postasız).') . '</div>'
        . '<label style="display:flex;gap:8px;font-weight:400"><input type="checkbox" name="email" value="1" style="width:auto;height:auto;margin-top:4px"> ' . __e('E-posta adresleri') . '</label>'
        . '<label style="display:flex;gap:8px;font-weight:400"><input type="checkbox" name="profile" value="1" style="width:auto;height:auto;margin-top:4px"> ' . __e('Özel profil alanları (ad-soyad, cep telefonu, kariyer, konum…)') . '</label>'
        . '<label style="display:flex;gap:8px;font-weight:400"><input type="checkbox" name="only_valid" value="1" style="width:auto;height:auto;margin-top:4px"> ' . __e('Yalnız hesabı geçerli üyeler') . '</label>'
        . '<div class="savebar"><button class="btn">' . __e('İndir') . '</button></div></form></div></section>'
        . '<section class="card"><div class="card-h">' . __e('Pazarlama kişileri (doğru adresler) — CSV') . '</div><div class="card-b"><p>' . __e('Yalnız hesabı geçerli, yasaksız, e-postası geçerli, bülten rızası AÇIK ve engel listesinde OLMAYAN adresler. YBS «Reklam Yönetimi»ne içe aktarmak içindir.') . '</p>'
        . '<form method="post" action="/yonetim/entegrasyon/disa-aktar/pazarlama/" class="form">' . csrf_field() . '<label>' . __e('CSV ayracı') . '</label><select name="delim" style="max-width:220px"><option value=";">' . __e('Noktalı virgül (Türkçe Excel)') . '</option><option value=",">' . __e('Virgül') . '</option></select>'
        . '<div class="savebar"><button class="btn">' . __e('Pazarlama kişilerini indir') . '</button></div></form></div></section>';
    admin_page(N_('Entegrasyon (API)'), $h);
}
/** Tablo hücresi: elektronik tablo formül enjeksiyonuna karşı (=, +, -, @, sekme, satır başı ile başlayan metne kesme işareti). */
function apia_csv_cell(mixed $v): string|int
{
    if (is_int($v)) return $v;
    $s = (string)$v; return $s !== '' && strpos("=+-@\t\r", $s[0]) !== false ? "'" . $s : $s;
}
/** İndirme akışı başlat: tüm çıktı tamponlarını kapatır (alan işaretçisi genişletmesi / gzip tamponu araya girmesin), başlıkları verir. */
function apia_stream_start(string $mime, string $file): void
{
    ignore_user_abort(true); @set_time_limit(0); @ini_set('display_errors', '0'); error_reporting(0);       // debug modunda index.php'nin kapanış işlevi akıştan sonra başlık eklemeye çalışır: uyarı dosyaya sızmasın
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: ' . $mime . '; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $file . '"'); header('Cache-Control: no-store'); header('Pragma: no-cache'); header('X-Content-Type-Options: nosniff');
}
function apia_export_members(): void
{
    api_schema_ensure(); $json = post('format') === 'json'; $delim = post('delim') === ',' ? ',' : ';'; $sc = ['members:read'];
    if (post('email') === '1') $sc[] = 'members:email'; if (post('profile') === '1') $sc[] = 'members:profile'; $only = post('only_valid') === '1'; $fields = user_fields();
    apia_stream_start($json ? 'application/json' : 'text/csv', 'uyeler-' . date('d-m-Y-Hi') . ($json ? '.json' : '.csv'));
    $out = fopen('php://output', 'w'); $after = 0; $n = 0;
    if ($json) fwrite($out, '{"generated_at":"' . api_iso(time()) . '","scopes":' . json_encode($sc) . ',"members":[');
    else {
        fwrite($out, "\xEF\xBB\xBF");
        $head = ['id', 'username', 'state', 'banned', 'role', 'groups', 'joined_at', 'last_seen_at', 'messages', 'reactions', 'trophy_points', 'warning_points', 'updated_at', 'marketing_status', 'marketing_eligible'];
        if (in_array('members:email', $sc, true)) $head[] = 'email';
        if (in_array('members:profile', $sc, true)) { $head[] = 'location'; $head[] = 'website'; foreach ($fields as $f) $head[] = 'field_' . $f['field_key']; }
        fputcsv($out, $head, $delim, '"', '\\');
    }
    do {
        $rows = all(api_user_select() . ' WHERE u.id>?' . ($only ? " AND u.state='valid'" : '') . ' ORDER BY u.id LIMIT 1000', [$after]);
        $prof = in_array('members:profile', $sc, true) ? api_profile_map(array_column($rows, 'id')) : [];
        foreach ($rows as $r) {
            $j = api_member_json($r, $sc, $prof); $after = (int)$r['id'];
            if ($json) { fwrite($out, ($n ? ',' : '') . json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR)); }
            else {
                $row = [(int)$r['id'], $j['username'], $j['state'], $j['banned'] ? 1 : 0, $j['role'], implode(' | ', array_column($j['groups'], 'title')), fdatetime((int)$r['joined_at']), fdatetime((int)$r['last_seen']), $j['counters']['messages'], $j['counters']['reactions'],
                    $j['counters']['trophy_points'], $j['counters']['warning_points'], (int)($r['st_changed'] ?? 0) ? fdatetime((int)$r['st_changed']) : '', $j['marketing']['status'], $j['marketing']['eligible'] ? 1 : 0];
                if (array_key_exists('email', $j)) $row[] = (string)$j['email'];
                if (isset($j['profile'])) {
                    $row[] = $j['profile']['location']; $row[] = $j['profile']['website']; $byKey = []; foreach ($j['profile']['fields'] as $pf) $byKey[$pf['key']] = is_array($pf['value']) ? implode(', ', $pf['value']) : (string)$pf['value'];
                    foreach ($fields as $f) $row[] = $byKey[(string)$f['field_key']] ?? '';
                }
                fputcsv($out, array_map('apia_csv_cell', $row), $delim, '"', '\\');
            }
            $n++;
        }
    } while (count($rows) === 1000);
    if ($json) fwrite($out, ']}');
    fclose($out);
    mod_log('api_export', 'export', 0, 'members ' . ($json ? 'json' : 'csv') . ' scopes=' . implode(',', $sc) . ' rows=' . $n);
    exit;
}
function apia_export_contacts(): void
{
    api_schema_ensure(); $delim = post('delim') === ',' ? ',' : ';';
    apia_stream_start('text/csv', 'pazarlama-kisileri-' . date('d-m-Y-Hi') . '.csv');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['member_id', 'email', 'name', 'consent_at', 'lang', 'source'], $delim, '"', '\\'); $after = 0; $n = 0;
    do {
        [$items, $after, $more] = api_contacts_fetch($after, 1000);
        foreach ($items as $c) { $ts = $c['consent_at'] !== null ? (int)api_parse_time((string)$c['consent_at']) : 0; fputcsv($out, array_map('apia_csv_cell', [(int)$c['member_id'], $c['email'], $c['name'], $ts ? fdatetime($ts) : '', $c['lang'], $c['source']]), $delim, '"', '\\'); $n++; }
    } while ($more);
    fclose($out);
    mod_log('api_export', 'export', 0, 'marketing contacts csv rows=' . $n);
    exit;
}
