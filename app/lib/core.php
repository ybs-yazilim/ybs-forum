<?php
declare(strict_types=1);
/**
 * YBS Forum — çekirdek: veritabanı, yönlendirme, oturum, CSRF, yardımcılar.
 * Sıfırdan yazılmıştır; üçüncü taraf çatı kullanmaz.
 */

// ---------------------------------------------------------------- yapılandırma / DB
function cfg(?string $k = null, $default = null) {
    static $c = null;
    if ($c === null) $c = require dirname(__DIR__, 2) . '/config.php';
    return $k === null ? $c : ($c[$k] ?? $default);
}

// saat dilimi sunucunun php.ini'sine bırakılmaz: config.php 'timezone' (yoksa Europe/Istanbul; veritabanı oturumu da +03:00)
date_default_timezone_set(is_file(dirname(__DIR__, 2) . '/config.php') ? (string)cfg('timezone', 'Europe/Istanbul') : 'Europe/Istanbul');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(cfg('dsn'), cfg('user'), cfg('pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone='+03:00'",
        ]);
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement
{
    $t0 = microtime(true);
    $s = db()->prepare($sql); $s->execute($p);
    $GLOBALS['YBS_Q'] = ($GLOBALS['YBS_Q'] ?? 0) + 1; $GLOBALS['YBS_QT'] = ($GLOBALS['YBS_QT'] ?? 0) + (microtime(true) - $t0);
    if (cfg('debug')) { $d = (microtime(true) - $t0) * 1000; if ($d > 40) $GLOBALS['YBS_SLOW'][] = round($d) . 'ms ' . substr(preg_replace('~\s+~', ' ', $sql), 0, 110); }
    return $s;
}
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function insert(string $table, array $row): int {
    $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($row)));
    $ph = implode(',', array_fill(0, count($row), '?'));
    q("INSERT INTO `$table` ($cols) VALUES ($ph)", array_values($row));
    return (int)db()->lastInsertId();
}
function setting(string $k, $default = '') {
    static $s = null;
    if ($s === null) { $s = []; foreach (all('SELECT k,v FROM settings') as $r) $s[$r['k']] = $r['v']; }
    if (isset($s[$k])) return $s[$k];
    if ($default !== '') return $default;
    static $defs = null; if ($defs === null) $defs = function_exists('settings_defaults') ? settings_defaults() : [];
    return $defs[$k] ?? '';
}

// ---------------------------------------------------------------- çıktı yardımcıları
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/**
 * Adres eki (slug) — canlı XenForo sitesinin kuralıyla BİREBİR (romanizeUrls açık): özel imler boşluk sayılıp tek tire olur, apostrof silinir,
 * alt çizgi korunur, Türkçe/Latin harfler romanize edilir (ö→oe, ü→ue, ş→s, ı→i, ç→c, ğ→g …), küçük harf. Boş kalabilir.
 * Canlı sitenin sitemap'indeki 2.228 konu adresinin 2.224'ü bu işlevle üretilen adresle aynıdır (tools/adres_test.php; kalan 1'i sansür kelimesi).
 */
function slugify(string $s): string {
    static $rom = null;
    if ($rom === null) $rom = [
        'ç'=>'c','Ç'=>'C','ğ'=>'g','Ğ'=>'G','ı'=>'i','İ'=>'I','ş'=>'s','Ş'=>'S','ö'=>'oe','Ö'=>'Oe','ü'=>'ue','Ü'=>'Ue','ä'=>'ae','Ä'=>'Ae','ß'=>'ss','æ'=>'ae','Æ'=>'Ae','œ'=>'oe','Œ'=>'Oe','ø'=>'o','Ø'=>'O',
        'à'=>'a','á'=>'a','â'=>'a','ã'=>'a','å'=>'a','À'=>'A','Á'=>'A','Â'=>'A','Ã'=>'A','Å'=>'A','è'=>'e','é'=>'e','ê'=>'e','ë'=>'e','È'=>'E','É'=>'E','Ê'=>'E','Ë'=>'E',
        'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i','Ì'=>'I','Í'=>'I','Î'=>'I','Ï'=>'I','ñ'=>'n','Ñ'=>'N','ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','Ò'=>'O','Ó'=>'O','Ô'=>'O','Õ'=>'O',
        'ù'=>'u','ú'=>'u','û'=>'u','Ù'=>'U','Ú'=>'U','Û'=>'U','ý'=>'y','ÿ'=>'y','Ý'=>'Y',
    ];
    $s = strtr($s, '`!"$%^&*()-+={}[]<>;:@#~,./?|' . "\r\n\t\\", str_repeat(' ', 30) . '    ');
    $s = strtr($s, ["'" => '', '’' => '', '‘' => '']);
    $s = preg_replace('/[^a-zA-Z0-9_ -]/', '', strtr($s, $rom));
    return strtolower(preg_replace('/[ ]+/', '-', trim((string)$s)));
}
/** dd/MM/yyyy (kullanıcı kuralı: eğik çizgili tarih) */
function fdate(int $t): string { return $t ? date(lang_meta()['date'], $t) : '-'; }                 // biçimler dil paketinden (app/lib/i18n.php); varsayılan dd/MM/yyyy
function fdatetime(int $t): string { return $t ? date(lang_meta()['datetime'], $t) : '-'; }
function ago(int $t): string {
    if (!$t) return '-';
    $d = time() - $t; $tf = lang_meta()['time'];
    if ($d < 60) return __('Az önce');
    if ($d < 3600) return __('{n} dk önce', ['n' => intdiv($d, 60)]);
    if (date('Y-m-d', $t) === date('Y-m-d')) return __('Bugün, {t}', ['t' => date($tf, $t)]);
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return __('Dün, {t}', ['t' => date($tf, $t)]);
    return fdate($t);
}
function num(int $n): string { return lang_num($n); }

// URL üreticileri: canlı XenForo sitesindeki ("rota filtreli") adres yapısıyla BİREBİR → Google'da indeksli adresler değişmez.
// Dışarıda görünen önekler Ayarlar → Adres yapısı'ndan değişir (varsayılan: konu / forum / kategori / uyeler; XenForo'dan taşınan siteler kendi eski önekleriyle ayarlanır); kodun içindeki (iç) yollar
// sabit kalır: /threads/ /forums/ /members/ — gelen istek request_path() içinde iç yola çevrilir (route_in).
function url_prefixes(): array
{
    static $m = null;
    if ($m === null) {
        $m = ['threads' => 'konu', 'forums' => 'forum', 'categories' => 'kategori', 'members' => 'uyeler'];
        foreach (['threads' => 'url_thread', 'forums' => 'url_forum', 'categories' => 'url_category', 'members' => 'url_member'] as $int => $key) {
            $v = trim((string)setting($key), '/');
            if (preg_match('~^[a-z0-9][a-z0-9-]{1,29}$~', $v)) $m[$int] = $v;
        }
    }
    return $m;
}
function url_node(array $n, int $page = 1): string {
    $pre = url_prefixes()[($n['type'] ?? '') === 'category' ? 'categories' : 'forums'];
    $nm = (string)($n['node_name'] ?? '');               // XenForo: adı (node_name) verilmiş forum numarasız açılır (/iso-kategori/ISO-3834-Kaynakli-Imalat-Yeterlilik/)
    $seg = $nm !== '' ? $nm : (($n['slug'] ?: slugify((string)$n['title'])) . '.' . $n['id']);
    return '/' . $pre . '/' . $seg . '/' . ($page > 1 ? "page-$page" : '');
}
function url_thread(array $t, int $page = 1): string {
    $title = (string)$t['title'];
    if (function_exists('filter_bad_words')) $title = filter_bad_words($title);       // XenForo gibi: sansürlenen sözcük adrese de sansürlü girer
    return '/' . url_prefixes()['threads'] . '/' . slugify($title) . '.' . $t['id'] . '/' . ($page > 1 ? "page-$page" : '');
}
function url_user(array $u): string { return '/' . url_prefixes()['members'] . '/' . slugify((string)$u['username']) . '.' . $u['id'] . '/'; }
function url_post(int $id): string { return "/posts/$id/"; }
function avatar_url(int $uid, int $ver, string $size = 'm'): string { return $ver ? "/avatar/$uid/$size.jpg?v=$ver" : ''; }

// ---------------------------------------------------------------- oturum / kimlik
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('ybsf');
    // Oturum dosyaları PAYLAŞIMLI /tmp yerine forumun kendi (web'e kapalı) klasöründe tutulur: aynı sunucudaki başka
    // uygulamaların çöp toplayıcısı (varsayılan 24 dk) oturumları silip üyeleri çıkış yaptırmasın; başkaları da okuyamasın.
    $dir = cfg('storage') . '/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) { session_save_path($dir); ini_set('session.gc_probability', '0'); if (random_int(1, 800) === 1) session_reap(); }   // PHP'nin tek tip çöp toplayıcısı yerine session_reap()
    $remember = !empty($_COOKIE['ybsf_r']);          // "beni hatırla": 30 gün, her istekte yenilenir
    session_set_cookie_params(['lifetime' => $remember ? 30 * 86400 : 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || str_contains((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"'))]);
    session_start();
}
/**
 * Süresi dolan oturum dosyalarını siler: girişsiz (ziyaretçi) oturumlar 2 saat, girişli oturumlar 32 gün sonra.
 * Çerez tutmayan botlar her istekte yeni oturum açtırır; temizlenmezse klasördeki dosya sayısı şişer.
 * start_session() içinde rastgele (≈1/800 istek, en çok $maxFiles dosya) ve cron'da (tools/bakim.php) çalışır. Döner: silinen sayısı.
 */
function session_reap(int $maxFiles = 4000): int
{
    $dir = cfg('storage') . '/sessions'; if (!is_dir($dir)) return 0;
    $now = time(); $n = 0; $i = 0;
    foreach (@scandir($dir) ?: [] as $f) {
        if (!str_starts_with($f, 'sess_')) continue;
        if (++$i > $maxFiles) break;
        $p = $dir . '/' . $f; $mt = (int)@filemtime($p);
        if ($mt === 0 || $now - $mt < 7200) continue;
        if ($now - $mt > 32 * 86400) { if (@unlink($p)) $n++; continue; }
        $c = @file_get_contents($p);
        if ($c !== false && !preg_match('~(?:^|;)uid\|i:\d+;~', $c) && @unlink($p)) $n++;
    }
    return $n;
}
function me(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = one('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]);
            if ($u && ($u['state'] !== 'valid' || ($u['is_banned'] && user_is_banned($u)))) { $u = null; unset($_SESSION['uid']); }   // onay bekleyen/reddedilen/devre dışı/yasaklı üye oturum açık tutamaz
            // oturum iptali: parola değişince/sıfırlanınca/hesap devralınınca üyenin sayacı artar; eski sayaçlı oturumlar (çalınmış çerez dahil) düşer
            elseif ($u && (int)($_SESSION['ep'] ?? 0) !== (int)($u['session_epoch'] ?? 0)) { $u = null; unset($_SESSION['uid'], $_SESSION['ep']); }
            elseif ($u && time() - (int)$u['last_seen'] > 120) q('UPDATE users SET last_seen=? WHERE id=?', [time(), $u['id']]);
        }
    }
    return $u;
}
/** Üye yasaklı mı? Süresi dolmuş geçici yasağı kaldırır (false döner). */
function user_is_banned(array $u): bool
{
    if (empty($u['is_banned'])) return false;
    $b = one('SELECT ends_at FROM bans WHERE user_id=?', [$u['id']]);
    if ($b && (int)$b['ends_at'] > 0 && (int)$b['ends_at'] < time()) { q('UPDATE users SET is_banned=0 WHERE id=?', [$u['id']]); q('DELETE FROM bans WHERE user_id=?', [$u['id']]); return false; }
    return true;
}
function is_admin(): bool { $u = me(); return $u && $u['is_admin']; }
function is_mod(): bool { $u = me(); return $u && ($u['is_admin'] || $u['is_mod']); }
function require_login(): array {
    $u = me();
    if (!$u) { flash(__('Bu işlem için giriş yapmalısınız.'), 'err'); redirect('/giris/?git=' . urlencode($_SERVER['REQUEST_URI'] ?? '/')); }
    return $u;
}
function require_mod(): array { $u = require_login(); if (!is_mod()) forbid(); return $u; }
function require_admin(): array { $u = require_login(); if (!is_admin()) forbid(); return $u; }
function forbid(): void { http_response_code(403); render('error', ['code' => 403, 'msg' => __('Bu sayfaya erişim izniniz yok.')]); exit; }
function not_found(?string $msg = null): void { http_response_code(404); render('error', ['code' => 404, 'msg' => $msg ?? __('Aradığınız sayfa bulunamadı.')]); exit; }

// parola: bcrypt ($2y/$2a) veya eski phpass ($P$)
function password_check(string $plain, string $hash): bool {
    if ($hash === '' || strlen($plain) > 1024) return false;      // aşırı uzun parola işlemciyi tüketmesin (bcrypt zaten ilk 72 baytı okur; phpass tüm parolayı binlerce kez karar)
    if (str_starts_with($hash, '$P$') || str_starts_with($hash, '$H$')) return phpass_check($plain, $hash);
    return password_verify($plain, $hash);
}
function phpass_check(string $password, string $stored): bool {
    $itoa = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $count_log2 = strpos($itoa, $stored[3]);
    if ($count_log2 < 7 || $count_log2 > 16) return false;       // gerçek phpass maliyetleri 8–14; daha yüksek değer işlemciyi tüketme girişimidir
    $count = 1 << $count_log2;
    $salt = substr($stored, 4, 8);
    if (strlen($salt) !== 8) return false;
    $hash = md5($salt . $password, true);
    do { $hash = md5($hash . $password, true); } while (--$count);
    $out = substr($stored, 0, 12);
    $enc = '';
    $i = 0; $cnt = 16;
    do {
        $value = ord($hash[$i++]);
        $enc .= $itoa[$value & 0x3f];
        if ($i < $cnt) $value |= ord($hash[$i]) << 8;
        $enc .= $itoa[($value >> 6) & 0x3f];
        if ($i++ >= $cnt) break;
        if ($i < $cnt) $value |= ord($hash[$i]) << 16;
        $enc .= $itoa[($value >> 12) & 0x3f];
        if ($i++ >= $cnt) break;
        $enc .= $itoa[($value >> 18) & 0x3f];
    } while ($i < $cnt);
    return hash_equals($stored, $out . $enc);
}

// ---------------------------------------------------------------- CSRF / flash / istek
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(20));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_t" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $t = $_POST['_t'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t) || (function_exists('same_origin_request') && !same_origin_request())) {     // belirteç sızsa bile başka siteden gelen POST reddedilir
        if (function_exists('is_overlay') && is_overlay()) json_out(['ok' => false, 'reload' => true], 400);   // açılır pencere: sayfa yenilensin
        http_response_code(400);
        render('error', ['code' => 400, 'msg' => __('Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.')]);
        exit;
    }
}
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function redirect(string $to, int $code = 302): void
{
    if (preg_match('~^(?://|/\\\\|\\\\)~', $to) || preg_match('~[\x00-\x1f]~', $to)) $to = '/';     // «//site» ve «\site» ile başlayan adresler tarayıcıda başka siteye gider; başlık enjeksiyonu da engellenir
    header('Location: ' . $to, true, $code); exit;
}
function post(string $k, string $d = ''): string { $v = $_POST[$k] ?? $d; return is_string($v) ? trim($v) : $d; }
function get(string $k, string $d = ''): string { $v = $_GET[$k] ?? $d; return is_string($v) ? trim($v) : $d; }
function mod_log(string $action, string $type = '', int $id = 0, string $detail = ''): void {
    $u = me();
    q('INSERT INTO mod_log (user_id,action,content_type,content_id,detail,ip,created_at) VALUES (?,?,?,?,?,?,?)',
      [$u['id'] ?? 0, $action, $type, $id, mb_substr($detail, 0, 500), client_ip(), time()]);
}

// ---------------------------------------------------------------- sayfalama
function paginate(int $total, int $per, int $page): array {
    $pages = max(1, (int)ceil($total / $per));
    $page = max(1, min($page, $pages));
    return ['total' => $total, 'per' => $per, 'page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $per];
}
function pager(array $pg, callable $urlFor): string {
    if ($pg['pages'] <= 1) return '';
    $p = $pg['page']; $n = $pg['pages']; $out = '<nav class="pager" aria-label="' . __e('Sayfalar') . '">';
    $show = array_unique(array_filter([1, 2, $p - 1, $p, $p + 1, $n - 1, $n], fn($x) => $x >= 1 && $x <= $n));
    sort($show); $prev = 0;
    if ($p > 1) $out .= '<a class="pg" href="' . e($urlFor($p - 1)) . '" rel="prev">‹</a>';
    foreach ($show as $i) {
        if ($prev && $i > $prev + 1) $out .= '<span class="pg gap">…</span>';
        $out .= $i === $p ? "<span class=\"pg cur\">$i</span>" : '<a class="pg" href="' . e($urlFor($i)) . "\">$i</a>";
        $prev = $i;
    }
    if ($p < $n) $out .= '<a class="pg" href="' . e($urlFor($p + 1)) . '" rel="next">›</a>';
    return $out . '</nav>';
}

// ---------------------------------------------------------------- görünüm
function render(string $view, array $vars = [], bool $layout = true): void {
    extract($vars, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . "/views/$view.php";
    $content = ob_get_clean();
    if (!$layout) { echo $content; return; }
    $title = $title ?? setting('board_title', 'Forum');
    require dirname(__DIR__) . '/views/layout.php';
}

// ---------------------------------------------------------------- yönlendirici
function route(string $method, string $pattern, callable $handler): void {
    global $ROUTES; $ROUTES[] = [$method, $pattern, $handler];
}
/** İstek yolu (çözülmüş). Kapılar (gate.php) ve yönlendirici AYNI dizgeyi kullanır; yoksa /%79onetim/ gibi adresler kapıyı atlayıp rotaya ulaşırdı. */
/** Tarayıcının gönderdiği (çözülmüş) yol — dışarıda görünen önekli hâliyle (/konu/…). */
function request_path_raw(): string
{
    static $p = null;
    if ($p === null) $p = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    return $p;
}
/** Yönlendirici ve kapı (gate) için İÇ yol: /konu/… → /threads/…, /iso-kategori/ ve /categories/ → /forums/…, /uyeler/ad.ID/ → /members/ad.ID/ (liste /uyeler/ aynen kalır). */
function request_path(): string
{
    static $p = null;
    if ($p === null) $p = route_in(request_path_raw());
    return $p;
}
function route_in(string $p): string
{
    static $map = null, $mem = null;
    if ($map === null) {
        $pf = url_prefixes(); $leg = json_decode((string)setting('url_legacy'), true); $leg = is_array($leg) ? $leg : [];     // adres öneki değiştirilince eskileri 301 ile yeni adrese gider
        $map = []; $mem = [];
        foreach (['threads' => 'threads', 'forums' => 'forums', 'categories' => 'forums'] as $k => $int)
            foreach (array_merge([$pf[$k]], (array)($leg[$k] ?? [])) as $name) if (is_string($name) && $name !== '') $map[$name] = $int;
        foreach (array_merge([$pf['members']], (array)($leg['members'] ?? [])) as $name) if (is_string($name) && $name !== '') $mem[$name] = true;
    }
    if (!preg_match('~^/([^/]+)(/.*)?$~u', $p, $m)) return $p;
    if (isset($map[$m[1]])) return '/' . $map[$m[1]] . ($m[2] ?? '/');
    if (isset($mem[$m[1]]) && isset($m[2]) && $m[2] !== '/') return '/members' . $m[2];
    return $p;
}
/** Eski XenForo / varsayılan adres biçimlerini yeni adrese gönderir (301). Eşleşme yoksa null. */
function legacy_redirect(string $p): ?string
{
    static $exact = [
        '/index.php' => '/', '/categories' => '/', '/whats-new' => '/yeni-mesajlar/', '/yeni-mesajlar/konular' => '/yeni-mesajlar/', '/login' => '/giris/', '/register' => '/kayit/', '/lost-password' => '/parola-sifirla/',
        '/members' => '/uyeler/', '/search' => '/ara/', '/arama' => '/ara/', '/misc/contact' => '/bize-ulasin/', '/iletisim' => '/bize-ulasin/',
        '/gelen-kutusu' => '/mesajlar/', '/conversations' => '/mesajlar/', '/izlediginiz-konular' => '/izlenenler/', '/izlediginiz-kategoriler' => '/izlenenler/', '/watched/threads' => '/izlenenler/', '/watched/forums' => '/izlenenler/',
        '/yardım' => '/yardim/', '/help' => '/yardim/', '/help/terms' => '/yardim/kullanim-kosullari/', '/yardım/terms' => '/yardim/kullanim-kosullari/',                              // i18n-ok (adres yolları)
        '/yardım/privacy-policy' => '/yardim/gizlilik-politikasi/', '/help/privacy-policy' => '/yardim/gizlilik-politikasi/', '/yardım/cookies' => '/yardim/cerez-politikasi/', '/help/cookies' => '/yardim/cerez-politikasi/',   // i18n-ok
        '/yardım/smilies' => '/yardim/ifadeler/', '/help/smilies' => '/yardim/ifadeler/', '/yardım/bb-codes' => '/yardim/bbcode-yardimi/', '/help/bb-codes' => '/yardim/bbcode-yardimi/',   // i18n-ok
        '/yardım/trophies' => '/yardim/oduller/', '/help/trophies' => '/yardim/oduller/', '/account' => '/hesap/', '/hesap/begenileri' => '/hesap/', '/hesap/aktiviteler' => '/son-etkinlik/', '/profil-detaylari' => '/hesap/', '/account/preferences' => '/hesap/',   // i18n-ok
    ];
    $q = ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';
    $t = rtrim($p, '/'); $t = $t === '' ? '/' : $t;
    if (preg_match('~^/goto/post/?$~', $t) && ctype_digit((string)($_GET['id'] ?? ''))) return '/posts/' . (int)$_GET['id'] . '/';       // XenForo e-posta/bildirim bağlantıları
    if (preg_match('~^/posts/(\d+)$~', $t, $m)) return null;
    if (isset($exact[$t])) return $exact[$t] . (in_array($t, ['/arama', '/search', '/gelen-kutusu', '/conversations'], true) ? $q : '');
    if (preg_match('~^/(?:gelen-kutusu|conversations)/(?:[^/]*\.)?(\d+)(?:/.*)?$~u', $t, $m)) return '/mesajlar/' . (int)$m[1] . '/';
    if (preg_match('~^/(?:arama|search)/.*$~u', $t)) return '/ara/' . $q;
    return null;
}
function dispatch(): void {
    global $ROUTES;
    $method = $_SERVER['REQUEST_METHOD'];
    $path = request_path();
    foreach ($ROUTES as [$m, $pat, $h]) {
        if ($m !== $method) continue;
        if (preg_match('~^' . $pat . '$~u', $path, $mm)) {
            $args = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
            $h(...array_values($args));
            return;
        }
    }
    // eski adres tablosu (yönetimden/içe aktarmadan), sonra eski XenForo adres biçimleri
    $r = one('SELECT new_path FROM redirects WHERE old_path=?', [request_path_raw()]);
    if ($r) redirect($r['new_path'], 301);
    if ($method === 'GET' && ($to = legacy_redirect(request_path_raw()))) redirect($to, 301);
    if ($method === 'GET' && !str_ends_with($path, '/')) {         // /konu/ad.123 → /konu/ad.123/ (eski adresler eğik çizgisiz de gelir)
        foreach ($ROUTES as [$m, $pat]) if ($m === 'GET' && preg_match('~^' . $pat . '$~u', $path . '/')) redirect(rtrim(request_path_raw(), '/') . '/' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), 301);
    }
    not_found();
}

// ================================================================ v2: hız sınırı, alan işaretçileri, sayfa önbelleği
/** true = izinli; false = sınır aşıldı. Pencere içindeki istek sayısını DB'den sayar. */
function rate_limit(string $key, int $max, int $windowSec): bool
{
    $k = substr($key, 0, 118);
    $n = (int)val('SELECT COUNT(*) FROM rate_limits WHERE k=? AND created_at>?', [$k, time() - $windowSec]);
    if ($n >= $max) return false;
    q('INSERT INTO rate_limits (k,created_at) VALUES (?,?)', [$k, time()]);
    if (random_int(1, 200) === 1) q('DELETE FROM rate_limits WHERE created_at<?', [time() - 86400]);
    return true;
}
function too_many(?string $msg = null): void
{
    http_response_code(429); header('Retry-After: 60'); render('error', ['code' => 429, 'msg' => $msg ?? __('Çok fazla istek gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.')]); exit;
}

/**
 * Eklenti alanı işaretçisi: sayfa önbelleğe alınsa bile alan içeriği (reklam vb.) HER İSTEKTE taze üretilir.
 * Kullanım (görünümde): <?= slot_mark('ad_slot', 'thread_top', ['node'=>5]) ?>
 */
function slot_mark(string $name, ...$args): string
{
    if (!has_hook($name)) return '';
    return '<!--ybs:' . $name . ':' . base64_encode(json_encode($args, JSON_UNESCAPED_UNICODE)) . '-->';
}
function expand_slots(string $html): string
{
    if (!str_contains($html, '<!--ybs:')) return $html;
    return preg_replace_callback('~<!--ybs:([a-z_]+):([A-Za-z0-9+/=]*)-->~', function ($m) {
        $args = json_decode((string)base64_decode($m[2]), true) ?: [];
        return slot($m[1], ...$args);
    }, $html);
}

// ---- tam sayfa önbelleği (yalnızca giriş yapmamış ziyaretçi, GET, güvenli yollar)
function page_cache_dir(): string { $d = cfg('storage') . '/cache'; if (!is_dir($d)) @mkdir($d, 0775, true); return $d; }
function page_cache_ver(): int { return (int)@filemtime(page_cache_dir() . '/.ver'); }
function page_cache_bump(): void { @touch(page_cache_dir() . '/.ver'); }
function page_cacheable(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || isset($_COOKIE['ybsf']) || cfg('debug_nocache') || setting('page_cache', '1') !== '1' || setting('maintenance_mode') === '1' || !can('view_forums')) return false;
    $p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
    // her farklı sorgu dizgisi ayrı önbellek dosyası üretmesin (disk doldurma saldırısı): yalnız ?sayfa=N ve ?tur=tum, KANONİK sırayla/tekrarsız
    $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
    if ($qs !== '') {
        parse_str($qs, $qq);
        foreach ($qq as $k => $v) if (!is_string($v) || !(($k === 'sayfa' && ctype_digit($v) && strlen($v) <= 4) || ($k === 'tur' && $v === 'tum'))) return false;
        if ($qs !== http_build_query($qq)) return false;
    }
    return $p === '/' || (bool)preg_match('~^/(forums|threads)/~', $p) || $p === '/son-mesajlar/';
}
function page_cache_file(): string { return page_cache_dir() . '/' . md5($_SERVER['REQUEST_URI'] . '|' . lang_code()) . '.html'; }       // ziyaretçi önbelleği DİL BAZLIDIR

/** Veritabanını hafif tutan düzenli temizlik. Döner: [hız sınırı, bildirim, e-posta, okundu izi] silinen kayıt sayıları. */
function db_cleanup(): array
{
    $a = q('DELETE FROM rate_limits WHERE created_at<?', [time() - 86400])->rowCount();
    $ret = (int)setting('alerts_retention_days', '60'); $b = $ret > 0 ? q('DELETE FROM alerts WHERE read_at>0 AND read_at<?', [time() - $ret * 86400])->rowCount() : 0;
    $c = q('DELETE FROM mail_queue WHERE sent_at>0 AND sent_at<?', [time() - 35 * 86400])->rowCount();       // 35 gün: imzasız geri dönen posta kuralı «son 30 günde gönderilen adres» kaydına bakar (gövdeler 3 gün sonra boşaltılır: mail_housekeeping)
    $d = q('DELETE FROM thread_read WHERE read_at<?', [time() - (UNREAD_DAYS + 2) * 86400])->rowCount();
    q('DELETE FROM login_attempts WHERE created_at<?', [time() - 86400]);
    return [$a, $b, $c, $d];
}

// ================================================================ v4: ünvan merdiveni, grup etiketleri, okundu mantığı
/** Üyenin görünen ünvanı: özel ünvan, yoksa ünvan merdiveninden (ödül puanı ya da mesaj sayısı). */
function user_title_for(array $u): string
{
    if (trim((string)($u['title'] ?? '')) !== '') return $u['title'];
    static $ladder = null;
    if ($ladder === null) { try { $ladder = all('SELECT min_points,title FROM user_titles ORDER BY min_points DESC'); } catch (Throwable) { $ladder = []; } }
    $field = setting('user_title_field', 'trophy_points') === 'message_count' ? 'message_count' : 'trophy_points';
    $pts = (int)($u[$field] ?? 0);
    foreach ($ladder as $r) if ($pts >= (int)$r['min_points']) return __((string)$r['title']);            // tohum (varsayılan) ünvanlar çevrilir; özel adlar olduğu gibi kalır
    return '';
}
/** Mesajın yanındaki renkli etiketler: personel etiketi + gruplardaki etiketler. [[metin, stil], …] */
function user_banners(array $u, array $groups): array
{
    $out = [];
    if (!empty($u['is_admin'])) $out[] = [__('Yönetici'), 'staff'];
    elseif (!empty($u['is_mod'])) $out[] = [__('Moderatör'), 'staff'];
    $ids = array_merge([(int)$u['group_id']], array_filter(array_map('intval', explode(',', (string)($u['secondary_groups'] ?? '')))));
    foreach (array_unique($ids) as $gid) {
        $g = $groups[$gid] ?? null;
        if ($g && trim((string)$g['banner_text']) !== '' && $gid !== 1 && !($gid === 2 && count($ids) > 1)) $out[] = [__((string)$g['banner_text']), $g['banner_style'] ?: 'accent'];
    }
    return $out;
}
const UNREAD_DAYS = 30;
/** SQL: konunun okunmamış olma koşulu. $t=threads takma adı; tr=thread_read, nr=node_read birleştirmeleri gerekir. */
function unread_sql(string $t = 't', string $sfx = ''): string { return "($t.last_post_at > GREATEST(COALESCE(tr.read_at,0), COALESCE(nr.read_at,0), :marker$sfx) AND $t.last_post_at > :cutoff$sfx)"; }
/** $sfx: aynı sorguda koşul ikinci kez kullanılırsa parametre adı çakışmasın diye ek (ör. '2'). */
function unread_params(string $sfx = ''): array
{
    $u = me(); $cut = time() - UNREAD_DAYS * 86400;
    $p = [':marker' . $sfx => $u ? (int)$u['read_marker'] : $cut, ':cutoff' . $sfx => $cut];
    if ($sfx === '') { $p[':uid'] = $u ? (int)$u['id'] : 0; $p[':uid2'] = $u ? (int)$u['id'] : 0; }
    return $p;
}
function unread_joins(string $t = 't'): string
{
    return "LEFT JOIN thread_read tr ON tr.thread_id=$t.id AND tr.user_id=:uid LEFT JOIN node_read nr ON nr.node_id=$t.node_id AND nr.user_id=:uid2";
}
/** Her forum düğümü için okunmamış konu sayısı: [node_id => adet] */
function unread_by_node(): array
{
    static $m = null; if ($m !== null) return $m;
    $m = [];
    foreach (all('SELECT t.node_id, COUNT(*) c FROM threads t ' . unread_joins() . " WHERE t.state='visible' AND " . unread_sql() . ' GROUP BY t.node_id', unread_params()) as $r) $m[(int)$r['node_id']] = (int)$r['c'];
    return $m;
}
/** Bir düğüm ve alt düğümleri okunmamış içeriyor mu? */
function node_has_unread(array $node): bool
{
    $un = unread_by_node();
    if (!empty($un[(int)$node['id']])) return true;
    foreach ($node['kids'] ?? [] as $k) if (node_has_unread($k)) return true;
    return false;
}

require_once __DIR__ . '/i18n.php';        // çok dilli arayüz: __() __e() __n() __h() N_() · dil seçimi · sözlük (Türkçe kaynak dil)
require_once __DIR__ . '/suppress.php';    // e-posta engel listesi (bültenden çıkan tekrar girmez): mail_suppress_add / mail_marketing_ok …
require_once __DIR__ . '/theme.php';       // temalar: hazır 3 tema + yönetimde düzenlenen palet + /tema.css + tema seçici (Yönetim → Görünüm → Temalar)
