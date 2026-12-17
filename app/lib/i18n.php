<?php
declare(strict_types=1);
/**
 * ÇOK DİLLİ ARAYÜZ (i18n) — kaynak dil TÜRKÇE'dir: kodun içindeki Türkçe metin hem özgün metin hem çeviri ANAHTARIDIR (gettext düzeni).
 * Türkçe için sözlük gerekmez (metin olduğu gibi çıkar). İngilizce yerleşik gelir (lang/en.json + lang/en/*.json); diğer diller «dil paketi» olarak
 * yönetim panelinden yüklenir (Yönetim → Görünüm → Diller; saf VERİ dosyası: JSON — hiçbir PHP kodu çalıştırılmaz).
 *
 * ── KOD İÇİNDE KULLANIM (her yeni arayüz metni bunlardan biriyle yazılır) ────────────────────────────────────────────────────────────────
 *   __('Konuşma başlat')                         → çevrilmiş DÜZ METİN (kaçışsız; HTML'e basarken e() şart)
 *   __e('Konuşma başlat')                        → çevrilmiş ve HTML-kaçışlı metin (görünümlerde: <?= __e('Takip et') ?>)
 *   __('{n} mesaj silindi', ['n' => $sayi])      → {ad} yer tutucuları değer ile değişir (değerler olduğu gibi eklenir: HTML'e basarken sonucu e()'den geçirin)
 *   __n('{n} yanıt', '{n} yanıt', $sayi)         → çoğul: (tekil biçim, çoğul/«diğer» biçim, sayı). {n} biçimlenmiş sayı olarak kendiliğinden doldurulur.
 *                                                  Çeviri sözlüğünde değer «biçim0|biçim1|biçim2» (dilin çoğul kuralına göre) olarak yazılır; ANAHTAR = ikinci (çoğul) metin.
 *   __h('Devam için {giris} yapın.', ['giris' => '<a href="/giris/">' . __e('giriş') . '</a>'])  → HTML döndürür: çeviri KAÇIŞLANIR, yer tutuculara yalnız
 *                                                  çağıran kodun güvendiği HTML parçaları girer; düz değerler için 3. parametre: __h($s, $html, ['ad' => $kullanici]) (kaçışlanır).
 *   N_('Profil mesajları')                       → çeviri YAPMAZ, yalnızca «bu metin çevrilecek» işareti (const/static diziler için); gösterirken __($etiket) çağrılır.
 *   Kurallar: metinde değişken ENTERPOLASYONU YOK ("$ad ..." yasak → {ad} yer tutucusu); HTML etiketi koymayın (bağlantı/kalın için __h); cümleyi parçalara bölmeyin;
 *   e-posta ve bildirim metinleri ALICININ dilinde üretilir: __in($kod, fn() => …) ile dil geçici değiştirilir (üyenin dili: lang_of_user($uid)).
 * ── JAVASCRIPT ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
 *   YBS.t('Türkçe metin', {ad: değer}) (public/assets/i18n.js). Sözlük /dil/js/<kod>.js ile gelir; yalnız public/assets ve plugins/ içindeki .js dosyalarında YBS.t('…') ile
 *   geçen metinler dahil edilir (kendiliğinden taranır). Metin DEĞİŞKEN içeremez: YBS.t('… {n} …', {n: 3}).
 * ── SÖZLÜK DOSYALARI (anahtar = Türkçe metin, değer = çeviri; hepsi birleştirilir, sonraki öncekini ezer) ────────────────────────────────────
 *   lang/<kod>.json                      {"meta": {…}, "strings": {…}}   — yerleşik dil (kod: en)
 *   lang/<kod>/*.json                    düz {"Türkçe": "Çeviri"} nesneleri (alan/ajan başına bir dosya; çakışmasız paralel çalışma için)
 *   plugins/<eklenti>/lang/<kod>.json    eklentinin kendi metinleri (düz nesne)
 *   storage/lang/<kod>/pack.json         yüklenen dil paketi ({"meta","strings"});  storage/lang/<kod>/override.json  yönetim panelindeki metin düzeltmeleri
 *   Derleme: storage/lang/cache/<kod>-<imza>.php (kaynak dosyalar değişince kendiliğinden yenilenir). Eksik çeviri → dilin yedeği (en) → Türkçe özgün metin; hata VERMEZ.
 *   ÇAKIŞMA: aynı Türkçe anahtar birden çok dosyada varsa dosyalar şu sırayla birleştirilir ve SONRAKİ kazanır: lang/<kod>.json → lang/<kod>/*.json (alfabetik) → plugins/<eklenti>/lang/<kod>.json (alfabetik)
 *   → storage/lang/<kod>/pack.json → storage/lang/<kod>/override.json (yönetimdeki metin düzeltmeleri her zaman en üstte). Kaybeden çeviri SESSİZCE ezilir: `php tools/dil_tara.php --cakisan` FARKLI çevirileri dosya adlarıyla listeler (çıkış kodu 1).
 *   Çözüm: ortak kısa sözcük iki bağlamda başka anlama geliyorsa (örn. «İptal» = Cancel / Revoked) kodda Türkçe metni bağlama göre AYIRIN; aynı anlamdaysa çeviriyi tek dosyada tutun.
 * ── DİL SEÇİMİ (öncelik) ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────
 *   üye tercihi (user_prefs.lang; «lang_user_choice» açıksa) → çerez ybsf_lang → tarayıcı dili (Accept-Language; «lang_autodetect» açıksa) → «lang_default» ayarı → tr.
 *   Adres yapısı DEĞİŞMEZ (dil öneki yok; SEO adresleri aynı kalır). Ziyaretçi sayfa önbelleği dil bazlıdır (page_cache_file).
 * ── BÖLGE BİÇİMLERİ ───────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
 *   Paket üst bilgisi (meta): date, datetime, time (PHP date biçimleri), dec/thou (sayı ayraçları), plural (kural adı), dir (ltr|rtl), html (<html lang>), og (og:locale).
 *   fdate()/fdatetime()/num()/ago() bunları kullanır. Varsayılan tarih biçimi dd/MM/yyyy'dir (kullanıcı kuralı).
 */

const LANG_BASE = 'tr';

// ================================================================ 1) diller ve dizinler
function lang_root(): string { return dirname(__DIR__, 2) . '/lang'; }
function lang_store(): string
{
    $d = (string)cfg('storage') . '/lang';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}
/** Yerleşik diller: kaynak dil (tr) ve İngilizce. Üst bilgi buradadır (sözlük dosyası okunmadan dil listesi çıkar). */
function lang_builtin(): array
{
    return [
        'tr' => ['code' => 'tr', 'name' => 'Turkish', 'native' => 'Türkçe', 'dir' => 'ltr', 'html' => 'tr', 'og' => 'tr_TR', 'plural' => 'other', 'date' => 'd/m/Y', 'datetime' => 'd/m/Y H:i', 'time' => 'H:i', 'dec' => ',', 'thou' => '.', 'version' => '1.0', 'builtin' => true],
        'en' => ['code' => 'en', 'name' => 'English', 'native' => 'English', 'dir' => 'ltr', 'html' => 'en', 'og' => 'en_GB', 'plural' => 'one_other', 'date' => 'd/m/Y', 'datetime' => 'd/m/Y H:i', 'time' => 'H:i', 'dec' => '.', 'thou' => ',', 'version' => '1.0', 'builtin' => true],
    ];
}
/** Yerleşik + yüklenmiş paketler: kod => üst bilgi. (Yüklenenlerin dizini storage/lang/installed.php; setting() ÇAĞIRMAZ — ayar şeması da bunu kullanır.) */
function lang_available(bool $reset = false): array
{
    static $a = null; if ($reset) $a = null; if ($a !== null) return $a;
    $a = lang_builtin();
    $f = (string)cfg('storage') . '/lang/installed.php';
    $idx = is_file($f) ? (array)@include $f : [];
    foreach ($idx as $code => $meta) if (is_string($code) && is_array($meta) && !isset($a[$code]) && lang_code_ok($code)) $a[$code] = lang_meta_clean($meta, $code) + ['builtin' => false];
    return $a;
}
/** Dil dizini, etkin diller ve derlenmiş sözlük önbelleklerini bu istek için sıfırlar (paket kurulum/kaldırma ve ayar değişikliklerinden sonra; web isteklerinde yönlendirme zaten yeni istek açar). */
function lang_reset_available(): void { lang_available(true); lang_enabled(true); lang_dict('', true); }
/** Kullanıcılara sunulan (etkin) diller; varsayılan dil her zaman etkindir. */
function lang_enabled(bool $reset = false): array
{
    static $e = null; if ($reset) $e = null; if ($e !== null) return $e;
    $av = lang_available(); $off = json_decode((string)setting('lang_disabled', ''), true); $off = is_array($off) ? $off : [];
    $e = array_filter($av, fn($m, $c) => !in_array($c, $off, true), ARRAY_FILTER_USE_BOTH);
    $def = (string)setting('lang_default', LANG_BASE);
    if (isset($av[$def]) && !isset($e[$def])) $e[$def] = $av[$def];
    if (!$e) $e = ['tr' => $av['tr']];
    return $e;
}
function lang_code_ok(string $c): bool { return (bool)preg_match('~^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$~', $c); }
/** Paket üst bilgisini temizler ve eksikleri varsayılanla doldurur. */
function lang_meta_clean(array $m, string $code): array
{
    $s = fn($k, $d, $n = 60) => isset($m[$k]) && is_string($m[$k]) && trim($m[$k]) !== '' ? mb_substr(trim($m[$k]), 0, $n) : $d;
    $fmt = fn($k, $d) => ($v = $s($k, $d, 20)) !== '' && preg_match('~^[dDjlNSwzWFmMntLoYyaABgGhHisuveIOPpTZcrU\s/.:,\-]+$~', $v) ? $v : $d;
    $rules = ['other', 'one_other', 'fr', 'ru', 'pl', 'cs', 'ar'];
    return [
        'code' => $code, 'name' => $s('name', strtoupper($code)), 'native' => $s('native', $s('name', strtoupper($code))), 'dir' => ($m['dir'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr',
        'html' => preg_match('~^[a-zA-Z]{2,3}(?:-[A-Za-z0-9]{2,8})?$~', (string)($m['html'] ?? '')) ? (string)$m['html'] : $code, 'og' => preg_match('~^[a-z]{2,3}_[A-Z]{2}$~', (string)($m['og'] ?? '')) ? (string)$m['og'] : str_replace('-', '_', $code),
        'plural' => in_array($m['plural'] ?? '', $rules, true) ? (string)$m['plural'] : 'one_other',
        'date' => $fmt('date', 'd/m/Y'), 'datetime' => $fmt('datetime', 'd/m/Y H:i'), 'time' => $fmt('time', 'H:i'),
        'dec' => in_array($m['dec'] ?? '', ['.', ','], true) ? (string)$m['dec'] : '.', 'thou' => (array_key_exists('thou', $m) && in_array($m['thou'], [',', '.', ' ', "'", ''], true)) ? (string)$m['thou'] : ',',
        'version' => $s('version', '1.0', 20), 'author' => $s('author', '', 80), 'fallback' => lang_code_ok((string)($m['fallback'] ?? '')) ? (string)$m['fallback'] : 'en',
    ];
}

// ================================================================ 2) etkin dilin seçimi
/** Tarayıcının Accept-Language başlığı → etkin dillerden ilk eşleşen (kod ya da ana dil). */
function lang_from_header(array $enabled): ?string
{
    $h = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')); if ($h === '' || strlen($h) > 300) return null;
    $want = [];
    foreach (explode(',', $h) as $i => $part) {
        $p = explode(';', trim($part)); $c = trim($p[0]); if ($c === '' || $c === '*') continue;
        $q = 1.0; foreach (array_slice($p, 1) as $x) if (preg_match('~^\s*q=([0-9.]+)\s*$~', $x, $m)) $q = (float)$m[1];
        $want[] = [$q, -$i, $c];
    }
    usort($want, fn($a, $b) => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
    foreach ($want as [, , $c]) {
        if (isset($enabled[$c])) return $c;
        $main = explode('-', $c)[0]; if (isset($enabled[$main])) return $main;
        foreach (array_keys($enabled) as $k) if (explode('-', (string)$k)[0] === $main) return (string)$k;
    }
    return null;
}
function lang_pick(): string
{
    try {
        $en = lang_enabled(); $def = (string)setting('lang_default', LANG_BASE); if (!isset($en[$def])) $def = (string)array_key_first($en);
        if (setting('lang_user_choice', '1') === '1') {
            if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['uid'])) {          // me() BURADA çağrılmaz: oturum başlamadan me() çağrısı çıkış yapmış gösterir ve istek boyunca önbelleğe alınır
                $c = (string)user_pref((int)$_SESSION['uid'], 'lang', ''); if ($c !== '' && isset($en[$c])) return $c;
            }
            $c = (string)($_COOKIE['ybsf_lang'] ?? ''); if ($c !== '' && lang_code_ok($c) && isset($en[$c])) return $c;
        }
        if (setting('lang_autodetect', '1') === '1' && ($c = lang_from_header($en)) !== null) return $c;
        return $def;
    } catch (Throwable) { return LANG_BASE; }
}
/** Etkin dil kodu (istek başına bir kez seçilir; $reset = oturum başladıktan sonra yeniden seç). */
function lang_code(bool $reset = false): string
{
    static $c = null; if ($reset || $c === null) { $fix = $GLOBALS['YBS_LANG_FIX'] ?? null; unset($GLOBALS['YBS_LANG_FIX']); $c = lang_pick(); if ($fix !== null) $GLOBALS['YBS_LANG_FIX'] = $fix; }       // __in()/kurulum sihirbazının geçici dili ilk lang_code() çağrısında SİLİNMEZ
    return isset($GLOBALS['YBS_LANG_FIX']) ? (string)$GLOBALS['YBS_LANG_FIX'] : $c;
}
/** Etkin dilin üst bilgisi (ya da verilen dilin). */
function lang_meta(?string $code = null): array
{
    $code ??= lang_code(); $av = lang_available();
    return $av[$code] ?? $av[LANG_BASE];
}
function lang_dir(): string { return lang_meta()['dir']; }
/** Bir üyenin dili (e-posta/bildirim üretirken): tercihi → varsayılan. */
function lang_of_user(int $uid): string
{
    try { $c = (string)user_pref($uid, 'lang', ''); $en = lang_enabled(); if ($c !== '' && isset($en[$c])) return $c; $d = (string)setting('lang_default', LANG_BASE); return isset($en[$d]) ? $d : LANG_BASE; }
    catch (Throwable) { return LANG_BASE; }
}
/** Dili geçici olarak değiştirip $fn'i çalıştırır (alıcının dilinde e-posta/bildirim metni üretmek için). */
function __in(string $code, callable $fn)
{
    $prev = $GLOBALS['YBS_LANG_FIX'] ?? null; $av = lang_available();
    $GLOBALS['YBS_LANG_FIX'] = isset($av[$code]) ? $code : LANG_BASE;
    try { return $fn(); } finally { if ($prev === null) unset($GLOBALS['YBS_LANG_FIX']); else $GLOBALS['YBS_LANG_FIX'] = $prev; }
}

// ================================================================ 3) sözlük (derleme + önbellek)
/** Bir dilin kaynak dosyaları (sıra önemlidir: sonraki öncekini ezer). */
function lang_sources(string $code): array
{
    if (!lang_code_ok($code)) return [];
    $b = lang_root(); $f = [];
    if (is_file("$b/$code.json")) $f[] = "$b/$code.json";
    foreach (glob("$b/$code/*.json") ?: [] as $x) $f[] = $x;
    foreach (glob(dirname(__DIR__, 2) . "/plugins/*/lang/$code.json") ?: [] as $x) $f[] = $x;
    $s = (string)cfg('storage') . "/lang/$code";
    foreach (["$s/pack.json", "$s/override.json"] as $x) if (is_file($x)) $f[] = $x;
    return $f;
}
/** JSON dosyasından {"strings": {...}} ya da düz {"anahtar": "değer"} → yalnız string=>string çiftleri. */
function lang_read_file(string $f): array
{
    $j = json_decode((string)@file_get_contents($f), true); if (!is_array($j)) return [];
    $m = isset($j['strings']) && is_array($j['strings']) ? $j['strings'] : (isset($j['meta']) ? [] : $j);
    $o = []; foreach ($m as $k => $v) { $k = (string)$k; if (is_string($v) && $k !== '' && trim($v) !== '') $o[$k] = $v; }        // boş değer = çevrilmemiş (yedek dili ezmez); «404» gibi sayısal anahtarlar da dizedir
    return $o;
}
/** Derlenmiş sözlük: yedek dil (en) + dilin kendi metinleri. Türkçe (kaynak dil) için boş. */
function lang_dict(string $code, bool $reset = false): array
{
    static $mem = [];
    if ($reset) { $mem = []; return []; }
    if ($code === LANG_BASE || !lang_code_ok($code)) return [];
    if (isset($mem[$code])) return $mem[$code];
    $chain = [$code]; $fb = lang_available()[$code]['fallback'] ?? 'en';
    if ($fb !== $code && $fb !== LANG_BASE && lang_code_ok($fb)) array_unshift($chain, $fb);
    $files = []; foreach ($chain as $c) foreach (lang_sources($c) as $x) $files[] = $x;
    $sig = ''; foreach ($files as $x) $sig .= $x . ':' . (int)@filemtime($x) . ':' . (int)@filesize($x) . ';';
    $sig = substr(md5($sig), 0, 12);
    $dir = lang_store() . '/cache'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $cf = "$dir/$code-$sig.php";
    if (is_file($cf)) { $d = @include $cf; if (is_array($d)) return $mem[$code] = $d; }
    $d = [];
    foreach ($files as $x) foreach (lang_read_file($x) as $k => $v) $d[$k] = $v;
    $tmp = $cf . '.' . getmypid();
    if (@file_put_contents($tmp, '<?php return ' . var_export($d, true) . ";\n") !== false) { @rename($tmp, $cf); foreach (glob("$dir/$code-*.php") ?: [] as $old) if ($old !== $cf) @unlink($old); }
    return $mem[$code] = $d;
}
/** Sözlükteki karşılık; yoksa null. */
function lang_lookup(string $s): ?string
{
    $c = lang_code(); if ($c === LANG_BASE) return null;
    $d = lang_dict($c);
    return $d[$s] ?? null;
}
/** Sözlük imzası (JS sözlüğünün önbellek parametresi). */
function lang_version(string $code): string
{
    $sig = ''; foreach (lang_sources($code) as $x) $sig .= (int)@filemtime($x) . ':' . (int)@filesize($x) . ';';
    foreach (lang_js_files() as $x) $sig .= (int)@filemtime($x) . ';';
    return substr(md5($sig), 0, 10);
}

// ================================================================ 4) çeviri işlevleri
function lang_vars(string $t, array $vars): string
{
    if (!$vars || !str_contains($t, '{')) return $t;
    $map = []; foreach ($vars as $k => $v) $map['{' . $k . '}'] = is_scalar($v) || $v === null ? (string)$v : '';
    return strtr($t, $map);
}
function __(string $s, array $vars = []): string
{
    $t = lang_lookup($s) ?? $s;
    if (isset($GLOBALS['YBS_LANG_LOG']) && $t === $s && lang_code() !== LANG_BASE) lang_log_missing($s);
    return lang_vars($t, $vars);
}
function __e(string $s, array $vars = []): string { return e(__($s, $vars)); }
function __n(string $one, string $other, $n, array $vars = []): string
{
    $vars += ['n' => lang_num($n)];
    $raw = lang_lookup($other);
    if ($raw === null) return lang_vars((int)$n === 1 ? $one : $other, $vars);
    $forms = explode('|', $raw); $i = lang_plural_index(lang_meta()['plural'], $n);
    return lang_vars($forms[min($i, count($forms) - 1)], $vars);
}
/** HTML döndürür. Çeviri kaçışlanır; $html yer tutucuları ÇAĞIRAN KODUN güvendiği HTML parçalarıdır; $text değerleri kaçışlanır. */
function __h(string $s, array $html = [], array $text = []): string
{
    $t = e(__($s)); $map = [];
    foreach ($text as $k => $v) $map['{' . $k . '}'] = e(is_scalar($v) ? (string)$v : '');
    foreach ($html as $k => $v) $map['{' . $k . '}'] = (string)$v;
    return strtr($t, $map);
}
/** «Bu metin çevrilecek» işareti: ayıklama aracı bulur, çalışma anında bir şey yapmaz. */
function N_(string $s): string { return $s; }
function lang_plural_index(string $rule, $n): int
{
    $n = abs((int)$n); $m10 = $n % 10; $m100 = $n % 100;
    return match ($rule) {
        'other' => 0,
        'fr' => $n < 2 ? 0 : 1,
        'ru' => ($m10 === 1 && $m100 !== 11) ? 0 : (($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) ? 1 : 2),
        'pl' => $n === 1 ? 0 : (($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) ? 1 : 2),
        'cs' => $n === 1 ? 0 : (($n >= 2 && $n <= 4) ? 1 : 2),
        'ar' => $n === 0 ? 0 : ($n === 1 ? 1 : ($n === 2 ? 2 : (($m100 >= 3 && $m100 <= 10) ? 3 : ($m100 >= 11 ? 4 : 5)))),
        default => $n === 1 ? 0 : 1,
    };
}
/** Geliştirme günlüğü: $GLOBALS['YBS_LANG_LOG']=true iken çevirisi olmayan metinler storage/logs/lang-missing.txt'ye eklenir (aynı istekte tekrarsız). */
function lang_log_missing(string $s): void
{
    static $seen = []; if (isset($seen[$s])) return; $seen[$s] = 1;
    @file_put_contents((string)cfg('storage') . '/logs/lang-missing-' . lang_code() . '.txt', str_replace(["\r", "\n"], ['', '\n'], $s) . "\n", FILE_APPEND | LOCK_EX);
}
/** Sayı biçimi (dilin ondalık/binlik ayracı). */
function lang_num($n, int $dec = 0): string { $m = lang_meta(); return number_format((float)$n, $dec, $m['dec'], $m['thou']); }

// ================================================================ 5) JavaScript sözlüğü
function lang_js_files(): array
{
    static $f = null; if ($f !== null) return $f;
    $root = dirname(__DIR__, 2);
    $f = array_values(array_filter(array_merge(glob($root . '/public/assets/*.js') ?: [], glob($root . '/plugins/*/*.js') ?: [], glob($root . '/plugins/*/assets/*.js') ?: []), fn($x) => !str_ends_with($x, '/i18n.js') && !str_starts_with(basename($x), '_')));
    return $f;
}
/** JS dosyalarında YBS.t('…') ile geçen kaynak metinler (tekrarsız). */
function lang_js_keys(): array
{
    $keys = [];
    foreach (lang_js_files() as $f) {
        $src = (string)@file_get_contents($f);
        if (!preg_match_all('~\bYBS\.t\(\s*(?:\'((?:[^\'\\\\\r\n]|\\\\.)*)\'|"((?:[^"\\\\\r\n]|\\\\.)*)")~u', $src, $m, PREG_SET_ORDER)) continue;
        foreach ($m as $x) {
            $raw = $x[1] !== '' ? $x[1] : ($x[2] ?? ''); if ($raw === '') continue;
            $keys[stripcslashes($raw)] = true;
        }
    }
    return array_keys($keys);
}

// ================================================================ 6) dil paketi: doğrulama ve kurulum (yönetim paneli kullanır; veri dosyasıdır, kod ÇALIŞTIRILMAZ)
const LANG_PACK_MAX_BYTES = 5 * 1024 * 1024;
/** Yüklenen paket JSON'unu denetler. Döner: ['ok'=>true,'meta'=>[…],'strings'=>[…],'count'=>N] ya da ['ok'=>false,'error'=>'…'] */
function lang_pack_validate(string $json): array
{
    if (strlen($json) > LANG_PACK_MAX_BYTES) return ['ok' => false, 'error' => __('Paket çok büyük (en çok 5 MB).')];
    if (str_starts_with($json, "\xEF\xBB\xBF")) $json = substr($json, 3);
    $j = json_decode($json, true, 8);
    if (!is_array($j) || !isset($j['meta']) || !is_array($j['meta']) || !isset($j['strings']) || !is_array($j['strings']) || ($j['strings'] !== [] && array_is_list($j['strings']))) return ['ok' => false, 'error' => __('Geçersiz paket: {"meta": {...}, "strings": {...}} biçiminde bir JSON dosyası olmalı.')];
    $code = strtolower(trim((string)($j['meta']['code'] ?? '')));
    if (!lang_code_ok($code)) return ['ok' => false, 'error' => __('Paket dil kodu geçersiz (örn. de, fr, pt-br).')];
    if (isset(lang_builtin()[$code])) return ['ok' => false, 'error' => __('Bu dil yerleşiktir ({kod}); paketle değiştirilemez. Metin düzeltmeleri için «Metinleri düzenle» kullanılır.', ['kod' => $code])];
    $clean = []; $bad = 0; $empty = 0;
    foreach ($j['strings'] as $k => $v) {
        $k = (string)$k;                                                                                       // «404» gibi sayısal anahtarlar PHP dizisinde int olur
        if ($k !== '' && is_string($v) && trim($v) === '') { $empty++; continue; }          // boş değer = çevrilmemiş (şablonun doldurulmamış satırı): yüklenmez, yedek dil kullanılır
        if (!is_string($v) || $k === '' || mb_strlen($k) > 2000 || mb_strlen($v) > 4000 || preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', $k . $v)) { $bad++; continue; }
        $clean[$k] = $v;
    }
    if (!$clean) return ['ok' => false, 'error' => __('Pakette geçerli çeviri bulunamadı.')];
    return ['ok' => true, 'meta' => lang_meta_clean($j['meta'], $code), 'strings' => $clean, 'count' => count($clean), 'skipped' => $bad, 'empty' => $empty];
}
/** Yüklü dil dizinini (storage/lang/installed.php) KİLİTLİ oku-değiştir-yaz yapar: iki yönetici aynı anda paket yüklese/kaldırsa biri kaybolmaz. $fn(array $dizin): array. */
function lang_index_update(callable $fn): void
{
    $store = lang_store(); $idxF = $store . '/installed.php'; $lk = @fopen($store . '/.installed.lock', 'c');
    if ($lk) flock($lk, LOCK_EX);
    try {
        if (function_exists('opcache_invalidate')) @opcache_invalidate($idxF, true);                       // opcache eski dizini sunmasın
        $idx = $fn(is_file($idxF) ? (array)@include $idxF : []);
        $tmp = $idxF . '.' . getmypid(); @file_put_contents($tmp, '<?php return ' . var_export($idx, true) . ";\n"); @rename($tmp, $idxF);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($idxF, true);
    } finally { if ($lk) { flock($lk, LOCK_UN); fclose($lk); } }
}
/** Doğrulanmış paketi yazar ve dizine ekler. Döner: [bool, ileti]. */
function lang_pack_install(array $p): array
{
    $code = $p['meta']['code']; $dir = lang_store() . '/' . $code;
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return [false, __('Dil klasörü oluşturulamadı (storage/lang yazılabilir olmalı).')];
    $file = $dir . '/pack.json'; $tmp = $file . '.' . getmypid();
    if (@file_put_contents($tmp, json_encode(['meta' => $p['meta'], 'strings' => $p['strings']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false || !@rename($tmp, $file)) return [false, __('Paket yazılamadı.')];
    @chmod($file, 0640);
    lang_index_update(function (array $idx) use ($code, $p): array { $idx[$code] = $p['meta']; return $idx; });
    return [true, __('{n} metin yüklendi.', ['n' => lang_num($p['count'])])];
}
/** Yüklenmiş (yerleşik olmayan) paketi kaldırır. */
function lang_pack_remove(string $code): bool
{
    if (!lang_code_ok($code) || isset(lang_builtin()[$code])) return false;
    $dir = lang_store() . '/' . $code;
    foreach (['pack.json', 'override.json'] as $f) @unlink("$dir/$f"); @rmdir($dir);
    lang_index_update(function (array $idx) use ($code): array { unset($idx[$code]); return $idx; });
    foreach (glob(lang_store() . "/cache/$code-*.php") ?: [] as $c) @unlink($c);
    return true;
}
/** Ayar sayfası seçenekleri: kod => «Yerel ad (Ad)». */
function lang_option_labels(): array
{
    $o = []; foreach (lang_available() as $c => $m) $o[$c] = $m['native'] . ($m['native'] !== $m['name'] ? ' (' . $m['name'] . ')' : '');
    return $o;
}

// ================================================================ 7) çekirdeksiz çalışma (kurulum sihirbazı + tools/dil_tara.php)
// core.php yüklü DEĞİLSE (config.php/veritabanı yok) i18n çalışsın diye dört yardımcının güvenli karşılıkları tanımlanır. core.php bu dosyayı SONUNDA yüklediği için
// normal uygulamada bu blok hiç çalışmaz (işlevler zaten vardır). Depolama klasörü $GLOBALS['YBS_I18N_STORAGE'] ile verilir (kurulum sihirbazı kendi storage'ını gösterir).
if (!function_exists('cfg')) {
    function cfg(?string $k = null, $default = null) { $c = ['storage' => (string)($GLOBALS['YBS_I18N_STORAGE'] ?? dirname(__DIR__, 2) . '/storage'), 'debug' => false]; return $k === null ? $c : ($c[$k] ?? $default); }
    function setting(string $k, $default = '') { return $default; }
    function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    function user_pref(int $uid, string $key, ?string $default = null): string { return (string)$default; }
}
