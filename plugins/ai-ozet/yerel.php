<?php
declare(strict_types=1);
/**
 * YEREL (API'siz, ücretsiz) konu özeti — yapay zekâ ÇAĞRILMAZ, token harcanmaz.
 *
 * Yöntem (çıkarımsal özet): konunun İLK mesajı temizlenir (alıntı/kod/bağlantı/e-posta/ek atılır); cümlelere bölünür; her cümle, mesajdaki ayırt edici kelimelerle (kök) ve KONU BAŞLIĞIYLA
 * örtüşmesine göre puanlanır; en iyi 2–3 cümle özgün sırasıyla gösterilir. Yeni bilgi uydurmaz; yalnızca mesajdaki cümleleri seçer.
 * Yeterli içerik yoksa (kısa mesaj, çoğu selamlama/bağlantı) özet ÜRETİLMEZ ve konu sayfasında kutu hiç görünmez ("yok" sonucu da saklanır; yeniden hesaplanmaz).
 *
 * DİL DUYARLI: önce metnin dili sezilir (aio_detect_lang: Türkçeye özgü harflerin oranı + iki dilin durak sözcük oranı → 'tr' | 'en' | 'xx'=belirsiz). Dile göre seçilenler:
 *   durak sözcükler · selamlama/kapanış kalıpları · küçük harfe çevirme (tr: I→ı, İ→i) · cümle bölme (en: e.g., i.e., Mr., vs. gibi kısaltmalarda bölünmez) ·
 *   kök (tr: ilk 5 harf, ekler kabaca yok sayılır; en: hafif ek sökücü; xx: ilk 5 harf). Türkçe metinde sonuç, dil duyarlılığından ÖNCEKİ sürümle birebir aynıdır.
 *
 * Saklama: ai_summaries (model='yerel'); last_post_id = ilk mesaj no, post_count = ilk mesajın düzenlenme zamanı (düzenlenirse yeniden hesaplanır), tokens_in = kullanılan eşik
 * (eşik değişince yeniden hesaplanır), tokens_out = algoritma sürümü (AIO_LOCAL_VER; artınca eski kayıtlar bir kez yeniden hesaplanır). Yapay zekâ özeti varsa o önceliklidir.
 */
const AIO_LOCAL_VER = 2;
function aio_local_on(): bool { return aio_cfg('local_mode', '0') === '1'; }
/** Dile uygun küçük harf: Türkçede I→ı ve İ→i; diğer dillerde yalnız İ→i (İngilizce «IS» → «is»). */
function aio_lc(string $s, string $lang = 'tr'): string
{
    return mb_strtolower($lang === 'tr' ? strtr($s, ['İ' => 'i', 'I' => 'ı']) : strtr($s, ['İ' => 'i']), 'UTF-8');
}
/** Özet için anlamsız (çok yaygın) sözcükler: 'tr' Türkçe, 'en' İngilizce, 'xx' (belirsiz dil) ikisi birlikte. */
function aio_stop(string $lang = 'tr'): array
{
    static $c = [];
    if (isset($c[$lang])) return $c[$lang];
    $tr = 'bir bu şu o ve ile da de ki mi mı mu mü için gibi kadar daha çok en ama fakat ancak veya ya hem ne nasıl neden hangi var yok olarak olan olduğu oldu olur olabilir ise her tüm bütün bazı sadece yalnız ayrıca göre sonra önce üzere değil bunu bunun buna bunlar şunu onu onun ona bana beni benim sana bizim biz siz sizin ben sen merhaba selam teşekkürler teşekkür rica ederim saygılar iyi günler çalışmalar arkadaşlar değerli hocam hocalarım bilgi bilgisi bilgileri konu konuyla konusunda mesaj varsa yapılan yapılması edilir edilen etmek edilmesi olması olmayan olmak ediyorum yapmak istiyorum istiyoruz lazım gerekiyor gerekir ise ancak dolayı nedeniyle halde zaman yani aslında şeklinde şekilde birlikte tarafından üzerinde altında içinde arasında hakkında konusunda';      // i18n-ok: Türkçe durak sözcük listesi (dil verisi)
    $en = 'the and but nor yet for with from into onto over under about above below between through during before after again further once down off here there when where why how what which who whom whose this that these those was were been being have has had having does did doing done will would shall should can could may might must ought mine myself ours ourselves you your yours yourself yourselves him his himself her hers herself its itself they them their theirs themselves not yes also just only very too quite rather really simply even still already ever never always often sometimes any some all each every both few more most other another such own same many much several various one two three first second next last new old good well better best get got gets getting make makes made making use used using uses like likely want wants wanted need needs needed let lets please thanks thank thanking regards regard sincerely cheers hello hey dear greetings kind warm wishes yours truly faithfully everyone anyone someone everybody guys team colleagues friends however therefore thus hence because since while whereas although though unless until whether either neither per via etc don doesn didn isn aren wasn weren won wouldn couldn shouldn haven hasn hadn cannot able than then else our out';
    return $c[$lang] = array_flip(explode(' ', $lang === 'tr' ? $tr : ($lang === 'en' ? $en : $tr . ' ' . $en)));
}
/**
 * Metnin dilini basitçe sezer: 'tr' | 'en' | 'xx' (belirsiz). Ölçüt: (1) Türkçeye özgü harflerin (ğ ı ş İ Ğ Ş) harfler içindeki oranı ≥ %1,5 → Türkçe;
 * (2) aksi halde iki dilin durak sözcüklerinin (çakışanlar çıkarılmış) sözcükler içindeki oranı: İngilizce ≥ %15 ve Türkçenin en az 2 katı → 'en'; Türkçe ≥ %10 ve İngilizcenin en az 2 katı → 'tr';
 * ikisi de çok düşükse 'xx'. Sezmek için çok kısa metinde (6 sözcükten az) eski davranış: 'tr'.
 */
function aio_detect_lang(string $title, string $text): string
{
    $s = mb_substr($title . "\n" . $text, 0, 3000, 'UTF-8');
    if (!preg_match_all('~\p{L}+~u', $s, $m)) return 'tr';
    $w = $m[0]; $n = count($w); if ($n < 6) return 'tr';
    $letters = 0; foreach ($w as $x) $letters += mb_strlen($x);
    $strong = (int)preg_match_all('~[ğışĞŞİ]~u', $s);                                                // ö/ü/ç başka dillerde de yaygındır: ayırt edici sayılmaz
    if ($letters > 0 && $strong / $letters >= 0.015) return 'tr';
    static $tr = null, $en = null;
    $tr ??= array_diff_key(aio_stop('tr'), aio_stop('en')); $en ??= array_diff_key(aio_stop('en'), aio_stop('tr'));
    $ht = 0; $he = 0;
    foreach ($w as $x) { $l = aio_lc($x, 'xx'); if (isset($tr[$l])) $ht++; elseif (isset($en[$l])) $he++; }
    $rt = $ht / $n; $re = $he / $n;
    if ($re >= 0.15 && $he >= 2 * $ht) return 'en';
    if ($rt >= 0.10 && $ht >= 2 * $he) return 'tr';
    if ($re < 0.08 && $rt < 0.05) return 'xx';
    return $he > $ht ? 'en' : 'tr';
}
/** Özet metni sayfa dilinden farklı bir dildeyse ` lang="…"` (erişilebilirlik / yazım denetimi); aynı dilde ya da belirsizse boş. */
function aio_lang_attr(string $summary): string
{
    $d = aio_detect_lang('', $summary); if ($d === 'xx') return '';
    $page = strtolower(explode('-', (string)lang_meta()['html'])[0]);
    return $d === $page ? '' : ' lang="' . $d . '"';
}
/** İlk mesajı düz metne çevirir: alıntı, kod, ek, medya, bağlantı, e-posta, telefon ve sansür kalıntıları atılır. */
function aio_local_clean(string $bb): string
{
    $t = $bb;
    do { $p = $t; $t = (string)preg_replace('~\[quote(?:=[^\]]*)?\](?:(?!\[quote).)*?\[/quote\]~is', ' ', $t); } while ($t !== $p);
    $t = (string)preg_replace(['~\[(code|php|html|media|attach|img|spoiler)(?:=[^\]]*)?\].*?\[/\1\]~is', '~\[url(?:=[^\]]*)?\](.*?)\[/url\]~is', '~\[(/?[A-Za-z*]+)(?:=[^\]]*)?\]~', '~https?://\S+|www\.\S+~i',
        '~[\w.+-]+@[\w-]+(?:\.[\w-]+)+~u', '~\[e-posta yasak\]~iu', '~\+?\d[\d\s().-]{8,}\d~u', '~[ \t]+~', '~\R{2,}~'], [' ', '$1', ' ', ' ', ' ', ' ', ' ', ' ', "\n"], $t);
    return trim(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}
/** Metni cümlelere böler. Türkçe: eski kural (noktalama + boşluk ya da satır sonu). Diğer diller: ayrıca İngilizce kısaltmalarda (e.g., i.e., Mr., Dr., vs., etc., No. 5, J. Smith …) bölünmez. */
function aio_split_sentences(string $txt, string $lang = 'tr'): array
{
    if ($lang === 'tr') return preg_split('~(?<=[.!?…])\s+|\n+~u', $txt) ?: [];
    $mark = "\u{E000}";                                                                                  // kısaltma noktası geçici işareti (özel kullanım alanı: gerçek metinde bulunmaz)
    $hide = fn(array $m): string => str_replace('.', $mark, $m[0]);
    $t = (string)preg_replace_callback('~(?<![\p{L}\p{N}.])(?:e\.g|i\.e|vs|mr|mrs|ms|dr|prof|sr|jr|st|inc|ltd|co|corp|dept|est|approx|cf|al|viz|incl|u\.s|u\.k|a\.m|p\.m)\.(?=\s)~iu', $hide, $txt);
    $t = (string)preg_replace_callback('~(?<![\p{L}\p{N}.])(?:no|nos|fig|figs|vol|pp|sec|ch|ref|refs|art|para)\.(?=\s*\d)~iu', $hide, $t);      // «No. 5», «Fig. 2»: yalnızca sayı geliyorsa kısaltma
    $t = (string)preg_replace_callback('~(?<![\p{L}\p{N}])etc\.(?=\s+[\p{Ll}(,;])~u', $hide, $t);          // «etc. and so on»; büyük harfle başlayan sonraki cümle bölünür
    $t = (string)preg_replace_callback('~(?<![\p{L}\p{N}])[B-HJ-Z]\.(?=\s+\p{Lu})~u', $hide, $t);          // baş harfler: «J. Smith»
    $parts = preg_split('~(?<=[.!?…])\s+|\n+~u', $t) ?: [];
    return array_map(fn($p) => str_replace($mark, '.', (string)$p), $parts);
}
/** «Hello everyone, I am …» → «I am …» (yalnız İngilizce selamlama; kalan cümle yeterince uzunsa). */
function aio_strip_greeting(string $s): string
{
    $r = (string)preg_replace('~^(?:hello|hi|hey|dear|greetings|good (?:morning|afternoon|evening|day))\b[^,.!?;:]{0,40}[,!:]\s*~iu', '', $s, 1);
    if ($r === $s || mb_strlen($r) < 35) return $s;
    return mb_strtoupper(mb_substr($r, 0, 1)) . mb_substr($r, 1);
}
/** Cümle selamlama/kapanışla mı başlıyor? (Türkçe desen eskisiyle aynı.) */
function aio_is_greeting(string $s, string $lang = 'tr'): bool
{
    $l = aio_lc($s, $lang);
    $tr = '~^(merhaba|selam|iyi (günler|çalışmalar|akşamlar|forumlar)|teşekkür|saygılar|sevgiler|rica ederim|herkese|değerli|sayın)\b~iu';
    $en = '~^(hi|hello|hey|dear|greetings|good (morning|afternoon|evening|day)|thanks?|thank you|many thanks|kind regards|best regards|warm regards|regards|best wishes|sincerely|cheers|yours (sincerely|faithfully|truly)|looking forward|hope (you|this|all)|to whom it may concern|have a (nice|good|great)|take care)\b~iu';
    return $lang === 'tr' ? (bool)preg_match($tr, $l) : ($lang === 'en' ? (bool)preg_match($en, $l) : (bool)(preg_match($tr, $l) || preg_match($en, $l)));
}
/** Cümlelere böler; çok kısa/çok uzun, selamlama-kapanış ve harf oranı düşük satırları atar. */
function aio_local_sentences(string $txt, string $lang = 'tr'): array
{
    $out = [];
    foreach (aio_split_sentences($txt, $lang) as $s) {
        $s = trim((string)preg_replace('~\s+~u', ' ', $s));
        if ($lang !== 'tr' && mb_strlen($s) >= 90) $s = aio_strip_greeting($s);
        $len = mb_strlen($s);
        if ($len < 35 || $len > 420) continue;
        if (aio_is_greeting($s, $lang) && $len < 90) continue;
        if (preg_match_all('~\p{L}~u', $s) / max(1, $len) < 0.78 || preg_match_all('~\d~', $s) / max(1, $len) > 0.1) continue;   // rakam/simge yığını (tablo, kod, numara listesi)
        if (substr_count($s, ' ') < 5) continue;
        $out[] = $s;
    }
    return $out;
}
/** Sözcük kökü. Türkçe ve belirsiz dil: ilk 5 harf (ekler kabaca yok sayılır). İngilizce: hafif ek sökücü (Porter'dan sadeleştirilmiş: çoğul/fiil ekleri → türetme ekleri → sondaki «e»), en çok 7 harf. */
function aio_stem(string $w, string $lang = 'tr'): string
{
    if ($lang !== 'en') return mb_substr($w, 0, 5);
    if (mb_strlen($w) <= 4) return $w;
    $w = (string)preg_replace(['~ies$~', '~sses$~', '~([^su])s$~u'], ['y', 'ss', '$1'], $w);
    if (preg_match('~^(.{2,}?)(?:ing|ed)$~u', $w, $m) && preg_match('~[aeiouy]~u', $m[1])) {
        $w = $m[1];
        if (preg_match('~([^aeiou])\1$~u', $w) && !preg_match('~(?:ll|ss|zz)$~', $w)) $w = mb_substr($w, 0, -1);        // stopp → stop
    }
    $w = (string)preg_replace('~(?<=.{4})(?:ization|isation|ational|ations?|itions?|ments?|ness|ities|ity|ive|ful|less|able|ible|ous|ants?|ents?|ers?|ors?|al|ic|ly)$~u', '', $w, 1);
    $w = (string)preg_replace('~(?<=.{3})e$~u', '', $w);
    return mb_substr($w, 0, 7);
}
function aio_words(string $s, string $lang = 'tr'): array
{
    $t = aio_lc($s, $lang);
    if ($lang !== 'tr') $t = (string)preg_replace('~(?<=\p{L})\'[a-z]{1,2}\b~u', '', str_replace('’', "'", $t));      // İngilizce kısaltmalar: don't → don, it's → it
    preg_match_all('~\p{L}[\p{L}\p{N}-]{2,}~u', $t, $m); $stop = aio_stop($lang);
    return array_values(array_filter($m[0], fn($w) => !isset($stop[$w])));
}
/** Metinden en fazla 3 cümlelik özet; yeterli içerik yoksa null. */
function aio_local_summary(string $title, string $firstPost, int $minChars = 350): ?string
{
    $txt = aio_local_clean(mb_substr($firstPost, 0, 14000));
    if (mb_strlen($txt) < $minChars) return null;
    $lang = aio_detect_lang($title, $txt);
    $tn = aio_lc(trim($title), $lang);                                                                 // başlığı aynen tekrarlayan cümleleri at (özet başlıktan fazlasını söylemeli)
    $sents = array_values(array_filter(aio_local_sentences($txt, $lang), fn($x) => mb_strlen($tn) < 12 || !str_contains(aio_lc($x, $lang), $tn)));
    if (count($sents) < 4 || array_sum(array_map('mb_strlen', $sents)) < $minChars) return null;
    $stem = fn(string $w): string => aio_stem($w, $lang);
    $freq = []; $tok = [];
    foreach ($sents as $i => $s) { $tok[$i] = array_map($stem, aio_words($s, $lang)); foreach ($tok[$i] as $w) $freq[$w] = ($freq[$w] ?? 0) + 1; }
    $ts = array_flip(array_map($stem, aio_words($title, $lang))); $score = []; $n = count($sents);
    foreach ($sents as $i => $s) {
        $sc = 0.0; foreach (array_unique($tok[$i]) as $w) $sc += log(1 + $freq[$w]) * (isset($ts[$w]) ? 2.5 : 1.0);
        $score[$i] = $sc / pow(max(1, count($tok[$i])), 0.55) * ($i === 0 ? 1.25 : 1.0) * (1 - min(0.3, $i / ($n * 4)));
    }
    arsort($score); $pick = array_slice(array_keys($score), 0, 3); sort($pick);
    $out = []; $len = 0;
    foreach ($pick as $i) { $s = $sents[$i]; if ($out && $len + mb_strlen($s) > 520) break; $out[] = rtrim($s, ' ,;:-') . (preg_match('~[.!?…]$~u', $s) ? '' : '.'); $len += mb_strlen($s); }
    return count($out) >= 2 ? implode(' ', $out) : null;
}
/** Konu için yerel özet (önbellekli). null = gösterilecek özet yok. */
function aio_local_for_thread(int $tid): ?string
{
    $t = one("SELECT id,title,first_post_id FROM threads WHERE id=? AND state='visible'", [$tid]); if (!$t) return null;
    $p = one("SELECT id,message,edited_at FROM posts WHERE id=? AND state='visible'", [$t['first_post_id']]); if (!$p) return null;
    $row = one('SELECT summary,model,last_post_id,post_count,tokens_in,tokens_out FROM ai_summaries WHERE thread_id=?', [$tid]);
    if ($row && $row['model'] !== 'yerel') return null;                                              // yapay zekâ özeti var: onu o gösterir
    $min = max(150, min(2000, (int)aio_cfg('local_min_chars', '350')));
    if ($row && (int)$row['last_post_id'] === (int)$p['id'] && (int)$row['post_count'] === (int)$p['edited_at'] && (int)$row['tokens_in'] === $min && (int)$row['tokens_out'] === AIO_LOCAL_VER) {
        return (string)$row['summary'] !== '' ? (string)$row['summary'] : null;
    }
    $sum = aio_local_summary((string)$t['title'], (string)$p['message'], $min);
    q('REPLACE INTO ai_summaries (thread_id,summary,post_count,last_post_id,model,tokens_in,tokens_out,created_at) VALUES (?,?,?,?,?,?,?,?)',
      [$tid, $sum ?? '', (int)$p['edited_at'], (int)$p['id'], 'yerel', $min, AIO_LOCAL_VER, time()]);      // tokens_in = kullanılan eşik, tokens_out = algoritma sürümü (değişince yeniden hesaplanır)
    return $sum;
}
