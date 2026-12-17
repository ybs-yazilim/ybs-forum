<?php
declare(strict_types=1);
/**
 * Giriş kapısı: her istekte en başta çalışır. Yasaklı IP, yönetim paneli IP kısıtı, HTTPS zorlaması ve bakım modu.
 * Ayarların hepsi yönetim panelinden değiştirilir (Ayarlar → Güvenlik / Genel).
 */

/** IP, listedeki satırlardan biriyle eşleşiyor mu? Tam adres, 192.168.* biçimi ve CIDR (10.0.0.0/8) desteklenir; # ile başlayan satır yorumdur. */
function ip_in_list(string $ip, string $list): bool
{
    $nip = ($b = @inet_pton($ip)) !== false ? (string)inet_ntop($b) : $ip;          // IPv6 yazımı (2001:db8::1 / 2001:0db8:0:0:0:0:0:1) farklı olsa da eşleşsin
    foreach (preg_split('~\R~', $list) ?: [] as $line) {
        $p = trim($line); if ($p === '' || $p[0] === '#') continue;
        if ($p === $ip || $p === $nip) return true;
        if (!str_contains($p, '/') && !str_contains($p, '*') && ($pb = @inet_pton($p)) !== false && (string)inet_ntop($pb) === $nip) return true;
        if (str_contains($p, '*') && fnmatch($p, $ip)) return true;
        if (str_contains($p, '/')) {
            [$net, $bits] = explode('/', $p, 2); $a = @inet_pton($ip); $b = @inet_pton($net); $bits = (int)$bits;
            if ($a === false || $b === false || strlen($a) !== strlen($b) || $bits < 0 || $bits > strlen($a) * 8) continue;
            $full = intdiv($bits, 8); $rest = $bits % 8;
            if ($full && substr($a, 0, $full) !== substr($b, 0, $full)) continue;
            if ($rest) { $mask = (0xFF << (8 - $rest)) & 0xFF; if ((ord($a[$full]) & $mask) !== (ord($b[$full]) & $mask)) continue; }
            return true;
        }
    }
    return false;
}

/** Cloudflare'in yayımladığı adres aralıkları (yalnızca bunlardan gelen isteklerde CF-Connecting-IP'ye güvenilir). */
function cloudflare_ranges(): string
{
    return "173.245.48.0/20\n103.21.244.0/22\n103.22.200.0/22\n103.31.4.0/22\n141.101.64.0/18\n108.162.192.0/18\n190.93.240.0/20\n188.114.96.0/20\n197.234.240.0/22\n198.41.128.0/17\n162.158.0.0/15\n104.16.0.0/13\n104.24.0.0/14\n172.64.0.0/13\n131.0.72.0/22\n"
         . "2400:cb00::/32\n2606:4700::/32\n2803:f800::/32\n2405:b500::/32\n2405:8100::/32\n2a06:98c0::/29\n2c0f:f248::/32";
}
/**
 * Gerçek ziyaretçi adresi. Cloudflare/ters vekil arkasında REMOTE_ADDR vekilin adresidir; yalnızca GÜVENİLİR vekilden gelen
 * isteklerde CF-Connecting-IP / X-Forwarded-For okunur (başkası başlık uydurarak IP taklit edemez).
 * config.php: 'trusted_proxies' => ['127.0.0.1', '10.0.0.0/8'] (Cloudflare her zaman güvenilirdir).
 */
function client_ip(): string
{
    static $ip = null; if ($ip !== null) return $ip;
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? ''); $ip = $remote;
    if ($remote === '') return $ip;
    $trusted = implode("\n", (array)cfg('trusted_proxies', []));
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && ip_in_list($remote, cloudflare_ranges() . "\n" . $trusted)) {
        $c = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']); if (filter_var($c, FILTER_VALIDATE_IP)) return $ip = $c;
    }
    if ($trusted !== '' && !empty($_SERVER['HTTP_X_FORWARDED_FOR']) && ip_in_list($remote, $trusted)) {
        foreach (array_reverse(array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']))) as $c)
            if (filter_var($c, FILTER_VALIDATE_IP) && !ip_in_list($c, $trusted)) return $ip = $c;
    }
    return $ip;
}
/**
 * Hız sınırı / kilit sayaçları için adres anahtarı: IPv6'da ilk 64 bit (saldırgan kendi /64 bloğundaki sayısız adresi döndürerek
 * sayaçları aşamasın), IPv4'te adresin kendisi (IPv4-eşlemeli IPv6 adresi IPv4'e çevrilir). Örn. 2001:db8:1:2::/64
 */
function ip_bucket(string $ip): string
{
    $b = @inet_pton($ip); if ($b === false) return mb_substr($ip, 0, 45);
    if (strlen($b) === 4) return $ip;
    if (strncmp($b, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12) === 0) return (string)inet_ntop(substr($b, 12));
    return inet_ntop(substr($b, 0, 8) . str_repeat("\0", 8)) . '/64';
}
function ip_key(): string { return ip_bucket(client_ip()); }
function request_is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || str_contains((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"');
}

function gate_page(int $code, string $title, string $msg, int $retry = 0): void
{
    http_response_code($code); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    if ($retry) header('Retry-After: ' . $retry);
    echo '<!doctype html><html lang="' . e(lang_meta()['html']) . '"' . (lang_dir() === 'rtl' ? ' dir="rtl"' : '') . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>'
       . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#eef3f8;font-family:Poppins,Segoe UI,Arial,sans-serif;color:#1b2733}.b{max-width:520px;margin:20px;background:#fff;border-radius:14px;padding:34px 30px;text-align:center;box-shadow:0 8px 30px rgba(16,34,53,.12)}h1{font-size:22px;margin:.2em 0 .5em}p{color:#51606e;line-height:1.6;margin:0}.i{font-size:46px}a{color:#0b79a0}</style></head><body><div class="b"><div class="i">'
       . ($code === 503 ? '🛠' : '⛔') . '</div><h1>' . e($title) . '</h1><p>' . nl2br(e($msg)) . '</p></div></body></html>';
    exit;
}

/** Oturumdan bağımsız denetimler: yasaklı IP, yönetim IP kısıtı, HTTPS, (oturumsuz ziyaretçiye) bakım. */
/** Host başlığı geçerli bir ana makine adı mı? (alan adı/IP[:port]; CR/LF, boşluk, eğik çizgi, @ vb. içeren uydurma değerler reddedilir — Host başlığı enjeksiyonu / önbellek zehirleme) */
function host_is_valid(string $h): bool
{
    return $h !== '' && strlen($h) <= 255 && (bool)preg_match('~^(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])?)*|\[[0-9A-Fa-f:.]+\])(?::\d{1,5})?$~', $h);
}
/** HTTP→HTTPS yönlendirme adresi: ana makine adı Forum adresi (board_url) ayarından alınır; yoksa doğrulanmış Host başlığı. Host başlığı ham olarak yönlendirmeye ASLA konmaz. */
function https_redirect_url(): string
{
    $bh = (string)parse_url(site_url(), PHP_URL_HOST); $bp = parse_url(site_url(), PHP_URL_PORT);
    $host = $bh !== '' ? $bh . ($bp && $bp !== 443 ? ':' . $bp : '') : (host_is_valid((string)($_SERVER['HTTP_HOST'] ?? '')) ? (string)$_SERVER['HTTP_HOST'] : 'localhost');
    return 'https://' . $host . safe_path((string)($_SERVER['REQUEST_URI'] ?? '/'), '/');
}
function gate_early(): void
{
    if (isset($_SERVER['HTTP_HOST']) && !host_is_valid((string)$_SERVER['HTTP_HOST'])) { http_response_code(400); header('Content-Type: text/plain; charset=utf-8'); echo __('Geçersiz istek.'); exit; }     // Host başlığı biçim denetimi
    $path = request_path(); $ip = client_ip();      // yönlendirici ile AYNI (çözülmüş) yol: /%79onetim/ gibi kodlanmış adresler kapıyı atlayamaz
    $banned = (string)setting('banned_ips');
    if ($banned !== '' && $ip !== '' && ip_in_list($ip, $banned)) gate_page(403, __('Erişim engellendi'), __('Bu adresten siteye erişim yönetici tarafından kapatılmıştır.'));
    if (str_starts_with($path, '/yonetim/')) {
        $allow = (string)setting('admin_ip_allow');
        if (trim($allow) !== '' && !ip_in_list($ip, $allow)) gate_page(403, __('Erişim engellendi'), __('Yönetim paneline bu adresten erişilemez.'));
    }
    if (setting('force_https') === '1' && !request_is_https() && !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true) && !str_starts_with((string)($_SERVER['HTTP_HOST'] ?? ''), 'localhost:')) {
        header('Location: ' . https_redirect_url(), true, 301); exit;
    }
    // oturum çerezi olmayan ziyaretçi: bakım sayfasını hemen göster (oturumlu istekler oturum açıldıktan sonra denetlenir)
    if (setting('maintenance_mode') === '1' && !isset($_COOKIE['ybsf']) && !maintenance_path_open($path)) maintenance_page();
}
function maintenance_path_open(string $path): bool
{
    return $path === '/giris/' || $path === '/cikis/' || $path === '/robots.txt' || $path === '/tema.css' || str_starts_with($path, '/assets/') || str_starts_with($path, '/eklenti-dosya/') || str_starts_with($path, '/dil/js/');       // bakım sayfasında giriş ekranı temalı ve çevrili kalsın
}
function maintenance_page(): void
{
    gate_page(503, __('{baslik} — bakımda', ['baslik' => setting('board_title')]), __((string)setting('maintenance_message')), 3600);       // bakım iletisi site içeriğidir: yalnız kurulum varsayılanının çevirisi varsa çevrilir, yöneticinin yazdığı metin aynen kalır
}
/** Oturum başladıktan sonra: yönetici değilse bakım sayfası. */
function gate_maintenance(): void
{
    if (setting('maintenance_mode') !== '1') return;
    $path = request_path();
    if (maintenance_path_open($path) || is_admin()) return;
    maintenance_page();
}

/** Metin, satır başına bir kalıp içeren listede (joker * destekli) geçiyor mu? Büyük/küçük harf duyarsız. */
function text_in_patterns(string $text, string $list): bool
{
    $t = mb_strtolower($text);
    foreach (preg_split('~\R~', $list) ?: [] as $line) {
        $p = mb_strtolower(trim($line)); if ($p === '' || $p[0] === '#') continue;
        if (fnmatch($p, $t)) return true;
    }
    return false;
}
/**
 * Sansür (yönetimdeki “Yasaklı sözcükler” listesi; XenForo “sansürlenen sözcükler” karşılığı). Satır biçimi:
 *   sözcük                 → yıldızla gizlenir (uzunluğu kadar *)
 *   sözcük=>değiştirme     → verilen metinle değişir (örn. gmail*=>[e-posta yasak])
 *   başta/sonda *          → sözcük bütünlüğü aranmaz (gmail* → gmail.com da yakalanır; yalnız “gmail” kısmı değişir)
 * Büyük/küçük harf ayırmaz. Mesaj metnine ve konu adreslerine uygulanır.
 */
function filter_bad_words(string $text): string
{
    static $rules = null;
    if ($rules === null) {
        $rules = [];
        foreach (preg_split('~\R~', (string)setting('bad_words')) ?: [] as $line) {
            $line = trim($line); if ($line === '' || $line[0] === '#') continue;
            [$w, $rep] = array_pad(explode('=>', $line, 2), 2, null); $w = trim((string)$w);
            $core = trim($w, '*'); if ($core === '') continue;
            $re = '~' . (str_starts_with($w, '*') ? '' : '(?<![\p{L}\p{N}_])') . preg_quote($core, '~') . (str_ends_with($w, '*') ? '' : '(?![\p{L}\p{N}_])') . '~iu';
            $rules[] = [$re, $rep === null ? null : trim($rep)];
        }
    }
    foreach ($rules as [$re, $rep]) $text = (string)preg_replace_callback($re, fn($m) => $rep ?? str_repeat('*', mb_strlen($m[0])), $text);
    return $text;
}

/** Grup izinleri: forum/üye/arama/ek görüntüleme. İzin yoksa misafiri girişe, üyeyi 403'e yönlendirir. (Oturum başladıktan sonra çalışır.) */
function gate_view_perms(): void
{
    $path = request_path(); $need = null;
    if ($path === '/' || preg_match('~^/(forums|threads|posts|son-mesajlar|yeni-mesajlar|son-etkinlik|yeni-profil-mesajlari|izlenenler|rss)(/|$)~', $path)) $need = 'view_forums';
    elseif (preg_match('~^/(members|uyeler)(/|$)~', $path)) $need = 'view_members';
    elseif (str_starts_with($path, '/ara/')) $need = 'search';
    elseif (str_starts_with($path, '/attachments/')) $need = 'view_attachments';
    $deny = $need !== null && !can($need);
    // (misafirin dosya indirme kuralı /attachments/ rotasında, dosya türüne göre uygulanır: resim görülebilir, belge indirilemez)
    if (!$deny) return;
    if (!me()) { flash(__('Bu içeriği görmek için giriş yapmalısınız.'), 'err'); redirect('/giris/?git=' . urlencode($_SERVER['REQUEST_URI'] ?? '/')); }
    forbid();
}
