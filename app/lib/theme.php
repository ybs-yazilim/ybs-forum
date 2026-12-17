<?php
declare(strict_types=1);
/**
 * TEMA SİSTEMİ — hazır temalar + yönetimde düzenlenen renk paleti + ziyaretçi/üye tema seçici.
 *
 * MİMARİ
 *  - Tablo `themes` (db/schema.sql): slug, başlık, yerleşik/etkin/sıra, mod (light|dark → CSS color-scheme), vars (JSON: değişken → değer).
 *    Yerleşik üç tema ilk kullanımda kendiliğinden eklenir: «Okyanus» (okyanus, varsayılan), «Gece» (dark, koyu), «Zümrüt» (zumrut).
 *    NOT: koyu yerleşik temanın adresi (slug) bilerek `dark`tır: eski `:root[data-theme=dark]` kuralları (hesap/arama/üye CSS, auth.js) ona uygulanmaya devam eder.
 *  - `/tema.css` (routes_x_tema.php, ayrıca public/index.php'de oturumsuz hızlı yol): etkin temaların TAMAMINI üretir — varsayılan tema `:root{…}`,
 *    diğerleri `:root[data-theme="slug"]{…}` — ardından «Ek CSS». ETag + imzalı sürüm (`?v=`), uzun önbellek. Her tema BÜTÜN değişkenleri yazar (kalıtım yok).
 *  - Seçim: üye tercihi user_prefs.theme → çerez ybsf_theme → tarayıcı belleği (localStorage ybsf-theme) → (isteğe bağlı) işletim sistemi koyu tercihi → varsayılan tema.
 *    Ziyaretçi sayfa önbelleği temadan bağımsızdır: seçim istemcide, <html data-theme> için baştaki betik (yanıp sönme yok). Giriş yapmış üyede özniteliği sunucu da basar.
 *  - <html data-mode="light|dark"> temanın modudur: temaya özgü olmayan koyu/açık ayrımı için `:root[data-mode=dark]` kullanın (renkler için değişken kullanın!).
 *
 * DEĞİŞKENLER (hepsi düzenlenebilir): theme_var_defs(). Türetilmiş durum renkleri (--ok-bg, --err-fg …) forum.css'te color-mix ile hesaplanır; formüller
 * theme_derived_defs() ile AYNIDIR (kontrast denetimi bunu kullanır; tools/tema_test.php iki yerin eşitliğini sınar).
 *
 * GÜVENLİK: değişken adları ve değerleri beyaz listeyle doğrulanır (renk #rrggbb, ölçüler aralıklı, yazı tipi yalnız güvenli yığın anahtarı, gölge katı dilbilgisi);
 * «Ek CSS» kaydedilirken ve basılırken denetlenir (theme_css_check): <, @import, expression(, javascript:, dış url(…), // , kaçışla gizlenmiş biçimler reddedilir; en çok 20 KB.
 * Ayar anahtarları: theme_default, theme_user_choice, theme_follow_os, theme_extra_css.
 */

const THEME_MAX = 30;                 // en çok tema sayısı
const THEME_CSS_MAX = 20480;          // «Ek CSS» en çok bayt
const THEME_CSS_REV = 1;              // CSS üretim biçimi değişince artırılır (önbellek sürümüne girer)

// ================================================================ 1) değişken tanımları
function theme_fonts(): array
{
    return [
        'poppins' => [N_('Poppins / Segoe UI (varsayılan)'), "'Poppins','Segoe UI',-apple-system,BlinkMacSystemFont,Arial,sans-serif"],
        'system'  => [N_('Sistem yazı tipi'), "system-ui,-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,'Noto Sans',sans-serif"],
        'serif'   => [N_('Serif (Georgia)'), "Georgia,'Iowan Old Style','Palatino Linotype',Palatino,'Times New Roman',serif"],
        'mono'    => [N_('Mono (kod görünümü)'), "ui-monospace,SFMono-Regular,Menlo,Consolas,'Liberation Mono',monospace"],
    ];
}
function theme_shadows(): array
{
    return [
        'none'   => [N_('Yok'), 'none'],
        'soft'   => [N_('Hafif'), '0 1px 2px rgba(18,40,64,.07),0 3px 10px rgba(18,40,64,.04)'],
        'medium' => [N_('Orta'), '0 2px 4px rgba(18,40,64,.10),0 8px 22px rgba(18,40,64,.10)'],
        'strong' => [N_('Belirgin'), '0 4px 10px rgba(18,40,64,.16),0 16px 38px rgba(18,40,64,.18)'],
        'night'  => [N_('Koyu tema (derin)'), '0 1px 2px rgba(0,0,0,.45),0 6px 18px rgba(0,0,0,.35)'],
    ];
}
function theme_groups(): array
{
    return ['yuzey' => N_('Yüzeyler'), 'yazi' => N_('Yazı'), 'ton' => N_('Ton ailesi'), 'vurgu' => N_('Vurgu'), 'dugme' => N_('Düğme'), 'durum' => N_('Durum renkleri'), 'baslik' => N_('Üst başlık ve alt bilgi'), 'bicim' => N_('Biçim')];
}
/** Düzenlenebilir değişkenler: ad => [type color|px|font|shadow, label, group, hint, (px için min,max,dec)]. Sıra = CSS çıktısı ve editör sırası. */
function theme_var_defs(): array
{
    static $d = null; if ($d !== null) return $d;
    $c = fn(string $label, string $group, string $hint = '') => ['type' => 'color', 'label' => $label, 'group' => $group, 'hint' => $hint];
    $p = fn(string $label, int $min, int $max, bool $dec = false, string $hint = '') => ['type' => 'px', 'label' => $label, 'group' => 'bicim', 'hint' => $hint, 'min' => $min, 'max' => $max, 'dec' => $dec];
    return $d = [
        '--page'     => $c(N_('Sayfa arka planı'), 'yuzey', N_('Sayfanın en dış rengi.')),
        '--card'     => $c(N_('Kart yüzeyi'), 'yuzey', N_('Kutu, mesaj ve pencere zemini.')),
        '--card2'    => $c(N_('İkincil yüzey'), 'yuzey', N_('Üye sütunu, tablo başlığı, alt şeritler.')),
        '--line'     => $c(N_('Çizgi'), 'yuzey', N_('Kutu ve form kenarlıkları.')),
        '--line2'    => $c(N_('İnce çizgi'), 'yuzey', N_('Satır ayırıcıları.')),
        '--text'     => $c(N_('Ana yazı'), 'yazi', N_('Metinlerin ana rengi.')),
        '--muted'    => $c(N_('Soluk yazı'), 'yazi', N_('Tarih, açıklama ve ikincil bilgiler.')),
        '--link'     => $c(N_('Bağlantı'), 'yazi', N_('Metin içindeki bağlantılar.')),
        '--head'     => $c(N_('Başlık metni'), 'yazi', N_('Kutu başlıkları, seçili sekme ve bölüm başlıkları.')),
        '--c1'       => $c(N_('Ton 1 — yumuşak yüzey'), 'ton', N_('Başlık şeritleri, üzerine gelince ve okunmamış satırlar.')),
        '--c2'       => $c(N_('Ton 2 — kenarlık'), 'ton', N_('Ton 1 üzerindeki çizgiler.')),
        '--c3'       => $c(N_('Ton 3 — canlı orta ton'), 'ton', N_('Odak halkası, ilerleme çubuğu, bilgi kutusu.')),
        '--c4'       => $c(N_('Ton 4 — başlık ve bağlantı'), 'ton', N_('Forum ve konu adları, bağlantılar; açık temalarda sekme çubuklarının zemini (beyaz yazı ile).')),
        '--c5'       => $c(N_('Ton 5 — koyu yüzey'), 'ton', N_('Koyu temalarda sekme/araç çubuklarının zemini: koyu bir ton olmalı (açık yazı ile).')),
        '--c6'       => $c(N_('Ton 6 — en derin ton'), 'ton'),
        '--accent'   => $c(N_('Vurgu rengi'), 'vurgu', N_('Sabit konu, rozet, okunmamış forum simgesi, ikincil düğme.')),
        '--accent-d' => $c(N_('Koyu vurgu'), 'vurgu', N_('Vurgu kenarlığı ve üzerine gelme.')),
        '--on-accent' => $c(N_('Vurgu üzerindeki yazı'), 'vurgu'),
        '--btn'      => $c(N_('Düğme rengi'), 'dugme', N_('Ana düğmelerin zemini.')),
        '--btn-d'    => $c(N_('Düğme (üzerine gelince)'), 'dugme'),
        '--on-btn'   => $c(N_('Düğme yazısı'), 'dugme'),
        '--ok'       => $c(N_('Başarı'), 'durum'),
        '--err'      => $c(N_('Hata'), 'durum'),
        '--on-err'   => $c(N_('Hata düğmesi yazısı'), 'durum'),
        '--warn'     => $c(N_('Uyarı'), 'durum'),
        '--hdr1'     => $c(N_('Başlık degradesi (üst)'), 'baslik'),
        '--hdr2'     => $c(N_('Başlık degradesi (alt)'), 'baslik', N_('Alt bilgi ve yönetim şeridi de bu rengi kullanır.')),
        '--hdr-text' => $c(N_('Başlık yazısı'), 'baslik'),
        '--hdr-muted' => $c(N_('Başlık ikincil yazısı'), 'baslik'),
        '--radius'   => $p(N_('Köşe yuvarlaklığı'), 0, 24),
        '--shadow'   => ['type' => 'shadow', 'label' => N_('Kutu gölgesi'), 'group' => 'bicim', 'hint' => ''],
        '--wrapw'    => $p(N_('İçerik genişliği'), 960, 1600, false, N_('Sayfanın en geniş hâli (piksel).')),
        '--sidew'    => $p(N_('Yan sütun genişliği'), 200, 360),
        '--fsize'    => $p(N_('Temel yazı boyutu'), 12, 18, true, N_('Tüm yazı boyutları buna oranlıdır.')),
        '--font'     => ['type' => 'font', 'label' => N_('Yazı tipi ailesi'), 'group' => 'bicim', 'hint' => N_('Yalnız güvenli sistem yığınları; harici yazı tipi yüklenmez.')],
    ];
}
/** Türetilmiş durum renkleri: ad => [taban değişkenin yüzdesi, taban, karıştırılan]. forum.css :root içindeki color-mix(in srgb, …) ile BİREBİR aynı olmalıdır. */
function theme_derived_defs(): array
{
    return [
        'ok-bg' => [13, '--ok', '--card'], 'ok-bd' => [38, '--ok', '--card'], 'ok-fg' => [60, '--ok', '--text'],
        'err-bg' => [12, '--err', '--card'], 'err-bd' => [36, '--err', '--card'], 'err-fg' => [66, '--err', '--text'],
        'warn-bg' => [14, '--warn', '--card'], 'warn-bd' => [40, '--warn', '--card'], 'warn-fg' => [42, '--warn', '--text'],
        'info-bg' => [12, '--c3', '--card'], 'info-bd' => [38, '--c3', '--card'], 'info-fg' => [70, '--c4', '--text'],
        'accent-fg' => [62, '--accent-d', '--text'],
    ];
}
/** WCAG AA çiftleri: [etiket, ön plan, arka plan, en az oran]. Ön/arka ad: değişken (--x) ya da türetilmiş ad (ok-fg…). */
function theme_contrast_pairs(): array
{
    $t = 4.5;
    return [
        [N_('Ana yazı / sayfa'), '--text', '--page', $t], [N_('Ana yazı / kart'), '--text', '--card', $t], [N_('Ana yazı / ikincil yüzey'), '--text', '--card2', $t], [N_('Ana yazı / ton 1'), '--text', '--c1', $t],
        [N_('Soluk yazı / sayfa'), '--muted', '--page', $t], [N_('Soluk yazı / kart'), '--muted', '--card', $t], [N_('Soluk yazı / ikincil yüzey'), '--muted', '--card2', $t], [N_('Soluk yazı / ton 1'), '--muted', '--c1', $t],
        [N_('Bağlantı / sayfa'), '--link', '--page', $t], [N_('Bağlantı / kart'), '--link', '--card', $t], [N_('Bağlantı / ikincil yüzey'), '--link', '--card2', $t], [N_('Bağlantı / ton 1'), '--link', '--c1', $t],
        [N_('Ton 4 / kart'), '--c4', '--card', $t], [N_('Ton 4 / ikincil yüzey'), '--c4', '--card2', $t], [N_('Ton 4 / ton 1'), '--c4', '--c1', $t], [N_('Ton 4 / sayfa'), '--c4', '--page', $t],
        [N_('Başlık metni / kart'), '--head', '--card', $t], [N_('Başlık metni / ton 1'), '--head', '--c1', $t], [N_('Başlık metni / ikincil yüzey'), '--head', '--card2', $t],
        [N_('Başlık yazısı / üst renk'), '--hdr-text', '--hdr1', $t], [N_('Başlık yazısı / alt renk'), '--hdr-text', '--hdr2', $t],
        [N_('Başlık ikincil yazı / üst renk'), '--hdr-muted', '--hdr1', $t], [N_('Başlık ikincil yazı / alt renk'), '--hdr-muted', '--hdr2', $t],
        [N_('Düğme yazısı / düğme'), '--on-btn', '--btn', $t], [N_('Düğme yazısı / düğme (üzerine gelince)'), '--on-btn', '--btn-d', $t],
        [N_('Vurgu yazısı / vurgu'), '--on-accent', '--accent', $t], [N_('Vurgu yazısı / koyu vurgu'), '--on-accent', '--accent-d', $t], [N_('Vurgu yazısı (metin) / kart'), 'accent-fg', '--card', $t],
        [N_('Hata düğmesi yazısı / hata'), '--on-err', '--err', $t], [N_('Hata / kart'), '--err', '--card', $t],
        [N_('Başarı kutusu'), 'ok-fg', 'ok-bg', $t], [N_('Hata kutusu'), 'err-fg', 'err-bg', $t], [N_('Uyarı kutusu'), 'warn-fg', 'warn-bg', $t], [N_('Bilgi kutusu'), 'info-fg', 'info-bg', $t],
    ];
}

// ================================================================ 2) yerleşik temalar
/** Okyanus = projenin ilk (mavi) görünümü; kontrast için yalnız bağlantı/ton 4/soluk yazı biraz koyulaştırıldı (WCAG AA). */
function theme_builtin(): array
{
    static $b = null; if ($b !== null) return $b;
    $oky = [
        '--page' => '#ebedf0', '--card' => '#ffffff', '--card2' => '#f7f9fb', '--line' => '#dde3e9', '--line2' => '#ebf0f4',
        '--text' => '#1c2733', '--muted' => '#5d6a77', '--link' => '#1f69a6', '--head' => '#185886',
        '--c1' => '#edf6fd', '--c2' => '#bcdef5', '--c3' => '#47a7eb', '--c4' => '#1f69a6', '--c5' => '#185886', '--c6' => '#0f4268',
        '--accent' => '#f0a030', '--accent-d' => '#c97c0c', '--on-accent' => '#1f1300',
        '--btn' => '#2577b1', '--btn-d' => '#185886', '--on-btn' => '#ffffff',
        '--ok' => '#16a34a', '--err' => '#c62828', '--on-err' => '#ffffff', '--warn' => '#f0a030',
        '--hdr1' => '#185886', '--hdr2' => '#0f4268', '--hdr-text' => '#e6f1fb', '--hdr-muted' => '#cfe4f6',
        '--radius' => '6px', '--shadow' => '0 1px 2px rgba(18,40,64,.07),0 3px 10px rgba(18,40,64,.04)', '--wrapw' => '1240px', '--sidew' => '272px', '--fsize' => '14px', '--font' => 'poppins',
    ];
    $gece = [
        '--page' => '#0b111a', '--card' => '#141c28', '--card2' => '#1b2535', '--line' => '#2c3a50', '--line2' => '#222f43',
        '--text' => '#e8eef6', '--muted' => '#9eadc0', '--link' => '#7cb8f5', '--head' => '#b3d8fb',
        '--c1' => '#1d293c', '--c2' => '#33445f', '--c3' => '#5aa4e8', '--c4' => '#82bef7', '--c5' => '#1c3658', '--c6' => '#0a1522',
        '--accent' => '#f2b04a', '--accent-d' => '#e09a2c', '--on-accent' => '#2a1700',
        '--btn' => '#2b78c6', '--btn-d' => '#1f5fa8', '--on-btn' => '#ffffff',
        '--ok' => '#5ee08f', '--err' => '#ff8f86', '--on-err' => '#2a0c0a', '--warn' => '#f5b04c',
        '--hdr1' => '#1b2a45', '--hdr2' => '#131f35', '--hdr-text' => '#eaf1fa', '--hdr-muted' => '#b4c3d6',
        '--radius' => '8px', '--shadow' => '0 1px 2px rgba(0,0,0,.45),0 6px 18px rgba(0,0,0,.35)', '--wrapw' => '1240px', '--sidew' => '272px', '--fsize' => '14px', '--font' => 'poppins',
    ];
    $zum = [
        '--page' => '#eef3f0', '--card' => '#ffffff', '--card2' => '#f6faf8', '--line' => '#d6e2dc', '--line2' => '#e6eeea',
        '--text' => '#16241f', '--muted' => '#566860', '--link' => '#0a7a62', '--head' => '#0b5f4e',
        '--c1' => '#e7f5ef', '--c2' => '#b5e0cf', '--c3' => '#2fb38f', '--c4' => '#0a7a62', '--c5' => '#0b5f4e', '--c6' => '#08463a',
        '--accent' => '#f07c3e', '--accent-d' => '#d9692a', '--on-accent' => '#2a1000',
        '--btn' => '#0c7d66', '--btn-d' => '#08604d', '--on-btn' => '#ffffff',
        '--ok' => '#1b8a4a', '--err' => '#c2362f', '--on-err' => '#ffffff', '--warn' => '#e09420',
        '--hdr1' => '#0e6b5a', '--hdr2' => '#094a3f', '--hdr-text' => '#effaf5', '--hdr-muted' => '#bfe5d8',
        '--radius' => '10px', '--shadow' => '0 1px 2px rgba(11,60,48,.08),0 4px 14px rgba(11,60,48,.07)', '--wrapw' => '1240px', '--sidew' => '272px', '--fsize' => '14px', '--font' => 'poppins',
    ];
    return $b = [
        'okyanus' => ['baslik' => N_('Okyanus'), 'mod' => 'light', 'sira' => 1, 'vars' => $oky],
        'dark'    => ['baslik' => N_('Gece'), 'mod' => 'dark', 'sira' => 2, 'vars' => $gece],
        'zumrut'  => ['baslik' => N_('Zümrüt'), 'mod' => 'light', 'sira' => 3, 'vars' => $zum],
    ];
}
/** Eksik değişkenleri tamamlar → TAM küme: yerleşik temada kendi fabrika değerleriyle, özel temada modun yerleşik temasıyla (açık → Okyanus, koyu → Gece). */
function theme_vars_full(array $vars, string $mod = 'light', ?string $slug = null): array
{
    $b = theme_builtin(); $base = ($slug !== null && isset($b[$slug])) ? $b[$slug]['vars'] : $b[$mod === 'dark' ? 'dark' : 'okyanus']['vars']; $out = [];
    foreach (theme_var_defs() as $k => $_) $out[$k] = $vars[$k] ?? $base[$k];
    return $out;
}

// ================================================================ 3) doğrulama
function theme_ctl($s): bool { return !is_string($s) || preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', $s) === 1; }      // NUL/denetim karakteri içeren değer (trim bunları silerdi)
function theme_color_norm($s): ?string
{
    if (theme_ctl($s)) return null; $s = strtolower(trim($s));
    if (preg_match('~^#([0-9a-f])([0-9a-f])([0-9a-f])$~', $s, $m)) return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
    return preg_match('~^#[0-9a-f]{6}$~', $s) ? $s : null;
}
function theme_px_norm($s, int $min, int $max, bool $dec = false): ?string
{
    if (is_int($s) || is_float($s)) $s = (string)$s;
    if (theme_ctl($s)) return null;
    $s = strtolower(trim($s));
    if (!preg_match('~^(\d{1,4}(?:\.\d{1,2})?)(?:px)?$~', $s, $m)) return null;
    $n = (float)$m[1];
    if ($n < $min || $n > $max || (!$dec && floor($n) !== $n)) return null;
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') . 'px';
}
/** Gölge: 'none' ya da en çok 4 katman «[inset ]x y [bulanıklık [yayılma]] renk» (renk #hex ya da rgb()/rgba()). */
function theme_shadow_norm($s): ?string
{
    if (theme_ctl($s)) return null;
    $s = trim((string)preg_replace('~\s+~', ' ', $s));
    if ($s === '' || strlen($s) > 220) return null;
    if (strtolower($s) === 'none') return 'none';
    $len = '-?\d{1,3}(?:\.\d{1,2})?(?:px)?';
    $col = '(?:#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d{1,3}|1\.0{1,3})\s*)?\))';
    $layer = '(?:inset )?' . $len . ' ' . $len . '(?: ' . $len . '){0,2} ' . $col;
    return preg_match('~^' . $layer . '(?:\s*,\s*' . $layer . '){0,3}$~', $s) ? $s : null;
}
function theme_font_norm($s): ?string { return is_string($s) && !theme_ctl($s) && isset(theme_fonts()[$s]) ? $s : null; }
/**
 * Ham değişken kümesini doğrular. Döner ['vars' => temiz, 'errors' => [ileti…]]. $strict: tanımsız ad hata sayılır (içe aktarma);
 * değilse sessizce atlanır (form/veritabanı).
 */
function theme_vars_check(array $in, bool $strict = false): array
{
    $defs = theme_var_defs(); $out = []; $err = [];
    foreach ($in as $k => $v) {
        if (!is_string($k) || !isset($defs[$k])) { if ($strict) $err[] = __('Bilinmeyen değişken: {ad}', ['ad' => mb_substr((string)$k, 0, 40)]); continue; }
        $d = $defs[$k];
        $n = match ($d['type']) {
            'color' => theme_color_norm($v), 'px' => theme_px_norm($v, (int)$d['min'], (int)$d['max'], (bool)($d['dec'] ?? false)),
            'font' => theme_font_norm($v), 'shadow' => theme_shadow_norm($v), default => null,
        };
        if ($n === null) $err[] = __('{ad}: geçersiz değer.', ['ad' => __($d['label'])]); else $out[$k] = $n;
    }
    return ['vars' => $out, 'errors' => $err];
}
function theme_slug_ok(string $s): bool { return (bool)preg_match('~^[a-z0-9][a-z0-9-]{0,38}$~D', $s); }
function theme_title_clean(string $s): string { return mb_substr(trim((string)preg_replace('~[\x00-\x1F\x7F<>]+~u', ' ', $s)), 0, 60); }

// ================================================================ 4) renk matematiği + kontrast (JavaScript'teki aynı formüller: public/assets/tema-edit.js)
function theme_rgb(string $hex): array { $h = ltrim($hex, '#'); return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]; }
function theme_hex(array $c): string { return sprintf('#%02x%02x%02x', $c[0], $c[1], $c[2]); }
function theme_lum(array $c): float
{
    $f = function (int $v): float { $x = $v / 255; return $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4; };
    return 0.2126 * $f($c[0]) + 0.7152 * $f($c[1]) + 0.0722 * $f($c[2]);
}
function theme_ratio(array $a, array $b): float
{
    $l1 = theme_lum($a); $l2 = theme_lum($b); if ($l1 < $l2) { [$l1, $l2] = [$l2, $l1]; }
    return ($l1 + 0.05) / ($l2 + 0.05);
}
/** color-mix(in srgb, A p%, B) */
function theme_mix(array $a, float $p, array $b): array { return [(int)round($a[0] * $p / 100 + $b[0] * (100 - $p) / 100), (int)round($a[1] * $p / 100 + $b[1] * (100 - $p) / 100), (int)round($a[2] * $p / 100 + $b[2] * (100 - $p) / 100)]; }
/** Türetilmiş renkler (hex): ad => '#rrggbb' (adlar theme_derived_defs()). */
function theme_derived(array $full): array
{
    $o = [];
    foreach (theme_derived_defs() as $name => [$p, $a, $b]) $o[$name] = theme_hex(theme_mix(theme_rgb($full[$a]), $p, theme_rgb($full[$b])));
    return $o;
}
/** Kontrast raporu: [['label','fg','bg','ratio','min','ok'], …] (TAM değişken kümesi verilir). */
function theme_contrast_report(array $full): array
{
    $der = theme_derived($full); $col = fn(string $k) => $k[0] === '-' ? $full[$k] : $der[$k]; $r = [];
    foreach (theme_contrast_pairs() as [$label, $fg, $bg, $min]) {
        $ratio = theme_ratio(theme_rgb($col($fg)), theme_rgb($col($bg)));
        $r[] = ['label' => $label, 'fg' => $col($fg), 'bg' => $col($bg), 'ratio' => round($ratio, 2), 'min' => $min, 'ok' => $ratio >= $min];
    }
    return $r;
}
function theme_contrast_fails(array $full): array { return array_values(array_filter(theme_contrast_report($full), fn($x) => !$x['ok'])); }

// ================================================================ 5) veritabanı
const THEME_TABLE_SQL = "CREATE TABLE IF NOT EXISTS themes (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  slug VARCHAR(40) NOT NULL,
  baslik VARCHAR(80) NOT NULL,
  yerlesik TINYINT(1) NOT NULL DEFAULT 0,
  etkin TINYINT(1) NOT NULL DEFAULT 1,
  sira INT NOT NULL DEFAULT 0,
  `mod` VARCHAR(5) NOT NULL DEFAULT 'light',
  vars MEDIUMTEXT NOT NULL,
  olusturma INT UNSIGNED NOT NULL DEFAULT 0,
  guncelleme INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_slug (slug),
  KEY ix_etkin (etkin, sira)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
function theme_install(): void { db()->exec(THEME_TABLE_SQL); }
/** Yerleşik temaları (yoksa) ekler; olanlara dokunmaz. */
function theme_seed(): void
{
    $now = time();
    foreach (theme_builtin() as $slug => $b) {
        try { if (!(int)val('SELECT COUNT(*) FROM themes WHERE slug=?', [$slug])) q('INSERT INTO themes (slug,baslik,yerlesik,etkin,sira,`mod`,vars,olusturma,guncelleme) VALUES (?,?,1,1,?,?,?,?,?)', [$slug, $b['baslik'], $b['sira'], $b['mod'], '{}', $now, $now]); }       // yerleşik tema yalnız YAPILAN DEĞİŞİKLİKLERİ (fabrikadan farkı) saklar: fabrika değerleri güncellenince değiştirilmemiş temalara kendiliğinden yansır
        catch (PDOException $e) { if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e; }
    }
}
function theme_cache_reset(): void { unset($GLOBALS['YBS_THEMES']); }
/** Tüm temalar (sıralı): satır + ayrıştırılmış 'vars' (yalnız geçerli değerler) + 'vars_json'. Tablo/veritabanı yoksa bellekteki yerleşikler döner (site yine temalı açılır). */
function theme_all(): array
{
    if (isset($GLOBALS['YBS_THEMES'])) return $GLOBALS['YBS_THEMES'];
    $sql = 'SELECT id,slug,baslik,yerlesik,etkin,sira,`mod`,vars,olusturma,guncelleme FROM themes ORDER BY sira,id'; $rows = [];
    try { $rows = all($sql); }
    catch (Throwable) { try { theme_install(); $rows = all($sql); } catch (Throwable) { $rows = []; } }
    if (!$rows) { try { theme_seed(); $rows = all($sql); } catch (Throwable) { $rows = []; } }
    $out = [];
    foreach ($rows as $r) {
        if (!theme_slug_ok((string)$r['slug'])) continue;              // savunma: CSS seçicisine/HTML özniteliğine yalnız doğrulanmış slug girer
        $v = json_decode((string)$r['vars'], true); $v = is_array($v) ? theme_vars_check($v)['vars'] : []; $mod = $r['mod'] === 'dark' ? 'dark' : 'light';
        $out[] = ['id' => (int)$r['id'], 'slug' => (string)$r['slug'], 'baslik' => (string)$r['baslik'], 'yerlesik' => (int)$r['yerlesik'], 'etkin' => (int)$r['etkin'], 'sira' => (int)$r['sira'],
            'mod' => $mod, 'vars' => $v, 'full' => theme_vars_full($v, $mod, $r['yerlesik'] ? (string)$r['slug'] : null), 'vars_json' => (string)$r['vars'], 'olusturma' => (int)$r['olusturma'], 'guncelleme' => (int)$r['guncelleme']];
    }
    if (!$out) { $i = 0; foreach (theme_builtin() as $slug => $b) $out[] = ['id' => -(++$i), 'slug' => $slug, 'baslik' => $b['baslik'], 'yerlesik' => 1, 'etkin' => 1, 'sira' => $b['sira'], 'mod' => $b['mod'], 'vars' => [], 'full' => $b['vars'], 'vars_json' => '', 'olusturma' => 0, 'guncelleme' => 0]; }
    return $GLOBALS['YBS_THEMES'] = $out;
}
function theme_enabled_list(): array { return array_values(array_filter(theme_all(), fn($r) => $r['etkin'] === 1)); }
function theme_enabled_map(): array { $m = []; foreach (theme_enabled_list() as $r) $m[$r['slug']] = $r; return $m; }
function theme_by_id(int $id): ?array { foreach (theme_all() as $r) if ($r['id'] === $id) return $r; return null; }
function theme_by_slug(string $slug): ?array { foreach (theme_all() as $r) if ($r['slug'] === $slug) return $r; return null; }
function theme_default_slug(): string
{
    $en = theme_enabled_map(); $d = (string)setting('theme_default', 'okyanus');
    if (isset($en[$d])) return $d;
    return $en ? (string)array_key_first($en) : 'okyanus';
}
function theme_title(array $r): string { return $r['yerlesik'] ? __($r['baslik']) : $r['baslik']; }
/** Ayar şeması için seçenekler (slug => ad). setting()/__() ÇAĞIRMAZ: ayar şeması setting() içinden kurulur (özyineleme olmasın); hata verirse yerleşik adlar. */
function theme_option_labels(): array
{
    static $o = null; if ($o !== null) return $o;
    $o = [];
    try { foreach (all('SELECT slug,baslik FROM themes WHERE etkin=1 ORDER BY sira,id') as $r) $o[(string)$r['slug']] = (string)$r['baslik']; } catch (Throwable) {}
    if (!$o) foreach (theme_builtin() as $s => $b) $o[$s] = $b['baslik'];
    return $o;
}

// ================================================================ 6) CSS üretimi
/** Tek temanın CSS bloğu (seçici verilir). */
function theme_css_block(string $selector, array $full, string $mod): string
{
    $o = $selector . '{color-scheme:' . ($mod === 'dark' ? 'dark' : 'light') . ';';
    foreach (theme_var_defs() as $name => $d) {
        $v = $full[$name];
        if ($d['type'] === 'font') $v = theme_fonts()[$v][1] ?? theme_fonts()['poppins'][1];
        $o .= $name . ':' . $v . ';';
    }
    return $o . "}\n";
}
function theme_extra_css(): string { return trim((string)setting('theme_extra_css', '')); }
/** /tema.css içeriği: varsayılan tema :root, diğer etkinler [data-theme], sonra Ek CSS (her çıktıda yeniden denetlenir; geçersizse hiç basılmaz). */
function theme_build_css(): string
{
    $def = theme_default_slug(); $css = "/* YBS Forum temaları — kendiliğinden üretilir (Yönetim → Görünüm → Temalar). Elle düzenlemeyin. */\n"; $rest = '';
    foreach (theme_enabled_list() as $r) {
        $full = $r['full'];
        if ($r['slug'] === $def) $css .= '/* ' . $r['slug'] . " (varsayılan) */\n" . theme_css_block(':root', $full, $r['mod']);          // i18n-ok
        else $rest .= '/* ' . $r['slug'] . " */\n" . theme_css_block(':root[data-theme="' . $r['slug'] . '"]', $full, $r['mod']);
    }
    $css .= $rest;
    $ex = theme_extra_css();
    if ($ex !== '') { $c = theme_css_check($ex); if ($c['ok']) $css .= "/* Ek CSS */\n" . $c['css'] . "\n"; }
    return $css;
}
function theme_secret(): string { return function_exists('app_secret') ? app_secret() : md5((string)cfg('dsn') . (string)cfg('dbname')); }
/** Sürüm imzası (12 hex): temaların/varsayılanın/Ek CSS'in içeriğine bağlıdır — hangi yoldan değişirse değişsin kendiliğinden yenilenir. */
function theme_version(): string
{
    $p = [];
    foreach (theme_enabled_list() as $r) $p[] = $r['id'] . '|' . $r['slug'] . '|' . $r['mod'] . '|' . $r['sira'] . '|' . md5($r['vars_json'] !== '' ? $r['vars_json'] : json_encode($r['vars']));
    $code = md5(THEME_CSS_REV . json_encode(theme_builtin()) . implode(',', array_keys(theme_var_defs())));          // fabrika değerleri / değişken listesi değişince sürüm de değişir
    return substr(hash_hmac('sha256', 'tema:' . $code . implode(';', $p) . '#' . theme_default_slug() . '#' . md5(theme_extra_css()), theme_secret()), 0, 12);
}
/** Derlenmiş CSS'i storage/cache/tema-<sürüm>.css olarak tutar. */
function theme_css_cached(string $ver): string
{
    $dir = (string)cfg('storage') . '/cache'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $f = $dir . '/tema-' . $ver . '.css';
    if (is_file($f) && ($c = @file_get_contents($f)) !== false && $c !== '') return $c;
    $css = theme_build_css();
    $tmp = $f . '.' . getmypid();
    if (@file_put_contents($tmp, $css) !== false) { @rename($tmp, $f); foreach (glob($dir . '/tema-*.css') ?: [] as $old) if ($old !== $f) @unlink($old); }
    return $css;
}
/** /tema.css yanıtı (oturumsuz çalışabilir). */
function theme_serve_css(): void
{
    if (function_exists('header_remove') && !headers_sent()) header_remove('Set-Cookie');          // yönlendiricide oturum açıldıysa çerez yazılmasın (ziyaretçi sayfa önbelleği bozulmasın)
    $ver = theme_version(); $etag = '"' . $ver . '"';
    header('Content-Type: text/css; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('ETag: ' . $etag); header('Vary: Accept-Encoding');
    $long = ($_GET['v'] ?? '') === $ver;           // imzalı sürüm eşleşiyorsa 1 yıl (sürüm değişince adres değişir); değilse kısa
    header('Cache-Control: ' . ($long ? 'public, max-age=31536000, immutable' : 'public, max-age=300, must-revalidate'));
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + ($long ? 31536000 : 300)) . ' GMT');          // Expires verilince Apache mod_expires (text/css → 7 gün) Cache-Control'e ikinci max-age eklemez
    foreach (explode(',', (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) as $inm) {          // Apache mod_deflate ETag'e «-gzip» ekler: sıkıştırılmış yanıtın ETag'iyle gelen koşullu istek de 304 alsın
        if (preg_replace('~^(?:W/)?"(.*?)(?:-(?:gzip|br|deflate))?"$~', '$1', trim($inm)) === $ver) { http_response_code(304); return; }
    }
    echo theme_css_cached($ver);
}

// ================================================================ 7) «Ek CSS» denetimi
/**
 * Ek CSS'i denetler. Döner ['ok' => bool, 'css' => temizlenmiş metin, 'errors' => [ileti…]]. Reddedilenler: > 20 KB, denetim karakteri, `<` (HTML'e kaçış), @import, expression(,
 * javascript:/vbscript:, behavior/-moz-binding, `://` ve `//` (dış adres), site içi olmayan url(…) (yalnız /yol, göreli yol ya da data:image/png|gif|jpeg|webp), kapanmamış yorum, dengesiz süslü parantez.
 * Kontrol, CSS kaçışları (\75 rl( gibi) ÇÖZÜLMÜŞ ve yorumlar atılmış kopya üzerinde yapılır.
 */
function theme_css_check(string $css): array
{
    $e = []; if (preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', $css)) $e[] = __('Denetim karakteri içeremez.');      // NUL/denetim karakteri: kırpmadan ÖNCE (trim NUL'u siler)
    $css = trim(str_replace(["\r\n", "\r", "\xEF\xBB\xBF"], ["\n", "\n", ''], $css), " \t\n");
    if (strlen($css) > THEME_CSS_MAX) $e[] = __('Ek CSS en çok {kb} KB olabilir.', ['kb' => (string)(THEME_CSS_MAX / 1024)]);
    if (!mb_check_encoding($css, 'UTF-8')) $e[] = __('Geçerli UTF-8 metin olmalı.');
    if ($e) return ['ok' => false, 'css' => '', 'errors' => $e];
    $bail = ['ok' => false, 'css' => '', 'errors' => [__('Ek CSS denetlenemedi: çok karmaşık ya da bozuk.')]];       // desen motoru hata verirse (null) denetim ATLANMAZ: reddedilir (fail-closed)
    $n = preg_replace('~/\*.*?\*/~s', ' ', $css); if ($n === null) return $bail;
    if (str_contains($n, '/*')) $e[] = __('Kapanmamış yorum (/*) var.');
    $n = preg_replace_callback('~\\\\([0-9a-fA-F]{1,6})\s?|\\\\(.)~su', function ($m) { if (($m[1] ?? '') !== '') { $cp = hexdec($m[1]); return $cp > 0 && $cp < 128 ? chr($cp) : '?'; } return $m[2]; }, $n); if ($n === null) return $bail;
    $n = preg_replace('~\s+~', ' ', $n); if ($n === null) return $bail; $n = strtolower($n);
    $z = str_replace(' ', '', $n);
    if (str_contains($css, '<')) $e[] = __('“<” karakteri kullanılamaz (yorumların içinde bile).');
    if (str_contains($z, '@import')) $e[] = __('@import kullanılamaz.');
    if (str_contains($z, 'expression(')) $e[] = __('expression() kullanılamaz.');
    if (str_contains($z, 'javascript:') || str_contains($z, 'vbscript:')) $e[] = __('javascript: / vbscript: kullanılamaz.');
    if (str_contains($z, 'behavior:') || str_contains($z, '-moz-binding')) $e[] = __('behavior / -moz-binding kullanılamaz.');
    if (str_contains($n, '://') || str_contains($n, '//')) $e[] = __('Dış adres ve çift eğik çizgi (//) kullanılamaz.');
    // url(…) bağımsız değişkenleri: düzenli ifade yerine doğrusal tarama (büyük/bozuk girdide geri izleme sınırı aşılıp denetimin ATLANMASI olmasın)
    for ($off = 0; ($p = strpos($n, 'url(', $off)) !== false; $off = $q + 1) {
        $q = strpos($n, ')', $p + 4);
        if ($q === false) { $e[] = __('url() kapanmamış.'); break; }
        $u = trim(substr($n, $p + 4, $q - $p - 4), " \"'");
        if (preg_match('~^data:image/(?:png|gif|jpeg|webp);base64,[a-z0-9+/=]+$~', $u)) continue;
        if ($u !== '' && preg_match('~^(?:/(?!/)|[a-z0-9_.-])[a-z0-9_./%?&=#-]*$~', $u) && !str_contains($u, ':')) continue;
        $e[] = __('url() yalnız site içi bir yola ya da küçük bir data:image/… adresine işaret edebilir.'); break;
    }
    // dizge biçimli adres alan işlevler url() denetimini atlatırdı (image-set("http:evil.com/x.png" 1x), src("\\\\evil.com/x"), var() ile…): hiç kabul edilmez
    if (preg_match('~(?<![a-z0-9_-])(?:-webkit-)?(?:image-set|cross-fade)\(|(?<![a-z0-9_-])(?:src|image|element|paint)\(~', $n)) $e[] = __('image-set(), src(), image(), cross-fade(), element() ve paint() kullanılamaz.');
    $nq = preg_replace('~"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'~s', '', $n); if ($nq === null) return $bail;
    $depth = 0; foreach (str_split($nq) as $ch) { if ($ch === '{') $depth++; elseif ($ch === '}' && --$depth < 0) break; }
    if ($depth !== 0) $e[] = __('Süslü parantezler ({ }) dengeli olmalı.');
    return $e ? ['ok' => false, 'css' => '', 'errors' => array_values(array_unique($e))] : ['ok' => true, 'css' => $css, 'errors' => []];
}

// ================================================================ 8) seçim (sunucu tarafı) ve <html>/başlık/alt bilgi çıktıları
function theme_choice_on(): bool { return setting('theme_user_choice', '1') === '1'; }
/** Sunucunun KESİN bildiği tema: tercih kapalıysa varsayılan; üye tercihi; önbelleğe alınmayacak sayfada çerez. Bilinmiyorsa null (istemci seçer). */
function theme_server_pick(): ?string
{
    $en = theme_enabled_map(); if (!$en) return null;
    if (!theme_choice_on()) return theme_default_slug();
    $u = me();
    if ($u) { $p = user_pref((int)$u['id'], 'theme', ''); if ($p !== '' && isset($en[$p])) return $p; }
    if (!function_exists('page_cacheable') || !page_cacheable()) { $c = (string)($_COOKIE['ybsf_theme'] ?? ''); if ($c !== '' && isset($en[$c])) return $c; }
    return null;
}
/** <html …> etiketine eklenecek öznitelikler (sunucu temayı biliyorsa). */
function theme_html_attrs(): string
{
    $p = theme_server_pick(); if ($p === null) return '';
    return ' data-theme="' . e($p) . '" data-th="1" data-mode="' . e(theme_enabled_map()[$p]['mod']) . '"';
}
/** Baştaki satır içi betik: <html data-theme/data-mode> (yanıp sönme olmasın diye stil dosyalarından ÖNCE). */
function theme_head_script(): string
{
    $k = []; $dark = ''; $hc = [];
    foreach (theme_enabled_list() as $r) { $k[$r['slug']] = $r['mod']; $hc[$r['slug']] = $r['full']['--hdr1']; if ($dark === '' && $r['mod'] === 'dark') $dark = $r['slug']; }
    $t = ['d' => theme_default_slug(), 'k' => $k ?: ['okyanus' => 'light'], 'o' => setting('theme_follow_os', '0') === '1' ? $dark : '', 'c' => theme_choice_on() ? 1 : 0, 'h' => (object)$hc];
    $json = json_encode($t, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return '<script>(function(){try{var T=' . $json . ',d=document.documentElement,s=d.getAttribute("data-theme");'
        . 'if(!d.hasAttribute("data-th")){s=null;if(T.c){try{s=localStorage.getItem("ybsf-theme")}catch(e){}'
        . 'if(!s||!T.k[s]){var m=document.cookie.match(/(?:^|; )ybsf_theme=([^;]*)/);s=m?decodeURIComponent(m[1]):null}}'
        . 'if((!s||!T.k[s])&&T.c&&T.o&&window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches)s=T.o;'
        . 'if(!s||!T.k[s])s=T.d;d.setAttribute("data-theme",s)}else if(T.c){try{localStorage.setItem("ybsf-theme",s)}catch(e){}}'
        . 'd.setAttribute("data-mode",T.k[s]||"light");'
        . 'var m=document.createElement("meta");m.name="theme-color";m.content=T.h[s]||"";document.head.appendChild(m)}catch(e){}})();</script>';          // tarayıcı adres çubuğu/durum çubuğu tema başlık rengine uysun
}
/** Google Fonts (Poppins) bağlantıları: YALNIZ etkin temalardan biri «Poppins / Segoe» yığınını kullanıyorsa yazılır; hiçbiri kullanmıyorsa (hepsi Sistem/Serif/Mono) harici yazı tipi isteği HİÇ yapılmaz. */
function theme_head_fonts(): string
{
    if (setting('external_fonts', '1') !== '1') return '';          // Ayarlar → Görünüm: harici yazı tipi kapalı → hiçbir Google isteği yapılmaz (KVKK/GDPR); CSS yığınındaki sistem yazı tipleri kullanılır
    foreach (theme_enabled_list() as $r) if (($r['full']['--font'] ?? 'poppins') === 'poppins')
        return '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n"
            . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">';
    return '';
}
/** forum.css'ten SONRA yüklenecek dinamik tema stili. */
function theme_head_link(): string { return '<link rel="stylesheet" href="/tema.css?v=' . e(theme_version()) . '">'; }
/** Alt bilgideki tema seçici (2+ tema etkinse ve tercih açıksa). Üyede düğmeler POST+CSRF formudur; ziyaretçide istemci tarafı. */
function theme_picker_html(): string
{
    $en = theme_enabled_list(); if (count($en) < 2 || !theme_choice_on()) return '';
    $u = me(); $back = e((string)($_SERVER['REQUEST_URI'] ?? '/'));
    $o = '<span class="tpick" id="tema-pick"><button type="button" id="tema-btn" class="tpick-b" aria-haspopup="true" aria-expanded="false" aria-controls="tema-menu">◐ ' . __e('Tema') . '</button>'
        . '<div class="tpick-m" id="tema-menu" role="menu" hidden aria-label="' . __e('Tema seç') . '">';
    foreach ($en as $r) {
        $v = $r['full'];
        $sw = '<span class="tpick-sw" aria-hidden="true"><i style="background:' . e($v['--hdr1']) . '"></i><i style="background:' . e($v['--card']) . '"></i><i style="background:' . e($v['--accent']) . '"></i></span>';
        $btn = '<button type="' . ($u ? 'submit' : 'button') . '" class="tpick-i" role="menuitemradio" aria-checked="false" data-tema="' . e($r['slug']) . '" data-mode="' . e($r['mod']) . '" data-hdr="' . e($v['--hdr1']) . '">'
            . $sw . '<span class="tpick-n">' . e(theme_title($r)) . '</span><span class="tpick-ck" aria-hidden="true">✓</span></button>';
        $o .= $u ? '<form method="post" action="/tema/sec/' . e($r['slug']) . '/" class="tpick-f">' . csrf_field() . '<input type="hidden" name="git" value="' . $back . '">' . $btn . '</form>' : $btn;
    }
    return $o . '</div></span>';
}

// ================================================================ 9) yazma işlemleri (yönetim sayfaları ve sınama kullanır)
/** Başlıktan benzersiz slug üretir. */
function theme_slug_make(string $name): string
{
    $s = trim(slugify($name), '-'); $s = mb_substr($s, 0, 30); if ($s === '' || !theme_slug_ok($s)) $s = 'tema';
    $base = $s; $i = 1;
    while (theme_by_slug($s) !== null || in_array($s, ['light', 'default', 'auto'], true)) $s = $base . '-' . (++$i);
    return $s;
}
function theme_touch(): void { theme_cache_reset(); if (function_exists('page_cache_bump')) page_cache_bump(); }
/** Yeni (özel) tema. Döner kimlik; hata → ['hata' => ileti]. */
function theme_create(string $baslik, string $mod, array $vars, ?string $slug = null, bool $builtin = false)
{
    if (count(theme_all()) >= THEME_MAX && !$builtin) return ['hata' => __('En çok {n} tema oluşturulabilir.', ['n' => (string)THEME_MAX])];
    $baslik = theme_title_clean($baslik); if ($baslik === '') return ['hata' => __('Tema adı boş olamaz.')];
    $mod = $mod === 'dark' ? 'dark' : 'light';
    $slug = ($slug !== null && theme_slug_ok($slug) && theme_by_slug($slug) === null && !in_array($slug, ['light', 'default', 'auto'], true)) ? $slug : theme_slug_make($baslik);
    $now = time(); $sira = 1 + (int)val('SELECT COALESCE(MAX(sira),0) FROM themes');
    $row = ['slug' => $slug, 'baslik' => $baslik, 'yerlesik' => 0, 'etkin' => 1, 'sira' => $sira, 'mod' => $mod, 'vars' => json_encode(theme_vars_full($vars, $mod), JSON_UNESCAPED_SLASHES), 'olusturma' => $now, 'guncelleme' => $now];
    try { $id = insert('themes', $row); }
    catch (PDOException $e) { if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e; $row['slug'] = mb_substr($slug, 0, 30) . '-' . bin2hex(random_bytes(3)); $id = insert('themes', $row); }          // eşzamanlı oluşturmada aynı slug
    theme_touch();
    return $id;
}
function theme_update(int $id, string $baslik, string $mod, array $vars): ?string
{
    $r = theme_by_id($id); if (!$r) return __('Tema bulunamadı.');
    $baslik = theme_title_clean($baslik); if ($baslik === '') return __('Tema adı boş olamaz.');
    $mod = $mod === 'dark' ? 'dark' : 'light';
    $full = theme_vars_full($vars, $mod, $r['yerlesik'] ? $r['slug'] : null);
    $store = $r['yerlesik'] ? array_diff_assoc($full, theme_vars_full([], $mod, $r['slug'])) : $full;          // yerleşik temada yalnız fabrikadan farklılar
    q('UPDATE themes SET baslik=?, `mod`=?, vars=?, guncelleme=? WHERE id=?', [$baslik, $mod, json_encode($store ?: new stdClass, JSON_UNESCAPED_SLASHES), time(), $id]);
    theme_touch(); return null;
}
function theme_delete(int $id): ?string
{
    $r = theme_by_id($id); if (!$r) return __('Tema bulunamadı.');
    if ($r['yerlesik']) return __('Yerleşik tema silinemez; «Varsayılana dön» ile ilk hâline getirebilirsiniz.');
    if ($r['slug'] === theme_default_slug()) return __('Varsayılan tema silinemez; önce başka bir temayı varsayılan yapın.');
    q('DELETE FROM themes WHERE id=?', [$id]);
    q("DELETE FROM user_prefs WHERE k='theme' AND v=?", [$r['slug']]);
    theme_touch(); return null;
}
function theme_reset_builtin(int $id): ?string
{
    $r = theme_by_id($id); if (!$r || !$r['yerlesik']) return __('Yalnız yerleşik temalar sıfırlanır.');
    $b = theme_builtin()[$r['slug']] ?? null; if (!$b) return __('Yalnız yerleşik temalar sıfırlanır.');
    q('UPDATE themes SET baslik=?, `mod`=?, vars=?, guncelleme=? WHERE id=?', [$b['baslik'], $b['mod'], '{}', time(), $id]);
    theme_touch(); return null;
}
function theme_set_enabled(int $id, bool $on): ?string
{
    $r = theme_by_id($id); if (!$r) return __('Tema bulunamadı.');
    if (!$on) {
        if ($r['slug'] === theme_default_slug()) return __('Varsayılan tema pasifleştirilemez.');
        if (count(theme_enabled_list()) <= 1) return __('En az bir tema etkin kalmalı.');
    }
    q('UPDATE themes SET etkin=?, guncelleme=? WHERE id=?', [$on ? 1 : 0, time(), $id]);
    if (!$on) q("DELETE FROM user_prefs WHERE k='theme' AND v=?", [$r['slug']]);
    theme_touch(); return null;
}
function theme_make_default(int $id): ?string
{
    $r = theme_by_id($id); if (!$r) return __('Tema bulunamadı.');
    if (!$r['etkin']) q('UPDATE themes SET etkin=1, guncelleme=? WHERE id=?', [time(), $id]);
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['theme_default', $r['slug']]);
    theme_touch(); return null;
}
function theme_move(int $id, int $dir): void
{
    $all = theme_all(); $ix = null; foreach ($all as $i => $r) if ($r['id'] === $id) $ix = $i;
    if ($ix === null) return; $j = $ix + ($dir < 0 ? -1 : 1); if (!isset($all[$j])) return;
    $a = $all[$ix]; $b = $all[$j]; $sa = $a['sira']; $sb = $b['sira']; if ($sa === $sb) $sb = $sa + ($dir < 0 ? -1 : 1);
    q('UPDATE themes SET sira=? WHERE id=?', [$sb, $a['id']]); q('UPDATE themes SET sira=? WHERE id=?', [$sa, $b['id']]);
    theme_touch();
}
/** Dışa aktarma belgesi. */
function theme_export(array $r): array
{
    return ['format' => 'ybs-forum-theme', 'version' => 1, 'slug' => $r['slug'], 'baslik' => $r['baslik'], 'mod' => $r['mod'], 'vars' => $r['full']];
}
/** İçe aktarma (JSON metni, doğrulamalı). Döner [kimlik|null, hata|null]. */
function theme_import(string $json): array
{
    if (strlen($json) > 65536) return [null, __('Dosya çok büyük (en çok 64 KB).')];
    $j = json_decode($json, true, 6);
    if (!is_array($j) || ($j['format'] ?? '') !== 'ybs-forum-theme' || (int)($j['version'] ?? 0) !== 1) return [null, __('Geçerli bir YBS Forum tema dosyası değil.')];
    if (!is_string($j['baslik'] ?? null) || theme_title_clean($j['baslik']) === '') return [null, __('Tema adı geçersiz.')];
    $mod = $j['mod'] ?? ''; if ($mod !== 'light' && $mod !== 'dark') return [null, __('Tema modu geçersiz (light ya da dark olmalı).')];
    if (!is_array($j['vars'] ?? null) || count($j['vars']) > 80) return [null, __('Değişken listesi geçersiz.')];
    $chk = theme_vars_check($j['vars'], true);
    if ($chk['errors']) return [null, implode(' ', array_slice($chk['errors'], 0, 3))];
    $slug = is_string($j['slug'] ?? null) ? $j['slug'] : null;
    $id = theme_create($j['baslik'], $mod, $chk['vars'], $slug);
    return is_array($id) ? [null, $id['hata']] : [$id, null];
}
