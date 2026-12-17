<?php
declare(strict_types=1);
/**
 * Giriş, çıkış, kayıt, sosyal giriş (Google/Facebook) ve bağlı hesaplar.
 * Açılır pencere (auth.js, X-Overlay başlığı) ve tam sayfa AYNI rotaları kullanır.
 * Koruma: kaba kuvvet sayaçları (hesap+adres, hesap geneli, adres; deneme hakkı parola bakılmadan önce ayrılır), CAPTCHA (yönetimden),
 * bot tuzağı, form zaman tuzağı, kayıt hız sınırı (IPv6'da /64), CSRF, oturum iptali, aşırı uzun parola reddi.
 */

// ---------------------------------------------------------------- giriş
route('GET', '/giris/', function () {
    if (me()) { if (is_overlay()) { echo '<div class="card"><div class="card-b" data-reload>' . __e('Zaten giriş yaptınız.') . '</div></div>'; return; } redirect('/'); }
    $git = safe_path(get('git', '/'));
    auth_show('login', ['git' => $git, 'login' => '', 'why' => get('why') === 'dosya' ? 'dosya' : '', 'captcha_html' => captcha_widget('login', bf_need_captcha(bf_state(ip_key(), '')))]);
});
route('POST', '/giris/', function () {
    csrf_check();
    $login = post('login'); $pw = (string)($_POST['password'] ?? ''); $git = safe_path(post('git', '/')); $remember = post('remember') === '1';
    $ip = ip_key();
    $again = function (array $errors, string $key) use ($login, $git, $ip) {
        auth_show('login', ['git' => $git, 'login' => $login, 'errors' => $errors, 'captcha_html' => captcha_widget('login', bf_need_captcha(bf_state($ip, $key)))], true);
    };
    if (setting('honeypot', '1') === '1' && post('website_url') !== '') auth_done('/');   // bot tuzağı
    $u = $login !== '' ? one('SELECT * FROM users WHERE username_lc=? OR (email<>"" AND email=?) ORDER BY id LIMIT 1', [mb_strtolower($login), $login]) : null;
    if ($u && $u['is_banned'] && !user_is_banned($u)) $u['is_banned'] = 0;   // süresi dolan geçici yasak kalkar
    $key = bf_key($login, $u); $st = bf_state($ip, $key);
    if ($m = bf_locked_minutes($st)) { $again([bf_message($m)], $key); return; }      // kilitliyken parola bakılmaz, deneme sayılmaz
    if (($ce = captcha_check('login', bf_need_captcha($st))) !== null) { $again([$ce], $key); return; }
    [$aid, $m] = bf_charge($ip, $key);               // deneme hakkı parola bakılmadan ÖNCE ayrılır: paralel isteklerle eşik aşılamaz
    if ($m) { $again([bf_message($m)], $key); return; }
    $ok = $u && (string)$u['pass_hash'] !== '' && password_check($pw, (string)$u['pass_hash']);
    if (!$u || (string)$u['pass_hash'] === '') password_hash($pw, PASSWORD_BCRYPT);   // yanıt süresi hesabın var/yok olduğunu sızdırmasın
    if ($ok && $u['state'] === 'valid' && !$u['is_banned']) {
        bf_success($key);
        if (!str_starts_with((string)$u['pass_hash'], '$2y$')) q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($pw, PASSWORD_BCRYPT), $u['id']]);
        auth_login((int)$u['id'], $remember);
        auth_done($git);
    }
    if ($ok) {   // parola doğru ama hesap giriş yapabilecek durumda değil (tahmin sayılmaz → hak geri verilir)
        bf_refund($aid);
        $again([$u['is_banned'] ? __('Bu hesap yasaklanmış.') : match ($u['state']) {
            'email_confirm' => __('E-posta adresinizi doğrulamanız gerekiyor. Size gönderilen e-postadaki bağlantıya tıklayın.'),
            'moderated' => __('Hesabınız yönetici onayı bekliyor.'),
            default => __('Bu hesapla giriş yapılamıyor.')}], $key);
        return;
    }
    if ($m = bf_locked_minutes(bf_state($ip, $key))) { $again([bf_message($m)], $key); return; }   // bu başarısızlıkla eşik doldu
    $again([__('Kullanıcı adı veya parola hatalı.') . (oauth_active() ? ' ' . __('Google/Facebook ile kaydolduysanız ilgili düğmeyle giriş yapın.') : '')], $key);       // hesap var/yok ayrımı YOK: tek ortak ileti
});
route('GET', '/cikis/', function () {
    if (hash_equals(csrf_token(), get('_t'))) auth_logout();
    redirect('/');
});

// ---------------------------------------------------------------- kayıt
route('GET', '/kayit/', function () {
    if (me()) { if (is_overlay()) { echo '<div class="card"><div class="card-b" data-reload>' . __e('Zaten giriş yaptınız.') . '</div></div>'; return; } redirect('/'); }
    $git = safe_path(get('git', '/'));
    if (setting('registration_open', '1') !== '1') { if (!is_overlay()) http_response_code(403); auth_show('register', ['closed' => true, 'v' => [], 'git' => $git, 'captcha_html' => '']); return; }
    auth_show('register', ['v' => [], 'git' => $git, 'why' => get('why') === 'dosya' ? 'dosya' : '', 'captcha_html' => captcha_widget('register')]);
});
route('POST', '/kayit/', function () {
    csrf_check();
    if (setting('registration_open', '1') !== '1') forbid();
    $git = safe_path(post('git', '/'));
    $v = ['username' => post('username'), 'email' => post('email'), 'uf' => is_array($_POST['uf'] ?? null) ? $_POST['uf'] : [], 'dob_d' => post('dob_d'), 'dob_m' => post('dob_m'), 'dob_y' => post('dob_y'), 'mail_news' => post('mail_news') === '1']; $pw = (string)($_POST['password'] ?? ''); $err = [];
    $again = function (array $e) use ($v, $git) { auth_show('register', ['v' => $v, 'errors' => $e, 'git' => $git, 'captcha_html' => captcha_widget('register')], true); };
    $perHour = (int)setting('register_per_hour', '5');
    if ($perHour > 0 && !rate_limit('kayit:' . ip_key(), $perHour, 3600)) { $again([__('Bu adresten çok fazla kayıt denemesi yapıldı. Daha sonra tekrar deneyin.')]); return; }
    if (setting('honeypot', '1') === '1' && post('website_url') !== '') auth_done('/');   // bot tuzağı
    if (($e = form_stamp_check()) !== null) $err[] = $e;
    if (($e = captcha_check('register')) !== null) $err[] = $e;
    if (!$err && ($e = username_error($v['username'])) !== null) $err[] = $e;
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err[] = __('Geçerli bir e-posta adresi girin.');
    $pwMin = max(6, (int)setting('password_min', '8'));
    if (mb_strlen($pw) < $pwMin) $err[] = __('Parola en az {n} karakter olmalı.', ['n' => $pwMin]);
    elseif (strlen($pw) > 1024) $err[] = __('Parola en çok 1024 karakter olabilir.');
    if (!$err && text_in_patterns($v['email'], (string)setting('banned_emails'))) $err[] = __('Bu e-posta adresiyle kayıt yapılamaz.');
    if (!$err && val('SELECT 1 FROM users WHERE email=?', [$v['email']])) $err[] = __('Bu e-posta adresiyle zaten bir hesap var.');
    $dob = null;                                                       // doğum tarihi (Ayarlar → Üyelik → «Kayıtta doğum tarihi iste»)
    if (setting('require_dob', '0') === '1') {
        $dd = (int)$v['dob_d']; $dm = (int)$v['dob_m']; $dy = (int)$v['dob_y'];
        if (!$dd || !$dm || !$dy || $dy < 1900 || !checkdate($dm, $dd, $dy)) $err[] = __('Doğum tarihinizi seçin.');
        else {
            $dob = sprintf('%04d-%02d-%02d', $dy, $dm, $dd); $age = (int)(new DateTime($dob))->diff(new DateTime('today'))->y; $minAge = max(0, (int)setting('min_age', '13'));
            if ($age < $minAge) $err[] = __n('Üye olmak için en az {n} yaşında olmalısınız.', 'Üye olmak için en az {n} yaşında olmalısınız.', $minAge); elseif ($age > 110) $err[] = __('Doğum tarihi geçersiz görünüyor.');
        }
    }
    $fv = fields_collect(user_fields(true), $v['uf'], $err);          // özel profil alanları (ad-soyad, cep, kariyer …)
    if ($err) { $again($err); return; }
    $state = setting('moderate_new_users') === '1' ? 'moderated' : 'valid';
    $needConfirm = setting('email_confirmation') === '1' && setting('mail_enabled') === '1';
    if ($needConfirm) $state = 'email_confirm';       // doğrulama sonrası durum /dogrula/ içinde yönetici onayı ayarına göre belirlenir
    if ($state === 'valid' && apply_filters('register_state', $state, ['username' => $v['username'], 'email' => $v['email']]) === 'moderated') $state = 'moderated';      // üye temizliği: şüpheli kayıt «onay bekliyor» olur (süzgeç durumu yalnızca SIKILAŞTIRABİLİR: valid → moderated)
    $id = insert('users', ['username' => $v['username'], 'username_lc' => mb_strtolower($v['username']), 'email' => $v['email'],
        'pass_hash' => password_hash($pw, PASSWORD_BCRYPT), 'group_id' => 2, 'state' => $state, 'joined_at' => time(), 'last_seen' => time(), 'dob' => $dob]);
    user_fields_save($id, $fv);
    if (post('mail_news') === '1') mail_consent_set($id, 'kayit');      // KVKK/ETK açık rıza: kutu VARSAYILAN BOŞ; yalnız işaretlenirse yazılır (zaman damgası + kaynak)
    else user_pref_set((int)$id, 'mail_news_asked', (string)time());     // kayıtta soruldu, işaretlemedi → izin isteği e-postası da GÖNDERİLMEZ
    do_action('user_registered', $id);
    if (setting('lang_user_choice', '1') === '1') user_pref_set((int)$id, 'lang', lang_code());       // kayıt anındaki arayüz dili: e-postalar ve bildirimler üyenin kendi dilinde gelir
    if ($needConfirm) {
        $tok = bin2hex(random_bytes(24)); user_pref_set($id, 'confirm_token', hash('sha256', $tok) . ':' . (time() + 172800));
        // doğrulama e-postası, kayıt olanın o anki arayüz dilinde yazılır (yeni üyenin kayıtlı dil tercihi henüz yoktur)
        queue_mail($v['email'], $v['username'], __('E-posta adresinizi doğrulayın') . ' — ' . setting('board_title'),
            __('Merhaba {ad},', ['ad' => (string)$v['username']]) . "\n\n" . __('Hesabınızı etkinleştirmek için aşağıdaki bağlantıya tıklayın (48 saat geçerli):') . "\n" . site_url() . '/dogrula/' . $tok . "/\n\n" . __('Bu kaydı siz yapmadıysanız bu e-postayı yok sayabilirsiniz.'), ['category' => 'verification', 'user_id' => $id]);
        process_mail_queue(3);
        flash(__('Doğrulama bağlantısı e-posta adresinize gönderildi. Bağlantıya tıkladıktan sonra giriş yapabilirsiniz.')); auth_done('/giris/');
    }
    if ($state === 'valid') { auth_login($id, true); flash(__('Hoş geldiniz! Hesabınız oluşturuldu.')); auth_done($git); }
    flash(__('Hesabınız yönetici onayına gönderildi.')); auth_done('/giris/');
});

// ---------------------------------------------------------------- sosyal kayıtta bülten izni (e-posta kaydındaki kutunun karşılığı; yanıt bir kez alınır)
route('GET', '/kayit/bulten/', function () {
    $me = require_login(); $git = safe_path(get('git', '/')); $uid = (int)$me['id'];
    if (user_pref($uid, 'mail_news', '') !== '' || user_pref($uid, 'mail_news_asked', '') !== '') redirect($git);
    em_public_page(__('Bülten e-postaları'), '<p>' . __e('Ayda bir öne çıkan konuların özetini, duyuruları ve doğum günü tebriğini e-posta ile almak ister misiniz?') . '</p><p class="hint">' . __e('İsteğe bağlıdır; istediğiniz zaman Hesap → Tercihler sayfasından kapatabilirsiniz.') . '</p>'
        . '<form method="post" action="/kayit/bulten/">' . csrf_field() . '<input type="hidden" name="git" value="' . e($git) . '"><div class="row" style="gap:8px;margin-top:14px"><button class="btn" name="cevap" value="evet">' . __e('Evet, almak istiyorum') . '</button><button class="btn ghost" name="cevap" value="hayir">' . __e('Hayır, teşekkürler') . '</button></div></form>');
});
route('POST', '/kayit/bulten/', function () {
    csrf_check(); $me = require_login(); $git = safe_path(post('git', '/')); $uid = (int)$me['id']; $c = post('cevap');
    if (!in_array($c, ['evet', 'hayir'], true)) redirect('/kayit/bulten/?git=' . rawurlencode($git));
    if ($c === 'evet') { if (mail_suppressed((string)$me['email']) === null) { mail_consent_set($uid, 'kayit-sosyal'); flash(__('Bülten e-postaları açıldı.')); } else { [$ok, $msg] = mail_resubscribe_request($uid); flash($msg, $ok ? 'ok' : 'err'); } }
    user_pref_set($uid, 'mail_news_asked', (string)time()); redirect($git);
});

// ---------------------------------------------------------------- sosyal giriş (Google / Facebook)
route('GET', '/auth/(?<p>google|facebook)/', function (string $p) {
    if (!isset(oauth_active()[$p])) { flash(__('Bu giriş yöntemi henüz yapılandırılmadı.'), 'err'); redirect('/giris/'); }
    if (!rate_limit('oauth:' . ip_key(), 40, 600)) too_many();
    $mode = (get('mode') === 'link' && me()) ? 'link' : 'login';
    if ($mode === 'login' && me()) redirect('/');
    redirect(oauth_start_url($p, safe_path(get('git', '/')), $mode));
});
route('GET', '/auth/(?<p>google|facebook)/callback/', function (string $p) {
    $st = $_SESSION['oauth'] ?? null; unset($_SESSION['oauth']);                      // durum tek kullanımlık
    $fail = function (string $m): void { flash($m, 'err'); redirect('/giris/'); };
    if (!isset(oauth_active()[$p])) $fail(__('Bu giriş yöntemi şu an kapalı.'));
    if (!is_array($st) || $st['p'] !== $p || time() - (int)$st['t'] > 900 || !hash_equals((string)$st['state'], get('state'))) $fail(__('Giriş oturumu doğrulanamadı; lütfen yeniden deneyin.'));
    if (get('error') !== '' || get('code') === '') $fail(__('Giriş iptal edildi.'));
    if (!rate_limit('oauthcb:' . ip_key(), 40, 600)) too_many();
    $tok = oauth_exchange($p, get('code'), (string)$st['v']);
    $prof = $tok ? oauth_profile($p, $tok) : null;
    if (!$prof) $fail(__('{saglayici} ile bağlantı kurulamadı. Lütfen tekrar deneyin.', ['saglayici' => oauth_providers()[$p]['title']]));
    oauth_finish($p, $prof, (string)$st['mode'], safe_path((string)$st['git']));
});
/** Aynı e-postalı parolalı hesap var: bağlamadan önce hesabın parolasıyla onay (ya da "Parolamı unuttum" ile e-posta kanıtı). */
function oauth_link_pending(): array
{
    $l = $_SESSION['oauth_link'] ?? null;
    if (!is_array($l) || time() - (int)$l['t'] > 900) { unset($_SESSION['oauth_link']); flash(__('Bağlama isteğinin süresi doldu; lütfen yeniden deneyin.'), 'err'); redirect('/giris/'); }
    return $l;
}
route('GET', '/auth/baglan/', function () {
    $l = oauth_link_pending();
    render('auth_link', ['l' => $l, 'errors' => [], 'hasPw' => (string)val('SELECT pass_hash FROM users WHERE id=?', [$l['user_id']]) !== '', 'title' => __('Hesabı bağla'), 'noindex' => true]);
});
route('POST', '/auth/baglan/', function () {
    csrf_check(); $l = oauth_link_pending();
    $u = one('SELECT * FROM users WHERE id=?', [$l['user_id']]) ?: not_found();
    $ip = ip_key(); $key = bf_key('', $u);
    $show = fn(array $e) => render('auth_link', ['l' => $l, 'errors' => $e, 'hasPw' => (string)$u['pass_hash'] !== '', 'title' => __('Hesabı bağla'), 'noindex' => true]);
    [$aid, $m] = bf_charge($ip, $key);               // parola denemesi de aynı kaba kuvvet sayacına yazılır (hak önceden ayrılır)
    if ($m) { $show([bf_message($m)]); return; }
    if ((string)$u['pass_hash'] === '' || !password_check((string)($_POST['password'] ?? ''), (string)$u['pass_hash'])) { $show([__('Parola hatalı.')]); return; }
    bf_success($key); unset($_SESSION['oauth_link']);
    $prof = ['uid' => $l['uid'], 'email' => $l['email'], 'name' => $l['name'], 'verified' => false];
    oauth_link_insert((int)$u['id'], $l['p'], $prof);
    oauth_login_user($u, $l['p'], $prof, safe_path((string)$l['git']));
});
route('POST', '/auth/baglan/iptal/', function () { csrf_check(); unset($_SESSION['oauth_link']); redirect('/giris/'); });

// ---------------------------------------------------------------- hesap ayarları → bağlı hesaplar
route('GET', '/hesap/bagli-hesaplar/', function () {
    $u = require_login(); $tk = csrf_field();
    $links = []; foreach (all('SELECT * FROM social_accounts WHERE user_id=?', [$u['id']]) as $r) $links[$r['provider']] = $r;
    $act = oauth_active(); $all = oauth_providers();
    $h = '<section class="card"><div class="card-h">' . __e('Bağlı hesaplar') . '</div><div class="card-b"><p class="hint">' . __e('Google veya Facebook hesabınızı bağlarsanız tek tıkla giriş yapabilirsiniz. Parolanız geçerli kalır.') . '</p>';
    foreach (['google', 'facebook'] as $k) {
        $t = $all[$k]['title']; $l = $links[$k] ?? null;
        if (!$l && !isset($act[$k])) continue;
        $h .= '<div class="linked-row"><b>' . e($t) . '</b>';
        if ($l) $h .= '<span class="hint">' . __e('Bağlı') . ($l['email'] !== '' ? ' — ' . e($l['email']) : '') . ' · ' . e(fdate((int)$l['created_at'])) . '</span>'
            . '<form method="post" action="/hesap/bagli-hesaplar/kaldir/" data-confirm="' . __e('Bu bağlantı kaldırılsın mı?') . '">' . $tk . '<input type="hidden" name="provider" value="' . e($k) . '"><button class="btn ghost sm">' . __e('Hesap bağlantısını kaldır') . '</button></form>';
        else $h .= '<span class="hint">' . __e('Bağlı değil') . '</span><a class="btn sm" href="/auth/' . e($k) . '/?mode=link&amp;git=' . rawurlencode('/hesap/bagli-hesaplar/') . '">' . __e('{saglayici} hesabını bağla', ['saglayici' => $t]) . '</a>';
        $h .= '</div>';
    }
    if (!$links && !$act) $h .= '<p class="hint">' . __e('Şu an etkin bir sosyal giriş yöntemi yok.') . '</p>';
    if ((string)$u['pass_hash'] === '') $h .= '<div class="notice info" style="margin-top:12px">' . __h('Hesabınızda parola tanımlı değil; yalnızca bağlı hesaplarla giriş yapıyorsunuz. İsterseniz {baglanti} ile bir parola belirleyebilirsiniz.', ['baglanti' => '<a href="/parola-sifirla/">' . __e('“Parolamı unuttum”') . '</a>']) . '</div>';
    account_page('bagli', __('Bağlı hesaplar'), $h . '</div></section>');
});
route('POST', '/hesap/bagli-hesaplar/kaldir/', function () {
    csrf_check(); $u = require_login(); $p = post('provider');
    $n = (int)val('SELECT COUNT(*) FROM social_accounts WHERE user_id=?', [$u['id']]);
    if ((string)$u['pass_hash'] === '' && $n <= 1) flash(__('Parolanız olmadığı için son bağlı hesabı kaldıramazsınız; önce “Parolamı unuttum” ile bir parola belirleyin.'), 'err');
    else { q('DELETE FROM social_accounts WHERE user_id=? AND provider=?', [$u['id'], $p]); flash(__('Bağlantı kaldırıldı.')); }
    redirect('/hesap/bagli-hesaplar/');
});
