<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// i18n-skip-file
/**
 * ÜYE TEMİZLİĞİ — günlük görev (cron, günde bir):  php tools/temizlik.php [seçenekler]
 *   (seçeneksiz)       süresi dolan IP yasaklarını düşürür · eski IP kayıtlarını siler (saklama süresi ayarı) · e-postası geri dönen üyeler için bounce politikasını işletir
 *                      (YALNIZ forumun kendi gözlemlediği kalıcı hatalar: bounce_reader / smtp_rcpt; dış kaynaklı satırlar silinmez) · yöneticiye günlük özeti KUYRUĞA yazar (gerçek gönderim mail_worker'ındır)
 *   --kuru             bu çalışmada hiçbir üye silinmez; yalnızca silinebilecekler hesaplanır ve özette «KURU ÇALIŞTIRMA» yazar
 *   --ip-sure          yalnızca IP yasak süresi dolumu (saatlik cron için hafif kip)
 *   --ip-ice-aktar     XenForo IP günlüğünü (forum_xf_kaynak.xf_ip, SALT OKUNUR) user_ips tablosuna aktarır (tekrarlanabilir)
 *   --xf-yildirma      XenForo'daki «yıldırılan» üyeleri (xf_user_option.is_discouraged=1 → düzey 1) ve yıldırılan IP'leri (xf_ip_match 'discouraged') içe aktarır (YALNIZ elle çalıştırılır; canlıya alma adımı)
 *   --durum            hiçbir şey değiştirmeden otomasyon durumunu yazar
 *   --sessiz           çıktıyı yalnızca hata olursa yazar
 * Cron örneği:  17 3 * * *  /usr/bin/php /yol/tools/temizlik.php      (isteğe bağlı saatlik:  7 * * * *  php /yol/tools/temizlik.php --ip-sure)
 * Acil durdurma: Yönetim → Ayarlar → Üye temizliği → «ACİL DURDURMA» (tüm otomatik silmeler durur).
 */
chdir(dirname(__DIR__));
foreach (['core', 'bbcode', 'plugins', 'settings_schema', 'perms', 'mail', 'ui', 'gate', 'rewards'] as $f) require "app/lib/$f.php";
require 'app/lib/user_cleanup.php';
if (is_file('app/api/lib.php')) { try { require_once 'app/api/lib.php'; } catch (Throwable $e) { /* API kitaplığı yüklenemezse silme yine çalışır (api_note_deleted yoksa sessiz geçilir) */ } }      // silinen üyeler API «mezar taşı» akışına da yazılsın
$opt = array_flip(array_map(fn($a) => ltrim($a, '-'), array_slice($argv, 1)));
$say = function (string $m) use ($opt) { if (!isset($opt['sessiz'])) echo $m . "\n"; };
$ts = date('d/m/Y H:i');
try {
    ucl_ensure_schema();
    if (isset($opt['ip-sure'])) { $n = ucl_ip_expire(); $say("$ts süresi dolan IP yasağı/yıldırması: $n"); exit(0); }
    if (isset($opt['ip-ice-aktar'])) { $r = ucl_ip_import_xf(); $say("$ts " . $r['msg']); exit($r['ok'] ? 0 : 1); }
    if (isset($opt['xf-yildirma'])) {
        $db = db(); $src = (preg_match('/^\w+$/', (string)getenv('XF_DB')) ? getenv('XF_DB') : 'forum_xf_kaynak'); $n = 0; $ni = 0;
        if (!val('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=? LIMIT 1', [$src, 'xf_user_option'])) { $say("$ts kaynak tablo (forum_xf_kaynak.xf_user_option) yok"); exit(1); }
        foreach (all("SELECT o.user_id FROM `$src`.xf_user_option o JOIN users u ON u.id=o.user_id WHERE o.is_discouraged=1 AND u.discouraged=0 AND u.is_admin=0 AND u.is_mod=0 AND u.group_id NOT IN (3,4)") as $r) { $x = ucl_discourage_set((int)$r['user_id'], 1, ['actor' => 0, 'reason' => 'XenForo içe aktarma']); if ($x['ok']) $n++; }
        if (val('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=? LIMIT 1', [$src, 'xf_ip_match']))
            foreach (all("SELECT ip FROM `$src`.xf_ip_match WHERE match_type='discouraged'") as $r) { $x = ucl_ip_ban_add((string)$r['ip'], ['kind' => 'discourage', 'days' => 0, 'reason' => 'XenForo içe aktarma', 'actor' => 0, 'ack_shared' => true]); if ($x['ok']) $ni++; }
        ucl_log('xf_discourage', $n + $ni, "uye $n · ip $ni", 'cron', 0);
        $say("$ts XenForo yıldırma içe aktarma: $n üye, $ni IP"); exit(0);
    }
    if (isset($opt['durum'])) {
        $c = ucl_bounce_cfg(); $trusted = ucl_bounce_candidates(true); $all = ucl_bounce_candidates(false);
        $say("$ts politika: {$c['policy']} · bekleme {$c['grace']} gün · son giriş koruması {$c['idle']} gün · çalışma başına en çok {$c['max']} · " . ($c['kill'] ? 'ACİL DURDURMA AÇIK' : 'durdurma kapalı') . ' · ' . ($c['dry'] ? 'kuru çalıştırma AÇIK' : 'kuru çalıştırma kapalı'));
        $say('geri dönen (güncel e-postası eşleşen) üye: ' . count($all) . ' · bunlardan silme adayı (güvenilir kaynak: ' . implode('/', UCL_TRUSTED_BOUNCE_SOURCES) . '): ' . count($trusted) . ' · dış kaynaklı (silinmez): ' . (count($all) - count($trusted)));
        $say('bekleyen sayaç: ' . (int)val("SELECT COUNT(*) FROM cleanup_pending WHERE kind='bounce'") . ' · IP kaydı: ' . (int)val('SELECT COUNT(*) FROM user_ips') . ' · aktif IP yasağı: ' . (int)val("SELECT COUNT(*) FROM ip_bans WHERE kind='ban' AND (expires_at=0 OR expires_at>?)", [time()]));
        exit(0);
    }
    $r = ucl_run_daily(['dry' => isset($opt['kuru'])]); $b = $r['bounce'];
    $say("$ts üye temizliği: IP süre dolumu {$r['ip_expired']} · eski IP kaydı silinen {$r['ip_purged']} · politika {$b['policy']}" . ($b['dry'] ? ' (KURU)' : '') . ($b['kill'] ? ' (ACİL DURDURMA)' : '')
        . ' · aday ' . $b['total'] . ' · silinen ' . count($b['deleted']) . ' · silinebilecek ' . count($b['would']) . ' · bekleyen ' . count($b['wait']) . ' · atlanan ' . count($b['skipped']) . ' · hata ' . count($b['errors']) . ' · dış kaynaklı ' . $b['external'] . ' · özet e-postası ' . $r['mails']);
    foreach ($b['errors'] as $e) $say('  HATA: ' . $e['name'] . ' — ' . $e['why']);
    exit(count($b['errors']) ? 1 : 0);
} catch (Throwable $e) { fwrite(STDERR, "$ts HATA: " . $e->getMessage() . "\n"); exit(2); }
