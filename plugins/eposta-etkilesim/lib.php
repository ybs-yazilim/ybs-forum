<?php
declare(strict_types=1);
if (!function_exists('add_action')) { http_response_code(404); exit; }
/**
 * E-POSTA ETKİLEŞİM — kampanya motoru (plugin.php yükler; CLI işçisinde de plugins_boot() ile yüklenir).
 *   Kampanyalar: hoş geldin 1 (+2 gün) · hoş geldin 2 (+7 gün, ilk mesaj) · doğum günü · yıl dönümü · aylık özet · yeniden kazanım («seni özledik») · sunset bildirimi · e-posta izni isteği.
 *   İZİN İSTEĞİ (consent): bülten konusunda hiç karar vermemiş, son sunset süresinde girmiş üyelere TEK SEFERLİK soru; rıza şartı yalnız bu kampanyada kalkar (engel listesi ve diğer tüm kurallar geçerli).
 *   İtibar koruması: kapalı başlar · günlük düşük sınır + gün içine yayma · DNS'siz/şüpheli adreslere yazılmaz · geri dönme/şikâyet artarsa kendiliğinden durur.
 *   HER ZAMAN geçerli kurallar: ana şalter KAPALI başlar · kuru çalıştırma · acil durdurma · izinli saat/gün · günlük/saatlik/aylık ve üye başı sınırlar · SUNSET (son girişinden N gün geçenlere
 *   tüm pazarlama durur) · engel listesi (suppress.php) ve rıza kuralları ÇEKİRDEKTE uygulanır: kampanya ileti kuyruğa yazılır, gönderim anında mail_send_policy() yine denetler.
 *   Gönderim hızı çekirdeğin saatlik sınırına (varsayılan 150, pazarlama payı %80) ve adil sırasına tabidir; bu motor yalnız KUYRUĞA YAZAR.
 *   Zamanlayıcı: do_action('mail_worker_tick') (tools/mail_worker.php her dakika) — em_tick() en çok 4 dakikada bir gerçekten çalışır; elle: php plugins/eposta-etkilesim/worker.php.
 * Tablolar: em_sends (üye başına kampanya kaydı; tekrar göndermeyi engeller). Ayarlar: plugins.settings JSON (yönetim → E-posta → Kampanyalar).
 */
const EM_SLUG = 'eposta-etkilesim';
/** Sabit kampanya numaraları (mail_queue.campaign_id; çıkış oranı ve istatistik bunlara bağlıdır). 9001-9008 bu eklentiye AYRILMIŞTIR: şalter/sunset/izinli saat kancaları yalnız bu numaralı satırlara uygulanır, başka modüllerin küçük kampanya numaraları (1, 7, 101…) etkilenmez. */
const EM_CID = ['reengage' => 9001, 'birthday' => 9002, 'digest' => 9003, 'welcome1' => 9004, 'welcome2' => 9005, 'anniversary' => 9006, 'sunset' => 9007, 'consent' => 9008];

// ================================================================ ayarlar
function em_defaults(): array
{
    return ['master' => '0', 'dry_run' => '0', 'audience' => 'consent', 'tz' => 'Europe/Istanbul', 'hour_from' => '9', 'hour_to' => '20', 'days' => '1,2,3,4,5,6,7',
        'daily_cap' => '600', 'hourly_cap' => '60', 'month_cap' => '12000', 'member_month_cap' => '4', 'member_gap_days' => '2', 'per_tick' => '40', 'max_pending' => '400', 'sunset_days' => '365', 'min_threads' => '1', 'skip_nodes' => '', 'skip_prefixes' => ''];
}
function em_cfg(string $k): string { return (string)plugin_setting(EM_SLUG, $k, em_defaults()[$k] ?? ''); }
function em_int(string $k, int $min, int $max): int { return max($min, min($max, (int)em_cfg($k))); }
/** Kampanya kayıt defteri: kod => [no, çekirdek kategorisi, etiket, açıklama]. Sıra = kuyruğa alma önceliği. */
function em_camps(): array
{
    return [
        'welcome1'    => [EM_CID['welcome1'], 'welcome', N_('Hoş geldin 1 (başlarken)'), N_('Kayıttan 2 gün sonra: forumu tanıtan kısa rehber ve öne çıkan konular.')],
        'welcome2'    => [EM_CID['welcome2'], 'welcome', N_('Hoş geldin 2 (ilk mesaj)'), N_('Kayıttan 7 gün sonra, henüz mesaj yazmamış üyeye: ilk mesajını yazması için nazik bir çağrı.')],
        'birthday'    => [EM_CID['birthday'], 'birthday', N_('Doğum günü'), N_('Doğum gününü gizlememiş üyelere, yılda bir; gün içine yayılır.')],
        'anniversary' => [EM_CID['anniversary'], 'anniversary', N_('Üyelik yıl dönümü'), N_('Kayıt yıl dönümünde teşekkür; yılda bir.')],
        'digest'      => [EM_CID['digest'], 'digest', N_('Aylık özet'), N_('Son 30 günün öne çıkan konuları; yalnız abonelere, ayda bir. Uzun süredir girmeyenler bunun yerine «seni özledik» iletisini alır.')],
        'reengage'    => [EM_CID['reengage'], 'reengage', N_('Seni özledik (yeniden kazanım)'), N_('Uzun süredir girmeyenlere, siz yokken açılan konulardan seçmeler; en çok ayda bir.')],
        'sunset'      => [EM_CID['sunset'], 'reengage', N_('Sunset bildirimi'), N_('Son girişinden bu yana sunset süresi geçen üyeye tek bir «devam etmek ister misiniz» iletisi (isteğe bağlı); sonrasında pazarlama durur.')],
        'consent'     => [EM_CID['consent'], 'consent', N_('E-posta izni isteği (mevcut üyeler)'), N_('Bülten izni konusunda hiç karar vermemiş, sunset süresi içinde giriş yapmış üyelere TEK SEFERLİK soru. «Evet» demeyene başka kampanya e-postası gitmez.')],
    ];
}
function em_camp_defaults(string $k): array
{
    return match ($k) {
        'welcome1' => ['on' => 1, 'after_days' => 2, 'threads' => 3, 'cta' => ''], 'welcome2' => ['on' => 1, 'after_days' => 7, 'threads' => 3, 'cta' => ''],
        'birthday' => ['on' => 1, 'cta' => ''], 'anniversary' => ['on' => 1, 'cta' => ''], 'digest' => ['on' => 1, 'day' => 1, 'threads' => 5, 'cta' => ''],
        'reengage' => ['on' => 1, 'inactive_days' => 60, 'gap_days' => 30, 'threads' => 5, 'cta' => ''], 'sunset' => ['on' => 0, 'cta' => ''],
        'consent' => ['on' => 0, 'daily' => 100, 'after_days' => 14, 'bounce_stop' => 8, 'mx' => 1, 'cta' => ''],
        default => ['on' => 0],
    };
}
function em_camp_cfg(string $k): array
{
    $all = json_decode((string)plugin_setting(EM_SLUG, 'camps', '{}'), true); $all = is_array($all) ? $all : [];
    return array_merge(em_camp_defaults($k), is_array($all[$k] ?? null) ? $all[$k] : []);
}
function em_state(): array { $j = json_decode((string)val("SELECT v FROM settings WHERE k='em_state'"), true); return is_array($j) ? $j : []; }
function em_state_set(array $p): void { q('REPLACE INTO settings (k,v) VALUES (?,?)', ['em_state', json_encode($p + em_state(), JSON_UNESCAPED_UNICODE)]); }
function em_tz(): DateTimeZone { try { return new DateTimeZone(em_cfg('tz')); } catch (Throwable) { return new DateTimeZone('Europe/Istanbul'); } }
/** Eklenti saat diliminde tarih/saat biçimi (PHP date biçimi). */
function em_local(string $fmt, ?int $ts = null): string { return (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(em_tz())->format($fmt); }
function em_days(): array { $d = array_values(array_unique(array_filter(array_map('intval', explode(',', em_cfg('days'))), fn($x) => $x >= 1 && $x <= 7))); return $d ?: [1, 2, 3, 4, 5, 6, 7]; }

// ================================================================ izinli saat/gün
function em_window_ok(?int $ts = null): bool
{
    $d = (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(em_tz()); $h = (int)$d->format('G'); $f = em_int('hour_from', 0, 23); $t = em_int('hour_to', 1, 24);
    return in_array((int)$d->format('N'), em_days(), true) && $h >= $f && $h < max($f + 1, $t);
}
/** $from anından itibaren ilk izinli an (zaten izinliyse $from). */
function em_next_window(int $from): int
{
    if (em_window_ok($from)) return $from;
    $tz = em_tz(); $f = em_int('hour_from', 0, 23);
    for ($i = 0; $i < 9; $i++) { $c = (new DateTimeImmutable('@' . $from))->setTimezone($tz)->setTime($f, 0)->modify("+$i day"); $ts = $c->getTimestamp(); if ($ts > $from && em_window_ok($ts)) return $ts; }
    return $from + 3600;
}
/** Bugünkü izinli pencerenin bitişi (gün içine yaymak için). */
function em_window_end(int $now): int { $t = em_int('hour_to', 1, 24); $d = (new DateTimeImmutable('@' . $now))->setTimezone(em_tz())->setTime(0, 0)->modify('+' . $t . ' hour'); return $d->getTimestamp(); }

// ================================================================ hedef kitle
/** Pazarlama için temel üye koşulu (SQL): etkin üye + geçerli adres + (rıza | «tüm aktif üyeler» kipinde rıza aranmaz) + ENGEL LİSTESİNDE DEĞİL (her kipte). */
function em_audience_sql(string $only = ''): string
{
    $consent = em_cfg('audience') === 'all' ? "NOT EXISTS (SELECT 1 FROM user_prefs p WHERE p.user_id=u.id AND p.k='mail_news' AND p.v='0')" : "EXISTS (SELECT 1 FROM user_prefs p WHERE p.user_id=u.id AND p.k='mail_news' AND p.v='1')";      // «tüm aktif üyeler»: açıkça kapatmış (0) üye YİNE hariç
    return "u.state='valid' AND u.is_banned=0 AND u.email<>'' AND $consent AND NOT EXISTS (SELECT 1 FROM mail_suppressions s WHERE s.email=LOWER(u.email))" . ($only !== '' ? ' AND u.email LIKE ' . db()->quote($only) : '');         // $only: yalnız sınama (alıcı kalıbı)
}
// ---------------------------------------------------------------- izin isteği (consent)
/** İzin isteği adayları: etkin, geçerli adresli, engelsiz; bülten konusunda karar vermemiş (mail_news yok), daha önce sorulmamış, son 30 günde atlanmamış üyeler. */
function em_consent_sql(string $only = ''): string
{
    return "u.state='valid' AND u.is_banned=0 AND u.email<>'' AND NOT EXISTS (SELECT 1 FROM user_prefs p WHERE p.user_id=u.id AND (p.k IN ('mail_news','mail_news_asked') OR (p.k='mail_ask_skip' AND CAST(p.v AS UNSIGNED)>" . (time() - 30 * 86400) . '))) AND NOT EXISTS (SELECT 1 FROM mail_suppressions s WHERE s.email=LOWER(u.email))'
        . ($only !== '' ? ' AND u.email LIKE ' . db()->quote($only) : '');
}
/** Bugün (eklenti saat diliminde) kuyruğa yazılan izin isteği sayısı. */
function em_consent_today(?int $now = null): int
{
    return (int)val("SELECT COUNT(*) FROM em_sends WHERE camp='consent' AND created_at>=?", [(new DateTimeImmutable('@' . ($now ?? time())))->setTimezone(em_tz())->setTime(0, 0)->getTimestamp()]);
}
/** Alan adı posta alabiliyor mu? (MX ya da A kaydı; istek başına önbellekli) */
function em_domain_ok(string $d): bool { static $c = []; if ($d === '') return false; return $c[$d] ??= (checkdnsrr($d . '.', 'MX') || checkdnsrr($d . '.', 'A')); }
/** İzin isteği gönderilmeyecek adres: DNS'te olmayan alan adı ('alan') ya da üye temizliğine göre şüpheli/sahte hesap ('supheli') — bunlar geri dönme ve şikâyet üretir. null = gönderilebilir. */
function em_consent_block(array $u): ?string
{
    static $ctx = null;
    if ((int)(em_camp_cfg('consent')['mx'] ?? 1) === 1 && !em_domain_ok(strtolower(substr((string)strrchr((string)$u['email'], '@'), 1)))) return 'alan';
    require_once dirname(__DIR__, 2) . '/app/lib/user_cleanup.php';
    $ctx ??= ucl_suspect_ctx();
    return ucl_suspect_eval($u, $ctx)['score'] >= max(1, ucl_int('cleanup_suspect_threshold', 50, 0, 100)) ? 'supheli' : null;
}
/**
 * Güvenlik freni: son izin isteklerinde kalıcı geri dönme (en az 40 gönderimde ≥ bounce_stop %) ya da şikâyet (en az 2 ve ≥ ‰3) yükselirse kampanya KENDİLİĞİNDEN durur.
 * Yönetici «Devam et» deyince sayım o andan başlar. Döner: ['paused'=>null|[at,sent,hard,complaint], 'sent'=>n, 'hard'=>n, 'complaint'=>n].
 */
function em_consent_guard(?int $now = null): array
{
    $now ??= time(); $st = em_state(); $since = max($now - 14 * 86400, (int)($st['consent_resume_at'] ?? 0)); $cid = EM_CID['consent'];
    $sent = (int)val('SELECT COUNT(*) FROM mail_queue WHERE campaign_id=? AND sent_at>?', [$cid, $since]);
    $by = []; foreach (all("SELECT b.kind k, COUNT(DISTINCT b.queue_id) n FROM bounce_log b JOIN mail_queue m ON m.id=b.queue_id WHERE m.campaign_id=? AND m.sent_at>? AND b.kind IN ('hard','complaint') GROUP BY b.kind", [$cid, $since]) as $r) $by[$r['k']] = (int)$r['n'];
    $hard = $by['hard'] ?? 0; $comp = $by['complaint'] ?? 0; $max = max(1, min(50, (int)em_camp_cfg('consent')['bounce_stop']));
    $paused = is_array($st['consent_paused'] ?? null) ? $st['consent_paused'] : null;
    if (!$paused && (($sent >= 40 && $hard * 100 >= $max * $sent) || ($comp >= 2 && $comp * 1000 >= $sent * 3))) { $paused = ['at' => $now, 'sent' => $sent, 'hard' => $hard, 'complaint' => $comp]; em_state_set(['consent_paused' => $paused]); }
    return ['paused' => $paused, 'sent' => $sent, 'hard' => $hard, 'complaint' => $comp];
}
/** Acil durdurma ya da bayatlama yüzünden GÖNDERİLMEDEN iptal edilen izin istekleri yeniden sorulabilir olur (gönderilen, kalıcı hatalı ve yöneticinin tek tek iptal ettikleri korunur). */
function em_consent_release(): int
{
    return q("DELETE e FROM em_sends e JOIN mail_queue m ON m.id=e.queue_id WHERE e.camp='consent' AND m.campaign_id=? AND m.sent_at=0 AND m.tries=? AND (m.error LIKE 'iptal: durdur%' OR m.error LIKE 'iptal: bayat%')", [EM_CID['consent'], MAIL_CANCELLED])->rowCount();
}

function em_sunset_edge(): int { return time() - em_int('sunset_days', 30, 3650) * 86400; }
function em_is_sunset(array $u): bool { return (int)($u['last_seen'] ?? 0) < em_sunset_edge(); }
/** Üyeye bu kampanya gidebilir mi? (PHP düzeyi ikinci denetim: çekirdek kuralları + sınırlar). */
function em_member_ok(array $u, string $camp): bool
{
    if (!mail_valid_syntax((string)$u['email']) || ($u['state'] ?? '') !== 'valid' || !empty($u['is_banned'])) return false;
    if ($camp === 'consent') { if (!mail_marketing_blocked_only_by_consent($u) || user_pref((int)$u['id'], 'mail_news', '') !== '' || user_pref((int)$u['id'], 'mail_news_asked', '') !== '') return false; }
    elseif (em_cfg('audience') === 'all' ? !mail_marketing_blocked_only_by_consent($u) : !mail_marketing_ok($u)) return false;
    if ($camp !== 'sunset' && em_is_sunset($u)) return false;
    $uid = (int)$u['id']; $now = time();
    if ($camp !== 'birthday' && $camp !== 'sunset' && (int)val('SELECT COUNT(*) FROM em_sends WHERE user_id=? AND created_at>?', [$uid, $now - em_int('member_gap_days', 0, 60) * 86400]) > 0) return false;
    if ($camp !== 'sunset' && (int)val("SELECT COUNT(*) FROM em_sends WHERE user_id=? AND created_at>? AND camp<>'sunset'", [$uid, $now - 30 * 86400]) >= em_int('member_month_cap', 1, 60)) return false;
    return true;
}
/** Üye başı sınırların SQL karşılığı (aday penceresi, sınırı dolmuş üyelerle TIKANMASIN): aynı üyeye 2 gün aralık (doğum günü/sunset hariç) + 30 günde en çok N kampanya (sunset hariç). em_member_ok() aynı kuralları PHP'de ayrıca denetler. */
function em_limits_sql(string $camp, int $now): string
{
    $s = ''; $g = em_int('member_gap_days', 0, 60);
    if ($camp !== 'birthday' && $camp !== 'sunset' && $g > 0) $s .= ' AND NOT EXISTS (SELECT 1 FROM em_sends g WHERE g.user_id=u.id AND g.created_at>' . ($now - $g * 86400) . ')';
    if ($camp !== 'sunset') $s .= ' AND (SELECT COUNT(*) FROM em_sends m WHERE m.user_id=u.id AND m.created_at>' . ($now - 30 * 86400) . " AND m.camp<>'sunset')<" . em_int('member_month_cap', 1, 60);
    return $s;
}
/** Kampanya adayları (SQL kaba süzgeç; en çok $n). Dönen satırlar users tablosundandır. */
function em_candidates(string $camp, int $n, string $only = ''): array
{
    $now = time(); $au = em_audience_sql($only) . em_limits_sql($camp, $now); $se = em_sunset_edge(); $c = em_camp_cfg($camp); $n = max(1, min(500, $n)); $md = em_local('m-d', $now); $yr = em_local('Y', $now); $off = em_tz()->getOffset(new DateTimeImmutable('@' . $now));
    $ns = fn(string $camp2, string $ref = '') => "NOT EXISTS (SELECT 1 FROM em_sends e WHERE e.user_id=u.id AND e.camp='$camp2'" . ($ref !== '' ? " AND e.ref='" . preg_replace('~[^A-Za-z0-9]~', '', $ref) . "'" : '') . ')';
    switch ($camp) {
        case 'welcome1': $a = (int)$c['after_days'] * 86400; return all("SELECT u.* FROM users u WHERE $au AND u.joined_at<=? AND u.joined_at>? AND u.last_seen>? AND " . $ns('welcome1') . " ORDER BY u.joined_at DESC LIMIT $n", [$now - $a, $now - $a - 4 * 86400, $se]);
        case 'welcome2': $a = (int)$c['after_days'] * 86400; return all("SELECT u.* FROM users u WHERE $au AND u.message_count=0 AND u.joined_at<=? AND u.joined_at>? AND u.last_seen>? AND " . $ns('welcome2') . " ORDER BY u.joined_at DESC LIMIT $n", [$now - $a, $now - $a - 7 * 86400, $se]);
        case 'birthday':
            $leap = ((int)$yr % 4 === 0 && ((int)$yr % 100 !== 0 || (int)$yr % 400 === 0)); $dm = ($md === '02-28' && !$leap) ? "IN ('02-28','02-29')" : "='$md'";
            return all("SELECT u.* FROM users u WHERE $au AND u.dob IS NOT NULL AND DATE_FORMAT(u.dob,'%m-%d') $dm AND u.last_seen>? AND NOT EXISTS (SELECT 1 FROM user_prefs b WHERE b.user_id=u.id AND b.k='show_birthday' AND b.v='0') AND " . $ns('birthday', $yr) . " ORDER BY u.last_seen DESC LIMIT $n", [$se]);
        case 'anniversary': return all("SELECT u.* FROM users u WHERE $au AND DATE_FORMAT(DATE_ADD('1970-01-01', INTERVAL (u.joined_at + $off) SECOND),'%m-%d')='$md' AND u.joined_at<=? AND u.last_seen>? AND " . $ns('anniversary', $yr) . " ORDER BY u.last_seen DESC LIMIT $n", [$now - 330 * 86400, $se]);
        case 'digest': if ((int)em_local('j', $now) < (int)$c['day']) return [];
            $re = em_camp_cfg('reengage'); $lo = max($se, (int)$re['on'] === 1 ? $now - (int)$re['inactive_days'] * 86400 : 0);                          // uzun süredir girmeyenler özet yerine «seni özledik» alır (çifte e-posta yok)
            return all("SELECT u.* FROM users u WHERE $au AND u.last_seen>? AND u.joined_at<=? AND " . $ns('digest', em_local('Ym', $now)) . " ORDER BY u.last_seen DESC LIMIT $n", [$lo, $now - 14 * 86400]);
        case 'reengage': return all("SELECT u.* FROM users u WHERE $au AND u.last_seen<=? AND u.last_seen>? AND NOT EXISTS (SELECT 1 FROM em_sends e WHERE e.user_id=u.id AND e.camp='reengage' AND e.created_at>?) ORDER BY u.last_seen DESC LIMIT $n",
            [$now - (int)$c['inactive_days'] * 86400, $se, $now - (int)$c['gap_days'] * 86400]);
        case 'sunset': return all("SELECT u.* FROM users u WHERE $au AND u.last_seen<=? AND u.last_seen>? AND " . $ns('sunset') . " ORDER BY u.last_seen DESC LIMIT $n", [$se, $se - 45 * 86400]);
        case 'consent': return all('SELECT u.* FROM users u WHERE ' . em_consent_sql($only) . em_limits_sql($camp, $now) . ' AND u.last_seen>? AND u.joined_at<=? AND ' . $ns('consent') . " ORDER BY u.last_seen DESC LIMIT $n", [$se, $now - max(0, (int)$c['after_days']) * 86400]);
    }
    return [];
}

// ================================================================ içerik: konular, bloklar, değişkenler
/** Öne çıkan konu havuzu (son N gün; yanıt/görüntülenme/tepki ağırlıklı). İstek/tik başına bir kez. */
/** Özet/«seni özledik» konu seçiminden dışlananlar: sabit konular, «skip_nodes» forumları ve «skip_prefixes» önekleri (tanıtım/duyuru içerikleri bülteni ticari gösterip spam riskini artırır). */
function em_skip_sql(): string
{
    $n = array_filter(array_map('intval', explode(',', em_cfg('skip_nodes')))); $p = array_filter(array_map('intval', explode(',', em_cfg('skip_prefixes'))));
    return ($n ? ' AND t.node_id NOT IN (' . implode(',', $n) . ')' : '') . ($p ? ' AND t.prefix_id NOT IN (' . implode(',', $p) . ')' : '');
}
function em_pool(int $days = 120): array
{
    static $p = []; if (isset($p[$days])) return $p[$days];
    return $p[$days] = all("SELECT t.id,t.title,t.node_id,t.user_id,t.created_at,t.reply_count,t.view_count,t.reaction_score,t.first_post_id,n.title AS node_title FROM threads t JOIN nodes n ON n.id=t.node_id
        WHERE t.state='visible' AND n.type='forum' AND t.created_at>? AND t.sticky=0" . em_skip_sql() . " ORDER BY (t.reply_count*3 + t.view_count/20 + t.reaction_score*2) DESC LIMIT 200", [time() - $days * 86400]);
}
function em_user_nodes(int $uid): array
{
    $n = array_map('intval', array_column(all('SELECT t.node_id FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.user_id=? GROUP BY t.node_id ORDER BY MAX(p.id) DESC LIMIT 200', [$uid]), 'node_id'));
    return array_values(array_unique(array_merge($n, array_map('intval', array_column(all('SELECT node_id FROM node_watch WHERE user_id=?', [$uid]), 'node_id')))));
}
/** Üye için konu seçimi: $since sonrası açılanlar; yazdığı/izlediği forumlara öncelik; kendi konuları hariç. */
function em_pick(array $u, int $since, int $n): array
{
    $mine = em_user_nodes((int)$u['id']); $c = [];
    foreach (em_pool() as $t) { if ((int)$t['created_at'] <= $since || (int)$t['user_id'] === (int)$u['id']) continue; $t['_s'] = (int)$t['reply_count'] * 3 + (int)$t['view_count'] / 20 + (int)$t['reaction_score'] * 2 + (in_array((int)$t['node_id'], $mine, true) ? 1000 : 0); $c[] = $t; }
    usort($c, fn($a, $b) => $b['_s'] <=> $a['_s']);
    return array_slice($c, 0, max(1, $n));
}
function em_month_name(int $m): string { $n = [N_('Ocak'), N_('Şubat'), N_('Mart'), N_('Nisan'), N_('Mayıs'), N_('Haziran'), N_('Temmuz'), N_('Ağustos'), N_('Eylül'), N_('Ekim'), N_('Kasım'), N_('Aralık')]; return __($n[max(0, min(11, $m - 1))]); }
/** [HTML, düz metin] konu listesi bloğu. */
function em_block_threads(array $ts): array
{
    if (!$ts) return ['', ''];
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px">'; $t = '';
    foreach ($ts as $x) {
        $url = mail_site_url() . url_thread(['id' => $x['id'], 'title' => $x['title']]); $ex = '';
        if ((int)$x['first_post_id']) { $m = (string)val('SELECT message FROM posts WHERE id=?', [(int)$x['first_post_id']]); $ex = trim(BBCode::plain($m, 140)); }
        $meta = trim((string)$x['node_title'] . ' · ' . __n('{n} yanıt', '{n} yanıt', (int)$x['reply_count']) . ' · ' . fdate((int)$x['created_at']));
        $h .= '<tr><td style="padding:10px 0;border-bottom:1px solid #e5eaf0"><a href="' . e($url) . '" style="font-size:16px;font-weight:bold;color:' . e(mail_brand()) . ';text-decoration:none">' . e((string)$x['title']) . '</a><br>'
            . '<span style="font-size:12px;color:#6b7785">' . e($meta) . '</span>' . ($ex !== '' ? '<br><span style="font-size:14px;color:#374151">' . e($ex) . '</span>' : '') . '</td></tr>';
        $t .= '- ' . $x['title'] . ' (' . __n('{n} yanıt', '{n} yanıt', (int)$x['reply_count']) . ")\n  " . $url . "\n";
    }
    return [$h . '</table>', rtrim($t) . "\n"];
}
function em_cta(string $camp, string $default, string $url): array
{
    $label = trim((string)(em_camp_cfg($camp)['cta'] ?? '')) ?: $default;
    return [mail_btn($url, $label), $label . ': ' . $url . "\n"];
}
/** Üye için şablon bağlamı: ['vars'=>[ad=>değer], 'blocks'=>[ad=>[html,metin]], 'first'=>ilk konu başlığı] ya da null (gönderilecek içerik yok). */
function em_context(string $camp, array $u): ?array
{
    $now = time(); $uid = (int)$u['id']; $c = em_camp_cfg($camp); $site = (string)setting('board_title'); $base = mail_site_url(); $since = (int)($u['last_seen'] ?? 0);
    $vars = ['ad' => (string)$u['username'], 'site' => $site, 'forum_adresi' => $base . '/', 'tercihler_adresi' => $base . '/hesap/tercihler/', 'cikis_baglantisi' => mail_unsub_url($uid, 'news', EM_CID[$camp] ?? 0),
        'gun_sayisi' => (string)max(1, (int)floor(($now - $since) / 86400)), 'konu_sayisi' => '0', 'ilk_konu' => '', 'ay' => em_month_name((int)em_local('n', $now)), 'yil' => em_local('Y', $now),
        'yil_sayisi' => (string)max(1, (int)floor(($now - (int)$u['joined_at']) / (365.25 * 86400))), 'mesaj_sayisi' => (string)(int)$u['message_count']];
    $blocks = ['son_konular' => ['', ''], 'yeni_konular' => ['', ''], 'en_begenilenler' => ['', ''], 'konularina_gelen' => ['', ''], 'yeni_odul' => ['', ''], 'katki_cumlesi' => ['', ''], 'dugme' => ['', '']];
    $sinceThreads = in_array($camp, ['digest'], true) ? $now - 30 * 86400 : (in_array($camp, ['welcome1', 'welcome2'], true) ? $now - 30 * 86400 : max($since, $now - 120 * 86400));
    if (in_array($camp, ['reengage', 'digest', 'welcome1', 'welcome2'], true)) {
        $ts = em_pick($u, $sinceThreads, (int)($c['threads'] ?? 5));
        if (in_array($camp, ['reengage', 'digest'], true) && count($ts) < em_int('min_threads', 1, 20)) return null;                // gösterecek yeni konu yoksa göndermeyiz (boş «özledik» yok)
        $vars['ilk_konu'] = $ts ? (string)$ts[0]['title'] : '';
        $vars['konu_sayisi'] = (string)(int)val("SELECT COUNT(*) FROM threads WHERE state='visible' AND created_at>?", [$sinceThreads]);
        $blocks['yeni_konular'] = em_block_threads($ts);
        $blocks['son_konular'] = em_block_son_konular(6);
    }
    if (in_array($camp, ['reengage', 'digest'], true)) {
        $rep = (int)val("SELECT COUNT(*) FROM posts p JOIN threads t ON t.id=p.thread_id WHERE t.user_id=? AND p.user_id<>? AND p.created_at>? AND p.state='visible'", [$uid, $uid, $sinceThreads]);
        $rea = (int)val('SELECT COUNT(*) FROM reactions WHERE content_user_id=? AND user_id<>? AND created_at>?', [$uid, $uid, $sinceThreads]);
        if ($rep > 0 || $rea > 0) { $s = $rep > 0 ? __n('Konularınıza {n} yanıt geldi', 'Konularınıza {n} yanıt geldi', $rep) : ''; $s2 = $rea > 0 ? __n('mesajlarınız {n} tepki aldı', 'mesajlarınız {n} tepki aldı', $rea) : ''; $line = trim($s . ($s !== '' && $s2 !== '' ? ', ' : '') . $s2) . '.';
            $blocks['konularina_gelen'] = ['<p style="margin:0 0 14px;padding:10px 14px;background:#f3f6f9;border-radius:6px">' . e($line) . '</p>', $line . "\n"]; }
        $tr = all('SELECT t.title FROM user_trophies ut JOIN trophies t ON t.id=ut.trophy_id WHERE ut.user_id=? AND ut.awarded_at>? ORDER BY ut.awarded_at DESC LIMIT 3', [$uid, $sinceThreads]);
        if ($tr) { $line = __('Yeni ödül kazandınız: {odul}', ['odul' => implode(', ', array_column($tr, 'title'))]); $blocks['yeni_odul'] = ['<p style="margin:0 0 14px">🏆 ' . e($line) . '</p>', $line . "\n"]; }
    }
    if ($camp === 'digest') {
        $top = all("SELECT t.id,t.title,t.node_id,t.user_id,t.created_at,t.reply_count,t.view_count,t.reaction_score,t.first_post_id,n.title AS node_title FROM threads t JOIN nodes n ON n.id=t.node_id WHERE t.state='visible' AND n.type='forum' AND t.created_at>? AND t.reaction_score>0 ORDER BY t.reaction_score DESC LIMIT 3", [$now - 30 * 86400]);
        if ($top) { [$bh, $bt] = em_block_threads($top); $ti = __('Bu ayın en beğenilenleri'); $blocks['en_begenilenler'] = ['<p style="margin:0 0 6px"><b>' . e($ti) . '</b></p>' . $bh, $ti . ":\n" . $bt]; }
    }
    if (in_array($camp, ['birthday', 'anniversary'], true) && (int)$u['message_count'] > 0) { $line = __n('{n} mesajla topluluğa katkıda bulundunuz, teşekkürler.', '{n} mesajla topluluğa katkıda bulundunuz, teşekkürler.', (int)$u['message_count']); $blocks['katki_cumlesi'] = [e($line), $line]; }
    if ($camp === 'consent') $vars['evet_baglantisi'] = mail_consent_url($uid, (string)$u['email'], EM_CID['consent']);
    $cta = ['welcome1' => N_('Forumu keşfet'), 'welcome2' => N_('İlk mesajımı yaz'), 'birthday' => N_('Foruma göz at'), 'anniversary' => N_('Foruma göz at'), 'digest' => N_('Özeti foruma bakarak sürdür'), 'reengage' => N_('Foruma dön'), 'sunset' => N_('Foruma giriş yap'), 'consent' => N_('Evet, e-posta almak istiyorum')][$camp] ?? N_('Foruma dön');
    $blocks['dugme'] = em_cta($camp, __($cta), $camp === 'consent' ? $vars['evet_baglantisi'] : ($camp === 'welcome2' ? $base . '/forums/' : $base . '/'));
    return ['vars' => $vars, 'blocks' => $blocks, 'first' => $vars['ilk_konu']];
}

// ================================================================ şablonlar
/** Yerleşik (varsayılan) şablon: [konu, düz metin]. Geçerli dilde (__in içinde çağrılır). HTML, düz metinden üretilir. */
function em_default_tpl(string $camp): array
{
    return match ($camp) {
        'reengage' => [__('{ad}, siz yokken forumda konuşulanlar: “{ilk_konu}”'), __("Merhaba {ad},\n\n{gun_sayisi} gündür forumda görünmüyorsunuz. Siz yokken {konu_sayisi} yeni konu açıldı; ilginizi çekebileceklerini sizin için seçtik:\n\n{yeni_konular}\n{konularina_gelen}\n{yeni_odul}\n{dugme}")],
        'digest' => [__('{ad}, {ay} ayında forumda öne çıkanlar: “{ilk_konu}”'), __("Merhaba {ad},\n\nSon 30 günün öne çıkan konularını sizin için derledik:\n\n{yeni_konular}\n{en_begenilenler}\n{konularina_gelen}\n{dugme}")],
        'birthday' => [__('{ad}, doğum gününüz kutlu olsun'), __("Merhaba {ad},\n\n{site} ailesi olarak doğum gününüzü kutlar, sağlıklı ve mutlu bir yıl dileriz. {katki_cumlesi}\n\nBugün forumda sizi bekleyen yeni konular olabilir:\n\n{dugme}")],
        'anniversary' => [__('{ad}, {site} ile {yil_sayisi}. yılınız kutlu olsun'), __("Merhaba {ad},\n\nBugün {site} üyeliğinizin {yil_sayisi}. yıl dönümü. {katki_cumlesi}\n\nBirlikte olduğumuz için teşekkür ederiz.\n\n{dugme}")],
        'welcome1' => [__('{ad}, {site} forumuna hoş geldiniz — nasıl başlarsınız?'), __("Merhaba {ad},\n\n{site} forumuna katıldığınız için teşekkür ederiz. Başlarken size yardımcı olacak üç öneri:\n\n1) Profilinizi tamamlayın: kısa bir tanıtım ve avatar, diğer üyelerin sizi tanımasını kolaylaştırır.\n2) İlgi alanınıza uygun forumları izleyin: yeni mesajlardan haberdar olursunuz.\n3) Bir konuya göz atın ya da soru sorun; topluluk yardımcı olur.\n\nBu ay öne çıkan konulardan bazıları:\n\n{yeni_konular}\n{dugme}")],
        'welcome2' => [__('{ad}, ilk mesajınızı yazmaya ne dersiniz?'), __("Merhaba {ad},\n\nAramıza katılalı bir hafta oldu ve henüz bir mesaj yazmadınız. En kolay yol, ilginizi çeken bir konuya kısa bir yanıt yazmak ya da kendinizi tanıtmaktır. Topluluk üyeleri yeni gelenleri memnuniyetle karşılar.\n\n{yeni_konular}\n{dugme}")],
        'sunset' => [__('{ad}, e-posta almaya devam etmek ister misiniz?'), __("Merhaba {ad},\n\n{gun_sayisi} gündür forumu ziyaret etmediniz. Gereksiz e-posta göndermemek için bundan sonra size bülten ve özet e-postaları göndermeyeceğiz.\n\nYeniden e-posta almak isterseniz forumu ziyaret etmeniz yeterli: giriş yaptığınızda e-postalarınız kendiliğinden yeniden başlar.\n\n{dugme}")],
        'consent' => [__('{ad}, {site} e-postalarını almak ister misiniz?'), __("Merhaba {ad},\n\n{site} üyesisiniz. Size ayda bir forumda öne çıkan konuların özetini, önemli duyuruları ve doğum günü tebriğini e-posta ile göndermek istiyoruz. Bunu yalnızca siz onay verirseniz yaparız.\n\nOnaylamak için aşağıdaki düğmeye tıklayıp açılan sayfada «Evet» deyin:\n\n{dugme}\n\nİstemiyorsanız bir şey yapmanız gerekmez; bu konuda size bir daha yazmayacağız. Parola sıfırlama ve özel mesaj bildirimi gibi hesabınızla ilgili e-postalar bundan etkilenmez.")],
        default => ['', ''],
    };
}
/** Düz metin şablonu → HTML şablonu (paragraflar; tek başına duran blok yer tutucuları sarılmaz). */
function em_text_to_html_tpl(string $text): string
{
    $out = '';
    foreach (preg_split('~\n{2,}~', str_replace(["\r\n", "\r"], "\n", trim($text))) ?: [] as $para) {
        $lines = []; $blocks = '';
        foreach (explode("\n", trim($para, "\n")) as $ln) { if (preg_match('~^\s*\{(?:son_konular|yeni_konular|en_begenilenler|konularina_gelen|yeni_odul|dugme)\}\s*$~', $ln)) $blocks .= trim($ln); elseif (trim($ln) !== '') $lines[] = e($ln); }
        if ($lines) $out .= '<p style="margin:0 0 14px">' . str_replace(['&#039;'], ["'"], implode('<br>', $lines)) . '</p>';
        $out .= $blocks;
    }
    return $out;
}
function em_tpl_custom(string $camp, string $lang): ?array
{
    $all = json_decode((string)plugin_setting(EM_SLUG, 'tpl', '{}'), true); $t = is_array($all) ? ($all[$camp][$lang] ?? null) : null;
    return is_array($t) && (trim((string)($t['subject'] ?? '')) !== '' || trim((string)($t['text'] ?? '')) !== '') ? $t : null;
}
/** Geçerli şablon (özel varsa özel, yoksa yerleşik): ['subject','text','html','custom'=>bool]. $lang'da __in ile çağrılır. */
function em_tpl(string $camp, string $lang): array
{
    $cu = em_tpl_custom($camp, $lang); [$ds, $dt] = __in($lang, fn() => em_default_tpl($camp));
    $s = $cu && trim((string)($cu['subject'] ?? '')) !== '' ? (string)$cu['subject'] : $ds; $t = $cu && trim((string)($cu['text'] ?? '')) !== '' ? (string)$cu['text'] : $dt;
    $h = $cu && trim((string)($cu['html'] ?? '')) !== '' ? (string)$cu['html'] : em_text_to_html_tpl($t);
    return ['subject' => $s, 'text' => $t, 'html' => $h, 'custom' => (bool)$cu];
}
function em_fill(string $tpl, array $ctx, bool $html): string
{
    $map = []; foreach ($ctx['vars'] as $k => $v) $map['{' . $k . '}'] = $html ? e((string)$v) : (string)$v;
    foreach ($ctx['blocks'] as $k => [$h, $t]) $map['{' . $k . '}'] = $html ? $h : $t;
    return strtr($tpl, $map);
}
/** Üyenin dilinde [konu, düz metin, İÇERİK HTML'i]. */
function em_render(string $camp, array $u, ?array $ctx = null, ?string $lang = null): ?array
{
    $lang = $lang ?? lang_of_user((int)$u['id']);
    return __in($lang, function () use ($camp, $u, $ctx, $lang) {
        $ctx ??= em_context($camp, $u); if ($ctx === null) return null; $t = em_tpl($camp, $lang);
        $subject = trim((string)preg_replace('~\s+~', ' ', em_fill($t['subject'], $ctx, false)));
        return [mb_substr($subject, 0, 190), trim(preg_replace("~\n{3,}~", "\n\n", em_fill($t['text'], $ctx, false))), (string)preg_replace('~(<p[^>]*><br></p>)+~', '', em_fill($t['html'], $ctx, true))];
    });
}
/** İçerik denetimi (spama düşme riski): uyarı listesi — kaydı engellemez. */
function em_lint(string $subject, string $text, string $html): array
{
    $w = []; $all = $subject . ' ' . $text;
    $letters = preg_replace('~[^\p{L}]~u', '', strip_tags($subject)); if (mb_strlen($letters) > 8 && mb_strlen((string)preg_replace('~[^\p{Lu}]~u', '', $letters)) / mb_strlen($letters) > 0.5) $w[] = __('Konu satırı büyük harfle yazılmış.');
    if (preg_match('~!{2,}|(?:!.*){3,}~u', $all)) $w[] = __('Ünlem yığını (!!) spam filtrelerini tetikler.');
    if (preg_match('~\b(bedava|ücretsiz kazan|kazandınız|hemen tıkla|son şans|%100|acil|garanti|para kazan|free money|act now|click here|winner)\b~iu', $all, $m)) $w[] = __('Spam sözcüğü: «{soz}».', ['soz' => $m[1]]);
    if (!str_contains($subject . $text, '{ad}')) $w[] = __('Kişisel selam yok: «{ad}» yer tutucusunu kullanın.');
    if (substr_count($html . $text, 'http') > 14) $w[] = __('Çok fazla bağlantı var; tek ana çağrı önerilir.');
    if ($html !== '' && $text !== '' && strlen($html) > 40 * max(60, strlen($text))) $w[] = __('HTML, metne göre çok büyük (metin/HTML oranı).');
    if (mb_strlen($subject) > 90) $w[] = __('Konu satırı çok uzun (90 karakterden kısa tutun).');
    return $w;
}

// ================================================================ kuyruğa alma + zamanlayıcı
function em_enqueue(string $camp, array $u, ?array $r = null): ?int
{
    [$cid, $cat] = [em_camps()[$camp][0], em_camps()[$camp][1]]; $r ??= em_render($camp, $u); if ($r === null || trim($r[0]) === '' || trim($r[1]) === '') return null;
    $now = time(); $nb = $now;
    if ($camp === 'birthday' || $camp === 'consent') { $end = em_window_end($now); $nb = $now + ($end > $now + 120 ? random_int(0, $end - $now - 60) : 0); }      // gün içine yayılır (toplu patlama yok)
    $ref = match ($camp) { 'birthday', 'anniversary' => em_local('Y', $now), 'digest' => em_local('Ym', $now), 'welcome1' => '1', 'welcome2' => '2', 'sunset', 'consent' => '1', default => em_local('Ymd', $now) };
    $ins = q('INSERT IGNORE INTO em_sends (user_id,camp,ref,queue_id,created_at) VALUES (?,?,?,0,?)', [(int)$u['id'], $camp, $ref, $now]); if ($ins->rowCount() === 0) return null;      // aynı üye+kampanya+dönem ikinci kez yazılamaz
    $qid = queue_mail((string)$u['email'], (string)$u['username'], $r[0], $r[1], ['category' => $cat, 'user_id' => (int)$u['id'], 'campaign_id' => $cid, 'not_before' => $nb, 'html' => $r[2]]);
    q('UPDATE em_sends SET queue_id=? WHERE user_id=? AND camp=? AND ref=?', [$qid, (int)$u['id'], $camp, $ref]);
    return $qid ?: null;
}
function em_budget(): array
{
    $now = time(); $d0 = (new DateTimeImmutable('@' . $now))->setTimezone(em_tz())->setTime(0, 0)->getTimestamp(); $ids = implode(',', array_values(EM_CID));
    $day = (int)val('SELECT COUNT(*) FROM em_sends WHERE created_at>=?', [$d0]); $hr = (int)val('SELECT COUNT(*) FROM em_sends WHERE created_at>?', [$now - 3600]); $mo = (int)val('SELECT COUNT(*) FROM em_sends WHERE created_at>?', [$now - 30 * 86400]);
    $pend = (int)val("SELECT COUNT(*) FROM mail_queue WHERE campaign_id IN ($ids) AND sent_at=0 AND tries<5");
    return ['day' => $day, 'day_left' => max(0, em_int('daily_cap', 0, 100000) - $day), 'hour' => $hr, 'hour_left' => max(0, em_int('hourly_cap', 0, 10000) - $hr), 'month' => $mo, 'month_left' => max(0, em_int('month_cap', 0, 1000000) - $mo), 'pending' => $pend, 'pending_left' => max(0, em_int('max_pending', 0, 100000) - $pend)];
}
/**
 * Zamanlayıcı. $o: force (aralık/pencere/ana şalter yok sayılır — YALNIZ kuru çalıştırma ya da elle «şimdi çalıştır»), dry (kime ne gideceğini hesapla, YAZMA), per (en çok kaç üye), only (yalnız sınama: alıcı e-postası SQL LIKE kalıbı).
 * Döner: ['ran'=>bool,'why'=>durma nedeni,'enq'=>[kampanya=>n],'dry'=>bool,'sample'=>[…],'remaining'=>int]
 */
function em_tick(array $o = []): array
{
    $o += ['force' => false, 'dry' => false, 'per' => 0, 'only' => '']; $now = time(); $res = ['ran' => false, 'why' => '', 'enq' => [], 'dry' => (bool)$o['dry'], 'sample' => [], 'at' => $now];
    $dry = $o['dry'] || em_cfg('dry_run') === '1';
    if (!$o['force']) {
        if (em_cfg('master') !== '1') { $res['why'] = 'master'; return $res; }                      // otomatik çalışma: şalter KAPALI iken hiçbir şey hesaplanmaz/yazılmaz
        if ($now - (int)(em_state()['last_tick'] ?? 0) < 240) { $res['why'] = 'aralik'; return $res; }
        if (!em_window_ok($now)) { $res['why'] = 'pencere'; return $res; }
    }
    $fh = @fopen(rtrim((string)cfg('storage'), '/') . '/em_tick.lock', 'c'); if ($fh && !flock($fh, LOCK_EX | LOCK_NB)) { $res['why'] = 'kilit'; return $res; }
    try {
        $b = em_budget(); $rem = min($o['per'] > 0 ? (int)$o['per'] : em_int('per_tick', 1, 500), $b['day_left'], $b['hour_left'], $b['month_left'], $b['pending_left']);
        if ($dry) $rem = max($rem, $o['per'] > 0 ? (int)$o['per'] : 200);                      // kuru çalıştırma sınırlara takılmadan «kime ne gider» gösterir (sınırlar gerçek çalışmada işler)
        $res['ran'] = true; $res['budget'] = $b; $sim = [];                                    // kuru çalıştırmada «bu turda zaten bir kampanya alan üye» (gerçek turda em_sends 2 gün aralık kuralıyla aynı işi görür)
        $cc = em_camp_cfg('consent'); $guard = null; if (!$dry && (int)($cc['on'] ?? 0) === 1) { em_consent_release(); $guard = em_consent_guard($now); }
        foreach (em_camps() as $camp => $_) {
            if ($rem <= 0) break; if ((int)(em_camp_cfg($camp)['on'] ?? 0) !== 1) continue; if ($camp === 'sunset' && em_cfg('sunset_notice') !== '1' && !$o['dry']) continue;
            $take = $rem;                                                                      // izin isteği ayrıca kendi günlük sınırına ve güvenlik frenine uyar
            if ($camp === 'consent' && !$dry) { if (!empty($guard['paused'])) { $res['paused'] = 'consent'; continue; } $take = min($rem, max(0, (int)$cc['daily'] - em_consent_today($now))); if ($take <= 0) continue; }
            $n = 0;
            foreach (em_candidates($camp, $take * 3, (string)$o['only']) as $u) {
                if ($rem <= 0 || $take <= 0) break; if ($dry && isset($sim[(int)$u['id']]) && !in_array($camp, ['birthday', 'sunset'], true)) continue; if (!em_member_ok($u, $camp)) continue;
                if ($camp === 'consent' && em_consent_block($u) !== null) { if (!$dry) user_pref_set((int)$u['id'], 'mail_ask_skip', (string)$now); continue; }
                $r = em_render($camp, $u); if ($r === null) continue;
                if ($dry) { $sim[(int)$u['id']] = true; $n++; $rem--; $take--; if (count($res['sample']) < 25) $res['sample'][] = [$camp, (int)$u['id'], (string)$u['username'], $r[0]]; continue; }
                if (em_enqueue($camp, $u, $r) !== null) { $n++; $rem--; $take--; }
            }
            if ($n > 0) $res['enq'][$camp] = $n;
        }
        if ($o['dry']) em_state_set(['dry_last' => ['at' => $now, 'enq' => $res['enq'], 'sample' => $res['sample']]]);                  // yönetimden «kuru çalıştır»: yalnız önizleme kaydı; zamanlayıcı saati ve son çalışma değişmez
        else em_state_set(['last_tick' => $now, 'last_result' => ['at' => $now, 'enq' => $res['enq'], 'dry' => $dry], 'dry_last' => $dry ? ['at' => $now, 'enq' => $res['enq'], 'sample' => $res['sample']] : (em_state()['dry_last'] ?? null)]);
    } finally { if (is_resource($fh)) { flock($fh, LOCK_UN); fclose($fh); } }
    $res['remaining'] = $rem; return $res;
}

// ================================================================ çekirdek kancaları
/** Gönderim anı: kampanya iletisi için ana şalter, sunset ve doğum günü gizliliği (çekirdek rıza + engel denetimine EK). */
add_filter('mail_send_veto', function ($v, array $r, ?array $u) {
    if ($v !== null) return $v;
    $cid = (int)$r['campaign_id']; $mine = in_array($cid, array_values(EM_CID), true);
    if ($mine && em_cfg('master') !== '1') return 'durdur';
    if ($u && $cid !== EM_CID['sunset'] && ($mine || mail_cat_marketing((string)$r['category'])) && em_is_sunset($u)) return 'sunset';       // sunset: bülten/duyuru dahil TÜM pazarlama kategorileri (yalnız sunset bildirimi hariç)
    if ($mine && $u && $cid === EM_CID['birthday'] && user_pref((int)$u['id'], 'show_birthday', '1') === '0') return 'gizlilik';
    if ($u && $cid === EM_CID['consent'] && user_pref((int)$u['id'], 'mail_news', '') !== '') return 'karar';       // bu arada «evet» ya da «hayır» demiş
    return $v;
}, 10);
/** İzinli saat/gün dışında kampanya iletisi iptal edilmez, sonraki pencereye ERTELENİR; kapalı ya da güvenlik freniyle durmuş izin isteği de bekletilir. */
add_filter('mail_send_defer', function ($ts, array $r, ?array $u) {
    if ((int)$ts > 0 || !in_array((int)$r['campaign_id'], array_values(EM_CID), true)) return $ts;
    if ((int)$r['campaign_id'] === EM_CID['consent'] && ((int)(em_camp_cfg('consent')['on'] ?? 0) !== 1 || !empty(em_state()['consent_paused']))) return time() + 3600;
    return em_window_ok() ? 0 : em_next_window(time());
}, 10);
/** Rıza şartının kalktığı iki durum (engel listesi, üye durumu, adres geçerliliği AYNEN uygulanır): izin isteğinin kendisi (yalnız 'consent' kategorisi) ve «tüm aktif üyeler» kipi. */
add_filter('mail_consent_waived', function ($v, array $r, ?array $u) {
    $cid = (int)$r['campaign_id']; if ($cid === EM_CID['consent']) return (string)$r['category'] === 'consent' ? true : $v;
    return in_array($cid, array_values(EM_CID), true) && em_cfg('audience') === 'all' ? true : $v;
}, 10);
add_action('mail_worker_tick', function ($st = []) { try { em_tick(['only' => is_array($st) ? (string)($st['only'] ?? '') : '']); } catch (Throwable $e) { error_log('[eposta-etkilesim] ' . $e->getMessage()); } });
/** E-posta → Genel bakış: kampanya bazlı istatistik + çıkış oranı. */
add_filter('eposta_overview_extra', function ($html) {
    $now = time(); $since = $now - 30 * 86400; $ids = array_values(EM_CID); $ph = implode(',', $ids); $st = [];
    foreach (all("SELECT campaign_id c, COUNT(*) q, SUM(sent_at>0) s, SUM(sent_at=0 AND tries>=? ) x, SUM(sent_at=0 AND tries>=5 AND tries<?) f FROM mail_queue WHERE campaign_id IN ($ph) AND created_at>? GROUP BY campaign_id", [MAIL_CANCELLED, MAIL_CANCELLED, $since]) as $r) $st[(int)$r['c']] = $r;
    $un = []; foreach (all("SELECT campaign_id c, COUNT(*) n FROM mail_events WHERE type='unsub' AND created_at>? AND campaign_id IN ($ph) GROUP BY campaign_id", [$since]) as $r) $un[(int)$r['c']] = (int)$r['n'];
    $bn = []; foreach (all("SELECT m.campaign_id c, COUNT(*) n FROM bounce_log b JOIN mail_queue m ON m.id=b.queue_id WHERE b.created_at>? AND b.kind IN ('hard','soft','complaint') AND m.campaign_id IN ($ph) GROUP BY m.campaign_id", [$since]) as $r) $bn[(int)$r['c']] = (int)$r['n'];
    $on = em_cfg('master') === '1'; $b = em_budget();
    $h = '<section class="card"><div class="card-h"><span>' . __e('Kampanyalar (son 30 gün)') . '</span><a href="/yonetim/eposta/kampanyalar/">' . __e('Yönet') . '</a></div><div class="card-b"><p>' . ($on ? em_badge(__('Ana şalter AÇIK'), 'green') : em_badge(__('Ana şalter KAPALI'), 'orange')) . (em_cfg('dry_run') === '1' ? ' ' . em_badge(__('kuru çalıştırma'), 'orange') : '')
        . ' <span class="hint">' . e(__('Bugün kuyruğa alınan: {n} / {m} · bekleyen: {p}', ['n' => $b['day'], 'm' => em_int('daily_cap', 0, 100000), 'p' => $b['pending']])) . '</span></p><div class="tscroll"><table class="t"><tr><th>' . __e('Kampanya') . '</th><th>' . __e('Kuyruğa alınan') . '</th><th>' . __e('Gönderilen') . '</th><th>' . __e('İptal') . '</th><th>' . __e('Başarısız') . '</th><th>' . __e('Geri dönen') . '</th><th>' . __e('Bülten çıkışı') . '</th><th>' . __e('Çıkış oranı') . '</th></tr>';
    foreach (em_camps() as $k => [$cid, , $label]) { $r = $st[$cid] ?? []; $s = (int)($r['s'] ?? 0); $u = $un[$cid] ?? 0; $rate = $s > 0 ? $u * 100 / $s : 0.0; $warn = $s >= 30 && $rate >= 1.0;
        $h .= '<tr><td><b>' . e(__($label)) . '</b></td><td>' . num((int)($r['q'] ?? 0)) . '</td><td>' . num($s) . '</td><td>' . num((int)($r['x'] ?? 0)) . '</td><td>' . num((int)($r['f'] ?? 0)) . '</td><td>' . num($bn[$cid] ?? 0) . '</td><td>' . num($u) . '</td><td>' . ($s > 0 ? em_badge('%' . number_format($rate, 2, ',', '.'), $warn ? ($rate >= 2.0 ? 'red' : 'orange') : '') : '—') . '</td></tr>'; }
    $sun = (int)val('SELECT COUNT(*) FROM users u WHERE ' . em_audience_sql() . ' AND u.last_seen<=?', [em_sunset_edge()]);
    return $html . $h . '</table></div><p class="hint" style="margin-top:8px">' . e(__('Sunset: son girişinden {gun} gün geçmiş ve bülten alabilen {n} üyeye pazarlama e-postası gitmiyor.', ['gun' => em_int('sunset_days', 30, 3650), 'n' => num($sun)])) . '</p></div></section>';
}, 10);
