<?php
declare(strict_types=1);
/**
 * Hesabınız — üyenin kendi hesap alanı (XenForo'nun «Hesabınız» bölümü gibi): solda menü, sağda içerik kartı; ayarlar SAYFAYI YENİLEMEDEN kaydedilir.
 *
 * Sayfalar (hepsi giriş ister; yerleşim: app/views/account.php, içerikler: app/views/hesap_*.php, biçim/davranış: public/assets/hesap.css + hesap.js):
 *   /hesap/                     Kişisel detaylar (ad, e-posta, avatar, özel başlık, doğum tarihi, konum, web, hakkında, özel profil alanları)
 *   /hesap/eposta/              e-posta değiştirme penceresi (data-modal; POST: routes_account.php)
 *   /hesap/guvenlik/            Şifre ve güvenlik (parola + e-posta + bağlı hesaplar bağlantısı)
 *   /hesap/gizlilik/            Gizlilik (çevrimiçi/etkinlik/doğum günü + 5 gizlilik seçimi) + verilerimi indir + hesabı kapat
 *   /hesap/tercihler/           Tercihler (dil [birden çok etkin dil + «üyeler dil seçebilsin» açıkken], saat dilimi, e-posta, otomatik takip, imza görme, bildirim türleri)
 *   /hesap/imza/                İmza (BBCode düzenleyici)
 *   /hesap/takip-ettiklerim/    Takip ettiklerim (+ /takipciler/ sekmesi) · /hesap/yok-sayilanlar/  Yok sayılanlar
 *   /hesap/bildirimler/         Bildirimler (eski /bildirimler/ buraya yönlenir) · /hesap/tepkiler/ Alınan tepkiler · /hesap/yer-imleri/ Yer imleri (eski /yer-imleri/ yönlenir)
 * Sözleşme (ajax.js): form[data-ajax] → JSON {ok, msg, replace, remove} · hata {ok:false, error|errors}; JavaScript yoksa düz POST + flash + yönlendirme.
 *
 * Başka modüllerin kullanabileceği işlevler (bu dosyada): signatures_visible(?array $viewer) · autowatch_apply() · alert_wanted() · hs_online_ids()
 * Üye tercihleri (user_prefs): timezone · lang (arayüz dili; okuyan: app/lib/i18n.php lang_pick(), yazan: bu dosya + routes_x_dil.php) · mail_news (AÇIK RIZA: kayıt yoksa kapalı; yazımı e-posta altyapısı sözleşmesiyle: hs_apply_mail_news) · notify_email_reply|quote|pm · autowatch_create|autowatch_create_email|autowatch_reply|autowatch_reply_email · show_signatures ·
 *   show_online_status · show_current_activity · show_birthday · show_birth_year · alert_reply|quote|reaction|follow|profile_post|pm · priv_* (lib/privacy.php)
 */

// ================================================================ 0) açılış: saat dilimi, ayar, eski adresler
// Üyenin saat dilimi (Tercihler): yalnızca GÖRÜNEN tarih/saatleri etkiler (kayıtlar zaman damgası olarak saklanır). Sunucu varsayılanı bir kez kaydedilir.
(function () {
    $GLOBALS['HS_TZ_DEFAULT'] = date_default_timezone_get();
    if (empty($_SESSION['uid'])) return;
    $tz = (string)(val("SELECT v FROM user_prefs WHERE user_id=? AND k='timezone'", [(int)$_SESSION['uid']]) ?? '');
    if ($tz !== '' && in_array($tz, DateTimeZone::listIdentifiers(), true)) date_default_timezone_set($tz);
})();

// Yönetim → Ayarlar → Üyelik: üyeler özel ünvan yazabilsin mi? (varsayılan kapalı; yönetici/moderatör her zaman yazar)
// DİKKAT: bu süzgeç setting() varsayılanları hesaplanırken de çalışır → burada __() ÇAĞRILMAZ (lang_pick() → setting() → özyineleme); metinler N_() ile işaretlidir, ayar sayfası gösterirken çevirir.
add_filter('settings_schema', function (array $s) {
    if (!isset($s['uyelik']['fields'])) return $s;
    $out = [];
    foreach ($s['uyelik']['fields'] as $f) {
        $out[] = $f;
        if ($f[0] === 'username_change') $out[] = ['custom_title_members', N_('Üyeler kendi özel ünvanını yazabilsin'), 'bool', '0', N_('Açıkken üyeler Hesabınız → Kişisel detaylar sayfasında mesajlarının yanında görünen özel bir ünvan belirleyebilir. Yönetici ve moderatörler her zaman belirleyebilir.')];
    }
    $s['uyelik']['fields'] = $out;
    return $s;
});

// Eski adresler: /bildirimler/ (routes_social.php'deki sayfanın yerine) ve /yer-imleri/ hesap alanındaki yeni yerlerine yönlenir.
(function () {
    global $ROUTES;
    foreach ($ROUTES ?? [] as $i => $r) if ($r[0] === 'GET' && $r[1] === '/bildirimler/') unset($ROUTES[$i]);        // çekirdekteki eski bildirim sayfası bu dosyayla değiştirildi
})();
route('GET', '/bildirimler/', function () { $p = (int)get('sayfa', '1'); redirect('/hesap/bildirimler/' . ($p > 1 ? '?sayfa=' . $p : ''), 301); });
route('GET', '/yer-imleri/', function () { $p = (int)get('sayfa', '1'); redirect('/hesap/yer-imleri/' . ($p > 1 ? '?sayfa=' . $p : ''), 301); });
// XenForo'nun eski hesap adresleri (eski e-postalardaki bağlantılar): /account/preferences vb.
(function () {
    foreach (['personal-details' => '/hesap/', 'security' => '/hesap/guvenlik/', 'privacy' => '/hesap/gizlilik/', 'preferences' => '/hesap/tercihler/', 'signature' => '/hesap/imza/', 'following' => '/hesap/takip-ettiklerim/',
              'ignored' => '/hesap/yok-sayilanlar/', 'alerts' => '/hesap/bildirimler/', 'reactions' => '/hesap/tepkiler/', 'bookmarks' => '/hesap/yer-imleri/', 'connected-accounts' => '/hesap/bagli-hesaplar/'] as $old => $new)
        route('GET', '/account/' . $old . '/?', fn() => redirect($new, 301));
})();

// ================================================================ 1) ortak yardımcılar
/** Bir görünümü (app/views/$view.php) yalın kapsamda çalıştırıp HTML döner. */
function hs_view(string $view, array $vars = []): string
{
    return (function () use ($view, $vars): string { extract($vars, EXTR_SKIP); ob_start(); require __DIR__ . '/views/' . $view . '.php'; return (string)ob_get_clean(); })();
}
/** Ortak yerleşimle (sol menü + içerik) bir hesap sayfası çizer. */
function hs_page(string $tab, string $heading, string $body): void
{
    render('account', ['tab' => $tab, 'html' => $body, 'heading' => $heading, 'title' => $heading . ' — ' . setting('board_title'), 'noindex' => true]);
}
/** Eski adı: routes_auth.php (Bağlı hesaplar) gibi başka dosyalar da kullanır. */
function account_page(string $tab, string $title, string $html): void { hs_page($tab, $title, $html); }

/** Tercih ('1'/'0' kutusu) açık mı? Kayıt yoksa $default. */
function hs_flag(int $uid, string $key, string $default = '1'): bool { return user_pref($uid, $key, $default) === '1'; }
/** Aynı istek içinde yazılıp yeniden okunacak tercihler için (user_pref() istek boyunca önbellekler). */
function hs_pref_fresh(int $uid, string $key): string { return (string)(val('SELECT v FROM user_prefs WHERE user_id=? AND k=?', [$uid, $key]) ?? ''); }
/** Formda gelen '1'/'0' kutularını kaydeder; formda olmayan anahtara dokunmaz (kısmi gönderimler güvenlidir). */
function hs_save_flags(int $uid, array $keys, array $in): void
{
    foreach ($keys as $k) if (array_key_exists($k, $in)) user_pref_set($uid, $k, ($in[$k] ?? '0') === '1' ? '1' : '0');
}
/** Bağlı kutular: üst kapalıysa alt kutu da kapanır ([alt => üst]). JavaScript yokken de tutarlı kalır. */
function hs_pairs(array &$in, array $pairs): void
{
    foreach ($pairs as $child => $parent) if (array_key_exists($parent, $in) && ($in[$parent] ?? '0') !== '1') $in[$child] = '0';
}
/** Hata(lar): JSON 422 ya da flash + yönlendirme. */
function hs_fail(array $errs, string $back): never
{
    $errs = array_values(array_unique(array_map('strval', $errs)));
    if (x_json()) json_out(['ok' => false, 'errors' => $errs, 'error' => implode(' ', $errs)], 422);
    foreach ($errs as $m) flash($m, 'err');
    redirect($back);
}
function hs_back(string $fallback): string { return safe_path(post('back'), $fallback); }

// ---- form parçaları
/** Satır: sol sütunda (sağa yaslı) etiket, sağda denetim. $o: for (label for) · class · id */
function hs_row(string $label, string $control, array $o = []): string
{
    $for = (string)($o['for'] ?? ''); $cls = (string)($o['class'] ?? '');
    return '<div class="hs-row' . ($cls !== '' ? ' ' . e($cls) : '') . '"' . (isset($o['id']) ? ' id="' . e((string)$o['id']) . '"' : '') . '><div class="hs-l">'
        . ($label === '' ? '' : ($for !== '' ? '<label for="' . e($for) . '">' . $label . '</label>' : $label)) . '</div><div class="hs-c">' . $control . '</div></div>';
}
/** Onay kutusu: gizli «0» + kutu «1» (işaretsiz de formda görünür). $o: hint · toggles (alt bloğun kimliği) · sub (alt blok HTML) · id · disabled. $label/hint/sub güvenilir HTML'dir. */
function hs_check(string $name, string $label, bool $on, array $o = []): string
{
    $id = (string)($o['id'] ?? 'hs-' . $name);
    $h = '<div class="hs-opt"><label class="hs-chk" for="' . e($id) . '"><input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox" id="' . e($id) . '" name="' . e($name) . '" value="1"'
       . ($on ? ' checked' : '') . (!empty($o['disabled']) ? ' disabled' : '') . (!empty($o['toggles']) ? ' data-hs-toggles="' . e((string)$o['toggles']) . '"' : '') . '><span>' . $label . '</span></label>';
    if (!empty($o['hint'])) $h .= '<div class="hs-hint">' . $o['hint'] . '</div>';
    if (isset($o['sub'])) $h .= '<div class="hs-sub' . ($on ? '' : ' is-off') . '" id="' . e((string)$o['toggles']) . '">' . $o['sub'] . '</div>';
    return $h . '</div>';
}
// ---- «Haberler ve güncelleme e-postaları» (bülten, user_prefs.mail_news) — e-posta altyapısıyla sözleşme (lib/suppress.php engel listesi; lib/mail.php: mail_resubscribe_request, mail_news_state).
// AÇIK RIZA: kayıt yoksa KAPALI. KAPATMA adresi engel listesine alır; AÇMA doğrudan yazılmaz: adres engelliyse çift onay e-postası gider, rıza bağlantıya tıklanınca açılır.
/** Engel kaydı (altyapı ya da tablo yoksa null: hesap sayfaları yine çalışır). */
function hs_sup(string $email): ?array
{
    if (!function_exists('mail_suppressed')) return null;
    try { return mail_suppressed($email); } catch (Throwable $e) { error_log('[forum] mail_suppressed: ' . $e->getMessage()); return null; }
}
/** Kutunun gerçek durumu: ['on' => rıza var VE adres engelli değil, 'suppressed' => engel nedeni|null, 'pending' => son 72 saatte onay e-postası gitti mi]. on/suppressed TAZE okunur (aynı istekte yazılıp yeniden çizilir). */
function hs_news_state(array $u): array
{
    $sup = hs_sup((string)$u['email']);
    $st = function_exists('mail_news_state') ? mail_news_state((int)$u['id']) : [];
    return ['on' => hs_pref_fresh((int)$u['id'], 'mail_news') === '1' && $sup === null, 'suppressed' => $sup ? (string)$sup['reason'] : null, 'pending' => !empty($st['pending'])];
}
/** Bülten kutusu (+ ipucu): Kişisel detaylar, Gizlilik ve Tercihler'de aynı; kök öğe #hs-mailnews kayıttan sonra yerinde yenilenir (gösterilen durum işaretlenenden farklı olabilir: onay bekliyor). */
function hs_mail_news_block(array $u, bool $moreHint = true): string
{
    $st = hs_news_state($u); $h = $moreHint ? __h('Ek e-posta seçeneklerini {baglanti} sayfasında bulabilirsiniz.', ['baglanti' => '<a href="/hesap/tercihler/">' . __e('Tercihler') . '</a>']) : '';
    $note = $st['on'] ? '' : ($st['pending'] ? __e('Onay e-postası gönderildi; bağlantıya tıklayınca açılır.') : ($st['suppressed'] !== null ? __e('E-posta adresiniz bülten listesinden çıkarılmış; kutuyu işaretlerseniz size bir onay e-postası göndeririz.') : ''));
    return '<div id="hs-mailnews">' . hs_check('mail_news', __e('Haberler ve güncelleme e-postaları al'), $st['on'], ['hint' => $h . ($h !== '' && $note !== '' ? '<br>' : '') . $note]) . '</div>';
}
/**
 * Bülten kutusunu kaydeder (yalnız formda gelirse ve durum DEĞİŞTİYSE). Döner: [hata ya da null, kullanıcıya gösterilecek ek ileti].
 * KAPATMA → mail_suppress_add(adres, 'unsubscribed', 'hesap', üye) (rızayı '0' yapar); AÇMA → mail_resubscribe_request(üye) (engelsiz adreste rıza hemen, engelliyse çift onayla; hız sınırlı).
 * Altyapı işlevleri yoksa tercih doğrudan yazılır — ama engel listesindeki adres için ASLA '1' yazılmaz.
 */
function hs_apply_mail_news(array $u, array $in): array
{
    if (!array_key_exists('mail_news', $in)) return [null, ''];
    $uid = (int)$u['id']; $mail = (string)$u['email']; $want = ($in['mail_news'] ?? '0') === '1';
    if ($want === hs_news_state($u)['on']) return [null, ''];
    if (!$want) {
        if ($mail !== '' && function_exists('mail_suppress_add')) { try { mail_suppress_add($mail, 'unsubscribed', 'hesap', $uid); } catch (Throwable $e) { error_log('[forum] mail_suppress_add: ' . $e->getMessage()); } }
        user_pref_set($uid, 'mail_news', '0');
        return [null, ''];
    }
    if (function_exists('mail_resubscribe_request')) {
        try { [$ok, $msg] = mail_resubscribe_request($uid); } catch (Throwable $e) { error_log('[forum] mail_resubscribe_request: ' . $e->getMessage()); return [__('Onay e-postası şu an gönderilemedi; lütfen daha sonra tekrar deneyin.'), '']; }
        return $ok ? [null, (string)$msg] : [(string)$msg, ''];
    }
    if (hs_sup($mail) !== null) return [__('E-posta adresiniz bülten listesinden çıkarılmış; yeniden abone olma şu an kullanılamıyor.'), ''];
    user_pref_set($uid, 'mail_news', '1'); return [null, ''];
}
function hs_select(string $name, array $opts, string $sel, array $o = []): string
{
    $id = (string)($o['id'] ?? 'hs-' . $name);
    $h = '<select class="hs-in' . (!empty($o['class']) ? ' ' . e((string)$o['class']) : '') . '" id="' . e($id) . '" name="' . e($name) . '"' . (!empty($o['aria']) ? ' aria-label="' . e((string)$o['aria']) . '"' : '') . '>';
    foreach ($opts as $k => $l) $h .= '<option value="' . e((string)$k) . '"' . ((string)$k === $sel ? ' selected' : '') . '>' . e((string)$l) . '</option>';
    return $h . '</select>';
}
// Arayüz dili (Tercihler → «Dil»). Dil altyapısı app/lib/i18n.php'dedir: seçim sırası üye tercihi (user_prefs.lang) → çerez ybsf_lang → tarayıcı dili → varsayılan dil.
/** Dil seçimi açık mı? Birden çok etkin dil VE «üyeler dil seçebilsin» ayarı; değilse alan hiç çizilmez, gelen değer işlenmez. */
function hs_lang_choice(): bool
{
    return function_exists('lang_enabled') && function_exists('lang_code') && function_exists('__in') && count(lang_enabled()) > 1 && setting('lang_user_choice', '1') === '1';
}
/** Açılır listenin seçenekleri: dil kodu => yerel ad (Türkçe, English …). */
function hs_lang_options(): array
{
    $o = []; foreach (lang_enabled() as $c => $m) $o[(string)$c] = (string)($m['native'] ?? $c);
    return $o;
}
/** Formda seçili görünecek dil: geçerli üye tercihi, yoksa şu an kullanılan arayüz dili (çerez/tarayıcı/varsayılan) — sayfa İngilizceyken kutuda «Türkçe» yazmasın. */
function hs_lang_current(int $uid): string
{
    $en = lang_enabled(); $p = hs_pref_fresh($uid, 'lang'); if ($p !== '' && isset($en[$p])) return $p;
    $c = lang_code(); return isset($en[$c]) ? $c : (string)array_key_first($en);
}
/** Dil çerezi: /dil/degistir/<kod>/ ile (routes_x_dil.php) aynı öznitelikler — 1 yıl, HttpOnly, SameSite=Lax, HTTPS'te Secure. */
function hs_lang_cookie(string $code): void
{
    if (headers_sent()) return;
    $https = function_exists('request_is_https') ? request_is_https() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('ybsf_lang', $code, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}
/** Özel profil alanı satırı: fields.php'deki ortak `field_input_html()` çıktısı (etiket + denetim + açıklama) iki sütuna bölünür; doğrulama/işleme o dosyadadır. */
function hs_field_row(array $f, $val): string
{
    $html = field_input_html($f, $val);
    if (!preg_match('~^<label([^>]*)>(.*?)</label>(.*)$~s', $html, $m)) return hs_row('', $html, ['class' => 'hs-cf']);
    preg_match('~^(.*?)(\s*<span[^>]*>\*</span>)?$~s', $m[2], $lm);                      // «Ad Soyad *» → «Ad Soyad: *»
    return hs_row($lm[1] . ':' . ($lm[2] ?? ''), $m[3], ['for' => preg_match('~for="([^"]+)"~', $m[1], $fm) ? $fm[1] : '', 'class' => 'hs-cf']);
}
/** Saat dilimleri: [kimlik => «(UTC+03:00) Europe/Istanbul»] — UTC farkına göre sıralı. */
function hs_timezones(): array
{
    static $z = null; if ($z !== null) return $z;
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC')); $tmp = []; $z = [];
    foreach (DateTimeZone::listIdentifiers() as $id) $tmp[] = [(new DateTimeZone($id))->getOffset($now), $id];
    usort($tmp, fn($a, $b) => $a[0] <=> $b[0] ?: strcmp($a[1], $b[1]));
    foreach ($tmp as [$off, $id]) { $a = abs($off); $z[$id] = sprintf('(UTC%s%02d:%02d) %s', $off < 0 ? '-' : '+', intdiv($a, 3600), intdiv($a % 3600, 60), str_replace('_', ' ', $id)); }
    return $z;
}

/** Sol menü: [[title, items:[[key,label,href,on,badge]]]]. */
function hs_nav(string $active): array
{
    $u = me(); $uid = (int)$u['id']; if ($active === 'profil') $active = 'kisisel';
    $g1 = [['profil', __('Profiliniz'), url_user($u)], ['bildirimler', __('Bildirimler'), '/hesap/bildirimler/', $active === 'bildirimler' ? 0 : (int)$u['alerts_unread']], ['tepkiler', __('Alınan tepkiler'), '/hesap/tepkiler/'],
           ['yerimleri', __('Yer imleri'), '/hesap/yer-imleri/'], ['izlenenler', __('İzlenen konular'), '/izlenenler/']];
    if ((int)$u['warning_points'] > 0 || val('SELECT 1 FROM warnings WHERE user_id=? LIMIT 1', [$uid])) $g1[] = ['uyarilar', __('Uyarılarınız'), '/hesap/uyarilar/'];
    $g2 = [['kisisel', __('Kişisel detaylar'), '/hesap/'], ['guvenlik', __('Şifre ve güvenlik'), '/hesap/guvenlik/'], ['gizlilik', __('Gizlilik'), '/hesap/gizlilik/'], ['tercihler', __('Tercihler'), '/hesap/tercihler/']];
    if (can('use_signature')) $g2[] = ['imza', __('İmza'), '/hesap/imza/'];
    $g2[] = ['takip', __('Takip ettiklerim'), '/hesap/takip-ettiklerim/']; $g2[] = ['yoksay', __('Yok sayılanlar'), '/hesap/yok-sayilanlar/'];
    if (oauth_active() || val('SELECT 1 FROM social_accounts WHERE user_id=? LIMIT 1', [$uid])) $g2[] = ['bagli', __('Bağlı hesaplar'), '/hesap/bagli-hesaplar/'];
    $map = function (array $items) use ($active): array { return array_map(fn($i) => ['key' => $i[0], 'label' => $i[1], 'href' => $i[2], 'on' => $i[0] === $active, 'badge' => $i[3] ?? 0], $items); };
    return [['title' => __('Hesabınız'), 'items' => $map($g1)], ['title' => __('Ayarlar'), 'items' => $map($g2)]];
}

// ---- yerinde yenilenen bloklar (sayfada ve AJAX yanıtında aynı biçim; kök öğenin kimliği replace hedefidir)
function hs_username_block(array $u): string
{
    $can = setting('username_change') === '1';
    $h = '<div id="hs-username"><span class="hs-un-view"><b>' . e($u['username']) . '</b>' . ($can ? ' <button type="button" class="btn sm ghost" data-hs-reveal="hs-un-edit" aria-controls="hs-un-edit" aria-expanded="false">' . __e('Değiştir') . '</button>' : '') . '</span>';
    if ($can) return $h . '<div class="hs-un-edit" id="hs-un-edit" data-hs-hide><label class="hs-sublbl" for="hs-un">' . __e('Yeni kullanıcı adı') . '</label><input class="hs-in" id="hs-un" name="username" value="' . e($u['username']) . '" minlength="' . max(2, (int)setting('username_min', '5')) . '" maxlength="' . min(60, (int)setting('username_max', '25')) . '" autocomplete="off"><div class="hs-hint">' . __e('Ayda en çok bir kez değiştirilebilir.') . '</div></div></div>';
    return $h . '<div class="hs-hint">' . __e('Kullanıcı adınızı değiştirmek için yönetici ile iletişime geçin.') . '</div></div>';
}
function hs_email_block(array $u, bool $withButton = true): string
{
    $pend = explode('|', hs_pref_fresh((int)$u['id'], 'email_change'))[0];
    return '<div id="hs-email"><span class="hs-un-view"><b>' . e($u['email'] !== '' ? $u['email'] : __('(yok)')) . '</b>'
        . ($withButton ? ' <a class="btn sm ghost" href="/hesap/eposta/" data-modal>' . __e('Değiştir') . '</a>' : '') . '</span>'
        . ($pend !== '' ? '<div class="hs-note">' . __h('Doğrulama bekleyen yeni adres: {adres} — adresinize gelen bağlantıya tıklayın.', ['adres' => '<b>' . e($pend) . '</b>']) . '</div>' : '') . '</div>';
}
/** Doğum tarihi: üye bir kez girer (sonra yalnız yönetim değiştirir); yönetici/moderatör her zaman değiştirebilir. */
function hs_dob_editable(array $u): bool { return (string)($u['dob'] ?? '') === '' || is_mod(); }
function hs_dob_block(array $u): string
{
    $dob = (string)($u['dob'] ?? ''); $ts = $dob !== '' ? strtotime($dob . ' 12:00:00') : false;
    if (!hs_dob_editable($u)) return '<div id="hs-dob"><b>' . e($ts ? fdate((int)$ts) : $dob) . '</b><div class="hs-hint">' . __e('Doğum gününüz girildikten sonra değiştirilemez. Lütfen yanlış yazdıysanız, bir yönetici ile iletişime geçin.') . '</div></div>';
    [$y0, $m0, $d0] = $ts ? array_map('intval', explode('-', date('Y-n-j', (int)$ts))) : [0, 0, 0];
    $mn = [__('Ocak'), __('Şubat'), __('Mart'), __('Nisan'), __('Mayıs'), __('Haziran'), __('Temmuz'), __('Ağustos'), __('Eylül'), __('Ekim'), __('Kasım'), __('Aralık')]; $cy = (int)date('Y');
    $d = ['' => __('Gün')] + array_combine(range(1, 31), range(1, 31)); $m = ['' => __('Ay')]; foreach ($mn as $i => $n) $m[$i + 1] = $n;
    $years = range($cy, $cy - 100); if ($y0 && !in_array($y0, $years, true)) $years[] = $y0; $y = ['' => __('Yıl')]; foreach ($years as $yy) $y[$yy] = $yy;
    $req = setting('require_dob', '0') === '1' && $dob === '';
    return '<div id="hs-dob"><div class="hs-dobsel">' . hs_select('dob_d', $d, $d0 ? (string)$d0 : '', ['id' => 'hs-dob-d', 'aria' => __('Doğum günü')]) . hs_select('dob_m', $m, $m0 ? (string)$m0 : '', ['id' => 'hs-dob-m', 'aria' => __('Doğum ayı')])
        . hs_select('dob_y', $y, $y0 ? (string)$y0 : '', ['id' => 'hs-dob-y', 'aria' => __('Doğum yılı')]) . '</div>'
        . '<div class="hs-hint">' . ($dob === '' ? __e('Doğum tarihinizi yalnızca bir kez girebilirsiniz; girildikten sonra yalnızca yönetici değiştirebilir.') . ($req ? ' ' . __e('Bu bilgi zorunludur.') : '') : __e('Yönetici olarak doğum tarihinizi değiştirebilirsiniz.')) . '</div></div>';
}
function hs_avatar_block(array $u): string
{
    $has = (int)$u['avatar_ver'] > 0;
    $pic = $has ? '<img class="av lg" src="' . e(avatar_url((int)$u['id'], (int)$u['avatar_ver'], 'l')) . '" alt="' . __e('Avatarınız') . '">' : '<span class="av lg ph" aria-hidden="true">' . e(mb_strtoupper(mb_substr((string)$u['username'], 0, 1))) . '</span>';
    return '<div id="hs-avatar" class="hs-av"><label class="hs-av-pick" title="' . __e('Avatarı değiştirmek için tıklayın') . '">' . $pic
        . '<span class="hs-av-cam" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M9 3 7.2 5H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.2L15 3H9zm3 14a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9zm0-2a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z"/></svg></span>'
        . '<input type="file" class="hs-av-file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" form="hs-avatar-form" data-hs-avatar aria-label="' . __e('Avatar için resim seçin') . '"></label>'
        . '<div class="hs-av-side"><div class="hs-hint">' . __e('Avatarınızı değiştirmek için resme tıklayın.') . '<br>' . __e('JPG, PNG, GIF veya WebP · en çok 5 MB · kare olarak kırpılır.') . '</div>'
        . '<div class="hs-av-btns"><button type="submit" class="btn sm hs-av-up" form="hs-avatar-form">' . __e('Yükle') . '</button>' . ($has ? '<button type="submit" class="btn sm ghost" form="hs-avatar-del">' . __e('Fotoğrafı kaldır') . '</button>' : '') . '</div></div></div>';
}
/** Başlıktaki üye düğmesinin küçük avatarı (layout.php .uchip .av) — avatar değişince yerinde yenilenir. */
function hs_chip_avatar(array $u): string
{
    return (int)$u['avatar_ver'] > 0 ? '<img class="av" src="' . e(avatar_url((int)$u['id'], (int)$u['avatar_ver'], 's')) . '" alt="">' : '<span class="av ph">' . e(mb_strtoupper(mb_substr((string)$u['username'], 0, 1))) . '</span>';
}
function hs_can_custom_title(): bool { return is_mod() || setting('custom_title_members') === '1'; }
/** Kullanıcı adı değiştirme kuralları (eskiden /hesap/ içindeydi; sıra ve iletiler aynı). Hata metni ya da null. */
function hs_username_error(array $u, string $nn): ?string
{
    $last = (int)user_pref((int)$u['id'], 'username_changed_at', '0');
    if (!is_mod() && $last && time() - $last < 30 * 86400) return __('Kullanıcı adını ayda en çok bir kez değiştirebilirsiniz.');
    $min = max(2, (int)setting('username_min', '5')); $max = min(60, (int)setting('username_max', '25'));
    if (!preg_match('~^[\p{L}\p{N}_. \-]+$~u', $nn) || mb_strlen($nn) < $min || mb_strlen($nn) > $max) return __('Kullanıcı adı {min}-{max} karakter olmalı (harf, rakam, boşluk, . _ -).', ['min' => $min, 'max' => $max]);
    if (val('SELECT 1 FROM users WHERE username_lc=? AND id<>?', [mb_strtolower($nn), $u['id']])) return __('Bu kullanıcı adı kullanılıyor.');
    foreach (preg_split('~\R~', (string)setting('banned_usernames')) ?: [] as $bw) {
        $bw = mb_strtolower(trim($bw));
        if ($bw !== '' && $bw[0] !== '#' && str_contains(mb_strtolower($nn), $bw) && !is_mod()) return __('Bu kullanıcı adı alınamaz.');
    }
    return null;
}

// ================================================================ 2) Kişisel detaylar
route('GET', '/hesap/', function () {
    $u = require_login(); $uvals = user_field_values((int)$u['id']); $missing = [];
    foreach (user_fields() as $uf) if ((int)$uf['required'] && (int)$uf['editable'] && ($uvals[(int)$uf['id']] ?? '') === '') $missing[] = $uf['title'];
    hs_page('kisisel', __('Kişisel detaylar'), hs_view('hesap_kisisel', ['u' => $u, 'uvals' => $uvals, 'missing' => $missing, 'canTitle' => hs_can_custom_title()]));
});
route('POST', '/hesap/', function () {
    x_csrf(); $u = x_login(); $uid = (int)$u['id']; $back = '/hesap/'; $errs = []; $set = [];
    // konum / web sitesi / hakkında: yalnızca formda gelen alanlar değişir
    if (array_key_exists('location', $_POST)) $set['location'] = mb_substr(post('location'), 0, 100);
    if (array_key_exists('website', $_POST)) {
        $web = post('website');
        if ($web !== '' && !preg_match('~^https?://[^\s<>"\']{3,190}$~i', $web)) $errs[] = __('Web sitesi adresi https:// ile başlamalı.'); else $set['website'] = $web;
    }
    if (array_key_exists('about', $_POST)) $set['about'] = mb_substr(post('about'), 0, 1000);
    if (can('use_signature') && isset($_POST['signature'])) $set['signature'] = mb_substr(post('signature'), 0, max(0, (int)setting('signature_max', '300')));     // imza artık /hesap/imza/ sayfasında; eski istemciler için
    // özel profil alanları: eski doğrulama aynen (zorunlu alanlar zorunlu kalır)
    $ferr = []; $fv = fields_collect(user_fields(), is_array($_POST['uf'] ?? null) ? $_POST['uf'] : [], $ferr, true);
    foreach (array_unique($ferr) as $m) $errs[] = $m;
    // özel başlık (ünvan)
    if (array_key_exists('title', $_POST) && hs_can_custom_title()) {
        $t = mb_substr(trim((string)preg_replace('~[\x00-\x1F\x7F\s]+~u', ' ', post('title'))), 0, 100);
        if ($t !== '' && !is_mod() && filter_bad_words($t) !== $t) $errs[] = __('Bu ünvan kullanılamaz.'); else $set['title'] = $t;
    }
    // doğum tarihi: üye yalnızca boşken (bir kez) girer; yönetici/moderatör değiştirebilir
    if ((array_key_exists('dob_d', $_POST) || array_key_exists('dob_m', $_POST) || array_key_exists('dob_y', $_POST)) && hs_dob_editable($u)) {
        $dd = (int)post('dob_d'); $dm = (int)post('dob_m'); $dy = (int)post('dob_y');
        if ($dd || $dm || $dy) {
            if (!$dd || !$dm || !$dy || $dy < 1900 || !checkdate($dm, $dd, $dy)) $errs[] = __('Doğum tarihinizi seçin.');
            else {
                $dob = sprintf('%04d-%02d-%02d', $dy, $dm, $dd); $age = (int)(new DateTime($dob))->diff(new DateTime('today'))->y; $minAge = max(0, (int)setting('min_age', '13'));
                if ($age < $minAge) $errs[] = __('En az {n} yaşında olmalısınız.', ['n' => $minAge]); elseif ($age > 110) $errs[] = __('Doğum tarihi geçersiz görünüyor.'); else $set['dob'] = $dob;
            }
        } elseif (setting('require_dob', '0') === '1' && (string)($u['dob'] ?? '') === '') $errs[] = __('Doğum tarihinizi seçin.');
    }
    // kullanıcı adı (yönetimde izin verildiyse)
    $rename = null;
    if (setting('username_change') === '1' && array_key_exists('username', $_POST) && ($nn = post('username')) !== '' && $nn !== $u['username']) {
        if (($e = hs_username_error($u, $nn)) !== null) $errs[] = $e; else $rename = $nn;
    }
    if ($errs) hs_fail($errs, $back);
    [$mnErr, $mnMsg] = hs_apply_mail_news($u, $_POST); if ($mnErr !== null) hs_fail([$mnErr], $back);        // bülten kutusu (e-posta altyapısı sözleşmesi); hata varsa HİÇBİR alan kaydedilmez
    // ---- kayıt
    user_fields_save($uid, $fv);
    if ($rename !== null) {
        q('UPDATE users SET username=?, username_lc=? WHERE id=?', [$rename, mb_strtolower($rename), $uid]);
        foreach (username_columns() as [$t, $c, $k]) q("UPDATE `$t` SET `$c`=? WHERE `$k`=?", [$rename, $uid]);
        user_pref_set($uid, 'username_changed_at', (string)time());
    }
    if ($set) q('UPDATE users SET ' . implode(',', array_map(fn($k) => "`$k`=?", array_keys($set))) . ' WHERE id=?', array_merge(array_values($set), [$uid]));
    $in = $_POST; hs_pairs($in, ['show_birth_year' => 'show_birthday']); hs_save_flags($uid, ['show_birthday', 'show_birth_year'], $in);
    page_cache_bump();
    x_ok(($rename !== null ? __('Kaydedildi — kullanıcı adınız değiştirildi.') : __('Kaydedildi.')) . ($mnMsg !== '' ? ' ' . $mnMsg : ''), x_lazy(function () use ($uid, $rename) {
        $n = one('SELECT * FROM users WHERE id=?', [$uid]) ?: [];
        $rep = [['sel' => '#hs-username', 'html' => hs_username_block($n)], ['sel' => '#hs-dob', 'html' => hs_dob_block($n)]];
        if (array_key_exists('mail_news', $_POST)) $rep[] = ['sel' => '#hs-mailnews', 'html' => hs_mail_news_block($n)];
        if ($rename !== null) $rep[] = ['sel' => '.uchip .hide-s', 'html' => '<span class="hide-s">' . e($rename) . '</span>'];
        return ['replace' => $rep];
    }), $back);
});
/** E-posta değiştirme penceresi (Kişisel detaylar → «Değiştir»); JavaScript yoksa aynı içerik tam sayfada. İşlem: POST /hesap/eposta/ (routes_account.php). */
route('GET', '/hesap/eposta/', function () {
    $u = x_dlg_user();
    x_dialog('hesap_eposta', ['u' => $u, 'pend' => explode('|', hs_pref_fresh((int)$u['id'], 'email_change'))[0], 'back' => safe_path(get('back'), '/hesap/')], __('E-posta adresini değiştir'));
});

// ================================================================ 3) Şifre ve güvenlik
route('GET', '/hesap/guvenlik/', function () {
    $u = require_login(); $uid = (int)$u['id'];
    $links = (int)val('SELECT COUNT(*) FROM social_accounts WHERE user_id=?', [$uid]);
    hs_page('guvenlik', __('Şifre ve güvenlik'), hs_view('hesap_guvenlik', ['u' => $u, 'pwMin' => max(6, (int)setting('password_min', '8')), 'links' => $links, 'oauth' => (bool)oauth_active()]));
});

// ================================================================ 4) Gizlilik (+ verilerimi indir, hesabı kapat: routes_account.php)
route('GET', '/hesap/gizlilik/', function () {
    $u = require_login();
    hs_page('gizlilik', __('Gizlilik'), hs_view('hesap_gizlilik', ['u' => $u]));
});
route('POST', '/hesap/gizlilik/', function () {
    x_csrf(); $u = x_login(); $uid = (int)$u['id']; $back = '/hesap/gizlilik/';
    [$mnErr, $mnMsg] = hs_apply_mail_news($u, $_POST); if ($mnErr !== null) hs_fail([$mnErr], $back);          // bülten kutusu (e-posta altyapısı sözleşmesi)
    foreach (array_keys(PRIVACY_KEYS) as $k) if (array_key_exists($k, $_POST) && isset(PRIVACY_LEVELS[post($k)])) user_pref_set($uid, $k, post($k));
    $in = $_POST; hs_pairs($in, ['show_current_activity' => 'show_online_status', 'show_birth_year' => 'show_birthday']);
    hs_save_flags($uid, ['show_online_status', 'show_current_activity', 'show_birthday', 'show_birth_year'], $in);
    page_cache_bump();
    x_ok(__('Kaydedildi.') . ($mnMsg !== '' ? ' ' . $mnMsg : ''), x_lazy(fn() => array_key_exists('mail_news', $_POST) ? ['replace' => [['sel' => '#hs-mailnews', 'html' => hs_mail_news_block($u)]]] : []), $back);
});

// ================================================================ 5) Tercihler
const HS_PREF_FLAGS = ['notify_email_reply', 'notify_email_quote', 'notify_email_pm', 'autowatch_create', 'autowatch_create_email', 'autowatch_reply', 'autowatch_reply_email',
    'show_signatures', 'show_online_status', 'show_current_activity', 'alert_reply', 'alert_quote', 'alert_reaction', 'alert_follow', 'alert_profile_post', 'alert_pm'];
route('GET', '/hesap/tercihler/', function () {
    $u = require_login();
    hs_page('tercihler', __('Tercihler'), hs_view('hesap_tercihler', ['u' => $u]));
});
route('POST', '/hesap/tercihler/', function () {
    x_csrf(); $u = x_login(); $uid = (int)$u['id']; $back = '/hesap/tercihler/'; $tz = null; $lang = null;
    if (array_key_exists('timezone', $_POST)) {
        $tz = post('timezone');
        if ($tz !== '' && !in_array($tz, DateTimeZone::listIdentifiers(), true)) hs_fail([__('Geçersiz saat dilimi.')], $back);
    }
    if (array_key_exists('lang', $_POST) && hs_lang_choice() && isset(lang_enabled()[post('lang')])) $lang = post('lang');       // bilinmeyen / pasif dil ya da kapalı dil seçimi: sessizce yok sayılır, diğer tercihler yine kaydedilir
    [$mnErr, $mnMsg] = hs_apply_mail_news($u, $_POST); if ($mnErr !== null) hs_fail([$mnErr], $back);          // bülten kutusu (e-posta altyapısı sözleşmesi)
    $in = $_POST; hs_pairs($in, ['show_current_activity' => 'show_online_status', 'autowatch_create_email' => 'autowatch_create', 'autowatch_reply_email' => 'autowatch_reply']);
    hs_save_flags($uid, HS_PREF_FLAGS, $in);
    if ($tz !== null) user_pref_set($uid, 'timezone', $tz);
    $msg = __('Kaydedildi.'); $swap = false;
    if ($lang !== null) {
        $swap = $lang !== lang_code();                                           // kullanılan arayüz dili değişiyor: sayfa yeni dilde yeniden yüklenir, ileti de yeni dilde verilir
        user_pref_set($uid, 'lang', $lang); hs_lang_cookie($lang);
        if ($swap) $msg = __in($lang, fn() => __('Kaydedildi.'));
    }
    page_cache_bump();
    x_ok($msg . ($mnMsg !== '' ? ' ' . $mnMsg : ''), $swap ? ['reload' => true] : x_lazy(fn() => array_key_exists('mail_news', $_POST) ? ['replace' => [['sel' => '#hs-mailnews', 'html' => hs_mail_news_block($u, false)]]] : []), $back);
});
// Eski «Bildirim tercihleri» formu (e-posta kutuları p[…]) bu adrese gönderirdi: tercihler yine kaydedilir, sayfa Tercihler'e yönlenir.
route('POST', '/hesap/bildirimler/', function () {
    x_csrf(); $u = x_login(); $in = is_array($_POST['p'] ?? null) ? $_POST['p'] : [];
    foreach (['notify_email_reply', 'notify_email_pm', 'notify_email_quote'] as $k) user_pref_set((int)$u['id'], $k, ($in[$k] ?? '0') === '1' ? '1' : '0');
    x_ok(__('Tercihleriniz kaydedildi.'), [], '/hesap/tercihler/');
});

// ================================================================ 6) İmza
route('GET', '/hesap/imza/', function () {
    $u = require_login(); if (!can('use_signature')) forbid();
    hs_page('imza', __('İmza'), hs_view('hesap_imza', ['u' => $u, 'max' => max(0, (int)setting('signature_max', '300'))]));
});
route('POST', '/hesap/imza/', function () {
    x_csrf(); $u = x_login(); if (!can('use_signature')) x_deny(__('Hesabınızın imza kullanma izni yok.'));
    $back = '/hesap/imza/'; $max = max(0, (int)setting('signature_max', '300')); $m = $_POST['message'] ?? '';
    if (!is_string($m)) x_fail(__('Geçersiz istek.'), 400, $back);
    $m = trim($m); if (post('clear') === '1') $m = '';
    if ($m !== '' && $max < 1) x_fail(__('İmza özelliği şu an kapalı.'), 422, $back);
    if (mb_strlen($m) > $max) x_fail(__('İmza en çok {max} karakter olabilir (şu an {n}; biçimlendirme kodları da sayılır).', ['max' => $max, 'n' => mb_strlen($m)]), 422, $back);
    q('UPDATE users SET signature=? WHERE id=?', [$m, $u['id']]); page_cache_bump();
    x_ok($m === '' ? __('İmzanız silindi.') : __('Kaydedildi.'), x_lazy(fn() => ['replace' => [['sel' => '#hs-sigprev', 'html' => hs_sig_preview($m)]]]), $back);
});
function hs_sig_preview(string $sig): string
{
    return '<div id="hs-sigprev" class="hs-sigbox">' . (trim($sig) !== '' ? '<div class="msg-sig">' . BBCode::render($sig) . '</div>' : '<div class="hs-hint">' . __e('İmzanız boş; mesajlarınızın altında bir şey görünmez.') . '</div>') . '</div>';
}

// ================================================================ 7) Takip ettiklerim / Takipçilerim
/** Çevrimiçi (ve çevrimiçi durumunu gizlememiş) üyeler: [id, …]. «Çevrimiçi durumumu göster» tercihine uyulur. */
function hs_online_ids(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
    $in = implode(',', $ids); $win = max(1, (int)setting('online_window', '15')) * 60;
    $hide = array_map('intval', array_column(all("SELECT user_id FROM user_prefs WHERE k='show_online_status' AND v='0' AND user_id IN ($in)"), 'user_id'));
    $on = array_map('intval', array_column(all("SELECT id FROM users WHERE last_seen>? AND id IN ($in)", [time() - $win]), 'id'));
    return array_values(array_diff($on, $hide));
}
function hs_user_row(array $r, string $actions, bool $online): string
{
    $t = user_title_for($r); $href = e(url_user($r));
    return '<li class="hs-u" id="hs-u-' . (int)$r['id'] . '"><a class="hs-u-av" href="' . $href . '" tabindex="-1" aria-hidden="true">' . ui_avatar((int)$r['id'], (int)$r['avatar_ver'], (string)$r['username'], 'm', 'm')
        . ($online ? '<i class="hs-on" title="' . __e('Çevrimiçi') . '"></i>' : '') . '</a><div class="hs-u-i"><a class="hs-u-n" href="' . $href . '">' . e($r['username']) . '</a>'
        . ($t !== '' ? '<small>' . e($t) . '</small>' : '') . ($online ? '<small class="hs-u-on">' . __e('Çevrimiçi') . '</small>' : '') . '</div>' . $actions . '</li>';
}
function hs_follow_counts(int $uid): array
{
    return [(int)val("SELECT COUNT(*) FROM follows f JOIN users u ON u.id=f.follow_user_id WHERE f.user_id=? AND u.state='valid'", [$uid]),
            (int)val("SELECT COUNT(*) FROM follows f JOIN users u ON u.id=f.user_id WHERE f.follow_user_id=? AND u.state='valid'", [$uid])];
}
function hs_follow_tabs(string $tab, int $nFollowing, int $nFollowers): string
{
    return '<div class="hs-tabs" id="hs-tabs" role="navigation" aria-label="' . __e('Takip sekmeleri') . '"><a href="/hesap/takip-ettiklerim/"' . ($tab === 'following' ? ' class="on" aria-current="page"' : '') . '>' . __e('Takip ettiklerim') . ' <b>' . num($nFollowing) . '</b></a>'
        . '<a href="/hesap/takip-ettiklerim/takipciler/"' . ($tab === 'followers' ? ' class="on" aria-current="page"' : '') . '>' . __e('Takipçilerim') . ' <b>' . num($nFollowers) . '</b></a></div>';
}
function hs_follow_actions(int $id, bool $following, string $tab, int $page): string
{
    return '<div class="hs-u-a" id="hs-ua-' . $id . '"><form method="post" action="/hesap/takip-ettiklerim/' . $id . '/' . ($following ? 'birak' : 'takip') . '/" data-ajax>' . csrf_field()
        . '<input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="sayfa" value="' . $page . '"><button class="btn sm' . ($following ? ' ghost' : '') . '">' . ($following ? __e('Takibi bırak') : __e('Takip et')) . '</button></form></div>';
}
/** Liste (+ sayfalama): sayfada ve işlem yanıtında aynı kutu (#hs-ulist). */
function hs_follow_list(array $u, string $tab, int $page): string
{
    $uid = (int)$u['id']; $following = $tab === 'following'; $per = 30;
    [$nFing, $nFers] = hs_follow_counts($uid); $pg = paginate($following ? $nFing : $nFers, $per, $page);
    $col = $following ? 'f.follow_user_id' : 'f.user_id'; $me = $following ? 'f.user_id' : 'f.follow_user_id';
    $rows = all("SELECT u.* FROM follows f JOIN users u ON u.id=$col WHERE $me=? AND u.state='valid' ORDER BY f.created_at DESC, u.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$uid]);
    $ids = array_map('intval', array_column($rows, 'id'));
    $mine = $following ? array_fill_keys($ids, true) : array_fill_keys(array_map('intval', array_column($ids ? all('SELECT follow_user_id FROM follows WHERE user_id=? AND follow_user_id IN (' . implode(',', $ids) . ')', [$uid]) : [], 'follow_user_id')), true);
    $online = array_fill_keys(hs_online_ids($ids), true); $canFollow = can('follow');
    $h = '<div id="hs-ulist">';
    if (!$rows) $h .= '<div class="hs-empty">' . ($following ? __e('Henüz kimseyi takip etmiyorsunuz. Bir üyenin profilindeki «Takip et» düğmesini kullanabilirsiniz.') : __e('Sizi takip eden henüz kimse yok.')) . '</div>';
    else {
        $h .= '<ul class="hs-ul">';
        foreach ($rows as $r) {
            $isF = isset($mine[(int)$r['id']]);
            $h .= hs_user_row($r, ($isF || $canFollow) ? hs_follow_actions((int)$r['id'], $isF, $tab, $pg['page']) : '', isset($online[(int)$r['id']]));
        }
        $h .= '</ul>';
    }
    $base = $following ? '/hesap/takip-ettiklerim/' : '/hesap/takip-ettiklerim/takipciler/';
    return $h . pager($pg, fn($p) => $base . '?sayfa=' . $p) . '</div>';
}
(function () {
    foreach (['following' => '/hesap/takip-ettiklerim/', 'followers' => '/hesap/takip-ettiklerim/takipciler/'] as $tabKey => $path) {
        route('GET', $path, function () use ($tabKey) {
            $u = require_login(); [$a, $b] = hs_follow_counts((int)$u['id']);
            hs_page('takip', $tabKey === 'following' ? __('Takip ettiklerim') : __('Takipçilerim'), hs_view('hesap_takip', ['tabs' => hs_follow_tabs($tabKey, $a, $b), 'list' => hs_follow_list($u, $tabKey, (int)get('sayfa', '1')), 'tab' => $tabKey]));
        });
    }
})();
route('POST', '/hesap/takip-ettiklerim/(?<id>\d+)/(?<act>takip|birak)/', function (string $id, string $act) {
    x_csrf(); $u = x_login(); $uid = (int)$u['id']; $tid = (int)$id; $tab = post('tab') === 'followers' ? 'followers' : 'following';
    $back = $tab === 'followers' ? '/hesap/takip-ettiklerim/takipciler/' : '/hesap/takip-ettiklerim/';
    if (!rate_limit('hsfollow:' . $uid, 120, 3600)) x_fail(__('Çok fazla istek gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.'), 429, $back);
    if ($tid === $uid) x_fail(__('Kendinizi takip edemezsiniz.'), 422, $back);
    $f = one("SELECT * FROM users WHERE id=? AND state='valid'", [$tid]) ?: x_missing(__('Üye bulunamadı.'));
    if ($act === 'birak') { q('DELETE FROM follows WHERE user_id=? AND follow_user_id=?', [$uid, $tid]); $msg = __('«{ad}» takibi bırakıldı.', ['ad' => $f['username']]); }
    else {
        if (!can('follow')) x_deny(__('Üyeleri takip etme izniniz yok.'));
        if (val('SELECT 1 FROM ignores WHERE user_id=? AND ignored_user_id=?', [$uid, $tid])) x_fail(__('Yok saydığınız üyeyi takip edemezsiniz.'), 422, $back);
        if (!val('SELECT 1 FROM follows WHERE user_id=? AND follow_user_id=?', [$uid, $tid])) { q('INSERT INTO follows (user_id,follow_user_id,created_at) VALUES (?,?,?)', [$uid, $tid, time()]); alert($tid, 'follow', $u, 'user', $uid); }
        $msg = __('«{ad}» takip ediliyor.', ['ad' => $f['username']]);
    }
    x_ok($msg, x_lazy(function () use ($u, $tab) {
        [$a, $b] = hs_follow_counts((int)$u['id']);
        return ['replace' => [['sel' => '#hs-ulist', 'html' => hs_follow_list($u, $tab, (int)post('sayfa', '1'))], ['sel' => '#hs-tabs', 'html' => hs_follow_tabs($tab, $a, $b)]]];
    }), $back);
});

// ================================================================ 8) Yok sayılanlar
function hs_ignore_list(int $uid): string
{
    $rows = all('SELECT u.* FROM ignores i JOIN users u ON u.id=i.ignored_user_id WHERE i.user_id=? ORDER BY u.username_lc LIMIT 500', [$uid]);
    if (!$rows) return '<div id="hs-ignlist"><div class="hs-empty">' . __e('Yok saydığınız üye yok.') . '</div></div>';
    $h = '<div id="hs-ignlist"><ul class="hs-ul">';
    foreach ($rows as $r) $h .= hs_user_row($r, '<div class="hs-u-a"><form method="post" action="/hesap/yok-sayilanlar/' . (int)$r['id'] . '/kaldir/" data-ajax>' . csrf_field() . '<button class="btn sm ghost">' . __e('Yok saymayı bırak') . '</button></form></div>', false);
    return $h . '</ul></div>';
}
route('GET', '/hesap/yok-sayilanlar/', function () {
    $u = require_login();
    hs_page('yoksay', __('Yok sayılanlar'), hs_view('hesap_yoksay', ['list' => hs_ignore_list((int)$u['id'])]));
});
route('POST', '/hesap/yok-sayilanlar/', function () {
    x_csrf(); $u = x_login(); $uid = (int)$u['id']; $back = '/hesap/yok-sayilanlar/';
    if (!rate_limit('hsignore:' . $uid, 60, 3600)) x_fail(__('Çok fazla istek gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.'), 429, $back);
    // üye adı otomatik tamamlama (uye.js) seçilen adın ardına «, » koyar: virgülle ayrılmış birden fazla ad kabul edilir
    $names = array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', post('username'))), fn($n) => $n !== ''))), 0, 10);
    if (!$names) x_fail(__('Yok sayılacak üyenin adını yazın.'), 422, $back);
    $added = []; $errs = [];
    foreach ($names as $name) {
        $t = one("SELECT * FROM users WHERE username_lc=? AND state='valid'", [mb_strtolower($name)]);
        if (!$t) { $errs[] = __('“{ad}” adlı üye bulunamadı.', ['ad' => $name]); continue; }
        if ((int)$t['id'] === $uid) { $errs[] = __('Kendinizi yok sayamazsınız.'); continue; }
        if ($t['is_admin'] || $t['is_mod']) { $errs[] = __('Yönetici ve moderatörler yok sayılamaz.'); continue; }
        if (val('SELECT 1 FROM ignores WHERE user_id=? AND ignored_user_id=?', [$uid, $t['id']])) { $errs[] = __('“{ad}” zaten yok sayılıyor.', ['ad' => $t['username']]); continue; }
        q('INSERT IGNORE INTO ignores (user_id,ignored_user_id) VALUES (?,?)', [$uid, $t['id']]);
        q('DELETE FROM follows WHERE user_id=? AND follow_user_id=?', [$uid, $t['id']]);               // yok sayılan üye takip edilemez (profil sayfasındaki «Yok say» ile aynı kural)
        $added[] = (string)$t['username'];
    }
    if (!$added) x_fail(implode(' ', $errs), 422, $back);
    x_ok((count($added) === 1 ? __('«{ad}» yok sayılıyor.', ['ad' => $added[0]]) : __('{n} üye yok sayılıyor.', ['n' => count($added)])) . ($errs ? ' ' . implode(' ', $errs) : ''),
        x_lazy(fn() => ['replace' => [['sel' => '#hs-ignlist', 'html' => hs_ignore_list($uid)]]]), $back);
});
route('POST', '/hesap/yok-sayilanlar/(?<id>\d+)/kaldir/', function (string $id) {
    x_csrf(); $u = x_login(); $uid = (int)$u['id'];
    $name = (string)(val('SELECT username FROM users WHERE id=?', [(int)$id]) ?? __('Üye'));
    q('DELETE FROM ignores WHERE user_id=? AND ignored_user_id=?', [$uid, (int)$id]);
    x_ok(__('«{ad}» artık yok sayılmıyor.', ['ad' => $name]), x_lazy(fn() => ['replace' => [['sel' => '#hs-ignlist', 'html' => hs_ignore_list($uid)]]]), '/hesap/yok-sayilanlar/');
});

// ================================================================ 9) Bildirimler · Alınan tepkiler · Yer imleri
route('GET', '/hesap/bildirimler/', function () {
    $u = require_login(); $uid = (int)$u['id'];
    $pg = paginate((int)val('SELECT COUNT(*) FROM alerts WHERE user_id=?', [$uid]), 30, (int)get('sayfa', '1'));
    $alerts = all("SELECT a.*, fu.avatar_ver FROM alerts a LEFT JOIN users fu ON fu.id=a.from_user_id WHERE a.user_id=? ORDER BY a.created_at DESC, a.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$uid]);
    hs_page('bildirimler', __('Bildirimler'), hs_view('hesap_bildirimler', ['alerts' => $alerts, 'pg' => $pg]));
    // gösterilen bildirimler okundu sayılır (sayfa çizildikten sonra: bu açılışta okunmamış olanlar boyalı görünür)
    $unseen = array_map('intval', array_column(array_filter($alerts, fn($a) => !(int)$a['read_at']), 'id'));
    if ($unseen) q('UPDATE alerts SET read_at=? WHERE user_id=? AND read_at=0 AND id IN (' . implode(',', $unseen) . ')', [time(), $uid]);
    q('UPDATE users SET alerts_unread=(SELECT COUNT(*) FROM alerts WHERE user_id=? AND read_at=0) WHERE id=?', [$uid, $uid]);
});
route('POST', '/hesap/bildirimler/okundu/', function () {
    x_csrf(); $u = x_login(); $uid = (int)$u['id'];
    q('UPDATE alerts SET read_at=? WHERE user_id=? AND read_at=0', [time(), $uid]); q('UPDATE users SET alerts_unread=0 WHERE id=?', [$uid]);
    x_ok(__('Tüm bildirimler okundu sayıldı.'), ['remove' => ['.ibtn[data-pop="alerts"] .ibadge', '[data-hs-badge="bildirimler"]']], safe_path(post('back'), '/hesap/bildirimler/'));
});

route('GET', '/hesap/tepkiler/', function () {
    $u = require_login(); $uid = (int)$u['id']; $types = x_rtypes(); $tur = (int)get('tur');
    $from = "FROM reactions r JOIN posts p ON p.id=r.post_id AND p.state='visible' JOIN threads t ON t.id=p.thread_id AND t.state='visible'";     // yalnızca görünür mesajlardaki tepkiler
    $counts = array_column(all("SELECT r.reaction_id k, COUNT(*) c $from WHERE r.content_user_id=? GROUP BY r.reaction_id", [$uid]), 'c', 'k');
    $tur = isset($types[$tur]) ? $tur : 0; $total = array_sum(array_map('intval', $counts));
    $pg = paginate($tur ? (int)($counts[$tur] ?? 0) : $total, 25, (int)get('sayfa', '1'));
    $rows = all("SELECT r.id, r.post_id, r.reaction_id, r.created_at, u.id uid, u.username, u.avatar_ver, t.title ttitle, p.message $from LEFT JOIN users u ON u.id=r.user_id WHERE r.content_user_id=?"
        . ($tur ? ' AND r.reaction_id=' . $tur : '') . " ORDER BY r.created_at DESC, r.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$uid]);
    hs_page('tepkiler', __('Alınan tepkiler'), hs_view('hesap_tepkiler', ['rows' => $rows, 'pg' => $pg, 'types' => $types, 'counts' => $counts, 'total' => $total, 'tur' => $tur]));
});

function hs_bookmarks_html(int $uid, int $page): string
{
    // silinmiş / onay bekleyen mesajın (ya da silinmiş konunun) metni, yer imi eklenmiş olsa bile yalnız moderatöre gösterilir; sayaç ve liste AYNI koşulu kullanır (sayfalama tutarlı kalır)
    $vis = is_mod() ? '' : " AND p.state='visible' AND t.state='visible'";
    $pg = paginate((int)val("SELECT COUNT(*) FROM bookmarks b JOIN posts p ON p.id=b.post_id JOIN threads t ON t.id=p.thread_id WHERE b.user_id=?$vis", [$uid]), 25, $page);
    $rows = all("SELECT b.*, p.message, p.username pname, t.title FROM bookmarks b JOIN posts p ON p.id=b.post_id JOIN threads t ON t.id=p.thread_id WHERE b.user_id=?$vis ORDER BY b.created_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$uid]);
    return hs_view('hesap_yerimleri', ['rows' => $rows, 'pg' => $pg]);
}
route('GET', '/hesap/yer-imleri/', function () {
    $u = require_login();
    hs_page('yerimleri', __('Yer imleri'), hs_bookmarks_html((int)$u['id'], (int)get('sayfa', '1')));
});
route('POST', '/hesap/yer-imleri/(?<id>\d+)/kaldir/', function (string $id) {
    x_csrf(); $u = x_login(); $uid = (int)$u['id'];
    q('DELETE FROM bookmarks WHERE user_id=? AND post_id=?', [$uid, (int)$id]);
    x_ok(__('Yer imi kaldırıldı.'), x_lazy(fn() => ['replace' => [['sel' => '#hs-bmlist', 'html' => hs_bookmarks_html($uid, (int)post('sayfa', '1'))]]]), '/hesap/yer-imleri/');
});

// ================================================================ 10) başka modüllerin kullandığı işlevler
/**
 * Bu izleyici mesajların altındaki imzaları görmek istiyor mu? (Tercihler → «Mesajlarda üyelerin imzalarını göster»; varsayılan: evet; misafir her zaman görür.)
 * Konu görünümü: `<?php if ($a && signatures_visible($me) && can('use_signature', $a) && …): ?>` (app/views/_post.php).
 */
function signatures_visible(?array $viewer): bool { return !$viewer || user_pref((int)$viewer['id'], 'show_signatures', '1') === '1'; }
/** Konu açınca / yanıt yazınca otomatik takip (Tercihler → İçerik seçenekleri). $kind: 'create' | 'reply'. Varsayılan: ikisi de açık, e-postalı. */
function autowatch_apply(array $u, int $tid, string $kind): void
{
    $uid = (int)$u['id']; $k = $kind === 'create' ? 'autowatch_create' : 'autowatch_reply';
    if (user_pref($uid, $k, '1') !== '1') return;
    q('INSERT IGNORE INTO thread_watch (user_id,thread_id,email_notify) VALUES (?,?,?)', [$uid, $tid, user_pref($uid, $k . '_email', '1') === '1' ? 1 : 0]);
}
/** Üye bu türde SİTE İÇİ bildirim istiyor mu? (Tercihler → bildirim türleri; yalnız üyenin kapatabildiği türler.) E-posta ayrı karardır. */
function alert_wanted(int $uid, string $type): bool
{
    return !in_array($type, ['reply', 'quote', 'reaction', 'follow', 'profile_post', 'pm'], true) || user_pref($uid, 'alert_' . $type, '1') !== '0';
}
