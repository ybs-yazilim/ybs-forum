<?php
declare(strict_types=1);
/**
 * E-POSTA ÇEKİRDEĞİ — kuyruk, kategori/öncelik, SAATLİK SINIR (kayan 60 dk), adil sıra, gönderim anı denetimleri (engel listesi + rıza), SMTP gönderimi
 * (bağlantı yeniden kullanımı, artan beklemeyle yeniden deneme, kalıcı RCPT hatasında anında engel), imzalı Message-ID, abonelik belirteçleri ve çift onaylı yeniden abonelik.
 * Engel listesi sözleşmesi app/lib/suppress.php'dedir (4 değişmez kural) — bu dosya onun ÜZERİNE kurulur, kuralları değiştirmez.
 *
 * Akış: istek sırasında queue_mail() yalnız kuyruğa yazar; `php tools/mail_worker.php` (cron, her dakika) ya da yönetimdeki «Şimdi gönder» process_mail_queue() ile işler.
 *   · SINIR DIŞI kategoriler (verification, reset, pm, test): her zaman, öncelikli, sınırsız.
 *   · SINIRA DAHİL: reply, alert ve tüm pazarlama/bilgilendirme (welcome, birthday, digest, reengage, news, anniversary). Öncelik: reply > alert > welcome > birthday > digest > reengage > news > anniversary.
 *     Pazarlama payı sınırın (100 − mail_reserve_pct)'i kadardır; kalanı yanıt/uyarı bildirimlerine ayrılır (kampanya sağanağı yanıt e-postalarını aç bırakmasın).
 *   · Aynı kategorideki kampanyalar sırayla (round-robin) seçilir: tek kampanya diğerlerini aç bırakmaz. Sınır dolunca kalanlar kuyrukta BEKLER (hata sayılmaz).
 * Güvenlik: alıcı adresi/ad/konu/başlık değerleri tek satırdır (CR/LF enjeksiyonu yok); TLS doğrulaması her zaman açık; parola hiçbir yere yazılmaz.
 *
 * Başlıca işlevler: queue_mail($to,$ad,$konu,$gövde,$opt) · process_mail_queue($sınır,$opt) · notify_email() · mail_news_state() · mail_resubscribe_request(int $uid)
 *   · mail_token_make()/mail_token_parse() · mail_message_id() · mail_budget() · mail_status_kind() (mail_smtp.php) · bounce_* (bounce.php)
 */
require_once __DIR__ . '/mail_smtp.php';
require_once __DIR__ . '/mail_tpl.php';

// ================================================================ 1) ayarlar ve kimlik
/** Posta ayarlarının varsayılanları (yönetimde Ayarlar → E-posta / Geri dönen postalar). CLI işçileri şema süzgecini yüklemediği için varsayılan burada da durur. */
function mail_defaults(): array
{
    return [
        'mail_hourly_limit' => '150', 'mail_reserve_pct' => '20', 'mail_queue_batch' => '20', 'mail_pause_ms' => '300', 'mail_pacing' => '1', 'mail_retry_minutes' => '5,15,60,240',
        'mail_reply_window' => '15', 'mail_reply_per_day' => '12', 'mail_reply_to' => '', 'mail_bounce_address' => '', 'mail_verp' => '0',
        'mail_brand_color' => '#2577b1', 'mail_logo_url' => '', 'mail_company_address' => '',
        'dkim_enabled' => '0', 'dkim_selector' => 'ybs', 'dkim_domain' => '',
        'bounce_enabled' => '0', 'bounce_protocol' => 'imap', 'bounce_host' => '', 'bounce_port' => '993', 'bounce_secure' => 'ssl', 'bounce_user' => '', 'bounce_folder' => 'INBOX',
        'bounce_after' => 'move', 'bounce_done_folder' => 'İşlendi',                        // i18n-ok: IMAP klasör adı (veri)
        'bounce_max_run' => '100', 'bounce_max_kb' => '512', 'bounce_unsigned' => 'dsn',
    ];
}
function mail_cfg(string $k): string { return (string)setting($k, mail_defaults()[$k] ?? ''); }
function mail_int(string $k, int $min, int $max): int { return max($min, min($max, (int)mail_cfg($k))); }
function mail_site_url(): string { return function_exists('site_url') ? site_url() : rtrim((string)(setting('board_url') ?: cfg('base_url')), '/'); }
/** Forumun gizli anahtarı (app_secret). Posta imzaları bundan TÜRETİLEN ayrı bir anahtarla atılır (alan ayrımı: başka amaçla üretilmiş imza burada geçmez). */
function mail_secret(): string
{
    if (function_exists('app_secret')) return app_secret();
    $s = (string)setting('app_secret', ''); if (strlen($s) < 32) { $s = bin2hex(random_bytes(32)); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['app_secret', $s]); }
    return $s;
}
function mail_key(): string { static $k = null; return $k ??= hash_hmac('sha256', 'ybs-eposta-v1', mail_secret()); }
function mail_from_addr(): string
{
    $f = trim((string)preg_replace('~[\x00-\x20<>",;\\\\]+~', '', (string)setting('mail_from')));          // GÜVENLİK: gönderen adresi CR/LF içeremez
    return $f !== '' ? $f : 'noreply@' . (parse_url(mail_site_url(), PHP_URL_HOST) ?: 'localhost');
}
function mail_domain(): string { $a = mail_from_addr(); $p = strrpos($a, '@'); return $p === false ? 'localhost' : strtolower(substr($a, $p + 1)); }
/** Zarf göndereni (MAIL FROM) = «Geri dönen posta adresi»; boşsa gönderen adresi. */
function mail_bounce_addr(): string
{
    $b = trim((string)preg_replace('~[\x00-\x20<>",;\\\\]+~', '', mail_cfg('mail_bounce_address')));
    return $b !== '' && str_contains($b, '@') ? $b : mail_from_addr();
}
/** Bilinen kuyruk kaydı için zarf göndereni: «VERP» açıksa yerel kısma imzalı kuyruk kimliği eklenir (ad+q123.imza@alan) — geri dönen posta doğrudan bu kayda bağlanır. */
function mail_envelope_from(int $qid): string
{
    $a = mail_bounce_addr();
    if (mail_cfg('mail_verp') !== '1' || !preg_match('~^([^@+]+)(?:\+[^@]*)?@(.+)$~', $a, $m)) return $a;
    return $m[1] . '+q' . $qid . '.' . mail_mid_sig($qid) . '@' . $m[2];
}

// ================================================================ 2) kategoriler
/** kod => [etiket, öncelik (küçük = önce), sınırdan muaf, pazarlama/bilgilendirme (açık rıza ister), bayatlama saati (0 = yok)] */
function mail_categories(): array
{
    static $c = null;
    return $c ??= [
        'verification' => [N_('Doğrulama'), 1, true, false, 0],
        'reset'        => [N_('Parola / hesap güvenliği'), 1, true, false, 0],
        'test'         => [N_('Sınama'), 2, true, false, 0],
        'pm'           => [N_('Özel mesaj'), 3, true, false, 0],
        'reply'        => [N_('Yanıt bildirimi'), 10, false, false, 0],
        'alert'        => [N_('Uyarı / bildirim'), 20, false, false, 0],
        'welcome'      => [N_('Hoş geldin dizisi'), 30, false, true, 120],
        'birthday'     => [N_('Doğum günü'), 40, false, true, 48],
        'digest'       => [N_('Aylık özet'), 50, false, true, 168],
        'reengage'     => [N_('Yeniden kazanım'), 60, false, true, 336],
        'news'         => [N_('Bülten / duyuru'), 70, false, true, 336],
        'consent'      => [N_('E-posta izni isteği'), 75, false, true, 168],     // tek seferlik izin sorusu; rıza şartı yalnız eklentinin 9008 numaralı kampanyasında kalkar
        'anniversary'  => [N_('Yıl dönümü'), 80, false, true, 48],
    ];
}
/** 'exempt' (sınır dışı) | 'limited' (sınıra dahil) | 'marketing' (pazarlama/bilgilendirme) kategori kodları. */
function mail_cat_list(string $kind): array
{
    $o = [];
    foreach (mail_categories() as $k => $c) if ($kind === 'exempt' ? $c[2] : ($kind === 'limited' ? !$c[2] : ($kind === 'marketing' && $c[3]))) $o[] = $k;
    return $o;
}
function mail_cat_marketing(string $c): bool { return (mail_categories()[$c][3] ?? false) === true; }
function mail_cat_exempt(string $c): bool { return (mail_categories()[$c][2] ?? false) === true; }
function mail_cat_label(string $c): string { return isset(mail_categories()[$c]) ? __(mail_categories()[$c][0]) : $c; }
/** Kategori verilmemiş eski çağrılar için güvenli tahmin: dilden bağımsız bağlantı desenlerine bakar (doğrulama/parola sıfırlama sınırsız kalsın); bilinmeyen = 'alert' (sınıra dahil, güvenli taraf). */
function mail_guess_category(string $body): string
{
    if (preg_match('~/(?:dogrula|hesap/eposta-dogrula)/[a-f0-9]{32,64}/~', $body)) return 'verification';
    if (preg_match('~/parola-sifirla/[a-f0-9]{32,64}/~', $body)) return 'reset';
    return 'alert';
}

// ================================================================ 3) kuyruk
const MAIL_CANCELLED = 99;         // tries değeri: iptal edilmiş kayıt (hata ≥5 ile karışmasın diye ayrı)
/**
 * İletiyi kuyruğa yazar; kuyruk numarasını döner (reddedilirse 0). İMZA GERİYE UYUMLU; $opt: category (beyaz liste), user_id, campaign_id, not_before (unix), html (yalnız İÇERİK HTML'i; üst/alt bilgi otomatik eklenir).
 * GÜVENLİK: alıcı adresinde CR/LF/boşluk/<>"',; olamaz; ad/konudaki denetim karakterleri temizlenir.
 */
function queue_mail(string $to, string $name, string $subject, string $body, array $opt = []): int
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('~[\x00-\x20<>",;\\\\]~', $to) || strlen($to) > 190) return 0;
    $clean = fn(string $s): string => trim((string)preg_replace('~[\x00-\x1f\x7f]+~', ' ', $s));
    $cats = mail_categories(); $cat = (string)($opt['category'] ?? ''); if (!isset($cats[$cat])) $cat = mail_guess_category($body);
    $row = ['to_email' => $to, 'to_name' => mb_substr($clean($name), 0, 80), 'subject' => mb_substr($clean($subject), 0, 200), 'body' => $body, 'created_at' => time(),
            'category' => $cat, 'priority' => $cats[$cat][1], 'not_before' => max(0, (int)($opt['not_before'] ?? 0)), 'user_id' => max(0, (int)($opt['user_id'] ?? 0)), 'campaign_id' => max(0, (int)($opt['campaign_id'] ?? 0))];
    if (isset($opt['html']) && is_string($opt['html']) && $opt['html'] !== '') $row['html'] = $opt['html'];
    return insert('mail_queue', $row);
}
/** İptal kodu → okunur metin (çeviriye açık). Kod dilden bağımsızdır (günlükte «iptal: kod · metin» saklanır; sınamalar kodlara bakar). */
function mail_cancel_text(string $code): string
{
    [$k, $x] = array_pad(explode(':', $code, 2), 2, '');
    return match ($k) {
        'adres' => __('Geçersiz adres'), 'uye' => __('Üye bulunamadı'), 'riza' => __('Bülten rızası yok'), 'engel' => __('Adres engel listesinde ({neden})', ['neden' => $x]), 'etkin' => __('Üye etkin değil'),
        'okundu' => __('Üye konuyu zaten okudu'), 'bayat' => __('Zamanında gönderilemedi (süresi geçti)'), 'sessiz' => __('Üye konuyu sessize aldı'), 'yonetici' => __('Yönetici iptal etti'), 'sunset' => __('Üye uzun süredir giriş yapmıyor (sunset)'), 'durdur' => __('Kampanyalar durduruldu (ana şalter kapalı)'), 'gizlilik' => __('Üye doğum günü paylaşımını kapattı'), 'karar' => __('Üye bu arada e-posta iznine karar verdi'),
        default => $code,
    };
}
/** Kaydı gönderilmeden iptal eder (kuyrukta durur ama bir daha seçilmez; yönetimde «İptal edilmiş» görünür). $code: adres|uye|riza|engel:<neden>|etkin|okundu|bayat|sessiz|yonetici|sunset… */
function mail_queue_cancel(int $id, string $code): void
{
    q('UPDATE mail_queue SET tries=?, error=? WHERE id=? AND sent_at=0', [MAIL_CANCELLED, mb_substr('iptal: ' . $code . ' · ' . mail_cancel_text($code), 0, 250), $id]);
    if (in_array(explode(':', $code, 2)[0], ['okundu', 'bayat'], true)) q('UPDATE reply_notice SET queue_id=0 WHERE queue_id=? AND notified_at=0', [$id]);
}
/** Kuyruk özeti: bekleyen / bekleme zamanı gelmemiş / gönderilen / başarısız / iptal. */
function mail_queue_counts(): array
{
    $now = time(); $c = fn(string $w, array $p = []) => (int)val("SELECT COUNT(*) FROM mail_queue WHERE $w", $p);
    return ['due' => $c('sent_at=0 AND tries<5 AND not_before<=?', [$now]), 'later' => $c('sent_at=0 AND tries<5 AND not_before>?', [$now]), 'sent' => $c('sent_at>0'),
            'failed' => $c('sent_at=0 AND tries>=5 AND tries<?', [MAIL_CANCELLED]), 'cancelled' => $c('sent_at=0 AND tries>=?', [MAIL_CANCELLED])];
}

// ================================================================ 4) imzalı kimlikler ve belirteçler
function mail_b64u(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function mail_b64u_dec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/'), true); }
/** Kuyruk kaydının imzası (12 hex): Message-ID ve VERP bunu taşır → sahte geri dönen posta bir üyeyi etkileyemez. */
function mail_mid_sig(int $qid): string { return substr(hash_hmac('sha256', 'mid|' . $qid, mail_key()), 0, 12); }
function mail_message_id(int $qid): string { return '<q' . $qid . '.' . mail_mid_sig($qid) . '@' . mail_domain() . '>'; }
/** Metindeki (başlıklar, geri dönen ileti gövdesi, VERP adresi) İMZASI DOĞRU kuyruk kimliklerini döner: [qid, …]. Eşleşmeyen/sahte imzalar yok sayılır. */
function mail_mid_find(string $text): array
{
    $out = [];
    if (preg_match_all('~\bq(\d{1,10})\.([a-f0-9]{12})(?=[@>"\s;,)]|$)~i', $text, $m, PREG_SET_ORDER))
        foreach ($m as $x) if (hash_equals(mail_mid_sig((int)$x[1]), strtolower($x[2]))) $out[(int)$x[1]] = true;
    return array_keys($out);
}
const MAIL_SCOPE_RE = '~^(?:news|all|reply|resub|consent|m\d{1,9})$~';
const MAIL_CONSENT_TTL = 60 * 86400;      // izin isteği bağlantısının geçerlilik süresi
/** İmzalı belirteç: base64url(üye.kapsam.zaman.kampanya.ek) + '.' + HMAC-SHA256 (kısaltılmış). Adres belirteçte YOK; sıralı/tahmin edilebilir değer yok. */
function mail_token_make(int $uid, string $scope, int $cid = 0, string $x = '', int $ts = 0): string
{
    $b = mail_b64u($uid . '.' . $scope . '.' . ($ts ?: time()) . '.' . $cid . '.' . preg_replace('~[^a-f0-9]~', '', strtolower($x)));
    return $b . '.' . substr(mail_b64u(hash_hmac('sha256', 'tok|' . $b, mail_key(), true)), 0, 22);
}
/** Belirteci doğrular. Döner: ['uid','scope','ts','cid','x'] ya da null (imza/biçim/süre geçersiz). 'resub' belirteci 72 saat, 'consent' (izin isteği) 60 gün geçerlidir; çıkış belirteçleri süresizdir. */
function mail_token_parse(string $tok): ?array
{
    if (strlen($tok) > 200 || !preg_match('~^([A-Za-z0-9_-]{8,120})\.([A-Za-z0-9_-]{22})$~', $tok, $m)) return null;
    if (!hash_equals(substr(mail_b64u(hash_hmac('sha256', 'tok|' . $m[1], mail_key(), true)), 0, 22), $m[2])) return null;
    $p = explode('.', mail_b64u_dec($m[1]));
    if (count($p) !== 5 || !ctype_digit($p[0]) || !preg_match(MAIL_SCOPE_RE, $p[1]) || !ctype_digit($p[2]) || !ctype_digit($p[3]) || !preg_match('~^[a-f0-9]{0,16}$~', $p[4])) return null;
    $t = ['uid' => (int)$p[0], 'scope' => $p[1], 'ts' => (int)$p[2], 'cid' => (int)$p[3], 'x' => $p[4]];
    if ($t['uid'] <= 0 || ($t['scope'] === 'resub' && time() - $t['ts'] > 72 * 3600) || ($t['scope'] === 'consent' && time() - $t['ts'] > MAIL_CONSENT_TTL)) return null;
    return $t;
}
function mail_unsub_url(int $uid, string $scope, int $cid = 0): string { return mail_site_url() . '/eposta/cik/' . mail_token_make($uid, $scope, $cid) . '/'; }
function mail_mute_url(int $uid, int $tid): string { return mail_site_url() . '/eposta/sessiz/' . mail_token_make($uid, 'm' . $tid) . '/'; }
function mail_mask_email(string $e): string
{
    [$l, $d] = array_pad(explode('@', $e, 2), 2, '');
    $mk = fn(string $s) => mb_substr($s, 0, 1) . str_repeat('*', max(1, min(5, mb_strlen($s) - 1)));
    return $mk($l) . '@' . ($d !== '' ? $mk(explode('.', $d)[0]) . (str_contains($d, '.') ? '.' . implode('.', array_slice(explode('.', $d), 1)) : '') : '');
}
/** Abonelik olay günlüğü (çıkış oranı için). */
function mail_event(string $type, int $uid, int $cid = 0, string $scope = ''): void
{
    try { insert('mail_events', ['created_at' => time(), 'type' => mb_substr($type, 0, 16), 'user_id' => $uid, 'campaign_id' => $cid, 'scope' => mb_substr($scope, 0, 16)]); } catch (Throwable) { }
}
/**
 * Çıkışı uygular (bağlantı/RFC 8058 tek-tık/mailto ortak). $scope: news (yalnız bülten) · all (bülten + tüm bildirim e-postaları) · reply (yalnız yanıt/alıntı bildirimleri).
 * Engel listesine yalnız EKLER (mail_suppress_add; kural 1). Döner: [bool, adres|'' ].
 */
function mail_apply_unsub(int $uid, string $scope, int $cid = 0, string $src = 'link'): array
{
    $u = one('SELECT id,email FROM users WHERE id=?', [$uid]); if (!$u) return [false, ''];
    if (in_array($scope, ['news', 'all'], true)) mail_suppress_add((string)$u['email'], 'unsubscribed', $src, $uid);
    if ($scope === 'all') foreach (['notify_email_reply', 'notify_email_quote', 'notify_email_pm'] as $k) user_pref_set($uid, $k, '0');
    if ($scope === 'reply') foreach (['notify_email_reply', 'notify_email_quote'] as $k) user_pref_set($uid, $k, '0');
    mail_event('unsub', $uid, $cid, $scope);
    return [true, (string)$u['email']];
}
/** Bülten durumu (Hesap → Tercihler): on = rıza VAR ve adres engelli DEĞİL; suppressed = engel nedeni; pending = son 72 saatte onay e-postası gönderildi. Taze okunur. */
function mail_news_state(int $uid): array
{
    $u = one('SELECT id,email FROM users WHERE id=?', [$uid]);
    $pref = (string)val("SELECT v FROM user_prefs WHERE user_id=? AND k='mail_news'", [$uid]) === '1';
    $sup = $u ? mail_suppressed((string)$u['email']) : null;
    $pend = (int)val("SELECT v FROM user_prefs WHERE user_id=? AND k='mail_news_pending'", [$uid]);
    return ['on' => $pref && $sup === null, 'pref' => $pref, 'suppressed' => $sup ? (string)$sup['reason'] : null, 'pending' => $sup !== null && $pend > time() - 72 * 3600];
}
/** Açık rıza kaydı: değer + zaman damgası + kaynak (kayit | kayit-sosyal | hesap | cift-onay | izin-istegi | xf-aktarim). */
function mail_consent_set(int $uid, string $src): void
{
    user_pref_set($uid, 'mail_news', '1'); user_pref_set($uid, 'mail_news_at', (string)time()); user_pref_set($uid, 'mail_news_src', mb_substr($src, 0, 20)); user_pref_set($uid, 'mail_news_pending', '0');
}
/**
 * Üye bülteni (yeniden) açmak istiyor — YALNIZ üyenin kendi eylemi. Adres engelli DEĞİLSE rıza hemen yazılır; engelliyse ÇİFT ONAY: adrese imzalı bağlantı gider,
 * üye GİRİŞ YAPMIŞKEN tıklayıp onaylayınca engel kalkar (mail_suppress_remove) ve rıza açılır. Günde en çok 3 istek.
 * @return array{0:bool,1:string} [başarı, kullanıcıya gösterilecek ileti]
 */
function mail_resubscribe_request(int $uid): array
{
    $u = one('SELECT * FROM users WHERE id=?', [$uid]);
    if (!$u || $u['state'] !== 'valid' || !mail_valid_syntax((string)$u['email'])) return [false, __('Bu hesap için bülten açılamıyor.')];
    if (mail_suppressed((string)$u['email']) === null) { mail_consent_set($uid, 'hesap'); return [true, __('Bülten e-postaları açıldı.')]; }
    if (!rate_limit('resub:' . $uid, 3, 86400)) return [false, __('Bugün çok fazla istek gönderildi; lütfen yarın tekrar deneyin.')];
    $tok = mail_token_make($uid, 'resub', 0, substr(hash('sha256', mail_norm((string)$u['email'])), 0, 10));
    $url = mail_site_url() . '/eposta/yeniden/' . $tok . '/';
    [$subj, $text, $html] = __in(lang_of_user($uid), fn() => mail_tpl_resub((string)$u['username'], $url));
    queue_mail((string)$u['email'], (string)$u['username'], $subj, $text, ['category' => 'verification', 'user_id' => $uid, 'html' => $html]);
    user_pref_set($uid, 'mail_news_pending', (string)time());
    @process_mail_queue(3);
    return [true, __('Onay bağlantısı {adres} adresine gönderildi. Bağlantıya tıkladığınızda bülten e-postaları yeniden açılır.', ['adres' => mail_mask_email((string)$u['email'])])];
}
/** Çift onay: bağlantıya tıklayan oturumdaki üye belirteçteki üye ise engel kalkar ve rıza açılır. Döner: [bool, ileti]. */
function mail_resubscribe_confirm(int $uid, string $x): array
{
    $u = one('SELECT * FROM users WHERE id=?', [$uid]);
    if (!$u || $u['state'] !== 'valid' || !hash_equals(substr(hash('sha256', mail_norm((string)$u['email'])), 0, 10), $x)) return [false, __('Bu bağlantı artık geçerli değil. Hesap → Tercihler sayfasından yeniden isteyin.')];
    mail_suppress_remove((string)$u['email'], 'kendisi-cift-onay');
    mail_consent_set($uid, 'cift-onay'); mail_event('resub', $uid, 0, 'cift-onay');
    return [true, __('Bülten e-postaları yeniden açıldı.')];
}
/** İzin isteği e-postasındaki imzalı onay bağlantısı: üyeye ve o anki e-posta adresine bağlıdır, 60 gün geçerlidir. */
function mail_consent_url(int $uid, string $email, int $cid = 0): string
{
    return mail_site_url() . '/eposta/izin/' . mail_token_make($uid, 'consent', $cid, substr(hash('sha256', mail_norm($email)), 0, 10)) . '/';
}
/** Belirtecin üyesi hâlâ geçerli mi? (etkin, yasaksız, adresi değişmemiş) → users satırı, değilse null. */
function mail_consent_member(int $uid, string $x): ?array
{
    $u = one('SELECT * FROM users WHERE id=?', [$uid]);
    return $u && $u['state'] === 'valid' && empty($u['is_banned']) && hash_equals(substr(hash('sha256', mail_norm((string)$u['email'])), 0, 10), $x) ? $u : null;
}
/**
 * İzin isteğine verilen yanıt (üyenin kendi eylemi). «Evet» → açık rıza (kaynak izin-istegi); «Hayır» → mail_news='0' (bir daha sorulmaz, kampanya gitmez).
 * Engel listesindeki adreste bu bağlantı engeli KALDIRMAZ (yalnız Hesap → Tercihler'deki çift onay kaldırır). Döner: [bool, ileti].
 * @return array{0:bool,1:string}
 */
function mail_consent_answer(array $u, bool $yes, int $cid = 0): array
{
    $uid = (int)$u['id'];
    if ($yes && mail_suppressed((string)$u['email']) !== null) return [false, __('Bu adres daha önce e-postalardan çıkarılmış ya da teslim edilemiyor. Yeniden açmak için giriş yapıp Hesap → Tercihler sayfasını kullanın.')];
    if ($yes) mail_consent_set($uid, 'izin-istegi'); else user_pref_set($uid, 'mail_news', '0');
    user_pref_set($uid, 'mail_news_asked', (string)time()); mail_event('consent', $uid, $cid, $yes ? 'evet' : 'hayir');
    return [true, $yes ? __('Teşekkürler! Bülten ve duyuru e-postaları açıldı. İstediğiniz zaman Hesap → Tercihler sayfasından kapatabilirsiniz.') : __('Tamam, size bu tür e-posta göndermeyeceğiz. Fikrinizi değiştirirseniz Hesap → Tercihler sayfasından açabilirsiniz.')];
}

// ================================================================ 5) tercihler ve bildirimler
/** Kullanıcı tercihi (hesap ayarları): yoksa yönetimdeki varsayılan. */
function user_pref(int $uid, string $key, ?string $default = null): string
{
    static $c = [];
    if (!isset($c[$uid])) { $c[$uid] = []; foreach (all('SELECT k,v FROM user_prefs WHERE user_id=?', [$uid]) as $r) $c[$uid][$r['k']] = $r['v']; }
    return $c[$uid][$key] ?? ($default ?? setting($key));
}
function user_pref_set(int $uid, string $key, string $val): void { q('REPLACE INTO user_prefs (user_id,k,v) VALUES (?,?,?)', [$uid, $key, $val]); }

/**
 * Bildirimin e-postasını (kullanıcı izin verdiyse) kuyruğa yazar. $opt: category (verilmezse tercih anahtarından: reply/quote → reply, pm → pm), html.
 * Metin ALICININ dilinde üretilmiş olmalıdır (çağıran __in(lang_of_user($uid), …) kullanır) — yeni kodda mail_notify_*() işlevlerini kullanın.
 */
function notify_email(int $uid, string $prefKey, string $subject, string $body, array $opt = []): void
{
    if (setting('mail_enabled') !== '1' && !cfg('debug')) return;
    $u = one('SELECT id,username,email,state FROM users WHERE id=?', [$uid]);
    if (!$u || $u['email'] === '' || $u['state'] !== 'valid' || user_pref($uid, $prefKey) !== '1') return;
    $cat = (string)($opt['category'] ?? ['notify_email_reply' => 'reply', 'notify_email_quote' => 'reply', 'notify_email_pm' => 'pm'][$prefKey] ?? 'alert');
    queue_mail($u['email'], $u['username'], $subject, $body, ['category' => $cat, 'user_id' => (int)$u['id']] + $opt);
}

// ================================================================ 6) durum, kilit, bütçe
function mail_state(): array
{
    $j = json_decode((string)val("SELECT v FROM settings WHERE k='mail_state'"), true);
    return is_array($j) ? $j : [];
}
function mail_state_set(array $patch): void
{
    $s = $patch + mail_state();
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['mail_state', json_encode($s, JSON_UNESCAPED_UNICODE)]);
}
/** İşçi kilidi: aynı anda tek gönderici (cron üst üste binmesin). Döner: kaynak | true (kilit dosyası yazılamıyor, kilitsiz sürer) | null (başka işlem çalışıyor). */
function mail_lock()
{
    $f = rtrim((string)cfg('storage'), '/') . '/mail_worker.lock';
    $fh = @fopen($f, 'c'); if (!$fh) return true;
    if (!@flock($fh, LOCK_EX | LOCK_NB)) { fclose($fh); return null; }
    @chmod($f, 0640);
    return $fh;
}
/** Kayan 60 dk penceresindeki gönderim bütçesi (sent_at'e göre). Muaf kategoriler sayılmaz. left_mkt: pazarlama payından kalan. */
function mail_budget(int $now = 0): array
{
    $now = $now ?: time(); $limit = mail_int('mail_hourly_limit', 1, 100000);
    $ex = mail_cat_list('exempt'); $mk = mail_cat_list('marketing'); $usedAll = 0; $usedMkt = 0;
    foreach (all('SELECT category, COUNT(*) c FROM mail_queue WHERE sent_at>? GROUP BY category', [$now - 3600]) as $r) {
        if (in_array($r['category'], $ex, true)) continue;
        $usedAll += (int)$r['c']; if (in_array($r['category'], $mk, true)) $usedMkt += (int)$r['c'];
    }
    $mktCap = (int)floor($limit * (100 - mail_int('mail_reserve_pct', 0, 90)) / 100);
    return ['limit' => $limit, 'used_all' => $usedAll, 'left_all' => max(0, $limit - $usedAll), 'mkt_cap' => $mktCap, 'used_mkt' => $usedMkt, 'left_mkt' => max(0, min($limit - $usedAll, $mktCap - $usedMkt))];
}
/** Bu saatten (içinde bulunulan 60 dk) sonra gönderilebilecek en erken an (pencere kayınca bir yer açılır) — yönetimde «sonraki hak» göstermek için. */
function mail_next_slot(int $now = 0): int
{
    $now = $now ?: time(); $limit = mail_int('mail_hourly_limit', 1, 100000); $ex = mail_cat_list('exempt');
    $ph = implode(',', array_fill(0, count($ex), '?'));
    $rows = all("SELECT sent_at FROM mail_queue WHERE sent_at>? AND category NOT IN ($ph) ORDER BY sent_at DESC LIMIT " . (int)$limit, array_merge([$now - 3600], $ex));
    return count($rows) >= $limit ? (int)end($rows)['sent_at'] + 3600 : $now;
}

// ================================================================ 7) seçim: öncelik + adil sıra
/** Satır listelerini sırayla (her listeden bir) birleştirir, en çok $n öğe. */
function mail_interleave(array $lists, int $n): array
{
    $out = []; $i = 0;
    while (count($out) < $n) {
        $any = false;
        foreach ($lists as $l) if (isset($l[$i])) { $out[] = $l[$i]; $any = true; if (count($out) >= $n) break; }
        if (!$any) break; $i++;
    }
    return $out;
}
/**
 * Gönderilecek satırlar: önce sınır dışı kategoriler (öncelik sırasıyla), sonra sınıra dahil olanlar ÖNCELİK SIRASIYLA (reply > alert > welcome > …);
 * aynı kategorideki kampanyalar dönüşümlü (adil). Bütçeyi ($b) aşmaz.
 */
function mail_pick(int $now, int $n, array $b, string $like = ""): array
{
    $lk = $like !== "" ? " AND to_email LIKE ?" : ""; $lp = $like !== "" ? [$like] : [];       // $like: yalnız sınama için (yalnız bu alıcı kalıbını işle)
    $ex = mail_cat_list('exempt'); $lim = mail_cat_list('limited'); $pe = implode(',', array_fill(0, count($ex), '?')); $pl = implode(',', array_fill(0, count($lim), '?'));
    $rows = all("SELECT * FROM mail_queue WHERE sent_at=0 AND tries<5 AND not_before<=? AND category IN ($pe)$lk ORDER BY priority, id LIMIT " . (int)$n, array_merge([$now], $ex, $lp));
    $allow = min($n - count($rows), $b['left_all']); $mktLeft = $b['left_mkt'];
    if ($allow <= 0) return $rows;
    $groups = all("SELECT category, campaign_id FROM mail_queue WHERE sent_at=0 AND tries<5 AND not_before<=? AND category IN ($pl)$lk GROUP BY category, campaign_id ORDER BY MIN(id)", array_merge([$now], $lim, $lp));
    $byCat = []; foreach ($groups as $g) $byCat[$g['category']][] = (int)$g['campaign_id'];
    uksort($byCat, fn($a, $c) => (mail_categories()[$a][1] ?? 99) <=> (mail_categories()[$c][1] ?? 99));
    foreach ($byCat as $cat => $camps) {
        if ($allow <= 0) break;
        $cap = mail_cat_marketing($cat) ? min($allow, $mktLeft) : $allow; if ($cap <= 0) continue;
        $lists = []; foreach ($camps as $cid) $lists[] = all('SELECT * FROM mail_queue WHERE sent_at=0 AND tries<5 AND not_before<=? AND category=? AND campaign_id=?' . $lk . ' ORDER BY id LIMIT ' . (int)$cap, array_merge([$now, $cat, $cid], $lp));
        foreach (mail_interleave($lists, $cap) as $r) { $rows[] = $r; $allow--; if (mail_cat_marketing($cat)) $mktLeft--; }
    }
    return $rows;
}
/** Sınır yüzünden bekleyen (zamanı gelmiş ama bütçe dolu) kayıt sayısı. */
function mail_waiting_count(int $now, string $like = ""): int
{
    $lim = mail_cat_list('limited'); $pl = implode(',', array_fill(0, count($lim), '?'));
    return (int)val("SELECT COUNT(*) FROM mail_queue WHERE sent_at=0 AND tries<5 AND not_before<=? AND category IN ($pl)" . ($like !== "" ? " AND to_email LIKE ?" : ""), array_merge([$now], $lim, $like !== "" ? [$like] : []));
}

// ================================================================ 8) gönderim anı denetimi ve ileti kurma
function mail_row_user(array $r): ?array
{
    if ((int)$r['user_id'] > 0) return one('SELECT * FROM users WHERE id=?', [(int)$r['user_id']]);
    return one('SELECT * FROM users WHERE email=? ORDER BY id LIMIT 1', [(string)$r['to_email']]);
}
/** Rıza dışındaki TÜM pazarlama koşulları sağlanıyor mu? (etkin üye, yasaksız, geçerli adres, bülteni AÇIKÇA KAPATMAMIŞ, ENGEL LİSTESİNDE DEĞİL). Yalnız eklentinin «tüm aktif üyeler» kipi (mail_consent_waived süzgeci) kullanır. */
function mail_marketing_blocked_only_by_consent(array $u): bool
{
    return ($u['state'] ?? '') === 'valid' && empty($u['is_banned']) && mail_valid_syntax((string)($u['email'] ?? '')) && user_pref((int)$u['id'], 'mail_news', '') !== '0' && mail_suppressed((string)$u['email']) === null;       // açıkça kapatmış (mail_news=0) üye rıza şartı kalksa da ASLA
}
/**
 * Gönderim ANINDA denetim: iptal nedeni (string) ya da null (gönder). Engel listesi kuralı (suppress.php kural 3): pazarlama → mail_marketing_ok(); işlemsel → mail_transactional_ok().
 * Doğrulama/sınama postası engeli yok sayar (adres düzeltilsin diye). Eklentiler 'mail_send_veto' süzgeciyle (satır, üye) iptal nedeni verebilir (ör. sunset).
 */
function mail_send_policy(array $r, ?array $u): ?string
{
    $cat = (string)$r['category']; $info = mail_categories()[$cat] ?? mail_categories()['alert'];
    if (!mail_valid_syntax((string)$r['to_email'])) return 'adres';
    if ($cat !== 'verification' && $cat !== 'test' && !mail_transactional_ok((string)$r['to_email'])) { $s = mail_suppressed((string)$r['to_email']); return 'engel:' . ($s['reason'] ?? 'bounce_hard'); }
    if ($info[3]) {                                                       // pazarlama / bilgilendirme
        if (!$u) return 'uye';
        if (!mail_marketing_ok($u) && !(apply_filters('mail_consent_waived', false, $r, $u) === true && mail_marketing_blocked_only_by_consent($u))) return (mail_suppressed((string)$u['email']) !== null) ? 'engel:' . mail_suppressed((string)$u['email'])['reason'] : 'riza';
    } elseif (in_array($cat, ['reply', 'alert', 'pm'], true) && $u && ($u['state'] !== 'valid' || !empty($u['is_banned']))) return 'etkin';
    if ($cat === 'reply' && ($why = mail_reply_check($r)) !== null) return $why;
    $v = apply_filters('mail_send_veto', null, $r, $u); if (is_string($v) && $v !== '') return $v;
    $stale = (int)$info[4] * 3600; $ref = max((int)$r['not_before'], (int)$r['created_at']);
    if ($stale > 0 && time() - $ref > $stale) return 'bayat';
    return null;
}
/** Satır için gönderilecek ham iletiyi kurar (alıcının dilinde). Döner: ['raw','mid','from','subject','text'] */
function mail_prepare(array $r, ?array $u): array
{
    $lang = $u ? lang_of_user((int)$u['id']) : (string)setting('lang_default', 'tr');
    return __in($lang, function () use ($r, $u) {
        $qid = (int)$r['id']; $cat = (string)$r['category']; $mkt = mail_cat_marketing($cat);
        $site = (string)setting('board_title'); $from = mail_from_addr();
        $unsub = ''; if ($u && ($mkt || $cat === 'reply')) $unsub = mail_unsub_url((int)$u['id'], $mkt ? 'news' : 'reply', (int)$r['campaign_id']);
        $ft = mail_footer($r, $u, $unsub);
        $text = rtrim((string)$r['body']) . "\n\n" . $ft['text'];
        $inner = (string)($r['html'] ?? '') !== '' ? (string)$r['html'] : mail_text_to_html((string)$r['body']);
        $html = mail_html_shell($inner, ['title' => (string)$r['subject'], 'footer' => $ft['html'], 'pre' => mb_substr(trim((string)preg_replace('~\s+~', ' ', (string)preg_replace('~https?://\S+~', '', (string)$r['body']))), 0, 110)]);
        $extra = ['X-Mailer' => 'YBS-Forum', 'Feedback-ID' => (int)$r['campaign_id'] . ':' . $cat . ':ybsforum:' . substr(md5(mail_domain()), 0, 8)];
        if ($mkt || $cat === 'reply') {
            $bounce = mail_bounce_addr(); $mailto = 'mailto:' . $bounce . '?subject=' . rawurlencode('unsubscribe ' . ($u ? mail_token_make((int)$u['id'], $mkt ? 'news' : 'reply', (int)$r['campaign_id']) : ''));
            if ($unsub !== '') { $extra['List-Unsubscribe'] = '<' . $unsub . '>, <' . $mailto . '>'; $extra['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click'; }
        }
        if ($mkt) $extra['Precedence'] = 'bulk'; else $extra['Auto-Submitted'] = 'auto-generated';
        $dkim = null;
        if (mail_cfg('dkim_enabled') === '1' && ($pk = (string)setting('dkim_private', '')) !== '') $dkim = ['domain' => mail_cfg('dkim_domain') !== '' ? mail_cfg('dkim_domain') : mail_domain(), 'selector' => mail_cfg('dkim_selector'), 'key' => $pk];
        $mid = mail_message_id($qid);
        $raw = mail_compose(['from' => $from, 'from_name' => (string)setting('mail_from_name'), 'to' => (string)$r['to_email'], 'to_name' => (string)$r['to_name'], 'reply_to' => filter_var(trim(mail_cfg('mail_reply_to')), FILTER_VALIDATE_EMAIL) ? trim(mail_cfg('mail_reply_to')) : '',
            'subject' => (string)$r['subject'], 'text' => $text, 'html' => $html, 'message_id' => $mid, 'date' => time(), 'extra' => $extra, 'dkim' => $dkim]);
        return ['raw' => $raw, 'mid' => $mid, 'from' => $from, 'subject' => (string)$r['subject'], 'text' => $text];
    });
}
/** E-posta KAPALIYKEN (yerel/kurulum öncesi): iletiyi gönderme, günlüğe yaz. GÜVENLİK: gövde (parola sıfırlama/doğrulama bağlantıları) yalnız hata ayıklama açıkken; dosya 0640. */
function mail_log_transport(array $r, array $msg): void
{
    $f = rtrim((string)cfg('storage'), '/') . '/posta_gunlugu.txt';
    $line = '[' . date('d/m/Y H:i') . "] (e-posta kapalı) {$r['to_email']} — {$msg['subject']}\n" . (cfg('debug') ? $msg['text'] . "\n" : '') . "\n---\n";       // i18n-ok: günlük satırı (veri)
    @file_put_contents($f, $line, FILE_APPEND); @chmod($f, 0640);
}
function mail_smtp_open()
{
    $host = trim((string)setting('smtp_host')); if ($host === '') return __('SMTP sunucusu tanımlı değil.');
    $sec = (string)setting('smtp_secure', 'tls');
    $s = new MailSmtp($host, (int)setting('smtp_port', '587'), in_array($sec, ['ssl', 'tls', 'none'], true) ? $sec : 'tls', (string)setting('smtp_user'), (string)setting('smtp_pass'), (string)(parse_url(mail_site_url(), PHP_URL_HOST) ?: 'localhost'));
    $e = $s->connect(); return $e === null ? $s : $e;
}
/** Hata sonrası yeniden deneme beklemesi (saniye): 'mail_retry_minutes' listesinden (5,15,60,240 dk). */
function mail_retry_delay(int $tries): int
{
    $l = array_values(array_filter(array_map('intval', explode(',', mail_cfg('mail_retry_minutes'))), fn($x) => $x > 0)) ?: [5, 15, 60, 240];
    return $l[max(0, min(count($l), $tries) - 1)] * 60;
}
/** Geçici hata sayacı (aynı adres 7 günde 5 geçici hata ⇒ 'bounce_soft' engeli). Döner: engel yazıldı mı. */
function bounce_soft_hit(string $email, int $uid = 0, string $why = ''): bool
{
    $n = mail_norm($email); if ($n === '') return false; $now = time();
    $c = one('SELECT * FROM bounce_counter WHERE email=?', [$n]);
    if (!$c || $now - (int)$c['first_at'] > 7 * 86400) { q('REPLACE INTO bounce_counter (email,soft_count,first_at,last_at) VALUES (?,?,?,?)', [$n, 1, $now, $now]); return false; }
    q('UPDATE bounce_counter SET soft_count=soft_count+1, last_at=? WHERE email=?', [$now, $n]);
    if ((int)$c['soft_count'] + 1 >= 5) { mail_suppress_add($n, 'bounce_soft', 'bounce_reader', $uid, $why !== '' ? $why : '7 günde 5 geçici hata'); return true; }       // i18n-ok: kayıt notu (veri)
    return false;
}
function bounce_log_add(array $r): int
{
    $r += ['created_at' => time(), 'email' => '', 'kind' => 'unknown', 'code' => '', 'diag' => '', 'queue_id' => 0, 'user_id' => 0, 'verified' => 0, 'action' => '', 'src' => ''];
    return insert('bounce_log', ['created_at' => (int)$r['created_at'], 'email' => mb_substr(mail_norm((string)$r['email']), 0, 190), 'kind' => mb_substr((string)$r['kind'], 0, 12), 'code' => mb_substr((string)$r['code'], 0, 16),
        'diag' => mb_substr(trim((string)preg_replace('~\s+~', ' ', (string)$r['diag'])), 0, 250), 'queue_id' => (int)$r['queue_id'], 'user_id' => (int)$r['user_id'], 'verified' => (int)$r['verified'] ? 1 : 0, 'action' => mb_substr((string)$r['action'], 0, 24), 'src' => mb_substr((string)$r['src'], 0, 8)]);
}

// ================================================================ 9) ana işlem: kuyruğu işle
/**
 * Kuyruktan gönderir. $limit: en çok bu kadar ileti (0 = «mail_queue_batch»). Döner (eski imza): [gönderilen, hatalı]. Ayrıntı: $GLOBALS['YBS_MAIL_LAST'].
 * $o: pace (pazarlama iletileri arasında saatlik kotaya göre bekle — cron işçisi), seconds (en çok çalışma süresi), force (SMTP bekleme süresini yok say).
 */
function process_mail_queue(int $limit = 0, array $o = []): array
{
    $o += ['pace' => false, 'seconds' => 25, 'force' => false, 'only' => '']; $like = (string)$o['only'];
    $t0 = time(); $deadline = $t0 + max(3, (int)$o['seconds']);
    $stat = ['sent' => 0, 'failed' => 0, 'cancelled' => 0, 'deferred' => 0, 'suppressed' => 0, 'waiting' => 0, 'locked' => false, 'paused' => false, 'error' => '', 'at' => $t0];
    $GLOBALS['YBS_MAIL_LAST'] = $stat;
    $lock = mail_lock(); if ($lock === null) { $stat['locked'] = true; $GLOBALS['YBS_MAIL_LAST'] = $stat; return [0, 0]; }
    $sess = null;
    try {
        $max = $limit > 0 ? $limit : max(1, (int)setting('mail_queue_batch', '20'));
        $mailOn = setting('mail_enabled') === '1'; $st = mail_state();
        if ($mailOn && !$o['force'] && (int)($st['pause_until'] ?? 0) > $t0) { $stat['paused'] = true; $stat['error'] = (string)($st['last_error'] ?? ''); $GLOBALS['YBS_MAIL_LAST'] = $stat; return [0, 0]; }
        $done = 0; $streak = 0; $pauseMs = mail_int('mail_pause_ms', 0, 5000);
        $mktCap = max(1, (int)(mail_budget()['mkt_cap'])); $gap = (int)ceil(3600 / $mktCap);
        $lastMkt = (int)val('SELECT COALESCE(MAX(sent_at),0) FROM mail_queue WHERE category IN (' . implode(',', array_map(fn($c) => "'" . $c . "'", mail_cat_list('marketing'))) . ')');
        while ($done < $max && time() < $deadline) {
            $now = time(); $b = mail_budget($now);
            $rows = mail_pick($now, min(10, $max - $done), $b, $like);
            if (!$rows) { $stat['waiting'] = mail_waiting_count($now, $like); break; }
            foreach ($rows as $r) {
                if ($done >= $max || time() >= $deadline) break 2;
                $u = mail_row_user($r);
                if (($why = mail_send_policy($r, $u)) !== null) { mail_queue_cancel((int)$r['id'], $why); $stat['cancelled']++; continue; }
                if ((int)($defer = (int)apply_filters('mail_send_defer', 0, $r, $u)) > time()) { q('UPDATE mail_queue SET not_before=? WHERE id=? AND sent_at=0', [$defer, (int)$r['id']]); $stat['deferred']++; continue; }      // eklenti: izinli saat dışı → iptal değil, sonraki pencereye ertele
                if ($o['pace'] && $mailOn && mail_cat_marketing((string)$r['category']) && mail_cfg('mail_pacing') === '1') {         // pazarlama iletileri saatlik kotaya yayılır (24-30 sn arayla)
                    $wait = $lastMkt + $gap - time();
                    if ($wait > 0) { if (time() + $wait >= $deadline) break 2; sleep($wait); }
                }
                $msg = mail_prepare($r, $u); $id = (int)$r['id'];
                if (!$mailOn) {                                             // e-posta kapalı: yalnız günlüğe yaz, gönderildi say
                    mail_log_transport($r, $msg); mail_after_sent($r, $msg['mid']); $stat['sent']++; $done++; continue;
                }
                if ($sess === null || !$sess->isOpen()) {
                    $sess = mail_smtp_open();
                    if (is_string($sess)) { $stat['error'] = $sess; mail_backoff($sess); $sess = null; break 2; }      // bağlantı/kimlik hatası: tüm parti için (ileti başına deneme yakılmaz)
                }
                $env = mail_envelope_from($id);
                $res = $sess->send($env, (string)$r['to_email'], $msg['raw']);
                if ($res['ok']) {
                    mail_after_sent($r, $msg['mid']); $stat['sent']++; $done++; $streak = 0; if (mail_cat_marketing((string)$r['category'])) $lastMkt = time();
                    if ($pauseMs > 0) usleep($pauseMs * 1000);
                    continue;
                }
                $f = mail_handle_failure($r, $res, $u);
                if ($f['systemic']) { $stat['error'] = $f['error']; mail_backoff($f['error']); $sess = null; break 2; }
                $stat[$f['action'] === 'suppressed' ? 'suppressed' : ($f['action'] === 'failed' ? 'failed' : 'deferred')]++;
                if ($f['action'] === 'suppressed') $stat['failed']++;
                $streak = $f['recipient'] ? 0 : $streak + 1;
                if ($streak >= 3) { $stat['error'] = $f['error']; mail_backoff($f['error']); break 2; }                    // art arda 3 alıcı-dışı ret: gönderen/itibar sorunu → bekle
            }
            if ($pauseMs > 0 && !$o['pace']) usleep(min(1500, $pauseMs * 3) * 1000);                                        // partiler arası kısa bekleme
        }
        if ($stat['sent'] > 0 && $stat['error'] === '') mail_state_set(['pause_until' => 0, 'level' => 0, 'last_error' => '', 'last_ok_at' => time()]);
        if (random_int(1, 30) === 1 || ($o['pace'] && (int)(mail_state()['housekeep_at'] ?? 0) < $t0 - 3600)) mail_housekeeping();
    } finally {
        if ($sess instanceof MailSmtp) $sess->close();
        if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
        $stat['took'] = time() - $t0; $GLOBALS['YBS_MAIL_LAST'] = $stat; mail_state_set(['last_run' => $stat]);
    }
    return [$stat['sent'], $stat['failed']];
}
/** Gönderildi: kaydı kapat, yanıt bildirimiyse «bildirildi» işareti koy. */
function mail_after_sent(array $r, string $mid): void
{
    q('UPDATE mail_queue SET sent_at=?, message_id=?, error=\'\' WHERE id=?', [time(), mb_substr($mid, 0, 120), (int)$r['id']]);
    if ((string)$r['category'] === 'reply') q('UPDATE reply_notice SET notified_at=? WHERE queue_id=?', [time(), (int)$r['id']]);
    do_action('mail_sent', $r);
}
/** Sistem düzeyi hata (bağlantı/kimlik/gönderen reddi): bir süre dur (60 sn → 30 dk, katlanarak); ileti başına deneme yakılmaz. */
function mail_backoff(string $err): void
{
    $lvl = (int)(mail_state()['level'] ?? 0) + 1; $delay = min(1800, 60 * (2 ** ($lvl - 1)));
    mail_state_set(['pause_until' => time() + $delay, 'level' => $lvl, 'last_error' => mb_substr($err, 0, 250), 'last_error_at' => time()]);
}
/**
 * Bir ileti gönderilemedi. Döner: ['systemic'=>bool,'action'=>'retry'|'failed'|'suppressed','error'=>string,'recipient'=>bool (hata alıcıya özgü mü)].
 *  · MAIL FROM reddi / bağlantı kopması: SİSTEMİK (ileti başına deneme yakılmaz)
 *  · RCPT 5xx + adres/posta kutusu yok (5.1.x, «user unknown» …): ANINDA engel listesine (bounce_hard) ve kayıt başarısız
 *  · diğer 5xx (itibar/içerik/röle) ve tüm 4xx: artan beklemeyle yeniden dene (5 deneme)
 */
function mail_handle_failure(array $r, array $res, ?array $u): array
{
    $id = (int)$r['id']; $now = time(); $tries = (int)$r['tries'] + 1; $uid = (int)($u['id'] ?? $r['user_id']);
    $err = mb_substr(trim(($res['code'] ? $res['code'] . ' ' : '') . (string)$res['msg']), 0, 250);
    $kind = mail_status_kind((string)$res['enh'], (string)$res['msg'], (int)$res['code']);
    if ($res['phase'] === 'mail' || $res['phase'] === 'conn' || ($res['conn'] && (int)$res['code'] === 0 && $res['phase'] !== 'end')) return ['systemic' => true, 'action' => 'retry', 'error' => $err, 'recipient' => false];
    if ($res['phase'] === 'rcpt' && (int)$res['code'] >= 500 && $kind === 'hard') {
        mail_suppress_add((string)$r['to_email'], 'bounce_hard', 'smtp_rcpt', $uid, mb_substr('smtp ' . $res['enh'] . ' ' . $res['msg'], 0, 250));
        bounce_log_add(['email' => $r['to_email'], 'kind' => 'hard', 'code' => $res['enh'], 'diag' => $res['msg'], 'queue_id' => $id, 'user_id' => $uid, 'verified' => 1, 'action' => 'suppressed', 'src' => 'smtp']);
        q('UPDATE mail_queue SET tries=5, error=? WHERE id=?', [mb_substr('kalıcı: ' . $err, 0, 250), $id]);       // i18n-ok: hata alanı (veri)
        return ['systemic' => false, 'action' => 'suppressed', 'error' => $err, 'recipient' => true];
    }
    $recipient = $res['phase'] === 'rcpt' && in_array($kind, ['soft', 'hard'], true);
    if ($recipient && $kind === 'soft') { bounce_log_add(['email' => $r['to_email'], 'kind' => 'soft', 'code' => $res['enh'], 'diag' => $res['msg'], 'queue_id' => $id, 'user_id' => $uid, 'verified' => 1, 'action' => 'counted', 'src' => 'smtp']); bounce_soft_hit((string)$r['to_email'], $uid); }
    if ($tries >= 5) { q('UPDATE mail_queue SET tries=5, error=? WHERE id=?', [$err, $id]); return ['systemic' => false, 'action' => 'failed', 'error' => $err, 'recipient' => $recipient]; }
    q('UPDATE mail_queue SET tries=?, error=?, not_before=? WHERE id=?', [$tries, $err, $now + mail_retry_delay($tries), $id]);
    return ['systemic' => false, 'action' => 'retry', 'error' => $err, 'recipient' => $recipient];
}
/** Bakım: gönderilmiş iletilerin gövdesini 3 gün sonra boşalt (kayıt kalır: geri dönen posta eşleştirme), eski kayıtları sil. Saatte bir. */
function mail_housekeeping(): void
{
    $now = time(); mail_state_set(['housekeep_at' => $now]);
    q("UPDATE mail_queue SET body='', html=NULL WHERE sent_at>0 AND sent_at<? AND body<>''", [$now - 3 * 86400]);
    q('DELETE FROM mail_queue WHERE ((sent_at>0 AND sent_at<?) OR (sent_at=0 AND tries>=5 AND created_at<?))', [$now - 35 * 86400, $now - 35 * 86400]);
    q('DELETE FROM bounce_log WHERE created_at<?', [$now - 90 * 86400]);
    q('DELETE FROM bounce_counter WHERE last_at<?', [$now - 30 * 86400]);
    q('DELETE FROM mail_events WHERE created_at<?', [$now - 400 * 86400]);
    q('DELETE FROM reply_notice WHERE notified_at>0 AND notified_at<?', [$now - 60 * 86400]);
}

/** Eski imza (geriye uyumluluk): tek iletiyi yeni bir oturumla gönderir. null = başarılı, aksi halde hata metni. */
function smtp_deliver(string $to, string $toName, string $subject, string $body): ?string
{
    $r = ['id' => 0, 'to_email' => $to, 'to_name' => $toName, 'subject' => $subject, 'body' => $body, 'html' => null, 'category' => 'alert', 'campaign_id' => 0, 'user_id' => 0, 'not_before' => 0, 'created_at' => time()];
    $msg = mail_prepare($r, null);
    if (setting('mail_enabled') !== '1') { mail_log_transport($r, $msg); return null; }
    $s = mail_smtp_open(); if (is_string($s)) return $s;
    $res = $s->send(mail_bounce_addr(), $to, $msg['raw']); $s->close();
    return $res['ok'] ? null : trim($res['code'] . ' ' . $res['msg']);
}
function mail_footer_text(): string { return "\n\n-- \n" . setting('mail_footer') . "\n" . setting('board_title') . ' · ' . rtrim(mail_site_url(), '/') . '/hesap/'; }

// ================================================================ 10) teslim edilebilirlik denetimi (SPF / DKIM / DMARC)
/** TXT kayıtları (parçalar birleştirilmiş). Sınama için $GLOBALS['YBS_DNS_MOCK'][ad] = [dizgeler] ile taklit edilebilir (dış ağa çıkılmaz). */
function mail_dns_txt(string $name): array
{
    if (isset($GLOBALS['YBS_DNS_MOCK'])) return (array)($GLOBALS['YBS_DNS_MOCK'][$name] ?? []);
    $r = @dns_get_record($name, DNS_TXT); $o = [];
    foreach (is_array($r) ? $r : [] as $x) $o[] = isset($x['entries']) ? implode('', (array)$x['entries']) : (string)($x['txt'] ?? '');
    return $o;
}
/** SPF/DKIM/DMARC denetimi. Döner: ['domain','items'=>[[anahtar, durum ok|warn|bad, başlık, açıklama, önerilen kayıt]], 'bad'=>int] */
function mail_dns_check(): array
{
    $dom = mail_cfg('dkim_domain') !== '' ? mail_cfg('dkim_domain') : mail_domain(); $items = []; $bad = 0;
    $spf = array_values(array_filter(mail_dns_txt($dom), fn($t) => stripos($t, 'v=spf1') === 0)); $host = trim((string)setting('smtp_host'));
    if (!$spf) { $items[] = ['spf', 'bad', __('SPF kaydı yok'), __('Alan adınıza hangi sunucuların posta gönderebileceğini bildiren SPF kaydı bulunamadı. Çoğu alıcı bu postaları spam sayar.'), $dom . '  TXT  "v=spf1 a mx include:' . ($host !== '' ? preg_replace('~^(?:mail|smtp|mx)\.~i', '', $host) : 'smtp-saglayiciniz.com') . ' ~all"']; $bad++; }
    elseif (count($spf) > 1) { $items[] = ['spf', 'bad', __('Birden çok SPF kaydı var'), __('Bir alan adında yalnız TEK SPF kaydı olabilir; birden çoğu SPF\'i geçersiz kılar. Kayıtları birleştirin.'), implode("\n", $spf)]; $bad++; }
    else { $v = $spf[0]; $all = preg_match('~\s([+\-\~?]?)all\b~', $v, $m) ? ($m[1] === '' ? '+' : $m[1]) : ''; $okAll = in_array($all, ['-', '~'], true);
        $items[] = ['spf', $okAll ? 'ok' : 'warn', $okAll ? __('SPF kaydı var') : __('SPF kaydı var ama sonu uygun değil'), $okAll ? __('Kayıt yayında: {kayit}', ['kayit' => $v]) : __('Kaydın sonu «~all» (önerilen) ya da «-all» olmalı; «+all»/«?all» herkese izin verir. Kayıt: {kayit}', ['kayit' => $v]), '']; if (!$okAll) $bad++; }
    $sel = mail_cfg('dkim_selector'); $dk = array_values(array_filter(mail_dns_txt($sel . '._domainkey.' . $dom), fn($t) => stripos($t, 'v=DKIM1') !== false || stripos($t, 'p=') !== false)); $mine = trim((string)setting('dkim_public', ''));
    if ($dk) { $pub = preg_match('~p=([A-Za-z0-9+/=\s]+)~', $dk[0], $m) ? preg_replace('~\s+~', '', $m[1]) : ''; $mineP = $mine !== '' ? preg_replace('~\s+~', '', (string)preg_replace('~-----(?:BEGIN|END) PUBLIC KEY-----~', '', $mine)) : '';
        if ($mineP !== '' && $pub !== $mineP) { $items[] = ['dkim', 'warn', __('DKIM kaydı var ama bu forumun anahtarıyla eşleşmiyor'), __('DNS\'teki «{secici}» anahtarı bu forumda üretilen anahtardan farklı. SMTP sağlayıcınız imzalıyorsa sorun yok; dahili DKIM kullanıyorsanız kaydı güncelleyin.', ['secici' => $sel]), '']; $bad++; }
        else $items[] = ['dkim', 'ok', __('DKIM kaydı var'), __('«{secici}._domainkey.{alan}» yayında.', ['secici' => $sel, 'alan' => $dom]), ''];
    } else { $items[] = ['dkim', 'bad', __('DKIM kaydı bulunamadı'), __('«{secici}._domainkey.{alan}» için TXT kaydı yok. SMTP sağlayıcınızın DKIM anahtarını ekleyin ya da aşağıdan dahili DKIM anahtarı üretip DNS\'e yayınlayın.', ['secici' => $sel, 'alan' => $dom]), $mine !== '' ? $sel . '._domainkey.' . $dom . '  TXT  "' . mail_dkim_dns_value($mine) . '"' : '']; $bad++; }
    $dm = array_values(array_filter(mail_dns_txt('_dmarc.' . $dom), fn($t) => stripos($t, 'v=DMARC1') === 0));
    if (!$dm) { $items[] = ['dmarc', 'bad', __('DMARC kaydı yok'), __('Gmail/Yahoo toplu gönderenlerden DMARC ister. En azından izleme modunda bir kayıt ekleyin.'), '_dmarc.' . $dom . '  TXT  "v=DMARC1; p=none; rua=mailto:dmarc@' . $dom . '; adkim=r; aspf=r"']; $bad++; }
    else { $p = preg_match('~\bp=(none|quarantine|reject)\b~i', $dm[0], $m) ? strtolower($m[1]) : ''; $items[] = ['dmarc', $p === 'none' || $p === '' ? 'warn' : 'ok', $p === 'none' ? __('DMARC var (izleme modu: p=none)') : __('DMARC kaydı var'), __('Kayıt: {kayit}', ['kayit' => $dm[0]]) . ($p === 'none' ? ' ' . __('Raporları inceledikten sonra p=quarantine ya da p=reject\'e geçin.') : ''), '']; if ($p === 'none' || $p === '') $bad++; }
    return ['domain' => $dom, 'items' => $items, 'bad' => $bad, 'at' => time()];
}
