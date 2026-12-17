<?php
declare(strict_types=1);
/**
 * Gelişmiş arama motoru (XenForo «Ara» karşılığı): sorgu çözümleme, güvenli SQL üretimi, görünürlük/gizlilik kuralları, sonuç hazırlama.
 * app/routes_x_arama.php yükler; yalnızca çekirdek işlevlere (core.php, perms.php, bbcode.php, privacy.php, ui.php) dayanır.
 *
 * GÜVENLİK İLKELERİ
 *  - Kullanıcı girdisi SQL'e ASLA eklenmez: her değer konumsal parametredir (`?`); ORDER BY beyaz listeden, LIMIT sabittir, IN listeleri tam sayıya çevrilip bağlanır.
 *  - FULLTEXT dizgesini KULLANICI yazmaz, biz kurarız: girdi yalnızca harf/rakam/alt çizgi sözcüklerine bölünür (+ - * " ( ) @ < > ~ gibi işleçler düşer),
 *    her sözcük `+sözcük*` (ön ek eşleşmesi: Türkçe ekler için), tırnaklı tam ifade `+"…"` biçiminde yeniden yazılır. En çok 8 sözcük + 3 ifade, her biri ≥3 harf.
 *  - Maliyet koruması: aday kümesi en çok AR_MAX_ROWS (=1000 = 50 sayfa × 20) satırdır; sorguya MAX_EXECUTION_TIME ipucu eklenir (aşılırsa ArAramaZamanAsimi).
 *  - Görünürlük: yalnızca view_forums + search izni olan görüntüleyen; durum süzgeci (visible; onay yetkisi varsa +moderated; tam moderatör +deleted);
 *    özel konuşmalar HİÇBİR sorguda yer almaz; profil mesajları sahibinin «profil görünürlüğü» gizlilik tercihine uyar; yok sayılan üyelerin içeriği elenir.
 *  - Çıktı: her parça önce e() ile kaçırılır, vurgu etiketi (<b>) sonradan sarılır (ham metin üzerinde aralıklar bulunup parça parça kaçırılır).
 */

const AR_PER_PAGE = 20;
const AR_MAX_PAGES = 50;
const AR_MAX_ROWS = 1000;          // AR_PER_PAGE × AR_MAX_PAGES
const AR_MIN_TERM = 3;
const AR_MAX_TERMS = 8;
const AR_MAX_PHRASES = 3;
const AR_MAX_MS = 3500;            // tek aramanın en çok çalışma süresi (ms)

final class ArAramaZamanAsimi extends RuntimeException {}

// ================================================================ 1) sorgu çözümleme
/** Geçersiz UTF-8 / denetim karakterlerini temizler, uzunluğu kısıtlar. */
function ar_clean(string $s, int $max = 200): string
{
    $s = function_exists('mb_scrub') ? mb_scrub($s, 'UTF-8') : $s;
    $s = (string)preg_replace('~[\x00-\x1F\x7F]+~u', ' ', $s);
    return trim(mb_substr($s, 0, $max));
}
/** Metni harf/rakam/alt çizgi sözcüklerine böler. Kesme işaretinden sonraki ek düşer (ISO'nun → ISO). */
function ar_words(string $s): array
{
    $s = (string)preg_replace("~['’‘`´][\\p{L}]*~u", ' ', $s);
    return preg_split('~[^\p{L}\p{N}_]+~u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
}
/**
 * Anahtar kelimeleri çözer. Döner: terms (ön ek sözcükleri), phrases (tam ifadeler), ft (BOOLEAN MODE dizgesi, boş olabilir), like (LIKE ile aranacaklar),
 * hl (vurgulanacak sözcükler), ignored (yok sayılan kısa sözcükler).
 */
function ar_parse_keywords(string $raw): array
{
    $raw = ar_clean($raw, 200);
    $terms = []; $phrases = []; $ignored = []; $seen = [];
    $add = function (string $w) use (&$terms, &$ignored, &$seen) {
        $w = mb_substr($w, 0, 40); $k = mb_strtolower($w);
        if (mb_strlen($w) < AR_MIN_TERM) { if (!in_array($k, $ignored, true) && count($ignored) < 6) $ignored[] = $k; return; }
        if (isset($seen[$k]) || count($terms) >= AR_MAX_TERMS) return;
        $seen[$k] = 1; $terms[] = $w;
    };
    // "tam ifade" (düz / typografik tırnak) — yalnızca en az iki ≥3 harfli sözcük içerenler ifade sayılır
    // (kısa sözcükler ifadenin İÇİNDE korunur: InnoDB "kalite el kitabı" ifadesini ancak «el» yerindeyken bulur)
    $rest = (string)preg_replace_callback('~["“”„«»]([^"“”„«»]{1,120})["“”„«»]~u', function ($m) use (&$phrases, $add) {
        $w = array_slice(ar_words($m[1]), 0, 8); $long = array_filter($w, fn($x) => mb_strlen($x) >= AR_MIN_TERM);
        if (count($w) >= 2 && $long && count($phrases) < AR_MAX_PHRASES) $phrases[] = mb_strtolower(implode(' ', array_map(fn($x) => mb_substr($x, 0, 40), $w)));
        else foreach ($long as $x) $add($x);
        return ' ';
    }, $raw);
    foreach (ar_words($rest) as $w) $add($w);
    $ft = [];
    foreach ($phrases as $ph) $ft[] = '+"' . $ph . '"';              // ifade yalnızca harf/rakam/boşluk içerir → tırnak kaçışı gerekmez
    foreach ($terms as $t) $ft[] = '+' . $t . '*';
    $like = array_merge($phrases, array_map('mb_strtolower', $terms));
    $hl = $terms; foreach ($phrases as $ph) foreach (explode(' ', $ph) as $x) $hl[] = $x;
    return ['terms' => $terms, 'phrases' => $phrases, 'ft' => implode(' ', $ft), 'like' => $like, 'hl' => array_values(array_unique($hl)), 'ignored' => $ignored];
}
function ar_like_escape(string $s): string { return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s); }

// ================================================================ 2) vurgu ve özet
/** Bir sözcüğü Türkçe harf varyantlarına duyarsız (c=ç, g=ğ, i=ı=İ, o=ö, s=ş, u=ü) düzenli ifade parçasına çevirir — veritabanı karşılaştırmasıyla (utf8mb4_general_ci) aynı. */
function ar_term_pattern(string $term): string
{
    static $cls = ['a' => 'aAâÂ', 'c' => 'cCçÇ', 'g' => 'gGğĞ', 'i' => 'iIıİîÎ', 'o' => 'oOöÖ', 's' => 'sSşŞ', 'u' => 'uUüÜûÛ'];    // i18n-ok — harf varyantı tablosu (arayüz metni değil)
    static $fold = ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i', 'I' => 'i', 'î' => 'i', 'Î' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u', 'û' => 'u', 'Û' => 'u', 'â' => 'a', 'Â' => 'a'];
    $o = '';
    foreach (mb_str_split($term) as $ch) {
        $b = $fold[$ch] ?? mb_strtolower($ch);
        $o .= isset($cls[$b]) ? '[' . $cls[$b] . ']' : preg_quote($ch, '~');
    }
    return $o;
}
/** Vurgu düzenli ifadesi (sözcük BAŞINDA eşleşir; sonda serbest = ön ek). Boş dizge: vurgulanacak bir şey yok. */
function ar_hl_regex(array $kw): string
{
    $pat = [];
    foreach ($kw['phrases'] as $ph) $pat[] = implode('[^\p{L}\p{N}_]+', array_map('ar_term_pattern', explode(' ', $ph)));
    foreach ($kw['terms'] as $t) $pat[] = ar_term_pattern($t);
    if (!$pat) return '';
    usort($pat, fn($a, $b) => strlen($b) <=> strlen($a));
    return '~(?<![\p{L}\p{N}_])(?:' . implode('|', $pat) . ')~iu';
}
/** Ham metin → HTML: eşleşmeler <b> ile sarılır; her parça ÖNCE kaçırılır (varlık içine vurgu girmez). */
function ar_hl_html(string $text, string $re): string
{
    if ($re === '' || $text === '' || !@preg_match_all($re, $text, $m, PREG_OFFSET_CAPTURE)) return e($text);
    $o = ''; $pos = 0;
    foreach ($m[0] as [$s, $off]) {
        if ($off < $pos || $s === '') continue;
        $o .= e(substr($text, $pos, $off - $pos)) . '<b>' . e($s) . '</b>'; $pos = $off + strlen($s);
    }
    return $o . e(substr($text, $pos));
}
/** Mesaj gövdesinden (BBCode kaynağı) ilk eşleşmenin çevresinden ~$len karakterlik, vurgulu özet (HTML). */
function ar_snippet_html(string $raw, string $re, int $len = 230): string
{
    $plain = BBCode::plain($raw, 60000);
    if ($plain === '') return '';
    $start = 0;
    if ($re !== '' && @preg_match($re, $plain, $m, PREG_OFFSET_CAPTURE)) {
        $idx = mb_strlen(substr($plain, 0, (int)$m[0][1]));
        if ($idx > 70) {
            $start = $idx - 70;
            $sp = mb_strpos(mb_substr($plain, $start, 30), ' ');                      // sözcük sınırına hizala
            $start += $sp === false ? 0 : $sp + 1;
        }
    }
    $seg = mb_substr($plain, $start, $len); $more = mb_strlen($plain) > $start + $len;
    if ($more) { $cut = mb_strrpos($seg, ' '); if ($cut !== false && $cut > $len - 30) $seg = mb_substr($seg, 0, $cut); }
    return ($start > 0 ? '…' : '') . ar_hl_html($seg, $re) . ($more ? '…' : '');
}

// ================================================================ 3) ölçütler (GET → doğrulanmış dizi)
/**
 * Arama formundaki tarih alanının biçimi = etkin dil paketinin `date` biçimi (varsayılan d/m/Y → «gg/aa/yyyy» / «dd/mm/yyyy»).
 * ar_date_order(): alanların yazılış sırası (['d','m','y'] gibi) · ar_date_pattern(): okunur biçim («gg/aa/yyyy») · ar_date_example(): örnek tarih («25/11/2026»).
 */
function ar_date_order(): array
{
    $o = []; foreach (str_split((string)(lang_meta()['date'] ?? 'd/m/Y')) as $ch) { $k = ['d' => 'd', 'j' => 'd', 'm' => 'm', 'n' => 'm', 'Y' => 'y', 'y' => 'y'][$ch] ?? null; if ($k !== null && !in_array($k, $o, true)) $o[] = $k; }
    return count($o) === 3 ? $o : ['d', 'm', 'y'];
}
function ar_date_pattern(): string
{
    $tok = ['d' => __('gg'), 'j' => __('gg'), 'm' => __('aa'), 'n' => __('aa'), 'Y' => __('yyyy'), 'y' => __('yyyy')]; $o = '';
    foreach (str_split((string)(lang_meta()['date'] ?? 'd/m/Y')) as $ch) $o .= $tok[$ch] ?? $ch;
    return $o;
}
function ar_date_example(): string { return gmdate((string)(lang_meta()['date'] ?? 'd/m/Y'), gmmktime(12, 0, 0, 11, 25, 2026)); }
/** Dil paketinin tarih sırasındaki (varsayılan gg/aa/yyyy; gg.aa.yyyy ve yyyy-aa-gg de) tarih → o günün başlangıç zamanı; geçersizse null. */
function ar_parse_date(string $s): ?int
{
    $s = trim($s); if ($s === '') return null;
    $ord = ar_date_order();
    if (preg_match('~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$~', $s, $m)) {                       // yıl sonda: sıra dilin biçimine göre (gün/ay ya da ay/gün); yıl başta olan dillerde eski gün/ay/yıl yazımı
        if ($ord[0] === 'm') [$mo, $d] = [(int)$m[1], (int)$m[2]]; else [$d, $mo] = [(int)$m[1], (int)$m[2]];
        $y = (int)$m[3];
    }
    elseif (preg_match('~^(\d{4})([/.\-])(\d{1,2})\2(\d{1,2})$~', $s, $m) && ($m[2] === '-' || $ord[0] === 'y')) {       // yıl başta: yyyy-aa-gg her zaman; yıl-ay-gün sıralı dillerde / ve . ayracı da
        if ($ord[0] === 'y' && $ord[1] === 'd') [$d, $mo] = [(int)$m[3], (int)$m[4]]; else [$mo, $d] = [(int)$m[3], (int)$m[4]];
        $y = (int)$m[1];
    }
    else return null;
    if ($y < 1990 || $y > 2100 || !checkdate($mo, $d, $y)) return null;
    return (new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $y, $mo, $d)))->getTimestamp();
}
function ar_forum_tree(): array
{
    static $t = null; if ($t !== null) return $t;
    $t = ['by' => [], 'kids' => []];
    foreach (all('SELECT id,parent_id,type,title FROM nodes ORDER BY parent_id, display_order, id') as $r) { $t['by'][(int)$r['id']] = $r; $t['kids'][(int)$r['parent_id']][] = (int)$r['id']; }
    return $t;
}
/** Seçilen düğümler + altlarındaki tüm forumlar (kategori seçilirse içindeki forumlar). Yalnızca var olan forum kimlikleri döner. */
function ar_expand_forums(array $ids): array
{
    $t = ar_forum_tree(); $out = []; $q = []; $guard = 0;
    foreach ($ids as $id) if (isset($t['by'][(int)$id])) $q[] = (int)$id;
    while ($q && $guard++ < 500) {
        $id = array_shift($q); $n = $t['by'][$id] ?? null; if (!$n) continue;
        if ($n['type'] === 'forum') $out[$id] = $id;
        foreach ($t['kids'][$id] ?? [] as $k) $q[] = $k;
    }
    return array_values($out);
}
/** <option> listesi: kategoriler seçilebilir (içindeki tüm forumlar demek), alt forumlar girintili. */
function ar_forum_options(array $selected): string
{
    $t = ar_forum_tree(); $h = ''; $sel = array_flip(array_map('intval', $selected));
    $walk = function (int $pid, int $d) use (&$walk, &$h, $t, $sel) {
        foreach ($t['kids'][$pid] ?? [] as $id) {
            $n = $t['by'][$id]; if (!in_array($n['type'], ['category', 'forum'], true)) continue;
            $h .= '<option value="' . $id . '"' . (isset($sel[$id]) ? ' selected' : '') . ($n['type'] === 'category' ? ' class="ar-cat"' : '') . '>' . e(str_repeat('— ', $d) . $n['title']) . '</option>';
            $walk($id, $d + 1);
        }
    };
    $walk(0, 0); return $h;
}
/**
 * GET dizisini doğrular. Anahtarlar: t (post|thread|profile) · q · u · newer · older · title_only · first_only · forums[] · o (relevance|date|replies) · sayfa
 * Eski adres uyumu: tur=konu → konu başlıkları · tur=mesaj → mesajlar.
 */
function ar_criteria(array $g): array
{
    $str = fn(string $k): string => is_string($g[$k] ?? null) ? trim((string)$g[$k]) : '';
    $c = ['t' => 'post', 'q' => '', 'kw' => ar_parse_keywords(''), 'title_only' => false, 'first_only' => false, 'u' => '', 'uids' => [], 'unames' => [], 'unknown' => [],
          'newer_s' => '', 'older_s' => '', 'newer' => 0, 'older' => 0, 'older_end' => 0, 'forums' => [], 'fids' => [], 'o' => 'relevance', 'page' => 1,
          'errors' => [], 'notes' => [], 'submitted' => false, 'runnable' => false];
    $t = $str('t'); $legacy = $str('tur');
    if ($t === '' && $legacy !== '') { $t = $legacy === 'konu' ? 'thread' : 'post'; if ($legacy === 'konu') $c['title_only'] = true; }
    $c['t'] = in_array($t, ['post', 'thread', 'profile'], true) ? $t : 'post';
    $c['q'] = ar_clean($str('q'), 200);
    $c['kw'] = ar_parse_keywords($c['q']);
    $c['submitted'] = isset($g['q']) || isset($g['u']) || $legacy !== '';
    if ($c['t'] !== 'profile') {
        if (in_array($str('title_only'), ['1', 'on', 'true'], true)) $c['title_only'] = true;
        if (in_array($str('first_only'), ['1', 'on', 'true'], true)) $c['first_only'] = true;
    }
    // gönderici(ler): virgülle ayrılmış kullanıcı adları
    $c['u'] = ar_clean($str('u'), 300);
    if ($c['u'] !== '') {
        $names = [];
        foreach (explode(',', $c['u']) as $n) { $n = trim(mb_substr($n, 0, 60)); if ($n !== '' && count($names) < 10) $names[mb_strtolower($n)] = $n; }
        if ($names) {
            $rows = all('SELECT id, username FROM users WHERE username_lc IN (' . implode(',', array_fill(0, count($names), '?')) . ')', array_keys($names));
            $found = [];
            foreach ($rows as $r) { $c['uids'][] = (int)$r['id']; $c['unames'][] = (string)$r['username']; $found[mb_strtolower((string)$r['username'])] = 1; }
            foreach ($names as $lc => $orig) if (!isset($found[$lc])) $c['unknown'][] = $orig;
            if ($c['unknown']) $c['errors'][] = __('Gönderici bulunamadı: {liste}.', ['liste' => implode(', ', $c['unknown'])]);
        }
    }
    // tarih aralığı (gg/aa/yyyy)
    foreach (['newer', 'older'] as $k) {
        $s = $str($k); $c[$k . '_s'] = mb_substr($s, 0, 12);
        if ($s === '') continue;
        $ts = ar_parse_date($s);
        if ($ts === null) { $c['errors'][] = __('“{alan}” alanına {bicim} biçiminde bir tarih yazın (örn. {ornek}).', ['alan' => $k === 'newer' ? __('Şu tarihten sonra') : __('Şu tarihten önce'), 'bicim' => ar_date_pattern(), 'ornek' => ar_date_example()]); $c[$k . '_s'] = ''; continue; }
        $c[$k] = $ts; $c[$k . '_s'] = fdate($ts);
        if ($k === 'older') $c['older_end'] = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(date_default_timezone_get()))->modify('+1 day')->getTimestamp();
    }
    if ($c['newer'] && $c['older'] && $c['newer'] > $c['older']) $c['errors'][] = __('Başlangıç tarihi bitiş tarihinden sonra olamaz.');
    // forum süzgeci
    $f = $g['forums'] ?? [];
    if (is_array($f)) {
        $f = array_slice(array_values(array_unique(array_filter(array_map('intval', array_filter($f, 'is_scalar')), fn($x) => $x > 0))), 0, 80);
        $c['forums'] = array_values(array_filter($f, fn($x) => isset(ar_forum_tree()['by'][$x])));
        if ($c['forums']) {
            $c['fids'] = ar_expand_forums($c['forums']);
            $all = count(array_filter(ar_forum_tree()['by'], fn($n) => $n['type'] === 'forum'));
            if (count($c['fids']) >= $all) $c['fids'] = [];                  // hepsi seçili = süzgeç yok
            elseif (!$c['fids']) $c['fids'] = [0];                           // boş kategori seçildi: sonuç yok
        }
    }
    // sıralama
    $o = $str('o'); $c['o'] = in_array($o, ['relevance', 'date', 'replies'], true) ? $o : 'relevance';
    $hasKw = $c['kw']['ft'] !== '' || ($c['title_only'] && $c['kw']['like']) || ($c['t'] === 'profile' && $c['kw']['like']);
    if (!$hasKw && $c['o'] === 'relevance') $c['o'] = 'date';
    if ($c['t'] === 'profile' && $c['o'] === 'replies') $c['o'] = 'date';
    $c['page'] = max(1, min(AR_MAX_PAGES, (int)$str('sayfa')));
    // yürütülebilir mi?
    $hasUser = (bool)$c['uids'];
    if ($c['submitted']) {
        if ($c['q'] !== '' && !$c['kw']['like'] && !$hasUser) $c['errors'][] = __('Arama için en az {n} harfli bir sözcük yazın (kısa sözcükler yok sayılır).', ['n' => AR_MIN_TERM]);
        elseif ($c['q'] === '' && !$hasUser && !$c['unknown']) $c['errors'][] = __('Bir anahtar kelime ya da gönderici yazın.');
        elseif ($c['kw']['ignored'] && $c['kw']['like']) $c['notes'][] = __('Çok kısa sözcükler yok sayıldı: {liste} (en az {n} harf gerekir).', ['liste' => implode(', ', $c['kw']['ignored']), 'n' => AR_MIN_TERM]);
        elseif ($c['kw']['ignored'] && $hasUser) $c['notes'][] = __('Çok kısa sözcükler yok sayıldı: {liste}.', ['liste' => implode(', ', $c['kw']['ignored'])]);
    }
    $c['runnable'] = $c['submitted'] && !$c['errors'] && ($c['kw']['like'] || $hasUser);
    return $c;
}
/** Ölçütleri koruyan paylaşılabilir arama adresi (sayfa/sekme gibi alanlar $over ile değiştirilir). */
function ar_url(array $c, array $over = []): string
{
    $v = array_replace(['t' => $c['t'], 'q' => $c['q'], 'u' => $c['u'], 'newer' => $c['newer_s'], 'older' => $c['older_s'], 'title_only' => $c['title_only'] ? '1' : '',
                        'first_only' => $c['first_only'] ? '1' : '', 'o' => $c['o'] === 'relevance' ? '' : $c['o'], 'forums' => $c['forums'], 'sayfa' => $c['page']], $over);
    $qs = [];
    foreach ($v as $k => $x) {
        if (($k === 't' && $x === 'post') || ($k === 'sayfa' && (int)$x <= 1)) continue;
        if (is_array($x)) { foreach ($x as $y) $qs[] = rawurlencode((string)$k) . '[]=' . rawurlencode((string)$y); continue; }
        if ($x === '' || $x === null) continue;
        $qs[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$x);
    }
    return '/ara/' . ($qs ? '?' . implode('&', $qs) : '');
}

// ================================================================ 4) görünürlük / gizlilik / SQL yardımcıları
/** Görüntüleyenin görebileceği içerik durumları. Normal: visible · onay yetkisi: +moderated · tam moderatör: +deleted. */
function ar_states(): array
{
    $s = ['visible'];
    if (mod_can('mod_approve')) $s[] = 'moderated';
    if (is_mod()) $s[] = 'deleted';
    return $s;
}
/** IN listesi yer tutucuları (`?,?,?`) üretir ve değerleri sıralı parametre dizisine ekler. Değerler tam sayıya ya da dizgeye çevrilir. */
function ar_in(array $vals, array &$p): string
{
    if (!$vals) { $p[] = 0; return '?'; }
    foreach ($vals as $v) $p[] = is_int($v) ? $v : (is_numeric($v) && (string)(int)$v === (string)$v ? (int)$v : (string)$v);
    return implode(',', array_fill(0, count($vals), '?'));
}
/** Görüntüleyenin yok saydığı üyeler (en çok 300). */
function ar_ignored_ids(): array
{
    static $m = []; $u = me(); if (!$u) return [];
    $id = (int)$u['id'];
    if (!isset($m[$id])) $m[$id] = array_map('intval', array_column(all('SELECT ignored_user_id FROM ignores WHERE user_id=? LIMIT 300', [$id]), 'ignored_user_id'));
    return $m[$id];
}
/**
 * Gizlilik süzgeci SQL parçası: $col üyesinin $key tercihi (Hesap → Gizlilik; varsayılan «herkes») görüntüleyene izin vermiyorsa satır elenir.
 * Yönetici/moderatör ve üyenin kendisi her zaman görür. '' dönerse süzgeç yok. Parametreler SIRAYLA $p'ye eklenir.
 */
function ar_priv_sql(string $col, string $key, array &$p): string
{
    if (!preg_match('~^[a-z_]+(\.[a-z_]+)?$~', $col)) throw new InvalidArgumentException('sütun');
    $v = me();
    if ($v && (!empty($v['is_admin']) || !empty($v['is_mod']))) return '';
    if (!$v) { $p[] = $key; return "NOT EXISTS (SELECT 1 FROM user_prefs up WHERE up.user_id=$col AND up.k=? AND up.v IN ('members','followed','none'))"; }
    $id = (int)$v['id'];
    $p[] = $id; $p[] = $key; $p[] = $id;
    return "($col=? OR NOT EXISTS (SELECT 1 FROM user_prefs up WHERE up.user_id=$col AND up.k=? AND (up.v='none' OR (up.v='followed' AND NOT EXISTS (SELECT 1 FROM follows f WHERE f.user_id=$col AND f.follow_user_id=?)))))";
}
/** Ortak süzgeçler: gönderici, tarih aralığı, yok sayılanlar. Parça eklendikçe parametre de eklenir (sıra korunur). */
function ar_common_where(array $c, string $dateCol, string $userCol, array &$w, array &$p): void
{
    foreach ([$dateCol, $userCol] as $x) if (!preg_match('~^[a-z_]+\.[a-z_]+$~', $x)) throw new InvalidArgumentException('sütun');
    if ($c['uids']) $w[] = "$userCol IN (" . ar_in($c['uids'], $p) . ')';
    if ($c['newer']) { $w[] = "$dateCol >= ?"; $p[] = (int)$c['newer']; }
    if ($c['older']) { $w[] = "$dateCol < ?"; $p[] = (int)$c['older_end']; }
    if ($ig = ar_ignored_ids()) $w[] = "$userCol NOT IN (" . ar_in($ig, $p) . ')';
}

// ================================================================ 5) aday sorguları (k, id, ts, rel, replies)
/** Mesajlar: FULLTEXT (message) — anahtar kelime yoksa yalnızca gönderici süzgeci. */
function ar_q_posts(array $c, array &$p): string
{
    $ft = $c['kw']['ft']; $use = $ft !== ''; $w = [];
    $sql = "SELECT 'p' AS k, p.id AS id, p.created_at AS ts, " . ($use ? 'MATCH(p.message) AGAINST (? IN BOOLEAN MODE)' : '0') . ' AS rel, t.reply_count AS replies FROM posts p JOIN threads t ON t.id=p.thread_id WHERE ';
    if ($use) { $p[] = $ft; $w[] = 'MATCH(p.message) AGAINST (? IN BOOLEAN MODE)'; $p[] = $ft; }
    $st = ar_states();
    $w[] = 'p.state IN (' . ar_in($st, $p) . ')';
    $w[] = 't.state IN (' . ar_in($st, $p) . ')';
    ar_common_where($c, 'p.created_at', 'p.user_id', $w, $p);
    if ($c['fids']) $w[] = 't.node_id IN (' . ar_in($c['fids'], $p) . ')';
    return $sql . implode(' AND ', $w);
}
/** Konu başlıkları (LIKE, tüm sözcükler VE ile) — anahtar kelime yoksa gönderici süzgeci. Konu satırı döner (tarih = konunun açılışı). $tid: türetilmiş tabloda kullanım biçimi (k/id yerine tid). */
function ar_q_title(array $c, array &$p, bool $tid = false): string
{
    $w = []; $st = ar_states();
    $sql = 'SELECT ' . ($tid ? 't.id AS tid' : "'t' AS k, t.id AS id") . ', t.created_at AS ts, 100 AS rel, t.reply_count AS replies FROM threads t WHERE ';
    foreach ($c['kw']['like'] as $l) { $w[] = 't.title LIKE ?'; $p[] = '%' . ar_like_escape($l) . '%'; }
    $w[] = 't.state IN (' . ar_in($st, $p) . ')';
    ar_common_where($c, 't.created_at', 't.user_id', $w, $p);
    if ($c['fids']) $w[] = 't.node_id IN (' . ar_in($c['fids'], $p) . ')';
    return $sql . implode(' AND ', $w);
}
/** «Konuları ara»: başlık eşleşmeleri ∪ mesaj (yalnızca ilk mesaj ya da tüm mesajlar) eşleşmeleri; konu başına tek satır. */
function ar_q_thread(array $c, array &$p): string
{
    if ($c['title_only'] || $c['kw']['ft'] === '') return ar_q_title($c, $p);
    $ft = $c['kw']['ft']; $st = ar_states(); $w = [];
    $a = 'SELECT p.thread_id AS tid, t.created_at AS ts, MATCH(p.message) AGAINST (? IN BOOLEAN MODE) AS rel, t.reply_count AS replies FROM posts p JOIN threads t ON t.id=p.thread_id'
       . ($c['first_only'] ? ' AND p.id=t.first_post_id' : '') . ' WHERE MATCH(p.message) AGAINST (? IN BOOLEAN MODE)';
    $pa = [$ft, $ft];
    $w[] = 'p.state IN (' . ar_in($st, $pa) . ')';
    $w[] = 't.state IN (' . ar_in($st, $pa) . ')';
    ar_common_where($c, 't.created_at', 't.user_id', $w, $pa);
    if ($c['fids']) $w[] = 't.node_id IN (' . ar_in($c['fids'], $pa) . ')';
    $a .= ' AND ' . implode(' AND ', $w) . ' ORDER BY rel DESC LIMIT 3000';
    $pb = []; $b = ar_q_title($c, $pb, true);
    foreach ($pa as $x) $p[] = $x;
    foreach ($pb as $x) $p[] = $x;
    return "SELECT 't' AS k, x.tid AS id, MAX(x.ts) AS ts, MAX(x.rel) AS rel, MAX(x.replies) AS replies FROM (($a) UNION ALL ($b)) x GROUP BY x.tid";
}
/** Profil mesajları (LIKE). Sahibinin «profil görünürlüğü» tercihine uyar; yalnızca geçerli üyelerin profilleri. */
function ar_q_profile(array $c, array &$p): string
{
    $w = ["o.state='valid'"];
    foreach ($c['kw']['like'] as $l) { $w[] = 'pp.message LIKE ?'; $p[] = '%' . ar_like_escape($l) . '%'; }
    ar_common_where($c, 'pp.created_at', 'pp.user_id', $w, $p);
    if ($f = ar_priv_sql('pp.profile_user_id', 'priv_view_profile', $p)) $w[] = $f;
    return "SELECT 'w' AS k, pp.id AS id, pp.created_at AS ts, 0.5 AS rel, 0 AS replies FROM profile_posts pp JOIN users o ON o.id=pp.profile_user_id WHERE " . implode(' AND ', $w);
}
/** Aramayı çalıştırır. Döner: rows (en çok AR_MAX_ROWS aday: k,id,ts,rel,replies), capped (sınıra ulaşıldı mı), ms. */
function ar_run(array $c): array
{
    $p = []; $t0 = microtime(true);
    if ($c['t'] === 'profile') $sql = ar_q_profile($c, $p);
    elseif ($c['t'] === 'thread') $sql = ar_q_thread($c, $p);
    elseif ($c['title_only']) $sql = ar_q_title($c, $p);
    else {
        $sql = ar_q_posts($c, $p);
        if (!$c['fids'] && can('view_members')) { $sql = "($sql) UNION ALL (" . ar_q_profile($c, $p) . ')'; }       // «Her şeyi ara» profil mesajlarını da kapsar
    }
    $ord = ['relevance' => 'rel DESC, ts DESC, id DESC', 'date' => 'ts DESC, id DESC', 'replies' => 'replies DESC, ts DESC, id DESC'][$c['o']] ?? 'ts DESC, id DESC';
    $sql = $sql . ' ORDER BY ' . $ord . ' LIMIT ' . AR_MAX_ROWS;
    $sql = preg_replace('~SELECT~', 'SELECT /*+ MAX_EXECUTION_TIME(' . AR_MAX_MS . ') */', $sql, 1);
    try { $rows = all($sql, $p); }
    catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 3024 || stripos($e->getMessage(), 'maximum statement execution time') !== false) throw new ArAramaZamanAsimi('zaman aşımı', 0, $e);    // i18n-ok — iç özel durum iletisi, kullanıcıya gösterilmez
        throw $e;
    }
    return ['rows' => $rows, 'capped' => count($rows) >= AR_MAX_ROWS, 'ms' => (int)round((microtime(true) - $t0) * 1000)];
}

// ================================================================ 6) sonuç satırlarını hazırlama
function ar_prefixes(): array { static $m = null; return $m ??= array_column(all('SELECT * FROM prefixes'), null, 'id'); }
function ar_node_ref(array $r): array
{
    return ['title' => (string)$r['ntitle'], 'url' => url_node(['id' => (int)$r['node_id'], 'slug' => (string)($r['nslug'] ?? ''), 'node_name' => (string)($r['nname'] ?? ''), 'type' => (string)($r['ntype'] ?? 'forum'), 'title' => (string)$r['ntitle']])];
}
/**
 * Bir sayfalık aday satırını görünüm modeline çevirir (kimlik listesiyle tek sorgu / tür). Durumlar yeniden doğrulanır (savunma amaçlı).
 * Döner: [['k','url','title_html','prefix_html','snippet_html','author'=>[id,name,av,url],'label','label_url','ts','replies','node','owner','state','pid','first'], …]
 */
function ar_hydrate(array $rows, array $c): array
{
    $ids = ['p' => [], 't' => [], 'w' => []];
    foreach ($rows as $r) if (isset($ids[$r['k']])) $ids[$r['k']][] = (int)$r['id'];
    $st = ar_states(); $re = ar_hl_regex($c['kw']); $px = ar_prefixes(); $d = ['p' => [], 't' => [], 'w' => []];
    $sel = 'LEFT(%s.message, 30000) AS msg, t.id AS tid, t.title, t.state AS tstate, t.prefix_id, t.reply_count, t.first_post_id, t.node_id, t.sticky, n.title AS ntitle, n.slug AS nslug, n.node_name AS nname, n.type AS ntype';
    if ($ids['p']) {
        $pp = []; $in = ar_in($ids['p'], $pp);
        foreach (all('SELECT p.id, p.user_id, p.username, p.created_at, p.position, p.state, ' . sprintf($sel, 'p') . ', u.avatar_ver FROM posts p JOIN threads t ON t.id=p.thread_id JOIN nodes n ON n.id=t.node_id LEFT JOIN users u ON u.id=p.user_id WHERE p.id IN (' . $in . ')', $pp) as $r) $d['p'][(int)$r['id']] = $r;
    }
    if ($ids['t']) {
        $pp = []; $in = ar_in($ids['t'], $pp);
        foreach (all('SELECT t.id AS id, t.user_id, t.username, t.created_at, 0 AS position, fp.state AS state, ' . sprintf($sel, 'fp') . ', u.avatar_ver FROM threads t JOIN nodes n ON n.id=t.node_id LEFT JOIN posts fp ON fp.id=t.first_post_id LEFT JOIN users u ON u.id=t.user_id WHERE t.id IN (' . $in . ')', $pp) as $r) $d['t'][(int)$r['id']] = $r;
    }
    if ($ids['w']) {
        $pp = []; $in = ar_in($ids['w'], $pp);
        foreach (all('SELECT pp.id, pp.user_id, pp.username, pp.created_at, pp.message AS msg, pp.profile_user_id, o.id AS oid, o.username AS oname, u.avatar_ver FROM profile_posts pp JOIN users o ON o.id=pp.profile_user_id LEFT JOIN users u ON u.id=pp.user_id WHERE pp.id IN (' . $in . ')', $pp) as $r) $d['w'][(int)$r['id']] = $r;
    }
    $out = []; $viewer = me();
    foreach ($rows as $row) {
        $k = $row['k']; $r = $d[$k][(int)$row['id']] ?? null; if (!$r) continue;
        $a = ['id' => (int)$r['user_id'], 'name' => (string)($r['username'] !== '' ? $r['username'] : __('Silinmiş üye')), 'av' => (int)($r['avatar_ver'] ?? 0)];
        $a['url'] = $a['id'] > 0 ? url_user(['username' => (string)$r['username'], 'id' => $a['id']]) : '';
        if ($k === 'w') {
            $owner = ['id' => (int)$r['oid'], 'username' => (string)$r['oname']];
            if (!privacy_allows($viewer, $owner, 'priv_view_profile')) continue;                  // savunma: SQL süzgeci atlansa bile sızmaz
            $out[] = ['k' => 'w', 'url' => url_user($owner) . '#profil-mesaji-' . (int)$r['id'], 'title_html' => e(__('Profil mesajı: {ad}', ['ad' => $r['oname']])), 'prefix_html' => '', 'snippet_html' => ar_snippet_html((string)$r['msg'], $re),
                'author' => $a, 'label' => __('Profil mesajı'), 'label_url' => url_user($owner) . '#profil-mesaji-' . (int)$r['id'], 'ts' => (int)$r['created_at'], 'replies' => null, 'node' => null,
                'owner' => ['name' => (string)$r['oname'], 'url' => url_user($owner)], 'state' => 'visible', 'pid' => 0, 'first' => false];
            continue;
        }
        if (!in_array((string)$r['tstate'], $st, true) || ($k === 'p' && !in_array((string)$r['state'], $st, true))) continue;       // savunma (konu satırında yalnızca konu durumu sayılır)
        $first = $k === 't' || (int)$r['first_post_id'] === (int)$r['id'];
        $thread = ['id' => (int)$r['tid'], 'title' => (string)$r['title']];
        $tUrl = url_thread($thread); $url = $first ? $tUrl : url_post((int)$r['id']);
        $state = (string)$r['tstate'] !== 'visible' ? (string)$r['tstate'] : ($k === 'p' ? (string)$r['state'] : 'visible');
        $out[] = ['k' => $k, 'url' => $url, 'title_html' => ar_hl_html((string)$r['title'], $re), 'prefix_html' => ui_prefix($r['prefix_id'] && isset($px[$r['prefix_id']]) ? $px[$r['prefix_id']] : null),
            'snippet_html' => ar_snippet_html((string)($r['msg'] ?? ''), $re), 'author' => $a, 'label' => $first ? __('Konu') : ($state === 'visible' ? __('Posta #{n}', ['n' => (int)$r['position'] + 1]) : __('Posta')), 'label_url' => $url,       // sırası yalnızca yayındaki mesajlarda anlamlı
            'ts' => (int)$r['created_at'], 'replies' => $first ? (int)$r['reply_count'] : null, 'node' => ar_node_ref($r), 'owner' => null, 'state' => $state, 'pid' => $first ? 0 : (int)$r['id'], 'first' => $first];
    }
    return $out;
}
