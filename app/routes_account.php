<?php
declare(strict_types=1);
/**
 * Hesap alanı: yardımcılar (avatar, kopyalanmış kullanıcı adı sütunları, parola denetimi) ve sayfadan bağımsız işlemler —
 * avatar yükleme/kaldırma, parola değiştirme, e-posta değiştirme + doğrulama, kayıt sonrası e-posta doğrulama, veri indirme, hesabı kapatma.
 * Sayfalar ve sol menülü yerleşim (Kişisel detaylar, Şifre ve güvenlik, Gizlilik, Tercihler, İmza, takip, bildirimler…): routes_x_hesap.php.
 * Sözleşme: form[data-ajax] → JSON {ok, msg, replace…} (sayfa yenilenmeden); JavaScript yoksa düz POST + flash + yönlendirme (x_ok / x_fail — routes_x_moderasyon.php).
 */

function account_pw_check(array $u, string $pw): bool { return $u['pass_hash'] !== '' && password_check($pw, (string)$u['pass_hash']); }

/** Yüklenen resmi kare kırpıp 4 boyutta (o:512, l:192, m:96, s:48) kaydeder. Hata metni ya da null döner. */
function avatar_save(int $uid, string $tmp): ?string
{
    if (!function_exists('imagecreatefromstring')) return __('Sunucuda resim işleme (GD) yok.');
    $info = @getimagesize($tmp);
    if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) return __('Geçerli bir resim yükleyin (JPG, PNG, GIF veya WebP).');
    if ($info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 25000000) return __('Resim boyutu uygun değil (en az 32×32, en çok 25 megapiksel).');
    $src = @imagecreatefromstring((string)file_get_contents($tmp)); if (!$src) return __('Resim işlenemedi.');
    if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {      // telefon fotoğraflarının yönü
        $ex = @exif_read_data($tmp); $rot = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if ($rot && ($r = imagerotate($src, $rot, 0))) { imagedestroy($src); $src = $r; }
    }
    $w = imagesx($src); $h = imagesy($src); $side = min($w, $h); $sx = intdiv($w - $side, 2); $sy = intdiv($h - $side, 2);
    foreach (['o' => 512, 'l' => 192, 'm' => 96, 's' => 48] as $k => $px) {
        $dir = cfg('storage') . "/avatars/$k/" . intdiv($uid, 1000); if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $dst = imagecreatetruecolor($px, $px); imagefill($dst, 0, 0, (int)imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $px, $px, $side, $side);
        imagejpeg($dst, "$dir/$uid.jpg", 88); imagedestroy($dst);
    }
    imagedestroy($src); return null;
}
function avatar_delete_files(int $uid): void
{
    foreach (['o', 'l', 'm', 's', 'h'] as $k) { $f = cfg('storage') . "/avatars/$k/" . intdiv($uid, 1000) . "/$uid.jpg"; if (is_file($f)) @unlink($f); }
}
/** Kullanıcı adının tutulduğu (kopyalanmış) alanlar: ad değişince hepsi güncellenir. */
function username_columns(): array
{
    return [['posts', 'username', 'user_id'], ['threads', 'username', 'user_id'], ['threads', 'last_username', 'last_user_id'], ['nodes', 'last_username', 'last_user_id'],
            ['profile_posts', 'username', 'user_id'], ['conversation_messages', 'username', 'user_id'], ['conversations', 'username', 'user_id'], ['conversations', 'last_username', 'last_user_id'], ['alerts', 'from_username', 'from_user_id'], ['reports', 'username', 'user_id'], ['profile_post_comments', 'username', 'user_id']];
}
/** Hız sınırı aşıldı: AJAX isteğinde JSON 429, düz istekte eski 429 sayfası. */
function account_too_many(): never
{
    if (x_json()) json_out(['ok' => false, 'error' => __('Çok fazla istek gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.')], 429);
    too_many(); exit;
}

// ================================================================ avatar (Kişisel detaylar sayfasındaki resme tıklayınca yerinde yüklenir; sayfa: routes_x_hesap.php)
route('POST', '/hesap/avatar/', function () {
    x_csrf(); $u = x_login(); $back = '/hesap/';
    if (!rate_limit('avatar:' . $u['id'], 10, 3600)) account_too_many();
    $f = $_FILES['avatar'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) x_fail(__('Dosya yüklenemedi.'), 422, $back);
    if ($f['size'] > 5 * 1048576) x_fail(__('Resim en fazla 5 MB olabilir.'), 422, $back);
    $err = avatar_save((int)$u['id'], $f['tmp_name']);
    if ($err) x_fail($err, 422, $back);
    $ver = max(time(), (int)$u['avatar_ver'] + 1);        // aynı saniyede ikinci yüklemede de adres değişsin (önbellek)
    q('UPDATE users SET avatar_ver=? WHERE id=?', [$ver, $u['id']]); page_cache_bump();
    x_ok(__('Profil fotoğrafı güncellendi.'), x_lazy(function () use ($u, $ver) {
        $n = ['avatar_ver' => $ver] + $u;
        return ['replace' => [['sel' => '#hs-avatar', 'html' => hs_avatar_block($n)], ['sel' => '.uchip .av', 'html' => hs_chip_avatar($n)]]];
    }), $back);
});
route('POST', '/hesap/avatar/sil/', function () {
    x_csrf(); $u = x_login(); avatar_delete_files((int)$u['id']); q('UPDATE users SET avatar_ver=0 WHERE id=?', [$u['id']]); page_cache_bump();
    x_ok(__('Profil fotoğrafı kaldırıldı.'), x_lazy(function () use ($u) {
        $n = ['avatar_ver' => 0] + $u;
        return ['replace' => [['sel' => '#hs-avatar', 'html' => hs_avatar_block($n)], ['sel' => '.uchip .av', 'html' => hs_chip_avatar($n)]]];
    }), '/hesap/');
});

// ================================================================ parola ve e-posta (sayfa: /hesap/guvenlik/ ve Kişisel detaylar → «Değiştir» penceresi)
route('POST', '/hesap/parola/', function () {
    x_csrf(); $u = x_login(); $pwMin = max(6, (int)setting('password_min', '8')); $back = '/hesap/guvenlik/';
    if (!rate_limit('parola:' . $u['id'], 8, 3600)) account_too_many();
    $pw = (string)($_POST['password'] ?? '');
    if (!account_pw_check($u, (string)($_POST['current'] ?? ''))) x_fail(__('Şimdiki parola yanlış.'), 422, $back);
    if (mb_strlen($pw) < $pwMin) x_fail(__('Yeni parola en az {n} karakter olmalı.', ['n' => $pwMin]), 422, $back);
    if (strlen($pw) > 1024) x_fail(__('Parola en çok 1024 karakter olabilir.'), 422, $back);
    if ($pw !== (string)($_POST['password2'] ?? '')) x_fail(__('Yeni parolalar aynı değil.'), 422, $back);
    q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($pw, PASSWORD_BCRYPT), $u['id']]);
    session_regenerate_id(true);
    session_revoke_all((int)$u['id'], true);          // öbür cihazlardaki (ve çalınmış çerezli) tüm oturumlar kapanır; bu oturum açık kalır
    [$mailSubject, $mailBody] = __in(lang_of_user((int)$u['id']), fn() => [__('Parolanız değiştirildi') . ' — ' . setting('board_title'),            // e-posta ALICININ dilinde
        __('Merhaba {ad},', ['ad' => (string)$u['username']]) . "\n\n" . __('Hesabınızın parolası {tarih} tarihinde değiştirildi. Bunu siz yapmadıysanız hemen "Parolamı unuttum" ile yeni parola belirleyin ve yönetici ile iletişime geçin.', ['tarih' => fdatetime(time())])]);
    queue_mail((string)$u['email'], (string)$u['username'], $mailSubject, $mailBody, ['category' => 'reset', 'user_id' => (int)$u['id']]);
    x_ok(__('Parolanız değiştirildi.'), [], $back);
});
route('POST', '/hesap/eposta/', function () {
    x_csrf(); $u = x_login(); $new = trim(post('email')); $back = hs_back('/hesap/guvenlik/');
    if (!rate_limit('eposta:' . $u['id'], 6, 3600)) account_too_many();
    if (!account_pw_check($u, (string)($_POST['current'] ?? ''))) x_fail(__('Parola yanlış.'), 422, $back);
    if (!filter_var($new, FILTER_VALIDATE_EMAIL)) x_fail(__('Geçerli bir e-posta adresi girin.'), 422, $back);
    if (val('SELECT 1 FROM users WHERE email=? AND id<>?', [$new, $u['id']])) x_fail(__('Bu e-posta adresiyle başka bir hesap var.'), 422, $back);
    if (text_in_patterns($new, (string)setting('banned_emails'))) x_fail(__('Bu e-posta adresi kullanılamaz.'), 422, $back);
    if (setting('email_confirmation') === '1' && setting('mail_enabled') === '1') {
        $tok = bin2hex(random_bytes(24)); user_pref_set((int)$u['id'], 'email_change', $new . '|' . hash('sha256', $tok) . '|' . (time() + 172800));
        [$mailSubject, $mailBody] = __in(lang_of_user((int)$u['id']), fn() => [__('Yeni e-posta adresinizi doğrulayın') . ' — ' . setting('board_title'),
            __('Merhaba {ad},', ['ad' => (string)$u['username']]) . "\n\n" . __('Hesabınızın e-posta adresini bu adrese değiştirmek için bağlantıya tıklayın (48 saat geçerli):') . "\n" . site_url() . '/hesap/eposta-dogrula/' . $tok . "/\n\n" . __('Bu isteği siz yapmadıysanız yok sayın.')]);
        queue_mail($new, (string)$u['username'], $mailSubject, $mailBody, ['category' => 'verification', 'user_id' => (int)$u['id']]);
        process_mail_queue(3); $msg = __('Doğrulama bağlantısı yeni adresinize gönderildi.');
    } else {
        $old = (string)$u['email']; q('UPDATE users SET email=? WHERE id=?', [$new, $u['id']]);
        if ($old !== '') {
            [$mailSubject, $mailBody] = __in(lang_of_user((int)$u['id']), fn() => [__('E-posta adresiniz değiştirildi') . ' — ' . setting('board_title'),
                __('Merhaba {ad},', ['ad' => (string)$u['username']]) . "\n\n" . __('Hesabınızın e-posta adresi {adres} olarak değiştirildi. Bunu siz yapmadıysanız yönetici ile iletişime geçin.', ['adres' => $new])]);
            queue_mail($old, (string)$u['username'], $mailSubject, $mailBody, ['category' => 'reset', 'user_id' => (int)$u['id']]);
        }
        $msg = __('E-posta adresiniz güncellendi.');
    }
    x_ok($msg, x_lazy(function () use ($u) {                                         // gösterilen adres (ve bekleyen doğrulama notu) yerinde yenilenir
        $n = one('SELECT * FROM users WHERE id=?', [$u['id']]) ?: $u;
        return ['replace' => [['sel' => '#hs-email', 'html' => hs_email_block($n, post('plain') !== '1')]]];
    }), $back);
});
route('GET', '/hesap/eposta-dogrula/(?<tok>[a-f0-9]{48})/', function (string $tok) {
    $u = require_login(); $v = user_pref((int)$u['id'], 'email_change', ''); $p = explode('|', $v);
    if (count($p) === 3 && (int)$p[2] > time() && hash_equals($p[1], hash('sha256', $tok)) && !val('SELECT 1 FROM users WHERE email=? AND id<>?', [$p[0], $u['id']])) {
        q('UPDATE users SET email=? WHERE id=?', [$p[0], $u['id']]); q("DELETE FROM user_prefs WHERE user_id=? AND k='email_change'", [$u['id']]); flash(__('E-posta adresiniz doğrulandı ve güncellendi.'));
    } else flash(__('Bağlantı geçersiz ya da süresi dolmuş.'), 'err');
    redirect('/hesap/guvenlik/');
});
// kayıt sonrası e-posta doğrulama
route('GET', '/dogrula/(?<tok>[a-f0-9]{48})/', function (string $tok) {
    $h = hash('sha256', $tok);
    $r = one("SELECT user_id, v FROM user_prefs WHERE k='confirm_token' AND v LIKE ?", [$h . ':%']);
    if ($r && (int)explode(':', $r['v'])[1] > time()) {
        $final = setting('moderate_new_users') === '1' ? 'moderated' : 'valid';       // yönetici onayı istenen sitede e-posta doğrulaması onayı ATLATMAZ
        if ($final === 'valid' && ($ru = one('SELECT username,email FROM users WHERE id=?', [$r['user_id']])) && apply_filters('register_state', 'valid', ['username' => (string)$ru['username'], 'email' => (string)$ru['email']]) === 'moderated') $final = 'moderated';      // şüpheli kayıt skoru (üye temizliği modülü) e-posta doğrulamasından sonra da yönetici onayına düşürür
        q("UPDATE users SET state=IF(state='email_confirm', ?, state) WHERE id=?", [$final, $r['user_id']]); q("DELETE FROM user_prefs WHERE user_id=? AND k='confirm_token'", [$r['user_id']]);
        $st = (string)val('SELECT state FROM users WHERE id=?', [$r['user_id']]);
        if ($st === 'valid') { auth_login((int)$r['user_id'], false); flash(__('E-posta adresiniz doğrulandı. Hoş geldiniz!')); redirect('/'); }
        flash(__('Adresiniz doğrulandı; hesabınız yönetici onayını bekliyor.')); redirect('/giris/');
    }
    flash(__('Doğrulama bağlantısı geçersiz ya da süresi dolmuş. Yeniden kayıt olabilirsiniz.'), 'err'); redirect('/giris/');
});

// ================================================================ verilerimi indir, hesabı kapat (sayfa: Gizlilik)
route('POST', '/hesap/veri-indir/', function () {
    csrf_check(); $u = require_login(); if (!rate_limit('veri:' . $u['id'], 3, 3600)) too_many();
    $d = ['kullanici' => ['ad' => $u['username'], 'eposta' => $u['email'], 'kayit' => fdatetime((int)$u['joined_at']), 'konum' => $u['location'], 'web' => $u['website'], 'hakkimda' => $u['about'], 'imza' => $u['signature']],
          'mesajlar' => array_map(fn($p) => ['konu' => $p['title'], 'tarih' => fdatetime((int)$p['created_at']), 'mesaj' => $p['message']],
              all("SELECT p.created_at,p.message,t.title FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.user_id=? AND p.state='visible' ORDER BY p.id", [$u['id']]))];
    header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="verilerim.json"'); header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); exit;
});
route('POST', '/hesap/kapat/', function () {
    csrf_check(); $u = require_login();
    if ($u['is_admin'] || $u['is_mod']) forbid();
    if (!rate_limit('kapat:' . $u['id'], 5, 3600)) too_many();
    if (post('onay') !== '1' || !account_pw_check($u, (string)($_POST['current'] ?? ''))) { flash(__('Parola yanlış ya da onay verilmedi.'), 'err'); redirect('/hesap/gizlilik/'); }
    avatar_delete_files((int)$u['id']);
    q("UPDATE users SET state='disabled', email='', pass_hash='', about='', signature='', location='', website='', avatar_ver=0 WHERE id=?", [$u['id']]);
    q('DELETE FROM user_prefs WHERE user_id=?', [$u['id']]); q('DELETE FROM thread_watch WHERE user_id=?', [$u['id']]); q('DELETE FROM bookmarks WHERE user_id=?', [$u['id']]);
    unset($_SESSION['uid']); session_regenerate_id(true); page_cache_bump(); flash(__('Hesabınız kapatıldı. Bizi tercih ettiğiniz için teşekkürler.')); redirect('/');
});
