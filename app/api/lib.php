<?php
declare(strict_types=1);
/**
 * DIŞ ENTEGRASYON API'Sİ — ortak kitaplık (API istekleri, yönetim sayfası, cron işçisi ve sınamalar bunu kullanır). Belge: docs/API.md
 * Amaç: forum üyelerini kullanıcının ERP/CRM sistemine («YBS sistemi») aktarmak, DOĞRU adresleri YBS «Reklam Yönetimi»ne (e-posta bülteni) vermek,
 * YBS'ten gelen «çıkış / geçersiz adres / şikâyet» bildirimlerini foruma işlemek. Çekirdeğe KANCA ATILMAZ: değişiklikler api_scan() parmak izi taramasıyla bulunur.
 *
 * DEĞİŞMEZLER (app/lib/suppress.php sözleşmesinin devamı; tools/api_test.php denetler):
 *   1) Bültenden çıkmış / engelli / geçersiz adres «pazarlama kişileri»ne ASLA girmez. Bu dosyadaki hiçbir işlev engeli KALDIRMAZ, bir üyenin bülten rızasını (user_prefs.mail_news) AÇMAZ;
 *      API'de engel kaldırma ucu YOKTUR. Rıza yalnız üyenin kendi eylemiyle (çift onay) açılır.
 *   2) YBS'ten gelen engel bildirimi yalnız EKLENİR (mail_suppress_add) ve adresi paylaşan hesapların mail_news'ü '0' olur.
 *   3) «Doğru adres» = hesap geçerli (state='valid', yasaksız) + e-posta sözdizimi geçerli + engel listesinde YOK + açık rıza (mail_news='1') — mail_marketing_ok() ile BİREBİR aynı kural
 *      (api_marketing_status(); sınama ikisini karşılaştırır). Rızasız/engelli adresler üye aktarımında görünebilir ama `marketing` alanı neden ile işaretlenir.
 *   4) En az ayrıcalık: kapsamlar (scopes) ayrıdır — members:read (e-postasız), members:email, members:profile, marketing:read, suppressions:read, suppressions:write.
 */
foreach (['gate', 'mail', 'fields', 'ui'] as $__l) require_once dirname(__DIR__) . '/lib/' . $__l . '.php';
unset($__l);

const API_VERSION = '1';
/** Pazarlama durum kodları (api_member_state.mk). */
const API_MK = ['subscribed' => 1, 'no_consent' => 2, 'unsubscribed' => 3, 'bounced' => 4, 'complaint' => 5, 'suppressed' => 6, 'ineligible' => 7];
/** Engel listesine girmiş sayılan durumlar (değişiklik akışında `suppressed` türü). */
const API_MK_SUPPRESSED = ['unsubscribed', 'bounced', 'complaint', 'suppressed'];
/** Parmak izi formülünün sürümü: formül değişirse tarama durum tablosunu SESSİZCE yeniden kurar (sahte değişiklik üretmez). */
const API_FP_VERSION = '1';

// ================================================================ 1) şema ve ayarlar
/** api_* tabloları yoksa db/schema.sql'deki tanımlardan kurar (tekrar çalıştırılabilir; kurulum/güncelleme araçlarını beklemeden ilk kullanımda kendini onarır). */
function api_schema_ensure(): void
{
    static $done = false; if ($done) return; $done = true;
    try { db()->query('SELECT 1 FROM api_push LIMIT 1')->fetchAll(); return; } catch (Throwable) { /* tablolar eksik: kurulacak */ }
    $f = dirname(__DIR__, 2) . '/db/schema.sql'; $sql = is_file($f) ? (string)file_get_contents($f) : '';
    foreach (preg_split('~;\s*\n~', (string)preg_replace('~^\s*--.*$~m', '', $sql)) ?: [] as $st) {
        $st = trim($st); if ($st !== '' && preg_match('~^CREATE TABLE IF NOT EXISTS\s+api_\w+~i', $st)) db()->exec($st);
    }
}
function api_defaults(): array
{
    return [
        'api_enabled' => '0', 'api_require_https' => '1', 'api_default_limit' => '120', 'api_fail_max' => '10', 'api_fail_window' => '600', 'api_scan_ttl' => '60',
        'api_changes_keep_days' => '180', 'api_log_keep_days' => '14', 'api_mkt_name' => 'profile', 'api_name_field' => '0',
        'api_sync_enabled' => '0', 'api_sync_halt' => '0', 'api_sync_url' => '', 'api_sync_secret' => '', 'api_sync_allow_private' => '0',
        'api_sync_scopes' => 'members:read,marketing:read,suppressions:read', 'api_sync_mode' => 'interval', 'api_sync_interval_h' => '6',
        'api_sync_times' => '09:00,18:00', 'api_sync_tz' => 'Europe/Istanbul', 'api_sync_cursor' => '0', 'api_sync_sup_cursor' => '',
        'api_sync_last_run' => '0', 'api_sync_last_slot' => '0', 'api_sync_last_result' => '', 'api_sync_started' => '0',
        'api_scan_at' => '0', 'api_baseline_done' => '0', 'api_fp_version' => '', 'api_changes_floor' => '0', 'api_prune_at' => '0',
    ];
}
/** API ayarı (settings tablosu, «api_» öneki). İstek başına bir kez okunur; api_cfg_reset() sıfırlar. */
function api_cfg(string $k): string
{
    if (!isset($GLOBALS['YBS_API_CFG'])) {
        $m = api_defaults();
        foreach (all("SELECT k,v FROM settings WHERE k LIKE 'api\\_%'") as $r) $m[(string)$r['k']] = (string)$r['v'];
        $GLOBALS['YBS_API_CFG'] = $m;
    }
    return (string)($GLOBALS['YBS_API_CFG'][$k] ?? '');
}
function api_cfg_set(string $k, string $v): void
{
    q('REPLACE INTO settings (k,v) VALUES (?,?)', [$k, $v]);
    if (isset($GLOBALS['YBS_API_CFG'])) $GLOBALS['YBS_API_CFG'][$k] = $v;
}
function api_cfg_reset(): void { unset($GLOBALS['YBS_API_CFG']); }

// ================================================================ 2) zaman, kapsam, IP
/** Makine tarihi: ISO 8601 UTC («2026-11-25T14:03:00Z»); 0 = null. (Kullanıcıya görünen tarihler dd/MM/yyyy'dir — yalnızca makine arayüzü ISO kullanır.) */
function api_iso(int $t): ?string { return $t > 0 ? gmdate('Y-m-d\TH:i:s\Z', $t) : null; }
/** ISO 8601 (Z / ±hh:mm / yerel=UTC) ya da unix saniyesi → unix zamanı; geçersizse null. */
function api_parse_time(string $s): ?int
{
    $s = trim($s); if ($s === '') return null;
    if (ctype_digit($s)) return strlen($s) <= 11 ? (int)$s : null;
    $s = (string)preg_replace('~ (\d{2}:?\d{2})$~', '+$1', $s);                                    // adreste «+» boşluğa dönüşmüş olabilir (…00+03:00)
    if (!preg_match('~^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$~i', $s)) return null;
    try { return (new DateTimeImmutable($s, new DateTimeZone('UTC')))->getTimestamp(); } catch (Throwable) { return null; }
}
/** Kapsamlar (anahtar => etiket). Etiketler çeviriye açıktır. */
function api_scope_defs(): array
{
    return [
        'members:read' => N_('Üye listesi (e-postasız): kimlik no, kullanıcı adı, durum, tarihler, sayaçlar, gruplar, pazarlama durumu'),
        'members:email' => N_('Üyelerin e-posta adresleri'),
        'members:profile' => N_('Özel profil alanları (ad-soyad, cep telefonu, kariyer, konum…) — yalnız yönetici anahtarına verin'),
        'marketing:read' => N_('Pazarlama kişileri: yalnız DOĞRU adresler (rızalı, engelsiz, doğrulanmış) — e-posta, ad ve üye numarası dahildir'),
        'suppressions:read' => N_('E-posta engel listesini oku (bültenden çıkanlar, geçersiz adresler, şikâyetler); üye numarası yalnız «e-posta» kapsamı da varsa verilir'),
        'suppressions:write' => N_('Engel listesine ekle (YBS\'te bültenden çıkan / geçersiz / şikâyet eden adresler) — engel kaldırma YOKTUR'),
    ];
}
/** «a,b,c» → yalnız bilinen kapsamlar. */
function api_scopes_parse(string $csv): array
{
    $known = api_scope_defs(); $o = [];
    foreach (preg_split('~[\s,]+~', $csv) ?: [] as $s) if ($s !== '' && isset($known[$s])) $o[$s] = $s;
    return api_scopes_normalize(array_values($o));
}
/** members:email / members:profile kapsamı üye listesini okuma yetkisini gerektirir. Sıra sabit (tanım sırası). */
function api_scopes_normalize(array $sc): array
{
    $known = array_keys(api_scope_defs()); $sc = array_values(array_intersect($known, array_map('strval', $sc)));
    if ((in_array('members:email', $sc, true) || in_array('members:profile', $sc, true)) && !in_array('members:read', $sc, true)) $sc[] = 'members:read';
    return array_values(array_intersect($known, $sc));
}
/** IPv4-eşlemeli IPv6 adresi (::ffff:1.2.3.4) IPv4'e çevrilir; diğerleri olduğu gibi. */
function api_ip_normalize(string $ip): string
{
    $b = @inet_pton($ip); if ($b === false) return $ip;
    if (strlen($b) === 16 && strncmp($b, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12) === 0) return (string)inet_ntop(substr($b, 12));
    return (string)inet_ntop($b);
}
/** Yönetimden gelen IP/CIDR listesini ayrıştırır (satır, virgül, boşluk, noktalı virgül). Döner: [geçerli kalemler, hatalı kalemler]. */
function api_ip_list_parse(string $text): array
{
    $ok = []; $bad = [];
    foreach (preg_split('~[\s,;]+~', trim($text)) ?: [] as $x) {
        if ($x === '') continue;
        if (str_contains($x, '/')) {
            [$net, $bits] = explode('/', $x, 2); $b = @inet_pton($net);
            if ($b !== false && ctype_digit($bits) && (int)$bits >= 0 && (int)$bits <= strlen($b) * 8) $ok[$x] = $x; else $bad[] = $x;
        } elseif (@inet_pton($x) !== false) $ok[$x] = $x; else $bad[] = $x;
    }
    return [array_values($ok), $bad];
}
/** İstek adresi, anahtarın IP izin listesinde mi? (boş liste = her adres) */
function api_ip_allowed(string $ip, string $list): bool
{
    if (trim($list) === '') return true;
    return ip_in_list(api_ip_normalize($ip), $list);
}

// ================================================================ 3) anahtarlar
function api_key_new(): string { return 'ybsf_' . bin2hex(random_bytes(32)); }
function api_key_hash(string $key): string { return hash('sha256', $key); }
/** Yeni anahtar. Düz anahtar YALNIZ burada döner (bir kez gösterilir); veritabanında yalnız SHA-256 özeti ve ilk 8 karakter vardır. */
function api_key_create(string $name, array $scopes, array $ips, int $expires, int $perMin, int $by): array
{
    $key = api_key_new();
    $id = insert('api_keys', ['ad' => mb_substr(trim($name), 0, 80), 'key_hash' => api_key_hash($key), 'key_prefix' => substr($key, 0, 8), 'scopes' => implode(',', api_scopes_normalize($scopes)),
        'ip_izin' => $ips ? implode("\n", $ips) : null, 'bitis' => max(0, $expires), 'olusturan' => $by, 'olusturma' => time(), 'dakika_limiti' => max(1, min(6000, $perMin))]);
    return ['id' => $id, 'key' => $key];
}
/** Yenile: aynı kayıtta yeni gizli değer; ESKİ ANAHTAR HEMEN ÇALIŞMAZ. İptal edilmiş anahtar yenilenmez. Döner: yeni düz anahtar ya da null. */
function api_key_rotate(int $id): ?string
{
    $key = api_key_new();
    $n = q('UPDATE api_keys SET key_hash=?, key_prefix=? WHERE id=? AND iptal=0', [api_key_hash($key), substr($key, 0, 8), $id])->rowCount();
    return $n > 0 ? $key : null;
}
function api_key_revoke(int $id): bool { return q('UPDATE api_keys SET iptal=? WHERE id=? AND iptal=0', [time(), $id])->rowCount() > 0; }
/** Sunulan anahtarı bulur: ilk 8 karakterle daraltır, özetleri SABİT ZAMANLI karşılaştırır (hash_equals); bulunamasa da benzer iş yapılır. */
function api_key_find(string $presented): ?array
{
    $h = api_key_hash($presented); $found = null;
    foreach (all('SELECT * FROM api_keys WHERE key_prefix=?', [substr($presented, 0, 8)]) as $r) if (hash_equals((string)$r['key_hash'], $h)) $found = $r;
    if ($found === null) hash_equals(str_repeat('0', 64), $h);
    return $found;
}
/** Anahtar kullanılabilir mi? Hata kodu ya da null. */
function api_key_state_error(array $k): ?string
{
    if ((int)$k['iptal'] > 0) return 'revoked_key';
    if ((int)$k['bitis'] > 0 && (int)$k['bitis'] < time()) return 'expired_key';
    return null;
}
function api_key_scopes(array $k): array { return api_scopes_parse((string)$k['scopes']); }

// ================================================================ 4) pazarlama durumu («doğru adres») — mail_marketing_ok() ile BİREBİR aynı kural
/**
 * Üyenin pazarlama durumu. $consent = user_prefs.mail_news ('1' | '0' | null), $suppReason = mail_suppressions.reason (engelsizse null).
 * 'subscribed' ⇔ mail_marketing_ok($u) (state='valid', yasaksız, e-posta sözdizimi geçerli, açık rıza, engel listesinde yok). Diğer durumlar NEDENİ söyler.
 */
function api_marketing_status(array $u, ?string $consent, ?string $suppReason): string
{
    if ($suppReason !== null && $suppReason !== '') return match ($suppReason) { 'unsubscribed' => 'unsubscribed', 'bounce_hard', 'bounce_soft' => 'bounced', 'complaint' => 'complaint', default => 'suppressed' };
    if (($u['state'] ?? '') !== 'valid' || !empty($u['is_banned']) || !mail_valid_syntax((string)($u['email'] ?? ''))) return 'ineligible';
    return $consent === '1' ? 'subscribed' : 'no_consent';
}
/** Ad kaynağı: «Ad-soyad» profil alanı (yönetimde seçilebilir; yoksa başlığı «soyad» içeren metin alanı) ya da 0 (yalnız kullanıcı adı). */
function api_name_field_id(): int
{
    static $id = null; if ($id !== null) return $id;
    if (api_cfg('api_mkt_name') !== 'profile') return $id = 0;
    $set = (int)api_cfg('api_name_field'); $fields = user_fields();
    foreach ($fields as $f) if ($set > 0 && (int)$f['id'] === $set) return $id = $set;
    foreach ($fields as $f) { $t = mb_strtolower((string)$f['title']); if ($f['type'] === 'text' && (str_contains($t, 'soyad') || str_contains($t, 'full name'))) return $id = (int)$f['id']; }
    return $id = 0;
}
function api_contact_name(?string $full, string $username): string
{
    $n = trim((string)preg_replace('~[\x00-\x1f\x7f]+~', ' ', (string)$full));
    return $n !== '' && mb_strlen($n) <= 120 ? $n : $username;
}
function api_default_lang(): string { $en = lang_enabled(); $d = (string)setting('lang_default', LANG_BASE); return isset($en[$d]) ? $d : (string)array_key_first($en); }

// ================================================================ 5) üye çıktısı
/** Üye listesi/ayrıntısı için temel SELECT (WHERE/ORDER/LIMIT çağıranda). Pazarlama durumu için rıza + engel + izleme bilgisi birlikte gelir. */
function api_user_select(): string
{
    return 'SELECT u.id,u.username,u.email,u.state,u.is_admin,u.is_mod,u.is_banned,u.group_id,u.secondary_groups,u.joined_at,u.last_seen,u.message_count,u.reaction_score,u.trophy_points,u.warning_points,u.location,u.website,'
        . ' p.v AS mail_news, s.reason AS s_reason, st.changed_at AS st_changed, st.mk_at AS st_mk_at'
        . " FROM users u LEFT JOIN user_prefs p ON p.user_id=u.id AND p.k='mail_news'"
        . ' LEFT JOIN mail_suppressions s ON s.email=LOWER(TRIM(u.email)) LEFT JOIN api_member_state st ON st.user_id=u.id';
}
function api_group_titles(): array
{
    static $g = null; if ($g !== null) return $g;
    $g = []; foreach (all('SELECT id,title FROM groups_') as $r) $g[(int)$r['id']] = (string)$r['title'];
    return $g;
}
/** Alan değerinin dışa verilen biçimi: radio → etiket, checkbox → etiket dizisi, diğerleri → metin. */
function api_field_value(array $f, string $raw): mixed
{
    $ch = field_choices($f);
    if ($f['type'] === 'checkbox') { $sel = json_decode($raw, true); return array_values(array_map(fn($k) => (string)($ch[$k] ?? $k), is_array($sel) ? $sel : [])); }
    if ($f['type'] === 'radio') return (string)($ch[$raw] ?? $raw);
    return $raw;
}
/** members:profile için: [üye no => [{key,title,value}…]] (yalnız dolu alanlar). */
function api_profile_map(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids))); if (!$ids) return [];
    $fields = []; foreach (user_fields() as $f) $fields[(int)$f['id']] = $f;
    $out = [];
    foreach (all('SELECT user_id,field_id,value FROM user_field_values WHERE user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY user_id, field_id', $ids) as $r) {
        $f = $fields[(int)$r['field_id']] ?? null; if ($f === null || (string)$r['value'] === '') continue;
        $out[(int)$r['user_id']][] = ['key' => (string)$f['field_key'], 'title' => (string)$f['title'], 'value' => api_field_value($f, (string)$r['value'])];
    }
    return $out;
}
/** Bir üyenin API çıktısı (kapsama göre). E-posta yalnız members:email, özel alanlar yalnız members:profile ile; adresler küçük harfe çevrilmiş (normalleştirilmiş) verilir. */
function api_member_json(array $r, array $scopes, array $prof = []): array
{
    $gt = api_group_titles(); $id = (int)$r['id'];
    $gids = array_values(array_unique(array_merge([(int)$r['group_id']], array_filter(array_map('intval', explode(',', (string)$r['secondary_groups']))))));
    $status = api_marketing_status($r, isset($r['mail_news']) ? (string)$r['mail_news'] : null, isset($r['s_reason']) ? (string)$r['s_reason'] : null);
    $o = [
        'id' => $id, 'username' => (string)$r['username'], 'state' => (string)$r['state'], 'banned' => (bool)$r['is_banned'],
        'role' => !empty($r['is_admin']) ? 'admin' : (!empty($r['is_mod']) ? 'moderator' : 'member'),
        'groups' => array_map(fn(int $g) => ['id' => $g, 'title' => $gt[$g] ?? ''], $gids),
        'joined_at' => api_iso((int)$r['joined_at']), 'last_seen_at' => api_iso((int)$r['last_seen']),
        'counters' => ['messages' => (int)$r['message_count'], 'reactions' => (int)$r['reaction_score'], 'trophy_points' => (int)$r['trophy_points'], 'warning_points' => (int)$r['warning_points']],
        'updated_at' => api_iso((int)($r['st_changed'] ?? 0)),
        'marketing' => ['eligible' => $status === 'subscribed', 'status' => $status, 'changed_at' => api_iso((int)($r['st_mk_at'] ?? 0))],
    ];
    if (in_array('members:email', $scopes, true)) { $e = mail_norm((string)$r['email']); $o['email'] = $e !== '' ? $e : null; }
    if (in_array('members:profile', $scopes, true)) $o['profile'] = ['location' => (string)$r['location'], 'website' => (string)$r['website'], 'fields' => $prof[$id] ?? []];
    return $o;
}
/** Üye satırlarından çıktı listesi (profil alanları tek sorguda). */
function api_members_json(array $rows, array $scopes): array
{
    $prof = in_array('members:profile', $scopes, true) ? api_profile_map(array_column($rows, 'id')) : [];
    return array_map(fn(array $r) => api_member_json($r, $scopes, $prof), $rows);
}

// ================================================================ 6) pazarlama kişileri (YALNIZ doğru adresler)
/**
 * Doğru adresler: hesap geçerli + yasaksız + e-posta geçerli + açık rıza + engel listesinde YOK. $after: bu üye numarasından sonrası; $ids: yalnız bu üyeler (verilirse sayfalama yok sayılır).
 * Engel listesi İKİ kez denenir (SQL birleşimi + toplu yeniden denetim): hiçbir yol engelli adresi sızdıramaz.
 * Döner: [kişiler, taranan son üye no, daha var mı]. Kişi: {member_id, email, name, consent_at, lang, source}
 */
function api_contacts_fetch(int $after, int $limit, ?array $ids = null): array
{
    $nameField = api_name_field_id(); $p = [$nameField];
    $w = ['s.email IS NULL', "u.state='valid'", 'u.is_banned=0', "u.email<>''"];
    if ($ids !== null) {
        $ids = array_values(array_unique(array_map('intval', $ids))); if (!$ids) return [[], $after, false];
        $w[] = 'u.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; array_push($p, ...$ids); $lim = count($ids);
    } else { $w[] = 'u.id>?'; $p[] = $after; $lim = $limit + 1; }
    $rows = all("SELECT u.id,u.username,u.email,pa.v AS consent_at,pl.v AS lang_pref,nm.value AS full_name
        FROM users u JOIN user_prefs p ON p.user_id=u.id AND p.k='mail_news' AND p.v='1'
        LEFT JOIN user_prefs pa ON pa.user_id=u.id AND pa.k='mail_news_at' LEFT JOIN user_prefs pl ON pl.user_id=u.id AND pl.k='lang'
        LEFT JOIN mail_suppressions s ON s.email=LOWER(TRIM(u.email)) LEFT JOIN user_field_values nm ON nm.user_id=u.id AND nm.field_id=?
        WHERE " . implode(' AND ', $w) . ' ORDER BY u.id LIMIT ' . (int)$lim, $p);
    $more = $ids === null && count($rows) > $limit; if ($more) array_pop($rows);
    $last = $rows ? (int)$rows[count($rows) - 1]['id'] : $after;
    $emails = []; foreach ($rows as $r) $emails[] = mail_norm((string)$r['email']);
    $blocked = [];                                                                                 // toplu yeniden denetim (SQL/PHP normalleştirme farkına karşı kemer + pantolon askısı)
    if ($emails) foreach (all('SELECT email FROM mail_suppressions WHERE email IN (' . implode(',', array_fill(0, count($emails), '?')) . ')', $emails) as $b) $blocked[(string)$b['email']] = true;
    $en = lang_enabled(); $def = api_default_lang(); $out = [];
    foreach ($rows as $r) {
        $e = mail_norm((string)$r['email']);
        if ($e === '' || isset($blocked[$e]) || !mail_valid_syntax($e)) continue;
        $lp = (string)$r['lang_pref'];
        $out[] = ['member_id' => (int)$r['id'], 'email' => $e, 'name' => api_contact_name($r['full_name'] !== null ? (string)$r['full_name'] : null, (string)$r['username']),
            'consent_at' => ctype_digit((string)$r['consent_at']) && (int)$r['consent_at'] > 0 ? api_iso((int)$r['consent_at']) : null, 'lang' => $lp !== '' && isset($en[$lp]) ? $lp : $def, 'source' => 'forum'];
    }
    return [$out, $last, $more];
}

// ================================================================ 7) parmak izi taraması → değişiklik akışı
/** Tarama bayatsa (api_scan_ttl) çalıştırır. */
function api_scan_if_stale(): void
{
    if (time() - (int)api_cfg('api_scan_at') >= max(5, (int)api_cfg('api_scan_ttl'))) api_scan();
}
/**
 * Parmak izi taraması: üye başına dışa verilen alanların + rıza/engel durumunun özetini api_member_state ile karşılaştırır; farkı api_changes satırlarına çevirir;
 * silinen üyeler (anti-join) için mezar taşı (`deleted`: yalnız üye no) yazar. Çekirdek dosyalara kanca atılmaz. Tek kullanıcı sorgusu (+ özel alan sorgusu), PHP'de özet, toplu yazma.
 * Eşzamanlılık: MySQL GET_LOCK. İlk tarama (durum tablosu boş) BAŞLANGIÇ çizgisidir: kimse için `created` yazılmaz (ilk dolum GET /members ile yapılır).
 * Bayraklı değişmezler: sayaçlar (mesaj, son görülme) akışı TETİKLEMEZ; pazarlama durumu (rıza/engel) HER ZAMAN izlenir.
 * Döner: ['ran'=>bool, 'users'=>n, 'created'=>n, 'updated'=>n, 'deleted'=>n, 'changes'=>n, 'ms'=>n]
 */
/** MySQL adlı kilit (GET_LOCK) sunucu genelindedir: aynı MySQL'deki başka forum veritabanlarının taraması/eşitlemesi birbirini engellemesin diye veritabanı adı eklenir. */
function api_lock_name(string $what): string { return substr('ybs_api_' . $what . ':' . (string)cfg('dbname', 'db'), 0, 64); }
function api_scan(bool $force = false): array
{
    api_schema_ensure();
    if (!$force && time() - (int)api_cfg('api_scan_at') < 2) return ['ran' => false, 'reason' => 'fresh'];
    if ((int)val('SELECT GET_LOCK(?, 0)', [api_lock_name('scan')]) !== 1) return ['ran' => false, 'reason' => 'locked'];
    try { return api_scan_locked(); }
    finally { q('SELECT RELEASE_LOCK(?)', [api_lock_name('scan')]); }
}
function api_scan_locked(): array
{
    @set_time_limit(300); $t0 = microtime(true); $now = time(); $db = db();
    // 1) HIZLI YOL: her üyenin parmak izi MySQL'de hesaplanır (alanlar + rıza + engel + özel alan özeti → MD5); PHP yalnız (üye no, parmak izi) çiftlerini alır.
    $quick = []; $fpq = q("SELECT u.id, MD5(CONCAT_WS(CHAR(31 USING utf8mb4), LOWER(TRIM(u.email)), u.state, u.is_banned, u.is_admin, u.is_mod, u.group_id, u.secondary_groups, u.username, u.joined_at, u.location, u.website,
            COALESCE(pd.d,''), COALESCE(p.v,'~'), COALESCE(s.reason,'~'))) AS fp
        FROM users u LEFT JOIN user_prefs p ON p.user_id=u.id AND p.k='mail_news' LEFT JOIN mail_suppressions s ON s.email=LOWER(TRIM(u.email))
        LEFT JOIN (SELECT v.user_id, MD5(CONCAT(COUNT(*), ':', SUM(CRC32(CONCAT(v.field_id, '=', v.value))), ':', BIT_XOR(CRC32(CONCAT(v.field_id, '=', v.value))))) AS d
                   FROM user_field_values v JOIN user_fields f ON f.id=v.field_id AND f.active=1 GROUP BY v.user_id) pd ON pd.user_id=u.id");
    while ($r = $fpq->fetch(PDO::FETCH_NUM)) $quick[(int)$r[0]] = (string)$r[1];
    $stored = []; $sq = q('SELECT user_id, fp FROM api_member_state'); while ($r = $sq->fetch(PDO::FETCH_NUM)) $stored[(int)$r[0]] = (string)$r[1];
    $baseline = !$stored && api_cfg('api_baseline_done') !== '1'; $quiet = $baseline || api_cfg('api_fp_version') !== API_FP_VERSION;
    $todo = []; foreach ($quick as $id => $fp) if (($stored[$id] ?? null) !== $fp) $todo[] = $id;
    $gone = array_keys(array_diff_key($stored, $quick));
    // 2) YALNIZ DEĞİŞENLER (ilk taramada hepsi): ayrıntılar okunur, bileşen özetleri eskileriyle karşılaştırılır → değişiklik türleri
    $new = []; $upd = []; $fpOnly = []; $chg = []; $nCreated = 0; $nUpdated = 0;
    foreach (array_chunk($todo, 500) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        $rows = all("SELECT u.id,u.username,u.email,u.state,u.is_admin,u.is_mod,u.is_banned,u.group_id,u.secondary_groups,u.joined_at,u.location,u.website, p.v AS cn, s.reason AS sr
            FROM users u LEFT JOIN user_prefs p ON p.user_id=u.id AND p.k='mail_news' LEFT JOIN mail_suppressions s ON s.email=LOWER(TRIM(u.email)) WHERE u.id IN ($in) ORDER BY u.id", $chunk);
        $pv = []; foreach (all("SELECT v.user_id,v.field_id,v.value FROM user_field_values v JOIN user_fields f ON f.id=v.field_id AND f.active=1 WHERE v.user_id IN ($in) ORDER BY v.user_id, v.field_id", $chunk) as $r) $pv[(int)$r['user_id']][] = $r['field_id'] . '=' . $r['value'];
        $old = []; foreach (all("SELECT user_id,h_email,h_state,h_prof,mk,mk_at,ver FROM api_member_state WHERE user_id IN ($in)", $chunk) as $r) $old[(int)$r['user_id']] = $r;
        foreach ($rows as $u) {
            $id = (int)$u['id']; $fp = $quick[$id];
            $hProf = substr(md5($u['username'] . "\x1f" . $u['joined_at'] . "\x1f" . $u['location'] . "\x1f" . $u['website'] . "\x1e" . implode("\x1e", $pv[$id] ?? [])), 0, 10);
            $hEmail = substr(md5(mail_norm((string)$u['email'])), 0, 10);
            $hState = substr(md5(implode("\x1f", [$u['state'], (int)$u['is_banned'], (int)$u['is_admin'], (int)$u['is_mod'], $u['group_id'], $u['secondary_groups']])), 0, 10);
            $status = api_marketing_status($u, $u['cn'] !== null ? (string)$u['cn'] : null, $u['sr'] !== null ? (string)$u['sr'] : null); $mk = API_MK[$status];
            $o = $old[$id] ?? null;
            if ($o === null) { $new[] = [$id, $fp, $hEmail, $hState, $hProf, $mk, $now, 1, $now]; if (!$quiet) { $chg[] = ['created', $id]; $nCreated++; } continue; }
            $types = [];
            if ($o['h_email'] !== $hEmail) $types[] = 'email_changed';
            if ($o['h_state'] !== $hState) $types[] = 'status_changed';
            if ((int)$o['mk'] !== $mk) $types[] = in_array($status, API_MK_SUPPRESSED, true) ? 'suppressed' : 'consent_changed';
            if ($o['h_prof'] !== $hProf) $types[] = 'updated';
            if (!$types) { $fpOnly[$id] = $fp; continue; }                                         // ham girdi değişti ama dışa verilen hiçbir şey değişmedi (ör. rıza satırı '0' ↔ yok)
            $upd[] = [$id, $fp, $hEmail, $hState, $hProf, $mk, (int)$o['mk'] !== $mk ? $now : (int)$o['mk_at'], (int)$o['ver'] + 1, $now];
            if (!$quiet) foreach ($types as $ty) $chg[] = [$ty, $id];
            $nUpdated++;
        }
    }
    foreach ($gone as $gid) $chg[] = ['deleted', (int)$gid];
    // 3) TOPLU YAZMA (tek işlem)
    if ($new || $upd || $fpOnly || $gone || $chg) {
        $db->beginTransaction();
        try {
            foreach (array_chunk($new, 500) as $ch)
                q('INSERT INTO api_member_state (user_id,fp,h_email,h_state,h_prof,mk,mk_at,ver,changed_at) VALUES ' . implode(',', array_fill(0, count($ch), '(?,?,?,?,?,?,?,?,?)')), array_merge(...$ch));
            if ($upd) { $up = $db->prepare('UPDATE api_member_state SET fp=?,h_email=?,h_state=?,h_prof=?,mk=?,mk_at=?,ver=?,changed_at=? WHERE user_id=?'); foreach ($upd as $x) $up->execute([$x[1], $x[2], $x[3], $x[4], $x[5], $x[6], $x[7], $x[8], $x[0]]); }
            if ($fpOnly) { $up = $db->prepare('UPDATE api_member_state SET fp=? WHERE user_id=?'); foreach ($fpOnly as $id => $fp) $up->execute([$fp, $id]); }
            foreach (array_chunk($gone, 500) as $ch) q('DELETE FROM api_member_state WHERE user_id IN (' . implode(',', array_fill(0, count($ch), '?')) . ')', $ch);
            foreach (array_chunk($chg, 500) as $ch) { $p = []; foreach ($ch as [$ty, $uid]) array_push($p, $ty, $uid, $now); q('INSERT INTO api_changes (type,user_id,created_at) VALUES ' . implode(',', array_fill(0, count($ch), '(?,?,?)')), $p); }
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    api_cfg_set('api_scan_at', (string)$now); api_cfg_set('api_baseline_done', '1'); api_cfg_set('api_fp_version', API_FP_VERSION);
    return ['ran' => true, 'users' => count($quick), 'created' => $nCreated, 'updated' => $nUpdated, 'deleted' => count($gone), 'changes' => count($chg), 'baseline' => $baseline, 'ms' => (int)round((microtime(true) - $t0) * 1000)];
}
/** En son değişiklik no (kırpılmış kayıtlar dahil: akış numaraları GERİ GİTMEZ). */
function api_changes_latest(): int { return max((int)val('SELECT MAX(id) FROM api_changes'), (int)api_cfg('api_changes_floor')); }
/** Eski kayıtları temizler (günde bir): akış (api_changes_keep_days; kırpılan en büyük no «taban» olarak saklanır), istek günlüğü, eski teslimat kayıtları. */
function api_prune(bool $force = false): array
{
    $now = time(); if (!$force && $now - (int)api_cfg('api_prune_at') < 86400) return [];
    api_cfg_set('api_prune_at', (string)$now);
    $max = (int)val('SELECT MAX(id) FROM api_changes WHERE created_at<?', [$now - max(7, (int)api_cfg('api_changes_keep_days')) * 86400]); $nc = 0;
    if ($max > 0) { $nc = q('DELETE FROM api_changes WHERE id<=?', [$max])->rowCount(); if ($max > (int)api_cfg('api_changes_floor')) api_cfg_set('api_changes_floor', (string)$max); }
    $nl = q('DELETE FROM api_log WHERE created_at<?', [$now - max(1, (int)api_cfg('api_log_keep_days')) * 86400])->rowCount();
    $np = q("DELETE FROM api_push WHERE state IN ('sent','skipped') AND done_at>0 AND done_at<?", [$now - 30 * 86400])->rowCount();
    return ['changes' => $nc, 'log' => $nl, 'push' => $np];
}

// ================================================================ 8) engel listesi bildirimi (YBS → forum): yalnız EKLER
/**
 * YBS'ten gelen çıkış/geçersiz/şikâyet bildirimleri. Yalnız unsubscribed | bounce_hard | complaint kabul edilir (bounce_soft/admin API'den KABUL EDİLMEZ).
 * Satır başına idempotent; neden yalnız GÜÇLENİR; engel KALDIRILMAZ; adresi paylaşan TÜM hesapların mail_news'ü yalnız KAPATILIR (asla açılmaz).
 * KAYNAK SUNUCUDA SABİTLENİR: mail_suppressions.source her zaman 'ybs_api' (istemcinin gövdede gönderdiği `source` değeri YOK SAYILIR, saklanmaz); istemcinin yazabildiği serbest metin yalnız `note`.
 * Dışarıdan bildirilen bounce_hard/complaint YALNIZ posta gönderimini engeller; üye silmeyi/hesap temizliğini tetiklemez (temizlik politikası source='ybs_api' satırlarını aday saymaz).
 * HESAP KURTARMA KORUMASI: yönetici/moderatör hesaplarının adresi için bounce_hard/complaint (işlemsel postayı da keser: parola sıfırlama) KABUL EDİLMEZ (`protected_address`); `unsubscribed` kabul edilir.
 * Döner: ['added','strengthened','unchanged','invalid','errors'=>[['index','code']…]]
 */
function api_suppress_apply(array $items): array
{
    $res = ['added' => 0, 'strengthened' => 0, 'unchanged' => 0, 'invalid' => 0, 'errors' => []];
    $bad = function (int $i, string $code) use (&$res): void { $res['invalid']++; if (count($res['errors']) < 50) $res['errors'][] = ['index' => $i, 'code' => $code]; };
    $db = db(); $own = !$db->inTransaction(); if ($own) $db->beginTransaction();           // tek işlem: 500 kayıt için tek diske yazma (her satır ayrı işlem olsa saniyeler sürer) ve «ya hep ya hiç»
    try {
    foreach (array_values($items) as $i => $it) {
        if (!is_array($it)) { $bad($i, 'invalid_item'); continue; }
        $email = $it['email'] ?? null; $reason = $it['reason'] ?? null; $note = $it['note'] ?? '';
        if (!is_string($email) || !is_string($reason) || !is_string($note) || (isset($it['source']) && !is_string($it['source']))) { $bad($i, 'invalid_item'); continue; }
        if (!in_array($reason, ['unsubscribed', 'bounce_hard', 'complaint'], true)) { $bad($i, in_array($reason, ['bounce_soft', 'admin'], true) ? 'reason_not_allowed' : 'invalid_reason'); continue; }
        $n = mail_norm($email); if (!mail_valid_syntax($n)) { $bad($i, 'invalid_email'); continue; }
        $note = mb_substr(trim((string)preg_replace('~[\x00-\x1f\x7f]+~', ' ', $note)), 0, 255);
        $owners = all('SELECT id,is_admin,is_mod FROM users WHERE email=? ORDER BY id', [$n]);          // dizinli (sütun büyük/küçük harf duyarsız): adresin tüm sahipleri
        if ($reason !== 'unsubscribed' && array_filter($owners, fn($u) => $u['is_admin'] || $u['is_mod'])) { $bad($i, 'protected_address'); continue; }
        $prev = mail_suppressed($n);
        $changed = mail_suppress_add($n, $reason, 'ybs_api', $owners ? (int)$owners[0]['id'] : 0, $note);
        if ($prev === null) $res['added']++; elseif ($changed) $res['strengthened']++; else $res['unchanged']++;
        foreach ($owners as $u) {                                                                      // kural 2: yalnız KAPAT
            if ((string)val("SELECT v FROM user_prefs WHERE user_id=? AND k='mail_news'", [(int)$u['id']]) === '1') user_pref_set((int)$u['id'], 'mail_news', '0');
        }
    }
    } catch (Throwable $e) { if ($own && $db->inTransaction()) $db->rollBack(); throw $e; }
    if ($own && $db->inTransaction()) $db->commit();
    return $res;
}
