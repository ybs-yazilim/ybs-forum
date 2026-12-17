<?php
declare(strict_types=1);
/** Yönetim ve moderasyon paneli (/yonetim/). Moderatör: şikâyet, uyarı, yasak. Yönetici: forum, ayar, sayfa, menü, üye yetkileri. */

/** Yönetim paneli simgeleri (satır içi SVG; emoji yazı tipine bağımlı olmaz). Bilinmeyen ad olduğu gibi (metin/emoji) çizilir. */
function adm_icon(string $name): string
{
    static $i = [
        'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'chart' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'layers' => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'check' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'mail' => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'ban' => '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'menu' => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'paperclip' => '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        'send' => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
        'zap' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
        'plug' => '<path d="M16.5 9.4l-9-5.19"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'trash' => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'log' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/>',
        'cpu' => '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><line x1="9" y1="1" x2="9" y2="4"/><line x1="15" y1="1" x2="15" y2="4"/><line x1="9" y1="20" x2="9" y2="23"/><line x1="15" y1="20" x2="15" y2="23"/><line x1="20" y1="9" x2="23" y2="9"/><line x1="20" y1="14" x2="23" y2="14"/><line x1="1" y1="9" x2="4" y2="9"/><line x1="1" y1="14" x2="4" y2="14"/>',
        'dollar' => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'inbox' => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h3l5 4V6L7 10H4a1 1 0 0 0-1 1z"/><path d="M16 8a5 5 0 0 1 0 8"/><path d="M19 5a9 9 0 0 1 0 14"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'wrench' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
    ];
    return isset($i[$name]) ? '<svg viewBox="0 0 24 24" aria-hidden="true">' . $i[$name] . '</svg>' : e($name);
}

/** Yönetim sayfası: AYRI yönetim kabuğunda (admin_layout.php) çizilir. */
function admin_menu_items(): array
{
    $set = [];
    $gi = ['genel' => 'home', 'uyelik' => 'user', 'mesaj' => 'message', 'dosya' => 'paperclip', 'eposta' => 'send', 'bildirim' => 'bell', 'guvenlik' => 'lock', 'seo' => 'search', 'cerez' => 'info', 'performans' => 'zap', 'captcha' => 'shield', 'sosyal' => 'users'];
    foreach (settings_schema() as $k => $g) $set[] = ['/yonetim/ayarlar/' . $k . '/', $g['title'], $gi[$k] ?? $g['icon'], 'admin'];
    $set[] = ['/yonetim/eposta/', N_('E-posta kuyruğu'), 'inbox', 'admin'];
    $m = [
        N_('Genel') => [['/yonetim/', N_('Pano'), 'home', 'mod'], ['/yonetim/istatistik/', N_('İstatistik ve raporlar'), 'chart', 'mod']],
        N_('İçerik') => [['/yonetim/forumlar/', N_('Forumlar'), 'layers', 'admin'], ['/yonetim/icerik/', N_('Konu ve mesajlar'), 'message', 'mod'], ['/yonetim/onay/', N_('Onay kuyruğu'), 'check', 'cap:mod_approve'], ['/yonetim/sikayetler/', N_('Şikâyetler'), 'flag', 'mod'], ['/yonetim/duyuru/', N_('Duyurular'), 'megaphone', 'admin'], ['/yonetim/iletisim/', N_('İletişim mesajları'), 'mail', 'admin']],
        N_('Üyeler') => [['/yonetim/uyeler/', N_('Üyeler'), 'users', 'mod'], ['/yonetim/gruplar/', N_('Gruplar ve izinler'), 'shield', 'admin'], ['/yonetim/yasaklar/', N_('Yasaklılar'), 'ban', 'mod'], ['/yonetim/uyarilar/', N_('Uyarılar'), 'alert', 'cap:mod_warn'], ['/yonetim/giris-guvenligi/', N_('Giriş güvenliği'), 'lock', 'admin']],
        N_('Görünüm') => [['/yonetim/menu/', N_('Menü'), 'menu', 'admin'], ['/yonetim/sayfalar/', N_('Sayfalar ve yardım'), 'file', 'admin']],
        N_('Ayarlar') => $set,
        N_('Sistem') => [['/yonetim/eklentiler/', N_('Eklentiler'), 'plug', 'admin'], ['/yonetim/araclar/', N_('Önbellek ve bakım'), 'trash', 'admin'], ['/yonetim/log/', N_('Yönetim günlüğü'), 'log', 'admin']],
    ];
    // çekirdek yönetim sayfaları kendi menü satırını ekler: add_filter('admin_menu_core', fn(array $m) => …); satır: [adres, başlık, simge, 'admin'|'mod']
    $m = apply_filters('admin_menu_core', $m);
    $extra = apply_filters('admin_menu', []);
    $tools = [];
    foreach ($extra as $it) $tools[] = [$it[0], $it[1], $it[2] ?? 'wrench', 'admin'];
    if ($tools) $m[N_('Eklenti araçları')] = $tools;
    return $m;       // bölüm adları ve satır etiketleri N_() ile işaretlidir; ÇEVİRİ BİR KEZ, çizim anında yapılır: views/admin_layout.php (__($group), __($label)) — burada ayrıca __() uygulanmaz (çift çeviri)
}
function admin_page(string $title, string $html): void
{
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $menu = admin_menu_items();
    $content = $html; $heading = __($title);          // başlığı BİR kez burada çeviririz: çağıranlar başlığı N_('…') ile verir (__() ile verirlerse ÇİFT ÇEVİRİ olur: «Reklam»→«Ad»→«Name»)
    $title = __('{baslik} — Yönetim', ['baslik' => $heading]);
    require dirname(__DIR__) . '/app/views/admin_layout.php';
}

/** Canlıya alma kontrol listesi: [durum ok|warn|bad, başlık, açıklama, bağlantı?] */
function admin_health_checks(): array
{
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $pending = (int)val('SELECT COUNT(*) FROM mail_queue WHERE sent_at=0 AND tries<5');
    $r = [];
    $r[] = setting('maintenance_mode') === '1' ? ['bad', __('Bakım modu AÇIK'), __('Ziyaretçiler siteyi göremiyor.'), '/yonetim/araclar/'] : ['ok', __('Site herkese açık'), __('Bakım modu kapalı.'), ''];
    $r[] = cfg('debug') ? ['warn', __('Hata ayıklama açık'), __('Canlıda config.php içinde debug=false yapın (hata ayrıntıları ziyaretçiye gösterilmez).'), ''] : ['ok', __('Hata ayıklama kapalı'), __('Hata ayrıntıları ziyaretçiye gösterilmiyor.'), ''];
    $r[] = str_starts_with((string)setting('board_url'), 'https://') ? ['ok', __('Forum adresi HTTPS'), (string)setting('board_url'), '/yonetim/ayarlar/genel/'] : ['warn', __('Forum adresi HTTPS değil'), __('Ayarlar → Genel → Forum adresi https:// ile başlamalı (site haritası ve bağlantılar için).'), '/yonetim/ayarlar/genel/'];
    $r[] = $https ? ['ok', __('Bu bağlantı şifreli (HTTPS)'), __('Çerezler "secure" işaretiyle gider.'), ''] : ['warn', __('Bu bağlantı HTTPS değil'), __('Yerel/HTTP testinde normal; canlıda SSL şart (Ayarlar → Güvenlik → HTTPS’e zorla).'), '/yonetim/ayarlar/guvenlik/'];
    $r[] = setting('mail_enabled') === '1' ? ['ok', __('E-posta gönderimi açık'), 'SMTP: ' . setting('smtp_host'), '/yonetim/eposta/'] : ['warn', __('E-posta gönderimi kapalı'), __('Parola sıfırlama ve bildirim e-postaları gönderilmez. SMTP ayarlarını girip açın.'), '/yonetim/ayarlar/eposta/'];
    if ($pending > 20) $r[] = ['warn', __n('E-posta kuyruğunda {n} bekleyen ileti', 'E-posta kuyruğunda {n} bekleyen ileti', $pending), __('Cron çalışmıyor olabilir: php tools/mail_worker.php dakikada bir çalıştırılmalı.'), '/yonetim/eposta/'];
    $r[] = setting('page_cache', '1') === '1' ? ['ok', __('Sayfa önbelleği açık'), __('Ziyaretçilere hazır sayfa verilir (hızlı).'), '/yonetim/ayarlar/performans/'] : ['warn', __('Sayfa önbelleği kapalı'), __('Sunucu yükü artar; Ayarlar → Performans’tan açın.'), '/yonetim/ayarlar/performans/'];
    $r[] = setting('cookie_banner', '1') === '1' ? ['ok', __('Çerez bildirimi açık'), __('Analitik/reklam çerezleri onaydan sonra yüklenir.'), '/yonetim/ayarlar/cerez/'] : ['warn', __('Çerez bildirimi kapalı'), __('KVKK/GDPR için açık tutmanız önerilir.'), '/yonetim/ayarlar/cerez/'];
    $r[] = version_compare(PHP_VERSION, '8.3.0', '>=') ? ['ok', 'PHP ' . PHP_VERSION, __('Desteklenen sürüm.'), '']
        : (version_compare(PHP_VERSION, '8.2.0', '>=') ? ['warn', 'PHP ' . PHP_VERSION, __('PHP 8.2\'nin güvenlik desteği 31/12/2026\'da biter; PHP 8.3 ya da 8.4\'e geçin (deploy/GUVENLIK.md).'), ''] : ['bad', 'PHP ' . PHP_VERSION, __('Bu sürüm artık güvenlik yaması almıyor; PHP 8.3 ya da 8.4 kullanın.'), '']);
    // ---- sunucu güvenliği (deploy/GUVENLIK.md): site kökü, artık dosyalar, izinler, php.ini
    $root = dirname(__DIR__); $pub = (string)realpath($root . '/public'); $dr = (string)realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($pub !== '' && $dr !== '') $r[] = $dr === $pub ? ['ok', __('Site kökü public/ klasörü'), __('config.php, app/, storage/ ve db/ internetten erişilemez.'), ''] : ['bad', __('Site kökü public/ klasörü DEĞİL'), __('config.php (veritabanı parolası), app/ ve storage/ internetten indirilebilir olabilir! Site kök dizinini {yol} yapın (deploy/GUVENLIK.md §1).', ['yol' => $pub]), ''];
    $stray = []; foreach (glob($pub . '/*') ?: [] as $f) { $b = basename($f); if (!in_array($b, ['index.php', 'router.php', 'assets', 'kur', '.htaccess'], true)) $stray[] = $b; }
    $r[] = $stray ? ['warn', __('public/ içinde beklenmeyen dosyalar'), __('{dosyalar} — deneme/yedek dosyalarını silin.', ['dosyalar' => implode(', ', array_slice($stray, 0, 8))]), ''] : ['ok', __('public/ temiz'), __('Yalnızca index.php, assets/ ve .htaccess var.'), ''];
    if (is_dir($pub . '/kur')) $r[] = ['warn', __('Kurulum sihirbazı klasörü duruyor'), __('Kurulum bitti (kilitli); yine de public/kur klasörünü silin.'), ''];
    $cp = @fileperms($root . '/config.php'); if ($cp !== false && ($cp & 0004)) $r[] = ['warn', __('config.php dünyaca okunabilir'), __('Dosya izni 0640 olmalı: chmod 640 config.php (ortak sunucuda başka kullanıcılar veritabanı parolasını okuyabilir).'), ''];
    $iniBad = []; if (filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN) && !cfg('debug')) $iniBad[] = 'display_errors'; if (filter_var(ini_get('expose_php'), FILTER_VALIDATE_BOOLEAN)) $iniBad[] = 'expose_php';
    if (!ini_get('session.use_strict_mode') && !cfg('debug')) $iniBad[] = 'session.use_strict_mode';
    $r[] = $iniBad ? ['warn', __('php.ini sertleştirme eksik: {liste}', ['liste' => implode(', ', $iniBad)]), __('deploy/php-ini-onerileri.ini değerlerini uygulayın (display_errors=Off, expose_php=Off).'), ''] : ['ok', __('php.ini temel ayarları uygun'), __('display_errors/expose_php kapalı.'), ''];
    $r[] = is_writable(cfg('storage')) ? ['ok', __('Depolama klasörü yazılabilir'), __('Ekler, avatarlar ve önbellek için gerekli.'), ''] : ['bad', __('Depolama klasörü yazılamıyor'), cfg('storage'), ''];
    if (function_exists('aio_cfg')) $r[] = aio_ready() ? ['ok', __('Yapay zekâ özeti çalışıyor'), __('Model: {model}', ['model' => aio_cfg('model', 'claude-haiku-5-5')]), '/yonetim/eklenti/ai-ozet/'] : ['warn', __('Yapay zekâ özeti: API anahtarı yok'), __('Özet özelliği için Anthropic API anahtarı girin (isteğe bağlı).'), '/yonetim/eklenti/ai-ozet/'];
    if (function_exists('reklam_pick')) $r[] = trim((string)plugin_setting('reklam', 'ads_txt', '')) !== '' ? ['ok', __('ads.txt yayında'), __('/ads.txt adresinde.'), '/yonetim/reklamlar/ayar/'] : ['warn', __('ads.txt boş'), __('AdSense kazancı için ads.txt gerekir.'), '/yonetim/reklamlar/ayar/'];
    return $r;
}
route('GET', '/yonetim/', function () {
    require_mod(); $c = fn($sql, $p = []) => (int)val($sql, $p); $now = time();
    $reports = $c("SELECT COUNT(*) FROM reports WHERE state IN ('open','assigned')");
    $queue = $c("SELECT (SELECT COUNT(*) FROM threads WHERE state='moderated')+(SELECT COUNT(*) FROM posts WHERE state='moderated')+(SELECT COUNT(*) FROM users WHERE state='moderated')");
    $contact = is_admin() ? $c('SELECT COUNT(*) FROM contact_messages WHERE handled=0') : 0;
    $h = '<h1 class="page">' . __e('Yönetim panosu') . '</h1><p class="lead">' . __e('Hoş geldiniz, {ad}. İşte forumun şu anki durumu.', ['ad' => me()['username']]) . '</p><div class="tiles">';
    foreach ([[__('Üye'), $c('SELECT COUNT(*) FROM users'), ''], [__('Konu'), $c("SELECT COUNT(*) FROM threads WHERE state='visible'"), ''], [__('Mesaj'), $c("SELECT COUNT(*) FROM posts WHERE state='visible'"), ''],
              [__('Çevrimiçi (15 dk)'), $c('SELECT COUNT(*) FROM users WHERE last_seen>?', [$now - 900]), 'ok'], [__('Son 24 saat mesaj'), $c('SELECT COUNT(*) FROM posts WHERE created_at>?', [$now - 86400]), 'ok'],
              [__('Son 24 saat yeni üye'), $c('SELECT COUNT(*) FROM users WHERE joined_at>?', [$now - 86400]), 'ok'], [__('Açık şikâyet'), $reports, $reports ? 'bad' : ''], [__('Onay bekleyen'), $queue, $queue ? 'warn' : '']] as [$l, $n, $cls])
        $h .= '<div class="tile ' . $cls . '"><div class="l">' . e($l) . '</div><div class="n">' . num($n) . '</div></div>';
    $h .= '</div>';

    // bekleyen işler
    $todo = [];
    if ($reports) $todo[] = ['/yonetim/sikayetler/', __n('{n} açık şikâyet var', '{n} açık şikâyet var', $reports), 'bad'];
    if ($queue) $todo[] = ['/yonetim/onay/', __n('{n} içerik/üye onay bekliyor', '{n} içerik/üye onay bekliyor', $queue), 'warn'];
    if ($contact) $todo[] = ['/yonetim/iletisim/', __n('{n} yanıtlanmamış iletişim mesajı', '{n} yanıtlanmamış iletişim mesajı', $contact), 'warn'];
    $h .= '<div class="grid2"><section class="card"><div class="card-h">' . __e('Yapılacaklar') . '</div>';
    foreach ($todo as [$href, $t, $cls]) $h .= '<a class="todo ' . $cls . '" href="' . e($href) . '"><span>' . e($t) . '</span><span class="go">' . __e('Aç →') . '</span></a>';
    if (!$todo) $h .= '<div class="empty" style="padding:26px">🎉 ' . __e('Bekleyen iş yok. Her şey yolunda.') . '</div>';
    $h .= '</section>' . adm_chart(__('Günlük mesaj (son 30 gün)'), adm_daily('posts', 'created_at', 30, "state='visible'"), __('mesaj')) . '</div>';

    $h .= '<div class="grid2"><section class="card"><div class="card-h"><span>' . __e('Son kayıt olanlar') . '</span><a href="/yonetim/uyeler/">' . __e('Tümü') . '</a></div><table class="t"><tr><th>' . __e('Üye') . '</th><th>' . __e('Kayıt') . '</th><th>' . __e('Durum') . '</th></tr>';
    foreach (all('SELECT id,username,joined_at,state,is_banned FROM users ORDER BY id DESC LIMIT 6') as $u)
        $h .= '<tr><td><a href="/yonetim/uye/' . (int)$u['id'] . '/">' . e($u['username']) . '</a></td><td>' . e(fdatetime((int)$u['joined_at'])) . '</td><td>' . e($u['state']) . ($u['is_banned'] ? ' 🚫' : '') . '</td></tr>';
    $h .= '</table></section><section class="card"><div class="card-h"><span>' . __e('Son mesajlar') . '</span><a href="/yonetim/icerik/?tur=mesaj">' . __e('Tümü') . '</a></div><table class="t"><tr><th>' . __e('Mesaj') . '</th><th>' . __e('Yazar') . '</th><th>' . __e('Tarih') . '</th></tr>';
    foreach (all("SELECT p.id,p.username,p.created_at,p.message FROM posts p WHERE p.state='visible' ORDER BY p.id DESC LIMIT 6") as $p)
        $h .= '<tr><td><a href="' . e(url_post((int)$p['id'])) . '" target="_blank">' . e(BBCode::plain((string)$p['message'], 46) ?: __('(görsel / ek)')) . '</a></td><td>' . e($p['username']) . '</td><td>' . e(ago((int)$p['created_at'])) . '</td></tr>';
    $h .= '</table></section></div>';

    if (is_admin()) {
        $h .= '<div class="grid2"><section class="card checks"><div class="card-h">' . __e('Sistem kontrolleri') . ' <span class="hint">' . __e('canlıya almadan önce') . '</span></div>';
        foreach (admin_health_checks() as [$st, $t, $d, $href])
            $h .= '<div class="ck"><span class="i ' . $st . '">' . ($st === 'ok' ? '✓' : ($st === 'warn' ? '!' : '✕')) . '</span><div><b>' . ($href ? '<a href="' . e($href) . '">' . e($t) . '</a>' : e($t)) . '</b><div class="hint">' . e($d) . '</div></div></div>';
        $h .= '</section><section class="card"><div class="card-h">' . __e('Hızlı işlemler') . '</div><div class="card-b quick">'
            . '<a class="btn ghost" href="/yonetim/ayarlar/genel/">' . adm_icon('gear') . ' ' . __e('Genel ayarlar') . '</a><a class="btn ghost" href="/yonetim/duyuru/0/">' . adm_icon('megaphone') . ' ' . __e('Yeni duyuru') . '</a><a class="btn ghost" href="/yonetim/forum/0/">' . adm_icon('layers') . ' ' . __e('Yeni forum') . '</a><a class="btn ghost" href="/yonetim/gruplar/">' . adm_icon('shield') . ' ' . __e('İzinler') . '</a>'
            . '<a class="btn ghost" href="/yonetim/eklentiler/">' . adm_icon('plug') . ' ' . __e('Eklentiler') . '</a><a class="btn ghost" href="/yonetim/istatistik/">' . adm_icon('chart') . ' ' . __e('İstatistik') . '</a><a class="btn ghost" href="/yonetim/log/">' . adm_icon('log') . ' ' . __e('Günlük') . '</a>'
            . adm_btn('/yonetim/araclar/onbellek/', adm_icon('trash') . ' ' . __e('Önbelleği temizle'), [], 'ghost') . '</div></section></div>';
    }
    admin_page(N_('Pano'), $h);
});

// ---------------------------------------------------------------- şikâyetler
route('GET', '/yonetim/sikayetler/', function () {
    require_mod(); $st = get('durum', 'open');
    $rows = all("SELECT r.*, p.message, p.thread_id, t.title FROM reports r LEFT JOIN posts p ON p.id=r.post_id LEFT JOIN threads t ON t.id=p.thread_id
        WHERE " . ($st === 'all' ? '1' : "r.state IN ('open','assigned')") . " ORDER BY r.created_at DESC LIMIT 100");
    $h = '<h1 class="page">' . __e('Şikâyetler') . '</h1><p><a href="?durum=open">' . __e('Açık') . '</a> · <a href="?durum=all">' . __e('Tümü') . '</a></p><section class="card">';
    if (!$rows) $h .= '<div class="empty">' . __e('Şikâyet yok.') . '</div>';
    foreach ($rows as $r) {
        $h .= '<div class="alert-item"><b>' . e($r['title'] ?? __('(silinmiş)')) . '</b> — ' . __e('bildiren: {ad}', ['ad' => $r['username']]) . ' · ' . e(fdatetime((int)$r['created_at'])) . ' · <i>' . e($r['state']) . '</i>'
           . '<div>' . e(mb_substr($r['reason'], 0, 400)) . '</div><div class="hint">' . e(BBCode::plain((string)$r['message'], 200)) . '</div>'
           . '<div class="row" style="margin-top:6px"><a class="btn sm ghost" href="' . e(url_post((int)$r['post_id'])) . '">' . __e('Mesaja git') . '</a>';
        if (in_array($r['state'], ['open', 'assigned'], true)) foreach ([['resolved', __('Çözüldü')], ['rejected', __('Reddet')]] as [$s, $l])
            $h .= '<form method="post" action="/yonetim/sikayet/' . (int)$r['id'] . '/"><input type="hidden" name="_t" value="' . e(csrf_token()) . '"><input type="hidden" name="state" value="' . $s . '"><button class="btn sm">' . e($l) . '</button></form>';
        $h .= '</div></div>';
    }
    admin_page(N_('Şikâyetler'), $h . '</section>');
});
route('POST', '/yonetim/sikayet/(?<id>\d+)/', function (string $id) {
    csrf_check(); $u = require_mod(); $s = post('state') === 'rejected' ? 'rejected' : 'resolved';
    q('UPDATE reports SET state=?, resolved_by=?, resolved_at=? WHERE id=?', [$s, $u['id'], time(), (int)$id]);
    mod_log('report_' . $s, 'report', (int)$id); redirect('/yonetim/sikayetler/');
});

// ---------------------------------------------------------------- onay kuyruğu
route('GET', '/yonetim/onay/', function () {
    require_mod_cap('mod_approve'); $full = is_mod();            // grup izniyle girenler yalnız konu/mesaj bölümünü görür (üye başvurusu e-posta içerir)
    $th = all("SELECT * FROM threads WHERE state='moderated' ORDER BY created_at DESC LIMIT 50");
    $po = all("SELECT p.*, t.title FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.state='moderated' ORDER BY p.created_at DESC LIMIT 50");
    $us = $full ? all("SELECT * FROM users WHERE state='moderated' ORDER BY joined_at DESC LIMIT 50") : [];
    $f = fn($act, $id, $lbl, $cls = '') => '<form method="post" action="/yonetim/onay/' . $act . '/' . $id . '/" style="display:inline"><input type="hidden" name="_t" value="' . e(csrf_token()) . '"><button class="btn sm ' . $cls . '">' . e($lbl) . '</button></form> ';
    $h = '<h1 class="page">' . __e('Onay kuyruğu') . '</h1>';
    $h .= '<section class="card"><div class="card-h">' . __e('Konular') . '</div>' . (!$th ? '<div class="empty">' . __e('Yok') . '</div>' : '');
    foreach ($th as $t) $h .= '<div class="alert-item"><a href="' . e(url_thread($t)) . '">' . e($t['title']) . '</a> · ' . e($t['username']) . ' ' . $f('konu-onay', $t['id'], __('Onayla')) . $f('konu-red', $t['id'], __('Sil'), 'danger') . '</div>';
    $h .= '</section><section class="card"><div class="card-h">' . __e('Mesajlar') . '</div>' . (!$po ? '<div class="empty">' . __e('Yok') . '</div>' : '');
    foreach ($po as $p) $h .= '<div class="alert-item"><b>' . e($p['title']) . '</b> · ' . e($p['username']) . '<div class="hint">' . e(BBCode::plain($p['message'], 200)) . '</div>' . $f('mesaj-onay', $p['id'], __('Onayla')) . $f('mesaj-red', $p['id'], __('Sil'), 'danger') . '</div>';
    $h .= '</section>';
    if ($full) {
        $h .= '<section class="card"><div class="card-h">' . __e('Üyeler') . '</div>' . (!$us ? '<div class="empty">' . __e('Yok') . '</div>' : '');
        foreach ($us as $x) $h .= '<div class="alert-item">' . e($x['username']) . ' · ' . e($x['email']) . ' ' . $f('uye-onay', $x['id'], __('Onayla')) . $f('uye-red', $x['id'], __('Reddet'), 'danger') . '</div>';
        $h .= '</section>';
    }
    admin_page(N_('Onay kuyruğu'), $h);
});
foreach (['konu-onay', 'konu-red', 'mesaj-onay', 'mesaj-red', 'uye-onay', 'uye-red'] as $act) {
    route('POST', '/yonetim/onay/' . $act . '/(?<id>\d+)/', function (string $id) use ($act) {
        csrf_check(); require_login(); $id = (int)$id;
        if (!(str_starts_with($act, 'uye-') ? is_mod() : mod_can('mod_approve'))) forbid();            // üye başvurusu yalnız moderatör; konu/mesaj onayı grup izniyle de olur
        $only = is_mod() ? '' : " AND state='moderated'";                                              // grup izniyle yalnızca onay bekleyen kayıt işlenir (herhangi bir mesajı silemez)
        switch ($act) {
            case 'konu-onay': q("UPDATE threads SET state='visible' WHERE id=?$only", [$id]); if ($t = one('SELECT node_id FROM threads WHERE id=?', [$id])) recount_node((int)$t['node_id']); break;
            case 'konu-red': q("UPDATE threads SET state='deleted', deleted_by=?, deleted_at=?, delete_reason=? WHERE id=?$only", [me()['id'], time(), __('Onay kuyruğunda reddedildi'), $id]); break;
            case 'mesaj-onay': q("UPDATE posts SET state='visible' WHERE id=?$only", [$id]); if ($p = one('SELECT thread_id,user_id FROM posts WHERE id=?', [$id])) { recount_thread((int)$p['thread_id']); recount_user((int)$p['user_id']); $nid = (int)val('SELECT node_id FROM threads WHERE id=?', [$p['thread_id']]); recount_node($nid); } break;
            case 'mesaj-red': q("UPDATE posts SET state='deleted', deleted_by=?, deleted_at=?, delete_reason=? WHERE id=?$only", [me()['id'], time(), __('Onay kuyruğunda reddedildi'), $id]); break;
            case 'uye-onay': q("UPDATE users SET state='valid' WHERE id=?", [$id]); break;
            case 'uye-red': q("UPDATE users SET state='rejected' WHERE id=?", [$id]); break;
        }
        mod_log($act, '', $id); redirect('/yonetim/onay/');
    });
}

// ---------------------------------------------------------------- üyeler
route('GET', '/yonetim/uyeler/', function () {
    require_mod(); $qs = get('q'); $w = '1'; $p = [];
    if ($qs !== '') {       // kullanıcı adı, e-posta, numara ya da özel alanlar (ad-soyad, cep numarası …)
        $w = '(username_lc LIKE ? OR email LIKE ? OR id=? OR id IN (SELECT v.user_id FROM user_field_values v JOIN user_fields f ON f.id=v.field_id WHERE f.type IN (\'text\',\'number\') AND v.value LIKE ?))';
        $p = ['%' . mb_strtolower($qs) . '%', '%' . $qs . '%', ctype_digit($qs) ? (int)$qs : 0, '%' . $qs . '%'];
    }
    $rows = all("SELECT * FROM users WHERE $w ORDER BY id DESC LIMIT 60", $p);
    $h = '<h1 class="page">' . __e('Üyeler') . '</h1><form class="row" style="margin-bottom:12px"><input name="q" value="' . e($qs) . '" placeholder="' . __e('Ad, e-posta, ad-soyad veya telefon') . '" style="max-width:360px"><button class="btn">' . __e('Ara') . '</button></form><section class="card"><table class="t"><tr><th>' . __e('Üye') . '</th><th>' . __e('E-posta') . '</th><th>' . __e('Durum') . '</th><th>' . __e('Mesaj') . '</th><th></th></tr>';
    foreach ($rows as $r) $h .= '<tr><td><a href="' . e(url_user($r)) . '">' . e($r['username']) . '</a></td><td>' . e($r['email']) . '</td><td>' . e($r['state']) . ($r['is_banned'] ? ' 🚫' : '') . ($r['is_admin'] ? ' ★' : '') . '</td><td>' . (int)$r['message_count'] . '</td><td><a href="/yonetim/uye/' . (int)$r['id'] . '/">' . __e('Yönet') . '</a></td></tr>';
    admin_page(N_('Üyeler'), $h . '</table></section>');
});
route('GET', '/yonetim/uye/(?<id>\d+)/', function (string $id) {
    require_mod(); $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: not_found();
    $groups = all('SELECT * FROM groups_ ORDER BY id'); $tk = e(csrf_token());
    $h = '<h1 class="page">' . e($u['username']) . '</h1><p class="hint">' . e($u['email']) . ' · ' . __e('kayıt {tarih}', ['tarih' => fdate((int)$u['joined_at'])]) . ' · ' . e(__n('{n} mesaj', '{n} mesaj', (int)$u['message_count'])) . ' · ' . __e('uyarı puanı {n}', ['n' => (int)$u['warning_points']]) . '</p>';
    $h .= '<section class="card"><div class="card-b"><form method="post" class="form"><input type="hidden" name="_t" value="' . $tk . '"><input type="hidden" name="act" value="kaydet">';
    $h .= '<label>' . __e('Grup') . '</label><select name="group_id">';
    foreach ($groups as $g) {
        if ((int)$g['id'] === 1) continue;
        if (!is_admin() && in_array((int)$g['id'], [3, 4], true) && (int)$g['id'] !== (int)$u['group_id']) continue;         // yönetici / moderatör gruplarına atama yalnızca yönetici (yetki yükseltmeyi önler)
        $h .= '<option value="' . (int)$g['id'] . '"' . ($g['id'] == $u['group_id'] ? ' selected' : '') . '>' . e(__((string)$g['title'])) . '</option>';
    }
    $h .= '</select><label>' . __e('Özel unvan') . '</label><input name="title" value="' . e($u['title']) . '">';
    if (is_admin()) $h .= '<label>' . __e('E-posta') . '</label><input name="email" type="email" value="' . e($u['email']) . '"><label><input type="checkbox" name="is_mod" value="1" style="width:auto" ' . ($u['is_mod'] ? 'checked' : '') . '> ' . __e('Moderatör') . '</label><label><input type="checkbox" name="is_admin" value="1" style="width:auto" ' . ($u['is_admin'] ? 'checked' : '') . '> ' . __e('Yönetici') . '</label>';
    $h .= '<div style="margin-top:12px"><button class="btn">' . __e('Kaydet') . '</button></div></form></div></section>';
    $h .= '<div class="row">';
    $h .= '<form method="post"><input type="hidden" name="_t" value="' . $tk . '"><input type="hidden" name="act" value="' . ($u['is_banned'] ? 'yasak-kaldir' : 'yasakla') . '">' . (!$u['is_banned'] ? '<input name="reason" placeholder="' . __e('Gerekçe') . '" style="display:inline;width:220px"> ' : '') . '<button class="btn ' . ($u['is_banned'] ? '' : 'danger') . '">' . ($u['is_banned'] ? __e('Yasağı kaldır') : __e('Yasakla')) . '</button></form>';
    $h .= '<a class="btn warn" href="/yonetim/uyar/' . (int)$u['id'] . '/">' . __e('Uyar') . '</a></div>';
    $fvals = user_field_values((int)$u['id']); $frows = (!empty($u['dob']) ? '<dt>' . __e('Doğum tarihi') . '</dt><dd>' . e(fdate((int)strtotime((string)$u['dob']))) . '</dd>' : '');
    foreach (user_fields() as $uf) if (($fvals[(int)$uf['id']] ?? '') !== '') $frows .= '<dt>' . e($uf['title']) . '</dt><dd>' . field_display($uf, $fvals[(int)$uf['id']]) . '</dd>';
    if ($frows) $h .= '<section class="card" style="margin-top:16px"><div class="card-h">' . __e('Profil alanları (kayıtta girilenler)') . '</div><div class="card-b"><dl class="kv">' . $frows . '</dl></div></section>';
    $wr = all('SELECT * FROM warnings WHERE user_id=? ORDER BY created_at DESC LIMIT 20', [$u['id']]);
    if ($wr) { $h .= '<section class="card" style="margin-top:16px"><div class="card-h">' . __e('Uyarılar') . '</div>'; foreach ($wr as $w) $h .= '<div class="alert-item"><b>' . e($w['title']) . '</b> · ' . e(__n('{n} puan', '{n} puan', (int)$w['points'])) . ' · ' . e(fdate((int)$w['created_at'])) . '<div class="hint">' . e($w['notes']) . '</div></div>'; $h .= '</section>'; }
    admin_page(N_('Üye yönetimi'), $h);
});
route('POST', '/yonetim/uye/(?<id>\d+)/', function (string $id) {
    csrf_check(); $me = require_mod(); $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: not_found();
    if ($u['is_admin'] && !is_admin()) forbid();
    switch (post('act')) {
        case 'kaydet':
            // GÜVENLİK (yetki yükseltme): moderatör (yönetici olmayan) başka bir moderatörün/yöneticinin kaydını düzenleyemez ve kimseyi Yönetici(3)/Moderatör(4) grubuna alamaz
            if (!is_admin() && ($u['is_mod'] || $u['is_admin'])) { flash(__('Yönetici ve moderatör hesaplarını yalnızca yönetici düzenleyebilir.'), 'err'); break; }
            $g = (int)post('group_id'); if (!val('SELECT 1 FROM groups_ WHERE id=?', [$g])) $g = (int)$u['group_id'];
            if (!is_admin() && in_array($g, [3, 4], true) && $g !== (int)$u['group_id']) { flash(__('Yönetici ve Moderatör gruplarına atamayı yalnızca yönetici yapabilir.'), 'err'); break; }
            $f = ['group_id' => $g, 'title' => mb_substr(post('title'), 0, 100)];
            if (is_admin()) { $f += ['is_mod' => post('is_mod') === '1' ? 1 : 0, 'is_admin' => post('is_admin') === '1' ? 1 : 0];
                if (filter_var(post('email'), FILTER_VALIDATE_EMAIL)) $f['email'] = post('email'); }
            $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($f)));
            q("UPDATE users SET $set WHERE id=?", array_merge(array_values($f), [$u['id']])); flash(__('Üye güncellendi.')); break;
        case 'yasakla':
            if ($u['is_admin'] || $u['id'] == $me['id'] || ($u['is_mod'] && !is_admin())) { flash(__('Bu üye yasaklanamaz.'), 'err'); break; }          // moderatörü yalnızca yönetici yasaklar (diğer yasaklama yolları ile aynı kural)
            q('UPDATE users SET is_banned=1 WHERE id=?', [$u['id']]);
            q('REPLACE INTO bans (user_id,by_user_id,reason,created_at) VALUES (?,?,?,?)', [$u['id'], $me['id'], mb_substr(post('reason'), 0, 250), time()]); flash(__('Üye yasaklandı.')); break;
        case 'yasak-kaldir': q('UPDATE users SET is_banned=0 WHERE id=?', [$u['id']]); q('DELETE FROM bans WHERE user_id=?', [$u['id']]); flash(__('Yasak kaldırıldı.')); break;
    }
    mod_log('user_' . post('act'), 'user', (int)$u['id'], $u['username']); redirect('/yonetim/uye/' . (int)$u['id'] . '/');
});
// Eski yönetim uyarı sayfası: uyarı formu artık XenForo'daki gibi ön yüzde (app/routes_x_uyari.php). Eski bağlantılar/yer imleri yeni forma gider.
route('GET', '/yonetim/uyar/(?<id>\d+)/', function (string $id) {
    require_mod_cap('mod_warn'); $mp = (int)get('mesaj');
    redirect($mp ? '/posts/' . $mp . '/warn/' : '/members/' . (int)$id . '/warn/');
});

// ---------------------------------------------------------------- forum yönetimi (yönetici)
route('GET', '/yonetim/forumlar/', function () {
    require_admin(); $rows = all('SELECT * FROM nodes ORDER BY parent_id, display_order, id'); $tk = e(csrf_token());
    $name = array_column($rows, 'title', 'id');
    $h = '<h1 class="page">' . __e('Forum yönetimi') . '</h1><section class="card"><table class="t"><tr><th>#</th><th>' . __e('Başlık') . '</th><th>' . __e('Tür') . '</th><th>' . __e('Üst') . '</th><th>' . __e('Sıra') . '</th><th>' . __e('Konu') . '</th><th></th></tr>';
    foreach ($rows as $r) $h .= '<tr><td>' . (int)$r['id'] . '</td><td>' . e($r['title']) . '</td><td>' . e($r['type']) . '</td><td>' . e($name[$r['parent_id']] ?? '—') . '</td><td>' . (int)$r['display_order'] . '</td><td>' . (int)$r['thread_count'] . '</td><td><a href="/yonetim/forum/' . (int)$r['id'] . '/">' . __e('Düzenle') . '</a></td></tr>';
    $h .= '</table></section><a class="btn" href="/yonetim/forum/0/">+ ' . __e('Yeni forum / kategori') . '</a>';
    admin_page(N_('Forumlar'), $h);
});
route('GET', '/yonetim/forum/(?<id>\d+)/', function (string $id) {
    require_admin(); $n = (int)$id ? (node_get((int)$id) ?: not_found()) : ['id' => 0, 'parent_id' => 0, 'type' => 'forum', 'title' => '', 'description' => '', 'display_order' => 0, 'allow_posting' => 1, 'moderate_threads' => 0, 'moderate_replies' => 0, 'slug' => '', 'link_url' => ''];
    $all = all("SELECT id,title FROM nodes WHERE type IN ('category','forum') ORDER BY title");
    $h = '<h1 class="page">' . ($n['id'] ? __e('Forumu düzenle') : __e('Yeni forum / kategori')) . '</h1><form method="post" class="form"><input type="hidden" name="_t" value="' . e(csrf_token()) . '">'
       . '<label>' . __e('Başlık') . '</label><input name="title" value="' . e($n['title']) . '" required><label>' . __e('Açıklama') . '</label><textarea name="description" style="min-height:70px">' . e($n['description']) . '</textarea>'
       . '<label>' . __e('Tür') . '</label><select name="type">';
    foreach (['category' => __('Kategori'), 'forum' => __('Forum'), 'link' => __('Bağlantı')] as $k => $l) $h .= '<option value="' . $k . '"' . ($n['type'] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    $h .= '</select><label>' . __e('Üst düğüm') . '</label><select name="parent_id"><option value="0">— (' . __e('en üst') . ')</option>';
    foreach ($all as $a) if ($a['id'] != $n['id']) $h .= '<option value="' . (int)$a['id'] . '"' . ($a['id'] == $n['parent_id'] ? ' selected' : '') . '>' . e($a['title']) . '</option>';
    $h .= '</select><label>' . __e('Sıra') . '</label><input name="display_order" type="number" value="' . (int)$n['display_order'] . '" style="max-width:120px"><label>' . __e('Bağlantı adresi (yalnız "Bağlantı" türü)') . '</label><input name="link_url" value="' . e($n['link_url']) . '">'
        . '<label><input type="checkbox" name="allow_posting" value="1" style="width:auto" ' . ($n['allow_posting'] ? 'checked' : '') . '> ' . __e('Yeni konu açılabilir') . '</label>'
        . '<label><input type="checkbox" name="moderate_threads" value="1" style="width:auto" ' . ($n['moderate_threads'] ? 'checked' : '') . '> ' . __e('Yeni konular onay beklesin') . '</label>'
        . '<label><input type="checkbox" name="moderate_replies" value="1" style="width:auto" ' . ($n['moderate_replies'] ? 'checked' : '') . '> ' . __e('Yeni yanıtlar onay beklesin') . '</label>'
        . '<div class="row" style="margin-top:14px"><button class="btn">' . __e('Kaydet') . '</button></div></form>';
    admin_page(N_('Forum'), $h);
});
route('POST', '/yonetim/forum/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; $title = mb_substr(post('title'), 0, 200);
    if ($title === '') { flash(__('Başlık gerekli.'), 'err'); redirect("/yonetim/forum/$id/"); }
    $type = in_array(post('type'), ['category', 'forum', 'link'], true) ? post('type') : 'forum';
    $f = ['title' => $title, 'description' => post('description'), 'type' => $type, 'parent_id' => (int)post('parent_id'), 'display_order' => (int)post('display_order'),
          'link_url' => admin_link_ok(post('link_url')), 'allow_posting' => post('allow_posting') === '1' ? 1 : 0, 'moderate_threads' => post('moderate_threads') === '1' ? 1 : 0, 'moderate_replies' => post('moderate_replies') === '1' ? 1 : 0];
    if ($f['parent_id'] === $id) $f['parent_id'] = 0;
    if ($id) { $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($f))); q("UPDATE nodes SET $set WHERE id=?", array_merge(array_values($f), [$id])); }
    else { $f['id'] = (int)val('SELECT COALESCE(MAX(id),0)+1 FROM nodes'); $f['slug'] = slugify($title); insert('nodes', $f); $id = $f['id']; }
    mod_log('node_save', 'node', $id, $title); flash(__('Kaydedildi.')); redirect('/yonetim/forumlar/');
});

// ---------------------------------------------------------------- sayfalar ve menü
route('GET', '/yonetim/sayfalar/', function () {
    require_admin(); $rows = all('SELECT * FROM pages ORDER BY title');
    $h = '<h1 class="page">' . __e('Sayfalar') . '</h1><section class="card">';
    foreach ($rows as $r) $h .= '<div class="alert-item"><b>' . e($r['title']) . '</b> <span class="hint">/' . e($r['slug']) . '/</span> <a href="/yonetim/sayfa/' . (int)$r['id'] . '/">' . __e('Düzenle') . '</a></div>';
    admin_page(N_('Sayfalar'), $h . (!$rows ? '<div class="empty">' . __e('Sayfa yok.') . '</div>' : '') . '</section><a class="btn" href="/yonetim/sayfa/0/">+ ' . __e('Yeni sayfa') . '</a>');
});
route('GET', '/yonetim/sayfa/(?<id>\d+)/', function (string $id) {
    require_admin(); $p = (int)$id ? (one('SELECT * FROM pages WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'slug' => '', 'title' => '', 'body' => '', 'published' => 1];
    $h = '<h1 class="page">' . ($p['id'] ? __e('Sayfayı düzenle') : __e('Yeni sayfa')) . '</h1><form method="post" class="form wide"><input type="hidden" name="_t" value="' . e(csrf_token()) . '">'
       . '<label>' . __e('Başlık') . '</label><input name="title" value="' . e($p['title']) . '" required><label>' . __e('Adres (ör: kurallar)') . '</label><input name="slug" value="' . e($p['slug']) . '" required pattern="[a-z0-9-]+">'
       . '<label>' . __e('İçerik (BBCode)') . '</label><textarea name="body" style="min-height:260px">' . e($p['body']) . '</textarea><label><input type="checkbox" name="published" value="1" style="width:auto" ' . ($p['published'] ? 'checked' : '') . '> ' . __e('Yayında') . '</label>'
       . '<div style="margin-top:12px"><button class="btn">' . __e('Kaydet') . '</button></div></form>';
    admin_page(N_('Sayfa'), $h);
});
route('POST', '/yonetim/sayfa/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $slug = preg_replace('~[^a-z0-9-]~', '', strtolower(post('slug')));
    $f = ['slug' => $slug, 'title' => post('title'), 'body' => (string)($_POST['body'] ?? ''), 'published' => post('published') === '1' ? 1 : 0, 'updated_at' => time()];
    if ((int)$id) { $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($f))); q("UPDATE pages SET $set WHERE id=?", array_merge(array_values($f), [(int)$id])); } else insert('pages', $f);
    mod_log('page_save', 'page', (int)$id, $slug); flash(__('Sayfa kaydedildi.')); redirect('/yonetim/sayfalar/');
});
route('GET', '/s/(?<slug>[a-z0-9-]+)/', function (string $slug) {
    $p = one('SELECT * FROM pages WHERE slug=? AND published=1', [$slug]) ?: not_found();
    render('page', ['page' => $p, 'title' => $p['title'] . ' — ' . setting('board_title')]);
});
route('GET', '/yonetim/menu/', function () {
    require_admin(); $rows = all('SELECT * FROM nav_items ORDER BY display_order,id'); $tk = e(csrf_token());
    $h = '<h1 class="page">' . __e('Menü') . '</h1><section class="card"><table class="t"><tr><th>' . __e('Etiket') . '</th><th>' . __e('Adres') . '</th><th>' . __e('Sıra') . '</th><th></th></tr>';
    foreach ($rows as $r) $h .= '<tr><td>' . e($r['label']) . '</td><td>' . e($r['url']) . '</td><td>' . (int)$r['display_order'] . '</td><td><form method="post" action="/yonetim/menu/sil/' . (int)$r['id'] . '/"><input type="hidden" name="_t" value="' . $tk . '"><button class="btn sm danger">' . __e('Sil') . '</button></form></td></tr>';
    $h .= '</table></section><form method="post" class="form"><input type="hidden" name="_t" value="' . $tk . '"><label>' . __e('Etiket') . '</label><input name="label" required><label>' . __e('Adres') . '</label><input name="url" required placeholder="/s/hakkimizda/"><label>' . __e('Sıra') . '</label><input name="display_order" type="number" value="10" style="max-width:120px"><div style="margin-top:12px"><button class="btn">' . __e('Ekle') . '</button></div></form>';
    admin_page(N_('Menü'), $h);
});
/** Yönetimden girilen bağlantı (menü, forum bağlantısı): yalnızca site içi yol (/…), http(s) adres ya da mailto; javascript:/data: gibi şemalar boşa çevrilir (kurcalanmış yönetici hesabının tüm ziyaretçilere betik sokmasını zorlaştırır). */
function admin_link_ok(string $u): string
{
    $u = trim((string)preg_replace('~[\x00-\x1f\x7f]+~', '', $u));
    if ($u === '' || str_contains($u, '\\') || str_starts_with($u, '//')) return '';
    return preg_match('~^(?:/|https?://|mailto:)~i', $u) ? mb_substr($u, 0, 250) : '';
}
route('POST', '/yonetim/menu/', function () {
    csrf_check(); require_admin(); $url = admin_link_ok(post('url'));
    if ($url === '') { flash(__('Adres «/yol», «https://…» ya da «mailto:…» ile başlamalı.'), 'err'); redirect('/yonetim/menu/'); }
    insert('nav_items', ['label' => mb_substr(post('label'), 0, 100), 'url' => $url, 'display_order' => (int)post('display_order')]); redirect('/yonetim/menu/');
});
route('POST', '/yonetim/menu/sil/(?<id>\d+)/', function (string $id) { csrf_check(); require_admin(); q('DELETE FROM nav_items WHERE id=?', [(int)$id]); redirect('/yonetim/menu/'); });

route('GET', '/yonetim/log/', function () {
    require_admin(); $rows = all('SELECT l.*, u.username FROM mod_log l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 200');
    $h = '<h1 class="page">' . __e('Yönetim günlüğü') . '</h1><section class="card"><table class="t"><tr><th>' . __e('Tarih') . '</th><th>' . __e('Kullanıcı') . '</th><th>' . __e('İşlem') . '</th><th>' . __e('Ayrıntı') . '</th></tr>';
    foreach ($rows as $r) $h .= '<tr><td>' . e(fdatetime((int)$r['created_at'])) . '</td><td>' . e($r['username'] ?? '') . '</td><td>' . e($r['action']) . '</td><td>' . e($r['detail']) . '</td></tr>';
    admin_page(N_('Günlük'), $h . '</table></section>');
});

// ---------------------------------------------------------------- eklenti yönetimi (yönetici)
route('GET', '/yonetim/eklentiler/', function () {
    require_admin(); $found = plugins_discover(); $db = array_column(all('SELECT * FROM plugins'), null, 'slug'); $tk = e(csrf_token());
    $h = '<h1 class="page">' . __e('Eklentiler') . '</h1><p class="lead">' . __h('Eklentiler {klasor} klasöründen yüklenir. Kurulum, veritabanı tablolarını oluşturur; etkinleştirince çalışmaya başlar.', ['klasor' => '<code>plugins/&lt;ad&gt;/</code>']) . '</p><section class="card">';
    if (!$found) $h .= '<div class="empty">' . __e('Henüz eklenti yok.') . '</div>';
    foreach ($found as $slug => $m) {
        $row = $db[$slug] ?? null; $on = $row && (int)$row['enabled'] === 1;
        $btn = fn($act, $lbl, $cls = '') => '<form method="post" action="/yonetim/eklentiler/' . e($slug) . '/' . $act . '/" style="display:inline"><input type="hidden" name="_t" value="' . $tk . '"><button class="btn sm ' . $cls . '">' . e($lbl) . '</button></form> ';
        $h .= '<div class="alert-item"><b>' . e(__($m['name'])) . '</b> <span class="hint">v' . e($m['version']) . ' · ' . e($m['author']) . '</span>'
           . ($on ? ' <span class="prefix green">' . __e('Etkin') . '</span>' : ($row ? ' <span class="prefix">' . __e('Kapalı') . '</span>' : ' <span class="prefix orange">' . __e('Kurulu değil') . '</span>'))
           . '<div class="hint">' . e(__($m['description'])) . '</div><div style="margin-top:6px">'
           . (!$row ? $btn('kur', __('Kur')) : ($on ? $btn('kapat', __('Kapat'), 'ghost') : $btn('ac', __('Etkinleştir')))) . '</div></div>';
    }
    admin_page(N_('Eklentiler'), $h . '</section>');
});
foreach (['kur', 'ac', 'kapat'] as $act) {
    route('POST', '/yonetim/eklentiler/(?<slug>[a-z0-9_-]+)/' . $act . '/', function (string $slug) use ($act) {
        csrf_check(); require_admin(); $found = plugins_discover(); if (!isset($found[$slug])) not_found();
        try {
            if ($act === 'kur') { plugin_install($slug); q('UPDATE plugins SET enabled=1 WHERE slug=?', [$slug]); flash(__('Eklenti kuruldu ve etkinleştirildi.')); }
            elseif ($act === 'ac') { q('UPDATE plugins SET enabled=1 WHERE slug=?', [$slug]); flash(__('Eklenti etkinleştirildi.')); }
            else { q('UPDATE plugins SET enabled=0 WHERE slug=?', [$slug]); flash(__('Eklenti kapatıldı.')); }
        } catch (Throwable $e) { flash(__('Eklenti işlemi başarısız: {hata}', ['hata' => $e->getMessage()]), 'err'); }
        page_cache_bump(); mod_log('plugin_' . $act, 'plugin', 0, $slug); redirect('/yonetim/eklentiler/');
    });
}
