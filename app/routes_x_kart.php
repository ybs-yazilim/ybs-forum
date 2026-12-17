<?php
declare(strict_types=1);
/**
 * Üye kartı — bir üye adının ya da avatarının üzerine gelince açılan küçük bilgi penceresi (XenForo'daki "member tooltip").
 *
 * Adres   : /uyeler/ad.ID/kart/ (iç yol /members/ad.ID/kart/) → yerleşimsiz HTML parçası; görünüm app/views/uye_kart.php.
 * Davranış: public/assets/kart.js — sitedeki profil bağlantılarını (ad ya da avatar) kendiliğinden bulur, kartı bağlantıdan türetilen adresten
 *           getirir; açılma/kapanma gecikmesi, konum, önbellek, takip / yok say düğmeleri orada. Biçim: public/assets/kart.css.
 * Gizlilik: PROFİL SAYFASIYLA AYNI kurallar (uye_head_ctx / privacy_allows): profil «yalnız belirli kişilere açık» ise kartta yalnız ad ve avatar;
 *           son görülme ve doğum yılı tercihlere uyar; moderatör menüsü yalnız yetkisi olana çıkar; genel izinler (gate_view_perms) bu yolu da kapsar.
 * Koruma  : kişi (ya da IP) başına 5 dakikada 300 istek (tarayıcı 60 sn önbelleğe aldığı için normal kullanım bunun çok altındadır) — kart ile üye taraması yapılamasın.
 * Yardımcılar app/routes_x_uyeler.php içinden yalnızca OKUNUR (uye_head_ctx, uye_ignore metni…).
 */
route('GET', '/members/(?:[^/]*?\.)?(?<id>\d+)/kart/', function (string $id) {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex'); header('Vary: Cookie');
    $me = me();
    if (!rate_limit('kart:' . ($me ? 'u' . (int)$me['id'] : client_ip()), 300, 300)) { http_response_code(429); header('Retry-After: 60'); return; }
    $u = one('SELECT * FROM users WHERE id=?', [(int)$id]);
    if (!$u || ((string)$u['state'] !== 'valid' && !is_mod())) { http_response_code(404); return; }       // onay bekleyen/devre dışı hesaplar herkese açık değil
    $canView = privacy_allows($me, $u, 'priv_view_profile');
    $head = uye_head_ctx($u, $me, $canView);
    echo x_view('uye_kart', ['u' => $u, 'me' => $me, 'head' => $head, 'canView' => $canView, 'canon' => url_user($u),
        'loc' => $canView ? mb_substr(trim((string)$u['location']), 0, 60) : '']);
});
