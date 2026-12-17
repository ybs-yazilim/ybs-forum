<?php
declare(strict_types=1);
/**
 * Kimlik doğrulama yardımcıları: oturum açma ("beni hatırla"), oturum iptali, açılır pencere (overlay) yanıtları, güvenli yönlendirme,
 * form zaman tuzağı ve KABA KUVVET (brute force) koruması.
 * Eşikler Yönetim → Ayarlar → Güvenlik ve Bot koruması sayfalarından değiştirilir.
 */

// ---------------------------------------------------------------- genel yardımcılar
/** Yalnızca site içi yol (// ya da \ ile başlamaz); aksi halde $fallback. Açık yönlendirme (open redirect) koruması. */
function safe_path(string $p, string $fallback = '/'): string
{
    $p = trim($p);
    if ($p === '' || $p[0] !== '/' || str_starts_with($p, '//') || str_contains($p, '\\') || preg_match('~[\x00-\x1f\x7f]~', $p)) return $fallback;
    if (preg_match('~^/(?:%2f|%5c|%09|%0a|%0d)~i', $p)) return $fallback;              // kodlanmış eğik çizgi/ters eğik çizgi/denetim karakteriyle başlayan yollar (bazı tarayıcı/vekil çözümlemeleri "//" gibi davranabilir)
    return mb_substr($p, 0, 500);
}
/** İstek açılır pencereden (auth.js) mi geliyor? Özel başlık, siteler arası istekle gönderilemez (CORS ön kontrolü gerekir). */
function is_overlay(): bool { return ($_SERVER['HTTP_X_OVERLAY'] ?? '') === '1'; }
/**
 * İstek AYNI siteden mi geliyor? CSRF belirteci taşıyamayan oturumsuz uçlar (çerez onayı, görüntülenme sayacı) için: modern tarayıcıların gönderdiği
 * Sec-Fetch-Site (yalnızca same-origin / none) ve Origin başlıkları denetlenir. Başlık hiç yoksa (curl, eski tarayıcı, sınama araçları) true döner — bu uçlar zararsız sayaçlardır.
 */
function same_origin_request(): bool
{
    $sf = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($sf !== '' && !in_array($sf, ['same-origin', 'none'], true)) return false;
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($o !== '' && $o !== 'null') {
        $oh = strtolower((string)parse_url($o, PHP_URL_HOST));
        $hosts = array_filter([strtolower((string)parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)), strtolower((string)parse_url(site_url(), PHP_URL_HOST))]);
        if ($oh === '' || !in_array($oh, $hosts, true)) return false;
    } elseif ($o === 'null') return false;
    return true;
}
function json_out(array $d, int $code = 200): void
{
    http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}
/** Forumun gizli anahtarı (ilk kullanımda üretilir, veritabanında saklanır). İmza/zaman tuzağı için. */
function app_secret(): string
{
    static $s = null; if ($s !== null) return $s;
    $s = (string)setting('app_secret', '');
    if (strlen($s) < 32) { $s = bin2hex(random_bytes(32)); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['app_secret', $s]); }
    return $s;
}
/** Forma konan imzalı zaman damgası: botlar formu anında gönderir, insan göndermez. */
function form_stamp(): string { $t = time(); return $t . '.' . substr(hash_hmac('sha256', 'f' . $t, app_secret()), 0, 24); }
function form_stamp_field(): string { return setting('form_min_seconds', '3') === '0' ? '' : '<input type="hidden" name="_ts" value="' . e(form_stamp()) . '">'; }
function form_stamp_check(): ?string
{
    $min = (int)setting('form_min_seconds', '3'); if ($min <= 0) return null;
    [$t, $h] = array_pad(explode('.', (string)($_POST['_ts'] ?? ''), 2), 2, '');
    if (!ctype_digit($t) || $h === '' || !hash_equals(substr(hash_hmac('sha256', 'f' . $t, app_secret()), 0, 24), $h)) return __('Form doğrulanamadı; sayfayı yenileyip tekrar deneyin.');
    $age = time() - (int)$t;
    if ($age < $min) return __('Form çok hızlı gönderildi. Lütfen birkaç saniye bekleyip tekrar deneyin.');
    if ($age > 7200) return __('Form süresi doldu; sayfayı yenileyip tekrar deneyin.');
    return null;
}

// ---------------------------------------------------------------- oturum açma / kapama / iptal
function auth_cookie_opts(): array { return ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => request_is_https()]; }
/** Oturumu açar. Oturum kimliği yenilenir (oturum sabitleme saldırısına karşı); üyenin oturum sayacı kaydedilir. $remember: 30 gün kalıcı çerez. */
function auth_login(int $uid, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['ep'] = (int)val('SELECT session_epoch FROM users WHERE id=?', [$uid]);
    $o = auth_cookie_opts();
    if ($remember) { $exp = time() + 30 * 86400; setcookie('ybsf_r', '1', $o + ['expires' => $exp]); setcookie(session_name(), session_id(), $o + ['expires' => $exp]); }
    else { setcookie('ybsf_r', '', $o + ['expires' => 1]); setcookie(session_name(), session_id(), $o + ['expires' => 0]); }
    q('UPDATE users SET last_seen=? WHERE id=?', [time(), $uid]);
    do_action('user_login', $uid);
}
function auth_logout(): void
{
    unset($_SESSION['uid'], $_SESSION['ep']); session_regenerate_id(true);
    $o = auth_cookie_opts(); setcookie('ybsf_r', '', $o + ['expires' => 1]); setcookie(session_name(), session_id(), $o + ['expires' => 0]);
}
/**
 * Üyenin TÜM oturumlarını geçersiz kılar (parola değişimi/sıfırlama, hesap devralma). Oturumlar dosyada tutulduğu için sayaç yöntemi kullanılır:
 * me() oturumdaki sayacı üyenin sayacıyla karşılaştırır. $keepCurrent: şu anki oturum (parolayı değiştiren kişi) açık kalır.
 */
function session_revoke_all(int $uid, bool $keepCurrent = false): void
{
    q('UPDATE users SET session_epoch=session_epoch+1 WHERE id=?', [$uid]);
    if ($keepCurrent) $_SESSION['ep'] = (int)val('SELECT session_epoch FROM users WHERE id=?', [$uid]);
}
/** Kullanıcı adı denetimi (kayıt + sosyal kayıt ortak). Döner: hata iletisi ya da null. */
function username_error(string $name): ?string
{
    $min = max(2, (int)setting('username_min', '5')); $max = max($min, min(60, (int)setting('username_max', '25')));
    if (!preg_match('~^[\p{L}\p{N}_. \-]+$~u', $name) || mb_strlen($name) < $min || mb_strlen($name) > $max) return __('Kullanıcı adı {min}-{max} karakter olmalı (harf, rakam, boşluk, . _ -).', ['min' => $min, 'max' => $max]);
    foreach (preg_split('~\R~', (string)setting('banned_usernames')) ?: [] as $bw) {
        $bw = mb_strtolower(trim($bw));
        if ($bw !== '' && $bw[0] !== '#' && str_contains(mb_strtolower($name), $bw)) return __('Bu kullanıcı adı alınamaz.');
    }
    if (val('SELECT 1 FROM users WHERE username_lc=?', [mb_strtolower($name)])) return __('Bu kullanıcı adı kullanılıyor.');
    return null;
}
/**
 * Giriş/kayıt formunu çizer. Açılır pencere isteğinde yalnızca parça (HTML) — POST ise JSON {ok:false, html} —,
 * değilse tam sayfa. Oturum bayrakları (ör. "giriş yapmalısınız") pencerede de gösterilir.
 */
function auth_show(string $view, array $vars = [], bool $post = false): void
{
    $ov = is_overlay();
    $vars += ['overlay' => $ov, 'errors' => [], 'notes' => [], 'git' => '/', 'noindex' => true,
        'title' => ($view === 'login' ? __('Giriş') : __('Kayıt ol')) . ' — ' . setting('board_title')];
    if ($ov) {
        $vars['notes'] = flashes();
        ob_start(); render($view, $vars, false); $html = (string)ob_get_clean();
        if ($post) json_out(['ok' => false, 'html' => $html]);
        header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); echo $html; return;
    }
    render($view, $vars);
}
/** /giris/?why=… ile gelen yönlendirme nedeni → giriş/kayıt penceresinde gösterilen bilgi metni. */
function auth_why_text(string $why): string
{
    return $why === 'dosya' ? __('Dosyaları indirmek için üye olup giriş yapmanız gerekir. Üye değilseniz hemen kayıt olabilirsiniz.') : '';
}
/** Başarıyı bildirir: pencere isteğinde JSON, değilse yönlendirme. */
function auth_done(string $to): void { if (is_overlay()) json_out(['ok' => true, 'redirect' => $to]); redirect($to); }

// ================================================================ KABA KUVVET KORUMASI
/**
 * Üç sayaç (hepsi kilit süresi penceresinde, başarısız denemeler):
 *  - acct: AYNI hesap + AYNI adres (IPv6'da /64)      → eşik: "hesap başına hak"        (varsayılan 10)
 *  - all : aynı hesap, TÜM adresler (dağıtık saldırı) → eşik: hesap hakkının 5 katı     (varsayılan 50)
 *  - ip  : aynı adres, tüm hesaplar                   → eşik: "adres başına hak"        (varsayılan 20)
 * Hesap kilidi adres bazlıdır: bir saldırgan kendi adresinden hesabı kilitler, ama gerçek sahip başka adresten girebilir (kilitle hizmet engelleme zorlaşır).
 * Başarısız denemeler ek olarak CAPTCHA'ya yükseltir (login_captcha_after).
 */
function bf_conf(): array
{
    $acct = max(3, (int)setting('login_max_attempts', '10'));
    return ['acct' => $acct, 'all' => $acct * 5, 'ip' => max(5, (int)setting('login_ip_max_attempts', '20')),
        'window' => max(1, (int)setting('login_lock_minutes', '15')) * 60, 'captcha_after' => max(0, (int)setting('login_captcha_after', '3'))];
}
/** Sayaç anahtarı: bilinen hesap 'u:KİMLİK' (kullanıcı adı/e-posta hangisiyle denenirse denensin tek sayaç), bilinmeyen giriş 'n:küçük harfli metin'. */
function bf_key(string $login, ?array $user = null): string { return $user ? 'u:' . (int)$user['id'] : 'n:' . mb_substr(mb_strtolower(trim($login)), 0, 90); }
function bf_state(string $ip, string $key): array
{
    $since = time() - bf_conf()['window'];
    $a = one('SELECT COUNT(*) n, COALESCE(MIN(created_at),0) f, COALESCE(SUM(ip=?),0) ni, COALESCE(MIN(CASE WHEN ip=? THEN created_at END),0) fi FROM login_attempts WHERE login=? AND created_at>?', [$ip, $ip, $key, $since]) ?: [];
    $i = one('SELECT COUNT(*) n, COALESCE(MIN(created_at),0) f FROM login_attempts WHERE ip=? AND created_at>?', [$ip, $since]) ?: [];
    return ['all' => (int)($a['n'] ?? 0), 'all_first' => (int)($a['f'] ?? 0), 'acct' => (int)($a['ni'] ?? 0), 'acct_first' => (int)($a['fi'] ?? 0),
            'ip' => (int)($i['n'] ?? 0), 'ip_first' => (int)($i['f'] ?? 0)];
}
/** Kilitliyse kalan dakika (≥1), değilse 0. $extra: eşiğe eklenen pay (ön tahsisten SONRA kendi kaydımız da sayıldığı için 1). */
function bf_locked_minutes(array $st, int $extra = 0): int
{
    $c = bf_conf(); $rem = 0; $now = time();
    if ($st['acct'] >= $c['acct'] + $extra) $rem = max($rem, $st['acct_first'] + $c['window'] - $now);
    if ($st['all'] >= $c['all'] + $extra) $rem = max($rem, $st['all_first'] + $c['window'] - $now);
    if ($st['ip'] >= $c['ip'] + $extra) $rem = max($rem, $st['ip_first'] + $c['window'] - $now);
    return $rem > 0 ? (int)ceil($rem / 60) : 0;
}
function bf_need_captcha(array $st): bool { $n = bf_conf()['captcha_after']; return $n > 0 && ($st['acct'] >= $n || $st['all'] >= $n || $st['ip'] >= $n); }
function bf_message(int $minutes): string { return __n('Çok fazla başarısız deneme yapıldı. Güvenliğiniz için yaklaşık {n} dakika bekleyip tekrar deneyin.', 'Çok fazla başarısız deneme yapıldı. Güvenliğiniz için yaklaşık {n} dakika bekleyip tekrar deneyin.', $minutes); }
/** Başarısız deneme kaydı ekler; kayıt kimliğini döner. */
function bf_fail(string $ip, string $key): int
{
    q('INSERT INTO login_attempts (ip,login,created_at) VALUES (?,?,?)', [mb_substr($ip, 0, 45), $key, time()]);
    $id = (int)db()->lastInsertId();
    if (random_int(1, 150) === 1) q('DELETE FROM login_attempts WHERE created_at<?', [time() - 3 * 86400]);
    return $id;
}
function bf_refund(int $id): void { if ($id > 0) q('DELETE FROM login_attempts WHERE id=?', [$id]); }
/**
 * Deneme hakkını parola bakılmadan ÖNCE ayırır (kayıt eklenir, sonra sayılır): paralel isteklerle eşik aşılamaz.
 * Kilitliyse kayıt eklenmez (kilit uzamaz). Parola doğruysa çağıran bf_success()/bf_refund() ile geri alır.
 * Döner: [kayıt kimliği, kilit dakikası (0 = devam)].
 */
function bf_charge(string $ip, string $key): array
{
    if ($m = bf_locked_minutes(bf_state($ip, $key))) return [0, $m];
    $id = bf_fail($ip, $key);
    if ($m = bf_locked_minutes(bf_state($ip, $key), 1)) { bf_refund($id); return [0, $m]; }       // aynı anda gelen başka istekler hakkı tüketti
    return [$id, 0];
}
/** Başarılı girişte yalnızca o hesabın sayacı sıfırlanır (saldırgan kendi hesabıyla başkasının sayacını silemez). */
function bf_success(string $key): void { q('DELETE FROM login_attempts WHERE login=?', [$key]); }

// ---- yönetim paneli için
/** Şu an kilitli olanlar: adresler, (hesap + adres) çiftleri, hesaplar (tüm adreslerden toplam). */
function bf_locked_now(): array
{
    $c = bf_conf(); $since = time() - $c['window'];
    return ['ip' => all('SELECT ip, COUNT(*) n, MAX(created_at) last_at FROM login_attempts WHERE created_at>? GROUP BY ip HAVING n>=? ORDER BY n DESC LIMIT 50', [$since, $c['ip']]),
            'pair' => all('SELECT login k, ip, COUNT(*) n, MAX(created_at) last_at FROM login_attempts WHERE created_at>? GROUP BY login, ip HAVING n>=? ORDER BY n DESC LIMIT 50', [$since, $c['acct']]),
            'acct' => all('SELECT login k, COUNT(*) n, MAX(created_at) last_at FROM login_attempts WHERE created_at>? GROUP BY login HAVING n>=? ORDER BY n DESC LIMIT 50', [$since, $c['all']])];
}
function bf_top_ips(int $hours = 24, int $limit = 15): array
{
    return all('SELECT ip, COUNT(*) n, COUNT(DISTINCT login) hesap, MAX(created_at) last_at FROM login_attempts WHERE created_at>? GROUP BY ip ORDER BY n DESC LIMIT ' . (int)$limit, [time() - $hours * 3600]);
}
function bf_recent(int $limit = 100): array { return all('SELECT * FROM login_attempts ORDER BY id DESC LIMIT ' . (int)$limit); }
/** Sayaç anahtarını okunur etikete çevirir: 'u:12' → Ad (#12); 'n:ad' → ad. */
function bf_label(string $k): string
{
    if (preg_match('~^(?:u:|#)(\d+)$~', $k, $m)) { $u = one('SELECT username FROM users WHERE id=?', [(int)$m[1]]); return $u ? $u['username'] . ' (#' . $m[1] . ')' : '#' . $m[1]; }
    return str_starts_with($k, 'n:') ? substr($k, 2) : $k;
}
