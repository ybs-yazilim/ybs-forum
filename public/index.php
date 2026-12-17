<?php
declare(strict_types=1);
// YBS Forum — giriş noktası
$app = dirname(__DIR__) . '/app';
require $app . '/lib/core.php';
require $app . '/lib/bbcode.php';
require $app . '/lib/plugins.php';
require $app . '/lib/seo.php';
require $app . '/lib/settings_schema.php';
require $app . '/lib/perms.php';
require $app . '/lib/mail.php';
require $app . '/lib/ui.php';
require $app . '/lib/gate.php';
require $app . '/lib/http.php';
require $app . '/lib/auth.php';
require $app . '/lib/captcha.php';
require $app . '/lib/oauth.php';
require $app . '/lib/attach.php';
require $app . '/lib/rewards.php';
require $app . '/lib/fields.php';
require $app . '/lib/privacy.php';

// HEAD = GET: gövdeyi sunucu zaten atar. `curl -I`, izleme araçları, Cloudflare sağlık denetimi ve bağlantı denetleyicileri HEAD kullanır;
// yönlendiricide karşılığı olmadığı için 404 dönüyordu. Yan etkili sayaçlar `$GLOBALS['YBS_HEAD']` ile atlanır.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') { $_SERVER['REQUEST_METHOD'] = 'GET'; $GLOBALS['YBS_HEAD'] = true; }

// ---- güvenlik başlıkları (CSP eklentilerce genişletilebilir) — hem önbellekli hem normal yolda gönderilir
function send_security_headers(): void
{
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    try { $cs = captcha_csp(); } catch (Throwable) { $cs = ['script' => [], 'frame' => []]; }      // reCAPTCHA / Turnstile alan adları (yalnızca seçiliyse)
    $csp = [
        "default-src 'self'", "img-src * data:", "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com", "font-src https://fonts.gstatic.com",
        "script-src 'self' 'unsafe-inline'" . ($cs['script'] ? ' ' . implode(' ', $cs['script']) : ''),
        "frame-src https://www.youtube-nocookie.com https://player.vimeo.com https://www.dailymotion.com" . ($cs['frame'] ? ' ' . implode(' ', $cs['frame']) : ''),
        "frame-ancestors 'self'", "base-uri 'none'", "form-action 'self'", "object-src 'none'",         // base-uri 'none': <base> enjeksiyonuyla göreli adreslerin saldırgana çevrilmesi engellenir (uygulama <base> kullanmaz)
    ];
    header('Content-Security-Policy: ' . apply_filters('csp_extra', implode('; ', $csp)));
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('X-Permitted-Cross-Domain-Policies: none');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if ($https) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header_remove('X-Powered-By');
}

// uygulamanın kendi hata günlüğü (site kökünün dışında): Yönetim → Sistem → Sunucu hata günlüğü sayfasında okunur
$logDir = dirname(__DIR__) . '/storage/logs'; if (!is_dir($logDir)) @mkdir($logDir, 0750, true);
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('log_errors', '1'); ini_set('error_log', $logDir . '/php-error.log');
    $lf = $logDir . '/php-error.log'; if (!is_file($lf)) @touch($lf); if ((@fileperms($lf) & 0044) !== 0) @chmod($lf, 0640);       // GÜVENLİK: günlük (yollar, SQL hataları) ortak sunucuda başkalarınca okunamasın
}
if (cfg('debug')) { ini_set('display_errors', '1'); error_reporting(E_ALL); }
else { ini_set('display_errors', '0'); error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE); }

set_exception_handler(function (Throwable $e) {
    if (!headers_sent()) http_response_code(500);
    error_log('[forum] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (cfg('debug')) { echo '<pre style="padding:20px;white-space:pre-wrap">' . htmlspecialchars((string)$e) . '</pre>'; return; }
    try { render('error', ['code' => 500, 'msg' => __('Beklenmeyen bir hata oluştu. Lütfen daha sonra tekrar deneyin.')]); }
    catch (Throwable) {       // veritabanı da kapalıysa düz sayfa
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Geçici sorun</title><body style="font-family:Poppins,Segoe UI,Arial,sans-serif;text-align:center;padding:70px 20px;color:#1b2733"><h1>Geçici bir sorun oluştu</h1><p style="color:#51606e">Lütfen birkaç dakika sonra tekrar deneyin.</p></body>';
    }
});
gate_early();                           // yasaklı IP · yönetim IP kısıtı · HTTPS · bakım (oturumsuz)
if (str_starts_with(request_path_raw(), '/api/')) { require $app . '/api/bootstrap.php'; api_run(); exit; }      // DIŞ ENTEGRASYON API'si (docs/API.md): oturum / sayfa önbelleği / yerleşim YOK; yasaklı IP'ler yukarıda zaten elendi
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && request_path_raw() === '/tema.css') { theme_serve_css(); exit; }      // TEMA stili (app/lib/theme.php): oturum / çerez / sayfa önbelleği YOK (ziyaretçi sayfa önbelleği bozulmasın)
// ---- hızlı yol: giriş yapmamış ziyaretçiye önbellekteki sayfayı doğrudan ver
$cacheable = page_cacheable();
$cf = $cacheable ? page_cache_file() : '';
if ($cacheable && is_file($cf) && filemtime($cf) >= page_cache_ver() && time() - filemtime($cf) < max(10, (int)setting('page_cache_ttl', '300'))) {
    plugins_boot();                       // reklam vb. alanlar her istekte taze üretilsin
    send_security_headers();
    $body = expand_slots((string)file_get_contents($cf));
    $etag = '"' . md5($body) . '"';
    header('Cache-Control: public, max-age=60, stale-while-revalidate=300'); header('ETag: ' . $etag); header('X-Cache: HIT');
    header('Content-Type: text/html; charset=utf-8'); header('Vary: Accept-Encoding, Cookie, Accept-Language');      // sayfa dili çerezden / tarayıcı dilinden seçilir: aracı önbellekler (CDN) diller arası karıştırmasın
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    if (!ini_get('zlib.output_compression')) ob_start('ob_gzhandler');
    echo $body; exit;
}

if (!ini_get('zlib.output_compression') && !headers_sent()) ob_start('ob_gzhandler');

// ---- oturum güvenliği
ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1'); ini_set('session.cookie_httponly', '1'); ini_set('session.use_trans_sid', '0');
if (PHP_VERSION_ID < 80400) { ini_set('session.sid_length', '40'); ini_set('session.sid_bits_per_character', '5'); }      // 200 bit oturum kimliği; PHP 8.4+ bu iki ayarı eskimiş sayar (varsayılan 128+ bit yeterli)
ini_set('session.gc_maxlifetime', '2764800');   // 32 gün ("beni hatırla" çerezi 30 gün)
if ($cacheable) { $_SESSION = []; } else { start_session(); lang_code(true); }       // oturum başladı: üyenin dil tercihi artık okunabilir
foreach (['main', 'post', 'social', 'feed', 'account', 'auth', 'admin', 'admin2', 'admin3'] as $f) if (is_file("$app/routes_$f.php")) require "$app/routes_$f.php";
foreach (array_merge(glob("$app/routes_adm_*.php") ?: [], glob("$app/routes_x_*.php") ?: []) as $f) require $f;      // yönetim sayfaları (her dosya kendi rotalarını ve menü satırını ekler)
plugins_boot();                 // etkin eklentiler (rotalarını çekirdekten sonra ekler)

send_security_headers();
gate_maintenance();                     // bakım modu (yönetici hariç)
gate_view_perms();                      // grup izinleri: forum/üye/arama/ek görüntüleme

// ---- çıktıyı topla; kapanışta alan işaretçilerini genişlet ve (uygunsa) sayfa önbelleğine yaz
ob_start(); $lvl = ob_get_level();
register_shutdown_function(function () use ($cacheable, $cf, $lvl) {
    $buf = ''; while (ob_get_level() > $lvl) { $buf = ob_get_clean() . $buf; }
    $buf = (ob_get_level() === $lvl ? ob_get_clean() : '') . $buf;
    if ($cacheable && http_response_code() === 200 && strlen($buf) > 500 && !isset($_SESSION['uid']) && empty($_SESSION['flash'])) {
        $tmp = $cf . '.' . getmypid(); @file_put_contents($tmp, $buf); @rename($tmp, $cf);
    }
    $out = expand_slots($buf);
    if (cfg('debug') && !headers_sent()) { header('Server-Timing: db;dur=' . round(($GLOBALS['YBS_QT'] ?? 0) * 1000) . ', toplam;dur=' . round((microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000)); header('X-Queries: ' . ($GLOBALS['YBS_Q'] ?? 0)); foreach (array_slice($GLOBALS['YBS_SLOW'] ?? [], 0, 6) as $i => $sl) header('X-Slow-' . $i . ': ' . $sl); }
    echo $out;
});
if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true)) page_cache_bump();   // her yazma işlemi önbelleği geçersiz kılar (HEAD/OPTIONS kılmaz)
do_action('before_dispatch');           // genişletme noktası (oturum + bakım/izin kapıları geçildi, rota çalışmadan önce): üye temizliği → yıldırma kapısı ve IP yasak süresi dolumu
dispatch();
