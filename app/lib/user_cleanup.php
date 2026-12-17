<?php
declare(strict_types=1);
/**
 * ÜYE TEMİZLİĞİ — ortak kitaplık (yönetim paneli app/routes_adm_temizlik.php, günlük görev tools/temizlik.php ve sınama tools/temizlik_test.php kullanır).
 * Çekirdek (core.php + plugins.php) yüklüyse HTTP bağlamı OLMADAN da (CLI) yüklenebilir; oturum / yönlendirme / çıktı işlevlerine bağlı DEĞİLDİR.
 *
 * ── TABLOLAR (db/schema.sql sonunda; ucl_ensure_schema() eksikleri kendiliğinden kurar) ─────────────────────────────────────────────────────────────
 *   user_ips            (user_id, ip) → ilk/son zaman, sayaç, kaynak (register|login|post|import)   — kayıt/giriş/mesajda en çok günde bir güncellenir
 *   ip_bans             yönetimden verilen IP yasakları ve «yıldırılan» IP'ler (süreli; kind = ban | discourage). Yasaklar `banned_ips` ayarındaki
 *                       «ÜYE TEMİZLİĞİ» bloğuna yansıtılır (gate.php değişmeden çalışır); süresi dolanlar kendiliğinden düşer.
 *   cleanup_whitelist   «yanlış alarm» işaretlenen üyeler: raporlarda kalıcı olarak listelenmez, otomatik silinmez.
 *   cleanup_pending     e-postası geri dönen üyeler için bekleme süresi sayacı (ne zaman fark edildi).
 *   cleanup_log         tüm toplu işlemlerin günlüğü (kim, ne, kaç, ne zaman) — ayrıca her üye için mod_log satırı yazılır.
 *   users.discouraged   0 = yok, 1–3 = yıldırma şiddeti.
 *
 * ── AYARLAR (Yönetim → Ayarlar → Üye temizliği; hepsi `cleanup_` önekli) ─────────────────────────────────────────────────────────────────────────────
 *   cleanup_bounce_policy   off | empty (VARSAYILAN: yalnız içeriği olmayanları sil) | all (hepsini sil; içerik «Silinmiş üye» olarak saklanır)
 *   cleanup_bounce_grace_days (7)  · cleanup_bounce_idle_days (30)  · cleanup_bounce_max_run (200)  · cleanup_dry_run  · cleanup_kill (ACİL DURDURMA)
 *   cleanup_report_email · cleanup_never_days (30) · cleanup_never_slack (60 dk) · cleanup_inactive_months (24) · cleanup_suspect_threshold (50)
 *   cleanup_protect_messages (3) · cleanup_protect_years (3) · cleanup_disposable_extra · cleanup_register_hold_score (0 = kapalı)
 *   cleanup_ip_log (1) · cleanup_ip_retention_days (365) · cleanup_backup_retention_days (365) · cleanup_discourage_on (1)
 *   (ayar ekranında YOK; yalnız veritabanından değiştirilir: cleanup_discourage_scale (100: yıldırma gecikme/«meşgul» ölçeği %, sınamalarda 10) · cleanup_apply_budget (45 sn: toplu web işleminin zaman bütçesi; deploy/ örneklerindeki 60 sn zaman aşımının altında))
 *
 * ── KORUMALAR (yanlışlıkla gerçek üye silinmesin) ─────────────────────────────────────────────────────────────────────────────────────────────────
 *   Yönetici / moderatör / kendi hesabın / yasaklı hesap ASLA silinmez. Otomatik silmede ek olarak: beyaz liste, özel grup üyeliği, yakın zamanda giriş yapmış,
 *   (ayara göre) içeriği olan. Silmeden ÖNCE storage/yedek/silinen-uyeler-YYYYMMDD.csv'ye yedek satırı yazılır (yazılamazsa silme YAPILMAZ).
 *   e-posta engel listesi (mail_suppressions) satırlarına ASLA dokunulmaz (app/lib/suppress.php kural 1-2).
 *
 * ── GENİŞLETME NOKTALARI ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
 *   do_action('user_deleted', int $uid, array $bilgi)      üye silindikten sonra (eklentiler kendi verisini temizler)
 *   do_action('before_dispatch')                           public/index.php: yönlendirmeden hemen önce (yıldırma kapısı, IP yasak süresi dolumu)
 *   apply_filters('alert_allowed', true, $to, $type, $from)  routes_post.php alert(): false → bildirim/e-posta üretilmez (yıldırılan üye)
 *   apply_filters('post_moderate', bool, $konu, $uye)        routes_post.php create_post(): true → mesaj onay kuyruğuna düşer
 *   apply_filters('thread_moderate', bool, $forum, $uye)     routes_post.php /yeni-konu/: true → konu onay kuyruğuna düşer
 *   apply_filters('conversation_visible', true, $gonderen, $alici)  routes_social.php conv_start(): false → alıcıya sessizce gösterilmez
 *   apply_filters('register_state', $durum, $bilgi)          routes_auth.php (/kayit/), routes_account.php (/dogrula/), lib/oauth.php (sosyal giriş yeni üye): şüpheli kayıt «onay bekliyor» olur (yalnız valid → moderated; ayar: cleanup_register_hold_score)
 */

const UCL_SCHEMA_V = '3';
const UCL_MAX_BATCH = 500;
const UCL_BEGIN = '# >>> ÜYE TEMİZLİĞİ (otomatik; elle değiştirmeyin) >>>';      // i18n-ok: banned_ips ayarındaki sabit işaretçi (ayrıştırılır; çevrilmez)
const UCL_END = '# <<< ÜYE TEMİZLİĞİ <<<';

// ================================================================ 1) ayarlar
function ucl_int(string $key, int $default, int $min = 0, int $max = 1000000): int
{
    $v = setting($key, (string)$default);
    return max($min, min($max, is_numeric($v) ? (int)$v : $default));
}
function ucl_on(string $key, bool $default = false): bool { return setting($key, $default ? '1' : '0') === '1'; }

/**
 * Yönetim → Ayarlar → «Üye temizliği» grubu (settings_schema süzgeciyle eklenir).
 * DİKKAT: bu süzgeç setting() varsayılanları hesaplanırken de çalışır; burada __() ÇAĞRILMAZ (lang_pick() → setting() → sonsuz özyineleme). Metinler N_() ile işaretlidir;
 * ayar sayfası etiketleri çevirirse sözlükteki (lang/en/temizlik.json) karşılıkları kullanır.
 */
function ucl_settings_schema(array $s): array
{
    $s['temizlik'] = ['title' => N_('Üye temizliği'), 'icon' => 'trash', 'desc' => N_('Kullanılmayan ve şüpheli hesapların raporları, e-postası geri dönen üyelerin otomatik silinmesi, IP kayıtları ve yıldırma. Raporlar: Yönetim → Üyeler → Üye temizliği.'), 'fields' => [
        ['cleanup_bounce_policy', N_('E-postası geri dönen üyeler (otomatik)'), 'select', 'empty', N_('E-posta altyapısı bir adresi «kalıcı hata» (bounce_hard) olarak engel listesine yazdığında, hesabın GÜNCEL e-postası hâlâ o adresse üye bu politikaya göre silinir. Silme günlük görevle (tools/temizlik.php) yapılır; yönetici, moderatör, yasaklı, beyaz listedeki, özel grup üyesi ve yakın zamanda giriş yapmış hesaplar asla otomatik silinmez.'),
            ['off' => N_('Kapalı (yalnız rapor)'), 'empty' => N_('Yalnız içeriği olmayanları sil (önerilen)'), 'all' => N_('Hepsini sil (içeriği olanlarda içerik «Silinmiş üye» olarak saklanır)')]],
        ['cleanup_bounce_grace_days', N_('Bekleme süresi (gün)'), 'number', '7', N_('Adres geri dönenler listesinde ilk fark edildiği günden bu kadar gün sonra silinir. Bu sürede e-posta adresini düzelten üye listeden çıkar.')],
        ['cleanup_bounce_idle_days', N_('Son girişten bu yana en az (gün)'), 'number', '30', N_('Otomatik silme için üyenin bu kadar gündür giriş yapmamış olması gerekir; aktif üye silinmez (0 = bu korumayı kapat). Elle silme her zaman yapılabilir.')],
        ['cleanup_bounce_max_run', N_('Bir çalışmada en çok silinecek üye'), 'number', '200', N_('Beklenmedik bir toplu hata durumunda zararı sınırlar; kalanı sonraki çalışmada işlenir.')],
        ['cleanup_dry_run', N_('Kuru çalıştırma'), 'bool', '0', N_('Açıkken günlük görev hiçbir üyeyi silmez; yalnızca silinecekleri hesaplar ve özet e-postasında «KURU ÇALIŞTIRMA» olarak bildirir.')],
        ['cleanup_kill', N_('ACİL DURDURMA'), 'bool', '0', N_('Açıkken tüm otomatik silmeler durur (raporlar ve elle işlemler çalışmaya devam eder).')],
        ['cleanup_report_email', N_('Günlük özet e-postası alıcısı'), 'text', '', N_('Boşsa yönetici hesaplarının e-posta adreslerine gönderilir. Özet yalnızca silinen ya da silinecek üye varsa gider.')],
        ['cleanup_never_days', N_('«Hiç giriş yapmamış» raporu: kayıt en az kaç gün önce'), 'number', '30', ''],
        ['cleanup_never_slack', N_('«Hiç giriş yapmamış»: kayıttan sonra tolerans (dakika)'), 'number', '60', N_('Kayıt anından en fazla bu kadar sonra görülen hesap «hiç dönmemiş» sayılır (kayıt sırasındaki ilk oturum).')],
        ['cleanup_inactive_months', N_('«Uzun süredir giriş yapmayan» raporu: son giriş en az kaç ay önce'), 'number', '24', ''],
        ['cleanup_suspect_threshold', N_('«Şüpheli üyeler» raporu: puan eşiği (0-100)'), 'number', '50', N_('Her işaret puan ekler (tek kullanımlık e-posta 70, spam sözcüğü 70, rastgele ad 20-40 …). Eşik yükseldikçe liste kısalır ve yanlış alarm azalır.')],
        ['cleanup_protect_messages', N_('Şüpheli listesi: bu kadar ve üzeri mesajı olanlar listelenmez'), 'number', '3', ''],
        ['cleanup_protect_years', N_('Şüpheli listesi: bu kadar yıldan eski üyeler listelenmez'), 'number', '3', ''],
        ['cleanup_disposable_extra', N_('Ek tek kullanımlık e-posta alan adları'), 'textarea', '', N_('Her satıra bir alan adı (örn. gecici-posta.example). Yerleşik ~200 alan adı listesine eklenir.')],
        ['cleanup_register_hold_score', N_('Kayıtta şüpheli puan eşiği (0 = kapalı)'), 'number', '0', N_('Sıfırdan büyükse, kayıt sırasında şüpheli puanı bu değeri aşan yeni hesap «onay bekliyor» durumuna alınır (kayıt akışına güvenlik denetçisi tarafından bağlanır).')],
        ['cleanup_ip_log', N_('Üye IP adreslerini kaydet'), 'bool', '1', N_('Kayıt, giriş ve mesaj yazarken (en çok günde bir güncelleme). Ayarlar → Güvenlik’teki «Mesajlarda IP adresini kaydetme» açıksa hiçbir IP kaydedilmez.')],
        ['cleanup_ip_retention_days', N_('IP kayıtlarının saklama süresi (gün)'), 'number', '365', N_('Günlük görev bundan eski kayıtları siler (0 = süresiz sakla).')],
        ['cleanup_backup_retention_days', N_('Silinen üye yedeklerinin saklama süresi (gün)'), 'number', '365', N_('storage/yedek/silinen-uyeler-GÜN.csv dosyaları bu süreden sonra günlük görevle silinir (0 = süresiz sakla). Dosyalar kişisel veri içerir (ad, e-posta); web’e kapalı klasördedir.')],
        ['cleanup_discourage_on', N_('Yıldırma özelliği açık'), 'bool', '1', N_('Kapatılırsa «yıldırılan» işaretli üyeler normal davranır (acil durumda tüm etkileri hemen durdurur).')],
    ]];
    return $s;
}
if (function_exists('add_filter')) add_filter('settings_schema', 'ucl_settings_schema');

// ================================================================ 2) şema (kendiliğinden kurulur)
function ucl_table_exists(string $t): bool
{
    static $m = [];
    if (!isset($m[$t])) $m[$t] = (bool)val('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=? LIMIT 1', [$t]);
    return $m[$t];
}
function ucl_schema_sql(): array
{
    return [
        'CREATE TABLE IF NOT EXISTS user_ips (user_id INT UNSIGNED NOT NULL, ip VARCHAR(45) NOT NULL, first_at INT UNSIGNED NOT NULL, last_at INT UNSIGNED NOT NULL, hits INT UNSIGNED NOT NULL DEFAULT 1, source VARCHAR(12) NOT NULL DEFAULT \'\', PRIMARY KEY (user_id, ip), KEY ix_ip (ip, last_at), KEY ix_last (last_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS ip_bans (id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT, ip VARCHAR(64) NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT \'ban\', reason VARCHAR(255) NOT NULL DEFAULT \'\', user_id INT UNSIGNED NOT NULL DEFAULT 0, by_user_id INT UNSIGNED NOT NULL DEFAULT 0, created_at INT UNSIGNED NOT NULL, expires_at INT UNSIGNED NOT NULL DEFAULT 0, UNIQUE KEY uq_ip (ip, kind), KEY ix_exp (expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS cleanup_whitelist (user_id INT UNSIGNED NOT NULL PRIMARY KEY, by_user_id INT UNSIGNED NOT NULL DEFAULT 0, created_at INT UNSIGNED NOT NULL, note VARCHAR(255) NOT NULL DEFAULT \'\') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS cleanup_pending (user_id INT UNSIGNED NOT NULL PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', kind VARCHAR(12) NOT NULL DEFAULT \'bounce\', since INT UNSIGNED NOT NULL, KEY ix_since (since)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS cleanup_log (id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT, user_id INT UNSIGNED NOT NULL DEFAULT 0, action VARCHAR(30) NOT NULL, affected INT UNSIGNED NOT NULL DEFAULT 0, detail VARCHAR(500) NOT NULL DEFAULT \'\', source VARCHAR(12) NOT NULL DEFAULT \'\', created_at INT UNSIGNED NOT NULL, KEY ix_created (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ];
}
/** Tabloları ve users.discouraged sütununu kurar (tekrarlanabilir). Hızlı yol: ayardaki sürüm işareti. */
function ucl_ensure_schema(bool $force = false): void
{
    try {
        if (!$force && setting('cleanup_schema_v') === UCL_SCHEMA_V) return;
        foreach (ucl_schema_sql() as $sql) db()->exec($sql);
        if (!val("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='discouraged'")) {
            try { db()->exec('ALTER TABLE users ADD discouraged TINYINT UNSIGNED NOT NULL DEFAULT 0'); } catch (Throwable) { /* eşzamanlı istek zaten ekledi */ }
        }
        q('REPLACE INTO settings (k,v) VALUES (?,?)', ['cleanup_schema_v', UCL_SCHEMA_V]);
    } catch (Throwable $e) { error_log('[forum] ucl_ensure_schema: ' . $e->getMessage()); }
}

// ================================================================ 3) korumalar
function ucl_is_staff(array $u): bool
{
    if (!empty($u['is_admin']) || !empty($u['is_mod'])) return true;
    $g = array_map('intval', array_merge([(string)($u['group_id'] ?? '0')], explode(',', (string)($u['secondary_groups'] ?? ''))));
    return (bool)array_intersect($g, [3, 4]);
}
function ucl_whitelisted(int $uid): bool { return (bool)val('SELECT 1 FROM cleanup_whitelist WHERE user_id=?', [$uid]); }
/**
 * Bu üyeye bu işlem uygulanamaz mı? Döner: neden (çevrilmiş metin) ya da '' (uygulanabilir).
 * $ctx: op (delete|ban|discourage|…) · actor (işlemi yapan üye no) · auto (zamanlanmış görev: ek korumalar).
 */
function ucl_protect_reason(array $u, array $ctx = []): string
{
    $op = (string)($ctx['op'] ?? 'delete'); $uid = (int)$u['id'];
    if (ucl_is_staff($u)) return __('Yönetici ya da moderatör hesabı korumalıdır.');
    if ($uid > 0 && $uid === (int)($ctx['actor'] ?? 0)) return __('Kendi hesabınıza bu işlem uygulanamaz.');
    if ($op === 'delete' && !empty($u['is_banned'])) return __('Yasaklı hesap silinmez (yasak kaydı korunur); önce yasağı kaldırın.');
    if ($op === 'ban' && !empty($u['is_banned']) && !isset($ctx['rebans'])) return __('Üye zaten yasaklı.');
    if (!empty($ctx['auto'])) {
        if (ucl_whitelisted($uid)) return __('Beyaz listede (korumalı).');
        if ((int)$u['group_id'] !== 2 || trim((string)($u['secondary_groups'] ?? '')) !== '') return __('Özel grup üyesi otomatik silinmez.');
        $idle = (int)($ctx['idle_days'] ?? 0);
        if ($idle > 0 && (int)$u['last_seen'] > time() - $idle * 86400) return __('Son {n} gün içinde giriş yapmış; otomatik silinmez.', ['n' => $idle]);
    }
    return '';
}
/** Üyenin içerik sayıları: [posts, threads, convs (özel mesaj), wall (profil mesajı+yorum), total]. */
function ucl_content_counts(int $uid): array
{
    $p = (int)val('SELECT COUNT(*) FROM posts WHERE user_id=?', [$uid]); $t = (int)val('SELECT COUNT(*) FROM threads WHERE user_id=?', [$uid]);
    $c = (int)val('SELECT COUNT(*) FROM conversation_messages WHERE user_id=?', [$uid]);
    $w = (int)val('SELECT COUNT(*) FROM profile_posts WHERE user_id=?', [$uid]) + (int)val('SELECT COUNT(*) FROM profile_post_comments WHERE user_id=?', [$uid]);
    return ['posts' => $p, 'threads' => $t, 'convs' => $c, 'wall' => $w, 'total' => $p + $t + $c + $w];
}
/** Sayfadaki üyeler için toplu içerik bayrağı: [uid => toplam içerik]. */
function ucl_content_flags(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
    $in = implode(',', $ids); $o = array_fill_keys($ids, 0);
    foreach (['posts', 'threads', 'conversation_messages', 'profile_posts', 'profile_post_comments'] as $t)
        foreach (all("SELECT user_id, COUNT(*) c FROM $t WHERE user_id IN ($in) GROUP BY user_id") as $r) $o[(int)$r['user_id']] += (int)$r['c'];
    return $o;
}

// ================================================================ 4) günlük + yedek
function ucl_actor(): int { return PHP_SAPI === 'cli' ? 0 : (int)(me()['id'] ?? 0); }
/** cleanup_log satırı (toplu işlem özeti). */
function ucl_log(string $action, int $affected, string $detail = '', string $source = '', ?int $actor = null): void
{
    try {
        q('INSERT INTO cleanup_log (user_id,action,affected,detail,source,created_at) VALUES (?,?,?,?,?,?)',
          [$actor ?? ucl_actor(), mb_substr($action, 0, 30), max(0, $affected), mb_substr($detail, 0, 500), mb_substr($source !== '' ? $source : (PHP_SAPI === 'cli' ? 'cron' : 'panel'), 0, 12), time()]);
    } catch (Throwable $e) { error_log('[forum] ucl_log: ' . $e->getMessage()); }
}
function ucl_backup_dir(): string { return rtrim((string)cfg('storage'), '/') . '/yedek'; }
/**
 * Onay penceresinde yazılan sözcük geçerli mi? «SİL» (Türkçe i/İ farkı gözetilmez), «DELETE» ya da arayüz dilindeki karşılığı (__('SİL')); büyük/küçük harf gözetilmez.
 * temizlik.js aynı kuralı kullanır (kutunun placeholder'ı = geçerli dildeki sözcük).
 */
function ucl_typed_ok(string $s): bool
{
    $n = static fn(string $x): string => mb_strtoupper(strtr(trim($x), ['İ' => 'I', 'ı' => 'I', 'i' => 'I']));      // i18n-ok
    $v = $n($s);
    return $v !== '' && in_array($v, ['SIL', 'DELETE', $n(__('SİL'))], true);      // i18n-ok: normalleştirilmiş kabul sözcükleri (kod sabiti)
}
/** Saklama süresini aşan yedek CSV dosyalarını siler (dosya adındaki tarihe göre; KVKK: kişisel veri süresiz tutulmaz). Döner: silinen dosya sayısı. */
function ucl_backup_purge(?string $dir = null, ?int $days = null): int
{
    $d = $days ?? ucl_int('cleanup_backup_retention_days', 365, 0, 3650); if ($d <= 0) return 0;
    $cut = date('Ymd', time() - $d * 86400); $n = 0;
    foreach (glob(($dir ?? ucl_backup_dir()) . '/silinen-uyeler-*.csv') ?: [] as $f) if (preg_match('~silinen-uyeler-(\d{8})\.csv$~', $f, $m) && $m[1] < $cut && @unlink($f)) $n++;
    return $n;
}
/** CSV hücresi: formül enjeksiyonuna karşı = + - @ ile başlayanların önüne ' konur. */
function ucl_csv_cell($v): string
{
    $s = str_replace(["\r", "\n"], ' ', (string)$v);
    if ($s !== '' && strpbrk($s[0], "=+-@\t") !== false) $s = "'" . $s;
    return '"' . str_replace('"', '""', $s) . '"';
}
/** Silinecek üyenin yedek satırını storage/yedek/silinen-uyeler-YYYYMMDD.csv'ye ekler (web'e kapalı klasör, 0640). false = yazılamadı. */
function ucl_backup_row(array $u, string $reason, array $cc, string $mode, int $actor): bool
{
    $dir = ucl_backup_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return false;
    $f = $dir . '/silinen-uyeler-' . date('Ymd') . '.csv'; $new = !is_file($f);
    $line = implode(',', array_map('ucl_csv_cell', [
        (int)$u['id'], $u['username'], $u['email'], date('d/m/Y H:i', (int)$u['joined_at']), (int)$u['last_seen'] ? date('d/m/Y H:i', (int)$u['last_seen']) : '', (int)$u['message_count'],
        (int)$cc['total'], $mode, $reason, $actor, date('d/m/Y H:i'),
    ])) . "\n";
    if ($new) $line = "\xEF\xBB\xBF" . implode(',', array_map('ucl_csv_cell', ['id', 'ad', 'e-posta', 'kayıt', 'son giriş', 'mesaj sayısı', 'içerik', 'biçim', 'neden', 'silen', 'silinme'])) . "\n" . $line;      // i18n-ok: yedek dosyası başlığı sabit biçimdir (dil değişse de dosyayı okuyan araçlar bozulmaz)
    $ok = @file_put_contents($f, $line, FILE_APPEND | LOCK_EX) !== false;
    if ($ok) @chmod($f, 0640);
    return $ok;
}

// ================================================================ 5) güvenli silme
/** Kullanıcı adının kopyalandığı alanlar: (tablo, ad sütunu, üye no sütunu). Hesap sayfasındaki username_columns() + sonradan eklenenler. */
function ucl_username_columns(): array
{
    $c = function_exists('username_columns') ? username_columns() : [['posts', 'username', 'user_id'], ['threads', 'username', 'user_id'], ['threads', 'last_username', 'last_user_id'], ['nodes', 'last_username', 'last_user_id'],
        ['profile_posts', 'username', 'user_id'], ['conversation_messages', 'username', 'user_id'], ['conversations', 'username', 'user_id'], ['conversations', 'last_username', 'last_user_id'], ['alerts', 'from_username', 'from_user_id'], ['reports', 'username', 'user_id']];
    $have = array_map(fn($x) => $x[0] . '.' . $x[1], $c);
    foreach ([['profile_post_comments', 'username', 'user_id']] as $x) if (!in_array($x[0] . '.' . $x[1], $have, true)) $c[] = $x;
    return $c;
}
/** Çekirdek silme işlevlerini (x_purge_posts, recount_*) CLI'da da kullanılabilir yapar (yalnız işlev tanımları; rotalar yürütülmez). */
function ucl_load_moderation(): void
{
    $app = dirname(__DIR__);
    if (!function_exists('rewards_check') && is_file("$app/lib/rewards.php")) require_once "$app/lib/rewards.php";
    if (!function_exists('recount_user') && is_file("$app/routes_post.php")) require_once "$app/routes_post.php";
    if (!function_exists('x_purge_posts') && is_file("$app/routes_x_moderasyon.php")) require_once "$app/routes_x_moderasyon.php";
}
function ucl_unlink_attachment(array $a): void
{
    if (function_exists('x_unlink_attachment')) { x_unlink_attachment($a); return; }
    $rel = (string)($a['stored_path'] ?? ''); if ($rel === '' || str_contains($rel, '..')) return;
    if (val('SELECT 1 FROM attachments WHERE stored_path=? LIMIT 1', [$rel])) return;
    $base = realpath(cfg('storage') . '/attachments'); $f = realpath(cfg('storage') . '/' . $rel);
    if ($base && $f && str_starts_with($f, $base . DIRECTORY_SEPARATOR) && is_file($f)) @unlink($f);
}
function ucl_delete_avatar_files(int $uid): void
{
    if (function_exists('avatar_delete_files')) { avatar_delete_files($uid); return; }
    foreach (['o', 'l', 'm', 's', 'h'] as $k) { $f = cfg('storage') . "/avatars/$k/" . intdiv($uid, 1000) . "/$uid.jpg"; if (is_file($f)) @unlink($f); }
}
/**
 * Bir üyeyi siler. $opt: actor (işlemi yapan üye no; 0 = zamanlanmış görev) · content: auto (içeriği olmayanı tamamen sil, içeriği olanı anonimleştir) | anonymize | delete (içeriği de sil)
 *   · reason · auto (otomatik görev korumaları) · idle_days · dry (hiçbir şey yazmadan sonucu söyle) · source.
 * İçerik politikası: «anonymize» → mesaj/konu/özel mesaj/profil mesajı kalır, yazar «Silinmiş üye» olur (user_id=0, ad boş); «delete» → kendi mesajları silinir
 * (başkalarının yanıtladığı konu ve ilk mesajı anonimleştirilerek saklanır; özel mesajlar her durumda anonimleştirilir).
 * Silinenler: oturum dışı tüm kişisel veri (tercihler, takip, yer imi, bildirim, oyların kimliği, sosyal giriş bağları, IP kayıtları, profil alanları, avatar, geçici yüklemeler).
 * e-posta engel listesi (mail_suppressions) ASLA silinmez.
 * @return array{ok:bool,msg:string,code?:string,mode?:string,name?:string,uid?:int}
 */
function ucl_delete_user(int $uid, array $opt = []): array
{
    $opt += ['actor' => 0, 'content' => 'auto', 'reason' => '', 'auto' => false, 'idle_days' => 0, 'dry' => false, 'source' => ''];
    $u = one('SELECT * FROM users WHERE id=?', [$uid]);
    if (!$u) return ['ok' => false, 'code' => 'missing', 'msg' => __('Üye bulunamadı.')];
    if ($why = ucl_protect_reason($u, ['op' => 'delete', 'actor' => (int)$opt['actor'], 'auto' => (bool)$opt['auto'], 'idle_days' => (int)$opt['idle_days']])) return ['ok' => false, 'code' => 'protected', 'msg' => $why, 'name' => (string)$u['username'], 'uid' => $uid];
    $cc = ucl_content_counts($uid); $has = $cc['total'] > 0; $want = in_array($opt['content'], ['anonymize', 'delete'], true) ? (string)$opt['content'] : 'auto';
    $mode = !$has ? 'full' : ($want === 'delete' ? 'content_deleted' : 'anonymized');
    if ($opt['dry']) return ['ok' => true, 'code' => 'dry', 'mode' => $mode, 'name' => (string)$u['username'], 'uid' => $uid, 'msg' => __('«{ad}» silinebilir.', ['ad' => (string)$u['username']])];
    if (!ucl_backup_row($u, (string)$opt['reason'], $cc, $mode, (int)$opt['actor']))
        return ['ok' => false, 'code' => 'backup', 'msg' => __('Yedek dosyası yazılamadı (storage/yedek); güvenlik için silme yapılmadı.'), 'name' => (string)$u['username'], 'uid' => $uid];
    if ($mode === 'content_deleted') ucl_load_moderation();
    $files = []; $pdo = db(); $started = !$pdo->inTransaction();
    try {
        if ($started) $pdo->beginTransaction();
        $tids = []; $nids = []; $uids = []; $rewards = [];
        // ---- içerik
        if ($mode === 'content_deleted') {
            foreach (all('SELECT * FROM threads WHERE user_id=?', [$uid]) as $t) {
                $others = (int)val('SELECT COUNT(*) FROM posts WHERE thread_id=? AND user_id<>?', [$t['id'], $uid]);
                if ($others === 0) { $nids[(int)$t['node_id']] = true; x_thread_hard_delete($t); }                 // kimse yanıtlamamış: konu tamamen gider
            }
            $pids = array_map('intval', array_column(all('SELECT p.id FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.user_id=? AND t.first_post_id<>p.id', [$uid]), 'id'));
            foreach (array_chunk($pids, 300) as $chunk) {
                foreach (all('SELECT DISTINCT thread_id FROM posts WHERE id IN (' . implode(',', $chunk) . ')') as $r) $tids[(int)$r['thread_id']] = true;
                foreach (x_purge_posts($chunk) as $au) $uids[(int)$au] = true;
            }
            foreach ($tids as $tid => $_) if ($t = one('SELECT node_id FROM threads WHERE id=?', [$tid])) $nids[(int)$t['node_id']] = true;
            q('DELETE FROM profile_post_comments WHERE user_id=?', [$uid]); q('DELETE FROM profile_posts WHERE user_id=?', [$uid]);
        }
        // anonimleştirme: kalan her içerik «Silinmiş üye» olur (kopyalanmış ad sütunları + üye numarası)
        foreach (ucl_username_columns() as [$tbl, $nameCol, $idCol]) {
            if ($tbl === 'alerts') continue;                                                                                    // bildirimler aşağıda silinir
            q("UPDATE `$tbl` SET `$nameCol`='', `$idCol`=0 WHERE `$idCol`=?", [$uid]);
        }
        q('UPDATE attachments SET user_id=0 WHERE user_id=? AND (post_id>0 OR conv_message_id>0)', [$uid]);
        q('UPDATE edit_history SET user_id=0 WHERE user_id=?', [$uid]);
        if (ucl_table_exists('ai_usage')) q('UPDATE ai_usage SET user_id=0 WHERE user_id=?', [$uid]);
        // yüklenmiş ama hiçbir mesaja bağlanmamış dosyalar
        foreach (all('SELECT * FROM attachments WHERE user_id=? AND post_id=0 AND conv_message_id=0', [$uid]) as $a) { q('DELETE FROM attachments WHERE id=?', [$a['id']]); $files[] = $a; }
        // ---- tepkiler: verdikleri silinir (puanlar yeniden hesaplanır), aldıkları (mesajlar kalıyorsa) üyesiz kalır
        $rp = array_map('intval', array_column(all('SELECT DISTINCT post_id FROM reactions WHERE user_id=?', [$uid]), 'post_id'));
        $ra = array_map('intval', array_column(all('SELECT DISTINCT content_user_id FROM reactions WHERE user_id=? AND content_user_id>0', [$uid]), 'content_user_id'));
        q('DELETE FROM reactions WHERE user_id=?', [$uid]); q('UPDATE reactions SET content_user_id=0 WHERE content_user_id=?', [$uid]);
        foreach (array_chunk($rp, 300) as $chunk) q('UPDATE posts p SET p.reaction_score=(SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.post_id=p.id) WHERE p.id IN (' . implode(',', $chunk) . ')');
        foreach ($ra as $au) { q('UPDATE users SET reaction_score=(SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.content_user_id=?) WHERE id=?', [$au, $au]); $rewards[$au] = true; }
        // ---- anketler: oy sayıları korunur, oy verenin kimliği silinir
        q('DELETE FROM poll_votes WHERE user_id=?', [$uid]);
        // ---- özel mesajlar: katılım silinir; kimse kalmayan konuşma tamamen gider
        $convs = array_map('intval', array_column(all('SELECT conversation_id FROM conversation_users WHERE user_id=?', [$uid]), 'conversation_id'));
        q('DELETE FROM conversation_users WHERE user_id=?', [$uid]);
        foreach ($convs as $cid) {
            if ((int)val('SELECT COUNT(*) FROM conversation_users WHERE conversation_id=?', [$cid]) > 0) continue;
            foreach (all('SELECT a.* FROM attachments a JOIN conversation_messages m ON m.id=a.conv_message_id WHERE m.conversation_id=?', [$cid]) as $a) { q('DELETE FROM attachments WHERE id=?', [$a['id']]); $files[] = $a; }
            q('DELETE FROM conversation_messages WHERE conversation_id=?', [$cid]); q('DELETE FROM conversations WHERE id=?', [$cid]);
        }
        // ---- bildirimler (aldıkları + onlardan gelenler)
        $ra2 = array_map('intval', array_column(all('SELECT DISTINCT user_id FROM alerts WHERE from_user_id=? AND read_at=0', [$uid]), 'user_id'));
        q('DELETE FROM alerts WHERE user_id=? OR from_user_id=?', [$uid, $uid]);
        foreach ($ra2 as $au) q('UPDATE users SET alerts_unread=(SELECT COUNT(*) FROM alerts WHERE user_id=? AND read_at=0) WHERE id=?', [$au, $au]);
        // ---- kişisel veri ve ilişkiler
        q('DELETE FROM profile_post_comments WHERE profile_post_id IN (SELECT id FROM profile_posts WHERE profile_user_id=?)', [$uid]); q('DELETE FROM profile_posts WHERE profile_user_id=?', [$uid]);
        foreach ([['thread_watch', 'user_id'], ['node_watch', 'user_id'], ['thread_read', 'user_id'], ['node_read', 'user_id'], ['bookmarks', 'user_id'], ['follows', 'user_id'], ['follows', 'follow_user_id'], ['ignores', 'user_id'], ['ignores', 'ignored_user_id'],
                  ['user_prefs', 'user_id'], ['user_field_values', 'user_id'], ['user_trophies', 'user_id'], ['social_accounts', 'user_id'], ['password_resets', 'user_id'], ['online_activity', 'user_id'], ['warnings', 'user_id'], ['bans', 'user_id'],
                  ['user_ips', 'user_id'], ['cleanup_whitelist', 'user_id'], ['cleanup_pending', 'user_id']] as [$tbl, $col]) q("DELETE FROM `$tbl` WHERE `$col`=?", [$uid]);
        q('DELETE FROM login_attempts WHERE login=?', [mb_substr('u:' . $uid, 0, 100)]);
        if ((string)$u['email'] !== '') q('DELETE FROM mail_queue WHERE sent_at=0 AND to_email=?', [(string)$u['email']]);              // gönderilmemiş postalar; engel listesi (mail_suppressions) DOKUNULMAZ
        q('DELETE FROM users WHERE id=?', [$uid]);
        // ---- sayaçlar
        foreach ($tids as $tid => $_) { $ex = val('SELECT 1 FROM threads WHERE id=?', [$tid]); if ($ex) recount_thread((int)$tid); }
        foreach ($nids as $nid => $_) recount_node((int)$nid);
        foreach (array_keys($uids) as $au) if ($au !== $uid) recount_user((int)$au);
        if (function_exists('rewards_check')) foreach (array_keys($rewards) as $au) if ($au !== $uid) rewards_check((int)$au);       // alınan tepki puanı kupa/ünvan ölçütüdür
        if ($started) $pdo->commit();
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) $pdo->rollBack();
        error_log('[forum] ucl_delete_user(' . $uid . '): ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        return ['ok' => false, 'code' => 'error', 'msg' => __('Üye silinemedi (veritabanı hatası); hiçbir değişiklik yapılmadı.'), 'name' => (string)$u['username'], 'uid' => $uid];
    }
    foreach ($files as $a) ucl_unlink_attachment($a);
    ucl_delete_avatar_files($uid);
    try { mod_log('user_delete', 'user', $uid, mb_substr((string)$u['username'] . ' · ' . $mode . ((string)$opt['reason'] !== '' ? ' · ' . $opt['reason'] : ''), 0, 480)); } catch (Throwable) {}
    if (function_exists('page_cache_bump')) page_cache_bump();
    if (function_exists('api_note_deleted')) { try { api_note_deleted($uid); } catch (Throwable $e) { error_log('[forum] api_note_deleted: ' . $e->getMessage()); } }       // API/eşitleme: «mezar taşı» değişiklik akışı
    do_action('user_deleted', $uid, ['username' => (string)$u['username'], 'email' => (string)$u['email'], 'mode' => $mode, 'actor' => (int)$opt['actor']]);
    return ['ok' => true, 'code' => 'done', 'mode' => $mode, 'name' => (string)$u['username'], 'uid' => $uid, 'msg' => __('«{ad}» silindi.', ['ad' => (string)$u['username']])];
}

// ================================================================ 6) alt kitaplıklar (IP · şüpheli denetimi · işlemler/politikalar)
require_once __DIR__ . '/user_cleanup_ip.php';
require_once __DIR__ . '/user_cleanup_suspect.php';
require_once __DIR__ . '/user_cleanup_policy.php';
