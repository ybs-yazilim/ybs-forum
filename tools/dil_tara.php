<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// i18n-skip-file
/**
 * Çeviri ayıklama / kapsama / denetim aracı (kitaplık: app/lib/i18n_tools.php). Yalnızca okur; yazdığı tek dosya --cikti ile istenen şablondur.
 *
 *   php tools/dil_tara.php                           özet: kaynak metin sayısı, ayıklama hataları, dil başına kapsama
 *   php tools/dil_tara.php --kapsama[=kod]           dil başına kapsama; kod verilirse alan ve dosya bazında döküm (--ilk=N: en çok N dosya, varsayılan 25)
 *   php tools/dil_tara.php --eksik=kod               çevirisi olmayan metinler (--dosya=yol ile süz, --limit=N, varsayılan 200)
 *   php tools/dil_tara.php --yetim[=kod]             kaynak kodda karşılığı olmayan sözlük girdileri (kod yoksa tüm diller)
 *   php tools/dil_tara.php --anahtarlar              ayıklanan tüm metinler (yer bilgisiyle)
 *   php tools/dil_tara.php --hatalar                 ayıklama hataları (enterpolasyon, birleştirme), dinamik çağrılar, PHP içinde YBS.t
 *   php tools/dil_tara.php --sarilmamis [yol…]       çeviri işlevi DIŞINDA kalan Türkçe metinler; yol = dosya, klasör ya da kalıp (kök göreli; boş = tüm kaynaklar)
 *                                                    --ilk=N dosya başına örnek sayısı (varsayılan 5), --hepsi tüm örnekler, --arac tools/ klasörünü de tara
 *   php tools/dil_tara.php --dogrula[=kod]           yer tutucu / çoğul biçim / HTML / boş çeviri denetimi + ÇAKIŞAN çeviriler (kod yoksa tüm diller)
 *   php tools/dil_tara.php --cakisan[=kod]           ÇAKIŞAN anahtarlar: aynı Türkçe metin birden çok sözlük dosyasında (lang/<kod>.json, lang/<kod>/*.json, plugins/<ad>/lang/<kod>.json) FARKLI çevrilmiş;
 *                                                    derlemede SONRAKİ dosya kazanır (sıra: lang/<kod>.json → lang/<kod>/*.json alfabetik → plugins alfabetik → storage paketi → düzeltmeler). Aynı çeviriyle tekrar yalnız bilgidir. Çıkış kodu 1.
 *   php tools/dil_tara.php --paket=dosya.json        bir dil paketini yüklemeden denetle (üst bilgi, yer tutucular, çoğul, kapsama)
 *   php tools/dil_tara.php --export=kod              çevirmen şablonu JSON (--cikti=dosya; yoksa ekrana), --referanssiz İngilizce başvuruyu eklemez
 *   --json                                           makine çıktısı (her komut için)       --onbellek   ayıklama önbelleğini kullan/yaz
 * Satır sonuna «// i18n-ok» yazılırsa o satır «sarılmamış» taramasında yok sayılır; dosya başına «i18n-skip-file» yazılırsa dosya taranmaz.
 * Çıkış kodu: 0 = sorun yok · 1 = ayıklama hatası / doğrulama hatası / çakışan çeviri var · 2 = kullanım hatası.
 */
$root = dirname(__DIR__); chdir($root);
if (is_file($root . '/config.php')) require $root . '/app/lib/core.php'; else require $root . '/app/lib/i18n.php';        // kurulumdan önce de çalışır (i18n çekirdeksiz kipte)
require $root . '/app/lib/i18n_tools.php';

$opt = []; $pos = [];
foreach (array_slice($argv, 1) as $a) { if (preg_match('~^--([a-z0-9-]+)(?:=(.*))?$~s', $a, $m)) $opt[$m[1]] = $m[2] ?? '1'; else $pos[] = $a; }
$json = isset($opt['json']); $cache = isset($opt['onbellek']);
$nf = fn(int $n): string => number_format($n, 0, ',', '.');
$pf = fn(float $p): string => '%' . number_format($p, 1, ',', '.');
function jout($v): void { echo json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n"; }
function usage(): void { $f = file_get_contents(__FILE__); preg_match('~/\*\*(.*?)\*/~s', (string)$f, $m); foreach (explode("\n", (string)($m[1] ?? '')) as $l) echo preg_replace('~^ \* ?~', '', $l) . "\n"; }
$areaLabel = fn(string $a): string => ['views' => 'Görünümler (app/views)', 'routes' => 'Rotalar (app/routes_*)', 'lib' => 'Kitaplık (app/lib)', 'js' => 'JavaScript (public/assets)', 'install' => 'Kurulum', 'db' => 'Tohum (db)', 'arama' => 'Arama (app/arama)', 'public' => 'public'][$a] ?? (str_starts_with($a, 'plugin:') ? 'Eklenti ' . substr($a, 7) : $a);
$langs = fn(): array => array_keys(lang_available());
/** Çakışan çeviriler: [kod => i18nt_conflicts()] — yalnız çakışması ya da tekrarı olan diller. */
function conflicts_of(array $codes): array { $o = []; foreach ($codes as $c) { if ($c === LANG_BASE || !isset(lang_available()[$c])) continue; $r = i18nt_conflicts($c); if ($r['conflicts'] || $r['same']) $o[$c] = $r; } return $o; }
/** Geçersiz JSON sözlük dosyaları: [kod => [dosya => hata]] — yalnız sorun olanlar. */
function badjson_of(array $codes): array { $o = []; foreach ($codes as $c) { if ($c === LANG_BASE || !isset(lang_available()[$c])) continue; $b = i18nt_bad_json($c); if ($b) $o[$c] = $b; } return $o; }
function badjson_count(array $all): int { $n = 0; foreach ($all as $b) $n += count($b); return $n; }
function badjson_print(array $all): void { foreach ($all as $c => $b) foreach ($b as $f => $m) echo "  [$c] $f → GEÇERSİZ JSON: $m  (dosyadaki TÜM çeviriler sessizce yok sayılıyor!)\n"; }
function conflicts_count(array $all): int { $n = 0; foreach ($all as $r) $n += count($r['conflicts']); return $n; }
function conflicts_print(array $all): void
{
    foreach ($all as $c => $r) {
        echo "  $c: " . count($r['conflicts']) . ' çakışan anahtar (FARKLI çeviri), ' . $r['same'] . " anahtar aynı çeviriyle tekrar (bilgi) — kaynak sözlük dosyası: {$r['files']}\n";
        foreach ($r['conflicts'] as $k => $by) {
            echo '    «' . mb_substr(str_replace("\n", '\n', (string)$k), 0, 80) . "»\n"; $last = array_key_last($by);
            foreach ($by as $f => $v) printf("      %-40s → %s%s\n", $f, mb_substr(str_replace("\n", '\n', $v), 0, 70), $f === $last ? '   ← KAZANAN (sonraki dosya)' : '');
        }
    }
}

if (isset($opt['yardim']) || isset($opt['help']) || isset($opt['h'])) { usage(); exit(0); }
$known = ['json', 'onbellek', 'cakisan', 'kapsama', 'eksik', 'yetim', 'anahtarlar', 'hatalar', 'sarilmamis', 'dogrula', 'paket', 'export', 'cikti', 'referanssiz', 'ilk', 'limit', 'dosya', 'hepsi', 'arac', 'ozet', 'yardim', 'help', 'h'];
foreach (array_keys($opt) as $k) if (!in_array($k, $known, true)) { fwrite(STDERR, "Bilinmeyen seçenek: --$k  (yardım: --yardim)\n"); exit(2); }

// ---------------------------------------------------------------- --sarilmamis (anahtar ayıklamaya gerek yok)
if (isset($opt['sarilmamis'])) {
    $paths = $pos; if (($opt['sarilmamis'] ?? '1') !== '1') array_unshift($paths, (string)$opt['sarilmamis']);     // --sarilmamis=app/views da kabul
    $r = i18nt_unwrapped($paths, isset($opt['arac']));
    $first = isset($opt['hepsi']) ? PHP_INT_MAX : max(1, (int)($opt['ilk'] ?? 5));
    if ($json) {
        $o = ['ozet' => ['taranan' => $r['scanned'], 'dosya' => count($r['files']), 'adet' => $r['total']], 'dosyalar' => []];
        foreach ($r['files'] as $f => $items) $o['dosyalar'][] = ['dosya' => $f, 'adet' => count($items), 'ornekler' => array_map(fn($x) => ['satir' => $x['line'], 'tur' => $x['kind'], 'neden' => $x['reason'], 'baglam' => $x['ctx'], 'metin' => $x['text']], array_slice($items, 0, $first === PHP_INT_MAX ? null : $first))];
        jout($o); exit(0);
    }
    echo "Sarılmamış Türkçe metin adayları: " . $nf($r['total']) . " (" . count($r['files']) . " dosyada; taranan " . $r['scanned'] . ")\n";
    echo "(sezgisel: Türkçe harf ya da yaygın Türkçe sözcük içerip __() / __e() / __h() / __n() / N_() DIŞINDA kalan metinler; yoksaymak için satır sonuna // i18n-ok)\n\n";
    foreach ($r['files'] as $f => $items) {
        echo str_pad((string)count($items), 5, ' ', STR_PAD_LEFT) . "  $f\n";
        foreach (array_slice($items, 0, $first === PHP_INT_MAX ? null : $first) as $x) printf("         %5d  %-9s %-6s %s%s\n", $x['line'], $x['kind'], $x['reason'], $x['ctx'] !== '' ? '[' . $x['ctx'] . '] ' : '', $x['text']);
        if (count($items) > $first) echo '         … ve ' . (count($items) - $first) . " tane daha (--hepsi)\n";
    }
    exit(0);
}

// ---------------------------------------------------------------- --paket (yüklemeden denetim)
if (isset($opt['paket'])) {
    $f = (string)$opt['paket'];
    if (!is_file($f)) { fwrite(STDERR, "Dosya yok: $f\n"); exit(2); }
    $raw = (string)file_get_contents($f, false, null, 0, LANG_PACK_MAX_BYTES + 1);
    $p = lang_pack_validate($raw);
    if (!$p['ok']) { if ($json) jout(['ok' => false, 'hata' => $p['error']]); else echo "REDDEDİLİR: " . $p['error'] . "\n"; exit(1); }
    $ex = i18nt_keys($cache); $chk = i18nt_check_dict($p['strings'], $p['meta'], $ex, 1000);
    $hit = count(array_intersect_key($p['strings'], $ex['keys'])); $tot = count($ex['keys']);
    $o = ['ok' => true, 'dil' => $p['meta']['code'], 'ad' => $p['meta']['native'], 'metin' => $p['count'], 'atlanan' => $p['skipped'], 'bos' => $p['empty'] ?? 0, 'kapsama' => ['toplam' => $tot, 'cevrilmis' => $hit, 'eksik' => $tot - $hit, 'yuzde' => $tot ? round(100 * $hit / $tot, 1) : 100.0, 'yetim' => count($p['strings']) - $hit],
        'hata' => $chk['errors'], 'uyari' => $chk['warnings'], 'koda_gore' => $chk['by_code'], 'ornekler' => $chk['items']];
    if ($json) { jout($o); exit($chk['errors'] ? 1 : 0); }
    echo "Paket geçerli: {$p['meta']['native']} ({$p['meta']['code']}) · " . $nf($p['count']) . " metin" . ($p['skipped'] ? ", {$p['skipped']} geçersiz girdi atlandı" : '') . (($p['empty'] ?? 0) ? ', ' . $nf((int)$p['empty']) . ' boş değer yok sayıldı' : '') . "\n";
    echo "Kapsama: " . $pf((float)$o['kapsama']['yuzde']) . " — " . $nf($hit) . '/' . $nf($tot) . " metin çevrilmiş, " . $nf($tot - $hit) . " eksik, " . $nf($o['kapsama']['yetim']) . " yetim\n";
    echo "Denetim: {$chk['errors']} hata, {$chk['warnings']} uyarı" . ($chk['by_code'] ? ' (' . implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($chk['by_code']), $chk['by_code'])) . ')' : '') . "\n";
    foreach (array_slice($chk['items'], 0, 25) as $x) echo '  [' . $x['sev'] . '/' . $x['kod'] . '] ' . mb_substr(str_replace("\n", ' ', $x['key']), 0, 70) . ($x['ayrinti'] !== '' ? '  → ' . $x['ayrinti'] : '') . "\n";
    exit($chk['errors'] ? 1 : 0);
}

// ---------------------------------------------------------------- anahtar ayıklama gerektiren komutlar
$t0 = microtime(true); $ex = i18nt_keys($cache);
$nIssue = count($ex['issues']); $keys = $ex['keys'];

if (isset($opt['export'])) {
    $code = strtolower((string)$opt['export']);
    if (!lang_code_ok($code)) { fwrite(STDERR, "Dil kodu geçersiz: $code (örn. de, fr, pt-br)\n"); exit(2); }
    $t = json_encode(i18nt_export($code, !isset($opt['referanssiz'])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    if (isset($opt['cikti'])) { if (file_put_contents((string)$opt['cikti'], $t) === false) { fwrite(STDERR, "Yazılamadı: {$opt['cikti']}\n"); exit(1); } echo "Şablon yazıldı: {$opt['cikti']} (" . $nf(count($keys)) . " metin)\n"; }
    else echo $t;
    exit(0);
}
if (isset($opt['anahtarlar'])) {
    if ($json) { jout($keys); exit(0); }
    foreach ($keys as $k => $i) echo $i['first'] . '  [' . $i['kinds'] . ']  ' . str_replace("\n", '\n', $k) . ($i['one'] !== null ? '   (tekil: ' . $i['one'] . ')' : '') . "\n";
    exit(0);
}
if (isset($opt['cakisan'])) {
    $codes = ($opt['cakisan'] ?? '1') === '1' ? array_values(array_filter($langs(), fn($c) => $c !== LANG_BASE)) : [strtolower((string)$opt['cakisan'])];
    foreach ($codes as $c) if (!isset(lang_available()[$c])) { fwrite(STDERR, "Bilinmeyen dil: $c\n"); exit(2); }
    $all = conflicts_of($codes); $n = conflicts_count($all);
    if ($json) { jout($all); exit($n ? 1 : 0); }
    echo $n ? "ÇAKIŞAN ÇEVİRİLER: $n anahtar (aynı Türkçe metin farklı dosyalarda FARKLI çevrilmiş; sonraki dosya kazanır)\n" : "Çakışan çeviri yok.\n"; conflicts_print($all);
    if ($n) echo "\nÇözüm: ortak kısa sözcük iki bağlamda farklı anlama geliyorsa (örn. «İptal» = Cancel / Revoked) Türkçe metni bağlama göre AYIRIN («İptal et» / «Yetkiyi iptal et»); aynı anlamdaysa çeviriyi tek dosyada tutun.\n";
    exit($n ? 1 : 0);
}
if (isset($opt['hatalar'])) {
    $cf = conflicts_of(array_values(array_filter($langs(), fn($c) => $c !== LANG_BASE))); $nCf = conflicts_count($cf); $bj = badjson_of($langs()); $nBj = badjson_count($bj);
    if ($json) { jout(['hatalar' => $ex['issues'], 'dinamik' => $ex['dynamic'], 'php_icinde_js' => $ex['js_in_php'], 'cakisan' => $cf, 'gecersiz_json' => $bj]); exit($nIssue || $nCf || $nBj ? 1 : 0); }
    $tur = ['interp' => 'enterpolasyon ("$x" yasak → {x} yer tutucusu)', 'concat' => 'birleştirme (tek bir düz metin olmalı)', 'bos' => 'boş metin', 'eksik_arguman' => 'eksik argüman'];
    echo "Ayıklama hataları: $nIssue\n"; foreach ($ex['issues'] as $x) echo "  {$x['file']}:{$x['line']}  {$x['fn']}(…)  " . ($tur[$x['kind']] ?? $x['kind']) . "   → {$x['code']}\n";
    echo "\nDinamik çağrılar (metin değişkenden gelir; N_() ile işaretli etiketler için meşru): " . count($ex['dynamic']) . "\n"; foreach ($ex['dynamic'] as $x) echo "  {$x['file']}:{$x['line']}  {$x['fn']}({$x['code']})\n";
    echo "\nPHP dosyalarında YBS.t( (JS sözlüğüne GİRMEZ; metni .js dosyasına taşıyın ya da json_encode(__('…')) ile verin): " . count($ex['js_in_php']) . "\n"; foreach ($ex['js_in_php'] as $x) echo "  {$x['file']}:{$x['line']}\n";
    echo "\nÇakışan çeviriler (aynı Türkçe metin farklı sözlük dosyalarında FARKLI çevrilmiş; sonraki dosya kazanır): $nCf\n"; conflicts_print($cf);
    echo "\nGeçersiz JSON sözlük dosyaları: $nBj\n"; badjson_print($bj);
    exit($nIssue || $nCf || $nBj ? 1 : 0);
}
if (isset($opt['eksik'])) {
    $code = strtolower((string)$opt['eksik']); if (!lang_code_ok($code) || !isset(lang_available()[$code])) { fwrite(STDERR, "Bilinmeyen dil: $code (mevcut: " . implode(', ', $langs()) . ")\n"); exit(2); }
    $lim = max(1, (int)($opt['limit'] ?? 200)); $miss = i18nt_missing($code, $ex, 0, isset($opt['dosya']) ? (string)$opt['dosya'] : null);
    if ($json) { jout(['dil' => $code, 'eksik' => count($miss), 'metinler' => array_map(fn($k, $i) => ['metin' => $k, 'ilk' => $i['first'], 'cogul' => $i['one']], array_keys(array_slice($miss, 0, $lim, true)), array_slice($miss, 0, $lim, true))]); exit(0); }
    echo "$code: " . $nf(count($miss)) . " eksik metin" . (count($miss) > $lim ? " (ilk $lim gösteriliyor; --limit=N)" : '') . "\n";
    foreach (array_slice($miss, 0, $lim, true) as $k => $i) echo '  ' . $i['first'] . '  ' . str_replace("\n", '\n', $k) . "\n";
    exit(0);
}
if (isset($opt['yetim'])) {
    $codes = ($opt['yetim'] ?? '1') === '1' ? array_values(array_filter($langs(), fn($c) => $c !== LANG_BASE)) : [strtolower((string)$opt['yetim'])];
    $all = []; foreach ($codes as $c) if (isset(lang_available()[$c])) $all[$c] = i18nt_orphans($c, $ex);
    if ($json) { jout($all); exit(0); }
    foreach ($all as $c => $o) { echo "$c: " . $nf(count($o)) . " yetim girdi\n"; foreach ($o as $k => $f) echo "  [$f]  " . mb_substr(str_replace("\n", '\n', $k), 0, 100) . "\n"; }
    exit(0);
}
if (isset($opt['dogrula'])) {
    $codes = ($opt['dogrula'] ?? '1') === '1' ? array_values(array_filter($langs(), fn($c) => $c !== LANG_BASE)) : [strtolower((string)$opt['dogrula'])];
    $res = []; $bad = 0; $bj = badjson_of($codes); $bad += badjson_count($bj);
    foreach ($codes as $c) {
        if (!isset(lang_available()[$c])) { fwrite(STDERR, "Bilinmeyen dil: $c\n"); exit(2); }
        $d = i18nt_dictionary($c)['strings']; $r = i18nt_check_dict($d, lang_available()[$c], $ex, 500); $r['cakisan'] = conflicts_of([$c])[$c] ?? ['conflicts' => [], 'same' => 0, 'files' => 0]; $res[$c] = $r; $bad += $r['errors'] + count($r['cakisan']['conflicts']);
    }
    if ($json) { jout(['gecersiz_json' => $bj] + $res); exit($bad ? 1 : 0); }
    if ($bj) { echo "GEÇERSİZ JSON sözlük dosyaları:\n"; badjson_print($bj); }
    foreach ($res as $c => $r) {
        echo "$c: " . $nf($r['checked']) . " girdi denetlendi — {$r['errors']} hata, {$r['warnings']} uyarı" . ($r['by_code'] ? ' (' . implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($r['by_code']), $r['by_code'])) . ')' : '') . "\n";
        foreach (array_slice($r['items'], 0, 40) as $x) echo '  [' . $x['sev'] . '/' . $x['kod'] . '] ' . mb_substr(str_replace("\n", ' ', $x['key']), 0, 70) . ($x['ayrinti'] !== '' ? '  → ' . $x['ayrinti'] : '') . "\n";
        echo "  çakışan anahtar: " . count($r['cakisan']['conflicts']) . ' · aynı çeviriyle tekrar (bilgi): ' . $r['cakisan']['same'] . "\n"; if ($r['cakisan']['conflicts']) conflicts_print([$c => $r['cakisan']]);
    }
    exit($bad ? 1 : 0);
}

// ---------------------------------------------------------------- --kapsama / özet
$only = isset($opt['kapsama']) && ($opt['kapsama'] ?? '1') !== '1' ? strtolower((string)$opt['kapsama']) : null;
$cfAll = conflicts_of($only !== null ? [$only] : $langs()); $nCf = conflicts_count($cfAll); $bjAll = badjson_of($only !== null ? [$only] : $langs()); $nBj = badjson_count($bjAll);
$cov = []; foreach ($only !== null ? [$only] : $langs() as $c) { if (!isset(lang_available()[$c])) { fwrite(STDERR, "Bilinmeyen dil: $c\n"); exit(2); } $cov[$c] = i18nt_coverage($c, $ex); }
$nPlural = count(array_filter($keys, fn($i) => $i['one'] !== null || str_contains($i['kinds'], 'n'))); $nJs = count(array_filter($keys, fn($i) => str_contains($i['kinds'], 'js')));
if ($json) { jout(['kaynak_metin' => count($keys), 'cogul' => $nPlural, 'js' => $nJs, 'hata' => $nIssue, 'dinamik' => count($ex['dynamic']), 'php_icinde_js' => count($ex['js_in_php']), 'cakisan' => $nCf, 'gecersiz_json' => $bjAll, 'taranan_dosya' => $ex['files'], 'diller' => $cov]); exit($nIssue || $nCf || $nBj ? 1 : 0); }
echo "YBS Forum — çeviri özeti (" . $ex['files'] . " dosya tarandı, " . number_format(microtime(true) - $t0, 1, ',', '.') . " sn)\n";
echo "  Kaynak metin: " . $nf(count($keys)) . " (çoğul: $nPlural · JavaScript: $nJs)\n";
echo "  Ayıklama hataları: $nIssue" . ($nIssue ? '  → php tools/dil_tara.php --hatalar' : '') . " · dinamik çağrı: " . count($ex['dynamic']) . " · PHP içinde YBS.t: " . count($ex['js_in_php']) . "\n";
echo "  Çakışan çeviri (aynı metin farklı dosyalarda FARKLI çevrilmiş): $nCf" . ($nCf ? '  → php tools/dil_tara.php --cakisan' : '') . " · geçersiz JSON sözlük dosyası: $nBj\n\n";
printf("  %-8s %10s %8s %7s %9s  %s\n", 'Dil', 'Çevrilmiş', 'Eksik', 'Yetim', 'Kapsama', 'Düzeltme');
foreach ($cov as $c => $r) printf("  %-8s %10s %8s %7s %9s  %s%s\n", $c, $nf($r['translated']), $nf($r['missing']), $nf($r['orphans']), $pf((float)$r['percent']), $r['overrides'] ? $r['overrides'] . ' satır' : '-', $c === LANG_BASE ? '  (kaynak dil)' : (lang_available()[$c]['builtin'] ? '  (yerleşik)' : '  (paket)'));
if ($only !== null && $only !== LANG_BASE) {
    $r = $cov[$only]; echo "\n  Alan bazında ($only):\n";
    foreach ($r['by_area'] as $a => $v) printf("    %-28s %6s metin · %6s eksik · %s\n", $areaLabel($a), $nf($v['total']), $nf($v['missing']), $pf($v['total'] ? round(100 * $v['translated'] / $v['total'], 1) : 100.0));
    $lim = max(1, (int)($opt['ilk'] ?? 25)); echo "\n  Dosya bazında (en çok eksik olan $lim):\n"; $i = 0;
    foreach ($r['by_file'] as $f => $v) { if ($v['missing'] === 0) continue; printf("    %-52s %5s eksik / %5s\n", $f, $nf($v['missing']), $nf($v['total'])); if (++$i >= $lim) break; }
    echo "\n  Sözlük dosyaları:\n"; foreach ($r['files'] as $f => $v) printf("    %-44s %6s girdi\n", $f, $nf($v['count']));
}
if ($nCf) { echo "\nÇAKIŞAN ÇEVİRİLER:\n"; conflicts_print($cfAll); }
if ($nBj) { echo "\nGEÇERSİZ JSON SÖZLÜK DOSYALARI:\n"; badjson_print($bjAll); }
exit($nIssue || $nCf || $nBj ? 1 : 0);
