<?php
declare(strict_types=1);
/**
 * DIŞ ENTEGRASYON API'Sİ — EŞİTLEME (İTME): forum, belirlenen zamanlarda YBS sistemine değişiklikleri kendisi gönderir (YBS ayrıca GET ile de çekebilir; iki mod birlikte çalışır).
 * Çalıştıran: tools/api_sync.php (cron her 5 dk; çalışma zamanını kendisi karar verir), yönetimdeki «Şimdi eşitle» ve «Kuru çalıştırma».
 *
 *  • İMZA: `X-YBS-Signature: t=<unix>, v1=<hex>`; hex = HMAC-SHA256(sync_secret, "<t>.<ham gövde>"). Alıcı |şimdi − t| ≤ 300 sn kabul eder (yeniden oynatma koruması).
 *  • PAKET: en çok 200 değişiklik (+ en çok 200 engel kaydı) / istek. Aynı paket yeniden denenirse AYNI `batch` numarası ve aynı aralıkla gider (alıcı tekilleştirebilir).
 *    Paket içeriği saklanmaz (kişisel veri günlüğe girmez): (from_id, to_id] aralığından her denemede yeniden üretilir.
 *  • YENİDEN DENEME: 1 dk · 5 dk · 15 dk · 1 sa · 3 sa bekleyerek 6 deneme; sonra ÖLÜ MEKTUP (paket «dead», akış DURUR, yönetimde «yeniden dene» / «atla»). 2xx = başarı.
 *  • SSRF: yalnız http(s); adres çözümlenir, çözülen HER IP denetlenir (bağlantı-yerel/metadata 169.254.0.0/16, fe80::/10, çok noktaya yayın, ayrılmış aralıklar HER ZAMAN reddedilir;
 *    loopback + özel ağ yalnız «özel ağa izin ver» işaretliyse); bağlantı DOĞRULANMIŞ IP'ye sabitlenir (DNS yeniden bağlama koruması); yönlendirme İZLENMEZ; 10 sn zaman aşımı; yanıt 64 KB ile sınırlı; vekil kullanılmaz.
 *  • DEĞİŞMEZLER: itilen «pazarlama» kişileri api_contacts_fetch() ile üretilir (engelli/rızasız adres ASLA girmez); engel kayıtları alıcıya yalnız EKLENMESİ için bildirilir.
 */
require_once __DIR__ . '/lib.php';

const API_SYNC_MAX_TRIES = 6;
const API_SYNC_BACKOFF = [1 => 60, 2 => 300, 3 => 900, 4 => 3600, 5 => 10800];       // n. başarısız denemeden sonraki bekleme (sn)

// ================================================================ 1) SSRF koruması
/** IP sınıfı: 'public' | 'private' (loopback, RFC1918, CGNAT, ULA — yalnız «özel ağa izin ver» ile) | 'blocked' (HER ZAMAN reddedilir). */
function api_ip_class(string $ip): string
{
    $ip = api_ip_normalize($ip); $b = @inet_pton($ip); if ($b === false) return 'blocked';
    if (strlen($b) === 16) {                                                          // IPv6
        if (ip_in_list($ip, "fd00:ec2::254/128\n64:ff9b:1::/48")) return 'blocked';                              // bulut metadata (AWS IPv6) ve yerel kullanımlı NAT64: ULA/public sayılmadan ÖNCE
        if (ip_in_list($ip, '64:ff9b::/96')) return api_ip_class((string)inet_ntop(substr($b, 12)));         // NAT64: gömülü IPv4 kuralıyla
        if (ip_in_list($ip, "::1/128\nfc00::/7\nfec0::/10")) return 'private';
        if (ip_in_list($ip, "::/128\nfe80::/10\nff00::/8\n2001:db8::/32\n100::/64\n2001::/32\n2001:10::/28\n2002::/16")) return 'blocked';
        return 'public';
    }
    if (ip_in_list($ip, "100.100.100.200/32\n0.0.0.0/8\n169.254.0.0/16\n192.0.0.0/24\n192.0.2.0/24\n198.18.0.0/15\n198.51.100.0/24\n203.0.113.0/24\n224.0.0.0/4\n240.0.0.0/4\n255.255.255.255/32")) return 'blocked';
    if (ip_in_list($ip, "127.0.0.0/8\n10.0.0.0/8\n172.16.0.0/12\n192.168.0.0/16\n100.64.0.0/10")) return 'private';
    return 'public';
}
/** Ana makine adının TÜM IP'leri (A + AAAA): IPv4 önce. */
function api_resolve_host(string $host): array
{
    $h = trim($host, '[]'); if (filter_var($h, FILTER_VALIDATE_IP)) return [$h];
    $ips = [];
    foreach ((array)@gethostbynamel($h) as $ip) $ips[] = (string)$ip;                  // sistem çözümleyicisi (/etc/hosts dahil)
    foreach ((array)@dns_get_record($h, DNS_A | DNS_AAAA) as $r) { if (!empty($r['ip'])) $ips[] = (string)$r['ip']; elseif (!empty($r['ipv6'])) $ips[] = (string)$r['ipv6']; }
    $ips = array_values(array_unique($ips)); usort($ips, fn($a, $b) => str_contains($a, ':') <=> str_contains($b, ':'));
    return $ips;
}
/**
 * Hedef adres denetimi. Döner: ['ok'=>true, 'url','scheme','host','port','ip'] ya da ['ok'=>false, 'error'=>kod]
 * kodlar: url_invalid · url_scheme · url_userinfo · url_port · dns_failed · ssrf_blocked · ssrf_private
 */
function api_ssrf_check(string $url, bool $allowPrivate): array
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 500 || preg_match('~[\x00-\x20\x7f]~', $url)) return ['ok' => false, 'error' => 'url_invalid'];
    $u = parse_url($url); if ($u === false || empty($u['scheme'])) return ['ok' => false, 'error' => 'url_invalid'];
    $scheme = strtolower((string)$u['scheme']); if (!in_array($scheme, ['http', 'https'], true)) return ['ok' => false, 'error' => 'url_scheme'];
    if (empty($u['host'])) return ['ok' => false, 'error' => 'url_invalid'];
    if (isset($u['user']) || isset($u['pass'])) return ['ok' => false, 'error' => 'url_userinfo'];
    $port = (int)($u['port'] ?? ($scheme === 'https' ? 443 : 80)); if ($port < 1 || $port > 65535) return ['ok' => false, 'error' => 'url_port'];
    $host = strtolower(trim((string)$u['host'], '[]')); $ips = api_resolve_host($host);
    if (!$ips) return ['ok' => false, 'error' => 'dns_failed'];
    $cls = [];
    foreach ($ips as $ip) { $c = api_ip_class($ip); if ($c === 'blocked') return ['ok' => false, 'error' => 'ssrf_blocked']; if ($c === 'private' && !$allowPrivate) return ['ok' => false, 'error' => 'ssrf_private']; $cls[$c] = true; }
    if ($scheme === 'http' && isset($cls['public'])) return ['ok' => false, 'error' => 'url_http_public'];       // gövde e-posta/ad taşır: genel internete düz HTTP ile GİTMEZ (imza bütünlük verir, gizlilik vermez)
    return ['ok' => true, 'url' => $url, 'scheme' => $scheme, 'host' => $host, 'port' => $port, 'ip' => $ips[0]];
}
function api_ssrf_message(string $code): string
{
    return match ($code) {
        'url_invalid' => __('Adres geçersiz.'), 'url_scheme' => __('Adres http:// ya da https:// ile başlamalı.'), 'url_userinfo' => __('Adreste kullanıcı adı/parola olamaz.'), 'url_port' => __('Kapı numarası geçersiz.'),
        'dns_failed' => __('Adres çözümlenemedi (DNS).'),
        'url_http_public' => __('Genel internet adresleri için https:// zorunludur; http:// yalnızca özel ağda («özel ağa izin ver») kullanılabilir.'),
        'ssrf_blocked' => __('Adres izin verilmeyen bir aralığa çözümleniyor (bağlantı-yerel/metadata, çok noktaya yayın ya da ayrılmış adres). Bu aralıklar her zaman reddedilir.'),
        'ssrf_private' => __('Adres yerel/özel ağa çözümleniyor. Alıcınız yerel ağdaysa «özel ağa izin ver» kutusunu işaretleyin.'),
        default => $code,
    };
}

// ================================================================ 2) imza ve HTTP
function api_sync_signature(string $secret, int $t, string $body): string { return 't=' . $t . ', v1=' . hash_hmac('sha256', $t . '.' . $body, $secret); }
/** Alıcının doğrulaması (belge örneği ve sınama için): başlık değeri + ham gövde + gizli anahtar → true/false. */
function api_sync_verify(string $header, string $body, string $secret, int $tolerance = 300, ?int $now = null): bool
{
    if (!preg_match('~^t=(\d{9,11}),\s*v1=([0-9a-f]{64})$~', trim($header), $m)) return false;
    if (abs(($now ?? time()) - (int)$m[1]) > $tolerance) return false;
    return hash_equals(hash_hmac('sha256', $m[1] . '.' . $body, $secret), $m[2]);
}
/**
 * Doğrulanmış hedefe (api_ssrf_check) POST. Bağlantı DOĞRULANMIŞ IP'ye sabitlenir; yönlendirme izlenmez; vekil yok. Döner: ['code'=>int,'ms'=>int,'error'=>kısa kod]
 */
function api_sync_http_post(array $t, string $body, array $headers): array
{
    if (!function_exists('curl_init')) return ['code' => 0, 'ms' => 0, 'error' => 'curl_missing'];
    $t0 = microtime(true); $resp = 0; $cap = 65536;
    $ch = curl_init($t['url']);
    $opt = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
        CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_NOSIGNAL => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'YBS-Forum-Sync/1',
        CURLOPT_RESOLVE => [$t['host'] . ':' . $t['port'] . ':' . (str_contains((string)$t['ip'], ':') ? '[' . $t['ip'] . ']' : $t['ip'])],       // DNS yeniden bağlama (rebinding) koruması: doğrulanan IP'ye bağlan
        CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*', CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => function ($c, string $chunk) use (&$resp, $cap): int { $resp += strlen($chunk); return $resp > $cap ? 0 : strlen($chunk); }];
    $ca = (string)(ini_get('curl.cainfo') ?: ini_get('openssl.cafile'));
    if ($ca === '' || !is_file($ca)) foreach (['/etc/ssl/cert.pem', '/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $c) if (is_file($c)) { $opt[CURLOPT_CAINFO] = $c; break; }
    curl_setopt_array($ch, $opt); curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $no = curl_errno($ch);
    if (PHP_VERSION_ID < 80500) curl_close($ch);
    $err = '';
    if ($code === 0 || $no !== 0) $err = match (true) { $no === 28 => 'timeout', in_array($no, [6, 7], true) => 'connect_failed', in_array($no, [35, 51, 58, 60, 77, 83], true) => 'tls_error', $no === 23 => 'response_too_large', $no === 0 => '', default => 'curl_' . $no };
    if ($err === '' && $code >= 300 && $code < 400) $err = 'redirect_not_followed'; elseif ($err === '' && ($code < 200 || $code >= 300)) $err = 'http_' . $code;
    return ['code' => $code, 'ms' => (int)round((microtime(true) - $t0) * 1000), 'error' => $err];
}

// ================================================================ 3) paket üretimi
function api_sync_scopes(): array { return api_scopes_parse(api_cfg('api_sync_scopes')); }
/**
 * Engel listesi imleci «ts:n» — ts: son gönderilen kaydın güncelleme anı, n: o saniyedeki gönderilmiş kayıt sayısı; '' = baştan.
 * İmleç YALNIZ TAMSAYI içerir (teslimat günlüğüne e-posta/kişisel veri girmez). Yalnız KAPANMIŞ saniyeler (updated_at < şimdi) gönderilir:
 * aynı saniyede sonradan eklenen kayıt, imlecin gerisinde kalıp atlanmasın (içerik değişmeyen saniye grupları üzerinde ts+n sapması olmaz).
 */
function api_sync_sup_parse(string $c): array { return preg_match('~^(\d{1,11}):(\d{1,7})$~', $c, $m) ? [(int)$m[1], (int)$m[2]] : [0, 0]; }
/** İmleçten sonraki en çok $limit kayıt (güncelleme anı, adres sırasıyla). */
function api_sync_sup_rows(string $from, int $limit): array
{
    [$ts, $n] = api_sync_sup_parse($from);
    return all('SELECT email,reason,source,user_id,created_at,updated_at FROM mail_suppressions WHERE updated_at>=? AND updated_at<? ORDER BY updated_at, email LIMIT ' . max(0, $limit) . ' OFFSET ' . $n, [$ts, time()]);
}
/** $rows gönderildikten sonraki imleç. */
function api_sync_sup_next(string $from, array $rows): string
{
    if (!$rows) return $from;
    [$ts0, $n0] = api_sync_sup_parse($from); $last = (int)$rows[count($rows) - 1]['updated_at']; $c = 0;
    foreach ($rows as $r) if ((int)$r['updated_at'] === $last) $c++;
    return $last . ':' . ($last === $ts0 ? $n0 + $c : $c);
}
/** Bir paketin gövdesi. Kapsamlar yönetimdeki «itilecek veri» seçimidir (aynı kapsam sözlüğü). */
function api_sync_payload(array $b, int $attempt): array
{
    $sc = api_sync_scopes(); $wantM = in_array('members:read', $sc, true); $wantK = in_array('marketing:read', $sc, true); $wantS = in_array('suppressions:read', $sc, true);
    $p = ['v' => 1, 'event' => 'sync', 'batch' => (string)$b['batch'], 'attempt' => $attempt, 'sent_at' => api_iso(time()), 'site' => site_url(), 'scopes' => $sc];
    if ($wantM || $wantK) {
        $ch = all('SELECT id,type,user_id,created_at FROM api_changes WHERE id>? AND id<=? ORDER BY id', [(int)$b['from_id'], (int)$b['to_id']]);
        $p['from_id'] = (int)$b['from_id']; $p['to_id'] = (int)$b['to_id'];
        $ids = array_values(array_unique(array_map(fn($r) => (int)$r['user_id'], $ch)));
        $rows = $ids ? all(api_user_select() . ' WHERE u.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY u.id', $ids) : [];
        $by = []; foreach ($rows as $r) $by[(int)$r['id']] = $r;
        if ($wantM) { $p['changes'] = array_map(fn($r) => ['id' => (int)$r['id'], 'type' => (string)$r['type'], 'member_id' => (int)$r['user_id'], 'at' => api_iso((int)$r['created_at'])], $ch); $p['members'] = api_members_json($rows, $sc); }
        if ($wantK) {
            [$up] = $ids ? api_contacts_fetch(0, 0, $ids) : [[]]; $upIds = array_flip(array_column($up, 'member_id')); $loud = [];
            foreach ($ch as $r) if (in_array($r['type'], ['consent_changed', 'suppressed', 'status_changed', 'email_changed', 'deleted'], true)) $loud[(int)$r['user_id']] = true;
            $rem = [];
            foreach ($ids as $id) {
                if (isset($upIds[$id]) || !isset($loud[$id])) continue;
                $r = $by[$id] ?? null; $rem[] = ['member_id' => $id, 'status' => $r ? api_marketing_status($r, isset($r['mail_news']) ? (string)$r['mail_news'] : null, isset($r['s_reason']) ? (string)$r['s_reason'] : null) : 'deleted'];
            }
            $p['marketing'] = ['upsert' => $up, 'remove' => $rem];
        }
    }
    if ($wantS) { $withM = in_array('members:email', $sc, true);                                           // üye numarası (adres↔üye eşleşmesi) yalnız «e-posta» kapsamı da seçiliyse
        $p['suppressions'] = array_map(fn($r) => ['email' => (string)$r['email'], 'reason' => (string)$r['reason'], 'source' => (string)$r['source']] + ($withM ? ['member_id' => (int)$r['user_id'] > 0 ? (int)$r['user_id'] : null] : [])
            + ['at' => api_iso((int)$r['updated_at'])], api_sync_sup_rows((string)$b['sup_from'], (int)$b['n_sup'])); }
    return $p;
}
/** Sıradaki yeni paket (kayıt açılır; aralıklar sabitlenir). Gönderilecek bir şey yoksa null. */
function api_sync_next_batch(): ?array
{
    $sc = api_sync_scopes(); $cur = (int)api_cfg('api_sync_cursor'); $supCur = api_cfg('api_sync_sup_cursor'); $to = $cur; $n = 0; $supTo = $supCur; $ns = 0;
    if (in_array('members:read', $sc, true) || in_array('marketing:read', $sc, true)) {
        $r = one('SELECT COUNT(*) AS n, MAX(id) AS m FROM (SELECT id FROM api_changes WHERE id>? ORDER BY id LIMIT 200) t', [$cur]);
        $n = (int)($r['n'] ?? 0); $to = $n ? (int)$r['m'] : $cur;
    }
    if (in_array('suppressions:read', $sc, true)) {
        $rows = api_sync_sup_rows($supCur, 200); $ns = count($rows); $supTo = api_sync_sup_next($supCur, $rows);
    }
    if ($n === 0 && $ns === 0) return null;
    $id = insert('api_push', ['batch' => bin2hex(random_bytes(8)), 'from_id' => $cur, 'to_id' => $to, 'sup_from' => $supCur, 'sup_to' => $supTo, 'n_changes' => $n, 'n_sup' => $ns, 'created_at' => time()]);
    return one('SELECT * FROM api_push WHERE id=?', [$id]);
}

// ================================================================ 4) gönderim
/** Bir paketi gönderir; kaydı ve (başarıda) imleçleri günceller. Döner: [başarılı mı, kod, hata] */
function api_sync_deliver(array $b, array $target): array
{
    $secret = api_cfg('api_sync_secret'); $attempt = (int)$b['attempts'] + 1;
    $body = (string)json_encode(api_sync_payload($b, $attempt), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $r = api_sync_http_post($target, $body, ['Content-Type: application/json; charset=utf-8', 'Accept: application/json', 'X-YBS-Signature: ' . api_sync_signature($secret, time(), $body),
        'X-YBS-Batch: ' . $b['batch'], 'X-YBS-Attempt: ' . $attempt, 'X-YBS-Event: sync', 'Expect:']);
    $ok = $r['code'] >= 200 && $r['code'] < 300 && $r['error'] === '';
    if ($ok) {
        q("UPDATE api_push SET state='sent', attempts=?, code=?, ms=?, error='', done_at=?, next_try=0 WHERE id=?", [$attempt, $r['code'], $r['ms'], time(), (int)$b['id']]);
        if ((int)$b['to_id'] > (int)api_cfg('api_sync_cursor')) api_cfg_set('api_sync_cursor', (string)(int)$b['to_id']);
        if ((string)$b['sup_to'] !== '') api_cfg_set('api_sync_sup_cursor', (string)$b['sup_to']);
    } else {
        $dead = $attempt >= API_SYNC_MAX_TRIES;
        q('UPDATE api_push SET state=?, attempts=?, code=?, ms=?, error=?, next_try=?, done_at=? WHERE id=?', [$dead ? 'dead' : 'pending', $attempt, $r['code'], $r['ms'], mb_substr($r['error'], 0, 190), $dead ? 0 : time() + (API_SYNC_BACKOFF[$attempt] ?? 10800), $dead ? time() : 0, (int)$b['id']]);
    }
    return [$ok, $r['code'], $r['error']];
}
/** Kuru çalıştırma: ağ YOK, imleç/kayıt DEĞİŞMEZ; yalnız sayılar. */
function api_sync_dry(): array
{
    api_scan_if_stale();
    $sc = api_sync_scopes(); $cur = (int)api_cfg('api_sync_cursor'); $o = ['changes' => 0, 'members' => 0, 'upsert' => 0, 'remove' => 0, 'suppressions' => 0, 'batches' => 0];
    if (in_array('members:read', $sc, true) || in_array('marketing:read', $sc, true)) {
        $o['changes'] = (int)val('SELECT COUNT(*) FROM api_changes WHERE id>?', [$cur]);
        $ids = array_map('intval', array_column(all('SELECT DISTINCT user_id FROM api_changes WHERE id>?', [$cur]), 'user_id'));
        $o['members'] = count($ids);
        if (in_array('marketing:read', $sc, true)) {
            foreach (array_chunk($ids, 500) as $chunk) { [$up] = api_contacts_fetch(0, 0, $chunk); $o['upsert'] += count($up); }
            $o['remove'] = max(0, count($ids) - $o['upsert']);
        }
    }
    if (in_array('suppressions:read', $sc, true)) {
        [$ts, $n] = api_sync_sup_parse(api_cfg('api_sync_sup_cursor'));
        $o['suppressions'] = max(0, (int)val('SELECT COUNT(*) FROM mail_suppressions WHERE updated_at>=? AND updated_at<?', [$ts, time()]) - $n);
    }
    $o['batches'] = (int)max(ceil($o['changes'] / 200), ceil($o['suppressions'] / 200));
    return ['status' => 'dry'] + $o;
}
/**
 * Eşitleme çalıştırması. $o: dry (yalnız sayılar) · force (zamanlamayı ve bekleme sürelerini yok say) · budget (sn; süre bitince bırakır, kalan sonraki çalıştırmaya).
 * Döner: ['status' => ok|nothing|waiting|blocked_dead|halted|not_configured|no_secret|busy|error|dry, 'sent'=>n, 'failed'=>n, 'error'=>kod?]
 */
function api_sync_run(array $o = []): array
{
    $o += ['dry' => false, 'force' => false, 'budget' => 20]; api_schema_ensure(); $t0 = microtime(true);
    if (trim(api_cfg('api_sync_url')) === '') return ['status' => 'not_configured'];
    if ($o['dry']) return api_sync_dry();
    if (api_cfg('api_sync_halt') === '1') return ['status' => 'halted'];
    if (api_cfg('api_sync_secret') === '') return ['status' => 'no_secret'];
    if ((int)val('SELECT GET_LOCK(?, 0)', [api_lock_name('sync')]) !== 1) return ['status' => 'busy'];
    try {
        $target = api_ssrf_check(api_cfg('api_sync_url'), api_cfg('api_sync_allow_private') === '1');
        if (!$target['ok']) return api_sync_record(['status' => 'error', 'error' => $target['error'], 'sent' => 0, 'failed' => 0]);
        api_scan($o['force']);
        $sent = 0; $failed = 0; $status = 'nothing'; $err = '';
        while (microtime(true) - $t0 < max(5, (int)$o['budget'])) {
            if (one("SELECT id FROM api_push WHERE state='dead' LIMIT 1")) { $status = 'blocked_dead'; break; }
            $b = one("SELECT * FROM api_push WHERE state='pending' ORDER BY id LIMIT 1");
            if ($b && (int)$b['next_try'] > time() && !$o['force']) { $status = 'waiting'; break; }
            if (!$b) { $b = api_sync_next_batch(); if (!$b) { $status = $sent > 0 ? 'ok' : 'nothing'; break; } }
            [$ok, $code, $e] = api_sync_deliver($b, $target);
            if ($ok) { $sent++; $status = 'ok'; continue; }
            $failed++; $err = $e; $status = 'error'; break;
        }
        return api_sync_record(['status' => $status, 'error' => $err, 'sent' => $sent, 'failed' => $failed]);
    } finally { q('SELECT RELEASE_LOCK(?)', [api_lock_name('sync')]); }
}
/** Son çalışma durumunu kaydeder (yönetimde «son çalışma»). */
function api_sync_record(array $r): array
{
    $r['at'] = time(); api_cfg_set('api_sync_last_run', (string)$r['at']); api_cfg_set('api_sync_last_result', (string)json_encode($r));
    return $r;
}

// ================================================================ 5) zamanlama
/** «09:00,18:30» → ['09:00','18:30'] (geçerli, tekrarsız, sıralı). */
function api_sync_times_parse(string $s): array
{
    $o = []; foreach (preg_split('~[\s,;]+~', trim($s)) ?: [] as $x) if (preg_match('~^([01]?\d|2[0-3]):([0-5]\d)$~', $x, $m)) $o[sprintf('%02d:%s', (int)$m[1], $m[2])] = 1;
    $k = array_keys($o); sort($k); return $k;
}
function api_sync_tz(): DateTimeZone
{
    try { return new DateTimeZone(api_cfg('api_sync_tz') ?: 'Europe/Istanbul'); } catch (Throwable) { return new DateTimeZone('Europe/Istanbul'); }
}
/** Planlı anlar: [son planlı an ≤ now (0 = yok), sonraki planlı an > now (0 = yok)]. Aralık kipinde son çalışmaya göre. */
function api_sync_slots(int $now): array
{
    if (api_cfg('api_sync_mode') === 'times') {
        $times = api_sync_times_parse(api_cfg('api_sync_times')); if (!$times) return [0, 0]; $tz = api_sync_tz(); $prev = 0; $next = 0;
        for ($d = -1; $d <= 1; $d++) foreach ($times as $hm) {
            $dt = (new DateTimeImmutable('@' . $now))->setTimezone($tz)->modify(($d >= 0 ? '+' : '') . $d . ' day')->setTime((int)substr($hm, 0, 2), (int)substr($hm, 3, 2), 0)->getTimestamp();
            if ($dt <= $now) $prev = max($prev, $dt); else $next = $next ? min($next, $dt) : $dt;
        }
        return [$prev, $next];
    }
    $h = in_array((int)api_cfg('api_sync_interval_h'), [1, 3, 6, 12, 24], true) ? (int)api_cfg('api_sync_interval_h') : 6; $last = (int)api_cfg('api_sync_last_slot');
    return [$last, ($last ?: $now) + $h * 3600];
}
/** Zamanlanmış çalışma vakti geldi mi? */
function api_sync_due(int $now): bool
{
    if (api_cfg('api_sync_enabled') !== '1') return false;
    if (api_cfg('api_sync_mode') === 'times') { [$prev] = api_sync_slots($now); return $prev > 0 && $prev > (int)api_cfg('api_sync_last_slot'); }
    $h = in_array((int)api_cfg('api_sync_interval_h'), [1, 3, 6, 12, 24], true) ? (int)api_cfg('api_sync_interval_h') : 6;
    return $now >= (int)api_cfg('api_sync_last_slot') + $h * 3600 - 120;               // cron 5 dk aralıklı: 2 dk tolerans
}
/** Zamanlama değiştirildiğinde / etkinleştirildiğinde bir sonraki planlı ana beklemek için «son slot»u şimdiye çek. */
function api_sync_reset_slot(): void
{
    $now = time();
    api_cfg_set('api_sync_last_slot', (string)(api_cfg('api_sync_mode') === 'times' ? api_sync_slots($now)[0] : $now));
}
/**
 * cron çalışması (tools/api_sync.php): taramayı güncel tutar, günlük temizlik yapar, vakti gelmişse (ya da yeniden deneme zamanı gelen paket varsa) eşitler.
 * Döner: ['scan'=>…, 'prune'=>…, 'sync'=>…|null]
 */
function api_sync_tick(array $o = []): array
{
    api_schema_ensure(); $now = time(); $res = ['scan' => api_scan(false), 'prune' => api_prune(), 'sync' => null];
    if (trim(api_cfg('api_sync_url')) === '' || api_cfg('api_sync_halt') === '1') return $res;
    $retry = (bool)val("SELECT 1 FROM api_push WHERE state='pending' AND next_try<=? LIMIT 1", [$now]);
    $due = api_sync_due($now);
    if (!empty($o['force']) || $due || $retry) {
        if ($due || !empty($o['force'])) api_cfg_set('api_sync_last_slot', (string)(api_cfg('api_sync_mode') === 'times' ? api_sync_slots($now)[0] : $now));
        $res['sync'] = api_sync_run(['force' => !empty($o['force']), 'budget' => (int)($o['budget'] ?? 240)]);
    }
    return $res;
}
/** Yönetim özeti: bekleyen değişiklik, ölü paket, son sonuç, bir sonraki çalışma. */
function api_sync_status(): array
{
    $sc = api_sync_scopes(); $cur = (int)api_cfg('api_sync_cursor'); $last = json_decode(api_cfg('api_sync_last_result'), true);
    [$prev, $next] = api_sync_slots(time());
    return ['cursor' => $cur, 'latest' => api_changes_latest(), 'pending_changes' => (in_array('members:read', $sc, true) || in_array('marketing:read', $sc, true)) ? (int)val('SELECT COUNT(*) FROM api_changes WHERE id>?', [$cur]) : 0,
        'dead' => (int)val("SELECT COUNT(*) FROM api_push WHERE state='dead'"), 'pending_batches' => (int)val("SELECT COUNT(*) FROM api_push WHERE state='pending'"),
        'last' => is_array($last) ? $last : null, 'next' => api_cfg('api_sync_enabled') === '1' && api_cfg('api_sync_halt') !== '1' ? $next : 0];
}
