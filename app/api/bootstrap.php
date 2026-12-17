<?php
declare(strict_types=1);
/**
 * DIŞ ENTEGRASYON API'Sİ — istek kabuğu (public/index.php, gate_early()'den HEMEN SONRA /api/ yollarını buraya devreder ve çıkar).
 * Bu yolda OTURUM, SAYFA ÖNBELLEĞİ, YERLEŞİM, FLASH, ÇEREZ YOKTUR; CORS YOKTUR (OPTIONS ön kontrolü başarısız olur → tarayıcıdan çağrılamaz); her yanıt `Cache-Control: no-store`.
 * Yasaklı IP, Host denetimi ve bakım modu gate_early() ile zaten uygulanmıştır (yasaklı IP'ler API'ye de giremez).
 * Kimlik doğrulama YALNIZ `Authorization: Bearer <anahtar>` başlığıyla (adres sorgusunda anahtar KABUL EDİLMEZ). Anahtarlar SHA-256 özetiyle saklanır, sabit zamanlı karşılaştırılır.
 * Hata biçimi: {"ok":false,"error":{"code":"…","message":"…"}} — `code` sabittir (makine için), `message` insan içindir (forumun dilinde, Accept-Language'e uyar).
 */
require_once __DIR__ . '/lib.php';

function api_run(): void
{
    $GLOBALS['YBS_API'] = ['t0' => microtime(true), 'key' => null, 'rl' => null, 'nolog' => false];
    @ini_set('display_errors', '0');
    api_headers();
    try { api_schema_ensure(); api_handle(); }
    catch (Throwable $e) { error_log('[api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()); api_err(500, 'server_error', __('Beklenmeyen bir sunucu hatası oluştu.')); }
}
function api_headers(): void
{
    header_remove('X-Powered-By');
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow'); header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'"); header('X-API-Version: ' . API_VERSION);
    if (request_is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// ================================================================ yanıt
/** İstek günlüğü (KİŞİSEL VERİ YOK: yol sorgu dizgisiz, kod, süre, anahtar, IP). Günlük yazılamasa da yanıt verilir. */
function api_log_write(int $code): void
{
    $x = $GLOBALS['YBS_API'] ?? null; if (!$x || !empty($x['nolog'])) return;
    try {
        $path = (string)preg_replace('~[^\x21-\x7e]~', '?', (string)preg_replace('~ybsf_[0-9a-f]{6,}~i', 'ybsf_***', substr(request_path_raw(), 0, 120)));       // anahtar yanlışlıkla yola konsa bile günlüğe girmez
        q('INSERT INTO api_log (key_id,method,path,code,ms,ip,created_at) VALUES (?,?,?,?,?,?,?)',
          [(int)($x['key']['id'] ?? 0), substr((string)($_SERVER['REQUEST_METHOD'] ?? ''), 0, 8), $path, $code, (int)round((microtime(true) - (float)$x['t0']) * 1000), mb_substr(client_ip(), 0, 45), time()]);
        if (random_int(1, 400) === 1) q('DELETE FROM api_log WHERE id<=(SELECT m FROM (SELECT MAX(id)-20000 AS m FROM api_log) x)');
    } catch (Throwable) { /* yut */ }
}
function api_rl_headers(): void
{
    $rl = $GLOBALS['YBS_API']['rl'] ?? null; if (!$rl) return;
    header('X-RateLimit-Limit: ' . $rl[0]); header('X-RateLimit-Remaining: ' . $rl[1]); header('X-RateLimit-Reset: ' . $rl[2]);
}
/** JSON yanıt ve çıkış. Gövde 1,4 KB'ı aşar ve istemci kabul ederse gzip. */
function api_respond(int $status, array $body, array $headers = []): never
{
    http_response_code($status);
    foreach ($headers as $h) header($h);
    api_rl_headers();
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if ($json === false) $json = '{"ok":false,"error":{"code":"server_error","message":"encoding"}}';
    api_log_write($status);
    if (strlen($json) > 1400 && function_exists('gzencode') && str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '')), 'gzip')) {
        $z = gzencode($json, 5); if ($z !== false) { header('Content-Encoding: gzip'); header('Vary: Accept-Encoding'); $json = $z; }
    }
    header('Content-Length: ' . strlen($json));
    echo $json; exit;
}
function api_err(int $status, string $code, string $message, array $extra = [], array $headers = []): never
{
    api_respond($status, ['ok' => false, 'error' => ['code' => $code, 'message' => $message] + $extra], $headers);
}
function api_ok(array $data, array $meta = []): never { api_respond(200, ['ok' => true, 'data' => $data] + $meta); }

// ================================================================ kimlik doğrulama
/** Authorization başlığından Bearer jetonu: [jeton|null, başlık var mı]. (Apache'de başlık geçmiyorsa public/.htaccess'teki E=HTTP_AUTHORIZATION satırı gerekir.) */
function api_bearer(): array
{
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($h === '' && function_exists('getallheaders')) foreach ((array)getallheaders() as $k => $v) if (strcasecmp((string)$k, 'Authorization') === 0) { $h = (string)$v; break; }
    $h = trim($h); if ($h === '') return [null, false];
    return [preg_match('#^Bearer[ \t]+([A-Za-z0-9._~+/=-]{16,200})$#i', $h, $m) ? $m[1] : null, true];
}
/** IP başına başarısız kimlik denemesi sayacı (rate_limits tablosu: k = «apif:<IP kovası>»). */
function api_fail_count(string $bucket, int $win): int { return (int)val('SELECT COUNT(*) FROM rate_limits WHERE k=? AND created_at>?', ['apif:' . $bucket, time() - $win]); }
function api_fail_add(string $bucket): void { q('INSERT INTO rate_limits (k,created_at) VALUES (?,?)', ['apif:' . $bucket, time()]); }
/** Kayan pencere hız sınırı: [izinli mi, kalan hak, sıfırlanmaya kalan sn]. */
function api_rate_hit(string $k, int $max, int $window): array
{
    $now = time(); $k = substr($k, 0, 118);
    $n = (int)val('SELECT COUNT(*) FROM rate_limits WHERE k=? AND created_at>?', [$k, $now - $window]);
    if ($n >= $max) { $first = (int)val('SELECT MIN(created_at) FROM rate_limits WHERE k=? AND created_at>?', [$k, $now - $window]); return [false, 0, max(1, $first + $window - $now)]; }
    q('INSERT INTO rate_limits (k,created_at) VALUES (?,?)', [$k, $now]);
    return [true, $max - $n - 1, $window];
}
/** HTTPS zorunluluğu (ayar api_require_https): yerel adresler (localhost / 127.0.0.1 / ::1) muaf. */
function api_https_ok(): bool
{
    if (api_cfg('api_require_https') !== '1' || request_is_https()) return true;
    $h = strtolower((string)parse_url('//' . (string)($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    return in_array($h, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
}
/** Anahtarı doğrular; her hatada doğru kodu verir. Başarılıysa anahtar satırını döner (son kullanım kaydedilir, hız sınırı uygulanır). */
function api_authenticate(): array
{
    if (!api_https_ok()) api_err(403, 'https_required', __('Güvenlik için API yalnızca HTTPS üzerinden kullanılabilir.'));
    foreach (['access_token', 'api_key', 'apikey', 'key', 'token', 'authorization'] as $q) if (isset($_GET[$q]))
        api_err(400, 'key_in_query', __('Anahtarı adres sorgusunda göndermeyin (günlüklere sızar); «Authorization: Bearer <anahtar>» başlığını kullanın.'));
    $ip = client_ip(); $bucket = ip_bucket($ip); $max = max(3, (int)api_cfg('api_fail_max')); $win = max(60, (int)api_cfg('api_fail_window'));
    if (api_fail_count($bucket, $win) >= $max) { $GLOBALS['YBS_API']['nolog'] = true; api_err(429, 'locked_out', __('Çok fazla başarısız kimlik doğrulama denemesi; bu adres geçici olarak kilitlendi.'), ['retry_after' => $win], ['Retry-After: ' . $win]); }
    $auth = ['WWW-Authenticate: Bearer realm="ybs-forum-api"'];
    [$tok, $has] = api_bearer();
    if ($tok === null) { api_fail_add($bucket); api_err(401, $has ? 'invalid_key' : 'missing_key', $has ? __('Geçersiz Authorization başlığı: «Authorization: Bearer <anahtar>» biçiminde olmalı.') : __('Kimlik doğrulama gerekli: «Authorization: Bearer <anahtar>» başlığını gönderin.'), [], $auth); }
    $k = api_key_find($tok);
    if ($k === null) { api_fail_add($bucket); api_err(401, 'invalid_key', __('Anahtar geçersiz.'), [], $auth); }
    $GLOBALS['YBS_API']['key'] = $k;
    if (($e = api_key_state_error($k)) !== null) { api_fail_add($bucket); api_err(401, $e, $e === 'revoked_key' ? __('Bu anahtar iptal edilmiş.') : __('Bu anahtarın süresi dolmuş.'), [], $auth); }
    if (!api_ip_allowed($ip, (string)$k['ip_izin'])) { api_fail_add($bucket); api_err(403, 'ip_not_allowed', __('Bu anahtar bu IP adresinden kullanılamaz.')); }
    $lim = max(1, (int)$k['dakika_limiti']); [$ok, $rem, $reset] = api_rate_hit('apik:' . (int)$k['id'], $lim, 60);
    $GLOBALS['YBS_API']['rl'] = [$lim, $rem, time() + $reset];
    if (!$ok) api_err(429, 'rate_limited', __('İstek sınırı aşıldı (dakikada {n} istek). Biraz bekleyip yeniden deneyin.', ['n' => $lim]), ['retry_after' => $reset], ['Retry-After: ' . $reset]);
    if ((int)$k['son_kullanim'] !== time() || (string)$k['son_ip'] !== $ip) q('UPDATE api_keys SET son_kullanim=?, son_ip=? WHERE id=?', [time(), mb_substr($ip, 0, 45), (int)$k['id']]);
    return $k;
}

// ================================================================ yönlendirme
function api_handle(): void
{
    $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'); $path = request_path_raw();
    if (api_cfg('api_enabled') !== '1') api_err(503, 'api_disabled', __('Entegrasyon API\'si kapalı. Yönetici Yönetim → Sistem → Entegrasyon (API) sayfasından etkinleştirebilir.'), [], ['Retry-After: 600']);       // VARSAYILAN KAPALI: yüzey, açıkça etkinleştirilene dek (ping dahil) yalnız 503 verir
    if (!preg_match('~^/api/v1(/.*)?$~', $path, $m)) api_err(404, 'not_found', __('Bilinmeyen API sürümü. Güncel sürüm: /api/v1/'));
    $sub = rtrim((string)($m[1] ?? ''), '/'); if ($sub === '') $sub = '/';
    if ($method === 'OPTIONS') { http_response_code(204); header('Allow: GET, POST, OPTIONS'); api_log_write(204); exit; }          // CORS başlığı YOK: tarayıcı ön kontrolü başarısız olur
    $k = api_authenticate(); $sc = api_key_scopes($k);
    $routes = [
        ['GET', '~^/ping$~', 'ping', ''], ['GET', '~^/members$~', 'members', 'members:read'], ['GET', '~^/members/(\d{1,10})$~', 'member', 'members:read'],
        ['GET', '~^/marketing/contacts$~', 'contacts', 'marketing:read'], ['GET', '~^/changes$~', 'changes', 'members:read'],
        ['GET', '~^/suppressions$~', 'suppressions_get', 'suppressions:read'], ['POST', '~^/suppressions$~', 'suppressions_post', 'suppressions:write'],
    ];
    $allow = [];
    foreach ($routes as [$rm, $re, $fn, $need]) {
        if (!preg_match($re, $sub, $mm)) continue;
        if ($rm !== $method) { $allow[$rm] = $rm; continue; }
        if ($need !== '' && !in_array($need, $sc, true)) api_err(403, 'insufficient_scope', __('Bu anahtarın «{scope}» kapsamı yok.', ['scope' => $need]), ['required_scope' => $need]);
        require_once __DIR__ . '/v1.php';
        $f = 'api_ep_' . $fn; $f($k, $sc, array_slice($mm, 1)); exit;
    }
    if ($allow) api_err(405, 'method_not_allowed', __('Bu adres için {m} yöntemi desteklenmiyor.', ['m' => $method]), ['allowed' => array_values($allow)], ['Allow: ' . implode(', ', $allow)]);
    api_err(404, 'not_found', __('Böyle bir uç nokta yok.'));
}

// ================================================================ istek parametreleri
/** Sorgu parametresi (dizi/boş → null). Dizi biçimli değer (?x[]=1) geçersizdir. */
function api_qs(string $k): ?string
{
    if (!array_key_exists($k, $_GET)) return null;
    if (!is_string($_GET[$k])) api_err(400, 'invalid_parameter', __('«{p}» parametresi düz bir değer olmalı.', ['p' => $k]), ['parameter' => $k]);
    $v = trim($_GET[$k]); return $v === '' ? null : $v;
}
function api_limit(int $def = 100, int $max = 500): int
{
    $v = api_qs('limit'); if ($v === null) return $def;
    if (!ctype_digit($v) || (int)$v < 1) api_err(400, 'invalid_parameter', __('«limit» 1 ile {max} arasında bir tam sayı olmalı.', ['max' => $max]), ['parameter' => 'limit']);
    return min((int)$v, $max);
}
function api_int_param(string $k, int $def = 0): int
{
    $v = api_qs($k); if ($v === null) return $def;
    if (!ctype_digit($v) || strlen($v) > 18) api_err(400, 'invalid_parameter', __('«{p}» negatif olmayan bir tam sayı olmalı.', ['p' => $k]), ['parameter' => $k]);
    return (int)$v;
}
function api_time_param(string $k): ?int
{
    $v = api_qs($k); if ($v === null) return null;
    $t = api_parse_time($v); if ($t === null) api_err(400, 'invalid_parameter', __('«{p}» ISO 8601 (2026-11-25T14:03:00Z) ya da unix saniyesi olmalı.', ['p' => $k]), ['parameter' => $k]);
    return $t;
}
/** İmleç (opak): base64url('c1:<yük>'). Geçersiz imleç → 400. */
function api_cursor_enc(string $payload): string { return rtrim(strtr(base64_encode('c1:' . $payload), '+/', '-_'), '='); }
function api_cursor_dec(?string $c): ?string
{
    if ($c === null) return null;
    $b = base64_decode(strtr($c, '-_', '+/'), true);
    if ($b === false || !str_starts_with($b, 'c1:') || strlen($b) > 300) api_err(400, 'invalid_parameter', __('«cursor» geçersiz; yanıttaki next_cursor değerini olduğu gibi kullanın.'), ['parameter' => 'cursor']);
    return substr($b, 3);
}
function api_cursor_id(?string $c): int
{
    $p = api_cursor_dec($c); if ($p === null) return 0;
    if (!ctype_digit($p) || strlen($p) > 18) api_err(400, 'invalid_parameter', __('«cursor» geçersiz; yanıttaki next_cursor değerini olduğu gibi kullanın.'), ['parameter' => 'cursor']);
    return (int)$p;
}
/** POST gövdesi: application/json, en çok 1 MB. */
function api_body_json(): array
{
    $ct = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''))[0]));
    if ($ct !== 'application/json') api_err(415, 'unsupported_media_type', __('İçerik türü «application/json» olmalı.'));
    $cap = 1048576; if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $cap) api_err(413, 'payload_too_large', __('Gövde en çok 1 MB olabilir.'));
    $raw = (string)file_get_contents('php://input', false, null, 0, $cap + 1);
    if (strlen($raw) > $cap) api_err(413, 'payload_too_large', __('Gövde en çok 1 MB olabilir.'));
    $j = json_decode($raw, true, 8);
    if (!is_array($j)) api_err(400, 'invalid_json', __('Gövde geçerli bir JSON nesnesi olmalı.'));
    return $j;
}
