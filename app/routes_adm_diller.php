<?php
declare(strict_types=1);
/**
 * Yönetim → Görünüm → Diller (public/index.php `routes_adm_*.php` dosyalarını kendiliğinden yükler).
 *   GET  /yonetim/diller/                      dil listesi (Türkçe kaynak, İngilizce yerleşik, yüklü paketler), kapsama, etkin/pasif, varsayılan; paket yükleme; şablon indirme
 *   POST /yonetim/diller/yukle/                dil paketi yükle (tek JSON dosyası, en çok 5 MB; yalnız VERİ — hiçbir kod çalıştırılmaz)
 *   POST /yonetim/diller/ac-kapa/<kod>/        dili etkinleştir / pasifleştir (lang_disabled)        POST …/varsayilan/<kod>/  varsayılan dil (lang_default)
 *   POST /yonetim/diller/kaldir/<kod>/         yüklenmiş paketi kaldır (yalnız yüklenenler)
 *   GET  /yonetim/diller/indir/<kod>/          dilin paketini indir (üst bilgi + geçerli çeviriler)    GET …/sablon/  çevirmen şablonu (?dil=<kod>)
 *   GET/POST /yonetim/diller/<kod>/metinler/   «Metinleri düzenle»: süzgeç + arama + sayfalama; düzeltmeler storage/lang/<kod>/override.json'a yazılır
 *   POST /yonetim/diller/<kod>/geri-al/        bir satırın (id) ya da tüm düzeltmelerin geri alınması
 * GÜVENLİK: yalnız yönetici, her POST'ta CSRF, dil kodu lang_code_ok + kurulu-dil denetimi (yola/dosya adına dışarıdan değer girmez), yükleme: uzantı + UTF-8/JSON/MIME denetimi, 5 MB sınırı, JSON derinlik sınırı,
 * her çeviri metni çıktıda e() ile kaçışlanır (pakette <script> olsa bile yalnız metin görünür), her işlem mod_log'a yazılır. Kitaplık: app/lib/i18n.php (çekirdek) + app/lib/i18n_tools.php (kapsama/doğrulama).
 */

add_filter('admin_menu_core', function (array $m): array {
    $m['Görünüm'][] = ['/yonetim/diller/', N_('Diller'), '🌐', 'admin'];
    return $m;
});

/** Ayarlar → «Dil ve bölge» sayfasının üstündeki not (settings_schema 'dil' grubundaki 'note' ile çağrılır). */
function lang_settings_note(): string
{
    return '<div class="flash ok" style="font-weight:400">' . __h('Dil paketi yüklemek, dilleri etkinleştirmek ve metinleri düzenlemek için {baglanti} sayfasını kullanın.', ['baglanti' => '<a href="/yonetim/diller/">' . __e('Görünüm → Diller') . '</a>']) . '</div>';
}

// ================================================================ yardımcılar
function dl_boot(): void { require_once __DIR__ . '/lib/i18n_tools.php'; }
function dl_disabled(): array { $a = json_decode((string)setting('lang_disabled', ''), true); return is_array($a) ? array_values(array_filter($a, fn($c) => is_string($c) && lang_code_ok($c))) : []; }
function dl_save_disabled(array $codes): void
{
    $codes = array_values(array_unique(array_filter($codes, fn($c) => is_string($c) && lang_code_ok($c)))); sort($codes);
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['lang_disabled', json_encode($codes)]);
}
function dl_default(): string { return (string)setting('lang_default', LANG_BASE); }
function dl_ini_bytes(string $v): int { $v = trim($v); if ($v === '' || $v === '-1') return 0; $n = (int)$v; return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; }
/** Yükleme sınırı: paket sınırı (5 MB) ile sunucunun upload_max_filesize / post_max_size değerlerinin en küçüğü. */
function dl_max_upload(): int
{
    $lim = [LANG_PACK_MAX_BYTES];
    foreach (['upload_max_filesize', 'post_max_size'] as $k) { $v = dl_ini_bytes((string)ini_get($k)); if ($v > 0) $lim[] = $v; }
    return min($lim);
}
function dl_mb(int $b): string { return lang_num($b / 1048576, $b >= 1048576 * 10 ? 0 : 1); }
/** Yönetim sayfalarındaki geçerli dil kodu (yola yalnız doğrulanmış kod girer): kurulu değilse 404. */
function dl_code(string $code, bool $allowBase = true): string
{
    if (!lang_code_ok($code) || !isset(lang_available()[$code]) || (!$allowBase && $code === LANG_BASE)) not_found();
    return $code;
}
/** Yükleme/işlem hatası: iletiyi yazıp liste sayfasına döner. */
function dl_fail(string $m): never { flash($m, 'err'); redirect('/yonetim/diller/'); }
function dl_bar(float $pct): string
{
    $cls = $pct >= 90 ? 'ok' : ($pct >= 50 ? 'warn' : 'bad');
    return '<div class="lgbar ' . $cls . '"><i style="width:' . max(1, (int)round($pct)) . '%"></i></div>';
}
function dl_pct(float $p): string { return lang_num($p, 1) . '%'; }
function dl_kind(array $m): string { return ($m['code'] ?? '') === LANG_BASE ? __('Kaynak dil') : (!empty($m['builtin']) ? __('Yerleşik') : __('Dil paketi')); }
function dl_css(): string
{
    return '<style>.lgbar{height:8px;background:var(--a-line2);border-radius:6px;overflow:hidden;min-width:110px}.lgbar i{display:block;height:100%;background:var(--a-primary)}.lgbar.ok i{background:var(--a-ok)}.lgbar.warn i{background:var(--a-warn)}.lgbar.bad i{background:var(--a-err)}'
        . '.lgsteps{margin:6px 0 12px 20px;padding:0}.lgsteps li{margin:4px 0}.lgact{display:flex;gap:6px;flex-wrap:wrap}.lged td{vertical-align:top}.lged .src{white-space:pre-wrap;overflow-wrap:anywhere;min-width:220px}.lged .loc{font-size:11.5px;color:var(--a-muted)}'
        . '.lged textarea,.lged input[type=text]{width:100%;min-width:220px}.lged .forms{display:grid;gap:6px}.lged .forms label{font-size:11.5px;color:var(--a-muted);margin:0}.lgrep ul{margin:6px 0 0 18px;padding:0}.lgrep li{margin:2px 0;overflow-wrap:anywhere}</style>';
}
/** Çeviri satırı kimliği: kaynak metnin kısa özeti (formda anahtar taşımamak için; sunucu kimliği yine kaynak anahtarlardan çözer). */
function dl_id(string $key): string { return substr(md5($key), 0, 12); }

// ================================================================ LİSTE
route('GET', '/yonetim/diller/', function () {
    require_admin(); dl_boot();
    $av = lang_available(); $off = dl_disabled(); $def = dl_default(); $ex = i18nt_keys(); $max = dl_max_upload();
    $en = array_filter($av, fn($m, $c) => !in_array($c, $off, true) || $c === $def, ARRAY_FILTER_USE_BOTH);
    $h = dl_css() . '<h1 class="page">' . __e('Diller') . '</h1><p class="lead">' . __e('Türkçe (kaynak dil) ve İngilizce forumla birlikte gelir. Başka bir dil eklemek için «dil paketi» (tek bir JSON dosyası) yüklersiniz; paketler yalnızca veri içerir, hiçbir kod çalıştırılmaz.') . '</p>';
    $h .= '<div class="tiles"><div class="tile ok"><div class="l">' . __e('Etkin dil') . '</div><div class="n">' . num(count($en)) . '</div></div>'
        . '<div class="tile"><div class="l">' . __e('Varsayılan dil') . '</div><div class="n" style="font-size:19px">' . e((string)($av[$def]['native'] ?? $def)) . '</div></div>'
        . '<div class="tile"><div class="l">' . __e('Çevrilebilir metin') . '</div><div class="n">' . num(count($ex['keys'])) . '</div></div></div>';
    if (count($ex['issues'])) $h .= '<div class="flash err" style="font-weight:400">' . e(__('Kaynak kodda {n} hatalı çeviri çağrısı var (enterpolasyon/birleştirme); bu metinler çevrilemez. Ayrıntı: php tools/dil_tara.php --hatalar', ['n' => lang_num(count($ex['issues']))])) . '</div>';

    $nCf = 0; foreach (array_keys($av) as $cc) if ($cc !== LANG_BASE) $nCf += count(i18nt_conflicts($cc)['conflicts']);
    if ($nCf) $h .= '<div class="flash err" style="font-weight:400">' . e(__('Sözlük dosyalarında {n} çakışan çeviri var (aynı metin farklı dosyalarda farklı çevrilmiş; sonraki dosya kazanır). Ayrıntı: php tools/dil_tara.php --cakisan', ['n' => lang_num($nCf)])) . '</div>';

    if (!empty($_SESSION['lang_report']) && is_array($_SESSION['lang_report'])) {                            // yükleme raporu (bir kez gösterilir)
        $r = $_SESSION['lang_report']; unset($_SESSION['lang_report']);
        $h .= '<section class="card lgrep"><div class="card-h">' . e(__('Yükleme raporu: {ad}', ['ad' => (string)$r['name'] . ' (' . (string)$r['code'] . ')'])) . '</div><div class="card-b"><ul>'
            . '<li>' . e(__('{n} metin yüklendi', ['n' => lang_num((int)$r['count'])])) . ($r['updated'] ? ' — ' . e(__('mevcut paket güncellendi; yaptığınız metin düzeltmeleri korundu')) : '') . '</li>'
            . '<li><b>' . e(__('%{p} çevrilmiş, {n} metin eksik', ['p' => lang_num((float)$r['pct'], 1), 'n' => lang_num((int)$r['missing'])])) . '</b> — ' . e(__('eksik metinler yedek dilde ({dil}) gösterilir', ['dil' => (string)$r['fallback']])) . '</li>';
        if ($r['skipped'] || $r['empty']) $h .= '<li>' . e(__('{a} boş değer ve {b} geçersiz girdi yok sayıldı', ['a' => lang_num((int)$r['empty']), 'b' => lang_num((int)$r['skipped'])])) . '</li>';
        if ($r['orphans']) $h .= '<li>' . e(__('{n} girdi bu sürümdeki hiçbir metinle eşleşmiyor (yetim); zararsızdır', ['n' => lang_num((int)$r['orphans'])])) . '</li>';
        if ($r['errors'] || $r['warnings']) {
            $h .= '<li class="' . ($r['errors'] ? 'bad' : 'warn') . '">' . e(__('{a} hata, {b} uyarı: yer tutucu ya da çoğul biçim sorunları çevirinin yanlış görünmesine yol açabilir', ['a' => lang_num((int)$r['errors']), 'b' => lang_num((int)$r['warnings'])])) . '<ul>';
            foreach ($r['items'] as $x) $h .= '<li><code>' . e(mb_substr(str_replace("\n", ' ', (string)$x['key']), 0, 90)) . '</code> — ' . e(dl_issue_label((string)$x['kod'])) . ((string)$x['ayrinti'] !== '' ? ' <code>' . e((string)$x['ayrinti']) . '</code>' : '') . '</li>';
            $h .= '</ul></li>';
        }
        $h .= '</ul></div></section>';
    }

    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Dil') . '</th><th>' . __e('Tür') . '</th><th>' . __e('Sürüm') . '</th><th style="min-width:200px">' . __e('Kapsama') . '</th><th>' . __e('Durum') . '</th><th></th></tr>';
    foreach ($av as $code => $m) {
        $c = i18nt_coverage_cached($code); $isDef = $code === $def; $on = !in_array($code, $off, true) || $isDef;
        $cell = '<b>' . e((string)$m['native']) . '</b>' . ($m['native'] !== $m['name'] ? ' <span class="hint">(' . e((string)$m['name']) . ')</span>' : '') . ' <code>' . e($code) . '</code>' . ($isDef ? ' <span class="badge2 blue">' . __e('Varsayılan') . '</span>' : '') . ($m['dir'] === 'rtl' ? ' <span class="badge2">RTL</span>' : '');
        $ver = $code === LANG_BASE ? '—' : e((string)$m['version']) . (trim((string)($m['author'] ?? '')) !== '' ? '<div class="hint">' . e((string)$m['author']) . '</div>' : '');
        $cov = $code === LANG_BASE ? '<div class="hint">' . __e('Kaynak dil: tüm metinler kodun içindedir') . '</div>'
            : dl_bar((float)$c['percent']) . '<div class="hint"><b>' . e(dl_pct((float)$c['percent'])) . '</b> · ' . e(__('{done} çevrilmiş · {missing} eksik', ['done' => lang_num((int)$c['translated']), 'missing' => lang_num((int)$c['missing'])])) . ($c['orphans'] ? ' · ' . e(__('{n} yetim', ['n' => lang_num((int)$c['orphans'])])) : '') . ($c['overrides'] ? ' · ' . e(__('{n} düzeltme', ['n' => lang_num((int)$c['overrides'])])) : '') . '</div>';
        $acts = '';
        if ($code !== LANG_BASE) $acts .= '<a class="btn ghost sm" href="/yonetim/diller/' . e($code) . '/metinler/">' . __e('Metinleri düzenle') . '</a> <a class="btn ghost sm" href="/yonetim/diller/indir/' . e($code) . '/">' . __e('İndir') . '</a> ';
        if (!$isDef) $acts .= adm_btn('/yonetim/diller/varsayilan/' . $code . '/', __e('Varsayılan yap'), [], 'ghost sm') . ' ' . adm_btn('/yonetim/diller/ac-kapa/' . $code . '/', $on ? __e('Pasifleştir') : __e('Etkinleştir'), ['durum' => $on ? '0' : '1'], ($on ? 'ghost' : 'ok') . ' sm');
        if (empty($m['builtin']) && !$isDef) $acts .= ' ' . adm_btn('/yonetim/diller/kaldir/' . $code . '/', __e('Kaldır'), [], 'danger sm', __('«{ad}» dil paketi ve bu dildeki tüm metin düzeltmeleriniz silinsin mi? Bu işlem geri alınamaz.', ['ad' => (string)$m['native']]));
        $h .= '<tr><td>' . $cell . '</td><td>' . e(dl_kind($m)) . '</td><td>' . $ver . '</td><td>' . $cov . '</td><td>' . ($on ? '<span class="prefix green">' . __e('Etkin') . '</span>' : '<span class="prefix orange">' . __e('Pasif') . '</span>') . '</td><td><div class="lgact">' . $acts . '</div></td></tr>';
    }
    $h .= '</table></div></section>';

    $h .= '<div class="grid2"><section class="card"><div class="card-h">' . __e('Dil paketi yükle') . '</div><div class="card-b"><form method="post" action="/yonetim/diller/yukle/" enctype="multipart/form-data">' . csrf_field()
        . '<div class="row"><input type="file" name="paket" accept=".json,application/json" required> <button class="btn">' . __e('Yükle') . '</button></div>'
        . '<p class="hint" style="margin-top:8px">' . e(__('JSON dosyası, en çok {mb} MB. Aynı dilin paketi yeniden yüklenirse güncellenir; «Metinleri düzenle» ile yaptığınız düzeltmeler korunur. Yerleşik dillerin (tr, en) koduyla paket yüklenemez.', ['mb' => dl_mb($max)])) . '</p></form></div></section>';

    $opts = '<option value="">' . __e('Boş şablon (yeni dil)') . '</option>';
    foreach ($av as $code => $m) if ($code !== LANG_BASE) $opts .= '<option value="' . e($code) . '">' . e(__('Şu dilden başla: {ad}', ['ad' => (string)$m['native']])) . '</option>';
    $h .= '<section class="card"><div class="card-h">' . __e('Yeni dil nasıl eklenir?') . '</div><div class="card-b"><ol class="lgsteps">'
        . '<li>' . __e('Çeviri şablonunu indirin: tüm kaynak metinleri içerir (isterseniz mevcut bir dilin çevirileriyle dolu başlayabilirsiniz).') . '</li>'
        . '<li>' . __h('Boş değerleri çevirin. Anahtar Türkçe kaynak metindir; {ref} bölümü İngilizce karşılığını gösterir. {ad} gibi yer tutucular aynen kalmalı; çoğul metinlerde biçimler | ile ayrılır.', ['ref' => '<code>reference</code>'], []) . '</li>'
        . '<li>' . __h('{meta} bölümüne dil kodunu (örn. de, fr, pt-br), adını ve yerel adını yazın.', ['meta' => '<code>meta</code>']) . '</li>'
        . '<li>' . __e('Dosyayı «Dil paketi yükle» kutusundan yükleyin. Çevrilmeyen metinler yedek dilde (İngilizce) görünür; sonra «Metinleri düzenle» ile düzeltebilirsiniz.') . '</li></ol>'
        . '<form method="get" action="/yonetim/diller/sablon/" class="row"><select name="dil" style="max-width:300px">' . $opts . '</select> <button class="btn ghost">' . __e('Şablonu indir') . '</button></form>'
        . '<p class="hint" style="margin-top:8px">' . __h('Komut satırı (isteğe bağlı): {a} şablon üretir, {b} bir paketi yüklemeden denetler.', ['a' => '<code>php tools/dil_tara.php --export=de</code>', 'b' => '<code>--paket=dosya.json</code>']) . '</p></div></section></div>';
    $h .= '<p class="hint">' . __h('Varsayılan dil, tarayıcı dilini algılama ve dil seçici ayarları: {baglanti}.', ['baglanti' => '<a href="/yonetim/ayarlar/dil/">' . __e('Ayarlar → Dil ve bölge') . '</a>']) . '</p>';
    admin_page(N_('Diller'), $h);
});

/** Doğrulama kodunun okunur karşılığı (yükleme raporu). */
function dl_issue_label(string $kod): string
{
    return ['bos' => __('boş çeviri'), 'uzun_anahtar' => __('anahtar çok uzun'), 'uzun_deger' => __('çeviri çok uzun'), 'denetim_karakteri' => __('geçersiz denetim karakteri'), 'cogul_sayisi' => __('çoğul biçim sayısı dilin kuralına uymuyor'),
        'yer_tutucu_fazla' => __('kaynakta olmayan yer tutucu'), 'yer_tutucu_eksik' => __('eksik yer tutucu'), 'html_etiketi' => __('HTML etiketi içeriyor (metin olarak gösterilir)'), 'cogul_ayraci' => __('çoğul olmayan metinde | var')][$kod] ?? $kod;
}

// ================================================================ PAKET YÜKLE
route('POST', '/yonetim/diller/yukle/', function () {
    require_admin(); dl_boot();
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash(__('Dosya sunucunun yükleme sınırını aşıyor (en çok {mb} MB).', ['mb' => dl_mb(dl_max_upload())]), 'err'); redirect('/yonetim/diller/'); }       // post_max_size aşıldı: PHP tüm POST'u atar
    csrf_check();
    if (!rate_limit('dilyukle:' . (int)me()['id'], 60, 3600)) dl_fail(__('Çok fazla yükleme denemesi; biraz bekleyin.'));
    $f = $_FILES['paket'] ?? null;
    if (!is_array($f) || !is_string($f['tmp_name'] ?? null)) dl_fail(__('Dosya seçilmedi.'));
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) dl_fail(__('Dosya seçilmedi.'));
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) dl_fail(__('Dosya sunucunun yükleme sınırını aşıyor (en çok {mb} MB).', ['mb' => dl_mb(dl_max_upload())]));
    if ($err !== UPLOAD_ERR_OK) dl_fail(__('Dosya yüklenemedi (hata kodu {kod}).', ['kod' => $err]));
    $tmp = (string)$f['tmp_name'];
    if (!is_uploaded_file($tmp)) dl_fail(__('Dosya yüklenemedi (hata kodu {kod}).', ['kod' => 'upload']));
    if (strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION)) !== 'json') dl_fail(__('Yalnızca .json uzantılı dosyalar yüklenebilir.'));
    if ((int)@filesize($tmp) > LANG_PACK_MAX_BYTES) dl_fail(__('Dosya çok büyük (en çok {mb} MB).', ['mb' => dl_mb(LANG_PACK_MAX_BYTES)]));
    $raw = (string)@file_get_contents($tmp, false, null, 0, LANG_PACK_MAX_BYTES + 1);
    $probe = ltrim(str_starts_with($raw, "\xEF\xBB\xBF") ? substr($raw, 3) : $raw);
    if ($raw === '' || str_contains($raw, "\0") || !mb_check_encoding($raw, 'UTF-8') || ($probe[0] ?? '') !== '{') dl_fail(__('Dosya geçerli bir UTF-8 JSON paketi değil.'));
    if (function_exists('finfo_open') && ($fi = @finfo_open(FILEINFO_MIME_TYPE))) { $mt = (string)@finfo_buffer($fi, substr($raw, 0, 8192)); if (!preg_match('~^(?:application/json|text/(?:plain|json))$~', $mt)) dl_fail(__('Dosya geçerli bir UTF-8 JSON paketi değil.')); }
    $p = lang_pack_validate($raw);
    if (!$p['ok']) dl_fail((string)$p['error']);
    $code = (string)$p['meta']['code']; $existed = isset(lang_available()[$code]);
    [$ok, $msg] = lang_pack_install($p);
    if (!$ok) dl_fail($msg);
    lang_reset_available(); page_cache_bump();
    $ex = i18nt_keys(); $chk = i18nt_check_dict($p['strings'], $p['meta'], $ex, 15); $hit = count(array_intersect_key($p['strings'], $ex['keys'])); $tot = max(1, count($ex['keys']));
    $_SESSION['lang_report'] = ['code' => $code, 'name' => (string)$p['meta']['native'], 'count' => $p['count'], 'skipped' => (int)$p['skipped'], 'empty' => (int)($p['empty'] ?? 0), 'updated' => $existed, 'pct' => round(100 * $hit / $tot, 1), 'missing' => count($ex['keys']) - $hit,
        'orphans' => count($p['strings']) - $hit, 'fallback' => (string)$p['meta']['fallback'], 'errors' => $chk['errors'], 'warnings' => $chk['warnings'], 'items' => $chk['items']];
    mod_log('lang_pack_install', 'lang', 0, $code . ': ' . $p['count']);
    flash($existed ? __('Dil paketi güncellendi: {ad}.', ['ad' => (string)$p['meta']['native']]) : __('Dil paketi yüklendi: {ad}.', ['ad' => (string)$p['meta']['native']]));
    redirect('/yonetim/diller/');
});

// ================================================================ ETKİN/PASİF · VARSAYILAN · KALDIR
$dl_lc = '(?<code>[a-z]{2,3}(?:-[a-z0-9]{2,8})?)';
route('POST', '/yonetim/diller/ac-kapa/' . $dl_lc . '/', function (string $code) {
    csrf_check(); require_admin(); dl_boot(); $code = dl_code($code); $off = dl_disabled(); $want = post('durum') === '1';
    if (!$want && $code === dl_default()) { flash(__('Varsayılan dil pasifleştirilemez; önce başka bir dili varsayılan yapın.'), 'err'); redirect('/yonetim/diller/'); }
    $off = $want ? array_values(array_diff($off, [$code])) : array_merge($off, [$code]);
    dl_save_disabled($off); page_cache_bump(); mod_log($want ? 'lang_enable' : 'lang_disable', 'lang', 0, $code);
    flash($want ? __('Dil etkinleştirildi.') : __('Dil pasifleştirildi.')); redirect('/yonetim/diller/');
});
route('POST', '/yonetim/diller/varsayilan/' . $dl_lc . '/', function (string $code) {
    csrf_check(); require_admin(); dl_boot(); $code = dl_code($code);
    dl_save_disabled(array_diff(dl_disabled(), [$code]));                              // varsayılan dil her zaman etkindir
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['lang_default', $code]); page_cache_bump(); mod_log('lang_default', 'lang', 0, $code);
    flash(__('Varsayılan dil değiştirildi.')); redirect('/yonetim/diller/');
});
route('POST', '/yonetim/diller/kaldir/' . $dl_lc . '/', function (string $code) {
    csrf_check(); require_admin(); dl_boot(); $code = dl_code($code, false);
    if (!empty(lang_available()[$code]['builtin'])) { flash(__('Yerleşik diller kaldırılamaz.'), 'err'); redirect('/yonetim/diller/'); }
    if ($code === dl_default()) { flash(__('Varsayılan dil kaldırılamaz; önce başka bir dili varsayılan yapın.'), 'err'); redirect('/yonetim/diller/'); }
    if (!lang_pack_remove($code)) { flash(__('Dil paketi kaldırılamadı.'), 'err'); redirect('/yonetim/diller/'); }
    lang_reset_available(); dl_save_disabled(array_diff(dl_disabled(), [$code])); page_cache_bump(); mod_log('lang_pack_remove', 'lang', 0, $code);
    flash(__('Dil paketi kaldırıldı.')); redirect('/yonetim/diller/');
});

// ================================================================ İNDİR · ŞABLON
/** JSON dosyasını indirme olarak gönderir (dosya adı yalnız doğrulanmış koddan üretilir). */
function dl_send_json(array $data, string $filename): never
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);
    header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="' . preg_replace('~[^a-z0-9._-]~i', '', $filename) . '"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');                 // Content-Length KOYMA: çıktı ob_gzhandler ile sıkıştırılabilir (sahte uzunluk indirmeyi bozar)
    echo $body; exit;
}
route('GET', '/yonetim/diller/indir/' . $dl_lc . '/', function (string $code) {
    require_admin(); dl_boot(); $code = dl_code($code, false); $m = lang_available()[$code]; unset($m['builtin']);
    dl_send_json(['meta' => $m, 'strings' => i18nt_dictionary($code)['strings']], 'ybs-forum-dil-' . $code . '.json');
});
route('GET', '/yonetim/diller/sablon/', function () {
    require_admin(); dl_boot(); $code = strtolower(get('dil'));
    if ($code !== '' && (!lang_code_ok($code) || $code === LANG_BASE || !isset(lang_available()[$code]))) not_found();
    dl_send_json(i18nt_export($code), $code === '' ? 'ybs-forum-dil-sablonu.json' : 'ybs-forum-dil-' . $code . '.json');
});

// ================================================================ METİNLERİ DÜZENLE
/** Düzenleme sayfasının kendi adresi (süzgeç/arama/sayfa korunur; değerler doğrulanmıştır). */
function dl_edit_url(string $code, string $f, string $q, int $s): string
{
    return '/yonetim/diller/' . $code . '/metinler/' . ($f !== 'hepsi' || $q !== '' || $s > 1 ? '?' . http_build_query(array_filter(['f' => $f !== 'hepsi' ? $f : null, 'q' => $q !== '' ? $q : null, 's' => $s > 1 ? $s : null], fn($v) => $v !== null)) : '');
}
function dl_edit_params(): array
{
    $f = in_array(get('f'), ['eksik', 'duzenlenmis'], true) ? get('f') : 'hepsi'; $q = trim(mb_substr(preg_replace('~[\x00-\x1f]~', ' ', get('q')) ?? '', 0, 100));
    return [$f, $q, max(1, min(100000, (int)get('s', '1')))];
}
route('GET', '/yonetim/diller/' . $dl_lc . '/metinler/', function (string $code) {
    require_admin(); dl_boot(); $code = dl_code($code, false); $m = lang_available()[$code]; [$f, $q, $page] = dl_edit_params();
    $ex = i18nt_keys(); $dict = i18nt_dictionary($code)['strings']; $ov = i18nt_override_read($code); $nForms = i18nt_plural_forms((string)$m['plural']); $per = 25; $base = $ov ? i18nt_dictionary($code, false)['strings'] : [];
    $ids = [];
    foreach ($ex['keys'] as $k => $info) {
        $k = (string)$k; $has = isset($dict[$k]) && trim($dict[$k]) !== '';
        if (($f === 'eksik' && $has) || ($f === 'duzenlenmis' && !isset($ov[$k]))) continue;
        if ($q !== '' && mb_stripos($k, $q) === false && mb_stripos($dict[$k] ?? '', $q) === false) continue;
        $ids[] = $k;
    }
    $pg = paginate(count($ids), $per, $page); $slice = array_slice($ids, $pg['offset'], $per);
    $h = dl_css() . '<div class="crumbs"><a href="/yonetim/diller/">' . __e('Diller') . '</a> › ' . e((string)$m['native']) . '</div><h1 class="page">' . e(__('Metinleri düzenle — {ad}', ['ad' => (string)$m['native']])) . '</h1>'
        . '<p class="lead">' . __e('Her satırda soldaki Türkçe kaynak metnin bu dildeki karşılığını düzeltebilirsiniz. Düzeltmeler dil paketini değiştirmez; ayrı bir katmanda saklanır ve paketin üstüne uygulanır (paketi güncellemek düzeltmelerinizi silmez). Boş bırakılan ya da paketle aynı yazılan satır düzeltmesiz kalır.') . '</p>';
    $tabs = []; foreach (['hepsi' => __('Hepsi'), 'eksik' => __('Yalnız eksik'), 'duzenlenmis' => __('Yalnız düzenlenmiş')] as $k => $l) $tabs[] = [$k, $l, dl_edit_url($code, $k, $q, 1)];
    $h .= adm_tabs($tabs, $f) . '<form method="get" action="/yonetim/diller/' . e($code) . '/metinler/" class="row filters"><input type="hidden" name="f" value="' . e($f) . '"><input type="search" name="q" value="' . e($q) . '" placeholder="' . __e('Metinlerde ara…') . '" style="max-width:340px"> <button class="btn ghost">' . __e('Ara') . '</button>'
        . ($q !== '' ? ' <a class="btn ghost sm" href="' . e(dl_edit_url($code, $f, '', 1)) . '">' . __e('Aramayı temizle') . '</a>' : '') . '<span class="hint">' . e(__n('{n} metin', '{n} metin', count($ids))) . ' · ' . e(__('{a}/{b} sayfa', ['a' => lang_num($pg['page']), 'b' => lang_num($pg['pages'])])) . '</span></form>';
    if (!$slice) $h .= '<section class="card"><div class="empty">' . __e('Gösterilecek metin yok.') . '</div></section>';
    else {
        $h .= '<form method="post" action="' . e(dl_edit_url($code, $f, $q, $pg['page'])) . '">' . csrf_field() . '<section class="card"><div class="tscroll"><table class="t lged"><tr><th style="width:42%">' . __e('Türkçe (kaynak)') . '</th><th>' . __e('Çeviri') . '</th><th></th></tr>';
        foreach ($slice as $k) {
            $info = $ex['keys'][$k]; $cur = $dict[$k] ?? ''; $edited = isset($ov[$k]); $plural = $info['one'] !== null || str_contains((string)$info['kinds'], 'n'); $id = dl_id($k);
            $src = e($k) . ($info['one'] !== null && $info['one'] !== $k ? '<div class="hint">' . e(__('Tekil: {t}', ['t' => (string)$info['one']])) . '</div>' : '');
            if ($plural) {
                $vals = array_pad(explode('|', $cur), $nForms, ''); $inp = '<div class="forms">';
                for ($i = 0; $i < $nForms; $i++) $inp .= '<div><label>' . e(__('Biçim {n}', ['n' => $i + 1])) . '</label><input type="text" name="v[' . $id . '][' . $i . ']" value="' . e($cur === '' ? '' : (string)($vals[$i] ?? '')) . '" maxlength="900"></div>';
                $inp .= '</div>';
            } else $inp = '<textarea name="v[' . $id . ']" rows="' . min(6, max(1, (int)ceil(mb_strlen($cur !== '' ? $cur : $k) / 60))) . '" maxlength="4000">' . e($cur) . '</textarea>';
            $st = ($cur === '' ? '<span class="prefix orange">' . __e('Eksik') . '</span> ' : '') . ($edited ? '<span class="prefix green">' . __e('Düzenlendi') . '</span>' : '');
            $rev = $edited ? adm_btn('/yonetim/diller/' . $code . '/geri-al/', __e('Düzeltmeyi geri al'), ['id' => $id, 'git' => dl_edit_url($code, $f, $q, $pg['page'])], 'ghost sm') : '';
            $orig = $edited ? '<div class="hint">' . e(__('Özgün değer: {t}', ['t' => mb_strimwidth((string)($base[$k] ?? ''), 0, 160, '…') ?: '—'])) . '</div>' : '';           // düzeltilmiş satırda paketteki/yerleşik özgün çeviri görünür
            $h .= '<tr><td class="src">' . $src . '<div class="loc">' . e((string)$info['first']) . '</div></td><td>' . $inp . $orig . '</td><td class="nw">' . $st . '<div style="margin-top:6px">' . $rev . '</div></td></tr>';
        }
        $h .= '</table></div><div class="card-b bulk"><button class="btn">' . __e('Bu sayfadaki değişiklikleri kaydet') . '</button><span class="hint">' . __e('Yalnızca değiştirdiğiniz satırlar kaydedilir.') . '</span></div></section></form>' . pager($pg, fn($p) => dl_edit_url($code, $f, $q, $p));
    }
    if ($ov) $h .= '<div class="card-b">' . adm_btn('/yonetim/diller/' . $code . '/geri-al/', __e('Tüm düzeltmeleri geri al'), ['hepsi' => '1', 'git' => dl_edit_url($code, 'hepsi', '', 1)], 'danger sm', __('Bu dildeki tüm metin düzeltmeleriniz ({n} satır) silinsin mi? Bu işlem geri alınamaz.', ['n' => count($ov)])) . '</div>';
    admin_page(__('Metinleri düzenle — {ad}', ['ad' => (string)$m['native']]), $h);
});
route('POST', '/yonetim/diller/' . $dl_lc . '/metinler/', function (string $code) {
    csrf_check(); require_admin(); dl_boot(); $code = dl_code($code, false); $m = lang_available()[$code]; [$f, $q, $page] = dl_edit_params(); $back = dl_edit_url($code, $f, $q, $page);
    $in = $_POST['v'] ?? []; if (!is_array($in) || count($in) > 200) { flash(__('Form verisi geçersiz.'), 'err'); redirect($back); }
    $ex = i18nt_keys(); $map = []; foreach ($ex['keys'] as $k => $_) $map[dl_id((string)$k)] = (string)$k;                       // kimlik → kaynak anahtar (yalnız bilinen kaynak metinler düzenlenebilir)
    $base = i18nt_dictionary($code, false)['strings']; $ov = i18nt_override_read($code); $new = $ov; $nForms = i18nt_plural_forms((string)$m['plural']); $set = 0; $del = 0; $bad = []; $skip = 0;
    foreach ($in as $id => $v) {
        $id = (string)$id; if (!isset($map[$id])) { $skip++; continue; }
        $k = $map[$id]; $info = $ex['keys'][$k]; $plural = $info['one'] !== null || str_contains((string)$info['kinds'], 'n');
        if ($plural) {
            $parts = is_array($v) ? array_values($v) : explode('|', (string)$v); $forms = [];
            for ($i = 0; $i < $nForms; $i++) { $p = $parts[$i] ?? ''; $forms[] = is_string($p) ? trim(str_replace(['|', "\r", "\n"], [' ', '', ' '], $p)) : ''; }
            $val = implode('', $forms) === '' ? '' : implode('|', $forms);
        } else { if (!is_string($v)) { $skip++; continue; } $val = str_replace("\r\n", "\n", $v); $val = trim($k) === $k ? trim($val) : $val; }
        $baseVal = $base[$k] ?? '';
        if ($val === '' || $val === $baseVal) { if (isset($new[$k])) { unset($new[$k]); $del++; } continue; }                          // boş ya da paketle aynı → düzeltme yok
        if ($val === ($new[$k] ?? $baseVal)) continue;                                                                               // değişmemiş
        if (mb_strlen($k) > I18NT_MAX_KEY || mb_strlen($val) > I18NT_MAX_VAL || preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', $val)) { $skip++; continue; }
        $new[$k] = $val; $set++;
        foreach (i18nt_check_pair($k, $val, $info, $m) as $x) if ($x['sev'] === 'error') { $bad[] = mb_substr(str_replace("\n", ' ', $k), 0, 40) . ' → ' . dl_issue_label($x['kod']) . ($x['ayrinti'] !== '' ? ' ' . $x['ayrinti'] : ''); break; }
    }
    if ($set || $del) {
        if (!i18nt_override_write($code, $new)) { flash(__('Düzeltmeler yazılamadı (storage/lang yazılabilir olmalı).'), 'err'); redirect($back); }
        lang_reset_available(); page_cache_bump(); mod_log('lang_override', 'lang', 0, $code . ': +' . $set . ' -' . $del);
        flash(__('Düzeltmeler kaydedildi ({a} satır güncellendi, {b} satır geri alındı).', ['a' => lang_num($set), 'b' => lang_num($del)]));
    } else flash($skip ? __('Geçersiz satırlar atlandı; kaydedilecek değişiklik yok.') : __('Değişiklik yok.'));
    if ($bad) flash(__('Dikkat: {n} çeviride yer tutucu ya da çoğul biçim sorunu var (yine de kaydedildi): {liste}', ['n' => lang_num(count($bad)), 'liste' => implode('; ', array_slice($bad, 0, 3))]), 'err');
    redirect($back);
});
route('POST', '/yonetim/diller/' . $dl_lc . '/geri-al/', function (string $code) {
    csrf_check(); require_admin(); dl_boot(); $code = dl_code($code, false);
    $git = post('git'); $back = preg_match('~^/yonetim/diller/' . preg_quote($code, '~') . '/metinler/(?:\?[A-Za-z0-9%=&+_.\~-]{0,300})?$~D', $git) ? $git : '/yonetim/diller/' . $code . '/metinler/';       // yalnız bu dilin düzenleme sayfası
    $ov = i18nt_override_read($code);
    if (post('hepsi') === '1') { $n = count($ov); i18nt_override_write($code, []); $msg = __('Tüm düzeltmeler silindi ({n} satır).', ['n' => lang_num($n)]); }
    else {
        $key = null; foreach (array_keys($ov) as $k) if (dl_id((string)$k) === post('id')) { $key = (string)$k; break; }
        if ($key === null) { flash(__('Geri alınacak düzeltme bulunamadı.'), 'err'); redirect($back); }
        unset($ov[$key]); i18nt_override_write($code, $ov); $msg = __('Düzeltme geri alındı.');
    }
    lang_reset_available(); page_cache_bump(); mod_log('lang_override_revert', 'lang', 0, $code . (post('hepsi') === '1' ? ': tümü' : ''));
    flash($msg); redirect($back);
});
