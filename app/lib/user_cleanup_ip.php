<?php
declare(strict_types=1);
/**
 * ÜYE TEMİZLİĞİ — IP kayıtları, IP yasağı ve yıldırılan IP'ler (app/lib/user_cleanup.php yükler).
 *
 *  - user_ips: kayıt / giriş / mesaj yazarken (en çok günde bir güncelleme) üyenin IP'si kaydedilir; XenForo'dan taşınan IP günlüğü içe aktarılabilir (ucl_ip_import_xf).
 *    «Mesajlarda IP adresini kaydetme» (hide_ip_posts) açıksa HİÇBİR IP kaydedilmez/gösterilmez.
 *  - ip_bans: yönetimden verilen süreli yasaklar. gate.php yalnız `banned_ips` ayarını okuduğu için aktif yasaklar bu ayarda «ÜYE TEMİZLİĞİ» işaretli bir bloğa
 *    yansıtılır (elle girilen satırlara dokunulmaz); süresi dolanlar ucl_ip_expire() ile kendiliğinden düşer (her istekte ucuz denetim + günlük görev).
 *  - KORUMALAR: kendi IP'n, yönetici/moderatörlerin bilinen IP'leri, özel/yerel/ayrılmış aralıklar yasaklanamaz; IPv4 /24'ten, IPv6 /48'den geniş aralık reddedilir;
 *    ortak IP (NAT/okul/şirket/operatör) uyarısı için aynı IP'yi kullanan diğer hesaplar ve son 30 günde onaylı üye sayısı hesaplanır.
 */

// ================================================================ 1) adres yardımcıları
/** IP'yi kurallı metne çevirir (IPv4-eşlemeli IPv6 → IPv4, IPv6 sıkıştırılmış küçük harf); geçersizse null. */
function ucl_ip_norm(string $ip): ?string
{
    $ip = trim($ip); if ($ip === '' || strlen($ip) > 45) return null;
    $b = @inet_pton($ip); if ($b === false) return null;
    if (strlen($b) === 16 && strncmp($b, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12) === 0) $b = substr($b, 12);
    return (string)inet_ntop($b);
}
/** Paketlenmiş adres herkese açık (yönlendirilebilir) mi? Özel, yerel, döngü, bağlantı-yerel, CGNAT, çoklu yayın, ayrılmış aralıklar false. (Belgeleme aralıkları 203.0.113/24 vb. serbesttir.) */
function ucl_ip_is_public(string $p): bool
{
    if (strlen($p) === 4) {
        $a = ord($p[0]); $b = ord($p[1]); $c = ord($p[2]);
        if ($a === 0 || $a === 10 || $a === 127 || $a >= 224) return false;
        if ($a === 100 && $b >= 64 && $b <= 127) return false;                    // 100.64.0.0/10 (operatör CGNAT)
        if ($a === 169 && $b === 254) return false;
        if ($a === 172 && $b >= 16 && $b <= 31) return false;
        if ($a === 192 && $b === 168) return false;
        if ($a === 192 && $b === 0 && $c === 0) return false;
        if ($a === 198 && ($b === 18 || $b === 19)) return false;
        return true;
    }
    if (strlen($p) === 16) {
        if ($p === str_repeat("\0", 16) || $p === str_repeat("\0", 15) . "\1") return false;
        $f = ord($p[0]);
        if (($f & 0xFE) === 0xFC) return false;                                      // fc00::/7
        if ($f === 0xFE && (ord($p[1]) & 0xC0) === 0x80) return false;               // fe80::/10
        if ($f === 0xFF) return false;                                               // ff00::/8
        if (strncmp($p, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12) === 0) return false;
        return true;
    }
    return false;
}
function ucl_ip_mask(string $p, int $bits): string
{
    $o = '';
    for ($i = 0, $n = strlen($p); $i < $n; $i++) { $keep = max(0, min(8, $bits - $i * 8)); $o .= chr(ord($p[$i]) & ((0xFF << (8 - $keep)) & 0xFF)); }
    return $o;
}
function ucl_ip_last(string $p, int $bits): string
{
    $o = '';
    for ($i = 0, $n = strlen($p); $i < $n; $i++) { $keep = max(0, min(8, $bits - $i * 8)); $o .= chr(ord($p[$i]) | (~((0xFF << (8 - $keep)) & 0xFF) & 0xFF)); }
    return $o;
}
/**
 * Yasaklanacak adresi/aralığı doğrular ve kurallı hâle getirir.
 * @return array{ok:bool,ip:string,kind:string,bits:int,msg:string}
 */
function ucl_ip_validate(string $in): array
{
    $bad = fn(string $m) => ['ok' => false, 'ip' => '', 'kind' => '', 'bits' => 0, 'msg' => $m];
    $in = trim($in);
    if ($in === '' || strlen($in) > 64 || preg_match('~[\s*#,;]~', $in)) return $bad(__('IP adresi ya da aralığı (örn. 203.0.113.9 veya 203.0.113.0/24) geçerli değil.'));
    if (str_contains($in, '/')) {
        [$net, $bits] = explode('/', $in, 2);
        $nb = @inet_pton($net); if ($nb === false || !ctype_digit($bits) || strlen($bits) > 3) return $bad(__('IP adresi ya da aralığı (örn. 203.0.113.9 veya 203.0.113.0/24) geçerli değil.'));
        $bits = (int)$bits; $max = strlen($nb) === 4 ? 32 : 128;
        if (strlen($nb) === 16 && strncmp($nb, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12) === 0) return $bad(__('IP adresi ya da aralığı (örn. 203.0.113.9 veya 203.0.113.0/24) geçerli değil.'));
        if ($bits > $max) return $bad(__('IP adresi ya da aralığı (örn. 203.0.113.9 veya 203.0.113.0/24) geçerli değil.'));
        if ($bits < (strlen($nb) === 4 ? 24 : 48)) return $bad(__('Aralık çok geniş: IPv4 için en çok /24, IPv6 için en çok /48 yasaklanabilir.'));
        $first = ucl_ip_mask($nb, $bits); $last = ucl_ip_last($nb, $bits);
        if (!ucl_ip_is_public($first) || !ucl_ip_is_public($last)) return $bad(__('Özel, yerel ya da ayrılmış adres aralıkları yasaklanamaz.'));
        return ['ok' => true, 'ip' => (string)inet_ntop($first) . ($bits === $max ? '' : '/' . $bits), 'kind' => $bits === $max ? 'ip' : 'cidr', 'bits' => $bits, 'msg' => ''];
    }
    $n = ucl_ip_norm($in); if ($n === null) return $bad(__('IP adresi ya da aralığı (örn. 203.0.113.9 veya 203.0.113.0/24) geçerli değil.'));
    $p = (string)inet_pton($n);
    if (!ucl_ip_is_public($p)) return $bad(__('Özel, yerel ya da ayrılmış adresler yasaklanamaz.'));
    return ['ok' => true, 'ip' => $n, 'kind' => 'ip', 'bits' => strlen($p) === 4 ? 32 : 128, 'msg' => ''];
}

// ================================================================ 2) IP kaydı
function ucl_ip_logging_on(): bool { return setting('hide_ip_posts') !== '1' && ucl_on('cleanup_ip_log', true); }
/** Üyenin IP'sini kaydeder (oturumda aynı üye+IP için günde bir kez). $source: register | login | post | import. */
function ucl_ip_touch(int $uid, string $source = 'post', ?string $ip = null): void
{
    if ($uid <= 0 || !ucl_ip_logging_on()) return;
    $ip = ucl_ip_norm($ip ?? (function_exists('client_ip') ? client_ip() : '')); if ($ip === null) return;
    $now = time(); $key = $uid . '|' . $ip;
    if (isset($_SESSION) && is_array($_SESSION)) {
        $c = is_array($_SESSION['ucl_ipc'] ?? null) ? $_SESSION['ucl_ipc'] : [];
        if (($c[$key] ?? 0) > $now - 86400) return;
        $c[$key] = $now; $_SESSION['ucl_ipc'] = array_slice($c, -6, null, true);
    }
    try {
        q('INSERT INTO user_ips (user_id,ip,first_at,last_at,hits,source) VALUES (?,?,?,?,1,?)
           ON DUPLICATE KEY UPDATE hits=IF(last_at<?, hits+1, hits), last_at=IF(last_at<?, ?, last_at)', [$uid, $ip, $now, $now, mb_substr($source, 0, 12), $now - 86400, $now - 86400, $now]);
    } catch (Throwable $e) { error_log('[forum] ucl_ip_touch: ' . $e->getMessage()); }
}
/** Eski IP kayıtlarını siler (saklama süresi ayarı). Döner: silinen satır. */
function ucl_ip_purge_old(): int
{
    $d = ucl_int('cleanup_ip_retention_days', 365, 0, 3650); if ($d <= 0) return 0;
    return q('DELETE FROM user_ips WHERE last_at<? LIMIT 20000', [time() - $d * 86400])->rowCount();
}
/** Bir üyenin bilinen IP'leri (user_ips + mesajlardaki IP), her biri için aynı IP'yi kullanan diğer hesap sayıları. */
function ucl_ip_user_ips(int $uid): array
{
    if (setting('hide_ip_posts') === '1') return [];
    $rows = [];
    foreach (all('SELECT ip, first_at, last_at, hits, source FROM user_ips WHERE user_id=? ORDER BY last_at DESC LIMIT 80', [$uid]) as $r) $rows[$r['ip']] = $r;
    foreach (all("SELECT ip, MIN(created_at) first_at, MAX(created_at) last_at, COUNT(*) hits FROM posts WHERE user_id=? AND ip<>'' GROUP BY ip ORDER BY last_at DESC LIMIT 40", [$uid]) as $r) {
        $n = ucl_ip_norm((string)$r['ip']); if ($n === null) continue;
        if (isset($rows[$n])) { $rows[$n]['first_at'] = min((int)$rows[$n]['first_at'], (int)$r['first_at']); $rows[$n]['last_at'] = max((int)$rows[$n]['last_at'], (int)$r['last_at']); continue; }
        $rows[$n] = ['ip' => $n, 'first_at' => $r['first_at'], 'last_at' => $r['last_at'], 'hits' => $r['hits'], 'source' => 'post'];
    }
    uasort($rows, fn($a, $b) => (int)$b['last_at'] <=> (int)$a['last_at']);
    $rows = array_slice($rows, 0, 40, true); $st = ucl_ip_stats(array_keys($rows), $uid);
    foreach ($rows as $ip => &$r) { $r['others'] = $st[$ip]['others'] ?? 0; $r['active'] = $st[$ip]['active'] ?? 0; } unset($r);
    return array_values($rows);
}
/** Tek adresler için: [ip => [others (başka hesap sayısı), active (son 30 günde giriş yapmış onaylı üye)]]. */
function ucl_ip_stats(array $ips, int $exceptUid = 0): array
{
    $ips = array_values(array_unique(array_filter(array_map('strval', $ips)))); if (!$ips) return [];
    $ph = implode(',', array_fill(0, count($ips), '?')); $out = [];
    $sql = "SELECT t.ip, COUNT(DISTINCT t.uid) n, COUNT(DISTINCT CASE WHEN u.state='valid' AND u.last_seen>? THEN t.uid END) act
            FROM (SELECT ip, user_id uid FROM user_ips WHERE ip IN ($ph) UNION SELECT ip, user_id uid FROM posts WHERE ip IN ($ph) AND user_id>0) t
            JOIN users u ON u.id=t.uid WHERE t.uid<>? GROUP BY t.ip";
    foreach (all($sql, array_merge([time() - 30 * 86400], $ips, $ips, [$exceptUid])) as $r) $out[(string)$r['ip']] = ['others' => (int)$r['n'], 'active' => (int)$r['act']];
    return $out;
}
/** Tek adres ya da aralık için ortak kullanım bilgisi: [users (farklı hesap), active (son 30 günde onaylı üye), sample (örnek üye no)]. */
function ucl_ip_target_stats(string $norm, int $exceptUid = 0): array
{
    if (!str_contains($norm, '/')) { $s = ucl_ip_stats([$norm], $exceptUid)[$norm] ?? ['others' => 0, 'active' => 0]; return ['users' => $s['others'], 'active' => $s['active']]; }
    [$net, $bits] = explode('/', $norm, 2); $nb = (string)inet_pton($net); $uids = [];
    if (strlen($nb) === 4) {
        $lo = (int)sprintf('%u', ip2long($net)); $hi = (int)sprintf('%u', ip2long((string)inet_ntop(ucl_ip_last($nb, (int)$bits))));
        foreach (all('SELECT DISTINCT user_id FROM user_ips WHERE INET_ATON(ip) BETWEEN ? AND ?', [$lo, $hi]) as $r) $uids[(int)$r['user_id']] = true;
        foreach (all("SELECT DISTINCT user_id FROM posts WHERE ip<>'' AND user_id>0 AND INET_ATON(ip) BETWEEN ? AND ?", [$lo, $hi]) as $r) $uids[(int)$r['user_id']] = true;
    } else {
        foreach (all("SELECT DISTINCT user_id, ip FROM user_ips WHERE ip LIKE '%:%'") as $r) if (ip_in_list((string)$r['ip'], $norm)) $uids[(int)$r['user_id']] = true;
        foreach (all("SELECT DISTINCT user_id, ip FROM posts WHERE ip LIKE '%:%' AND user_id>0") as $r) if (ip_in_list((string)$r['ip'], $norm)) $uids[(int)$r['user_id']] = true;
    }
    unset($uids[$exceptUid]); $ids = array_keys($uids); $act = 0;
    if ($ids) $act = (int)val("SELECT COUNT(*) FROM users WHERE id IN (" . implode(',', array_map('intval', array_slice($ids, 0, 2000))) . ") AND state='valid' AND last_seen>?", [time() - 30 * 86400]);
    return ['users' => count($ids), 'active' => $act];
}
/** Yönetici/moderatörlerin bilinen IP adresleri (kullanıcı IP kaydı + mesajları + yönetim günlüğü). */
function ucl_ip_staff_ips(): array
{
    static $m = null; if ($m !== null) return $m;
    $staff = '(u.is_admin=1 OR u.is_mod=1 OR u.group_id IN (3,4))'; $m = [];
    foreach (all("SELECT DISTINCT ui.ip FROM user_ips ui JOIN users u ON u.id=ui.user_id WHERE $staff") as $r) $m[(string)$r['ip']] = true;
    foreach (all("SELECT DISTINCT p.ip FROM posts p JOIN users u ON u.id=p.user_id WHERE p.ip<>'' AND $staff") as $r) if (($n = ucl_ip_norm((string)$r['ip'])) !== null) $m[$n] = true;
    foreach (all("SELECT DISTINCT ip FROM mod_log WHERE ip<>''") as $r) if (($n = ucl_ip_norm((string)$r['ip'])) !== null) $m[$n] = true;
    return $m = array_keys($m);
}
/** Bu hedef (doğrulanmış adres/aralık) korumalı bir adresi kapsıyor mu? Döner: neden ya da ''. */
function ucl_ip_protected(string $norm, string $own = ''): string
{
    if ($own === '' && PHP_SAPI !== 'cli' && function_exists('client_ip')) $own = client_ip();
    if ($own !== '' && ip_in_list($own, $norm)) return __('Kendi IP adresinizi (ya da kendi adresinizi kapsayan bir aralığı) yasaklayamazsınız.');
    foreach (ucl_ip_staff_ips() as $ip) if (ip_in_list((string)$ip, $norm)) return __('Bu adres/aralık bir yönetici ya da moderatörün bilinen IP adresini kapsıyor; yasaklanamaz.');
    return '';
}

// ================================================================ 3) yasak listesi (ip_bans + banned_ips bloğu)
/** Aktif «ban» yasaklarını banned_ips ayarındaki işaretli bloğa yazar (elle girilen satırlar korunur). */
function ucl_ip_sync(): void
{
    $pdo = db(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $cur = (string)val("SELECT v FROM settings WHERE k='banned_ips' FOR UPDATE");
        $clean = (string)preg_replace('~' . preg_quote(UCL_BEGIN, '~') . '.*?' . preg_quote(UCL_END, '~') . '\R?~su', '', $cur);
        $rows = all("SELECT ip FROM ip_bans WHERE kind='ban' AND (expires_at=0 OR expires_at>?) ORDER BY id", [time()]);
        $block = $rows ? UCL_BEGIN . "\n" . implode("\n", array_column($rows, 'ip')) . "\n" . UCL_END : '';
        $clean = rtrim($clean, "\r\n"); $new = $clean . ($block !== '' ? ($clean !== '' ? "\n" : '') . $block : '');
        if ($new !== $cur) q('REPLACE INTO settings (k,v) VALUES (?,?)', ['banned_ips', $new]);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); error_log('[forum] ucl_ip_sync: ' . $e->getMessage()); }
}
/** Bir sonraki yasak/yıldırma bitiş zamanını ayara yazar (0 = süreli kayıt yok). */
function ucl_ip_next_expiry(): void
{
    $n = (int)val('SELECT COALESCE(MIN(expires_at),0) FROM ip_bans WHERE expires_at>0');
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['cleanup_ip_next_expiry', (string)$n]);
}
/** Süresi dolan yasakları/yıldırmaları siler ve listeyi yeniler. Döner: silinen sayısı. */
function ucl_ip_expire(): int
{
    $n = q('DELETE FROM ip_bans WHERE expires_at>0 AND expires_at<=?', [time()])->rowCount();
    ucl_ip_sync(); ucl_ip_next_expiry();
    return $n;
}
/** Her istekte ucuz denetim: ayardaki «sonraki bitiş» geldiyse yasakları yeniler (bellekteki ayardan okur; sorgu yok). */
function ucl_ip_maybe_expire(): void
{
    $next = (int)setting('cleanup_ip_next_expiry', '0');
    if ($next > 0 && $next <= time()) { try { ucl_ip_expire(); } catch (Throwable $e) { error_log('[forum] ucl_ip_expire: ' . $e->getMessage()); } }
}
/** Bu IP yıldırılan bir adres/aralık mı? (yalnız POST isteklerinde sorulur) */
function ucl_ip_discouraged(string $ip): bool
{
    static $list = null;
    if ($list === null) { try { $list = implode("\n", array_column(all("SELECT ip FROM ip_bans WHERE kind='discourage' AND (expires_at=0 OR expires_at>?)", [time()]), 'ip')); } catch (Throwable) { $list = ''; } }
    return $list !== '' && $ip !== '' && ip_in_list($ip, $list);
}
/**
 * IP yasağı ya da IP yıldırması ekler. $opt: kind (ban|discourage) · days (0 = kalıcı) · reason · user_id (yasağın doğduğu üye) · actor · ack_shared (ortak IP uyarısı onaylandı) · own_ip.
 * @return array{ok:bool,msg:string,code?:string,ip?:string,users?:int,active?:int}
 */
function ucl_ip_ban_add(string $input, array $opt = []): array
{
    $opt += ['kind' => 'ban', 'days' => 0, 'reason' => '', 'user_id' => 0, 'actor' => ucl_actor(), 'ack_shared' => false, 'own_ip' => ''];
    $kind = $opt['kind'] === 'discourage' ? 'discourage' : 'ban';
    $v = ucl_ip_validate($input); if (!$v['ok']) return ['ok' => false, 'code' => 'invalid', 'msg' => $v['msg']];
    if ($why = ucl_ip_protected($v['ip'], (string)$opt['own_ip'])) return ['ok' => false, 'code' => 'protected', 'msg' => $why, 'ip' => $v['ip']];
    $st = ucl_ip_target_stats($v['ip'], (int)$opt['user_id']);
    if (($st['users'] >= 3 || $st['active'] >= 2) && empty($opt['ack_shared']))
        return ['ok' => false, 'code' => 'shared', 'ip' => $v['ip'], 'users' => $st['users'], 'active' => $st['active'],
                'msg' => __('Bu adres ({ip}) başka {n} hesapla paylaşılıyor (son 30 günde giriş yapan onaylı üye: {a}). Okul, şirket ya da operatör ortak adresi olabilir; onay kutusunu işaretlemeden yasaklanmaz.', ['ip' => $v['ip'], 'n' => $st['users'], 'a' => $st['active']])];
    $days = max(0, min(3650, (int)$opt['days'])); $exp = $days > 0 ? time() + $days * 86400 : 0;
    q('INSERT INTO ip_bans (ip,kind,reason,user_id,by_user_id,created_at,expires_at) VALUES (?,?,?,?,?,?,?)
       ON DUPLICATE KEY UPDATE reason=VALUES(reason), user_id=VALUES(user_id), by_user_id=VALUES(by_user_id), created_at=VALUES(created_at), expires_at=VALUES(expires_at)',
      [$v['ip'], $kind, mb_substr((string)$opt['reason'], 0, 255), (int)$opt['user_id'], (int)$opt['actor'], time(), $exp]);
    if ($kind === 'ban') ucl_ip_sync();
    ucl_ip_next_expiry();
    try { mod_log($kind === 'ban' ? 'ip_ban' : 'ip_discourage', 'user', (int)$opt['user_id'], mb_substr($v['ip'] . ($days ? " ($days)" : ' (∞)') . ((string)$opt['reason'] !== '' ? ' · ' . $opt['reason'] : ''), 0, 480)); } catch (Throwable) {}
    return ['ok' => true, 'ip' => $v['ip'], 'users' => $st['users'], 'active' => $st['active'], 'msg' => $kind === 'ban' ? __('{ip} yasaklandı.', ['ip' => $v['ip']]) : __('{ip} yıldırılan adres olarak işaretlendi.', ['ip' => $v['ip']])];
}
function ucl_ip_ban_remove(int $id, int $actor = 0): bool
{
    $r = one('SELECT * FROM ip_bans WHERE id=?', [$id]); if (!$r) return false;
    q('DELETE FROM ip_bans WHERE id=?', [$id]);
    if ($r['kind'] === 'ban') ucl_ip_sync();
    ucl_ip_next_expiry();
    try { mod_log('ip_unban', 'user', (int)$r['user_id'], mb_substr((string)$r['ip'] . ' · ' . $r['kind'], 0, 480)); } catch (Throwable) {}
    return true;
}

// ================================================================ 4) XenForo IP günlüğünü içe aktarma
/** forum_xf_kaynak.xf_ip → user_ips (kaynak veritabanı SALT OKUNUR; tekrarlanabilir). Döner: [ok, eklenen/güncellenen satır, ileti]. */
function ucl_ip_import_xf(): array
{
    if (setting('hide_ip_posts') === '1') return ['ok' => false, 'rows' => 0, 'msg' => __('«Mesajlarda IP adresini kaydetme» açık olduğu için IP içe aktarılmadı.')];
    $src = (preg_match('/^\w+$/', (string)getenv('XF_DB')) ? getenv('XF_DB') : 'forum_xf_kaynak');
    if (!val('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=? LIMIT 1', [$src, 'xf_ip'])) return ['ok' => false, 'rows' => 0, 'msg' => __('Kaynak tablo (forum_xf_kaynak.xf_ip) bulunamadı.')];
    $n = q("INSERT INTO user_ips (user_id,ip,first_at,last_at,hits,source)
            SELECT x.user_id, INET6_NTOA(x.ip), MIN(x.log_date), MAX(x.log_date), COUNT(*), IF(SUM(x.action='register')>0,'register','import')
            FROM `$src`.xf_ip x JOIN users u ON u.id=x.user_id WHERE x.user_id>0 AND LENGTH(x.ip) IN (4,16) AND x.log_date>0 GROUP BY x.user_id, x.ip
            ON DUPLICATE KEY UPDATE first_at=LEAST(first_at, VALUES(first_at)), last_at=GREATEST(last_at, VALUES(last_at)), hits=GREATEST(hits, VALUES(hits)), source=IF(source='register' OR VALUES(source)='register','register',source)")->rowCount();
    return ['ok' => true, 'rows' => $n, 'msg' => __('{n} IP kaydı içe aktarıldı.', ['n' => $n])];
}
