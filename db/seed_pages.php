<?php
declare(strict_types=1);
/**
 * Yardım merkezi ve yasal sayfalar (Türkçe ve İngilizce; GENEL ŞABLON metinlerdir — hukuki danışmanlık DEĞİLDİR, her sayfanın sonunda bu not yer alır). Kurulum sihirbazı (app/install) ve tools/seed_sayfalar.php kullanır.
 * Sayfa metinlerindeki {{board_title}} {{board_url}} {{contact_email}} {{company}} {{updated}} belirteçleri gösterim sırasında doldurulur (routes_feed.php).
 * Metinler __() ile yazılır, $lang diliyle (tr|en, kurulumda seçilen dil) __in() içinde üretilir; İngilizce karşılıklar lang/en/yardim-sayfalari.json'dadır. BBCode işaretleri çeviri anahtarlarının DIŞINDA tutulur.
 * Var olan (yönetimde düzenlenmiş) sayfaları EZMEZ. Döner: yeni eklenen sayfa sayısı.
 */
if (!function_exists('__in')) require_once dirname(__DIR__) . '/app/lib/i18n.php';

function ybs_seed_pages(PDO $pdo, ?callable $say = null, ?string $lang = null): int
{
    $say = $say ?? static function (string $m): void {};
    $lang = $lang !== null && isset(lang_available()[$lang]) ? $lang : LANG_BASE;
    $ladder = $pdo->query('SELECT min_points,title FROM user_titles ORDER BY min_points')->fetchAll(PDO::FETCH_ASSOC);

    $pages = __in($lang, function () use ($ladder): array {
        $b = fn(string $t): string => '[B]' . $t . '[/B]';                                                         // BBCode yardımcıları (işaretler çeviri anahtarlarına girmez)
        $h2 = fn(string $t): string => '[HEADING=2]' . $t . '[/HEADING]';
        $h3 = fn(string $t): string => '[HEADING=3]' . $t . '[/HEADING]';
        $ul = fn(string ...$items): string => "[LIST]\n" . implode('', array_map(fn(string $i): string => '[*]' . $i . "\n", $items)) . '[/LIST]';
        $a = fn(string $href, string $t): string => '[URL=' . $href . ']' . $t . '[/URL]';
        $doc = fn(string ...$parts): string => implode("\n\n", $parts);
        $lead = fn(string $label, string $text): string => '[B]' . $label . '[/B] ' . $text;                         // «Etiket: açıklama» satırı
        $site = '[B]{{board_title}}[/B]';
        $privacy = fn(string $t): string => $a('/yardim/gizlilik-politikasi/', $t);
        $contact = fn(string $t): string => $a('/bize-ulasin/', $t);
        $note = fn(): string => '[I]' . __('Not: Bu metin genel bir şablondur ve hukuki danışmanlık yerine geçmez. Yayımlamadan önce kendi durumunuza göre düzenleyin ve bir hukuk uzmanına danışın.') . '[/I]';

        $terms = $doc(
            __('{site} forumuna hoş geldiniz. Bu forumu kullanarak aşağıdaki şartları ve kuralları kabul etmiş olursunuz. Son güncelleme: {{updated}}', ['site' => $site]),
            $h2(__('1. Genel kurallar')) . "\n" . $ul(__('Diğer üyelere saygılı davranın; hakaret, tehdit, ayrımcılık ve kişisel saldırı yasaktır.'), __('Konuları ilgili forum bölümünde açın; konu dışı ve tekrarlanan mesajlardan kaçının.'),
                __('Konu başlıkları içeriği açıkça anlatmalı; yalnızca BÜYÜK HARFLE yazılmış başlıklar kullanmayın.'), __('Kendi adınıza birden fazla hesap açmayın.')),
            $h2(__('2. Telif hakkı ve doküman paylaşımı')) . "\n" . $ul(__('Telif hakkı size ait olmayan, lisansı paylaşıma izin vermeyen standart, kitap ve dokümanları izinsiz paylaşmayın.'),
                __('Paylaştığınız dokümanların yasal sorumluluğu paylaşan üyeye aittir. Hak sahiplerinin bildirimi üzerine içerik kaldırılır.'), __('Resmi standart ve yayınların kendi kurumlarından edinilmesi önerilir.')),
            $h2(__('3. Reklam ve spam')) . "\n" . $ul(__('İzinsiz reklam, bağlantı yığınları ve toplu mesajlar yasaktır. Ticari paylaşımlar için yönetimle iletişime geçin.'), __('İmzalarda ve profillerde aşırı bağlantı kullanımı moderatörlerce kaldırılabilir.')),
            $h2(__('4. Kişisel veriler')) . "\n" . __('Başkalarının kişisel verilerini (telefon, adres, kimlik bilgisi vb.) izinsiz paylaşmayın. Verilerinizin nasıl işlendiği {baglanti} açıklanmıştır.', ['baglanti' => $privacy(__('Gizlilik politikasında'))]),
            $h2(__('5. Moderasyon')) . "\n" . __('Yönetim ve moderatörler; kurallara aykırı içerikleri düzenleme, taşıma, silme, üyeleri uyarma, geçici ya da kalıcı yasaklama hakkına sahiptir. Uyarılar puanlanır; puanlar süre sonunda düşer.'),
            $h2(__('6. Sorumluluk reddi')) . "\n" . __('Forumdaki içerikler üyeler tarafından yazılır; doğruluğu ve güncelliği garanti edilmez. {{board_title}}, üyelerin görüşlerinden sorumlu değildir. Hizmet kesintisiz ya da hatasız olmayabilir.'),
            $h2(__('7. Değişiklikler')) . "\n" . __('Bu şartlar zaman zaman güncellenebilir; değişiklikler bu sayfada yayımlanır.'),
            $h2(__('8. İletişim')) . "\n" . __('Sorularınız için {baglanti} sayfasını ya da {{contact_email}} adresini kullanabilirsiniz.', ['baglanti' => $contact(__('Bize ulaşın'))]),
            $note());

        $policy = $doc(
            __('Bu metin, {site} ({{board_url}}) forumunu kullanırken kişisel verilerinizin 6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) kapsamında nasıl işlendiğini açıklar. Son güncelleme: {{updated}}', ['site' => $site]),
            $h2(__('Veri sorumlusu')) . "\n" . __('{{company}} — İletişim: {{contact_email}}'),
            $h2(__('İşlenen veriler ve amaçlar')) . "\n" . $ul(
                $lead(__('Hesap bilgileri:'), __('kullanıcı adı, e-posta adresi, parola (yalnızca şifrelenmiş özeti) — üyelik oluşturmak ve oturum açmak için.')),
                $lead(__('Profil bilgileri:'), __('avatar, konum, web sitesi, imza, hakkında yazısı — isteğe bağlıdır, yalnızca sizin paylaştığınız ölçüde.')),
                $lead(__('İçerik:'), __('konular, mesajlar, özel mesajlar, ekler, tepkiler, anket oyları — forum hizmetini sunmak için.')),
                $lead(__('Teknik veriler:'), __('IP adresi, tarayıcı bilgisi, oturum çerezleri — güvenlik, kötüye kullanımın önlenmesi ve yasal yükümlülükler için.')),
                $lead(__('İletişim:'), __('iletişim formundan gönderdiğiniz bilgiler — talebinizi yanıtlamak için.'))),
            $h2(__('Hukuki sebepler')) . "\n" . __('Verileriniz; sözleşmenin kurulması ve ifası (üyelik), hukuki yükümlülüklerin yerine getirilmesi, meşru menfaat (güvenlik ve kötüye kullanımın önlenmesi) ve açık rızanız (analitik/reklam çerezleri) sebeplerine dayanılarak işlenir.'),
            $h2(__('Aktarım')) . "\n" . __('Verileriniz satılmaz. Barındırma, e-posta ve (onay verdiyseniz) analitik/reklam hizmetleri için hizmet sağlayıcılarla, mevzuatın izin verdiği ölçüde paylaşılabilir; bu sağlayıcılar yurt dışında olabilir. Yasal talepler halinde yetkili makamlarla paylaşım yapılabilir.'),
            $h2(__('Saklama süresi')) . "\n" . __('Hesap verileri üyelik süresince saklanır. Hesabınızın silinmesini talep ederseniz kişisel verileriniz, yasal saklama yükümlülükleri saklı kalmak üzere silinir veya anonimleştirilir. Forumda yayımlanan mesajlar, tartışma bütünlüğü için anonimleştirilerek kalabilir.'),
            $h2(__('Haklarınız (KVKK m.11)')) . "\n" . __('Verilerinizin işlenip işlenmediğini öğrenme, bilgi talep etme, düzeltme, silme/yok etme, işlemenin kısıtlanmasını isteme, aktarılan üçüncü kişileri öğrenme, otomatik analiz sonuçlarına itiraz ve zararın giderilmesini talep etme haklarına sahipsiniz. Başvurularınızı {{contact_email}} adresine iletebilirsiniz.'),
            $h2(__('Güvenlik')) . "\n" . __('Parolalar tek yönlü şifreleme (bcrypt) ile saklanır; bağlantılar HTTPS ile korunur; yetkisiz erişime karşı teknik ve idari önlemler alınır.'),
            $h2(__('Çerezler')) . "\n" . __('Çerez kullanımı hakkında ayrıntılı bilgi için {baglanti} bakın.', ['baglanti' => $a('/yardim/cerez-politikasi/', __('Çerez politikasına'))]),
            $note());

        $deletion = $doc(
            __('{site} forumundaki hesabınızı ve kişisel verilerinizi nasıl sildirebileceğinizi ya da Google / Facebook bağlantınızı nasıl kaldırabileceğinizi bu sayfada bulabilirsiniz. Son güncelleme: {{updated}}', ['site' => $site]),
            $h2(__('1. Google veya Facebook bağlantısını kaldırma')) . "\n" . $ul(
                __('Foruma giriş yapın ve {baglanti} sayfasını açın.', ['baglanti' => $a('/hesap/bagli-hesaplar/', __('Hesabım → Bağlı hesaplar'))]),
                __('Kaldırmak istediğiniz hesabın yanındaki {dugme} düğmesine tıklayın. Bundan sonra o hesapla giriş yapılamaz; forum hesabınız ve yazdıklarınız yerinde kalır.', ['dugme' => $b(__('Bağlantıyı kaldır'))]),
                __('Hesabınızda parola yoksa son bağlantıyı kaldırmadan önce {baglanti} ile bir parola belirleyin.', ['baglanti' => $a('/parola-sifirla/', __('“Parolamı unuttum”'))])),
            $h2(__('2. Hesabınızı ve verilerinizi sildirme')) . "\n" . $ul(
                __('{baglanti} sayfasından (ya da hesabınızdaki e-posta adresinden {{contact_email}} adresine) “Hesap silme talebi” konulu bir mesaj gönderin. Google veya Facebook ile giriş yaptıysanız hesabınızdaki e-posta adresini ve kullanıcı adınızı yazın.', ['baglanti' => $contact(__('Bize ulaşın'))]),
                __('Kimliğinizi doğruladıktan sonra talebinizi en geç 30 gün içinde sonuçlandırırız.'),
                __('Hesabınız, profiliniz, bağlı Google/Facebook kayıtlarınız, özel mesajlarınız ve ek dosyalarınız silinir. Forumda yayımladığınız mesajlar, tartışma bütünlüğü için kullanıcı adınız anonimleştirilerek kalabilir. Yasal saklama yükümlülüğü olan kayıtlar (örneğin erişim kayıtları) süresi dolana kadar saklanır.')),
            $h2(__('3. Google veya Facebook tarafında erişimi kaldırma (isteğe bağlı)')) . "\n" . __('Forum, giriş sırasında yalnızca adınızı, e-posta adresinizi ve hesap numaranızı alır; erişim anahtarınızı saklamaz. Yine de uygulamanın hesabınıza erişimini kendi hesabınızdan kaldırabilirsiniz. Bu işlem forumdaki kayıtlı bilgilerinizi silmez; bunun için 2. adımı izleyin.') . "\n" . $ul(
                $lead(__('Facebook:'), __('Ayarlar ve gizlilik → Ayarlar → Uygulamalar ve web siteleri bölümünden bu uygulamayı seçip {dugme} düğmesine tıklayın.', ['dugme' => $b(__('Kaldır'))])),
                $lead(__('Google:'), __('Google Hesabınız → Güvenlik → “Google ile giriş yaptığınız üçüncü taraf uygulamalar” bölümünden bu forumu seçip erişimi kaldırın.'))),
            $h2(__('Daha fazla bilgi')) . "\n" . __('Verilerinizin nasıl işlendiği {baglanti} açıklanmıştır.', ['baglanti' => $privacy(__('Gizlilik politikasında'))]),
            $note());

        $cookies = $doc(
            __('{site} çerezleri; oturumunuzu sürdürmek, tercihlerinizi hatırlamak ve (onayınızla) hizmeti iyileştirmek için kullanır. Son güncelleme: {{updated}}', ['site' => $site]),
            $h2(__('Çerez nedir?')) . "\n" . __('Çerezler, ziyaret ettiğiniz sitenin tarayıcınıza yerleştirdiği küçük metin dosyalarıdır.'),
            $h2(__('Kullandığımız çerezler')) . "\n" . __('{baslik} (onay gerektirmez):', ['baslik' => $b(__('Zorunlu çerezler'))]) . "\n" . $ul(
                $b('ybsf') . ' — ' . __('oturum çerezi; giriş durumunuzu korur. Tarayıcıyı kapatınca silinir.'), $b('ybsf_consent') . ' — ' . __('çerez tercihinizi saklar (180 gün).'),
                $b('ybsn') . ' — ' . __('kapattığınız duyuruları hatırlar (1 yıl).'), $b('ybsv') . ' — ' . __('konu görüntülenme sayacının aynı kişiyi tekrar saymasını önler (1 saat).'),
                $b('ybsf_lang') . ' — ' . __('seçtiğiniz arayüz dilini hatırlar (1 yıl).')) . "\n"
                . __('{baslik} (yalnızca “Tümünü kabul et” derseniz yüklenir):', ['baslik' => $b(__('Tercihe bağlı çerezler'))]) . "\n" . $ul(
                $b('Google Analytics') . ' — ' . __('ziyaret istatistikleri (IP adresi anonimleştirilir).'), $b(__('Google AdSense ve reklam ortakları')) . ' — ' . __('ilgi alanına göre reklam gösterimi ve ölçümü.')) . "\n"
                . __('Ayrıca tarayıcınızda tema tercihiniz (açık/koyu) yerel depolamada saklanır.'),
            $h2(__('Tercihlerinizi yönetme')) . "\n" . __('Sayfanın altında çıkan çerez bildirimiyle seçim yapabilirsiniz. Tercihinizi değiştirmek için tarayıcınızdan bu siteye ait çerezleri silmeniz yeterlidir; bildirim yeniden görünür. Tarayıcı ayarlarınızdan da çerezleri engelleyebilirsiniz; bu durumda giriş yapma gibi bazı özellikler çalışmayabilir.'),
            $h2(__('Daha fazla bilgi')) . "\n" . __('Kişisel verilerin işlenmesi için {baglanti}, sorularınız için {{contact_email}} adresine bakabilirsiniz.', ['baglanti' => $privacy(__('Gizlilik politikasına'))]),
            $note());

        $text = __('metin'); $ic = fn(string $code): string => '[ICODE]' . $code . '[/ICODE]';
        $bbcode = $doc(
            __('Mesajlarınızı biçimlendirmek için köşeli parantezli etiketler (BBCode) kullanabilirsiniz. Editördeki düğmeler bunları sizin için ekler.'),
            $h3(__('Biçimlendirme')) . "\n" . $ul($b(__('Kalın')) . ': ' . $ic("[B]$text" . '[/B]'), '[I]' . __('İtalik') . '[/I]: ' . $ic("[I]$text" . '[/I]'), '[U]' . __('Altı çizili') . '[/U]: ' . $ic("[U]$text" . '[/U]'), '[S]' . __('Üstü çizili') . '[/S]: ' . $ic("[S]$text" . '[/S]'),
                __('Renk:') . ' ' . $ic("[COLOR=red]$text" . '[/COLOR]') . ' · ' . __('Boyut:') . ' ' . $ic("[SIZE=5]$text" . '[/SIZE]'), __('Hizalama:') . ' ' . $ic("[CENTER]$text" . '[/CENTER]') . ', ' . $ic("[RIGHT]$text" . '[/RIGHT]')),
            $h3(__('Bağlantı ve resim')) . "\n" . $ul($ic('[URL=https://example.com]' . __('bağlantı metni') . '[/URL]'), $ic('[IMG]https://example.com/image.jpg[/IMG]'), $ic('[MEDIA=youtube]VIDEO_ID[/MEDIA]') . ' — YouTube, Vimeo, Dailymotion'),
            $h3(__('Alıntı, liste, kod')) . "\n" . $ul($ic('[QUOTE="' . __('üye adı') . '"]' . __('alıntı') . '[/QUOTE]'), __('Liste:') . ' ' . $ic('[LIST][*]' . __('birinci') . '[*]' . __('ikinci') . '[/LIST]'),
                __('Kod:') . ' ' . $ic('[CODE]' . __('kod bloğu') . '[/CODE]'), __('Gizli içerik:') . ' ' . $ic('[SPOILER=' . __('Başlık') . "]$text" . '[/SPOILER]')),
            $h3(__('Ekler')) . "\n" . __('Mesaj yazarken “Dosya seç” ile belge ve resim ekleyebilirsiniz. Eklenen dosya mesajın altında listelenir.'));

        $smilies = $doc(__('Aşağıdaki kısa kodları yazdığınızda otomatik olarak emojiye dönüşür:') . "\n" . $ul(':) → 🙂', ':( → 🙁', ';) → 😉', ':P → 😛', ':o → 😮', ':D → 😀', '<3 → ❤️', ':ok: → 👌'), __('Editördeki emoji düğmelerini de kullanabilirsiniz.'));

        $ladderLines = []; foreach ($ladder as $r) $ladderLines[] = $b((string)$r['title']) . ' — ' . __('{n} ve üzeri ödül puanı', ['n' => $r['min_points']]);
        $trophies = $doc(__('Forumdaki aktiviteniz ve aldığınız tepkiler ödül puanı kazandırır. Puanınız arttıkça ünvanınız yükselir ve mesajlarınızda adınızın altında görünür.'), $h3(__('Ünvan merdiveni')) . "\n" . $ul(...$ladderLines), __('Özel bir ünvan almak için yönetimle iletişime geçebilirsiniz.'));

        $faq = $doc(
            $h3(__('Nasıl üye olurum?')) . "\n" . __('Sayfanın sağ üstündeki {dugme} düğmesiyle formu doldurun. Hesabınız hemen ya da yönetici onayından sonra etkinleşir.', ['dugme' => $b(__('Kayıt ol'))]),
            $h3(__('Parolamı unuttum, ne yapmalıyım?')) . "\n" . __('{baglanti} üzerindeki “Parolamı unuttum” bağlantısıyla e-posta adresinize sıfırlama bağlantısı gönderebilirsiniz.', ['baglanti' => $a('/giris/', __('Giriş sayfası'))]),
            $h3(__('Yeni konu nasıl açarım?')) . "\n" . __('İlgili forum bölümüne girin ve {dugme} düğmesine tıklayın. Başlık ve mesajınızı yazıp gönderin; dosya ekleyebilirsiniz.', ['dugme' => $b(__('Yeni konu aç'))]),
            $h3(__('Bildirimleri nasıl yönetirim?')) . "\n" . __('Sağ üstteki zil simgesi bildirimlerinizi, zarf simgesi özel mesajlarınızı gösterir. Hangi olaylarda e-posta alacağınızı {baglanti} ayarlayabilirsiniz.', ['baglanti' => $a('/hesap/bildirimler/', __('bildirim tercihlerinizden'))]),
            $h3(__('Okunmamış konuları nasıl görürüm?')) . "\n" . __('Okunmamış konular ve forumlar {kalin} yazılır, forum simgesi turuncu olur. “Tümünü okundu say” ile hepsini işaretleyebilirsiniz.', ['kalin' => '[B]' . __('kalın') . '[/B]']),
            $h3(__('Bir mesajı nasıl bildiririm?')) . "\n" . __('Mesajın altındaki {baglanti} bağlantısını kullanın; moderatörler inceleyecektir.', ['baglanti' => $b(__('Bildir'))]),
            $h3(__('Hesabımı silebilir miyim?')) . "\n" . __('Evet. {baglanti} sayfasından talebinizi iletin; KVKK kapsamında verileriniz silinir veya anonimleştirilir.', ['baglanti' => $contact(__('Bize ulaşın'))]));

        return [
            ['kullanim-kosullari', __('Şartlar ve kurallar'), 10, $terms], ['gizlilik-politikasi', __('Gizlilik politikası'), 20, $policy], ['veri-silme', __('Verilerinizi silme talimatları'), 25, $deletion],
            ['cerez-politikasi', __('Çerez politikası'), 30, $cookies], ['bbcode-yardimi', __('BBCode yardımı'), 40, $bbcode], ['ifadeler', __('İfadeler (emojiler)'), 50, $smilies],
            ['oduller', __('Ünvanlar ve ödüller'), 60, $trophies], ['sss', __('Sık sorulan sorular'), 70, $faq],
        ];
    });

    $st = $pdo->prepare('INSERT INTO pages (slug,title,body,published,updated_at,in_help,sort) VALUES (?,?,?,1,?,1,?) ON DUPLICATE KEY UPDATE in_help=1, sort=VALUES(sort)');
    $ins = 0;
    foreach ($pages as [$slug, $title, $sort, $body]) {
        $exists = $pdo->prepare('SELECT id FROM pages WHERE slug=?'); $exists->execute([$slug]);
        if ($exists->fetchColumn()) { $pdo->prepare('UPDATE pages SET in_help=1, sort=? WHERE slug=?')->execute([$sort, $slug]); $say("  (var, korundu) $slug"); continue; }      // i18n-ok
        $st->execute([$slug, $title, $body, time(), $sort]); $ins++; $say("  + $slug");
    }
    return $ins;
}
