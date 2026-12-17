<?php
declare(strict_types=1);
/**
 * YBS Forum kurulum kitaplığı — web sihirbazı (public/kur/index.php) ve komut satırı (tools/kur_cli.php) ORTAK kullanır.
 * Yalnızca kurulum öncesinde çalışır: config.php ya da storage/kurulum.kilit varsa kur_install() reddeder.
 * Güvenlik: DSN parçaları sıkı doğrulanır (DSN enjeksiyonu yok), parolalar günlüğe/çıktıya yazılmaz, yönetici parolası bcrypt, yapılandırma dosyası 0640 ve atomik yazılır,
 * hata olursa BU kurulumun oluşturduğu tablolar geri alınır (veritabanı kurulum başında boş olmak zorunda), kurulum tamamlanınca kilit konur.
 * ÇOK DİLLİ: sihirbaz Türkçe ya da İngilizce çalışır (ilk adımda seçilir). Metinler __() ile çevrilir (config.php/veritabanı yokken de: app/lib/i18n.php çekirdeksiz kipte çalışır);
 * seçilen dil `lang_default` ayarı olarak yazılır ve tohum veriler (grup/ödül/uyarı adları, yardım ve yasal sayfalar, karşılama konusu) o dilde üretilir (db/seed.php, db/seed_pages.php).
 */
require_once dirname(__DIR__) . '/lib/i18n.php';

const KUR_MIN_PHP = '8.1.0';

function kur_root(): string { return dirname(__DIR__, 2); }
function kur_version(): string { $f = kur_root() . '/VERSION'; return is_file($f) ? trim((string)file_get_contents($f)) : '1.0.0'; }
function kur_config_path(array $in = []): string { return (string)($in['config_path'] ?? kur_root() . '/config.php'); }
function kur_storage_dir(array $in = []): string { return rtrim((string)($in['storage_dir'] ?? kur_root() . '/storage'), '/'); }
/** Kurulu mu? (yapılandırma ya da kilit dosyası var) */
function kur_installed(array $in = []): bool { return is_file(kur_config_path($in)) || is_file(kur_storage_dir($in) . '/kurulum.kilit'); }
function kur_random(int $bytes = 32): string { return bin2hex(random_bytes($bytes)); }
/** Hata iletisini kullanıcıya göstermeden önce sadeleştirir (yol/parola sızdırmaz). */
function kur_clean_err(Throwable $e): string
{
    $m = preg_replace('~\s+~', ' ', $e->getMessage()) ?? '';
    $m = preg_replace('~/[\w./ -]{6,}~', '…', $m) ?? $m;
    return mb_substr($m, 0, 220);
}

// ================================================================ dil (kurulum öncesi: veritabanı yok)
/** Sihirbazın dilleri: yalnız yerleşik diller (kurulumdan önce yüklenmiş paket yoktur): ['tr' => 'Türkçe', 'en' => 'English']. */
function kur_langs(): array { return array_map(fn(array $m): string => (string)$m['native'], lang_builtin()); }
function kur_lang_ok(string $c): bool { return isset(lang_builtin()[$c]); }
/** Dil depolama klasörünü (derlenmiş sözlük önbelleği) kurulumun storage'ına yönlendirir. */
function kur_lang_boot(array $in = []): void { $GLOBALS['YBS_I18N_STORAGE'] = kur_storage_dir($in); }
/** Sihirbaz dilini etkinleştirir (geçersizse Türkçe); __() bu istek boyunca bu dilde çalışır. Döner: etkin kod. */
function kur_lang_set(string $code): string { $code = kur_lang_ok($code) ? $code : LANG_BASE; $GLOBALS['YBS_LANG_FIX'] = $code; return $code; }
/** Tarayıcı dilinden (Accept-Language) önerilen kurulum dili; eşleşme yoksa Türkçe. */
function kur_lang_detect(): string { return lang_from_header(lang_builtin()) ?? LANG_BASE; }
/** Kurulumda `settings` tablosuna YAZILAN metin ayarlarının Türkçe kaynakları (Türkçe için şema varsayılanı zaten aynıdır → yazılmaz; diğer dillerde çevirisi yazılır). settings_schema.php varsayılanlarıyla AYNI olmalıdır (tools/dil_test.php denetler). */
function kur_text_defaults(): array
{
    return ['maintenance_message' => N_('Forumumuz kısa bir bakım çalışması nedeniyle geçici olarak kapalıdır. Lütfen daha sonra tekrar deneyin.'),
        'cookie_text' => N_('Bu site, oturumunuzu sürdürmek ve deneyiminizi iyileştirmek için çerezler kullanır. Zorunlu olmayan çerezler yalnızca onayınızla yüklenir.'),
        'mail_footer' => N_('Bu e-postayı forum bildirim ayarlarınız nedeniyle aldınız.')];
}

/** Gereksinimler: [satırlar [[ad, durum ok|warn|bad, açıklama]…], zorunlular tamam mı]. */
function kur_requirements(array $in = []): array
{
    $r = []; $ok = true;
    $add = function (string $ad, string $durum, string $acik) use (&$r, &$ok): void { $r[] = [$ad, $durum, $acik]; if ($durum === 'bad') $ok = false; };
    $phpOk = version_compare(PHP_VERSION, KUR_MIN_PHP, '>=');
    $add(__('PHP sürümü'), $phpOk ? 'ok' : 'bad', PHP_VERSION . ($phpOk ? '' : ' — ' . __('en az {s} gerekir (8.2 veya üstü önerilir)', ['s' => KUR_MIN_PHP])));
    foreach (['pdo_mysql' => __('MySQL/MariaDB bağlantısı'), 'mbstring' => __('Çok baytlı (UTF-8) karakter işleme'), 'json' => 'JSON', 'ctype' => __('Karakter türü denetimi'), 'fileinfo' => __('Dosya türü denetimi'), 'openssl' => __('Şifreleme ve güvenli bağlantılar'), 'session' => __('Oturumlar')] as $ext => $ne)
        $add(__('Eklenti: {ad}', ['ad' => $ext]), extension_loaded($ext) ? 'ok' : 'bad', $ne);
    if (extension_loaded('gd')) {
        $i = function_exists('gd_info') ? gd_info() : [];
        $add(__('Eklenti: {ad}', ['ad' => 'gd']), 'ok', __('Resim işleme (avatar, ek temizleme)'));
        foreach (['JPEG Support' => 'JPEG', 'PNG Support' => 'PNG'] as $k => $n) if (empty($i[$k])) $add(__('GD: {ad} desteği', ['ad' => $n]), 'bad', __('{ad} resimleri işlenemez', ['ad' => $n]));
        if (empty($i['WebP Support'])) $add(__('GD: {ad} desteği', ['ad' => 'WebP']), 'warn', __('İsteğe bağlı; WebP resimler yeniden kodlanamaz'));
    } else $add(__('Eklenti: {ad}', ['ad' => 'gd']), 'bad', __('Avatar ve ek resim işleme için gerekli'));
    $add(__('Eklenti: {ad}', ['ad' => 'curl']), extension_loaded('curl') ? 'ok' : 'warn', __('Google/Facebook ile giriş ve yapay zekâ özeti için önerilir'));
    $root = dirname(kur_config_path($in));
    $add(__('Yazma izni: yapılandırma klasörü'), is_writable($root) ? 'ok' : 'bad', __('config.php burada oluşturulur: {yol}', ['yol' => $root]));
    $st = kur_storage_dir($in); if (!is_dir($st)) @mkdir($st, 0750, true);
    $add(__('Yazma izni: storage klasörü'), is_dir($st) && is_writable($st) ? 'ok' : 'bad', __('Ekler, avatarlar, önbellek, günlükler, oturumlar: {yol}', ['yol' => $st]));
    $add(__('Dosya yükleme'), ini_get('file_uploads') ? 'ok' : 'bad', __('php.ini file_uploads açık olmalı'));
    $ml = (string)ini_get('memory_limit'); $mb = $ml === '-1' ? 9999 : (int)$ml * (stripos($ml, 'g') !== false ? 1024 : (stripos($ml, 'k') !== false ? 0.001 : 1));
    $add(__('Bellek sınırı'), $mb >= 128 ? 'ok' : 'warn', $ml . ($mb >= 128 ? '' : ' — ' . __('128M ve üzeri önerilir (resim işleme)')));
    $add(__('Yükleme boyutu'), 'ok', __('upload_max_filesize={a}, post_max_size={b} (forumdaki ek sınırı Yönetim → Ayarlar’dan, bunları aşamaz)', ['a' => (string)ini_get('upload_max_filesize'), 'b' => (string)ini_get('post_max_size')]));
    $dr = (string)($_SERVER['DOCUMENT_ROOT'] ?? ''); $pub = realpath(kur_root() . '/public') ?: '';
    if ($dr !== '' && $pub !== '' && PHP_SAPI !== 'cli') $add(__('Site kök dizini'), realpath($dr) === $pub ? 'ok' : 'warn', realpath($dr) === $pub ? __('public/ klasörü') : __('Site kökü public/ klasörü olmalı; aksi halde config.php, db/ ve storage/ internetten erişilebilir olur! (rehber: deploy/GUVENLIK.md)'));
    return [$r, $ok];
}

/** Veritabanı alanlarını doğrular; hata iletisi ya da null. DSN enjeksiyonunu engeller. */
function kur_validate_db(array $db): ?string
{
    $host = trim((string)($db['host'] ?? '')); $port = (int)($db['port'] ?? 3306); $name = (string)($db['name'] ?? ''); $user = (string)($db['user'] ?? '');
    if ($host === '' || !preg_match('~^(?:/[A-Za-z0-9._/-]{1,200}|[A-Za-z0-9][A-Za-z0-9._:-]{0,120})$~', $host)) return __('Veritabanı sunucusu geçersiz (örnek: localhost, 127.0.0.1 ya da soket yolu).');
    if ($port < 1 || $port > 65535) return __('Port 1–65535 arasında olmalı.');
    if (!preg_match('~^[A-Za-z0-9_$]{1,64}$~', $name)) return __('Veritabanı adı yalnızca harf, rakam, _ ve $ içerebilir (en çok 64 karakter).');
    if ($user === '' || strlen($user) > 80 || preg_match('~[\x00-\x1f]~', $user)) return __('Veritabanı kullanıcı adı geçersiz.');
    if (strlen((string)($db['pass'] ?? '')) > 200) return __('Veritabanı parolası çok uzun.');
    return null;
}
function kur_dsn(array $db, bool $withName = true): string
{
    $host = trim((string)$db['host']); $name = $withName ? ';dbname=' . $db['name'] : '';
    if ($host[0] === '/') return 'mysql:unix_socket=' . $host . $name . ';charset=utf8mb4';
    return 'mysql:host=' . $host . ';port=' . (int)($db['port'] ?? 3306) . $name . ';charset=utf8mb4';
}
function kur_connect(array $db, bool $withName = true): PDO
{
    return new PDO(kur_dsn($db, $withName), (string)$db['user'], (string)($db['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4', PDO::ATTR_TIMEOUT => 8]);
}
/** Veritabanına bağlanır; yoksa (isteğe bağlı) oluşturur. Döner: ['ok'=>bool,'error'=>?,'version'=>?,'tables'=>n,'created'=>bool,'warn'=>?]. */
function kur_check_db(array $db, bool $create = false): array
{
    if ($e = kur_validate_db($db)) return ['ok' => false, 'error' => $e];
    try { $pdo = kur_connect($db, false); } catch (Throwable $e) { return ['ok' => false, 'error' => __('Veritabanı sunucusuna bağlanılamadı: {hata}', ['hata' => kur_clean_err($e)])]; }
    try {
        $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn(); $maria = stripos($ver, 'mariadb') !== false; $v = preg_replace('~^(\d+\.\d+).*$~', '$1', $ver) ?: '0.0';
        $warn = ($maria ? version_compare($v, '10.3', '<') : version_compare($v, '5.7', '<')) ? __('Sunucu sürümü ({s}) eski; MySQL 5.7+ ya da MariaDB 10.3+ önerilir.', ['s' => $ver]) : '';
        $exists = (bool)$pdo->query('SHOW DATABASES LIKE ' . $pdo->quote($db['name']))->fetchColumn(); $created = false;
        if (!$exists) {
            if (!$create) return ['ok' => false, 'error' => __('Bu adda bir veritabanı yok. Önce oluşturun ya da «yoksa oluştur» kutusunu işaretleyin.')];
            $pdo->exec('CREATE DATABASE `' . $db['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $created = true;
        }
        $pdo->exec('USE `' . $db['name'] . '`');
        $n = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
        return ['ok' => true, 'version' => $ver, 'tables' => $n, 'created' => $created, 'warn' => $warn];
    } catch (Throwable $e) { return ['ok' => false, 'error' => __('Veritabanı denetlenemedi (yetki yetersiz olabilir): {hata}', ['hata' => kur_clean_err($e)])]; }
}
/** SQL dosyasını ifadelere bölüp çalıştırır (satır başı -- açıklamaları atılır). */
function kur_run_sql(PDO $pdo, string $sql): int
{
    $n = 0;
    foreach (preg_split('~;\s*\n~', preg_replace('~^\s*--.*$~m', '', $sql) ?? '') ?: [] as $st) { $st = trim($st); if ($st !== '') { $pdo->exec($st); $n++; } }
    return $n;
}
/** Boş bir veritabanında bu kurulumun oluşturduğu her şeyi siler (YALNIZCA kurulum başında boş olduğu doğrulanmış veritabanında çağrılır). */
function kur_wipe(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string)$t) . '`');
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}
/** config.php'yi atomik yazar (0640). */
function kur_write_config(array $db, string $baseUrl, string $path, bool $debug = false): void
{
    $dir = dirname($path);
    $body = "<?php\n// YBS Forum yapılandırması / configuration — kurulum sihirbazı / installer: " . date('d/m/Y H:i') . ". Bu dosyayı kimseyle paylaşmayın / Do not share; site kökünün (public/) DIŞINDA durmalıdır / keep it outside the web root (public/).\nreturn [\n"    // i18n-ok
        . '    \'dsn\'      => ' . var_export(kur_dsn($db), true) . ",\n    'dbname'   => " . var_export((string)$db['name'], true) . ",\n    'user'     => " . var_export((string)$db['user'], true) . ",\n"
        . '    \'pass\'     => ' . var_export((string)($db['pass'] ?? ''), true) . ",\n    'debug'    => " . ($debug ? 'true' : 'false') . ",       // canlıda daima false / always false in production\n"                  // i18n-ok
        . '    \'base_url\' => ' . var_export($baseUrl, true) . ",\n    'storage'  => __DIR__ . '/storage',\n    // 'trusted_proxies' => ['173.245.48.0/20'],   // Cloudflare/ters vekil arkasındaysanız (gerçek ziyaretçi IP'si için) / behind a reverse proxy\n];\n";       // i18n-ok
    $tmp = $dir . '/.config.' . kur_random(4) . '.tmp';
    if (file_put_contents($tmp, $body, LOCK_EX) === false) throw new RuntimeException(__('config.php yazılamadı (klasör yazılabilir mi?).'));
    @chmod($tmp, 0640);
    if (!@rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException(__('config.php yerine konamadı.')); }
}
function kur_prepare_storage(string $dir): void
{
    foreach (['', '/attachments', '/avatars', '/cache', '/logs', '/sessions'] as $s) if (!is_dir($dir . $s) && !@mkdir($dir . $s, 0750, true)) throw new RuntimeException(__('Klasör oluşturulamadı: {yol}', ['yol' => 'storage' . $s]));
    foreach (['', '/attachments', '/avatars', '/logs', '/sessions'] as $s) {
        if (!is_file($dir . $s . '/.htaccess')) @file_put_contents($dir . $s . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        if (!is_file($dir . $s . '/index.html')) @file_put_contents($dir . $s . '/index.html', '');
    }
}

/**
 * Kurulumu yapar. $in: db{host,port,name,user,pass}, db_create, site_title, site_url, site_desc?, admin_user, admin_email, admin_pass, sample (örnek forum yapısı), lang (tr|en; varsayılan tr), config_path?, storage_dir?
 * Döner: ['ok'=>true, 'admin_id'=>n, 'steps'=>[…], 'config'=>yol, 'lang'=>kod] ya da ['ok'=>false,'error'=>…]. İletiler ve tohum veriler seçilen dilde üretilir.
 */
function kur_install(array $in, ?callable $log = null): array
{
    $log = $log ?? static function (string $m): void {}; $steps = []; $note = function (string $m) use (&$steps, $log): void { $steps[] = $m; $log($m); };
    $cfgPath = kur_config_path($in); $stDir = kur_storage_dir($in); $pdo = null; $made = false; $cfgWritten = false;
    $lang = kur_lang_ok((string)($in['lang'] ?? '')) ? (string)$in['lang'] : LANG_BASE; $prevFix = $GLOBALS['YBS_LANG_FIX'] ?? null;
    kur_lang_boot($in); kur_lang_set($lang);
    try {
        if (kur_installed($in)) return ['ok' => false, 'error' => __('Kurulum daha önce yapılmış (config.php ya da storage/kurulum.kilit var). Yeniden kurmak için bu dosyaları silmeniz gerekir; mevcut veritabanı SİLİNMEZ.')];
        [, $reqOk] = kur_requirements($in); if (!$reqOk) return ['ok' => false, 'error' => __('Sunucu gereksinimleri karşılanmıyor; gereksinimler adımındaki kırmızı satırları düzeltin.')];
        $db = (array)($in['db'] ?? []); $site = trim((string)($in['site_title'] ?? '')); $url = rtrim(trim((string)($in['site_url'] ?? '')), '/');
        $au = trim((string)($in['admin_user'] ?? '')); $am = trim((string)($in['admin_email'] ?? '')); $ap = (string)($in['admin_pass'] ?? '');
        if (mb_strlen($site) < 2 || mb_strlen($site) > 80 || preg_match('~[<>]~', $site)) return ['ok' => false, 'error' => __('Site adı 2–80 karakter olmalı (< > kullanmayın).')];
        if (!preg_match('~^https?://[A-Za-z0-9.-]+(?::\d{2,5})?(?:/[^\s<>"\']*)?$~', $url)) return ['ok' => false, 'error' => __('Site adresi geçersiz (örnek: https://forum.ornek.com).')];
        if (!preg_match('~^[\p{L}\p{N}_.-]{3,30}$~u', $au)) return ['ok' => false, 'error' => __('Yönetici kullanıcı adı 3–30 karakter olmalı; harf, rakam, _ . - kullanılabilir.')];
        if (!filter_var($am, FILTER_VALIDATE_EMAIL) || strlen($am) > 190) return ['ok' => false, 'error' => __('Yönetici e-posta adresi geçersiz.')];
        if (mb_strlen($ap) < 10 || strlen($ap) > 200) return ['ok' => false, 'error' => __('Yönetici parolası en az 10 karakter olmalı.')];
        if (in_array(mb_strtolower($ap), [mb_strtolower($au), '1234567890', 'password12', 'parola12345'], true)) return ['ok' => false, 'error' => __('Daha güçlü bir parola seçin.')];
        $chk = kur_check_db($db, !empty($in['db_create'])); if (!$chk['ok']) return ['ok' => false, 'error' => $chk['error']];
        if ((int)$chk['tables'] > 0) return ['ok' => false, 'error' => __('Veritabanı boş değil ({n} tablo var). Güvenlik için dolu bir veritabanına kurulum yapılmaz; boş bir veritabanı kullanın.', ['n' => (int)$chk['tables']])];
        $pdo = kur_connect($db); $now = time();
        $schema = kur_root() . '/db/schema.sql'; if (!is_file($schema)) return ['ok' => false, 'error' => __('db/schema.sql bulunamadı (paket eksik).')];
        $made = true; $n = kur_run_sql($pdo, (string)file_get_contents($schema)); $note(__('Veritabanı şeması kuruldu ({n} ifade).', ['n' => $n]));
        $pdo->prepare('INSERT INTO users (username,username_lc,email,pass_hash,group_id,state,is_admin,is_mod,joined_at,last_seen) VALUES (?,?,?,?,3,"valid",1,1,?,?)')
            ->execute([$au, mb_strtolower($au), $am, password_hash($ap, PASSWORD_BCRYPT, ['cost' => 12]), $now, $now]);
        $aid = (int)$pdo->lastInsertId(); $note(__('Yönetici hesabı oluşturuldu.'));
        require_once kur_root() . '/db/seed.php'; require_once kur_root() . '/db/seed_pages.php';
        ybs_seed_defaults($pdo, ['site_title' => $site, 'admin_id' => $aid, 'admin_name' => $au, 'sample' => !empty($in['sample']), 'lang' => $lang]); $note(__('Gruplar, tepkiler, ifadeler, ödüller, uyarı türleri ve örnek forum yapısı eklendi.'));
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: 'forum.example');
        $set = ['board_title' => $site, 'board_url' => $url, 'board_description' => trim((string)($in['site_desc'] ?? '')), 'contact_email' => $am, 'company_name' => $site, 'logo_url' => '/assets/logo-genel.svg',
            'footer_text' => '© ' . date('Y') . ' ' . $site, 'app_secret' => kur_random(32), 'mail_from' => 'noreply@' . preg_replace('~^www\.~', '', $host), 'mail_from_name' => $site, 'mail_enabled' => '0',
            'registration_open' => '1', 'email_confirmation' => '0', 'cookie_banner' => '1', 'page_cache' => '1', 'url_thread' => 'konu', 'url_forum' => 'forum', 'url_category' => 'kategori', 'url_member' => 'uyeler', 'lang_default' => $lang];
        if ($lang !== LANG_BASE) foreach (kur_text_defaults() as $k => $tr) $set[$k] = __($tr);                           // Türkçe dışında: varsayılan metin ayarları seçilen dilde yazılır (Türkçe'de şema varsayılanı geçerli)
        $st = $pdo->prepare('REPLACE INTO settings (k,v) VALUES (?,?)'); foreach ($set as $k => $v) $st->execute([$k, $v]); $note(__('Temel ayarlar yazıldı.'));
        $pg = ybs_seed_pages($pdo, null, $lang); $note(__('Yardım ve yasal sayfalar eklendi ({n} sayfa).', ['n' => $pg]));
        kur_prepare_storage($stDir); $note(__('storage klasörleri hazırlandı.'));
        kur_write_config($db, $url, $cfgPath, false); $cfgWritten = true; $note(__('config.php yazıldı.'));
        @file_put_contents($stDir . '/kurulum.kilit', json_encode(['zaman' => date('c'), 'surum' => kur_version(), 'dil' => $lang]) . "\n"); $note(__('Kurulum kilitlendi.'));
        return ['ok' => true, 'admin_id' => $aid, 'steps' => $steps, 'config' => $cfgPath, 'warn' => (string)($chk['warn'] ?? ''), 'lang' => $lang];
    } catch (Throwable $e) {
        if ($made && $pdo instanceof PDO) { try { kur_wipe($pdo); $note(__('Hata oluştu: bu kurulumun oluşturduğu tablolar geri alındı.')); } catch (Throwable) {} }
        if ($cfgWritten) @unlink($cfgPath);
        return ['ok' => false, 'error' => __('Kurulum tamamlanamadı: {hata}', ['hata' => kur_clean_err($e)]), 'steps' => $steps];
    } finally { if ($prevFix === null) unset($GLOBALS['YBS_LANG_FIX']); else $GLOBALS['YBS_LANG_FIX'] = $prevFix; }
}
/** Sunucuda tanımlanması gereken zamanlanmış görevler (kurulum sonu ekranı). */
function kur_cron_lines(): array
{
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && PHP_SAPI === 'cli') ? PHP_BINARY : 'php'; $r = kur_root();
    return ["* * * * * $php $r/tools/mail_worker.php >/dev/null 2>&1", "15 3 * * * $php $r/tools/bakim.php >/dev/null 2>&1",
            "*/10 * * * * $php $r/tools/bounce_worker.php >/dev/null 2>&1", "30 4 * * * $php $r/tools/temizlik.php >/dev/null 2>&1", "*/5 * * * * $php $r/tools/api_sync.php >/dev/null 2>&1"];
}
