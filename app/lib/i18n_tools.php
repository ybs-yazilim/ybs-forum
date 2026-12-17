<?php
declare(strict_types=1);
// i18n-skip-file  (bu dosya Türkçe sözcük listesi içerir; «sarılmamış metin» taramasına girmez)
/**
 * ÇOK DİLLİ ARAYÜZ — ayıklama, kapsama ve denetim kitaplığı (çekirdek: app/lib/i18n.php).
 * Kullananlar: tools/dil_tara.php (komut satırı) ve Yönetim → Görünüm → Diller sayfası (app/routes_adm_diller.php).
 *
 *  1) ANAHTAR AYIKLAMA   i18nt_keys()          PHP: token_get_all ile __() __e() __h() __n() N_() çağrılarının DÜZ METİN argümanları; JS: YBS.t('…').
 *                                              Enterpolasyonlu / birleştirmeli argüman HATA'dır (i18nt_keys()['issues']); __($degisken) «dinamik» sayılır (N_ ile işaretli etiketler için meşru).
 *  2) KAPSAMA            i18nt_coverage($kod)  çevrilmiş / eksik / yetim sayıları + yüzde, dosya ve alan bazında döküm.
 *  3) SARILMAMIŞ METİN   i18nt_unwrapped()     çeviri işlevi içinde OLMAYAN Türkçe metinler (sezgisel: Türkçe harf ya da yaygın Türkçe sözcük). Satır sonu «// i18n-ok» ya da dosya başı «i18n-skip-file» yok sayar.
 *  4) DOĞRULAMA          i18nt_check_dict()    yer tutucu kümesi, çoğul biçim sayısı, HTML etiketi, boş çeviri, sınırlar.
 *  5) ŞABLON             i18nt_export($kod)    çevirmenler için JSON şablon (meta + TÜM kaynak metinler; mevcut çeviriler dolu, eksikler boş; yetimler ve İngilizce başvuru ayrı bölümde).
 * Kitaplık kullanıcıya görünen metin ÜRETMEZ (makine kodları döndürür); iletiyi çizen taraf (CLI / yönetim sayfası) biçimler.
 */
require_once __DIR__ . '/i18n.php';

const I18NT_VERSION = 2;                                                   // anahtar önbelleğinin sürümü (ayıklayıcı değişince artır)
const I18NT_CALLS = ['__' => 1, '__e' => 1, '__h' => 1, '__n' => 2, 'N_' => 1];   // işlev => düz metin argümanı sayısı
const I18NT_MAX_KEY = 2000;                                                // paket doğrulamasıyla aynı sınırlar
const I18NT_MAX_VAL = 4000;

// ================================================================ 1) kaynak dosyalar
function i18nt_root(): string { return dirname(__DIR__, 2); }
function i18nt_rel(string $p): string { $r = i18nt_root() . '/'; return str_starts_with($p, $r) ? substr($p, strlen($r)) : $p; }
/** Bir klasörün altındaki $ext uzantılı dosyalar (simge bağlantılarını izlemez), sıralı. */
function i18nt_walk(string $dir, string $ext, array $skipDirs = []): array
{
    if (!is_dir($dir)) return [];
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        fn(SplFileInfo $f) => !$f->isDir() || (!$f->isLink() && !in_array($f->getFilename(), $skipDirs, true))));
    foreach ($it as $f) if ($f->isFile() && !$f->isLink() && strtolower($f->getExtension()) === $ext) $out[] = $f->getPathname();
    sort($out);
    return $out;
}
/** Taranan kaynak dosyalar: ['php' => [mutlak yol…], 'js' => […]]. Geçici sınama dosyaları (public/_*) ve tools/ (isteğe bağlı) hariç tutulur. */
function i18nt_source_files(bool $tools = false): array
{
    $r = i18nt_root(); $php = []; $js = [];
    foreach (['app', 'plugins'] as $d) foreach (i18nt_walk("$r/$d", 'php', ['lang', 'node_modules', 'vendor']) as $f) $php[] = $f;
    foreach (['db', 'public', 'public/kur'] as $d) foreach (glob("$r/$d/*.php") ?: [] as $f) if (!str_starts_with(basename($f), '_') || $d === 'db') $php[] = $f;
    if ($tools) foreach (glob("$r/tools/*.php") ?: [] as $f) $php[] = $f;
    elseif (is_file("$r/tools/kur_cli.php")) $php[] = "$r/tools/kur_cli.php";                  // kurulum komut satırı ürünle birlikte gider (iletileri çevrilebilir); diğer tools/ betikleri geliştirici aracıdır
    foreach (array_merge(glob("$r/public/assets/*.js") ?: [], glob("$r/plugins/*/*.js") ?: [], glob("$r/plugins/*/assets/*.js") ?: []) as $f)       // lang_js_files() ile aynı kural
        if (basename($f) !== 'i18n.js' && !str_starts_with(basename($f), '_')) $js[] = $f;
    $php = array_values(array_unique($php)); sort($php); $js = array_values(array_unique($js)); sort($js);
    return ['php' => $php, 'js' => $js];
}
/** Komut satırındaki yol/klasör/kalıp listesini (kök göreli) dosyalara çevirir; boşsa tüm kaynaklar. */
function i18nt_resolve_paths(array $paths, bool $tools = false): array
{
    $all = i18nt_source_files($tools);
    if (!$paths) return $all;
    $r = i18nt_root(); $want = [];
    foreach ($paths as $p) {
        $p = ltrim(str_replace('\\', '/', $p), '/'); if ($p === '' || str_contains($p, '..')) continue;
        $want[] = rtrim($p, '/');
    }
    $keep = fn(array $files) => array_values(array_filter($files, function ($f) use ($want, $r) {
        $rel = substr($f, strlen($r) + 1);
        foreach ($want as $w) if ($rel === $w || str_starts_with($rel, $w . '/') || (str_contains($w, '*') && fnmatch($w, $rel))) return true;
        return false;
    }));
    return ['php' => $keep($all['php']), 'js' => $keep($all['js'])];
}
function i18nt_area(string $rel): string
{
    if (str_starts_with($rel, 'app/views/')) return 'views';
    if (preg_match('~^plugins/([^/]+)/~', $rel, $m)) return 'plugin:' . $m[1];
    if (str_ends_with($rel, '.js')) return 'js';
    if (str_starts_with($rel, 'app/routes_')) return 'routes';
    if (str_starts_with($rel, 'app/lib/')) return 'lib';
    if (str_starts_with($rel, 'app/arama/')) return 'arama';
    if (preg_match('~^app/([a-z_]+)/~', $rel, $m)) return $m[1];                    // app/api, app/controllers …
    if (str_starts_with($rel, 'app/install/') || str_starts_with($rel, 'public/kur/')) return 'install';
    if (str_starts_with($rel, 'db/')) return 'db';
    if (str_starts_with($rel, 'public/')) return 'public';
    return dirname($rel) === '.' ? 'root' : explode('/', $rel)[0];
}

// ================================================================ 2) PHP ayıklama
/** token_get_all → [tür(int|karakter), metin, satır] (tek karakterli belirteçlere de satır numarası eklenir). */
function i18nt_tokens(string $src): array
{
    $out = []; $line = 1;
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) { $out[] = $t; $line = $t[2] + (strpos($t[1], "\n") === false ? 0 : substr_count($t[1], "\n")); }
        else { $out[] = [$t, $t, $line]; }
    }
    return $out;
}
function i18nt_skip_tok(array $t): bool { return $t[0] === T_WHITESPACE || $t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT; }
function i18nt_next(array $toks, int $i): int { for ($n = count($toks), $j = $i + 1; $j < $n; $j++) if (!i18nt_skip_tok($toks[$j])) return $j; return -1; }
function i18nt_prev(array $toks, int $i): int { for ($j = $i - 1; $j >= 0; $j--) if (!i18nt_skip_tok($toks[$j])) return $j; return -1; }
/** PHP çift tırnak kaçışlarını çözer. */
function i18nt_unescape_dq(string $b): string
{
    return (string)preg_replace_callback('~\\\\(?:([nrtvef\\\\$"])|([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|u\{([0-9A-Fa-f]+)\})~', function (array $m): string {
        if (($m[1] ?? '') !== '') return ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f", '\\' => '\\', '$' => '$', '"' => '"'][$m[1]];
        if (($m[2] ?? '') !== '') return chr(octdec($m[2]) & 255);
        if (($m[3] ?? '') !== '') return chr((int)hexdec($m[3]));
        return (string)mb_chr((int)hexdec($m[4] ?? '0'), 'UTF-8');
    }, $b);
}
function i18nt_decode_const(string $s): string
{
    $q = $s[0]; $b = substr($s, 1, -1);
    return $q === "'" ? strtr($b, ["\\\\" => "\\", "\\'" => "'"]) : i18nt_unescape_dq($b);
}
/** Çağrının ilk $max argümanı: her biri anlamlı belirteç dizinleri listesi. */
function i18nt_args(array $toks, int $open, int $max): array
{
    $n = count($toks); $depth = 0; $args = [[]]; $cur = 0;
    for ($j = $open + 1; $j < $n; $j++) {
        $t = $toks[$j]; $s = $t[1]; $ty = $t[0];
        if (i18nt_skip_tok($t)) continue;
        if ($ty === T_CURLY_OPEN || $ty === T_DOLLAR_OPEN_CURLY_BRACES || $s === '(' || $s === '[' || $s === '{') $depth++;
        elseif ($s === ')' || $s === ']' || $s === '}') { if ($depth === 0) { if ($s === ')') break; } else $depth--; }
        elseif ($s === ',' && $depth === 0) { $cur++; if ($cur >= $max) break; $args[$cur] = []; continue; }
        $args[$cur][] = $j;
    }
    if (count($args) > 0 && !end($args)) array_pop($args);          // sondaki virgül
    return $args;
}
function i18nt_snip(array $toks, array $idx, int $max = 90): string
{
    $s = ''; foreach ($idx as $k) { $s .= $toks[$k][1]; if (strlen($s) > $max * 2) break; }
    $s = trim((string)preg_replace('~\s+~', ' ', $s));
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max) . '…' : $s;
}
/** Bir argümanı sınıflar: ['lit', metin] | ['interp'] | ['concat', çözülebilirse metin|null] | ['dynamic'] | ['bos'] */
function i18nt_classify(array $toks, array $idx): array
{
    if (!$idx) return ['bos'];
    $f = $toks[$idx[0]]; $l = $toks[$idx[count($idx) - 1]];
    if (count($idx) === 1 && $f[0] === T_CONSTANT_ENCAPSED_STRING) return ['lit', i18nt_decode_const($f[1])];
    $depth = 0; $dot = false; $parts = [[]];
    foreach ($idx as $k) {
        $t = $toks[$k]; $s = $t[1]; $ty = $t[0];
        if ($ty === T_CURLY_OPEN || $ty === T_DOLLAR_OPEN_CURLY_BRACES || $s === '(' || $s === '[' || $s === '{') $depth++;
        elseif ($s === ')' || $s === ']' || $s === '}') $depth--;
        if ($depth === 0 && $ty === '.') { $dot = true; $parts[] = []; continue; }
        $parts[count($parts) - 1][] = $k;
    }
    if ($dot) {
        $txt = ''; $ok = true;
        foreach ($parts as $p) { if (count($p) === 1 && $toks[$p[0]][0] === T_CONSTANT_ENCAPSED_STRING) $txt .= i18nt_decode_const($toks[$p[0]][1]); else { $ok = false; break; } }
        return ['concat', $ok ? $txt : null];
    }
    if ($f[1] === '"' && $l[1] === '"' && count($idx) >= 2) {                      // "…$x…" (enterpolasyon)
        $vars = false; $txt = '';
        foreach ($idx as $k) { $ty = $toks[$k][0]; if ($ty === T_VARIABLE || $ty === T_CURLY_OPEN || $ty === T_DOLLAR_OPEN_CURLY_BRACES || $ty === T_STRING_VARNAME) $vars = true; if ($ty === T_ENCAPSED_AND_WHITESPACE) $txt .= $toks[$k][1]; }
        return $vars ? ['interp'] : ['lit', i18nt_unescape_dq($txt)];
    }
    if ($f[0] === T_START_HEREDOC && $l[0] === T_END_HEREDOC) {                    // heredoc / nowdoc
        $now = str_contains($f[1], "'"); $vars = false; $txt = '';
        foreach ($idx as $k) { $ty = $toks[$k][0]; if ($ty === T_VARIABLE || $ty === T_CURLY_OPEN || $ty === T_DOLLAR_OPEN_CURLY_BRACES) $vars = true; if ($ty === T_ENCAPSED_AND_WHITESPACE) $txt .= $toks[$k][1]; }
        if (!$now && $vars) return ['interp'];
        $txt = preg_replace('~\r?\n$~', '', $txt) ?? $txt;
        $ind = strlen($l[1]) - strlen(ltrim($l[1]));                                // esnek heredoc: kapanış girintisi gövdeden düşülür
        if ($ind > 0) $txt = (string)preg_replace('~^[ \t]{1,' . $ind . '}~m', '', $txt);
        return ['lit', $now ? $txt : i18nt_unescape_dq($txt)];
    }
    return ['dynamic'];
}
/**
 * Bir PHP kaynağındaki çeviri çağrıları. Döner: keys [[text, one, kind, line]], issues [hata kayıtları], dynamic [__($değişken) çağrıları], js_in_php [satırlar].
 * kind: __ | e | h | n | N (N_ işareti).
 */
function i18nt_scan_php(string $src, string $rel): array
{
    $keys = []; $issues = []; $dyn = []; $toks = i18nt_tokens($src); $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        if ($toks[$i][0] !== T_STRING || !isset(I18NT_CALLS[$toks[$i][1]])) continue;
        $fn = $toks[$i][1]; $line = $toks[$i][2]; $need = I18NT_CALLS[$fn];
        $p = i18nt_prev($toks, $i);
        if ($p >= 0 && in_array($toks[$p][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], true)) continue;     // yöntem çağrısı / tanım değil
        $o = i18nt_next($toks, $i); if ($o < 0 || $toks[$o][1] !== '(') continue;
        $args = i18nt_args($toks, $o, $need);
        if (count($args) < $need) { $issues[] = ['file' => $rel, 'line' => $line, 'kind' => 'eksik_arguman', 'fn' => $fn, 'code' => i18nt_snip($toks, $args[0] ?? [])]; continue; }
        $vals = [];
        for ($a = 0; $a < $need; $a++) {
            $c = i18nt_classify($toks, $args[$a]); $code = i18nt_snip($toks, $args[$a]);
            if ($c[0] === 'lit') { $vals[$a] = $c[1]; continue; }
            if ($c[0] === 'dynamic') { $dyn[] = ['file' => $rel, 'line' => $line, 'fn' => $fn, 'code' => $code]; continue 2; }
            $issues[] = ['file' => $rel, 'line' => $line, 'kind' => $c[0], 'fn' => $fn, 'code' => $code];
            if ($c[0] === 'concat' && $c[1] !== null) { $vals[$a] = $c[1]; continue; }       // saf sabit birleştirme: hata ama anahtar yine kaydedilir
            continue 2;
        }
        if (count($vals) < $need) continue;
        $text = $vals[$need - 1]; if ($text === '') { $issues[] = ['file' => $rel, 'line' => $line, 'kind' => 'bos', 'fn' => $fn, 'code' => '']; continue; }
        $keys[] = ['text' => $text, 'one' => $need === 2 ? $vals[0] : null, 'kind' => ['__' => '__', '__e' => 'e', '__h' => 'h', '__n' => 'n', 'N_' => 'N'][$fn], 'line' => $line];
    }
    $jsInPhp = [];
    if (str_contains($src, 'YBS.t(')) foreach ($toks as $t) {                                       // yorumlar sayılmaz: yalnız satır içi HTML (<script>) ve dize sabitleri
        if (($t[0] !== T_INLINE_HTML && $t[0] !== T_CONSTANT_ENCAPSED_STRING && $t[0] !== T_ENCAPSED_AND_WHITESPACE) || !str_contains($t[1], 'YBS.t(')) continue;
        for ($off = 0; ($p = strpos($t[1], 'YBS.t(', $off)) !== false; $off = $p + 6) $jsInPhp[] = $t[2] + substr_count($t[1], "\n", 0, $p);
    }
    if (preg_match('~i18n-skip-file~', substr($src, 0, 2500))) $jsInPhp = [];                    // araç dosyalarının kendi dize sabitleri sayılmaz
    return ['keys' => $keys, 'issues' => $issues, 'dynamic' => $dyn, 'js_in_php' => $jsInPhp];
}

// ================================================================ 3) JavaScript sözcük çözümleyici (ayıklama + sarılmamış metin)
/** Basit JS belirteçleyici: ['s', değer, satır, tırnak, ifadeVarMı] | ['id', ad, satır] | ['p', karakter, satır] | ['n', sayı, satır] | ['r', '', satır] (düzenli ifade). Yorumlar atılır; «i18n-ok» satırları $ok'a yazılır. */
function i18nt_js_lex(string $s, array &$ok = []): array
{
    $out = []; $n = strlen($s); $i = 0; $line = 1; $last = null;
    $regexOk = fn(?array $t): bool => $t === null || ($t[0] === 'p' && !in_array($t[1], [')', ']', '}'], true)) || ($t[0] === 'id' && in_array($t[1], ['return', 'typeof', 'case', 'in', 'of', 'delete', 'void', 'throw', 'new', 'else', 'do'], true));
    $esc = function (string $b): string {
        if (!str_contains($b, '\\')) return $b;
        return (string)preg_replace_callback('~\\\\(?:u\{([0-9A-Fa-f]+)\}|u([0-9A-Fa-f]{4})|x([0-9A-Fa-f]{2})|(\r?\n)|(.))~s', function (array $m): string {
            if (($m[1] ?? '') !== '') return (string)mb_chr((int)hexdec($m[1]), 'UTF-8');
            if (($m[2] ?? '') !== '') return (string)mb_chr((int)hexdec($m[2]), 'UTF-8');
            if (($m[3] ?? '') !== '') return (string)mb_chr((int)hexdec($m[3]), 'UTF-8');
            if (($m[4] ?? '') !== '') return '';
            $c = $m[5] ?? ''; return ['n' => "\n", 't' => "\t", 'r' => "\r", 'b' => "\x08", 'f' => "\f", 'v' => "\v", '0' => "\0"][$c] ?? $c;
        }, $b);
    };
    while ($i < $n) {
        $c = $s[$i]; $d = $s[$i + 1] ?? '';
        if ($c === "\n") { $line++; $i++; continue; }
        if ($c === ' ' || $c === "\t" || $c === "\r") { $i += strspn($s, " \t\r", $i); continue; }
        if ($c === '/' && $d === '/') { $e = strpos($s, "\n", $i); $e = $e === false ? $n : $e; if (str_contains(substr($s, $i, $e - $i), 'i18n-ok')) $ok[$line] = true; $i = $e; continue; }
        if ($c === '/' && $d === '*') {
            $e = strpos($s, '*/', $i + 2); $e = $e === false ? $n : $e + 2; $chunk = substr($s, $i, $e - $i);
            if (str_contains($chunk, 'i18n-ok')) for ($k = 0, $m = substr_count($chunk, "\n"); $k <= $m; $k++) $ok[$line + $k] = true;
            $line += substr_count($chunk, "\n"); $i = $e; continue;
        }
        if ($c === '"' || $c === "'") {
            $startLine = $line; preg_match('~\G(?:[^\\\\\n' . $c . ']|\\\\.)*~s', $s, $m, 0, $i + 1);          // dize gövdesi tek çağrıda (kaçışlar dahil)
            $body = (string)($m[0] ?? ''); $j = $i + 1 + strlen($body); $line += substr_count($body, "\n");
            $out[] = $last = ['s', $esc($body), $startLine, $c, false];
            $i = ($j < $n && $s[$j] === $c) ? $j + 1 : $j; continue;
        }
        if ($c === '`') {
            $j = $i + 1; $startLine = $line; $raw = ''; $expr = false; $depth = 0;
            while ($j < $n) {
                $ch = $s[$j];
                if ($depth === 0) {
                    if ($ch === '`') break;
                    if ($ch === '\\') { $raw .= substr($s, $j, 2); $line += substr_count(substr($s, $j, 2), "\n"); $j += 2; continue; }
                    if ($ch === '$' && ($s[$j + 1] ?? '') === '{') { $expr = true; $depth = 1; $raw .= '{}'; $j += 2; continue; }
                    if ($ch === "\n") $line++;
                    $raw .= $ch; $j++; continue;
                }
                if ($ch === '{') $depth++; elseif ($ch === '}') $depth--; elseif ($ch === "\n") $line++;
                $j++;
            }
            $out[] = $last = ['s', $esc($raw), $startLine, '`', $expr];
            $i = $j < $n ? $j + 1 : $j; continue;
        }
        if ($c === '/' && $regexOk($last)) {                          // düzenli ifade sabiti: atla
            $j = $i + 1; $cls = false; $okre = false;
            while ($j < $n && $s[$j] !== "\n") { $ch = $s[$j]; if ($ch === '\\') { $j += 2; continue; } if ($ch === '[') $cls = true; elseif ($ch === ']') $cls = false; elseif ($ch === '/' && !$cls) { $okre = true; break; } $j++; }
            if ($okre) { $j++; while ($j < $n && ctype_alpha($s[$j])) $j++; $out[] = $last = ['r', '', $line]; $i = $j; continue; }
        }
        if (preg_match('~\G[A-Za-z_$][A-Za-z0-9_$]*~', $s, $m, 0, $i)) { $out[] = $last = ['id', $m[0], $line]; $i += strlen($m[0]); continue; }
        if (preg_match('~\G[0-9][0-9A-Za-z_.]*~', $s, $m, 0, $i)) { $out[] = $last = ['n', $m[0], $line]; $i += strlen($m[0]); continue; }
        $out[] = $last = ['p', $c, $line]; $i++;
    }
    return $out;
}
/** JS dosyasındaki YBS.t('…') çağrıları. Döner: keys [[text, kind='js', line]], issues. */
function i18nt_scan_js(string $src, string $rel): array
{
    $keys = []; $issues = []; $dyn = []; $toks = i18nt_js_lex($src); $n = count($toks);
    for ($i = 0; $i + 4 < $n; $i++) {
        if ($toks[$i][0] !== 'id' || $toks[$i][1] !== 'YBS' || $toks[$i + 1][1] !== '.' || $toks[$i + 2][1] !== 't' || $toks[$i + 3][1] !== '(') continue;
        $a = $toks[$i + 4]; $b = $toks[$i + 5] ?? ['p', ')', 0]; $line = $toks[$i][2];
        if ($a[0] === 's' && in_array($b[1], [')', ','], true)) {
            if ($a[4]) $issues[] = ['file' => $rel, 'line' => $line, 'kind' => 'interp', 'fn' => 'YBS.t', 'code' => mb_substr($a[1], 0, 90)];
            elseif ($a[1] !== '') $keys[] = ['text' => $a[1], 'one' => null, 'kind' => 'js', 'line' => $line];
        } elseif ($a[0] === 's' && $b[1] === '+') $issues[] = ['file' => $rel, 'line' => $line, 'kind' => 'concat', 'fn' => 'YBS.t', 'code' => mb_substr($a[1], 0, 90) . ' + …'];
        else $dyn[] = ['file' => $rel, 'line' => $line, 'fn' => 'YBS.t', 'code' => (string)$a[1]];
    }
    return ['keys' => $keys, 'issues' => $issues, 'dynamic' => $dyn, 'js_in_php' => []];
}

// ================================================================ 4) tüm projeden anahtar kümesi (önbellekli)
function i18nt_extract_all(array $files): array
{
    $keys = []; $issues = []; $dyn = []; $jsInPhp = [];
    $add = function (array $r, string $rel) use (&$keys, &$issues, &$dyn, &$jsInPhp): void {
        foreach ($r['keys'] as $k) {
            $t = $k['text']; if (!isset($keys[$t])) $keys[$t] = ['files' => [], 'first' => $rel . ':' . $k['line'], 'kinds' => [], 'one' => null];
            $keys[$t]['files'][$rel] = ($keys[$t]['files'][$rel] ?? 0) + 1; $keys[$t]['kinds'][$k['kind']] = true;
            if ($k['one'] !== null) $keys[$t]['one'] = $k['one'];
        }
        foreach ($r['issues'] as $x) $issues[] = $x;
        foreach ($r['dynamic'] as $x) $dyn[] = $x;
        foreach ($r['js_in_php'] as $l) $jsInPhp[] = ['file' => $rel, 'line' => $l];
    };
    $files += ['php' => [], 'js' => []];                                            // eksik anahtarlı dosya listesi (özel çağıranlar) hata vermesin
    foreach ($files['php'] as $f) $add(i18nt_scan_php((string)@file_get_contents($f), i18nt_rel($f)), i18nt_rel($f));
    foreach ($files['js'] as $f) $add(i18nt_scan_js((string)@file_get_contents($f), i18nt_rel($f)), i18nt_rel($f));
    foreach ($keys as &$k) { $k['kinds'] = implode('', array_keys($k['kinds'])); } unset($k);
    return ['keys' => $keys, 'issues' => $issues, 'dynamic' => $dyn, 'js_in_php' => $jsInPhp, 'files' => count($files['php']) + count($files['js'])];
}
/** Kaynak dosya imzası (ayıklama önbelleğinin anahtarı). */
function i18nt_source_sig(array $files): string
{
    $s = I18NT_VERSION . '|'; foreach (array_merge($files['php'] ?? [], $files['js'] ?? []) as $f) $s .= $f . ':' . (int)@filemtime($f) . ':' . (int)@filesize($f) . ';';
    return substr(md5($s), 0, 14);
}
/**
 * Projedeki çeviri anahtarları: ['keys' => [metin => ['files'=>[yol=>adet], 'first'=>'yol:satır', 'kinds'=>'ehn…', 'one'=>tekil|null]], 'issues'=>[…], 'dynamic'=>[…], 'js_in_php'=>[…], 'sig'=>…].
 * $cache açıkken storage/lang/cache/keys-<imza>.php kullanılır (kaynak dosyalar değişince kendiliğinden yenilenir).
 */
function i18nt_keys(bool $cache = true, ?array $files = null): array
{
    static $mem = [];
    $files ??= i18nt_source_files(); $sig = i18nt_source_sig($files);
    if ($cache && isset($mem[$sig])) return $mem[$sig];
    $dir = lang_store() . '/cache'; $cf = "$dir/keys-$sig.php";
    if ($cache && is_file($cf)) { $d = @include $cf; if (is_array($d) && ($d['sig'] ?? '') === $sig) { $mem = [$sig => $d]; return $d; } }
    $d = i18nt_extract_all($files); $d['sig'] = $sig;
    if ($cache) {
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        $tmp = $cf . '.' . getmypid();
        if (@file_put_contents($tmp, '<?php return ' . var_export($d, true) . ";\n") !== false) { @rename($tmp, $cf); foreach (glob("$dir/keys-*.php") ?: [] as $old) if ($old !== $cf) @unlink($old); }
        $mem = [$sig => $d];
    }
    return $d;
}

// ================================================================ 5) sözlükler, kapsama
/** Bir dilin sözlük dosyaları ve içeriği (yedek dil zinciri OLMADAN; yüklenen paket + düzeltmeler dahil; $withOverride=false → düzeltme katmanı hariç taban). */
function i18nt_dictionary(string $code, bool $withOverride = true): array
{
    $strings = []; $origin = []; $files = [];
    foreach (lang_sources($code) as $f) {
        if (!$withOverride && basename($f) === 'override.json') continue;
        $d = lang_read_file($f); $rel = str_starts_with($f, i18nt_root() . '/') ? i18nt_rel($f) : 'storage/lang/' . basename(dirname($f)) . '/' . basename($f);
        $files[$rel] = ['count' => count($d), 'bytes' => (int)@filesize($f), 'file' => $f];
        foreach ($d as $k => $v) { $strings[$k] = $v; $origin[$k] = $rel; }
    }
    return ['strings' => $strings, 'origin' => $origin, 'files' => $files];
}
/** Çoğul kuralının biçim sayısı (lang_plural_index() ile uyumlu). */
function i18nt_plural_forms(string $rule): int { return ['other' => 1, 'one_other' => 2, 'fr' => 2, 'ru' => 3, 'pl' => 3, 'cs' => 3, 'ar' => 6][$rule] ?? 2; }
/** Metindeki {yer_tutucu} adları (tekrarsız, sıralı). */
function i18nt_placeholders(string $s): array { preg_match_all('~\{([A-Za-z_][A-Za-z0-9_]*)\}~', $s, $m); $r = array_values(array_unique($m[1])); sort($r); return $r; }
/**
 * Kapsama: bir dilin kaynak anahtarlara oranı. Döner: code, total, translated, missing, orphans, percent, overrides, by_area, by_file, files (sözlük dosyaları), missing_keys (ilk 0 — adlar için i18nt_missing()).
 * Boş (yalnız boşluk) değerler çevrilmemiş sayılır. Türkçe (kaynak dil) her zaman %100'dür.
 */
function i18nt_coverage(string $code, ?array $ex = null): array
{
    $ex ??= i18nt_keys(); $keys = $ex['keys']; $total = count($keys);
    $r = ['code' => $code, 'total' => $total, 'translated' => 0, 'missing' => 0, 'orphans' => 0, 'percent' => 100.0, 'overrides' => 0, 'empty' => 0, 'by_area' => [], 'by_file' => [], 'files' => []];
    if ($code === LANG_BASE) { $r['translated'] = $total; return $r; }
    $dict = i18nt_dictionary($code); $d = $dict['strings']; $r['files'] = array_map(fn($x) => ['count' => $x['count'], 'bytes' => $x['bytes']], $dict['files']);
    $tr = 0; $byFile = []; $byArea = [];
    foreach ($keys as $k => $info) {
        $has = isset($d[$k]) && trim($d[$k]) !== ''; if (isset($d[$k]) && !$has) $r['empty']++;
        if ($has) $tr++;
        foreach ($info['files'] as $f => $_) {
            $byFile[$f][0] = ($byFile[$f][0] ?? 0) + 1; if ($has) $byFile[$f][1] = ($byFile[$f][1] ?? 0) + 1;
            $a = i18nt_area($f); $byArea[$a][0] = ($byArea[$a][0] ?? 0) + 1; if ($has) $byArea[$a][1] = ($byArea[$a][1] ?? 0) + 1;
        }
    }
    foreach ($byFile as $f => $v) $r['by_file'][$f] = ['total' => $v[0], 'translated' => $v[1] ?? 0, 'missing' => $v[0] - ($v[1] ?? 0)];
    foreach ($byArea as $a => $v) $r['by_area'][$a] = ['total' => $v[0], 'translated' => $v[1] ?? 0, 'missing' => $v[0] - ($v[1] ?? 0)];
    uasort($r['by_file'], fn($a, $b) => [$b['missing'], $b['total']] <=> [$a['missing'], $a['total']]);
    uasort($r['by_area'], fn($a, $b) => [$b['missing'], $b['total']] <=> [$a['missing'], $a['total']]);
    $r['translated'] = $tr; $r['missing'] = $total - $tr;
    $r['orphans'] = count(array_diff_key($d, $keys));
    $r['percent'] = $total > 0 ? round(100 * $tr / $total, 1) : 100.0;
    $ov = (string)(lang_store() . "/$code/override.json"); $r['overrides'] = is_file($ov) ? count(lang_read_file($ov)) : 0;
    return $r;
}
/** Önbellekli kapsama (yönetim sayfası): dil sözlüğü ya da kaynak kodu değişince kendiliğinden yenilenir. */
function i18nt_coverage_cached(string $code): array
{
    $ex = i18nt_keys(); $sig = '';
    foreach (lang_sources($code) as $f) $sig .= $f . ':' . (int)@filemtime($f) . ':' . (int)@filesize($f) . ';';
    $sig = substr(md5($ex['sig'] . '|' . $code . '|' . $sig), 0, 14);
    $dir = lang_store() . '/cache'; $cf = "$dir/cover-$code-$sig.json";
    if (is_file($cf)) { $j = json_decode((string)@file_get_contents($cf), true); if (is_array($j) && isset($j['total'])) return $j; }
    $c = i18nt_coverage($code, $ex);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $tmp = $cf . '.' . getmypid();
    if (@file_put_contents($tmp, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) { @rename($tmp, $cf); foreach (glob("$dir/cover-$code-*.json") ?: [] as $old) if ($old !== $cf) @unlink($old); }
    return $c;
}
/** Eksik (çevirisi olmayan) anahtarlar: [metin => bilgi] (ilk $limit). $file verilirse yalnız o dosyada geçenler. */
function i18nt_missing(string $code, ?array $ex = null, int $limit = 0, ?string $file = null): array
{
    $ex ??= i18nt_keys(); $d = $code === LANG_BASE ? [] : i18nt_dictionary($code)['strings']; $o = [];
    foreach ($ex['keys'] as $k => $info) {
        if ($code !== LANG_BASE && isset($d[$k]) && trim($d[$k]) !== '') continue;
        if ($file !== null && !isset($info['files'][$file])) continue;
        $o[$k] = $info; if ($limit > 0 && count($o) >= $limit) break;
    }
    return $o;
}
/** Yetim (kaynak kodda karşılığı olmayan) sözlük girdileri: [metin => dosya]. */
function i18nt_orphans(string $code, ?array $ex = null): array
{
    $ex ??= i18nt_keys(); $d = i18nt_dictionary($code); $o = [];
    foreach ($d['strings'] as $k => $_) if (!isset($ex['keys'][$k])) $o[$k] = $d['origin'][$k];
    return $o;
}

// ---- yönetim panelindeki metin düzeltmeleri (override katmanı): storage/lang/<kod>/override.json — {"Türkçe": "Düzeltilmiş çeviri"}
function i18nt_override_file(string $code): string { return lang_store() . '/' . $code . '/override.json'; }
function i18nt_override_read(string $code): array { if (!lang_code_ok($code) || $code === LANG_BASE) return []; $f = i18nt_override_file($code); return is_file($f) ? lang_read_file($f) : []; }
/** Düzeltme katmanını doğrulayıp atomik yazar (boşsa dosya silinir). Yalnız dize çiftleri; anahtar ≤ 2000, değer ≤ 4000 karakter; denetim karakteri yok. */
function i18nt_override_write(string $code, array $map): bool
{
    if (!lang_code_ok($code) || $code === LANG_BASE) return false;
    $clean = [];
    foreach ($map as $k => $v) {
        $k = (string)$k; if (!is_string($v) || $k === '' || trim($v) === '' || mb_strlen($k) > I18NT_MAX_KEY || mb_strlen($v) > I18NT_MAX_VAL || preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', $k . $v)) continue;
        $clean[$k] = str_replace("\r\n", "\n", $v);
    }
    $dir = lang_store() . '/' . $code; $file = $dir . '/override.json';
    if (!$clean) { if (is_file($file)) return @unlink($file); return true; }
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return false;
    $tmp = $file . '.' . getmypid();
    if (@file_put_contents($tmp, json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) === false || !@rename($tmp, $file)) { @unlink($tmp); return false; }
    @chmod($file, 0640);
    return true;
}

/**
 * ÇAKIŞAN çeviriler: AYNI Türkçe anahtar birden çok KAYNAK sözlük dosyasında (lang/<kod>.json, lang/<kod>/*.json, plugins/<ad>/lang/<kod>.json) FARKLI çeviriyle geçiyorsa.
 * Derlemede (lang_dict) dosyalar şu sırayla birleştirilir ve SONRAKİ dosya kazanır: lang/<kod>.json → lang/<kod>/*.json (alfabetik) → plugins/<ad>/lang/<kod>.json (alfabetik) → storage paket → yönetim düzeltmeleri.
 * Kaybeden çeviri SESSİZCE ezilir; bu işlev onu görünür kılar. $files: [görünen ad => mutlak yol] SIRALI. Döner: ['conflicts' => [anahtar => [dosya => değer…]] (kazanan SON dosya), 'same' => aynı çeviriyle tekrar (yalnız bilgi), 'files' => dosya sayısı].
 */
function i18nt_conflicts_in(array $files): array
{
    $seen = [];
    foreach ($files as $name => $path) foreach (lang_read_file((string)$path) as $k => $v) $seen[$k][(string)$name] = $v;
    $conf = []; $same = 0;
    foreach ($seen as $k => $by) {
        if (count($by) < 2) continue;
        if (count(array_unique($by)) > 1) $conf[(string)$k] = $by; else $same++;
    }
    return ['conflicts' => $conf, 'same' => $same, 'files' => count($files)];
}
/** Bir dilin depodaki kaynak sözlük dosyalarında çakışan anahtarlar (yüklenen paket ve yönetim düzeltmeleri bilerek üst katmandır: çakışma sayılmaz). */
function i18nt_conflicts(string $code): array
{
    $files = []; $root = i18nt_root() . '/';
    foreach (lang_sources($code) as $f) if (str_starts_with($f, $root) && !str_starts_with(substr($f, strlen($root)), 'storage/')) $files[i18nt_rel($f)] = $f;
    return i18nt_conflicts_in($files);
}

/** Sözlük dosyaları arasında GEÇERSİZ JSON olanlar: lang_read_file() onları SESSİZCE boş sayar (bir virgül hatası tüm dosyanın çevirilerini siler). [görünen ad => json hata iletisi]. */
function i18nt_bad_json(string $code): array
{
    $o = []; $root = i18nt_root() . '/';
    foreach (lang_sources($code) as $f) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (!is_array($j)) $o[str_starts_with($f, $root) ? i18nt_rel($f) : basename(dirname($f)) . '/' . basename($f)] = json_last_error() !== JSON_ERROR_NONE ? json_last_error_msg() : 'JSON nesnesi değil';
    }
    return $o;
}

// ================================================================ 6) doğrulama
/**
 * Tek bir çeviri çiftinin sorunları: [['sev' => 'error'|'warn', 'kod' => …, 'ayrinti' => …], …].
 * Kodlar: bos · uzun_anahtar · uzun_deger · denetim_karakteri · cogul_sayisi · yer_tutucu_fazla · yer_tutucu_eksik · html_etiketi · cogul_ayraci.
 */
function i18nt_check_pair(string $key, string $val, array $info, array $meta): array
{
    $iss = [];
    if (trim($val) === '') return [['sev' => 'warn', 'kod' => 'bos', 'ayrinti' => '']];
    if (mb_strlen($key) > I18NT_MAX_KEY) $iss[] = ['sev' => 'error', 'kod' => 'uzun_anahtar', 'ayrinti' => (string)mb_strlen($key)];
    if (mb_strlen($val) > I18NT_MAX_VAL) $iss[] = ['sev' => 'error', 'kod' => 'uzun_deger', 'ayrinti' => (string)mb_strlen($val)];
    if (preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', $key . $val)) $iss[] = ['sev' => 'error', 'kod' => 'denetim_karakteri', 'ayrinti' => ''];
    $plural = !empty($info['one']) || str_contains((string)($info['kinds'] ?? ''), 'n');
    $forms = $plural ? explode('|', $val) : [$val]; $want = i18nt_plural_forms((string)($meta['plural'] ?? 'one_other'));
    if ($plural && count($forms) !== $want) $iss[] = ['sev' => 'error', 'kod' => 'cogul_sayisi', 'ayrinti' => count($forms) . '/' . $want];
    $src = i18nt_placeholders($key . ' ' . (string)($info['one'] ?? '')); $union = [];
    foreach ($forms as $f) {
        $ph = i18nt_placeholders($f); $union = array_merge($union, $ph);
        $extra = array_diff($ph, $src); if ($extra) { $iss[] = ['sev' => 'error', 'kod' => 'yer_tutucu_fazla', 'ayrinti' => '{' . implode('}, {', $extra) . '}']; break; }
    }
    $miss = array_diff($src, array_unique($union)); if ($miss) $iss[] = ['sev' => 'error', 'kod' => 'yer_tutucu_eksik', 'ayrinti' => '{' . implode('}, {', $miss) . '}'];
    if (preg_match('~</?[a-zA-Z][^>]{0,200}>~', $val) && !preg_match('~</?[a-zA-Z][^>]{0,200}>~', $key)) $iss[] = ['sev' => 'warn', 'kod' => 'html_etiketi', 'ayrinti' => ''];
    if (!$plural && str_contains($val, '|') && !str_contains($key, '|')) $iss[] = ['sev' => 'warn', 'kod' => 'cogul_ayraci', 'ayrinti' => ''];
    return $iss;
}
/**
 * Bir sözlüğün (yüklenecek paketin ya da kurulu dilin) denetimi. Döner: errors, warnings, by_code [kod => adet], items [ilk $max kayıt: ['key','sev','kod','ayrinti']], checked.
 * Yalnızca kaynak anahtarlarla eşleşen girdilerde yer tutucu/çoğul denetlenir; yetimlerde yalnız boş/sınır/denetim karakteri bakılır.
 */
function i18nt_check_dict(array $strings, array $meta, ?array $ex = null, int $max = 300): array
{
    $ex ??= i18nt_keys(); $r = ['errors' => 0, 'warnings' => 0, 'by_code' => [], 'items' => [], 'checked' => count($strings)];
    foreach ($strings as $k => $v) {
        $info = $ex['keys'][$k] ?? ['one' => null, 'kinds' => ''];
        $iss = isset($ex['keys'][$k]) ? i18nt_check_pair((string)$k, (string)$v, $info, $meta) : array_values(array_filter(i18nt_check_pair((string)$k, (string)$v, $info, $meta), fn($x) => in_array($x['kod'], ['bos', 'uzun_anahtar', 'uzun_deger', 'denetim_karakteri'], true)));
        foreach ($iss as $x) {
            $x['sev'] === 'error' ? $r['errors']++ : $r['warnings']++;
            $r['by_code'][$x['kod']] = ($r['by_code'][$x['kod']] ?? 0) + 1;
            if (count($r['items']) < $max) $r['items'][] = ['key' => (string)$k] + $x;
        }
    }
    return $r;
}

// ================================================================ 7) çevirmen şablonu
/**
 * Çevirmenler için şablon/yedek: ['meta' => …, 'strings' => [Türkçe => çeviri|''], 'reference' => [Türkçe => İngilizce], 'orphans' => […], 'help' => […]].
 * Yüklenebilir: meta.code doldurulur, boş değerler çevrilir; boş kalanlar «çevrilmemiş» sayılır (yedek dile düşer). 'reference', 'orphans' ve 'help' yüklemede yok sayılır.
 */
function i18nt_export(string $code, bool $withRef = true): array
{
    $ex = i18nt_keys(); $av = lang_available(); $meta = $av[$code] ?? null;
    if ($meta === null) $meta = ['code' => $code, 'name' => '', 'native' => '', 'dir' => 'ltr', 'html' => $code, 'og' => '', 'plural' => 'one_other', 'date' => 'd/m/Y', 'datetime' => 'd/m/Y H:i', 'time' => 'H:i', 'dec' => '.', 'thou' => ',', 'version' => '1.0', 'author' => '', 'fallback' => 'en'];
    unset($meta['builtin']);
    $d = $code === LANG_BASE ? [] : i18nt_dictionary($code)['strings']; $strings = []; $ref = [];
    foreach ($ex['keys'] as $k => $info) $strings[$k] = $d[$k] ?? '';
    $orph = $code === LANG_BASE ? [] : array_diff_key($d, $ex['keys']);
    if ($withRef && $code !== 'en') { $en = i18nt_dictionary('en')['strings']; foreach ($ex['keys'] as $k => $_) if (isset($en[$k]) && trim($en[$k]) !== '') $ref[$k] = $en[$k]; }
    $out = ['meta' => $meta, 'strings' => $strings];
    if ($ref) $out['reference'] = $ref;
    if ($orph) $out['orphans'] = $orph;
    $out['help'] = [
        'Fill every empty value in "strings" with the translation of its key. The key is the Turkish source text; "reference" shows the English text when available.',
        'Keep {placeholders} exactly as they are (same names, any position). Do not translate text inside braces.',
        'Plural entries (keys that carry a number such as {n}) hold the forms separated by |, in the order of meta.plural: other=1 form, one_other=2 (singular|plural), fr=2, ru/pl/cs=3, ar=6.',
        'Do not put HTML tags in translations; they are shown as plain text.',
        'Set meta.code (e.g. de, fr, pt-br), meta.name and meta.native, then upload the file at Admin > Appearance > Languages. Entries left empty fall back to the fallback language (default: English).',
        'Sections "reference", "orphans" and "help" are ignored when the file is uploaded.',
    ];
    return $out;
}

// ================================================================ 8) sarılmamış Türkçe metin bulucu
/** Yaygın Türkçe arayüz sözcükleri — YALNIZCA Türkçe harf içermeyen (ASCII) yazılışlar anlamlıdır; İngilizce ile çakışanlar (forum, mail, ara, son, her, var, on…) bilerek yok. */
function i18nt_tr_words(): array
{
    static $w = null;
    return $w ??= array_flip(['kaydet', 'sil', 'ekle', 'tamam', 'evet', 'hayir', 'konu', 'konular', 'mesaj', 'mesajlar', 'hesap', 'parola', 'adres', 'soyad', 'tarih', 'saat', 'dakika', 'hafta', 'durum', 'sayfa', 'liste', 'dosya', 'resim', 'kategori', 'yorum', 'cevap', 'yanit',
        'soru', 'anket', 'grup', 'rol', 'yetki', 'izin', 'kural', 'kurallar', 'rapor', 'bildirim', 'bildirimler', 'hata', 'bilgi', 'destek', 'arama', 'filtre', 'ayar', 'ayarlar', 'profil', 'imza', 'takip', 'yasak', 'engel', 'kilit', 'tema', 'dil', 'hepsi', 'yok', 'yeni', 'eski', 'ilk',
        'sonraki', 'devam', 'geri', 'ileri', 'iptal', 'kapat', 'aktif', 'pasif', 'etkin', 'zorunlu', 'dolu', 'toplam', 'adet', 've', 'veya', 'ile', 'bu', 'bir', 'gibi', 'kadar', 'daha', 'ama', 'ancak', 'fakat', 'olarak', 'olan', 'olmayan', 'ise', 'merhaba', 'sayin', 'sevgili', 'geldiniz',
        'yonetim', 'yonetici', 'moderator', 'uyeler', 'uye', 'kullanici', 'giris', 'cikis', 'kayit', 'sifre', 'eposta', 'baslik', 'aciklama', 'gonder', 'duzenle', 'secin', 'seciniz', 'yazin', 'lutfen', 'basarili', 'basarisiz', 'uyari', 'dikkat', 'yardim', 'sartlar', 'gizlilik', 'cerez',
        'politikasi', 'bize', 'ulasin', 'tumu', 'bugun', 'dun', 'yarin', 'sonuc', 'siralama', 'islem', 'islemler', 'kapali', 'acik', 'sayi', 'baglanti', 'onceki', 'alinti', 'kalin', 'italik', 'cikar', 'degistir', 'guncelle', 'yukle', 'indir', 'yenile', 'temizle', 'tasi', 'birlestir', 'kopyala', 'genel', 'sistem', 'kaydedildi', 'silindi', 'eklendi', 'kapatildi', 'acildi', 'tamamlandi', 'bulunamadi', 'yapildi', 'secildi']);
}
/** Sözcük listesinde mi, ya da belirgin bir Türkçe ek (-di/-ndi, -iniz, -lari/-leri, -mak/-mek, -acak/-ecek, -yor) taşıyan ≥6 harfli ASCII sözcük mü? */
function i18nt_tr_word_hit(string $w, array $list): bool
{
    if (isset($list[$w])) return true;
    return strlen($w) >= 6 && (bool)preg_match('~(?:edildi|ildi|ndi|ilmedi|ilemedi|amadi|emedi|miyor|muyor|inizi|iniz|lari|leri|acak|ecek|mak|mek)$~', $w);
}
/** Metin Türkçe arayüz metni gibi görünüyor mu? Döner: 'harf' (Türkçe özel harf), 'sozcuk' (yaygın Türkçe sözcükler) ya da null. */
function i18nt_turkish_reason(string $s): ?string
{
    $len = strlen($s); if ($len < 2) return null;
    $hasTr = (bool)preg_match('~[çğıöşüÇĞİÖŞÜ]~u', $s);
    if (!$hasTr) {                                                             // Türkçe harf yok: yalnız kısa düz metinlerde sözcük listesine bak (SQL/adres/kimlik dizeleri hızla elenir)
        if ($len > 600 || !preg_match('~^[^\x00-\x08]*$~', $s)) return null;
        $w = i18nt_tr_words(); $hit = false;
        foreach (preg_split('~[^a-z]+~', strtolower($s), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $x) if (i18nt_tr_word_hit($x, $w)) { $hit = true; break; }
        if (!$hit) return null;
    }
    $t = $s;
    if (str_contains($t, '{') || str_contains($t, '[') || str_contains($t, '://') || str_contains($t, '@') || str_contains($t, '&') || str_contains($t, '\\'))
        $t = (string)preg_replace(['~\{\{[^{}]*\}\}~u', '~\{[A-Za-z_][A-Za-z0-9_]*\}~u', '~\[/?[A-Za-z*]{1,12}(?:=[^\]]{0,200})?\]~u', '~https?://\S+~u', '~[\w.+-]+@[\w-]+\.[\w.-]+~u', '~&(?:[a-z]{2,8}|#\d{1,6});~i', '~\\\\[nrt]~'], ' ', $t);
    if (str_contains($t, '<')) $t = strip_tags($t);
    $t = trim((string)preg_replace('~\s+~u', ' ', $t));
    if ($t === '' || !preg_match('~\p{L}~u', $t)) return null;
    if (preg_match('/^([~\/#%@!|])(.+)\1[imsxuADSUXJ]*$/us', $t) && preg_match('~[\\\\\[\](){}^$*+?|]~', $t)) return null;                // düzenli ifade kalıbı
    if (mb_strlen((string)preg_replace('~[^\p{L}]+~u', '', $t)) < 2) return null;                                                          // tek harf (dönüşüm tabloları)
    if (!str_contains($t, ' ') && preg_match('~[/_.:=?#@%()\[\]\\\\-]|\d~', rtrim($t, '.!?…:;,')) && !$hasTr) return null;                                      // adres / kimlik / dosya adı (boşluksuz, noktalama içeren)
    if ($hasTr && preg_match('~[çğıöşüÇĞİÖŞÜ]~u', $t)) return preg_match('~^[çğıöşüÇĞİÖŞÜ\s,;|]+$~u', $t) ? null : 'harf';                    // yalnız özel harflerden oluşan dizi = alfabe/tablo
    if ($hasTr) return null;                                                                                                                 // özel harfler yer tutucu/etiket içindeymiş
    $tokens = preg_split('~[^\p{L}]+~u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY) ?: []; $cnt = count($tokens); if (!$cnt) return null;
    $w = i18nt_tr_words(); $hits = 0; foreach ($tokens as $x) if (i18nt_tr_word_hit($x, $w)) $hits++;
    if ($cnt >= 2 && $hits >= 2 && $hits * 3 >= $cnt) return 'sozcuk';
    if ($cnt <= 3 && $hits >= 1 && $hits * 2 >= $cnt && preg_match('~^\p{Lu}~u', $t)) return 'sozcuk';                                      // «Kaydet», «Konu sil»
    return null;
}
/** Etiket/öznitelik/metin parçaları: HTML parçasından kullanıcıya görünen [metin, tür(text|attr|js), göreli satır] çıkarır. $st: bölümler arası durum (script/style/comment). */
function i18nt_html_pieces(string $h, array &$st): array
{
    $out = []; $n = strlen($h); $i = 0; $line0 = fn(int $pos): int => substr_count($h, "\n", 0, $pos);
    $attrRe = '~\b(placeholder|title|alt|aria-label|aria-description|label|data-confirm|data-title|data-msg|data-label|data-tip|data-empty|data-placeholder|value)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|"([^"]*)$|\'([^\']*)$)~i';
    $attrs = function (string $tag, int $base) use (&$out, $attrRe, $line0): void {
        if (!preg_match_all($attrRe, $tag, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return;
        $isBtn = (bool)preg_match('~^<\s*button\b|^<\s*input\b[^>]*\btype\s*=\s*["\']?(?:submit|button|reset)~i', $tag);
        foreach ($m as $x) {
            $name = strtolower($x[1][0]); $val = ($x[2][0] ?? '') !== '' ? $x[2][0] : (($x[3][0] ?? '') !== '' ? $x[3][0] : (($x[4][0] ?? '') !== '' ? $x[4][0] : ($x[5][0] ?? '')));
            if ($name === 'value' && !$isBtn) continue;
            if (trim($val) !== '') $out[] = [$val, 'attr', substr_count($tag, "\n", 0, (int)$x[0][1]) + $base];
        }
    };
    while ($i < $n) {
        if (!empty($st['comment'])) { $e = strpos($h, '-->', $i); if ($e === false) return $out; $i = $e + 3; $st['comment'] = false; continue; }
        if (!empty($st['script']) || !empty($st['style'])) {
            $close = !empty($st['script']) ? '</script' : '</style'; $e = stripos($h, $close, $i); $seg = $e === false ? substr($h, $i) : substr($h, $i, $e - $i);
            if (!empty($st['script'])) { $ok = []; foreach (i18nt_js_strings($seg, $ok) as [$txt, $ln]) $out[] = [$txt, 'js', $line0($i) + $ln - 1]; }
            if ($e === false) return $out;
            $i = $e; $st['script'] = $st['style'] = false; continue;
        }
        $lt = strpos($h, '<', $i); $gt = strpos($h, '>', $i);
        if ($i === 0 && $gt !== false && ($lt === false || $gt < $lt)) { $attrs(substr($h, 0, $gt + 1), 0); $i = $gt + 1; continue; }      // parça bir etiketin ortasında başlıyor
        $end = $lt === false ? $n : $lt; $text = substr($h, $i, $end - $i);
        if (trim($text) !== '') $out[] = [$text, 'text', $line0($i)];
        if ($lt === false) break;
        if (substr($h, $lt, 4) === '<!--') { $e = strpos($h, '-->', $lt); if ($e === false) { $st['comment'] = true; break; } $i = $e + 3; continue; }
        $q = ''; $e = $lt + 1; while ($e < $n) { $ch = $h[$e]; if ($q !== '') { if ($ch === $q) $q = ''; } elseif ($ch === '"' || $ch === "'") $q = $ch; elseif ($ch === '>') break; $e++; }
        $tag = substr($h, $lt, ($e < $n ? $e + 1 : $n) - $lt); $attrs($tag, $line0($lt));
        if (preg_match('~^<\s*(script|style)\b~i', $tag, $tm) && !str_ends_with(rtrim($tag), '/>')) { if (strtolower($tm[1]) === 'script' && !preg_match('~\bsrc\s*=~i', $tag)) $st['script'] = true; elseif (strtolower($tm[1]) === 'style') $st['style'] = true; }
        $i = $e + 1;
    }
    return $out;
}
/** JS kodundaki, çeviri işlevi DIŞINDA kalan ve Türkçe görünen dizeler: [[metin, satır]]. */
function i18nt_js_strings(string $code, array &$okLines): array
{
    $toks = i18nt_js_lex($code, $okLines); $n = count($toks); $out = []; $stack = [];
    $skipFn = ['getElementById', 'querySelector', 'querySelectorAll', 'closest', 'matches', 'getAttribute', 'setAttribute', 'removeAttribute', 'hasAttribute', 'addEventListener', 'removeEventListener', 'createElement', 'add', 'remove', 'toggle', 'contains',
        'require', 'import', 'log', 'warn', 'error', 'info', 'debug', 'Error', 'TypeError', 'fetch', 'open', 'setItem', 'getItem', 'removeItem', 'dispatchEvent', 'CustomEvent', 'Event', 'postMessage', 'encodeURIComponent', 'getElementsByClassName', 'getElementsByName', 'getElementsByTagName', 'createElementNS'];
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if ($t[0] === 'p') {
            if ($t[1] === '(') { $p = $toks[$i - 1] ?? null; $stack[] = ($p && $p[0] === 'id') ? ['fn' => $p[1], 'arg' => 0, 'ybs' => ($toks[$i - 3][1] ?? '') === 'YBS' && ($toks[$i - 2][1] ?? '') === '.' && $p[1] === 't'] : ['fn' => '', 'arg' => 0, 'ybs' => false]; }
            elseif ($t[1] === ')') array_pop($stack);
            elseif ($t[1] === ',' && $stack) $stack[count($stack) - 1]['arg']++;
            continue;
        }
        if ($t[0] !== 's') continue;
        $top = end($stack) ?: ['fn' => '', 'arg' => 0, 'ybs' => false];
        if ($top['ybs'] || (in_array($top['fn'], $skipFn, true) && ($top['arg'] === 0 || in_array($top['fn'], ['log', 'warn', 'error', 'info', 'debug'], true)))) continue;
        $prev = $toks[$i - 1] ?? null; $next = $toks[$i + 1] ?? null;
        if ($next && $next[1] === ':' && $prev && in_array($prev[1], ['{', ','], true)) continue;           // nesne anahtarı
        if ($prev && $prev[0] === 'id' && in_array($prev[1], ['case', 'from', 'import'], true)) continue;
        if (!empty($okLines[$t[2]])) continue;
        if (i18nt_turkish_reason($t[1]) !== null) $out[] = [$t[1], $t[2]];
    }
    return $out;
}
const I18NT_SKIP_CALLS = ['preg_match', 'preg_match_all', 'preg_replace', 'preg_replace_callback', 'preg_split', 'preg_quote', 'preg_grep', 'header', 'setcookie', 'session_name', 'ini_set', 'ini_get', 'error_log', 'trigger_error', 'assert', 'class_exists', 'function_exists', 'defined', 'constant',
    'define', 'extension_loaded', 'fnmatch', 'version_compare', 'mb_internal_encoding', 'setlocale', 'date_default_timezone_set', 'file_exists', 'is_file', 'is_dir', 'glob', 'require', 'require_once', 'include', 'include_once', 'hash', 'hash_hmac'];
/**
 * PHP dosyasında çeviri işlevi DIŞINDA kalan Türkçe görünümlü metinler: [[satır, tür, metin, neden, bağlam]].
 * tür: php | interp | heredoc | html | attr | js. bağlam: kapsayan işlev (flash, render …) ya da ''.
 */
function i18nt_unwrapped_php(string $src, string $rel): array
{
    if (preg_match('~i18n-skip-file~', substr($src, 0, 2500))) return [];
    $toks = i18nt_tokens($src); $n = count($toks); $out = []; $ok = []; $stack = []; $st = ['script' => false, 'style' => false, 'comment' => false]; $inHeredoc = false;
    foreach ($toks as $t) {
        if (($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT || $t[0] === T_INLINE_HTML) && str_contains($t[1], 'i18n-ok')) {
            $base = $t[2]; $lines = explode("\n", $t[1]);
            foreach ($lines as $k => $ln) if (str_contains($ln, 'i18n-ok')) $ok[$base + $k] = true;
        }
    }
    $add = function (int $line, string $kind, string $text, string $reason, string $ctx) use (&$out, &$ok): void {
        $span = substr_count($text, "\n"); for ($k = 0; $k <= min($span, 3); $k++) if (!empty($ok[$line + $k])) return;
        $text = trim((string)preg_replace('~\s+~u', ' ', $text));
        $out[] = ['line' => $line, 'kind' => $kind, 'text' => mb_strlen($text) > 110 ? mb_substr($text, 0, 110) . '…' : $text, 'reason' => $reason, 'ctx' => $ctx];
    };
    // bir dizenin içeriğini değerlendirir: HTML içeriyorsa metin/öznitelik parçalarına ayırır
    $judge = function (string $s, int $line, string $kind, string $ctx) use ($add): void {
        if (str_contains($s, '<') && preg_match('~<[a-zA-Z/!]~', $s)) {
            $st2 = ['script' => false, 'style' => false, 'comment' => false];
            foreach (i18nt_html_pieces($s, $st2) as [$txt, $k2, $off]) { $r = i18nt_turkish_reason(html_entity_decode($txt, ENT_QUOTES | ENT_HTML5, 'UTF-8')); if ($r !== null) { $add($line + $off, $k2 === 'text' ? 'html' : ($k2 === 'js' ? 'js' : 'attr'), $txt, $r, $ctx); return; } }
            return;
        }
        $r = i18nt_turkish_reason($s); if ($r !== null) $add($line, $kind, $s, $r, $ctx);
    };
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i]; $ty = $t[0]; $s = $t[1];
        if (i18nt_skip_tok($t)) continue;
        // ---- çağrı çerçeveleri (kapsayan işlev ve argüman sırası)
        if ($s === '(') {
            $p = i18nt_prev($toks, $i); $fn = ''; $isNew = false;
            if ($p >= 0 && in_array($toks[$p][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) { $fn = ltrim($toks[$p][1], '\\'); $pp = i18nt_prev($toks, $p); $isNew = $pp >= 0 && $toks[$pp][0] === T_NEW; }
            $stack[] = ['t' => '(', 'fn' => $fn, 'arg' => 0, 'new' => $isNew]; continue;
        }
        if ($s === '[' || $s === '{' || $ty === T_CURLY_OPEN || $ty === T_DOLLAR_OPEN_CURLY_BRACES) { $stack[] = ['t' => '[', 'fn' => '', 'arg' => 0, 'new' => false]; continue; }
        if ($s === ')' || $s === ']' || $s === '}') { array_pop($stack); continue; }
        if ($s === ',') { $k = count($stack) - 1; if ($k >= 0 && $stack[$k]['t'] === '(') $stack[$k]['arg']++; continue; }
        if ($ty === T_INLINE_HTML) { foreach (i18nt_html_pieces($s, $st) as [$txt, $k2, $off]) { $r = i18nt_turkish_reason(html_entity_decode($txt, ENT_QUOTES | ENT_HTML5, 'UTF-8')); if ($r !== null) $add($t[2] + $off, $k2 === 'text' ? 'html' : ($k2 === 'js' ? 'js' : 'attr'), $txt, $r, ''); } continue; }
        if ($ty === T_START_HEREDOC) { $inHeredoc = true; continue; }
        if ($ty === T_END_HEREDOC) { $inHeredoc = false; continue; }
        if ($ty !== T_CONSTANT_ENCAPSED_STRING && $ty !== T_ENCAPSED_AND_WHITESPACE) continue;
        // ---- bağlam süzgeçleri
        $top = $stack ? $stack[count($stack) - 1] : ['t' => '', 'fn' => '', 'arg' => 0, 'new' => false]; $fn = $top['t'] === '(' ? $top['fn'] : ''; $ctx = $fn;
        if ($top['t'] === '(' && isset(I18NT_CALLS[$fn]) && $top['arg'] < I18NT_CALLS[$fn]) continue;                         // __('…') / N_('…') / __n('…','…') ilk argümanları: sarılmış
        if ($top['t'] === '(' && $fn !== '' && (in_array($fn, I18NT_SKIP_CALLS, true) || ($top['new'] && preg_match('~(?:Exception|Error)$~', $fn)))) continue;
        if ($ty === T_CONSTANT_ENCAPSED_STRING) {
            $v = i18nt_decode_const($s); $nx = i18nt_next($toks, $i); $pv = i18nt_prev($toks, $i);
            $isKey = ($nx >= 0 && $toks[$nx][0] === T_DOUBLE_ARROW) || ($pv >= 0 && $toks[$pv][1] === '[' && $nx >= 0 && $toks[$nx][1] === ']' && ($pp = i18nt_prev($toks, $pv)) >= 0 && ($toks[$pp][0] === T_VARIABLE || in_array($toks[$pp][1], [']', ')'], true) || $toks[$pp][0] === T_STRING));
            if ($isKey && preg_match('~^[a-z0-9_.\-/:#@]+$~', $v)) continue;                                                       // teknik dizi anahtarı (küçük harfli ASCII)
            if ($pv >= 0 && in_array($toks[$pv][0], [T_CASE, T_USE, T_NAMESPACE], true)) continue;
            $judge($v, $t[2], 'php', $ctx);
        } else {                                                                                                                  // enterpolasyon / heredoc gövdesi
            $judge($s, $t[2], $inHeredoc ? 'heredoc' : 'interp', $ctx);
        }
    }
    return $out;
}
/** JS dosyasında sarılmamış Türkçe metinler (aynı çıktı biçimi). */
function i18nt_unwrapped_js(string $src, string $rel): array
{
    if (preg_match('~i18n-skip-file~', substr($src, 0, 2500))) return [];
    $ok = []; $out = [];
    foreach (i18nt_js_strings($src, $ok) as [$txt, $ln]) {
        $r = i18nt_turkish_reason($txt); if ($r === null) continue;
        $t2 = trim((string)preg_replace('~\s+~u', ' ', $txt)); $out[] = ['line' => $ln, 'kind' => 'js', 'text' => mb_strlen($t2) > 110 ? mb_substr($t2, 0, 110) . '…' : $t2, 'reason' => $r, 'ctx' => ''];
    }
    return $out;
}
/**
 * Sarılmamış Türkçe metin taraması. $paths: dosya/klasör/kalıp (kök göreli; boş = tüm kaynaklar). Döner: ['files' => [yol => [bulgular]], 'scanned' => n, 'total' => m].
 */
function i18nt_unwrapped(array $paths = [], bool $tools = false): array
{
    $files = i18nt_resolve_paths($paths, $tools); $res = []; $total = 0; $scanned = 0;
    foreach ($files['php'] as $f) {
        $scanned++; $rel = i18nt_rel($f); $r = i18nt_unwrapped_php((string)@file_get_contents($f), $rel);
        usort($r, fn($a, $b) => $a['line'] <=> $b['line']); if ($r) { $res[$rel] = $r; $total += count($r); }
    }
    foreach ($files['js'] as $f) {
        $scanned++; $rel = i18nt_rel($f); $r = i18nt_unwrapped_js((string)@file_get_contents($f), $rel);
        if ($r) { $res[$rel] = $r; $total += count($r); }
    }
    uasort($res, fn($a, $b) => count($b) <=> count($a));
    return ['files' => $res, 'scanned' => $scanned, 'total' => $total];
}
