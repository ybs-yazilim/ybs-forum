<?php
declare(strict_types=1);
/**
 * Yönetim paneli — 3. bölüm: GİRİŞ GÜVENLİĞİ (kaba kuvvet izleme, kilit açma, adres yasaklama) ve
 * "Bot koruması" ile "Sosyal giriş" ayar sayfalarının yardım kutuları.
 */

function captcha_settings_note(): string
{
    $sel = (string)setting('captcha_provider', 'builtin'); $act = captcha_provider();
    $h = '<section class="card"><div class="card-b"><p style="margin:0 0 8px"><b>' . __e('Şu an etkin yöntem:') . '</b> ' . e(__((string)(CAPTCHA_PROVIDERS[$act] ?? $act))) . '</p>';
    if ($sel !== $act) $h .= '<div class="notice warn">' . __e('Seçtiğiniz «{yontem}» için site/gizli anahtar eksik; bu yüzden şimdilik yerleşik soru kullanılıyor.', ['yontem' => __((string)(CAPTCHA_PROVIDERS[$sel] ?? $sel))]) . '</div>';
    $h .= '<div class="help"><p><b>' . __e('Anahtarları nereden alırım?') . '</b></p><ul>'
        . '<li><b>Google reCAPTCHA:</b> ' . __h('{baglanti} → etiket yazın → tür olarak {v2} ya da {v3} seçin → alan adı olarak forum adresinizi ({alan}) ekleyin → verilen {site} ve {gizli} anahtarı aşağıya yazın. v2 ve v3 anahtarları ayrıdır.', [
            'baglanti' => '<a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener">google.com/recaptcha/admin</a>', 'v2' => '<i>' . __e('v2 “Ben robot değilim”') . '</i>', 'v3' => '<i>v3</i>',
            'alan' => '<code>' . e((string)parse_url(site_url(), PHP_URL_HOST)) . '</code>', 'site' => '<i>' . __e('site') . '</i>', 'gizli' => '<i>' . __e('gizli') . '</i>']) . '</li>'
        . '<li><b>Cloudflare Turnstile:</b> ' . __e('Cloudflare paneli → Turnstile → Site ekle → alan adınızı yazın → anahtarları aşağıya girin.') . '</li></ul>'
        . '<p>' . __h('Yalnızca {denemek} için herkese açık test anahtarları (her doğrulamayı geçirir; {uyari}): reCAPTCHA v2 site {s1} · gizli {g1}; Turnstile site {s2} · gizli {g2}.', [
            'denemek' => '<b>' . __e('denemek') . '</b>', 'uyari' => '<u>' . __e('canlıda kullanmayın') . '</u>', 's1' => '<code>6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI</code>', 'g1' => '<code>6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe</code>',
            's2' => '<code>1x00000000000000000000AA</code>', 'g2' => '<code>1x0000000000000000000000000000000AA</code>']) . '</p>'
        . '<p>' . __h('Google/Cloudflare betikleri yalnızca CAPTCHA gerektiren bir form açıldığında yüklenir; içerik güvenlik politikası (CSP) seçtiğiniz sağlayıcıya göre kendiliğinden genişler. Giriş formunda CAPTCHA, art arda başarısız denemelerden sonra otomatik zorunlu olur ({baglanti}).', ['baglanti' => '<a href="/yonetim/giris-guvenligi/">' . __e('Giriş güvenliği') . '</a>']) . '</p></div></div></section>';
    return $h;
}

/** CAPTCHA_PROVIDERS (app/lib/captcha.php) etiketlerinin çeviri anahtarları: o dosyadaki sabit dizi içinde N_() çağrılamadığı için metinler burada işaretlenir (sabitle BİREBİR aynı olmalı); etiketler gösterilirken __() uygulanır. */
function adm_captcha_label_keys(): array
{
    return [N_('Kapalı (önerilmez)'), N_('Yerleşik soru (toplama işlemi)'), N_('Google reCAPTCHA v2 — “Ben robot değilim” kutucuğu'), N_('Google reCAPTCHA v3 — görünmez, puanlı'), N_('Cloudflare Turnstile — hafif ve gizlilik dostu')];
}

function social_settings_note(): string
{
    $all = oauth_providers(); $act = oauth_active();
    $row = function (string $k) use ($all, $act): string {
        $p = $all[$k]; $n = (int)val('SELECT COUNT(*) FROM social_accounts WHERE provider=?', [$k]);
        $st = isset($act[$k]) ? '✅ ' . __e('Etkin ve hazır (düğme gösteriliyor)') : ($p['on'] ? '⚠️ ' . __e('Açık ama anahtarlar eksik (düğme gizli)') : '⏸ ' . __e('Kapalı'));
        return '<tr><td><b>' . e($p['title']) . '</b></td><td>' . $st . '</td><td>' . e(__n('{n} bağlı üye', '{n} bağlı üye', $n)) . '</td><td><code class="cp">' . e(oauth_redirect_uri($k)) . '</code></td></tr>';
    };
    $h = '<section class="card"><div class="card-h">' . __e('Durum ve yönlendirme adresleri') . '</div><div class="tscroll"><table class="t"><tr><th>' . __e('Sağlayıcı') . '</th><th>' . __e('Durum') . '</th><th>' . __e('Üye') . '</th><th>' . __e('Yönlendirme adresi (kopyalayıp sağlayıcı paneline yapıştırın)') . '</th></tr>'
        . $row('google') . $row('facebook') . '</table></div><div class="card-b"><div class="help">'
        . '<p><b>Google:</b> ' . __h('{baglanti} → Kimlik bilgisi oluştur → {oauth} → uygulama türü {web} → “Yetkili yönlendirme URI’leri” alanına yukarıdaki Google adresini ekleyin. İzin ekranında (OAuth consent screen) kapsam olarak yalnızca {eposta} ve {profil} yeterlidir. Çıkan istemci kimliği ve gizli anahtarı aşağıya yazın.', [
            'baglanti' => '<a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">' . __e('console.cloud.google.com → API’ler ve Hizmetler → Kimlik bilgileri') . '</a>', 'oauth' => '<i>' . __e('OAuth istemci kimliği') . '</i>', 'web' => '<i>' . __e('Web uygulaması') . '</i>',
            'eposta' => '<i>' . __e('e-posta') . '</i>', 'profil' => '<i>' . __e('profil') . '</i>']) . '</p>'
        . '<p><b>Facebook:</b> ' . __h('{baglanti} → uygulama oluştur → {urun} ürününü ekle → Ayarlar → “Geçerli OAuth Yönlendirme URI’leri”ne yukarıdaki Facebook adresini ekleyin → uygulamayı {canli} moda alın. Uygulama kimliği ve gizli anahtarı aşağıya yazın. {eski} eskiden Facebook ile bağlanan üyeler yeniden bağlanmadan giriş yapar.', [
            'baglanti' => '<a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">' . __e('developers.facebook.com → Uygulamalarım') . '</a>', 'urun' => '<i>' . __e('Facebook ile Giriş') . '</i>', 'canli' => '<i>' . __e('Canlı') . '</i>',
            'eski' => '<b>' . __e('Eski forumda kullandığınız uygulamayı girerseniz') . '</b>']) . '</p>'
        . '<p><b>' . __e('Eski üyeler:') . '</b> ' . __e('eski forumdaki Google/Facebook bağlantıları içe aktarılır. Google kimlikleri değişmediği için o üyeler yeni anahtarlarla da doğrudan giriş yapar. Bağlantısı olmayan ama e-postası eşleşen üyelerde Google doğrulanmış e-postayla otomatik bağlanır; Facebook’ta hesabın parolası sorulur.') . '</p>'
        . '<p>' . __h('Adresler “Genel → Forum adresi” ayarından türetilir (şu an {adres}); sağlayıcı panelindeki adresin buradakiyle birebir aynı olması gerekir.', ['adres' => '<code>' . e(site_url()) . '</code>']) . '</p></div></div></section>';
    return $h;
}

// ================================================================ GİRİŞ GÜVENLİĞİ
route('GET', '/yonetim/giris-guvenligi/', function () {
    require_admin(); $c = bf_conf(); $now = time(); $tk = csrf_field();
    $n1 = (int)val('SELECT COUNT(*) FROM login_attempts WHERE created_at>?', [$now - 3600]);
    $n24 = (int)val('SELECT COUNT(*) FROM login_attempts WHERE created_at>?', [$now - 86400]);
    $i24 = (int)val('SELECT COUNT(DISTINCT ip) FROM login_attempts WHERE created_at>?', [$now - 86400]);
    $lock = bf_locked_now(); $nl = count($lock['ip']) + count($lock['pair']) + count($lock['acct']);
    $h = '<h1 class="page">' . __e('Giriş güvenliği') . '</h1><p class="lead">' . __e('Parola deneme saldırılarına (kaba kuvvet) karşı koruma. Başarısız girişler hesap ve adres bazında sayılır; eşik aşılırsa kilit uygulanır, art arda başarısız denemelerden sonra giriş formunda CAPTCHA zorunlu olur. Kilitliyken yapılan denemeler sayaca eklenmez, kilit uzamaz.') . '</p>';
    $h .= '<div class="tiles"><div class="tile' . ($n1 > 30 ? ' warn' : ' ok') . '"><div class="l">' . __e('Son 1 saat') . '</div><div class="n">' . num($n1) . '</div><div class="s">' . __e('başarısız giriş') . '</div></div>'
        . '<div class="tile"><div class="l">' . __e('Son 24 saat') . '</div><div class="n">' . num($n24) . '</div><div class="s">' . e(__n('başarısız giriş · {n} farklı adres', 'başarısız giriş · {n} farklı adres', $i24)) . '</div></div>'
        . '<div class="tile' . ($nl ? ' bad' : ' ok') . '"><div class="l">' . __e('Şu an kilitli') . '</div><div class="n">' . num($nl) . '</div><div class="s">' . __e('{ip} adres · {cift} hesap+adres · {hesap} hesap (tüm adresler)', ['ip' => count($lock['ip']), 'cift' => count($lock['pair']), 'hesap' => count($lock['acct'])]) . '</div></div></div>';
    $h .= '<section class="card"><div class="card-h">' . __e('Geçerli eşikler') . '</div><div class="card-b"><ul class="clean"><li>' . __h('Aynı hesap + aynı adres: {ayni} başarısız deneme · aynı hesap, tüm adreslerden toplam: {toplam} (dağıtık saldırı) · aynı adres, tüm hesaplar: {adres} · kilit süresi {sure}', ['ayni' => '<b>' . $c['acct'] . '</b>', 'toplam' => '<b>' . $c['all'] . '</b>', 'adres' => '<b>' . $c['ip'] . '</b>', 'sure' => '<b>' . __e('{n} dk', ['n' => intdiv($c['window'], 60)]) . '</b>']) . '</li>'
        . '<li class="hint">' . __e('Hesap kilidi adres bazlıdır: bir saldırgan kendi adresinden hesabı kilitler, ama gerçek sahip başka adresten girebilir. IPv6 adresleri /64 blok olarak sayılır. Deneme hakkı parola bakılmadan önce düşer; paralel isteklerle eşik aşılamaz.') . '</li>'
        . '<li>CAPTCHA: ' . ($c['captcha_after'] ? __h('{n} başarısız denemeden sonra zorunlu', ['n' => '<b>' . $c['captcha_after'] . '</b>']) : __e('başarısız denemelerden sonra sorulmaz')) . ' · ' . __h('yöntem: {y}', ['y' => '<b>' . e(__((string)(CAPTCHA_PROVIDERS[captcha_provider()] ?? ''))) . '</b>']) . '</li>'
        . '<li>' . __h('Kayıt formu en erken {sn} sonra gönderilebilir · saatte en çok {kayit} kayıt (adres başına) · gizli bot tuzağı: {tuzak}', ['sn' => '<b>' . __e('{n} sn', ['n' => (int)setting('form_min_seconds', '3')]) . '</b>', 'kayit' => '<b>' . (int)setting('register_per_hour', '5') . '</b>', 'tuzak' => '<b>' . (setting('honeypot', '1') === '1' ? __e('açık') : __e('kapalı')) . '</b>']) . '</li></ul>'
        . '<p style="margin:8px 0 0"><a class="btn sm" href="/yonetim/ayarlar/guvenlik/">' . __e('Güvenlik ayarları') . '</a> <a class="btn ghost sm" href="/yonetim/ayarlar/captcha/">' . __e('Bot koruması (CAPTCHA)') . '</a> <a class="btn ghost sm" href="/yonetim/ayarlar/sosyal/">' . __e('Sosyal giriş') . '</a></p></div></section>';
    if ($nl) {
        $h .= '<section class="card"><div class="card-h"><span>' . __e('Şu an kilitli') . '</span></div><div class="tscroll"><table class="t"><tr><th>' . __e('Tür') . '</th><th>' . __e('Hedef') . '</th><th>' . __e('Başarısız') . '</th><th>' . __e('Son deneme') . '</th><th></th></tr>';
        foreach ($lock['ip'] as $r) $h .= '<tr><td>' . __e('Adres') . '</td><td>' . e($r['ip']) . '</td><td>' . (int)$r['n'] . '</td><td>' . e(fdatetime((int)$r['last_at'])) . '</td><td>' . adm_btn('/yonetim/giris-guvenligi/ac/', __e('Kilidi aç'), ['ip' => $r['ip']]) . '</td></tr>';
        foreach ($lock['pair'] as $r) $h .= '<tr><td>' . __e('Hesap + adres') . '</td><td>' . e(bf_label((string)$r['k'])) . ' ← ' . e($r['ip']) . '</td><td>' . (int)$r['n'] . '</td><td>' . e(fdatetime((int)$r['last_at'])) . '</td><td>' . adm_btn('/yonetim/giris-guvenligi/ac/', __e('Kilidi aç'), ['k' => $r['k'], 'ip' => $r['ip']]) . '</td></tr>';
        foreach ($lock['acct'] as $r) $h .= '<tr><td>' . __e('Hesap (tüm adresler)') . '</td><td>' . e(bf_label((string)$r['k'])) . '</td><td>' . (int)$r['n'] . '</td><td>' . e(fdatetime((int)$r['last_at'])) . '</td><td>' . adm_btn('/yonetim/giris-guvenligi/ac/', __e('Kilidi aç'), ['k' => $r['k']]) . '</td></tr>';
        $h .= '</table></div></section>';
    }
    $h .= '<section class="card"><div class="card-h"><span>' . __e('En çok başarısız deneme yapan adresler (24 saat)') . '</span></div><div class="tscroll"><table class="t"><tr><th>' . __e('Adres') . '</th><th>' . __e('Deneme') . '</th><th>' . __e('Denenen hesap') . '</th><th>' . __e('Son deneme') . '</th><th></th></tr>';
    $top = bf_top_ips(24, 15);
    foreach ($top as $r) $h .= '<tr><td>' . e($r['ip']) . '</td><td>' . (int)$r['n'] . '</td><td>' . (int)$r['hesap'] . '</td><td>' . e(fdatetime((int)$r['last_at'])) . '</td><td>' . adm_btn('/yonetim/giris-guvenligi/ac/', __e('Kilidi aç'), ['ip' => $r['ip']])
        . ' ' . adm_btn('/yonetim/giris-guvenligi/yasakla/', __e('Siteden yasakla'), ['ip' => $r['ip']], 'danger sm', __('{ip} adresi siteye tamamen yasaklansın mı?', ['ip' => $r['ip']])) . '</td></tr>';
    if (!$top) $h .= '<tr><td colspan="5"><div class="empty">' . __e('Son 24 saatte başarısız giriş yok.') . '</div></td></tr>';
    $h .= '</table></div></section>';
    $h .= '<section class="card"><div class="card-h"><span>' . __e('Son başarısız denemeler') . '</span><span>' . adm_btn('/yonetim/giris-guvenligi/temizle/', __e('Tümünü temizle'), [], 'danger sm', __('Tüm başarısız giriş kayıtları (ve kilitler) silinsin mi?')) . '</span></div><div class="tscroll"><table class="t"><tr><th>' . __e('Zaman') . '</th><th>' . __e('Adres') . '</th><th>' . __e('Hesap / giriş adı') . '</th></tr>';
    $rec = bf_recent(60);
    foreach ($rec as $r) $h .= '<tr><td>' . e(fdatetime((int)$r['created_at'])) . '</td><td>' . e($r['ip']) . '</td><td>' . e(bf_label((string)$r['login'])) . '</td></tr>';
    if (!$rec) $h .= '<tr><td colspan="3"><div class="empty">' . __e('Kayıt yok.') . '</div></td></tr>';
    admin_page(N_('Giriş güvenliği'), $h . '</table></div></section>');
});
route('POST', '/yonetim/giris-guvenligi/ac/', function () {
    csrf_check(); require_admin(); $ip = post('ip'); $k = post('k');
    if ($ip !== '' && $k !== '') { q('DELETE FROM login_attempts WHERE login=? AND ip=?', [$k, $ip]); mod_log('login_unlock', 'login+ip', 0, $k . ' ' . $ip); }
    elseif ($ip !== '') { q('DELETE FROM login_attempts WHERE ip=?', [$ip]); mod_log('login_unlock', 'ip', 0, $ip); }
    elseif ($k !== '') { q('DELETE FROM login_attempts WHERE login=?', [$k]); mod_log('login_unlock', 'login', 0, $k); }
    flash(__('Kilit açıldı.')); redirect('/yonetim/giris-guvenligi/');
});
route('POST', '/yonetim/giris-guvenligi/yasakla/', function () {
    csrf_check(); require_admin(); $ip = post('ip');
    // tek adres ya da IPv6 /64 bloğu (sayaç anahtarı) kabul edilir
    $ok = filter_var($ip, FILTER_VALIDATE_IP) || (preg_match('~^([0-9a-f:]+)/64$~i', $ip, $mm) && filter_var($mm[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6));
    if (!$ok) { flash(__('Geçersiz adres.'), 'err'); redirect('/yonetim/giris-guvenligi/'); }
    if (ip_in_list(client_ip(), $ip)) { flash(__('Kendi adresinizi yasaklayamazsınız.'), 'err'); redirect('/yonetim/giris-guvenligi/'); }
    $cur = (string)setting('banned_ips');
    if (!ip_in_list(preg_replace('~/64$~', '', $ip), $cur)) q('REPLACE INTO settings (k,v) VALUES (?,?)', ['banned_ips', rtrim($cur) . ($cur === '' ? '' : "\n") . '# ' . __('giriş denemeleri') . ' ' . fdate(time()) . "\n" . $ip]);
    q('DELETE FROM login_attempts WHERE ip=?', [$ip]); mod_log('ip_ban', 'ip', 0, $ip);
    flash(__('{ip} siteden yasaklandı (Ayarlar → Güvenlik → yasaklı IP listesinden kaldırabilirsiniz).', ['ip' => $ip])); redirect('/yonetim/giris-guvenligi/');
});
route('POST', '/yonetim/giris-guvenligi/temizle/', function () {
    csrf_check(); require_admin(); q('DELETE FROM login_attempts'); mod_log('login_clear', 'login', 0, __('tümü'));
    flash(__('Başarısız giriş kayıtları temizlendi.')); redirect('/yonetim/giris-guvenligi/');
});
