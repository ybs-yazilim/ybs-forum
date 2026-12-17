<?php
declare(strict_types=1);
/**
 * ÜYE TEMİZLİĞİ — «şüpheli üyeler» sezgisel denetimi ve rapor sorguları (app/lib/user_cleanup.php yükler).
 *
 * Şüpheli puanı: kullanıcı adı + e-posta + davranış işaretlerinin puanlı toplamı (0-100). Tek bir ZAYIF işaret eşiğe (varsayılan 60) tek başına ulaşamaz;
 * gerçek Türkçe adlar yanlış alarm üretmesin diye: Türkçe harfler (ğüşıöçİ) Latin sayılır, yaygın biçimler (Hakan_34, ali.yilmaz.1990, xX_Ali_Xx) ceza almaz,
 * rastgelelik ölçüleri yalnız UZUN (≥ 6-8 harf) sözcüklerde ve birden çok işaretle birleşince eşiğe yaklaşır.
 * Hiç listelenmeyenler: yönetici/moderatör, yasaklı, beyaz listedekiler (yanlış alarm), ≥ N mesajı olanlar, N yıldan eski üyeler.
 */

// ================================================================ 1) tek kullanımlık e-posta alan adları (yerleşik ~220; ek liste ayarlardan)
function ucl_disposable_builtin(): array
{
    static $l = null;
    if ($l === null) $l = array_flip(preg_split('~\s+~', trim('
        mailinator.com mailinator.net mailinator2.com mailinater.com notmailinator.com reallymymail.com sogetthis.com spamhereplease.com suremail.info thisisnotmyrealemail.com binkmail.com bobmail.info chammy.info devnullmail.com
        letthemeatspam.com mailin8r.com safetymail.info streetwisemail.com tradermail.info veryrealemail.com zippymail.info
        guerrillamail.com guerrillamail.net guerrillamail.org guerrillamail.biz guerrillamail.de guerrillamail.info guerrillamailblock.com sharklasers.com grr.la spam4.me pokemail.net
        10minutemail.com 10minutemail.net 10minutemail.org 10minutemail.co.uk 10minutemail.de 10minutesmail.com 10minemail.com 20minutemail.com 30minutemail.com tenminutemail.com
        temp-mail.org temp-mail.ru temp-mail.io tempmail.com tempmail.net tempmail.de tempmail.eu tempmail.dev tempmail.plus tempmail.ninja tempmail.email tempmailer.com tempmailer.de tempmailo.com tempinbox.com tempinbox.co.uk
        tempemail.net tempemail.com tempemail.co.za tempail.com tempm.com tempr.email tempmailaddress.com temporaryemail.net temporaryemail.us temporaryforwarding.com temporaryinbox.com tempomail.fr tempalias.com
        yopmail.com yopmail.fr yopmail.net cool.fr.nf jetable.fr.nf nospam.ze.tc nomail.xl.cx mega.zik.dj speed.1s.fr courriel.fr.nf moncourrier.fr.nf monemail.fr.nf monmail.fr.nf jetable.org jetable.net
        trashmail.com trashmail.net trashmail.org trashmail.de trashmail.at trashmail.io trashmail.me trashmail.ws trash-mail.com trash-mail.de trashemail.de trashymail.com trashymail.net trash2009.com trashdevil.com
        wegwerfmail.de wegwerfmail.net wegwerfmail.org wegwerfadresse.de wegwerfemail.de weg-werf-email.de
        getnada.com nada.email nada.ltd abyssmail.com boximail.com clrmail.com dropjar.com getairmail.com givmail.com inboxbear.com robot-mail.com tafmail.com vomoto.com zetmail.com
        dispostable.com discard.email discardmail.com discardmail.de spamavert.com spambox.us spamfree24.org spamfree24.com spamfree24.de spamfree24.eu spamfree24.info spamfree24.net spamgourmet.com spaml.com spaml.de spamspot.com
        spamex.com spamthisplease.com spambog.com spambog.de spambog.ru spambob.com spamcero.com spamcon.org spamcowboy.com spamdecoy.net spamfree.eu spamherelots.com spamhole.com spamify.com spaminator.de spamkill.info
        spammotel.com spamobox.com spamoff.de spamslicer.com spamstack.net spamthis.co.uk spamtroll.net spam.la spam.su spamail.de spamgoes.in thanksnospam.info
        fakeinbox.com fakemailgenerator.com emailfake.com email-fake.com emailondeck.com emailtemporar.ro emailtemporanea.com emailtemporanea.net emailtemporario.com.br emailwarden.com emailsensei.com emailxfer.com
        burnermail.io mailnesia.com mailnull.com mailcatch.com mailforspam.com mailmetrash.com mailmoat.com mailtemp.info mail-temporaire.fr maildrop.cc maildrop.cf maildrop.ga maildrop.gq maildrop.ml mailzilla.com mailzilla.org
        mohmal.com mohmal.im mohmal.in mohmal.tech moakt.com moakt.cc moakt.ws tmpeml.info throwawaymail.com throwam.com mintemail.com mytrashmail.com nowmymail.com mytemp.email mytempemail.com
        dropmail.me emlpro.com emltmp.com tmailor.com tmails.net tmail.ws tmailinator.com tmpmail.net tmpmail.org inboxkitten.com mailpoof.com luxusmail.org harakirimail.com
        1secmail.com 1secmail.org 1secmail.net esiix.com wwjmp.com xojxe.com yoggm.com kzccv.com qiott.com oosln.com vddaz.com icznn.com ezztt.com vjuum.com laafd.com txcct.com dcctb.com
        armyspy.com cuvox.de dayrep.com einrot.com fleckens.hu gustr.com jourrapide.com rhyta.com superrito.com teleworm.us teleworm.com
        sneakemail.com snakemail.com maileater.com mailexpire.com mailguard.me mailhazard.com mailimate.com mailme.lv mailme24.com mailshell.com mailsiphon.com mailslite.com mailtome.de mailtrash.net mailtv.net meltmail.com
        neverbox.com no-spam.ws nobulk.com noclickemail.com nogmailspam.info nomail2me.com nospam4.us nospamfor.us objectmail.com oneoffemail.com onewaymail.com otherinbox.com pookmail.com proxymail.eu putthisinyourspamdatabase.com
        quickinbox.com rcpt.at rejectmail.com safersignup.de safetypost.de saynotospams.com selfdestructingmail.com sendspamhere.com sharedmailbox.org shieldedmail.com shiftmail.com shitmail.me shortmail.net sinnlos-mail.de
        skeefmail.com slaskpost.se slopsbox.com smashmail.de sofimail.com sogetthis.com supergreatmail.com tagyourself.com temporarily.de tempthe.net throam.com tilien.com toiea.com trialmail.de turual.com twinmail.de
        tyldd.com uroid.com venompen.com viditag.com webm4il.info wh4f.org wilemail.com wuzup.net xagloo.com xemaps.com xents.com xmaily.com yuurok.com zehnminutenmail.de zoemail.org
        ephemail.net e4ward.com easytrashmail.com einmalmail.de eintagsmail.de explodemail.com filzmail.com fastacura.com fivemail.de flyspam.com get1mail.com getonemail.com getonemail.net gishpuppy.com goemailgo.com gotmail.net gotmail.org
        gowikibooks.com gowikicampus.com gowikicars.com gowikifilms.com gowikigames.com gowikimusic.com gowikinetwork.com gowikitravel.com gowikitv.com
    ')));
    return $l;
}
/** Yerleşik + yönetimden eklenen alan adları: [alan adı => true]. */
function ucl_disposable_set(): array
{
    static $s = null;
    if ($s === null) {
        $s = ucl_disposable_builtin();
        foreach (preg_split('~\R~', (string)setting('cleanup_disposable_extra')) ?: [] as $line) {
            $d = mb_strtolower(trim($line)); $d = ltrim($d, '@*.');
            if ($d !== '' && $d[0] !== '#' && preg_match('~^[a-z0-9.-]{3,190}$~', $d)) $s[$d] = true;
        }
    }
    return $s;
}
/** Alan adı (ya da üst alan adı) tek kullanımlık listesinde mi? (x.mailinator.com da yakalanır) */
function ucl_domain_disposable(string $domain): bool
{
    $set = ucl_disposable_set(); $parts = explode('.', mb_strtolower(trim($domain)));
    for ($i = 0, $n = count($parts) - 1; $i < $n; $i++) if (isset($set[implode('.', array_slice($parts, $i))])) return true;
    return false;
}

// ================================================================ 2) metin çözümleme (rastgelelik / reklam / alfabe)
const UCL_VOWELS = 'aeıioöuüâîûéèêàáóú';      // i18n-ok: ünlü harf kümesi (çözümleme verisi)
const UCL_BAD_TLD_STRONG = ['tk', 'ml', 'ga', 'cf', 'gq'];
const UCL_BAD_TLD = ['xyz', 'top', 'click', 'loan', 'work', 'win', 'bid', 'men', 'party', 'trade', 'date', 'faith', 'racing', 'review', 'science', 'stream', 'download', 'accountant', 'cricket', 'gdn', 'icu', 'cyou', 'buzz', 'rest', 'monster', 'cam', 'sbs', 'cfd', 'bond', 'lol', 'quest', 'site', 'online', 'shop', 'club', 'vip', 'live', 'store', 'pw', 'cc', 'ws', 'su'];
/** Reklam / kumar / ilaç / SEO sözcükleri: harf+rakam düzleştirilmiş metinde ALT DİZGE (≥ 5 harf) → puan. */
const UCL_SPAM_SUBSTR = ['casino' => 70, 'kazino' => 70, 'bahis' => 70, 'iddaa' => 70, 'tipobet' => 70, 'betboo' => 70, 'jackpot' => 70, 'slotgacor' => 70, 'viagra' => 70, 'buycialis' => 70, 'cialisonline' => 70, 'cheapcialis' => 70, 'levitra' => 70, 'escort' => 70, 'porno' => 70, 'pornhub' => 70,
    'xvideos' => 70, 'hentai' => 70, 'sikis' => 70, 'sexshop' => 70, 'backlink' => 70, 'replicawatch' => 70, 'replicarolex' => 70, 'kumarhane' => 70, 'forex' => 50, 'bitcoin' => 45, 'kredi' => 45, 'takipci' => 45, 'seoservis' => 60, 'seohizmet' => 60,
    'sosyalmedyauzman' => 20, 'instagramtakip' => 55, 'parakazan' => 55, 'evdenpara' => 55, 'hesapsatis' => 55, 'poker' => 55, 'onlinepharmacy' => 70, 'cheappharmacy' => 70, 'cheapnike' => 70, 'airmax' => 55, 'louisvuitton' => 60, 'rolexreplica' => 70];
/** Tek başına (sözcük olarak) geçince işaret sayılan kısa sözcükler → puan. */
const UCL_SPAM_TOKEN = ['seo' => 50, 'sex' => 50, 'xxx' => 60, 'porn' => 70, 'buy' => 35, 'cheap' => 35, 'loan' => 40, 'cash' => 30, 'pills' => 45, 'slot' => 45, 'bonus' => 35, 'dating' => 40, 'casino' => 70, 'bet' => 35, 'cialis' => 70];                       // 'cialis' yalnız TEK sözcük olarak (specialist / specialised gibi sözcükler içinde alt dizge olarak değil)

function ucl_fold(string $s): string { return mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $s), 'UTF-8'); }
function ucl_ascii(string $s): string { return strtr(ucl_fold($s), ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u']); }
/** Harf/rakam parçaları (ayraçlar: boşluk . _ - vb.). */
function ucl_tokens(string $s): array { return preg_split('~[^\p{L}\p{N}]+~u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: []; }

/**
 * Bir ad/e-posta yerel kısmı için «rastgele görünüm» işaretleri. Türkçe'de çok yaygın «ünsüz iskeleti» takma adlar (mhmtkyk, fthtncl = Mehmet Kaya, Fatih …)
 * yanlış alarm vermesin diye ünlüsüz diziler yalnızca Türkçe alfabede OLMAYAN harf (q w x) içerince ağır puan alır; yoksa en çok +14 (tek başına eşiğe yaklaşmaz).
 * @return array<int,array{0:string,1:int}> [etiket kodu, puan]
 */
function ucl_noise(string $s): array
{
    $out = []; $add = function (string $code, int $w) use (&$out) { if (!isset($out[$code]) || $out[$code] < $w) $out[$code] = $w; };
    $a = ucl_ascii($s); $ascii = !preg_match('~[^\x00-\x7F]~', $a);
    $flat = $ascii ? (string)preg_replace('~[^a-z0-9]+~', '', $a) : (string)preg_replace('~[^\p{L}\p{N}]+~u', '', $a); $flatL = $ascii ? strlen($flat) : mb_strlen($flat);
    if ($flatL === 0) return [];
    $letters = $ascii ? (string)preg_replace('~[^a-z]+~', '', $a) : (string)preg_replace('~[^\p{L}]+~u', '', $a);
    $nDigits = $ascii ? ($flatL - strlen($letters)) : preg_match_all('~\p{Nd}~u', $flat);
    // rakam dizileri
    $maxRun = 0; if ($nDigits && preg_match_all($ascii ? '~\d+~' : '~\p{Nd}+~u', $flat, $m)) foreach ($m[0] as $x) $maxRun = max($maxRun, mb_strlen($x));
    if ($nDigits === $flatL) { if ($flatL >= 9) $add('name_digits', 35); elseif ($flatL >= 6) $add('name_digits', 25); }
    else {
        if ($maxRun >= 8) $add('name_digits', 30); elseif ($maxRun >= 6) $add('name_digits', 20); elseif ($maxRun === 5) $add('name_digits', 8);
        if ($flatL >= 8 && $nDigits / $flatL >= 0.6) $add('name_digits', 25);
    }
    // aynı karakter yığını (aaaaa) ve tekrarlayan birim (asdasdasd, ererer, gmgmgm)
    $u = $ascii ? '' : 'u';
    $collapsed = (string)preg_replace('~(.)\1+~' . $u, '$1', $letters);                                       // sınannnnn → sinan (esnetilmiş gerçek ad ≠ çöp)
    if (preg_match('~(.)\1{4,}~' . $u, $flat)) $add('name_repeat', strlen($collapsed) <= 3 ? 30 : 18); elseif (preg_match('~(.)\1{3}~' . $u, $flat)) $add('name_repeat', 10);
    if ($letters !== '' && preg_match('~(.{2,4})\1{2,}~' . $u, $letters)) $add('name_repeat', 25);
    // klavye vurma kalıpları: 5'li ardışık tuş ya da yan yana tuş oranı yüksek
    foreach (['qwert', 'werty', 'ertyu', 'rtyui', 'asdfg', 'sdfgh', 'dfghj', 'fghjk', 'ghjkl', 'zxcvb', 'xcvbn', 'cvbnm', 'qazws', 'wsxed', 'poiuy', 'lkjhg', 'mnbvc', 'qweas', 'asdqw'] as $k)
        if (str_contains($flat, $k)) { $add('name_mash', 35); break; }
    if ($ascii && strlen($letters) >= 6 && ucl_key_adjacency($letters) >= 0.7) $add('name_mash', 35);
    // parça başına (yalnız Latin, ≥ 6 harf): ünsüz yığını, ünlü oranı
    if ($ascii) {
        foreach (preg_split('~[^a-z0-9]+~', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tok) {
            $L = (string)preg_replace('~(.)\1+~', '$1', (string)preg_replace('~\d+~', '', $tok)); $len = strlen($L); if ($len < 6) continue;      // art arda tekrarlayan harfler tek sayılır
            $rare = $len >= 8 && preg_match('~[qwx]~', $L);                                                          // Türkçe alfabede olmayan harf + UZUN dizi (kısa ünsüz iskeletleri, Kürtçe adlar: mrwhrg, xlnc yanlış alarm vermesin)
            $run = 0; if (preg_match_all('~[^aeiou\d]{5,}~', $L, $rm)) foreach ($rm[0] as $r) $run = max($run, strlen($r));
            if ($run >= 6) $add('name_random', $rare ? 40 : 12); elseif ($run === 5) $add('name_random', $rare ? 22 : 6);
            $v = preg_match_all('~[aeiou]~', $L);
            if ($len >= 8 && $v / $len < 0.15) $add('name_random', $rare ? 25 : 8);
            if ($v === 0 && $len >= 9) $add('name_random', 14);
        }
    }
    // büyük/küçük harf geçişi (küçük→BÜYÜK) ve harf ↔ rakam dönüşleri (a1b2c3d4): özgün yazımda parça başına
    foreach (preg_split('~[^\p{L}\p{N}]+~u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tok) {
        if (mb_strlen($tok) < 6) continue;
        $flips = preg_match_all('~\p{Ll}(?=\p{Lu})~u', $tok);
        if ($flips >= 5) $add('name_random', 30); elseif ($flips >= 3) $add('name_random', 18);
        if (preg_match_all('~\p{Nd}+|\P{Nd}+~u', $tok) - 1 >= 4) $add('name_random', 22);
    }
    $o = []; foreach ($out as $c => $w) $o[] = [$c, $w];
    return $o;
}
/** Harflerin yan yana tuşlara denk gelme oranı (Q klavye satırları; yalnız ASCII a-z): asdasd, qweqwe, hjklmn gibi vurma dizileri ≥ 0.7; gerçek sözcükler ~0.1-0.3. */
function ucl_key_adjacency(string $letters): float
{
    static $adj = null;
    if ($adj === null) { $adj = []; foreach (['qwertyuiop', 'asdfghjkl', 'zxcvbnm'] as $row) for ($i = 1, $n = strlen($row); $i < $n; $i++) { $adj[$row[$i - 1] . $row[$i]] = true; $adj[$row[$i] . $row[$i - 1]] = true; } }
    $n = strlen($letters) - 1; if ($n < 5) return 0.0; $hit = 0;
    for ($i = 0; $i < $n; $i++) if (isset($adj[$letters[$i] . $letters[$i + 1]])) $hit++;
    return $hit / $n;
}
/** Reklam / kumar / ilaç / SEO sözcüğü: [puan, bulunan sözcük] ya da null. */
function ucl_spam_word(string $s): ?array
{
    static $re = null;
    if ($re === null) $re = '~' . implode('|', array_map(fn($w) => preg_quote((string)$w, '~'), array_keys(UCL_SPAM_SUBSTR))) . '~';
    $asc = ucl_ascii($s); $flat = (string)preg_replace('~[^\p{L}\p{N}]+~u', '', $asc); $best = null;
    if (preg_match_all($re, $flat, $m)) foreach ($m[0] as $w) { $p = UCL_SPAM_SUBSTR[$w]; if ($best === null || $p > $best[0]) $best = [$p, $w]; }
    foreach (preg_split('~[^\p{L}\p{N}]+~u', $asc, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $t) if (isset(UCL_SPAM_TOKEN[$t]) && ($best === null || UCL_SPAM_TOKEN[$t] > $best[0])) $best = [UCL_SPAM_TOKEN[$t], $t];
    return $best;
}
/** Kullanıcı adındaki alfabe karışımı / yabancı alfabe / simge: [[kod, puan], …]. Türkçe harfler (ğüşıöçİ) Latin sayılır. */
function ucl_scripts(string $s): array
{
    if (!preg_match('~[^\x20-\x7E]~', $s)) return [];                                                  // düz ASCII: yabancı alfabe / simge yok
    $out = []; $latin = (bool)preg_match('~\p{Latin}~u', $s); $cyr = (bool)preg_match('~[\p{Cyrillic}\p{Greek}]~u', $s);
    $cjk = (bool)preg_match('~[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]~u', $s); $other = (bool)preg_match('~[\p{Arabic}\p{Hebrew}\p{Thai}\p{Devanagari}\p{Armenian}\p{Georgian}]~u', $s);
    if ($cyr && $latin) $out[] = ['name_script', 50]; elseif ($cyr) $out[] = ['name_script', 45];
    if ($cjk) $out[] = ['name_script', 55];
    if ($other && $latin) $out[] = ['name_script', 25]; elseif ($other) $out[] = ['name_script', 12];
    if (preg_match('~[\p{Cf}\p{Co}\p{Cn}]~u', $s)) $out[] = ['name_symbols', 40];
    elseif (preg_match('~[\p{So}\p{Sk}\p{Sc}]~u', $s)) $out[] = ['name_symbols', 15];
    return $out;
}
/** Kullanıcı adında bağlantı / alan adı: puan (0 = yok). */
function ucl_name_url(string $name): int
{
    if (preg_match('~(?:https?://|www\.)~i', $name)) return 60;
    if (preg_match('~[\p{L}\p{N}-]{3,}\.(com|net|org|info|biz|xyz|top|site|online|shop|club|vip|ru|tk|ml|ga|cf|gq|work|click|link|live|store|app|pw|cc|ws|su)(?![\p{L}\p{N}])~iu', $name, $m))
        return in_array(strtolower($m[1]), array_merge(UCL_BAD_TLD, UCL_BAD_TLD_STRONG, ['ru', 'link', 'work', 'click']), true) ? 45 : 25;
    return 0;
}
/** Ad ile e-posta yerel kısmı arasında ≥ 4 karakterlik ortak parça var mı? */
function ucl_name_mail_overlap(string $name, string $local): bool
{
    $a = ucl_ascii((string)preg_replace('~[^\p{L}]+~u', '', $name)); $b = ucl_ascii((string)preg_replace('~[^\p{L}]+~u', '', $local));
    if (strlen($a) < 4 || strlen($b) < 4) return true;                                  // karşılaştırılamayacak kadar kısa: uyumsuz sayma
    for ($i = 0, $n = strlen($a) - 3; $i < $n; $i++) if (str_contains($b, substr($a, $i, 4))) return true;
    return false;
}

// ================================================================ 3) üye puanı
/** Etiket kodu → okunur metin (çeviriye açık). */
function ucl_label_text(string $code): string
{
    return match ($code) {
        'disposable' => __('Tek kullanımlık e-posta'), 'banned_pattern' => __('Yasaklı e-posta kalıbı'), 'bad_tld' => __('Şüpheli e-posta uzantısı'), 'mail_dots' => __('E-postada aşırı nokta'), 'mail_digits' => __('E-postada aşırı rakam'),
        'mail_plus' => __('E-postada artı (+) etiketi'), 'mail_random' => __('Rastgele görünen e-posta'), 'mail_long' => __('Aşırı uzun e-posta'), 'mail_spam' => __('E-postada reklam sözcüğü'), 'name_spam' => __('Reklam / kumar / ilaç / SEO sözcüğü'),
        'name_url' => __('Kullanıcı adında bağlantı / alan adı'), 'name_random' => __('Rastgele görünen kullanıcı adı'), 'name_digits' => __('Uzun rakam dizisi'), 'name_repeat' => __('Tekrarlayan karakterler'), 'name_mash' => __('Klavye vurma kalıbı'),
        'name_script' => __('Karışık / yabancı alfabe'), 'name_symbols' => __('Simge / emoji / gizli karakter'), 'mismatch' => __('Ad – e-posta uyumsuz'), 'no_activity' => __('Kayıttan sonra hiç etkinlik yok'), 'unverified' => __('E-posta doğrulanmamış'),
        'shared_ip' => __('Aynı IP’den çok hesap'), 'rejected' => __('Reddedilmiş hesap'), 'bounce' => __('E-postası geri döndü'), 'never' => __('Hiç giriş yok'), 'inactive' => __('Uzun süredir giriş yok'), 'no_msg' => __('Mesajı yok'),
        default => $code,
    };
}
/** Kayıt IP'sini paylaşan hesap sayıları: [user_id => diğer hesap sayısı] (≥ 4 paylaşılanlar). */
function ucl_shared_register_ips(): array
{
    static $m = null; if ($m !== null) return $m;
    $m = []; if (!ucl_table_exists('user_ips')) return $m;
    foreach (all("SELECT a.user_id, MAX(c.n) n FROM user_ips a JOIN (SELECT ip, COUNT(DISTINCT user_id) n FROM user_ips WHERE source='register' GROUP BY ip HAVING n>=4) c ON c.ip=a.ip WHERE a.source='register' GROUP BY a.user_id") as $r) $m[(int)$r['user_id']] = (int)$r['n'] - 1;
    return $m;
}
/** Yasaklı e-posta kalıpları (Ayarlar → Üyelik → «Engellenen e-posta adresleri/alan adları»). */
function ucl_banned_email_patterns(): string { return (string)setting('banned_emails'); }
/**
 * Bir üyenin şüpheli puanı.
 * @param array $u   users satırı (username, email, state, joined_at, last_seen, message_count)
 * @param array $ctx shared (kayıt IP'sini paylaşan hesaplar), bounce (e-posta → true), banned_list (yasaklı e-posta kalıpları, küçük harf)
 * @return array{score:int,labels:array<int,array{0:string,1:int}>}
 */
function ucl_suspect_eval(array $u, array $ctx = []): array
{
    $L = []; $add = function (string $code, int $w) use (&$L) { if ($w > 0) $L[] = [$code, $w]; };
    $name = (string)$u['username']; $email = mb_strtolower(trim((string)($u['email'] ?? '')));
    // --- kullanıcı adı
    if ($sw = ucl_spam_word($name)) $add('name_spam', $sw[0]);
    $url = ucl_name_url($name); if ($url) $add('name_url', $url);
    $noise = []; foreach (ucl_noise($name) as [$c, $w]) $noise[$c] = ($noise[$c] ?? 0) + $w;
    $nsum = 0; foreach ($noise as $c => $w) { $add($c, $w); $nsum += $w; }
    $sc = []; foreach (ucl_scripts($name) as [$c, $w]) $sc[$c] = max($sc[$c] ?? 0, $w); foreach ($sc as $c => $w) $add($c, $w);
    // --- e-posta
    $local = ''; $domain = '';
    if ($email !== '' && ($at = strrpos($email, '@')) !== false) {
        $local = substr($email, 0, $at); $domain = substr($email, $at + 1);
        if ($domain !== '' && ucl_domain_disposable($domain)) $add('disposable', 70);
        foreach ((array)($ctx['banned_list'] ?? []) as $bp) if (fnmatch($bp, $email)) { $add('banned_pattern', 70); break; }
        $tld = substr(strrchr($domain, '.') ?: '', 1);
        if (in_array($tld, UCL_BAD_TLD_STRONG, true)) $add('bad_tld', 30); elseif (in_array($tld, UCL_BAD_TLD, true)) $add('bad_tld', 20); elseif ($tld === 'ru') $add('bad_tld', 12);
        $dots = substr_count(explode('+', $local)[0], '.'); if ($dots >= 4) $add('mail_dots', 30);
        $digits = preg_match_all('~\d~', $local); if ($digits >= 10) $add('mail_digits', 20); elseif ($digits >= 8) $add('mail_digits', 12);
        if (str_contains($local, '+')) $add('mail_plus', 10);
        if (strlen($local) > 40) $add('mail_long', 15);
        $mn = 0; foreach (ucl_noise(str_replace('+', '.', $local)) as [$c, $w]) if (in_array($c, ['name_random', 'name_repeat', 'name_mash'], true)) $mn = max($mn, $w);
        if ($mn > 0) $add('mail_random', min(30, $mn));
        if ($msw = ucl_spam_word($local)) $add('mail_spam', (int)round($msw[0] * 0.8));
        if (!ucl_name_mail_overlap($name, $local)) $add('mismatch', 6);
        if (!empty($ctx['bounce'][$email])) $add('bounce', 40);
    }
    // --- davranış
    $shared = (int)($ctx['shared'][(int)$u['id']] ?? 0);
    if ($shared >= 9) $add('shared_ip', 35); elseif ($shared >= 4) $add('shared_ip', 20);
    if (($u['state'] ?? '') === 'email_confirm' && (int)$u['joined_at'] < time() - 14 * 86400) $add('unverified', 10);
    if (($u['state'] ?? '') === 'rejected') $add('rejected', 25);
    $slack = ucl_int('cleanup_never_slack', 60, 0, 1440) * 60;
    $base = 0; foreach ($L as [$c, $w]) $base += $w;
    if ($base >= 20 && (int)$u['message_count'] === 0 && (int)$u['last_seen'] <= (int)$u['joined_at'] + $slack) $add('no_activity', 8);
    // toplam: kullanıcı adı rastgelelik işaretleri 60'ta, e-posta rastgelelik 30'da sınırlanır; genel üst sınır 100
    $sum = 0; $nameNoise = 0; foreach ($L as [$c, $w]) { if (in_array($c, ['name_random', 'name_digits', 'name_repeat', 'name_mash'], true)) $nameNoise += $w; else $sum += $w; }
    $sum += min(60, $nameNoise);
    usort($L, fn($a, $b) => $b[1] <=> $a[1]);
    return ['score' => min(100, $sum), 'labels' => $L];
}
/** Ortak bağlam: yasaklı e-posta kalıpları, paylaşılan kayıt IP'leri, geri dönen adresler. */
function ucl_suspect_ctx(): array
{
    $bounce = [];
    if (ucl_table_exists('mail_suppressions')) foreach (all("SELECT email FROM mail_suppressions WHERE reason='bounce_hard' AND source IN ('" . implode("','", UCL_TRUSTED_BOUNCE_SOURCES) . "')") as $r) $bounce[(string)$r['email']] = true;   // dış kaynaklı (API) satırlar şüpheli puanı da artırmaz
    $bl = []; foreach (preg_split('~\R~', ucl_banned_email_patterns()) ?: [] as $line) { $p = mb_strtolower(trim($line)); if ($p !== '' && $p[0] !== '#') $bl[] = $p; }
    return ['banned_list' => $bl, 'shared' => ucl_shared_register_ips(), 'bounce' => $bounce];
}

// ================================================================ 4) rapor sorguları
/** Raporlarda listelenmeyen hesaplar (yönetici/moderatör, yasaklı, beyaz liste) için ortak SQL koşulu. */
function ucl_base_where(string $a = 'u'): string
{
    return "$a.is_admin=0 AND $a.is_mod=0 AND $a.is_banned=0 AND $a.group_id NOT IN (3,4) AND FIND_IN_SET('3',$a.secondary_groups)=0 AND FIND_IN_SET('4',$a.secondary_groups)=0 AND NOT EXISTS (SELECT 1 FROM cleanup_whitelist w WHERE w.user_id=$a.id)";
}
const UCL_SORTS = ['id' => 'u.id', 'username' => 'u.username_lc', 'email' => 'u.email', 'joined' => 'u.joined_at', 'seen' => 'u.last_seen', 'msg' => 'u.message_count', 'state' => 'u.state', 'points' => 'u.trophy_points'];
function ucl_order(array $f, string $defCol, string $defDir): string
{
    $col = UCL_SORTS[(string)($f['sort'] ?? '')] ?? UCL_SORTS[$defCol]; $dir = strtolower((string)($f['dir'] ?? $defDir)) === 'desc' ? 'DESC' : 'ASC';
    return "$col $dir, u.id $dir";
}
function ucl_search_where(string $q, array &$p): string
{
    $q = trim($q); if ($q === '') return '';
    $p[] = '%' . mb_strtolower($q) . '%'; $p[] = '%' . $q . '%';
    return ' AND (u.username_lc LIKE ? OR u.email LIKE ?)';
}
const UCL_USER_COLS = 'u.id,u.username,u.username_lc,u.email,u.state,u.group_id,u.secondary_groups,u.is_banned,u.is_admin,u.is_mod,u.message_count,u.trophy_points,u.warning_points,u.joined_at,u.last_seen,u.discouraged';
/**
 * (a) Kayıttan sonra hiç dönmemiş üyeler. Süzgeç: days · slack (dk) · msg (any|0|le5) · verified (any|yes|no) · q · sort · dir.
 * @return array{rows:array,total:int}
 */
function ucl_report_never(array $f, int $limit, int $offset): array
{
    $days = max(0, (int)($f['days'] ?? ucl_int('cleanup_never_days', 30, 0, 36500))); $slack = max(0, (int)($f['slack'] ?? ucl_int('cleanup_never_slack', 60, 0, 1440))) * 60;
    $w = ucl_base_where() . ' AND u.joined_at<=? AND (u.last_seen=0 OR u.last_seen<=u.joined_at+?)'; $p = [time() - $days * 86400, $slack];
    $msg = (string)($f['msg'] ?? 'any'); if ($msg === '0') $w .= ' AND u.message_count=0'; elseif ($msg === 'le5') $w .= ' AND u.message_count<=5';
    $v = (string)($f['verified'] ?? 'any'); if ($v === 'yes') $w .= " AND u.state='valid'"; elseif ($v === 'no') $w .= " AND u.state='email_confirm'";
    $w .= ucl_search_where((string)($f['q'] ?? ''), $p);
    $total = (int)val("SELECT COUNT(*) FROM users u WHERE $w", $p);
    $rows = all('SELECT ' . UCL_USER_COLS . " FROM users u WHERE $w ORDER BY " . ucl_order($f, 'joined', 'asc') . ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $p);
    return ['rows' => $rows, 'total' => $total];
}
/** (b) Uzun süredir giriş yapmayanlar. Süzgeç: months · msg (any|0|le5) · points (any|0|pos) · group · q · sort · dir. */
function ucl_report_inactive(array $f, int $limit, int $offset): array
{
    $months = max(1, (int)($f['months'] ?? ucl_int('cleanup_inactive_months', 24, 1, 600)));
    $w = ucl_base_where() . ' AND u.last_seen>0 AND u.last_seen<=?'; $p = [(int)strtotime('-' . $months . ' months')];
    $msg = (string)($f['msg'] ?? '0'); if ($msg === '0') $w .= ' AND u.message_count=0'; elseif ($msg === 'le5') $w .= ' AND u.message_count<=5';
    $pt = (string)($f['points'] ?? 'any'); if ($pt === '0') $w .= ' AND u.trophy_points=0'; elseif ($pt === 'pos') $w .= ' AND u.trophy_points>0';
    if ((int)($f['group'] ?? 0) > 0) { $w .= ' AND u.group_id=?'; $p[] = (int)$f['group']; }
    $w .= ucl_search_where((string)($f['q'] ?? ''), $p);
    $total = (int)val("SELECT COUNT(*) FROM users u WHERE $w", $p);
    $rows = all('SELECT ' . UCL_USER_COLS . " FROM users u WHERE $w ORDER BY " . ucl_order($f, 'seen', 'asc') . ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $p);
    return ['rows' => $rows, 'total' => $total];
}
/** (d) E-postası geri dönenler: engel listesinde kalıcı hata (bounce_hard) olan adres, üyenin GÜNCEL e-postasıyla aynı. Yöneticiler de gösterilir (korumalı). */
function ucl_report_bounce(array $f, int $limit, int $offset): array
{
    if (!ucl_table_exists('mail_suppressions')) return ['rows' => [], 'total' => 0];
    $p = []; $w = "s.reason='bounce_hard' AND s.user_id>0 AND u.id=s.user_id AND LOWER(u.email)=s.email" . ucl_search_where((string)($f['q'] ?? ''), $p);
    $from = 'FROM mail_suppressions s JOIN users u ON u.id=s.user_id LEFT JOIN cleanup_pending cp ON cp.user_id=u.id';
    $total = (int)val("SELECT COUNT(*) $from WHERE $w", $p);
    $rows = all('SELECT ' . UCL_USER_COLS . ', s.created_at sup_at, s.updated_at sup_upd, s.source sup_source, s.note sup_note, cp.since pending_since ' . "$from WHERE $w ORDER BY " . ucl_order($f, 'joined', 'desc') . ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $p);
    return ['rows' => $rows, 'total' => $total];
}

// ---- (c) şüpheli üyeler: tarama + dosya önbelleği (JSON; 10 dk)
function ucl_suspect_cache_file(): string { return rtrim((string)cfg('storage'), '/') . '/cache/ucl_suspects.json'; }
function ucl_suspect_cache_clear(): void { @unlink(ucl_suspect_cache_file()); }
function ucl_suspect_sig(): string
{
    return md5(implode('|', [ucl_int('cleanup_protect_messages', 3, 0, 100000), ucl_int('cleanup_protect_years', 3, 0, 100), (string)setting('cleanup_disposable_extra'), ucl_banned_email_patterns(), ucl_int('cleanup_never_slack', 60, 0, 1440), 'v4']));
}
/**
 * Tüm adayları puanlar (salt okunur). Döner: ['at' => zaman, 'rows' => [[uid, puan, [[kod, puan], …]], …]] (puan ≥ 25, puana göre azalan).
 */
function ucl_suspect_scan(bool $force = false): array
{
    $f = ucl_suspect_cache_file(); $sig = ucl_suspect_sig();
    if (!$force && is_file($f) && filemtime($f) > time() - 600) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (is_array($j) && ($j['sig'] ?? '') === $sig && isset($j['rows'])) return $j;
    }
    $msgMax = ucl_int('cleanup_protect_messages', 3, 0, 100000); $years = ucl_int('cleanup_protect_years', 3, 0, 100);
    $cut = $years > 0 ? (int)strtotime('-' . $years . ' years') : 0;
    $ctx = ucl_suspect_ctx(); $rows = []; $last = 0;
    $w = ucl_base_where() . ($msgMax > 0 ? ' AND u.message_count<' . $msgMax : '') . ($cut > 0 ? ' AND u.joined_at>=' . $cut : '');
    do {
        $chunk = all("SELECT u.id,u.username,u.email,u.state,u.joined_at,u.last_seen,u.message_count FROM users u WHERE $w AND u.id>? ORDER BY u.id LIMIT 2000", [$last]);
        foreach ($chunk as $u) {
            $last = (int)$u['id']; $r = ucl_suspect_eval($u, $ctx);
            if ($r['score'] >= 25) $rows[] = [$last, $r['score'], $r['labels']];
        }
    } while (count($chunk) === 2000);
    usort($rows, fn($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
    $out = ['at' => time(), 'sig' => $sig, 'rows' => $rows];
    $dir = dirname($f); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $tmp = $f . '.' . getmypid(); if (@file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE)) !== false) @rename($tmp, $f);
    return $out;
}
/** (c) şüpheli üyeler sayfası. Süzgeç: threshold · src (all|name|mail|ip) · q · sort (score|joined|msg|username) · dir. */
function ucl_report_suspect(array $f, int $limit, int $offset): array
{
    $th = max(0, min(100, (int)($f['threshold'] ?? ucl_int('cleanup_suspect_threshold', 50, 0, 100)))); $src = (string)($f['src'] ?? 'all'); $q = ucl_fold(trim((string)($f['q'] ?? '')));
    $scan = ucl_suspect_scan(!empty($f['rescan'])); $hit = [];
    foreach ($scan['rows'] as $r) {
        if ($r[1] < $th) break;                                                                             // puana göre azalan
        if ($src !== 'all') {
            $codes = array_column($r[2], 0); $isMail = (bool)array_filter($codes, fn($c) => in_array($c, ['disposable', 'banned_pattern', 'bad_tld', 'mail_dots', 'mail_digits', 'mail_plus', 'mail_random', 'mail_long', 'mail_spam', 'bounce'], true));
            $isName = (bool)array_filter($codes, fn($c) => str_starts_with($c, 'name_')); $isIp = in_array('shared_ip', $codes, true);
            if (($src === 'mail' && !$isMail) || ($src === 'name' && !$isName) || ($src === 'ip' && !$isIp)) continue;
        }
        $hit[] = $r;
    }
    $ids = array_map(fn($r) => (int)$r[0], $hit); $users = [];
    foreach (array_chunk($ids, 1500) as $ch) foreach (all('SELECT ' . UCL_USER_COLS . ' FROM users u WHERE u.id IN (' . implode(',', $ch) . ') AND ' . ucl_base_where()) as $u) $users[(int)$u['id']] = $u;
    $rows = [];
    foreach ($hit as [$id, $score, $labels]) {
        if (!isset($users[$id])) continue;                                                                  // silinmiş / yasaklanmış / beyaz listeye alınmış (önbellek eskimiş)
        $u = $users[$id]; if ($q !== '' && !str_contains(ucl_fold((string)$u['username']), $q) && !str_contains(mb_strtolower((string)$u['email']), $q)) continue;
        $rows[] = $u + ['score' => $score, 'labels' => $labels];
    }
    $sort = (string)($f['sort'] ?? 'score'); $desc = strtolower((string)($f['dir'] ?? 'desc')) !== 'asc';
    if ($sort !== 'score') { $key = ['joined' => 'joined_at', 'msg' => 'message_count', 'username' => 'username_lc', 'seen' => 'last_seen', 'email' => 'email'][$sort] ?? 'joined_at'; usort($rows, fn($a, $b) => $desc ? $b[$key] <=> $a[$key] : $a[$key] <=> $b[$key]); }
    elseif (!$desc) $rows = array_reverse($rows);
    return ['rows' => array_slice($rows, $offset, $limit), 'total' => count($rows), 'scanned_at' => (int)$scan['at']];
}
/** Seçilen rapor için üye numaralarını (en çok $max) döner: «süzgeçteki tüm sonuçlar» seçimi. */
function ucl_report_ids(string $report, array $f, int $max = UCL_MAX_BATCH): array
{
    $max = max(1, min(UCL_MAX_BATCH, $max));
    $r = match ($report) { 'never' => ucl_report_never($f, $max, 0), 'inactive' => ucl_report_inactive($f, $max, 0), 'suspect' => ucl_report_suspect($f, $max, 0), 'bounce' => ucl_report_bounce($f, $max, 0), default => ['rows' => []] };
    return array_map(fn($u) => (int)$u['id'], $r['rows']);
}
