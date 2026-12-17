<?php
declare(strict_types=1);
/**
 * Ayar şeması: yönetim panelindeki tüm ayarlar burada tanımlıdır (grup → alanlar).
 * Tür: text | number | bool | select | textarea | secret | color | url
 * Eklentiler 'settings_schema' süzgeciyle yeni grup/alan ekleyebilir.
 */
function settings_schema(): array
{
    $s = [
    'genel' => ['title' => N_('Genel'), 'icon' => '🏠', 'desc' => N_('Forumun adı, açıklaması ve temel görünümü.'), 'fields' => [
        ['board_title', N_('Forum adı'), 'text', 'Forum', N_('Tarayıcı başlığında, menüde ve e-postalarda görünür.')],
        ['board_description', N_('Forum açıklaması'), 'textarea', 'Topluluk forumu', N_('Google sonuçlarında ve paylaşımlarda açıklama olarak kullanılır (en iyi: 120–160 karakter).')],
        ['board_url', N_('Forum adresi'), 'url', 'http://localhost:8085', N_('https://… ile başlayan tam adres (sonda / olmadan). Site haritası ve bağlantılar bunu kullanır.')],
        ['logo_url', N_('Logo adresi'), 'text', '/assets/logo-genel.svg', N_('Üst çubukta görünen logo. Kendi dosyanızı /assets/ altına koyup adresini yazın; boş bırakırsanız varsayılan logo kullanılır.')],
        ['footer_text', N_('Alt bilgi metni'), 'text', '© Forum', N_('Sayfa altında, “Forum yazılımı” bilgisinin önünde görünür (örn. © 2026 Firma Adı).')],
        ['company_name', N_('Firma / veri sorumlusu unvanı'), 'text', '', N_('Yasal sayfalarda (gizlilik politikası) veri sorumlusu olarak yazılır; boşsa forum adı kullanılır.')],
        ['homepage_notice', N_('Ana sayfa duyuru kutusu (BBCode)'), 'textarea', '', N_('Boş bırakırsanız gösterilmez.')],
        ['maintenance_mode', N_('Bakım modu'), 'bool', '0', N_('Açıkken yalnızca yöneticiler siteyi görür; ziyaretçiler bakım mesajını görür.')],
        ['maintenance_message', N_('Bakım mesajı'), 'textarea', 'Forumumuz kısa bir bakım çalışması nedeniyle geçici olarak kapalıdır. Lütfen daha sonra tekrar deneyin.', ''],    // i18n-ok: varsayılan değer site İÇERİĞİDİR (çevrilmez; kurulum sihirbazı dilin tohumunu ayrıca üretir)
    ]],
    'dil' => ['title' => N_('Dil ve bölge'), 'icon' => '🌐', 'desc' => N_('Arayüz dili. Türkçe ve İngilizce yerleşik gelir; diğer diller Görünüm → Diller sayfasından dil paketi olarak yüklenir.'), 'note' => 'lang_settings_note', 'fields' => [
        ['lang_default', N_('Varsayılan dil'), 'select', 'tr', N_('Ziyaretçiler ve yeni üyeler için kullanılan dil.'), lang_option_labels()],
        ['lang_autodetect', N_('Tarayıcı dilini algıla'), 'bool', '1', N_('Açıkken ziyaretçinin tarayıcı dili etkin dillerden biriyse forum o dille açılır; değilse varsayılan dil kullanılır.')],
        ['lang_user_choice', N_('Ziyaretçiler ve üyeler dil seçebilsin'), 'bool', '1', N_('Sayfa altında dil seçici görünür; üyenin seçimi hesabına kaydedilir. Kapalıyken herkes varsayılan dili (ya da tarayıcı dilini) görür.')],
    ]],
    'gorunum' => ['title' => N_('Görünüm'), 'icon' => '🎨', 'desc' => N_('Forumun teması ve ziyaretçilerin tema seçimi. Renkleri, hazır temaları ve Ek CSS\'i Görünüm → Temalar sayfasından düzenleyin.'), 'fields' => [
        ['theme_default', N_('Varsayılan tema'), 'select', 'okyanus', N_('Tema seçmemiş ziyaretçilerin ve yeni üyelerin gördüğü tema. Temaları Görünüm → Temalar sayfasında düzenlersiniz.'), theme_option_labels()],
        ['theme_user_choice', N_('Ziyaretçiler ve üyeler tema seçebilsin'), 'bool', '1', N_('Sayfa altında «Tema» seçici görünür (en az iki tema etkinse); üyenin seçimi hesabına kaydedilir. Kapalıyken herkes varsayılan temayı görür.')],
        ['external_fonts', N_('Harici yazı tipi (Google Fonts) kullan'), 'bool', '1', N_('Açıkken sayfalar Poppins yazı tipini Google sunucularından yükler; bu, her ziyaretçinin IP adresinin Google\'a gitmesi demektir (KVKK/GDPR açısından aydınlatma gerektirebilir). Kapalıyken sistem yazı tipleri kullanılır ve hiçbir harici istek yapılmaz.')],
        ['theme_follow_os', N_('Koyu temayı cihaz tercihine göre öner'), 'bool', '0', N_('Açıkken, tema seçmemiş ve cihazı koyu görünüme ayarlı ziyaretçilere ilk koyu tema gösterilir.')],
    ]],
    'uyelik' => ['title' => N_('Üyelik ve kayıt'), 'icon' => '👤', 'desc' => N_('Kayıt kuralları, doğrulama ve engellenecek adresler.'), 'fields' => [
        ['registration_open', N_('Yeni üye kaydı açık'), 'bool', '1', ''],
        ['moderate_new_users', N_('Yeni üyeler yönetici onayı beklesin'), 'bool', '0', ''],
        ['email_confirmation', N_('E-posta doğrulaması iste'), 'bool', '0', N_('E-posta (SMTP) ayarlarının doğru olması gerekir.')],
        ['register_per_hour', N_('Aynı adresten saatte en çok kayıt'), 'number', '5', N_('Spam kayıtlara karşı. 0 = sınırsız.')],
        ['password_min', N_('En kısa parola uzunluğu'), 'number', '8', ''],
        ['username_change', N_('Üyeler kullanıcı adını değiştirebilsin'), 'bool', '0', ''],
        ['require_dob', N_('Kayıtta doğum tarihi iste'), 'bool', '0', N_('Eski forumda açıktı. Doğum tarihi yaş sınırını denetlemek için kullanılır; profilde yalnızca üyenin gizlilik tercihine göre (gün/ay, yıl ayrı) gösterilir.')],
        ['min_age', N_('En küçük üye yaşı'), 'number', '13', N_('Doğum tarihi isteniyorsa bundan genç kayıt olamaz.')],
        ['username_min', N_('Kullanıcı adı en az kaç karakter'), 'number', '5', N_('Yalnızca yeni kayıtlar ve ad değişikliği için; eski üyelerin adları etkilenmez. Eski forumda 5 idi.')],
        ['username_max', N_('Kullanıcı adı en çok kaç karakter'), 'number', '25', N_('Eski forumda 25 idi.')],
        ['member_list', N_('Üye listesini ziyaretçilere göster'), 'bool', '0', N_('Kapalıyken “Üyeler” sayfasını yalnızca moderatörler görür (üye bilgilerini toplayan botlara karşı).')],
        ['user_title_field', N_('Üye ünvanı neye göre belirlensin'), 'select', 'trophy_points', N_('Mesajın yanındaki “Er, Onbaşı, Orgeneral…” ünvan merdiveni.'), ['trophy_points' => N_('Ödül puanı'), 'message_count' => N_('Mesaj sayısı')]],
        ['banned_emails', N_('Engellenen e-posta adresleri/alan adları'), 'textarea', '', N_('Her satıra bir tane. Örnek: *@mailinator.com')],
        ['banned_usernames', N_('Yasaklı kullanıcı adı sözcükleri'), 'textarea', "admin\nyonetici\nmoderator", N_('Her satıra bir sözcük; içinde geçen adlar alınamaz (yöneticiler hariç).')],    // i18n-ok: varsayılan değer site İÇERİĞİDİR (çevrilmez; kurulum sihirbazı dilin tohumunu ayrıca üretir)
    ]],
    'mesaj' => ['title' => N_('Mesajlar ve konular'), 'icon' => '💬', 'desc' => N_('Sayfa başına öğe sayıları, düzenleme ve içerik kuralları.'), 'fields' => [
        ['threads_per_page', N_('Sayfa başına konu'), 'number', '25', ''],
        ['posts_per_page', N_('Sayfa başına mesaj'), 'number', '20', ''],
        ['flood_seconds', N_('Mesajlar arası bekleme (sn)'), 'number', '10', N_('Flood iznine sahip gruplar muaftır.')],
        ['min_post_length', N_('En kısa mesaj uzunluğu'), 'number', '2', ''],
        ['edit_time_limit', N_('Üyeler mesajını kaç dakika düzenleyebilir'), 'number', '0', N_('0 = süre sınırı yok.')],
        ['allow_img_tags', N_('Mesajlarda harici resim ([IMG]) izin ver'), 'bool', '1', N_('Kapatırsanız yalnızca yüklenen ekler görünür.')],
        ['smilies_enabled', N_('İfadeleri (:) vb.) emojiye çevir'), 'bool', '1', ''],
        ['link_nofollow', N_('Üye bağlantılarına nofollow ekle'), 'bool', '1', N_('Spam bağlantılarının SEO değerini sızdırmaz.')],
        ['bad_words', N_('Yasaklı sözcükler (sansür)'), 'textarea', '', N_('Her satıra bir sözcük; mesajlarda *** olarak gizlenir. “gmail*=>[e-posta yasak]” yazarsanız o metinle değişir; başta/sonda * koyarsanız sözcük bütünlüğü aranmaz (gmail* → gmail.com da yakalanır). Konu adreslerine de uygulanır.')],
        ['signature_max', N_('İmza en çok karakter'), 'number', '300', ''],
    ]],
    'dosya' => ['title' => N_('Dosya yükleme'), 'icon' => '📎', 'desc' => N_('Ek boyutu, türleri ve güvenlik.'), 'fields' => [
        ['max_attach_mb', N_('En büyük dosya boyutu (MB)'), 'number', '10', N_('Sunucunun upload_max_filesize ayarından büyük olamaz.')],
        ['attach_exts', N_('İzinli uzantılar'), 'text', 'pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,zip,rar,txt', N_('Virgülle ayırın. Çalıştırılabilir türler (php, exe, sh…) her durumda reddedilir.')],
        ['attach_per_post', N_('Mesaj başına en çok ek'), 'number', '10', ''],
        ['guest_download', N_('Misafirler ekleri indirebilsin'), 'bool', '0', N_('KAPALI (önerilen): ziyaretçiler yalnızca resimleri görebilir (yazı içinde ve galeri penceresinde); belge/dosya (pdf, doc, xls, zip…) ve resim indirmek için üye olup giriş yapmaları gerekir — giriş/kayıt penceresi otomatik açılır. Açarsanız herkes indirebilir.')],
    ]],
    'eposta' => ['title' => N_('E-posta (SMTP)'), 'icon' => '✉️', 'desc' => N_('Bildirim ve parola sıfırlama e-postalarının gönderimi.'), 'fields' => [
        ['mail_enabled', N_('E-posta gönderimini etkinleştir'), 'bool', '0', N_('Kapalıyken e-postalar gönderilmez (yerelde günlüğe yazılır).')],
        ['mail_from', N_('Gönderen adresi'), 'text', 'noreply@localhost', ''],
        ['mail_from_name', N_('Gönderen adı'), 'text', 'Forum', ''],
        ['smtp_host', N_('SMTP sunucusu'), 'text', '', N_('Örnek: mail.alanadiniz.com')],
        ['smtp_port', N_('SMTP kapı numarası'), 'number', '587', N_('587 (STARTTLS), 465 (SSL), 25')],
        ['smtp_secure', N_('Şifreleme'), 'select', 'tls', '', ['none' => N_('Yok'), 'tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)']],
        ['smtp_user', N_('SMTP kullanıcı adı'), 'text', '', ''],
        ['smtp_pass', N_('SMTP parolası'), 'secret', '', N_('Kayıtlıysa boş bırakın; değiştirmek için yeni parola yazın.')],
        ['mail_footer', N_('E-posta alt metni'), 'textarea', 'Bu e-postayı forum bildirim ayarlarınız nedeniyle aldınız.', ''],    // i18n-ok: varsayılan değer site İÇERİĞİDİR (çevrilmez; kurulum sihirbazı dilin tohumunu ayrıca üretir)
    ]],
    'bildirim' => ['title' => N_('Bildirimler'), 'icon' => '🔔', 'desc' => N_('Üyelerin varsayılan bildirim tercihleri ve saklama süreleri.'), 'fields' => [
        ['notify_email_reply', N_('Yeni üyeler: izlenen konuya yanıt e-postası'), 'bool', '1', N_('Her üye kendi hesap ayarlarından değiştirebilir.')],
        ['notify_email_pm', N_('Yeni üyeler: özel mesaj e-postası'), 'bool', '1', ''],
        ['notify_email_quote', N_('Yeni üyeler: alıntılanınca e-posta'), 'bool', '0', ''],
        ['alerts_retention_days', N_('Okunmuş bildirimleri sakla (gün)'), 'number', '60', N_('Veritabanını hafif tutar. 0 = silme.')],
        ['mail_queue_batch', N_('Her çalıştırmada gönderilecek e-posta sayısı'), 'number', '20', N_('Sunucuyu yormamak için kuyruktan parça parça gönderilir.')],
    ]],
    'guvenlik' => ['title' => N_('Güvenlik'), 'icon' => '🔐', 'desc' => N_('Giriş koruması, oturum ve erişim kısıtları.'), 'fields' => [
        ['login_max_attempts', N_('Hesap başına başarısız giriş hakkı'), 'number', '10', N_('Aynı hesaba AYNI ADRESTEN (IPv6’da /64 blok) bu kadar başarısız denemeden sonra o adresin o hesaba girişi geçici kilitlenir; gerçek sahip başka adresten girebilir. Tüm adreslerden toplam eşik bunun 5 katıdır (dağıtık saldırıya karşı).')],
        ['login_lock_minutes', N_('Kilit süresi (dakika)'), 'number', '15', ''],
        ['login_ip_max_attempts', N_('Adres (IP) başına başarısız giriş hakkı'), 'number', '20', N_('Aynı adresten, kilit süresi içinde bu sayıdan fazla başarısız giriş yapılırsa o adres geçici engellenir. Ortak internet kullanan ofisler için yüksek tutun.')],
        ['login_captcha_after', N_('Kaç başarısız denemeden sonra CAPTCHA sorulsun'), 'number', '3', N_('0 = hiç sorma. Hesap ya da adres bu sayıya ulaşınca giriş formunda bot doğrulaması zorunlu olur (yöntem: Bot koruması sayfası).')],
        ['form_min_seconds', N_('Kayıt formu en erken kaç saniyede gönderilebilsin'), 'number', '3', N_('Botlar formu anında gönderir; insanlar göndermez. 0 = kapalı.')],
        ['admin_ip_allow', N_('Yönetim paneline izinli IP adresleri'), 'textarea', '', N_('Her satıra bir IP. BOŞ = herkes (giriş yapmış yöneticiler). Dikkat: kendi IP’nizi yanlış yazarsanız panele giremezsiniz.')],
        ['banned_ips', N_('Siteye girişi yasaklı IP adresleri'), 'textarea', '', N_('Her satıra bir IP; 192.168.*, 10.0.0.0/8 gibi aralıklar da yazılabilir. Bu adreslerden siteye hiç girilemez. # ile başlayan satır yorumdur.')],
        ['force_https', N_('HTTPS’e zorla yönlendir'), 'bool', '0', N_('Yalnızca sertifikanız kuruluysa açın.')],
        ['honeypot', N_('Formlarda gizli bot tuzağı'), 'bool', '1', ''],
        ['hide_ip_posts', N_('Mesajlarda IP adresini kaydetme'), 'bool', '0', N_('KVKK/gizlilik için IP’leri hiç saklamaz.')],
    ]],
    'captcha' => ['title' => N_('Bot koruması (CAPTCHA)'), 'icon' => '🛡️', 'desc' => N_('Kayıt, giriş ve parola sıfırlamada bot doğrulaması: yerleşik soru, Google reCAPTCHA veya Cloudflare Turnstile.'), 'note' => 'captcha_settings_note', 'fields' => [
        ['captcha_provider', N_('Doğrulama yöntemi'), 'select', 'builtin', N_('Dış hizmetlerde anahtarlar girilmeden etkinleşmez; anahtar eksikse yerleşik soru kullanılır (form korumasız kalmaz).'), defined('CAPTCHA_PROVIDERS') ? CAPTCHA_PROVIDERS : ['builtin' => N_('Yerleşik soru')]],
        ['captcha_on_register', N_('Kayıt formunda sor'), 'bool', '1', ''],
        ['captcha_on_login', N_('Girişte HER ZAMAN sor'), 'bool', '0', N_('Kapalıyken yalnızca art arda başarısız denemelerden sonra sorulur (Güvenlik → “Kaç başarısız denemeden sonra CAPTCHA sorulsun”).')],
        ['captcha_on_reset', N_('Parola sıfırlamada sor'), 'bool', '1', ''],
        ['captcha_on_contact', N_('İletişim formunda ziyaretçilere sor'), 'bool', '1', ''],
        ['recaptcha_v2_site', N_('reCAPTCHA v2 — site anahtarı'), 'text', '', N_('Google reCAPTCHA yönetim sayfasında “v2 · Ben robot değilim” türünde oluşturun.')],
        ['recaptcha_v2_secret', N_('reCAPTCHA v2 — gizli anahtar'), 'secret', '', ''],
        ['recaptcha_v3_site', N_('reCAPTCHA v3 — site anahtarı'), 'text', '', N_('“v3” türünde ayrı bir anahtar çifti gerekir (v2 anahtarları v3’te çalışmaz).')],
        ['recaptcha_v3_secret', N_('reCAPTCHA v3 — gizli anahtar'), 'secret', '', ''],
        ['captcha_v3_score', N_('reCAPTCHA v3 en düşük puan (%)'), 'number', '50', N_('Google 0–1 arası puan verir (1 = insan). %50 dengelidir; botlar fazla geçiyorsa yükseltin, gerçek üyeler takılıyorsa düşürün.')],
        ['turnstile_site', N_('Turnstile — site anahtarı'), 'text', '', N_('Cloudflare paneli → Turnstile.')],
        ['turnstile_secret', N_('Turnstile — gizli anahtar'), 'secret', '', ''],
    ]],
    'sosyal' => ['title' => N_('Sosyal giriş'), 'icon' => '🔗', 'desc' => N_('Google ve Facebook ile tek tıkla giriş ve kayıt.'), 'note' => 'social_settings_note', 'fields' => [
        ['social_signup', N_('Sosyal hesapla yeni üye kaydına izin ver'), 'bool', '1', N_('Kapalıysa yalnızca zaten üye olanlar bağlı hesapla giriş yapabilir.')],
        ['google_enabled', N_('Google ile girişi etkinleştir'), 'bool', '0', N_('Anahtarları girdikten sonra açın; giriş ve kayıt pencerelerinde “Google ile devam et” düğmesi görünür.')],
        ['google_client_id', N_('Google — istemci kimliği (Client ID)'), 'text', '', N_('…apps.googleusercontent.com ile biter.')],
        ['google_client_secret', N_('Google — istemci gizli anahtarı (Client Secret)'), 'secret', '', ''],
        ['facebook_enabled', N_('Facebook ile girişi etkinleştir'), 'bool', '0', ''],
        ['facebook_app_id', N_('Facebook — uygulama kimliği (App ID)'), 'text', '', N_('Eski forumda kullandığınız uygulamayı girerseniz eski Facebook bağlantılı üyeler sorunsuz giriş yapar.')],
        ['facebook_app_secret', N_('Facebook — uygulama gizli anahtarı (App Secret)'), 'secret', '', ''],
        ['facebook_graph_version', N_('Facebook Graph API sürümü'), 'text', 'v23.0', N_('Facebook sürümü eskirse (ör. v25.0) buradan güncelleyin.')],
    ]],
    'seo' => ['title' => N_('SEO'), 'icon' => '🔎', 'desc' => N_('Arama motoru görünürlüğü ve doğrulamalar.'), 'fields' => [
        ['seo_title_suffix', N_('Başlık sonuna eklenen ad'), 'text', '', N_('Boşsa forum adı kullanılır.')],
        ['seo_og_image', N_('Paylaşım görseli adresi (og:image)'), 'url', '', N_('Sosyal ağlarda paylaşılınca görünen 1200×630 görsel.')],
        ['seo_google_verify', N_('Google Search Console doğrulama kodu'), 'text', '', N_('meta name="google-site-verification" içeriği.')],
        ['seo_bing_verify', N_('Bing Webmaster doğrulama kodu'), 'text', '', ''],
        ['seo_yandex_verify', N_('Yandex doğrulama kodu'), 'text', '', ''],
        ['seo_ga_id', N_('Google Analytics ölçüm kimliği (G-XXXX)'), 'text', '', N_('Yalnızca çerez onayından sonra yüklenir.')],
        ['seo_noindex_members', N_('Üye profillerini arama motorlarından gizle'), 'bool', '0', ''],
        ['seo_robots_extra', N_('robots.txt’e eklenecek satırlar'), 'textarea', '', ''],
    ]],
    'adres' => ['title' => N_('Adres yapısı (rota filtreleri)'), 'icon' => '🔗', 'desc' => N_('Konu, forum, kategori ve üye adreslerinin başındaki sözcükler. Varsayılanlar eski forumdakilerle aynıdır; arama motorlarındaki adresler değişmez.'), 'fields' => [
        ['url_thread', N_('Konu adresi öneki'), 'urlpart', 'konu', N_('Örnek: /konu/baslik.123/ — eski forumdaki değer “konu”. Değiştirirseniz eski adres kendiliğinden yeni adrese 301 ile yönlenir; yine de Google’daki adresler yeniden taranır, gerekmedikçe değiştirmeyin.')],
        ['url_forum', N_('Forum adresi öneki'), 'urlpart', 'forum', N_('Örnek: /forum/genel.21/ — forum listesi de bu adreste açılır.')],
        ['url_category', N_('Kategori adresi öneki'), 'urlpart', 'kategori', N_('Örnek: /kategori/genel.3/ — ana kategoriler (içinde forum olanlar).')],
        ['url_member', N_('Üye profili öneki'), 'urlpart', 'uyeler', N_('Örnek: /uyeler/ad.20410/ — üye listesi aynı sözcükle /uyeler/ adresindedir.')],
    ]],
    'cerez' => ['title' => N_('Çerez ve gizlilik'), 'icon' => '🍪', 'desc' => N_('Çerez bildirimi ve yasal sayfalar (KVKK / GDPR).'), 'fields' => [
        ['cookie_banner', N_('Çerez bildirimini göster'), 'bool', '1', N_('Ziyaretçi onay vermeden analitik/reklam çerezleri yüklenmez.')],
        ['cookie_text', N_('Çerez bildirimi metni'), 'textarea', 'Bu site, oturumunuzu sürdürmek ve deneyiminizi iyileştirmek için çerezler kullanır. Zorunlu olmayan çerezler yalnızca onayınızla yüklenir.', ''],    // i18n-ok: varsayılan değer site İÇERİĞİDİR (çevrilmez; kurulum sihirbazı dilin tohumunu ayrıca üretir)
        ['cookie_policy_slug', N_('Çerez politikası sayfası'), 'text', 'cerez-politikasi', N_('Sayfalar bölümündeki adres.')],
        ['privacy_policy_slug', N_('Gizlilik politikası sayfası'), 'text', 'gizlilik-politikasi', ''],
        ['terms_slug', N_('Kullanım koşulları sayfası'), 'text', 'kullanim-kosullari', ''],
        ['contact_email', N_('İletişim e-posta adresi'), 'text', '', N_('Politikalarda ve iletişim sayfasında gösterilir.')],
    ]],
    'performans' => ['title' => N_('Performans'), 'icon' => '⚡', 'desc' => N_('Hız ve sunucu yükünü azaltan ayarlar.'), 'fields' => [
        ['page_cache', N_('Ziyaretçiler için sayfa önbelleği'), 'bool', '1', N_('Giriş yapmayan ziyaretçilere hazır sayfa verir; sunucuyu çok hafifletir.')],
        ['page_cache_ttl', N_('Önbellek süresi (saniye)'), 'number', '300', ''],
        ['search_per_min', N_('Dakikada en çok arama (kişi başı)'), 'number', '40', ''],
        ['online_window', N_('Çevrimiçi sayılma süresi (dakika)'), 'number', '15', ''],
        ['views_count', N_('Konu görüntülenme sayacı'), 'bool', '1', N_('Kapatmak veritabanı yazma yükünü azaltır.')],
    ]],
    ];
    return apply_filters('settings_schema', $s);
}
function settings_defaults(): array
{
    $d = [];
    foreach (settings_schema() as $g) foreach ($g['fields'] as $f) $d[$f[0]] = (string)$f[3];
    return $d;
}
