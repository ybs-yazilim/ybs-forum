<?php
declare(strict_types=1);
/**
 * ÜYE TEMİZLİĞİ — işlemler ve politikalar (app/lib/user_cleanup.php yükler): yasaklama, beyaz liste, yıldırma, e-posta geri dönme (bounce) politikası, günlük görev.
 *
 * YILDIRMA (discourage): users.discouraged 0 = yok, 1-3 = şiddet. Etkiler yönetimde açıklanır (ucl_discourage_profile); yıldırılan kişiye hiçbir açıklama gösterilmez,
 * site çökmez (her şey try/catch içinde, gecikme ≤ 8 sn, «meşgul» sayfası ≤ %20), yönetici/moderatör asla yıldırılmaz.
 */

// ================================================================ 1) yasaklama · beyaz liste
/** Üyeyi yasaklar (mevcut yönetim yasağıyla aynı kayıtlar: users.is_banned + bans). $opt: actor · days (0 = süresiz) · reason. */
function ucl_ban_user(int $uid, array $opt = []): array
{
    $opt += ['actor' => ucl_actor(), 'days' => 0, 'reason' => ''];
    $u = one('SELECT * FROM users WHERE id=?', [$uid]); if (!$u) return ['ok' => false, 'code' => 'missing', 'msg' => __('Üye bulunamadı.')];
    if ($why = ucl_protect_reason($u, ['op' => 'ban', 'actor' => (int)$opt['actor']])) return ['ok' => false, 'code' => 'protected', 'msg' => $why, 'name' => (string)$u['username'], 'uid' => $uid];
    $days = max(0, min(3650, (int)$opt['days'])); $reason = mb_substr(trim((string)$opt['reason']), 0, 250);
    q('UPDATE users SET is_banned=1 WHERE id=?', [$uid]);
    q('REPLACE INTO bans (user_id,by_user_id,reason,created_at,ends_at) VALUES (?,?,?,?,?)', [$uid, (int)$opt['actor'], $reason, time(), $days ? time() + $days * 86400 : 0]);
    q('DELETE FROM cleanup_pending WHERE user_id=?', [$uid]);
    try { mod_log('ban', 'user', $uid, $u['username'] . ($days ? " ($days gün)" : ' (süresiz)') . ($reason !== '' ? ' · Sebep: ' . $reason : '')); } catch (Throwable) {}      // i18n-ok: denetim günlüğü kaydı (kayıt anındaki dilde saklanır)
    return ['ok' => true, 'code' => 'done', 'name' => (string)$u['username'], 'uid' => $uid, 'msg' => __('«{ad}» yasaklandı.', ['ad' => (string)$u['username']])];
}
/** «Yanlış alarm»: üye raporlardan kalıcı çıkar, otomatik silinmez. */
function ucl_whitelist_add(int $uid, int $actor = 0, string $note = ''): bool
{
    $u = one('SELECT id,username FROM users WHERE id=?', [$uid]); if (!$u) return false;
    q('INSERT INTO cleanup_whitelist (user_id,by_user_id,created_at,note) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE by_user_id=VALUES(by_user_id), note=VALUES(note)', [$uid, $actor, time(), mb_substr($note, 0, 255)]);
    q('DELETE FROM cleanup_pending WHERE user_id=?', [$uid]); ucl_suspect_cache_clear();
    try { mod_log('cleanup_whitelist', 'user', $uid, (string)$u['username']); } catch (Throwable) {}
    return true;
}
function ucl_whitelist_remove(int $uid): bool
{
    $n = q('DELETE FROM cleanup_whitelist WHERE user_id=?', [$uid])->rowCount(); ucl_suspect_cache_clear();
    if ($n) { try { mod_log('cleanup_unwhitelist', 'user', $uid, ''); } catch (Throwable) {} }
    return $n > 0;
}

// ================================================================ 2) yıldırma
/** Şiddete göre etkiler (yönetimde aynen gösterilir). delay: [en az, en çok] sn · busy: «sunucu meşgul» olasılığı % · moderate: yeni konu/mesaj onay kuyruğuna · hide_pm: yeni özel konuşma alıcıya gösterilmez · rate: saatte en çok POST. */
function ucl_discourage_profile(int $level): array
{
    static $t = [
        1 => ['delay' => [1, 3], 'busy' => 5, 'moderate' => false, 'hide_pm' => false, 'captcha' => true, 'rate' => 40],
        2 => ['delay' => [2, 5], 'busy' => 12, 'moderate' => true, 'hide_pm' => true, 'captcha' => true, 'rate' => 20],
        3 => ['delay' => [3, 8], 'busy' => 20, 'moderate' => true, 'hide_pm' => true, 'captcha' => true, 'rate' => 8],
    ];
    return $t[max(1, min(3, $level))];
}
function ucl_discourage_label(int $level): string
{
    return [0 => __('Yıldırılmıyor'), 1 => __('1 — hafif'), 2 => __('2 — orta'), 3 => __('3 — sert')][max(0, min(3, $level))];
}
/** Üyenin ETKİN yıldırma düzeyi: yönetici/moderatör 0; özellik kapalıysa 0. $u: users satırı (discouraged/is_admin… yoksa veritabanından okunur). */
function ucl_effective_level(array $u): int
{
    if (!ucl_on('cleanup_discourage_on', true)) return 0;
    if (!array_key_exists('discouraged', $u) || !array_key_exists('is_admin', $u) || !array_key_exists('group_id', $u)) {
        static $cache = []; $id = (int)($u['id'] ?? 0); if ($id <= 0) return 0;
        if (!isset($cache[$id])) $cache[$id] = one('SELECT id,discouraged,is_admin,is_mod,group_id,secondary_groups FROM users WHERE id=?', [$id]) ?: ['discouraged' => 0, 'is_admin' => 1];
        $u = $cache[$id];
    }
    return ucl_is_staff($u) ? 0 : max(0, min(3, (int)$u['discouraged']));
}
/** Yıldırmayı açar/kapatır (0 = kaldır). */
function ucl_discourage_set(int $uid, int $level, array $opt = []): array
{
    $opt += ['actor' => ucl_actor(), 'reason' => ''];
    $u = one('SELECT * FROM users WHERE id=?', [$uid]); if (!$u) return ['ok' => false, 'code' => 'missing', 'msg' => __('Üye bulunamadı.')];
    if ($why = ucl_protect_reason($u, ['op' => 'discourage', 'actor' => (int)$opt['actor']])) return ['ok' => false, 'code' => 'protected', 'msg' => $why, 'name' => (string)$u['username'], 'uid' => $uid];
    $level = max(0, min(3, $level));
    q('UPDATE users SET discouraged=? WHERE id=?', [$level, $uid]);
    try { mod_log($level ? 'discourage' : 'undiscourage', 'user', $uid, $u['username'] . ($level ? ' (' . $level . ')' : '') . ((string)$opt['reason'] !== '' ? ' · ' . $opt['reason'] : '')); } catch (Throwable) {}
    return ['ok' => true, 'code' => 'done', 'name' => (string)$u['username'], 'uid' => $uid, 'msg' => $level ? __('«{ad}» yıldırılıyor (düzey {n}).', ['ad' => (string)$u['username'], 'n' => $level]) : __('«{ad}» için yıldırma kaldırıldı.', ['ad' => (string)$u['username']])];
}
// ---- çekirdekteki kancalara bağlanan süzgeçler (kancalar: routes_post.php alert()/create_post()/yeni konu, routes_social.php conv_start()/pm_email())
/** false → bildirim / e-posta üretilmez (yıldırılan üyenin eylemleri başkalarına bildirim ya da e-posta göndermez). */
function ucl_hook_alert_allowed($ok, $to, $type, $from)
{
    if (!$ok || !is_array($from) || (int)($from['id'] ?? 0) <= 0) return $ok;
    try { return ucl_effective_level($from) >= 1 ? false : $ok; } catch (Throwable) { return $ok; }
}
function ucl_hook_post_moderate($m, $thread, $user)
{
    if ($m || !is_array($user)) return $m;
    try { $l = ucl_effective_level($user); return $l >= 1 && ucl_discourage_profile($l)['moderate']; } catch (Throwable) { return $m; }
}
function ucl_hook_conversation_visible($ok, $from, $to)
{
    if (!$ok || !is_array($from)) return $ok;
    try { $l = ucl_effective_level($from); return $l >= 1 && ucl_discourage_profile($l)['hide_pm'] ? false : $ok; } catch (Throwable) { return $ok; }
}
/** Kayıt akışı (güvenlik denetçisi bağlar): şüpheli puanı eşiği aşan yeni hesap «onay bekliyor» olur. $info: username, email. */
function ucl_hook_register_state($state, $info)
{
    $th = ucl_int('cleanup_register_hold_score', 0, 0, 100);
    if ($th <= 0 || $state !== 'valid' || !is_array($info)) return $state;
    try {
        $r = ucl_suspect_eval(['id' => 0, 'username' => (string)($info['username'] ?? ''), 'email' => (string)($info['email'] ?? ''), 'state' => 'valid', 'joined_at' => time(), 'last_seen' => time(), 'message_count' => 0], ['banned' => ucl_banned_email_patterns(), 'shared' => [], 'bounce' => []]);
        return $r['score'] >= $th ? 'moderated' : $state;
    } catch (Throwable) { return $state; }
}

// ================================================================ 3) e-postası geri dönen üyeler (bounce politikası)
/**
 * Üye silme ADAYI olabilen engel kaynakları: yalnız forumun KENDİ gözlemlediği kalıcı hatalar —
 *   bounce_reader (app/lib/bounce.php: imzalı Message-ID'li/DSN'li geri dönen posta okuyucusu) ve smtp_rcpt (app/lib/mail.php: gönderim sırasında kalıcı RCPT 5xx reddi).
 * Dış kaynaklı satırlar (ybs_api, admin, import, hesap, boş ya da bilinmeyen) YALNIZ postayı engeller; çalınmış bir API anahtarı bounce_hard yazarak toplu üye silmeyi tetikleyemesin (güvenlik denetçisi bulgusu).
 */
const UCL_TRUSTED_BOUNCE_SOURCES = ['bounce_reader', 'smtp_rcpt'];
function ucl_bounce_source_trusted(string $src): bool { return in_array($src, UCL_TRUSTED_BOUNCE_SOURCES, true); }
function ucl_bounce_source_label(string $src): string
{
    return match ($src) { 'bounce_reader' => __('Geri dönen posta okuyucusu'), 'smtp_rcpt' => __('Gönderim sırasında kalıcı ret (SMTP)'), '' => __('Kaynak yok'), default => __('Dış kaynak: {k}', ['k' => $src]) };
}
function ucl_bounce_cfg(): array
{
    $p = (string)setting('cleanup_bounce_policy', 'empty');
    return ['policy' => in_array($p, ['off', 'empty', 'all'], true) ? $p : 'empty', 'grace' => ucl_int('cleanup_bounce_grace_days', 7, 0, 365), 'idle' => ucl_int('cleanup_bounce_idle_days', 30, 0, 3650),
            'max' => ucl_int('cleanup_bounce_max_run', 200, 1, 5000), 'kill' => ucl_on('cleanup_kill'), 'dry' => ucl_on('cleanup_dry_run')];
}
/** Engel listesinde kalıcı hatalı (bounce_hard) adresi, üyenin GÜNCEL e-postasıyla aynı olan tüm üyeler (yöneticiler dahil; korumalı olarak işaretlenir). */
function ucl_bounce_candidates(bool $onlyTrusted = false): array
{
    if (!ucl_table_exists('mail_suppressions')) return [];
    $w = ''; $p = [];
    if ($onlyTrusted) { $w = ' AND s.source IN (' . implode(',', array_fill(0, count(UCL_TRUSTED_BOUNCE_SOURCES), '?')) . ')'; $p = UCL_TRUSTED_BOUNCE_SOURCES; }
    return all('SELECT ' . UCL_USER_COLS . ", s.created_at sup_at, s.updated_at sup_upd, s.source sup_source, cp.since pending_since, cp.email pending_email
                FROM mail_suppressions s JOIN users u ON u.id=s.user_id AND LOWER(u.email)=s.email LEFT JOIN cleanup_pending cp ON cp.user_id=u.id
                WHERE s.reason='bounce_hard' AND s.user_id>0$w ORDER BY COALESCE(cp.since, 4294967295), u.id", $p);
}
/**
 * Bir geri dönen üyenin durumu. code: wait (bekleme süresi dolmadı) · ready (silinebilir) · protected · content (içeriği var, politika yalnız içeriksizleri siler) · off (politika kapalı).
 * @return array{code:string,at:int,why:string}
 */
function ucl_bounce_state(array $u, int $since, array $cfg, bool $hasContent): array
{
    $due = $since + $cfg['grace'] * 86400;
    if ($why = ucl_protect_reason($u, ['op' => 'delete', 'auto' => true, 'idle_days' => $cfg['idle']])) return ['code' => 'protected', 'at' => $due, 'why' => $why];
    if ($cfg['policy'] === 'off') return ['code' => 'off', 'at' => $due, 'why' => __('Otomatik silme politikası kapalı.')];
    if ($cfg['policy'] === 'empty' && $hasContent) return ['code' => 'content', 'at' => $due, 'why' => __('İçeriği var; politika yalnız içeriği olmayanları siler.')];
    return ['code' => time() >= $due ? 'ready' : 'wait', 'at' => $due, 'why' => ''];
}
/**
 * Günlük bounce politikası. $opt: dry (bu çalışma silmez). Bekleme sayacı cleanup_pending'de tutulur (adres düzelirse/değişirse sıfırlanır).
 * @return array{policy:string,dry:bool,kill:bool,total:int,external:int,deleted:array,would:array,wait:array,skipped:array,errors:array,capped:bool}
 */
function ucl_bounce_run(array $opt = []): array
{
    $cfg = ucl_bounce_cfg(); $now = time(); $dry = !empty($opt['dry']) || $cfg['dry'];
    $r = ['policy' => $cfg['policy'], 'dry' => $dry, 'kill' => $cfg['kill'], 'total' => 0, 'external' => 0, 'deleted' => [], 'would' => [], 'wait' => [], 'skipped' => [], 'errors' => [], 'capped' => false];
    if ($cfg['policy'] === 'off') { q("DELETE FROM cleanup_pending WHERE kind='bounce'"); return $r; }
    $cands = ucl_bounce_candidates(true); $r['total'] = count($cands);                                        // yalnız forumun kendi gözlemlediği kaynaklar (UCL_TRUSTED_BOUNCE_SOURCES)
    $r['external'] = max(0, count(ucl_bounce_candidates(false)) - count($cands));                              // dış kaynaklı geçersiz adresler: yalnız rapor, otomatik silinmez
    $ids = array_map(fn($c) => (int)$c['id'], $cands);
    if ($ids) q("DELETE FROM cleanup_pending WHERE kind='bounce' AND user_id NOT IN (" . implode(',', $ids) . ')'); else q("DELETE FROM cleanup_pending WHERE kind='bounce'");
    foreach ($cands as &$c) {                                                                                   // sayaç: ilk fark edilme zamanı; e-posta değiştiyse yeniden başlar
        $em = mb_strtolower((string)$c['email']);
        if ($c['pending_since'] === null || (string)$c['pending_email'] !== $em) { q("REPLACE INTO cleanup_pending (user_id,email,kind,since) VALUES (?,?,'bounce',?)", [$c['id'], $em, $now]); $c['pending_since'] = $now; }
    } unset($c);
    $flags = ucl_content_flags($ids); $deleted = 0;
    foreach ($cands as $c) {
        $id = (int)$c['id']; $since = (int)$c['pending_since']; $st = ucl_bounce_state($c, $since, $cfg, ($flags[$id] ?? 0) > 0);
        $row = ['uid' => $id, 'name' => (string)$c['username'], 'email' => (string)$c['email'], 'at' => $st['at'], 'content' => (int)($flags[$id] ?? 0)];
        if ($st['code'] === 'wait') { $r['wait'][] = $row; continue; }
        if ($st['code'] !== 'ready') { $r['skipped'][] = $row + ['why' => $st['why']]; continue; }
        if ($cfg['kill']) { $r['skipped'][] = $row + ['why' => __('Acil durdurma açık.')]; continue; }
        if ($deleted >= $cfg['max']) { $r['capped'] = true; $r['wait'][] = $row; continue; }
        if ($dry) { $r['would'][] = $row; $deleted++; continue; }
        $d = ucl_delete_user($id, ['actor' => 0, 'content' => 'auto', 'auto' => true, 'idle_days' => $cfg['idle'], 'reason' => 'e-posta geri döndü (bounce_hard)', 'source' => 'cron']);      // i18n-ok: günlük/yedek dosyasına yazılan sabit neden
        if ($d['ok']) { $r['deleted'][] = $row + ['mode' => (string)$d['mode']]; $deleted++; } else $r['errors'][] = $row + ['why' => (string)$d['msg']];
    }
    return $r;
}
/** Özet e-postasının alıcıları: [[e-posta, ad, dil]]. Ayar boşsa yönetici hesapları. */
function ucl_report_recipients(): array
{
    $out = []; $cfg = trim((string)setting('cleanup_report_email'));
    if ($cfg !== '') { foreach (preg_split('~[,;\s]+~', $cfg) ?: [] as $m) if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL)) $out[] = [$m, '', (string)setting('lang_default', LANG_BASE)]; return $out; }
    foreach (all("SELECT id,username,email FROM users WHERE is_admin=1 AND state='valid' AND is_banned=0 AND email<>'' ORDER BY id") as $a) $out[] = [(string)$a['email'], (string)$a['username'], lang_of_user((int)$a['id'])];
    return $out;
}
/** Günlük özeti kuyruğa yazar (gerçek gönderim mail_worker'ındır). Döner: kuyruğa alınan e-posta sayısı; gönderilecek bir şey yoksa 0. */
function ucl_bounce_mail(array $r): int
{
    $nDel = count($r['deleted']); $nWould = count($r['would']); $nWait = count($r['wait']); $nSkip = count($r['skipped']) + count($r['errors']);
    if (!$nDel && !$nWould && !$nWait && !$nSkip) return 0;                                                  // yalnız dış kaynaklı adresler varsa özet gönderilmez (raporda görünür)
    $sent = 0; $board = (string)setting('board_title', 'Forum'); $url = rtrim((string)setting('board_url'), '/');
    foreach (ucl_report_recipients() as [$to, $name, $lang]) {
        [$subject, $body] = __in($lang, function () use ($r, $nDel, $nWould, $nWait, $nSkip, $board, $url) {
            $dry = $r['dry'] ? ' · ' . __('KURU ÇALIŞTIRMA') : '';
            $subject = __('{b}: Üye temizliği — silinen {d} · silinecek {w} · atlanan {s}{dry}', ['b' => $board, 'd' => $r['dry'] ? $nWould : $nDel, 'w' => $nWait, 's' => $nSkip, 'dry' => $dry]);
            $L = [];
            $L[] = __('E-postası geri dönen (kalıcı hatalı) üyeler için günlük temizlik çalıştı.');
            if ($r['dry']) $L[] = __('KURU ÇALIŞTIRMA: hiçbir üye silinmedi; aşağıda yalnızca silinebilecekler yazılıyor.');
            if ($r['kill']) $L[] = __('ACİL DURDURMA açık: otomatik silme yapılmadı.');
            $L[] = __('Politika: {p} · bekleme süresi: {g} gün', ['p' => ['off' => __('kapalı'), 'empty' => __('yalnız içeriği olmayanları sil'), 'all' => __('hepsini sil (içerik «Silinmiş üye» olarak saklanır)')][$r['policy']] ?? $r['policy'], 'g' => ucl_bounce_cfg()['grace']]);
            $L[] = '';
            $fmt = fn(array $x) => ' - ' . $x['name'] . ' <' . $x['email'] . '>';
            if ($r['deleted']) { $L[] = __('SİLİNENLER ({n})', ['n' => $nDel]) . ':'; foreach (array_slice($r['deleted'], 0, 50) as $x) $L[] = $fmt($x) . ' — ' . ($x['mode'] === 'full' ? __('içeriksiz, tamamen silindi') : __('içerik «Silinmiş üye» olarak saklandı')); if ($nDel > 50) $L[] = '   … +' . ($nDel - 50); $L[] = ''; }
            if ($r['would']) { $L[] = __('SİLİNEBİLECEKLER ({n})', ['n' => $nWould]) . ':'; foreach (array_slice($r['would'], 0, 50) as $x) $L[] = $fmt($x); $L[] = ''; }
            if ($r['wait']) { $L[] = __('SİLİNECEKLER — bekleme süresi dolunca ({n})', ['n' => $nWait]) . ':'; foreach (array_slice($r['wait'], 0, 50) as $x) $L[] = $fmt($x) . ' — ' . fdate((int)$x['at']); if ($nWait > 50) $L[] = '   … +' . ($nWait - 50); $L[] = ''; }
            if ($r['skipped'] || $r['errors']) { $L[] = __('ATLANANLAR ({n})', ['n' => $nSkip]) . ':'; foreach (array_slice(array_merge($r['skipped'], $r['errors']), 0, 50) as $x) $L[] = $fmt($x) . ' — ' . $x['why']; $L[] = ''; }
            if ($r['capped']) $L[] = __('Bir çalışmada silinebilecek en çok üye sayısına ulaşıldı; kalanı sonraki çalışmada işlenir.');
            if (!empty($r['external'])) $L[] = __('Not: {n} üyenin adresi dış kaynaklı (API/yönetici/içe aktarma) geçersiz işaretlenmiş; bunlar otomatik silinmez, raporda görünür.', ['n' => (int)$r['external']]);
            $L[] = __('Rapor ve işlemler: {u}', ['u' => $url . '/yonetim/temizlik/geri-donenler/']);
            $L[] = __('Bir üyeyi korumak için e-posta adresini düzeltmesi yeterlidir ya da raporda «Beyaz listeye al» deyin. Tüm otomatik silmeyi durdurmak için: Ayarlar → Üye temizliği → ACİL DURDURMA.');
            return [$subject, implode("\n", $L)];
        });
        queue_mail($to, $name, $subject, $body); $sent++;
    }
    return $sent;
}
/** Günlük görev: IP yasak süresi dolumu, eski IP kayıtları, bounce politikası, özet e-postası. */
function ucl_run_daily(array $opt = []): array
{
    ucl_ensure_schema(true);
    $out = ['ip_expired' => ucl_ip_expire(), 'ip_purged' => ucl_ip_purge_old(), 'backup_purged' => ucl_backup_purge()];
    $r = ucl_bounce_run(['dry' => !empty($opt['dry'])]); $out['bounce'] = $r;
    $out['mails'] = empty($opt['no_mail']) ? ucl_bounce_mail($r) : 0;
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['cleanup_last_run', (string)time()]);
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['cleanup_last_info', json_encode(['deleted' => count($r['deleted']), 'would' => count($r['would']), 'wait' => count($r['wait']), 'skipped' => count($r['skipped']) + count($r['errors']), 'dry' => $r['dry'], 'kill' => $r['kill']])]);
    if ($r['deleted'] || $r['would']) ucl_log($r['dry'] ? 'bounce_dry' : 'bounce_auto', count($r['deleted']) ?: count($r['would']), implode(', ', array_slice(array_column($r['deleted'] ?: $r['would'], 'name'), 0, 20)), 'cron', 0);
    return $out;
}
