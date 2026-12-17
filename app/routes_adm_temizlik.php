<?php
declare(strict_types=1);
/**
 * Yönetim paneli — ÜYE TEMİZLİĞİ (Üyeler → Üye temizliği). Yalnızca yönetici. Mantık: app/lib/user_cleanup*.php; görünümler: app/views/adm_temizlik_*.php.
 *
 *   /yonetim/temizlik/                       özet (sayılar, otomasyon durumu, son işlemler)
 *   /yonetim/temizlik/hic-giris/             (a) kayıttan sonra hiç dönmemiş üyeler
 *   /yonetim/temizlik/uzun-suredir/          (b) uzun süredir giriş yapmayanlar
 *   /yonetim/temizlik/supheli/               (c) şüpheli üyeler (saçma ad / e-posta; puanlı)
 *   /yonetim/temizlik/geri-donenler/         (d) e-postası geri dönenler (engel listesindeki bounce_hard)
 *   /yonetim/temizlik/yasaklar/              (e) yasaklı IP'ler + yıldırılan IP'ler/üyeler
 *   /yonetim/temizlik/beyaz-liste/ · /gunluk/ · /uye/ID/ (üye sayfası: IP'ler, yasakla, yıldır, sil)
 *   POST /onay/ → işlem planı kurar · GET /onay/TOKEN/ → onay penceresi · POST /uygula/ → uygular (her toplu işlemden önce onay penceresi: modal.js sözleşmesi)
 *
 * Çekirdek kancaları (hepsi eklenti API'siyle; çekirdekte yalnızca kanca çağrıları var — bkz. app/lib/user_cleanup.php başlığı):
 *   before_dispatch → ucl_before_dispatch() (şema, IP yasak süresi dolumu, yıldırma kapısı) · user_registered/user_login/post_created/thread_created → IP kaydı
 *   alert_allowed / post_moderate / thread_moderate / conversation_visible / register_state → yıldırma ve kayıt denetimi
 */
require_once __DIR__ . '/lib/user_cleanup.php';

add_filter('admin_menu_core', function (array $m): array { $m['Üyeler'][] = ['/yonetim/temizlik/', N_('Üye temizliği'), 'trash', 'admin']; return $m; });          // i18n-ok: 'Üyeler' çekirdek menü grup anahtarıdır; satır etiketi N_() (çeviri views/admin_layout.php'de BİR kez yapılır)

// ================================================================ 1) kancalar (çekirdeğe bağlanma)
add_action('before_dispatch', 'ucl_before_dispatch');
add_action('user_registered', function ($uid) { ucl_ip_touch((int)$uid, 'register'); });
add_action('user_login', function ($uid) { ucl_ip_touch((int)$uid, 'login'); });
add_action('post_created', function ($pid, $t = null, $u = null) { if (is_array($u)) ucl_ip_touch((int)($u['id'] ?? 0), 'post'); });
add_action('thread_created', function ($tid, $node = null, $u = null) { if (is_array($u)) ucl_ip_touch((int)($u['id'] ?? 0), 'post'); });
add_filter('alert_allowed', 'ucl_hook_alert_allowed');
add_filter('post_moderate', 'ucl_hook_post_moderate');
add_filter('thread_moderate', 'ucl_hook_post_moderate');
add_filter('conversation_visible', 'ucl_hook_conversation_visible');
add_filter('register_state', 'ucl_hook_register_state');

// ================================================================ 2) yıldırma kapısı (POST istekleri)
/** Gecikme/«meşgul»/CAPTCHA uygulanmayan yollar (oturum, dil, sayaç, okundu işaretleri, yönetim). */
const UCL_GATE_EXEMPT = '~^/(cikis|dil|cerez-onay|sayac|onizleme|giris|kayit|auth|dogrula|parola-sifirla|yonetim|forumlar/okundu|yeni-mesajlar/okundu|forums/\d+/okundu|eklenti-dosya|assets)(/|$)~';
/** İçerik üreten formlar: yıldırılan üyeden her gönderimde doğrulama sorusu istenir (yalnız düz form gönderimi). */
const UCL_GATE_CAPTCHA = '~^/(yeni-konu/\d+|threads/\d+/cevap|mesajlar/yeni|mesajlar/\d+/(cevap|davet)|members/(?:[^/]*?\.)?\d+/duvar|members/duvar/\d+/yorum|posts/\d+/(duzenle|bildir)|threads/\d+/duzenle|bize-ulasin)/$~';
function ucl_before_dispatch(): void
{
    ucl_ensure_schema();
    ucl_ip_maybe_expire();
    ucl_discourage_gate();
}
/** Yıldırılan üyenin (ya da yıldırılan IP'nin) POST isteklerine: hız sınırı → doğrulama sorusu → yapay gecikme → ara sıra «sunucu meşgul». Açıklama yok; hata olursa istek normal sürer. */
function ucl_discourage_gate(): void
{
    if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !ucl_on('cleanup_discourage_on', true)) return;
    try {
        $path = request_path(); if (preg_match(UCL_GATE_EXEMPT, $path)) return;
        $u = me(); $lv = $u ? ucl_effective_level($u) : 0;
        if ($lv < 1 && !($u && ucl_is_staff($u)) && ucl_ip_discouraged(client_ip())) $lv = 1;
        if ($lv < 1) return;
        $p = ucl_discourage_profile($lv); $scale = ucl_int('cleanup_discourage_scale', 100, 0, 100) / 100; $key = $u ? 'u' . (int)$u['id'] : 'i' . ip_key();
        if (!rate_limit('ucl_d:' . $key, (int)$p['rate'], 3600)) ucl_busy();
        if ($p['captcha'] && $scale > 0 && preg_match(UCL_GATE_CAPTCHA, $path) && !x_json() && !is_overlay() && empty($_FILES)) ucl_discourage_captcha();
        if ($scale > 0) {
            usleep((int)(random_int((int)($p['delay'][0] * 1000), (int)($p['delay'][1] * 1000)) * $scale * 1000));          // en çok 8 sn
            if (random_int(1, 100) <= (int)$p['busy']) ucl_busy();
        }
    } catch (Throwable $e) { error_log('[forum] ucl_discourage_gate: ' . $e->getMessage()); }
}
function ucl_busy(): never
{
    $msg = __('Sunucu şu an çok meşgul. Lütfen biraz sonra tekrar deneyin.');
    if (x_json()) json_out(['ok' => false, 'error' => $msg], 503);
    http_response_code(503); header('Retry-After: 30'); render('error', ['code' => 503, 'msg' => $msg]); exit;
}
/** POST alanlarını (iç içe dizi dahil) gizli form alanlarına düzleştirir: [[ad, değer], …]. Alan sayısı > 400, tek değer > 120 KB ya da ad+değer toplamı > 1 MB ise null (ara sayfa yanıtı şişirilemez). */
function ucl_flatten_post(array $a, string $prefix = '', int &$n = 0, int &$tot = 0): ?array
{
    $o = [];
    foreach ($a as $k => $v) {
        $name = $prefix === '' ? (string)$k : $prefix . '[' . $k . ']';
        if (is_array($v)) { $sub = ucl_flatten_post($v, $name, $n, $tot); if ($sub === null) return null; $o = array_merge($o, $sub); continue; }
        $len = strlen((string)$v); $tot += $len + strlen($name);
        if (++$n > 400 || $len > 120000 || $tot > 1048576) return null;
        $o[] = [$name, (string)$v];
    }
    return $o;
}
/** Doğrulama sorusu ara sayfası: soru doğru yanıtlanınca özgün form verisi aynı adrese yeniden gönderilir. */
function ucl_discourage_captcha(): void
{
    $tk = $_POST['_t'] ?? '';
    if (!is_string($tk) || !hash_equals(csrf_token(), $tk) || !same_origin_request()) return;                         // geçerli CSRF belirteci YOKSA ara sayfa gösterilmez (başka sitenin gönderdiği veri taze belirteçle yeniden yayınlanmasın); istek olağan akışta csrf_check()'te reddedilir
    $in = isset($_POST['ucl_cap']) && is_string($_POST['ucl_cap']) ? trim($_POST['ucl_cap']) : null; $ans = $_SESSION['ucl_cap'] ?? null; $err = false;
    if ($in !== null) {
        unset($_POST['ucl_cap'], $_SESSION['ucl_cap']);
        if (is_array($ans) && time() - (int)$ans['t'] < 1800 && preg_match('~^\d{1,3}$~', $in) && (int)$in === (int)$ans['a']) return;
        $err = true;
    }
    $fields = ucl_flatten_post($_POST); if ($fields === null) return;                                                  // çok büyük form: doğrulama atlanır
    $a = random_int(2, 9); $b = random_int(2, 9); $_SESSION['ucl_cap'] = ['a' => $a + $b, 't' => time()];
    $action = safe_path((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/') . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), '/');
    $fields = array_values(array_filter($fields, fn($f) => $f[0] !== '_t'));
    render('temizlik_dogrulama', ['q' => "$a + $b", 'fields' => $fields, 'err' => $err, 'action' => $action, 'title' => __('Güvenlik doğrulaması'), 'noindex' => true]);
    exit;
}

// ================================================================ 3) yardımcılar
function ucl_view(string $v, array $vars = []): string
{
    return (function () use ($v, $vars): string { extract($vars, EXTR_SKIP); ob_start(); require __DIR__ . '/views/' . $v . '.php'; return (string)ob_get_clean(); })();
}
function ucl_ver(string $f): int { return (int)@filemtime(dirname(__DIR__) . '/public/assets/' . $f); }
/** Yönetim kabuğu modal.js/ajax.js yüklemez: sayfa kendi stil ve betiklerini getirir (pencere sözleşmesi aynıdır). */
function ucl_head(): string { return '<link rel="stylesheet" href="/assets/modal.css?v=' . ucl_ver('modal.css') . '"><link rel="stylesheet" href="/assets/temizlik.css?v=' . ucl_ver('temizlik.css') . '">'; }
function ucl_foot(): string
{
    $dict = lang_code() !== LANG_BASE ? '<script src="/dil/js/' . e(lang_code()) . '.js?v=' . e(lang_version(lang_code())) . '" defer></script>' : '';          // modal.js ve ajax.js metinlerini i18n.js işleviyle çevirir: i18n.js (+ sözlük) onlardan önce yüklenmeli
    return '<script src="/assets/i18n.js?v=' . ucl_ver('i18n.js') . '" defer></script>' . $dict . '<script src="/assets/modal.js?v=' . ucl_ver('modal.js') . '" defer></script><script src="/assets/ajax.js?v=' . ucl_ver('ajax.js')
        . '" defer></script><script src="/assets/temizlik.js?v=' . ucl_ver('temizlik.js') . '" defer></script>';
}
function ucl_tabs(string $cur): string
{
    return adm_tabs([['ozet', __('Özet'), '/yonetim/temizlik/'], ['never', __('Hiç giriş yapmamış'), '/yonetim/temizlik/hic-giris/'], ['inactive', __('Uzun süredir giriş yok'), '/yonetim/temizlik/uzun-suredir/'],
        ['suspect', __('Şüpheli üyeler'), '/yonetim/temizlik/supheli/'], ['bounce', __('E-postası geri dönenler'), '/yonetim/temizlik/geri-donenler/'], ['ips', __('Yasaklı IP’ler ve yıldırılanlar'), '/yonetim/temizlik/yasaklar/'],
        ['white', __('Beyaz liste'), '/yonetim/temizlik/beyaz-liste/'], ['log', __('Günlük'), '/yonetim/temizlik/gunluk/'], ['set', __('Ayarlar'), '/yonetim/ayarlar/temizlik/']], $cur);
}
/** Önceki işlemin sonuç kartı (yalnız bir kez gösterilir). */
function ucl_take_result(): string
{
    $r = $_SESSION['ucl_result'] ?? null; unset($_SESSION['ucl_result']);
    return is_array($r) ? ucl_view('adm_temizlik_sonuc', ['r' => $r]) : '';
}
function ucl_page(string $tab, string $title, string $html): void
{
    admin_page($title, ucl_head() . '<h1 class="page">' . e(__('Üye temizliği')) . '</h1>' . ucl_tabs($tab) . ucl_take_result() . $html . ucl_foot());
}
function ucl_qs(array $q): string { $q = array_filter($q, fn($v) => $v !== '' && $v !== null && $v !== false); return $q ? '?' . http_build_query($q) : ''; }
/** Süzgeç değerleri: yalnız düz metinler. */
function ucl_filters(array $keys): array
{
    $f = []; foreach ($keys as $k) { $v = $_GET[$k] ?? null; if (is_string($v) && $v !== '') $f[$k] = mb_substr(trim($v), 0, 100); }
    return $f;
}
function ucl_id_list(): array
{
    $v = $_POST['ids'] ?? []; if (!is_array($v)) return [];
    return array_slice(array_values(array_unique(array_filter(array_map('intval', array_filter($v, 'is_scalar'))))), 0, UCL_MAX_BATCH);
}
/** Üye durumu rozeti. */
function ucl_state_label(string $s): string
{
    return ['valid' => __('Geçerli'), 'email_confirm' => __('E-posta onayı bekliyor'), 'moderated' => __('Onay bekliyor'), 'rejected' => __('Reddedildi'), 'disabled' => __('Devre dışı')][$s] ?? $s;
}
function ucl_ago(int $t): string { return $t ? e(fdate($t)) : '—'; }

// ================================================================ 4) raporlar (sayfalama + süzgeç + sıralama + toplu seçim)
const UCL_REPORTS = [
    'never' => ['/yonetim/temizlik/hic-giris/', ['days', 'slack', 'msg', 'verified', 'q', 'sort', 'dir']],
    'inactive' => ['/yonetim/temizlik/uzun-suredir/', ['months', 'msg', 'points', 'group', 'q', 'sort', 'dir']],
    'suspect' => ['/yonetim/temizlik/supheli/', ['threshold', 'src', 'q', 'sort', 'dir']],
    'bounce' => ['/yonetim/temizlik/geri-donenler/', ['q', 'sort', 'dir']],
];
function ucl_report_page(string $key): void
{
    require_admin(); [$base, $keys] = UCL_REPORTS[$key]; $f = ucl_filters($keys); $per = 50; $page = max(1, (int)get('sayfa', '1'));
    $run = fn(int $off) => match ($key) { 'never' => ucl_report_never($f, $per, $off), 'inactive' => ucl_report_inactive($f, $per, $off), 'suspect' => ucl_report_suspect($f, $per, $off), default => ucl_report_bounce($f, $per, $off) };
    $r = $run(($page - 1) * $per); $pg = paginate((int)$r['total'], $per, $page);
    if ($pg['page'] !== $page && $r['total'] > 0) $r = $run($pg['offset']);
    $rows = $r['rows']; $ids = array_map(fn($u) => (int)$u['id'], $rows); $flags = ucl_content_flags($ids);
    $bounce = []; if ($rows && ucl_table_exists('mail_suppressions')) { $em = array_values(array_unique(array_map(fn($u) => mb_strtolower((string)$u['email']), $rows)));
        foreach (all("SELECT email FROM mail_suppressions WHERE reason='bounce_hard' AND email IN (" . implode(',', array_fill(0, count($em), '?')) . ')', $em) as $b) $bounce[(string)$b['email']] = true; }
    $cfg = ucl_bounce_cfg(); $groups = array_column(all('SELECT id,title FROM groups_ ORDER BY id'), 'title', 'id');
    $qsNoPage = http_build_query($f);
    $html = ucl_view('adm_temizlik_rapor', ['key' => $key, 'base' => $base, 'f' => $f, 'rows' => $rows, 'total' => (int)$r['total'], 'pg' => $pg, 'flags' => $flags, 'bounce' => $bounce, 'cfg' => $cfg, 'groups' => $groups,
        'scanned' => (int)($r['scanned_at'] ?? 0), 'qs' => $qsNoPage, 'back' => $base . ($qsNoPage !== '' ? '?' . $qsNoPage : ''), 'me' => me()]);
    $title = ['never' => N_('Hiç giriş yapmamış üyeler'), 'inactive' => N_('Uzun süredir giriş yapmayan üyeler'), 'suspect' => N_('Şüpheli üyeler'), 'bounce' => N_('E-postası geri dönen üyeler')][$key];          // admin_page başlığı N_() ile verilir (çeviri admin_page'de BİR kez)
    ucl_page($key, $title, $html);
}
foreach (['never' => 'hic-giris', 'inactive' => 'uzun-suredir', 'suspect' => 'supheli', 'bounce' => 'geri-donenler'] as $k => $slug) route('GET', '/yonetim/temizlik/' . $slug . '/', fn() => ucl_report_page($k));
route('POST', '/yonetim/temizlik/supheli/tara/', function () { csrf_check(); require_admin(); ucl_suspect_cache_clear(); flash(__('Şüpheli üye taraması yenilendi.')); redirect('/yonetim/temizlik/supheli/'); });
route('GET', '/yonetim/temizlik/ayarlar/', function () { require_admin(); redirect('/yonetim/ayarlar/temizlik/'); });

// ================================================================ 5) özet, yasaklar, beyaz liste, günlük
route('GET', '/yonetim/temizlik/', function () {
    require_admin(); $cfg = ucl_bounce_cfg();
    $cnt = ['never' => ucl_report_never([], 1, 0)['total'], 'inactive' => ucl_report_inactive([], 1, 0)['total'], 'bounce' => ucl_report_bounce([], 1, 0)['total']];
    $cache = ucl_suspect_cache_file(); $sj = is_file($cache) ? json_decode((string)@file_get_contents($cache), true) : null; $cnt['suspect'] = is_array($sj) && ($sj['sig'] ?? '') === ucl_suspect_sig() ? count(array_filter($sj['rows'], fn($r) => $r[1] >= ucl_int('cleanup_suspect_threshold', 50, 0, 100))) : null;
    $pending = (int)val("SELECT COUNT(*) FROM cleanup_pending WHERE kind='bounce'"); $next = (int)val("SELECT COALESCE(MIN(since),0) FROM cleanup_pending WHERE kind='bounce'");
    $info = json_decode((string)setting('cleanup_last_info', ''), true);
    $html = ucl_view('adm_temizlik_ozet', ['cnt' => $cnt, 'cfg' => $cfg, 'pending' => $pending, 'next' => $next ? $next + $cfg['grace'] * 86400 : 0, 'last' => (int)setting('cleanup_last_run', '0'), 'info' => is_array($info) ? $info : [],
        'ipbans' => (int)val("SELECT COUNT(*) FROM ip_bans WHERE kind='ban' AND (expires_at=0 OR expires_at>?)", [time()]), 'disc' => (int)val('SELECT COUNT(*) FROM users WHERE discouraged>0'), 'white' => (int)val('SELECT COUNT(*) FROM cleanup_whitelist'),
        'ips' => (int)val('SELECT COUNT(*) FROM user_ips'), 'log' => all('SELECT l.*, u.username FROM cleanup_log l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 8'), 'logging' => ucl_ip_logging_on()]);
    ucl_page('ozet', N_('Üye temizliği'), $html);
});
route('GET', '/yonetim/temizlik/yasaklar/', function () {
    require_admin(); $now = time();
    $bans = all("SELECT b.*, u.username, bu.username by_name FROM ip_bans b LEFT JOIN users u ON u.id=b.user_id LEFT JOIN users bu ON bu.id=b.by_user_id ORDER BY b.kind, b.id DESC");
    $manual = []; foreach (preg_split('~\R~', (string)preg_replace('~' . preg_quote(UCL_BEGIN, '~') . '.*?' . preg_quote(UCL_END, '~') . '\R?~su', '', (string)setting('banned_ips'))) ?: [] as $l) { $l = trim($l); if ($l !== '' && $l[0] !== '#') $manual[] = $l; }
    $users = all('SELECT id,username,email,discouraged,last_seen,message_count,joined_at FROM users WHERE discouraged>0 ORDER BY discouraged DESC, id DESC LIMIT 300');
    ucl_page('ips', N_('Yasaklı IP’ler ve yıldırılanlar'), ucl_view('adm_temizlik_yasaklar', ['bans' => $bans, 'manual' => $manual, 'users' => $users, 'now' => $now, 'own' => client_ip(), 'back' => '/yonetim/temizlik/yasaklar/']));
});
route('POST', '/yonetim/temizlik/ip/kaldir/(?<id>\d+)/', function (string $id) {
    csrf_check(); $me = require_admin();
    if (ucl_ip_ban_remove((int)$id, (int)$me['id'])) { ucl_log('ip_unban', 1, 'ip_bans#' . (int)$id); flash(__('Kayıt kaldırıldı.')); } else flash(__('Kayıt bulunamadı.'), 'err');
    redirect('/yonetim/temizlik/yasaklar/');
});
route('GET', '/yonetim/temizlik/beyaz-liste/', function () {
    require_admin(); $pg = paginate((int)val('SELECT COUNT(*) FROM cleanup_whitelist'), 50, (int)get('sayfa', '1'));
    $rows = all('SELECT w.*, u.username, u.email, u.message_count, u.joined_at, b.username by_name FROM cleanup_whitelist w LEFT JOIN users u ON u.id=w.user_id LEFT JOIN users b ON b.id=w.by_user_id ORDER BY w.created_at DESC LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']);
    ucl_page('white', N_('Beyaz liste'), ucl_view('adm_temizlik_liste', ['kind' => 'white', 'rows' => $rows, 'pg' => $pg, 'base' => '/yonetim/temizlik/beyaz-liste/']));
});
route('POST', '/yonetim/temizlik/beyaz-liste/kaldir/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); ucl_whitelist_remove((int)$id); ucl_log('unwhitelist', 1, 'user#' . (int)$id); flash(__('Üye beyaz listeden çıkarıldı; raporlarda yeniden listelenebilir.')); redirect('/yonetim/temizlik/beyaz-liste/');
});
route('GET', '/yonetim/temizlik/gunluk/', function () {
    require_admin(); $pg = paginate((int)val('SELECT COUNT(*) FROM cleanup_log'), 50, (int)get('sayfa', '1'));
    $rows = all('SELECT l.*, u.username FROM cleanup_log l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']);
    ucl_page('log', N_('Günlük'), ucl_view('adm_temizlik_liste', ['kind' => 'log', 'rows' => $rows, 'pg' => $pg, 'base' => '/yonetim/temizlik/gunluk/']));
});

// ================================================================ 6) üye sayfası
route('GET', '/yonetim/temizlik/uye/(?<id>\d+)/', function (string $id) {
    require_admin(); $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: not_found();
    $me = me(); $cc = ucl_content_counts((int)$u['id']);
    $sup = ucl_table_exists('mail_suppressions') && (string)$u['email'] !== '' ? mail_suppressed((string)$u['email']) : null;
    $ips = ucl_ip_user_ips((int)$u['id']);
    $html = ucl_view('adm_temizlik_uye', ['u' => $u, 'cc' => $cc, 'sup' => $sup, 'ips' => $ips, 'white' => ucl_whitelisted((int)$u['id']), 'ban' => $u['is_banned'] ? one('SELECT * FROM bans WHERE user_id=?', [$u['id']]) : null,
        'protect' => ucl_protect_reason($u, ['op' => 'delete', 'actor' => (int)$me['id']]), 'protectStaff' => ucl_is_staff($u), 'score' => ucl_suspect_eval($u, ucl_suspect_ctx()), 'back' => '/yonetim/temizlik/uye/' . (int)$u['id'] . '/',
        'logging' => ucl_ip_logging_on(), 'pending' => one("SELECT * FROM cleanup_pending WHERE user_id=?", [$u['id']]), 'cfg' => ucl_bounce_cfg(), 'warn' => (int)val('SELECT COUNT(*) FROM warnings WHERE user_id=?', [$u['id']]), 'social' => (int)val('SELECT COUNT(*) FROM social_accounts WHERE user_id=?', [$u['id']])]);
    ucl_page('', N_('Üye temizliği'), $html);          // üye adı sayfadaki başlıkta; admin_page başlığı sabit N_() olmalı
});

// ================================================================ 7) işlem planı → onay penceresi → uygulama
/** İşlem türleri: etiket + korumanın işlem adı. */
function ucl_acts(): array
{
    return ['delete' => [__('Sil'), 'delete'], 'ban' => [__('Yasakla'), 'ban'], 'ipban' => [__('IP yasakla'), 'ipban'], 'discourage' => [__('Yıldır'), 'discourage'], 'undiscourage' => [__('Yıldırmayı kaldır'), 'discourage'],
            'whitelist' => [__('Beyaz listeye al'), 'whitelist'], 'unwhitelist' => [__('Beyaz listeden çıkar'), 'whitelist'], 'undelete_none' => ['', 'x']];
}
/** Onay sayfasının admin_page başlığı: N_() ile işaretli ham metin (çeviri admin_page'de BİR kez yapılır; ucl_acts() ise çevrilmiş düğme etiketleri verir). */
function ucl_act_title(string $act): string
{
    return match ($act) { 'delete' => N_('Sil'), 'ban' => N_('Yasakla'), 'ipban' => N_('IP yasakla'), 'discourage' => N_('Yıldır'), 'undiscourage' => N_('Yıldırmayı kaldır'),
                          'whitelist' => N_('Beyaz listeye al'), 'unwhitelist' => N_('Beyaz listeden çıkar'), default => N_('Üye temizliği') };
}
function ucl_back_url(string $b, string $fallback): string
{
    $b = safe_path($b, ''); return ($b !== '' && str_starts_with($b, '/yonetim/temizlik/')) ? $b : $fallback;
}
/** Seçilenleri işlem türüne göre ayırır: [uygulanabilir üye satırları, atlananlar [[uid, ad, neden]]]. */
function ucl_plan_split(string $act, array $ids, int $actor): array
{
    $ok = []; $skip = []; $found = [];
    foreach (array_chunk($ids, 400) as $ch) foreach (all('SELECT * FROM users WHERE id IN (' . implode(',', array_map('intval', $ch)) . ')') as $u) $found[(int)$u['id']] = $u;
    $op = ucl_acts()[$act][1] ?? 'x';
    foreach ($ids as $id) {
        $u = $found[$id] ?? null; if (!$u) { $skip[] = [$id, '#' . $id, __('Üye bulunamadı.')]; continue; }
        $why = match ($act) { 'whitelist', 'unwhitelist' => '', 'undiscourage' => ($u['discouraged'] ? '' : __('Üye zaten yıldırılmıyor.')), default => ucl_protect_reason($u, ['op' => $op, 'actor' => $actor]) };
        if ($act === 'unwhitelist' && !ucl_whitelisted($id)) $why = __('Üye beyaz listede değil.');
        if ($why !== '') $skip[] = [$id, (string)$u['username'], $why]; else $ok[$id] = $u;
    }
    return [$ok, $skip];
}
/** IP yasağı seçenekleri: seçilen üyelerin bilinen IP'leri (üye adları + diğer hesap sayıları). */
function ucl_plan_ips(array $users): array
{
    $m = [];
    foreach ($users as $u) foreach (ucl_ip_user_ips((int)$u['id']) as $r) {
        $ip = (string)$r['ip']; $m[$ip] ??= ['ip' => $ip, 'users' => [], 'last_at' => 0, 'others' => (int)$r['others'], 'active' => (int)$r['active'], 'public' => (ucl_ip_validate($ip)['ok'])];
        $m[$ip]['users'][(int)$u['id']] = (string)$u['username']; $m[$ip]['last_at'] = max($m[$ip]['last_at'], (int)$r['last_at']);
    }
    uasort($m, fn($a, $b) => $b['last_at'] <=> $a['last_at']);
    return array_slice(array_values($m), 0, 40);
}
route('POST', '/yonetim/temizlik/onay/', function () {
    x_csrf(); $me = x_login(); if (!is_admin()) x_deny();
    $act = post('act', (string)get('act')); if (!isset(ucl_acts()[$act]) || $act === 'undelete_none') x_fail(__('Geçersiz işlem.'), 422, '/yonetim/temizlik/');
    $report = preg_replace('~[^a-z]~', '', post('report')) ?: 'never'; $back = ucl_back_url(post('back'), (UCL_REPORTS[$report][0] ?? '/yonetim/temizlik/'));
    $one = (int)get('one', post('one')); $ids = $one > 0 ? [$one] : ucl_id_list();
    if ($one <= 0 && post('scope') === 'filter' && isset(UCL_REPORTS[$report])) { parse_str(post('qs'), $q); $q = array_filter($q, 'is_string'); $_GET = $q + $_GET; $ids = ucl_report_ids($report, ucl_filters(UCL_REPORTS[$report][1])); }
    $custom = trim((string)(get('ip', post('custom'))));                                                                  // elle girilen IP/aralık (yasaklar sayfası) ya da üye sayfasından seçilen IP
    if (!$ids && !($act === 'ipban' && $custom !== '')) x_fail(__('Önce en az bir üye seçin.'), 422, $back);
    [$ok, $skip] = ucl_plan_split($act, $ids, (int)$me['id']);
    if (!$ok && !($act === 'ipban' && $custom !== '')) { $_SESSION['ucl_result'] = ['title' => __('İşlem uygulanamadı'), 'done' => 0, 'skipped' => $skip, 'msg' => __('Seçilen üyelerin hiçbirine bu işlem uygulanamıyor.')]; x_fail(__('Seçilen üyelerin hiçbirine bu işlem uygulanamıyor.'), 422, $back); }
    $tok = bin2hex(random_bytes(12)); $plans = is_array($_SESSION['ucl_plans'] ?? null) ? $_SESSION['ucl_plans'] : [];
    $plans[$tok] = ['act' => $act, 'ids' => array_keys($ok), 'skip' => $skip, 'uid' => (int)$me['id'], 't' => time(), 'back' => $back, 'report' => $report, 'ip' => $custom, 'scope' => post('scope') === 'filter' ? 'filter' : ''];
    $_SESSION['ucl_plans'] = array_slice($plans, -6, null, true);
    $url = '/yonetim/temizlik/onay/' . $tok . '/';
    x_ok('', ['modal' => $url, 'title' => ucl_acts()[$act][0]], $url);
});
/** Oturumdaki planı doğrular (sahibi, süre). */
function ucl_plan_get(string $tok): ?array
{
    $p = $_SESSION['ucl_plans'][$tok] ?? null; $me = me();
    return is_array($p) && $me && (int)$p['uid'] === (int)$me['id'] && time() - (int)$p['t'] < 1800 ? $p : null;
}
route('GET', '/yonetim/temizlik/onay/(?<t>[a-f0-9]{24})/', function (string $t) {
    $me = x_dlg_user(); if (!is_admin()) x_dlg_deny();
    $p = ucl_plan_get($t); if (!$p) { if (is_overlay()) x_msg_frag(__('Bu işlemin süresi doldu; lütfen seçimi yeniden yapın.'), 410); flash(__('Bu işlemin süresi doldu; lütfen seçimi yeniden yapın.'), 'err'); redirect('/yonetim/temizlik/'); }
    $users = []; foreach (array_chunk($p['ids'], 400) as $ch) foreach (all('SELECT * FROM users WHERE id IN (' . implode(',', array_map('intval', $ch)) . ')') as $u) $users[(int)$u['id']] = $u;
    $users = array_replace(array_flip($p['ids']), $users); $users = array_filter($users, 'is_array'); $act = (string)$p['act'];
    $flags = $act === 'delete' ? ucl_content_flags(array_keys($users)) : [];
    $ips = $act === 'ipban' ? ucl_plan_ips($users) : []; $custom = [];
    if ($act === 'ipban' && (string)$p['ip'] !== '') foreach (preg_split('~[\s,;]+~', (string)$p['ip'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
        if (in_array($c, array_column($ips, 'ip'), true)) continue;                                                      // üye sayfasından seçilen adres listede zaten işaretli gelir
        $v = ucl_ip_validate($c); $why = $v['ok'] ? ucl_ip_protected($v['ip']) : $v['msg']; $st = $v['ok'] && !$why ? ucl_ip_target_stats($v['ip']) : ['users' => 0, 'active' => 0];
        $custom[] = ['raw' => $c, 'ip' => $v['ip'] ?: $c, 'bad' => $v['ok'] ? $why : $v['msg'], 'users' => $st['users'], 'active' => $st['active']];
    }
    $vars = ['p' => $p, 'tok' => $t, 'act' => $act, 'label' => ucl_acts()[$act][0], 'users' => $users, 'skip' => $p['skip'], 'flags' => $flags, 'ips' => $ips, 'custom' => $custom, 'back' => $p['back'], 'own' => client_ip(), 'cfg' => ucl_bounce_cfg()];
    header('Cache-Control: no-store');
    if (is_overlay()) { echo ucl_view('adm_temizlik_onay', $vars); return; }
    ucl_page('', ucl_act_title($act), '<section class="card"><div class="mdl-page" style="margin:0 auto">' . ucl_view('adm_temizlik_onay', $vars) . '</div></section>');
});
route('POST', '/yonetim/temizlik/uygula/', function () {
    x_csrf(); $me = x_login(); if (!is_admin()) x_deny();
    $tok = preg_replace('~[^a-f0-9]~', '', post('token')); $p = ucl_plan_get($tok);
    if (!$p) x_fail(__('Bu işlemin süresi doldu; lütfen seçimi yeniden yapın.'), 410, '/yonetim/temizlik/');
    $act = (string)$p['act']; $back = (string)$p['back']; $actor = (int)$me['id']; $ids = array_values(array_map('intval', $p['ids']));          // ardışık dizin: zaman bütçesi sırasında kalan sayısı konumdan hesaplanır
    unset($_SESSION['ucl_plans'][$tok]);                                                                                // tek kullanımlık: çift tıklama ya da yeniden gönderim tekrar uygulamaz
    @set_time_limit(300); ignore_user_abort(true);
    $t0 = microtime(true); $budget = ucl_int('cleanup_apply_budget', 45, 1, 280);                                           // deploy/ önerisi: proxy/PHP zaman aşımı 60 sn → istek 45 sn'de durur, kalanlar «işlenmedi» olarak raporlanır (silme üye başına ~0,1-0,5 sn; kalanlar yeniden seçilir)
    $done = []; $fail = $p['skip']; $late = 0;
    $reason = mb_substr(post('reason'), 0, 250); $detail = '';
    switch ($act) {
        case 'delete':
            $mode = in_array(post('content'), ['auto', 'anonymize', 'delete'], true) ? post('content') : 'auto';
            if ((count($ids) >= 2 || $mode === 'delete') && !ucl_typed_ok(post('confirm_text'))) { $_SESSION['ucl_plans'][$tok] = $p; x_fail(__('Onaylamak için kutuya SİL yazın.'), 422, $back); }
            foreach ($ids as $k => $id) {
                if (microtime(true) - $t0 > $budget) { $late = count($ids) - $k; break; }
                $r = ucl_delete_user($id, ['actor' => $actor, 'content' => $mode, 'reason' => $reason]); if ($r['ok']) $done[] = [$id, (string)$r['name'], $r['mode']]; else $fail[] = [$id, (string)($r['name'] ?? '#' . $id), (string)$r['msg']];
            }
            $detail = ($reason !== '' ? $reason . ' · ' : '') . $mode;
            ucl_suspect_cache_clear(); break;
        case 'ban':
            $days = max(0, min(3650, (int)post('days')));
            foreach ($ids as $k => $id) {
                if (microtime(true) - $t0 > $budget) { $late = count($ids) - $k; break; }
                $r = ucl_ban_user($id, ['actor' => $actor, 'days' => $days, 'reason' => $reason]); if ($r['ok']) $done[] = [$id, (string)$r['name'], '']; else $fail[] = [$id, (string)($r['name'] ?? '#' . $id), (string)$r['msg']];
            }
            $detail = ($days ? $days . 'd' : 'perm') . ($reason !== '' ? ' · ' . $reason : ''); ucl_suspect_cache_clear(); break;
        case 'discourage': case 'undiscourage':
            $lv = $act === 'discourage' ? max(1, min(3, (int)post('level', '2'))) : 0;
            foreach ($ids as $id) { $r = ucl_discourage_set($id, $lv, ['actor' => $actor, 'reason' => $reason]); if ($r['ok']) $done[] = [$id, (string)$r['name'], '']; else $fail[] = [$id, (string)($r['name'] ?? '#' . $id), (string)$r['msg']]; }
            $detail = $lv ? 'level ' . $lv : ''; break;
        case 'whitelist': case 'unwhitelist':
            foreach ($ids as $id) { $u = one('SELECT username FROM users WHERE id=?', [$id]); $ok = $act === 'whitelist' ? ucl_whitelist_add($id, $actor, $reason) : ucl_whitelist_remove($id); if ($ok && $u) $done[] = [$id, (string)$u['username'], '']; else $fail[] = [$id, (string)($u['username'] ?? '#' . $id), __('Değişiklik yapılamadı.')]; }
            break;
        case 'ipban':
            $kind = post('kind') === 'discourage' ? 'discourage' : 'ban'; $days = max(0, min(3650, (int)post('days'))); $ack = post('ack_shared') === '1'; $targets = [];
            foreach ((array)($_POST['ips'] ?? []) as $ip) if (is_string($ip)) $targets[] = trim($ip);
            foreach (preg_split('~[\s,;]+~', post('custom_ip'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) $targets[] = $c;
            $targets = array_slice(array_values(array_unique(array_filter($targets))), 0, 60);
            if (!$targets) { $_SESSION['ucl_plans'][$tok] = $p; x_fail(__('En az bir IP adresi seçin ya da yazın.'), 422, $back); }
            $own = [];                                                                                                 // IP → yasağı doğuran üye
            foreach ($ids as $id) foreach (ucl_ip_user_ips($id) as $r) $own[(string)$r['ip']] ??= $id;
            foreach ($targets as $ip) { $r = ucl_ip_ban_add($ip, ['kind' => $kind, 'days' => $days, 'reason' => $reason, 'user_id' => (int)($own[$ip] ?? 0), 'actor' => $actor, 'ack_shared' => $ack]); if ($r['ok']) $done[] = [0, (string)$r['ip'], '']; else $fail[] = [0, $ip, (string)$r['msg']]; }
            $detail = $kind . ' ' . ($days ? $days . 'd' : 'perm') . ($reason !== '' ? ' · ' . $reason : '') . ' · ' . implode(', ', array_slice(array_column($done, 1), 0, 8)); break;
    }
    $names = implode(', ', array_slice(array_column($done, 1), 0, 20));
    ucl_log($act, count($done), mb_substr(trim($detail . ' · ' . $names, ' ·'), 0, 480), 'panel', $actor);
    $msg = match ($act) {
        'delete' => __n('{n} üye silindi.', '{n} üye silindi.', count($done)), 'ban' => __n('{n} üye yasaklandı.', '{n} üye yasaklandı.', count($done)), 'discourage' => __n('{n} üye yıldırılıyor.', '{n} üye yıldırılıyor.', count($done)),
        'undiscourage' => __n('{n} üye için yıldırma kaldırıldı.', '{n} üye için yıldırma kaldırıldı.', count($done)), 'whitelist' => __n('{n} üye beyaz listeye alındı.', '{n} üye beyaz listeye alındı.', count($done)),
        'unwhitelist' => __n('{n} üye beyaz listeden çıkarıldı.', '{n} üye beyaz listeden çıkarıldı.', count($done)), default => __n('{n} adres işlendi.', '{n} adres işlendi.', count($done)),
    };
    if ($fail) $msg .= ' ' . __n('{n} kayıt atlandı.', '{n} kayıt atlandı.', count($fail));
    if ($late) $msg .= ' ' . __n('{n} üye süre sınırı nedeniyle işlenmedi; raporu yenileyip kalanları yeniden seçin.', '{n} üye süre sınırı nedeniyle işlenmedi; raporu yenileyip kalanları yeniden seçin.', $late);
    $_SESSION['ucl_result'] = ['title' => ucl_acts()[$act][0], 'done' => count($done), 'names' => array_slice(array_column($done, 1), 0, 30), 'skipped' => array_slice($fail, 0, 40), 'skipped_total' => count($fail), 'late' => $late, 'msg' => $msg, 'act' => $act, 'mode' => $act === 'delete' ? array_count_values(array_column($done, 2)) : []];
    x_ok($msg, ['redirect' => $back], $back);                                                                           // rapora döner (onay sayfası doğrudan açıldıysa yenilemek tüketilmiş belirteci gösterirdi)
});
