<?php
declare(strict_types=1);
/**
 * Sosyal giriş: Google ve Facebook (OAuth 2.0 yetkilendirme kodu akışı).
 * Güvenlik: durum (state) oturuma bağlı ve tek kullanımlık, PKCE (Google), yönlendirme adresi sabit (Forum adresi ayarı),
 * dış istekler TLS doğrulamalı, jeton SAKLANMAZ (yalnızca sağlayıcının kullanıcı numarası), e-posta eşleşmesinde otomatik
 * bağlama yalnızca sağlayıcının doğruladığı e-postada; aksi halde hesabın parolası istenir.
 * Anahtarlar Yönetim → Ayarlar → Sosyal giriş sayfasından girilir.
 */
function oauth_providers(): array
{
    $v = (string)setting('facebook_graph_version', 'v23.0'); if (!preg_match('~^v\d{1,2}\.\d$~', $v)) $v = 'v23.0';
    $p = [
        'google' => ['title' => 'Google', 'on' => setting('google_enabled') === '1', 'id' => trim((string)setting('google_client_id')), 'secret' => trim((string)setting('google_client_secret')),
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token',
            'info' => 'https://openidconnect.googleapis.com/v1/userinfo', 'scope' => 'openid email profile', 'pkce' => true],
        'facebook' => ['title' => 'Facebook', 'on' => setting('facebook_enabled') === '1', 'id' => trim((string)setting('facebook_app_id')), 'secret' => trim((string)setting('facebook_app_secret')),
            'auth' => "https://www.facebook.com/$v/dialog/oauth", 'token' => "https://graph.facebook.com/$v/oauth/access_token",
            'info' => "https://graph.facebook.com/$v/me", 'scope' => 'email,public_profile', 'pkce' => false],
    ];
    $dev = cfg('debug') ? rtrim((string)setting('dev_oauth_base', ''), '/') : '';          // yalnızca yerel sınama (hata ayıklama açıkken)
    if ($dev !== '') foreach ($p as $k => $x) $p[$k] = ['auth' => "$dev/$k/authorize", 'token' => "$dev/$k/token", 'info' => "$dev/$k/userinfo"] + $x;
    return $p;
}
/** Etkin ve anahtarları girilmiş sağlayıcılar (düğmeler yalnızca bunlar için gösterilir). */
function oauth_active(): array { return array_filter(oauth_providers(), fn($p) => $p['on'] && $p['id'] !== '' && $p['secret'] !== ''); }
function oauth_redirect_uri(string $p): string { return site_url() . '/auth/' . $p . '/callback/'; }
function oauth_b64url(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }

/** Yetkilendirme adresi + oturumdaki durum kaydı. $mode: login | link (giriş yapmış üye hesap bağlar). */
function oauth_start_url(string $p, string $git, string $mode): string
{
    $pr = oauth_providers()[$p];
    $state = bin2hex(random_bytes(16)); $verifier = oauth_b64url(random_bytes(48));
    $_SESSION['oauth'] = ['p' => $p, 'state' => $state, 'v' => $verifier, 'git' => $git, 'mode' => $mode, 't' => time()];
    $q = ['client_id' => $pr['id'], 'redirect_uri' => oauth_redirect_uri($p), 'response_type' => 'code', 'scope' => $pr['scope'], 'state' => $state];
    if ($pr['pkce']) { $q['code_challenge'] = oauth_b64url(hash('sha256', $verifier, true)); $q['code_challenge_method'] = 'S256'; }
    if ($p === 'google') $q['prompt'] = 'select_account';
    return $pr['auth'] . '?' . http_build_query($q);
}
/** Yetkilendirme kodunu erişim jetonuna çevirir (sunucudan sunucuya, gizli anahtarla). */
function oauth_exchange(string $p, string $code, string $verifier): ?string
{
    $pr = oauth_providers()[$p];
    $form = ['code' => $code, 'client_id' => $pr['id'], 'client_secret' => $pr['secret'], 'redirect_uri' => oauth_redirect_uri($p), 'grant_type' => 'authorization_code'];
    if ($pr['pkce']) $form['code_verifier'] = $verifier;
    $r = http_json('POST', $pr['token'], ['form' => $form]);
    return is_array($r) && !empty($r['access_token']) && is_string($r['access_token']) ? $r['access_token'] : null;
}
/** Sağlayıcıdan üye bilgisi: ['uid','email','verified','name'] ya da null. */
function oauth_profile(string $p, string $tok): ?array
{
    $pr = oauth_providers()[$p];
    if ($p === 'google') {
        $r = http_json('GET', $pr['info'], ['bearer' => $tok]);
        if (!$r || empty($r['sub'])) return null;
        $ev = $r['email_verified'] ?? false;
        $prof = ['uid' => (string)$r['sub'], 'email' => (string)($r['email'] ?? ''), 'verified' => $ev === true || $ev === 'true', 'name' => (string)($r['name'] ?? '')];
    } else {
        $r = http_json('GET', $pr['info'] . '?' . http_build_query(['fields' => 'id,name,email', 'access_token' => $tok, 'appsecret_proof' => hash_hmac('sha256', $tok, $pr['secret'])]));
        if (!$r || empty($r['id'])) return null;
        $em = (string)($r['email'] ?? '');       // Facebook yalnızca doğrulanmış birincil e-postayı döndürür
        $prof = ['uid' => (string)$r['id'], 'email' => $em, 'verified' => $em !== '', 'name' => (string)($r['name'] ?? '')];
    }
    $prof['email'] = mb_strtolower(trim($prof['email']));
    if (!preg_match('~^[A-Za-z0-9_.\-]{1,64}$~', $prof['uid'])) return null;
    if ($prof['email'] !== '' && !filter_var($prof['email'], FILTER_VALIDATE_EMAIL)) $prof['email'] = '';
    return $prof;
}
function oauth_letters(int $n): string { $s = ''; for ($i = 0; $i < $n; $i++) $s .= chr(97 + random_int(0, 25)); return $s; }
/** Sağlayıcıdaki addan, kurallara uyan benzersiz kullanıcı adı üretir. */
function oauth_username(string $name, string $email): string
{
    $base = trim((string)preg_replace('~\s+~u', ' ', (string)preg_replace('~[^\p{L}\p{N}_. \-]+~u', '', $name)));
    if (mb_strlen($base) < 3) $base = trim((string)preg_replace('~[^\p{L}\p{N}_.\-]+~u', '', (string)strstr($email, '@', true)));
    $base = mb_substr($base, 0, 30); if (mb_strlen($base) < 3) $base = 'uye';
    $try = $base;
    for ($i = 0; $i < 12; $i++) {
        if (username_error($try) === null) return $try;
        $try = $base . ' ' . oauth_letters(4);              // rakam değil harf: eski forumdaki “kullanıcı adında rakam olmaz” kuralı yüzünden
    }
    return 'uye' . oauth_letters(8);
}
/** Bağlı hesabı oturuma alır (yasak/devre dışı/onay bekleyen hesaplar alınmaz). Her durumda yönlendirir. */
function oauth_login_user(array $u, string $p, array $prof, string $git): void
{
    if ($u['is_banned'] && user_is_banned($u)) { flash(__('Bu hesap yasaklanmış.'), 'err'); redirect('/giris/'); }
    if ($u['state'] === 'moderated') { flash(__('Hesabınız yönetici onayı bekliyor.'), 'err'); redirect('/giris/'); }
    if ($u['state'] === 'email_confirm') {
        // sağlayıcı e-postayı doğruladıysa posta kutusunun sahibi odur → hesap DEVRALINIR (eski parola silinir, oturumlar kapanır); değilse doğrulama gerekir
        if ($prof['verified'] && mb_strtolower((string)$u['email']) === $prof['email']) oauth_claim($u, $p, $prof, $git);
        flash(__('E-posta adresinizi doğrulamanız gerekiyor. Size gönderilen e-postadaki bağlantıya tıklayın.'), 'err'); redirect('/giris/');
    }
    if ($u['state'] !== 'valid') { flash(__('Bu hesapla giriş yapılamıyor.'), 'err'); redirect('/giris/'); }
    q('UPDATE social_accounts SET last_login_at=? WHERE provider=? AND provider_uid=?', [time(), $p, $prof['uid']]);
    auth_login((int)$u['id'], true);
    redirect($git);
}
/**
 * E-postası hiç doğrulanmamış (kayıt sonrası bağlantıya tıklanmamış) hesabı, e-postayı doğrulayan sağlayıcı hesabının sahibine DEVREDER.
 * Başkası bu adresle önceden kayıt açıp parola koymuş olabilir ("ön-kayıt" / pre-hijack saldırısı): eski parola silinir ve tüm oturumlar kapatılır.
 */
/** Yeni/devralınan sosyal giriş hesabının durumu: yönetici onayı ayarı + üye temizliği süzgeci (şüpheli kayıt «onay bekliyor»; süzgeç durumu yalnızca SIKILAŞTIRABİLİR: valid → moderated). */
function oauth_new_state(string $username, string $email): string
{
    $state = setting('moderate_new_users') === '1' ? 'moderated' : 'valid';
    if ($state === 'valid' && apply_filters('register_state', $state, ['username' => $username, 'email' => $email]) === 'moderated') $state = 'moderated';
    return $state;
}
function oauth_claim(array $u, string $p, array $prof, string $git): void
{
    $state = oauth_new_state((string)$u['username'], (string)$u['email']);
    q('UPDATE users SET pass_hash=?, state=? WHERE id=?', ['', $state, $u['id']]);
    session_revoke_all((int)$u['id']);
    oauth_link_insert((int)$u['id'], $p, $prof);
    $u['state'] = $state; $u['pass_hash'] = '';
    flash(__('Hesabınız {saglayici} ile doğrulandı. Güvenliğiniz için eski parola silindi; isterseniz “Parolamı unuttum” ile yeni parola belirleyebilirsiniz.', ['saglayici' => oauth_providers()[$p]['title']]));
    oauth_login_user($u, $p, $prof, $git);
}
function oauth_link_insert(int $uid, string $p, array $prof): void
{
    q('INSERT IGNORE INTO social_accounts (user_id,provider,provider_uid,email,name,created_at,last_login_at) VALUES (?,?,?,?,?,?,?)',
        [$uid, $p, $prof['uid'], mb_substr($prof['email'], 0, 190), mb_substr($prof['name'], 0, 190), time(), time()]);
}
/** Geri dönüşten sonra: bağla / oturum aç / yeni üye oluştur. Her yolda yönlendirir. */
function oauth_finish(string $p, array $prof, string $mode, string $git): void
{
    $title = oauth_providers()[$p]['title'];
    // 1) giriş yapmış üye başka bir hesabı bağlıyor
    if ($mode === 'link' && ($me = me())) {
        $ex = one('SELECT user_id FROM social_accounts WHERE provider=? AND provider_uid=?', [$p, $prof['uid']]);
        if ($ex && (int)$ex['user_id'] !== (int)$me['id']) { flash(__('Bu {saglayici} hesabı başka bir üyeye bağlı.', ['saglayici' => $title]), 'err'); redirect('/hesap/bagli-hesaplar/'); }
        if (!$ex) oauth_link_insert((int)$me['id'], $p, $prof);
        flash(__('{saglayici} hesabınız bağlandı.', ['saglayici' => $title])); redirect('/hesap/bagli-hesaplar/');
    }
    // 2) bu sağlayıcı hesabı zaten bir üyeye bağlı → giriş
    $sa = one('SELECT * FROM social_accounts WHERE provider=? AND provider_uid=?', [$p, $prof['uid']]);
    if ($sa) {
        $u = one('SELECT * FROM users WHERE id=?', [$sa['user_id']]);
        if ($u) oauth_login_user($u, $p, $prof, $git);
        q('DELETE FROM social_accounts WHERE id=?', [$sa['id']]);               // üye silinmiş: bağlantıyı temizle, yeni üye gibi devam et
    }
    if ($prof['email'] === '') { flash(__('{saglayici} hesabınız e-posta adresi paylaşmadı; lütfen e-posta ile kayıt olun.', ['saglayici' => $title]), 'err'); redirect('/kayit/'); }
    // 3) aynı e-postalı üye var
    $u = one('SELECT * FROM users WHERE email=? ORDER BY id LIMIT 1', [$prof['email']]);
    if ($u) {
        // 3a) e-postası HİÇ doğrulanmamış hesap + sağlayıcı e-postayı doğruladı → hesap devralınır (ön-kayıt saldırısına karşı eski parola silinir)
        if ($prof['verified'] && $u['state'] === 'email_confirm') oauth_claim($u, $p, $prof, $git);
        // 3b) parolası olmayan (yalnızca sosyal) hesap + doğrulanmış e-posta → otomatik bağla.
        //     Parolalı hesap ASLA e-posta eşleşmesiyle otomatik bağlanmaz: kayıtta e-postayı doğrulamamış biri önceden hesap açıp parola koymuş olabilir
        //     ve gerçek sahip o hesaba sokulurdu. Parola (ya da "Parolamı unuttum" ile e-posta kanıtı) gerekir.
        if ($prof['verified'] && (string)$u['pass_hash'] === '') { oauth_link_insert((int)$u['id'], $p, $prof); oauth_login_user($u, $p, $prof, $git); }
        $_SESSION['oauth_link'] = ['p' => $p, 'uid' => $prof['uid'], 'email' => $prof['email'], 'name' => $prof['name'], 'user_id' => (int)$u['id'], 'git' => $git, 't' => time()];
        redirect('/auth/baglan/');
    }
    // 4) yeni üye
    if (setting('registration_open', '1') !== '1' || setting('social_signup', '1') !== '1') { flash(__('Yeni üye kaydı şu an kapalı.'), 'err'); redirect('/giris/'); }
    if (text_in_patterns($prof['email'], (string)setting('banned_emails'))) { flash(__('Bu e-posta adresiyle kayıt yapılamaz.'), 'err'); redirect('/giris/'); }
    $perHour = (int)setting('register_per_hour', '5');
    if ($perHour > 0 && !rate_limit('kayit:' . ip_key(), $perHour, 3600)) too_many(__('Bu adresten çok fazla kayıt denemesi yapıldı. Daha sonra tekrar deneyin.'));
    $name = oauth_username($prof['name'], $prof['email']);
    $state = oauth_new_state($name, (string)$prof['email']);
    $id = insert('users', ['username' => $name, 'username_lc' => mb_strtolower($name), 'email' => $prof['email'], 'pass_hash' => '', 'group_id' => 2,
        'state' => $state, 'joined_at' => time(), 'last_seen' => time()]);
    oauth_link_insert($id, $p, $prof);
    do_action('user_registered', $id);
    if ($state === 'valid') { auth_login($id, true); flash(__('Hoş geldiniz! Hesabınız {saglayici} ile oluşturuldu.', ['saglayici' => $title])); redirect('/kayit/bulten/?git=' . rawurlencode($git)); }   // bülten izni bir kez sorulur, sonra hedefe
    flash(__('Hesabınız yönetici onayına gönderildi.')); redirect('/giris/');
}
/** Giriş/kayıt formundaki "Google ile devam et" düğmeleri (etkin sağlayıcı yoksa boş). */
function auth_social_html(string $git): string
{
    $act = oauth_active(); if (!$act) return '';
    $ic = ['google' => '<svg viewBox="0 0 48 48" width="18" height="18" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>',
        'facebook' => '<svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true"><path fill="#fff" d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>'];
    $o = '<div class="social-login">';
    foreach ($act as $k => $p) $o .= '<a class="sbtn ' . $k . '" href="/auth/' . $k . '/?git=' . rawurlencode($git) . '" rel="nofollow">' . $ic[$k] . '<span>' . __e('{saglayici} ile devam et', ['saglayici' => $p['title']]) . '</span></a>';
    return $o . '</div><div class="or-line"><span>' . __e('veya e-posta ile') . '</span></div>';
}
