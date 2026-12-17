<?php
declare(strict_types=1);
/**
 * Yönetim → Görünüm → Temalar (kitaplık: app/lib/theme.php; /tema.css ve tema seçimi: routes_x_tema.php).
 *   /yonetim/temalar/                     tema listesi (renk şeritli önizleme, rozetler), yeni tema, içe aktarma, «Ek CSS»
 *   /yonetim/temalar/<id>/                düzenleyici: her değişken için renk seçici + hex alanı, kaydırıcılar, yazı tipi, gölge; CANLI önizleme (iframe) + WCAG AA kontrast uyarısı
 *   /yonetim/temalar/<id>/{cogalt,sil,sifirla,varsayilan,etkin,sira}/   POST (CSRF; yalnız yönetici; mod_log)
 *   /yonetim/temalar/<id>/disa-aktar/     JSON indir (GET, salt okunur)
 *   /yonetim/temalar/{yeni,ice-aktar,ek-css}/   POST
 *   /yonetim/temalar/onizleme/            önizleme belgesi (gerçek forum CSS'iyle; değişkenleri düzenleyici JS'i anında uygular)
 * Logo/favicon: Ayarlar → Genel → «Logo adresi» (logo_url). Temalar yönetim panelini etkilemez (admin.css ayrı değişkenler kullanır).
 */
add_filter('admin_menu_core', function (array $m): array {
    $m['Görünüm'][] = ['/yonetim/temalar/', __('Temalar'), 'layers', 'admin'];          // i18n-ok
    return $m;
});

// Düzenleyici sayfası kendi önizleme belgesini <iframe> ile gösterir: CSP frame-src varsayılanı yalnız video siteleridir → bu sayfada yalnızca 'self' eklenir
add_filter('csp_extra', function (string $csp): string {
    return preg_match('~^/yonetim/temalar/\d+/$~', request_path_raw()) ? (string)preg_replace('~(^|;\s*)frame-src ~', "$1frame-src 'self' ", $csp, 1) : $csp;
});

// ================================================================ yardımcılar
function tm_asset_v(string $f): int { return (int)@filemtime(dirname(__DIR__) . '/public/assets/' . $f); }
function tm_head(): string { return '<link rel="stylesheet" href="/assets/tema-edit.css?v=' . tm_asset_v('tema-edit.css') . '">'; }
function tm_keep(int $id, array $v, string $baslik, string $mod): void { $_SESSION['tm_old'][$id] = ['v' => $v, 'baslik' => $baslik, 'mod' => $mod]; }
function tm_old(int $id): ?array { $o = $_SESSION['tm_old'][$id] ?? null; unset($_SESSION['tm_old'][$id]); return is_array($o) ? $o : null; }
function tm_back(string $to = '/yonetim/temalar/'): never { redirect($to); }
/** Renk şeridi (liste kartı ve düzenleyici başlığı). */
function tm_strip(array $full): string
{
    $o = '<div class="tm-strip" aria-hidden="true">';
    foreach (['--hdr1', '--hdr2', '--c4', '--accent', '--page', '--card', '--text'] as $k) $o .= '<i style="background:' . e($full[$k]) . '"></i>';
    return $o . '</div>';
}
function tm_theme_or_404(string $id): array { return theme_by_id((int)$id) ?: (function () { not_found(); })(); }

// ================================================================ liste
route('GET', '/yonetim/temalar/', function () {
    require_admin();
    $def = theme_default_slug(); $all = theme_all(); $n = count($all); $i = 0;
    $h = tm_head() . '<h1 class="page">' . __e('Temalar') . '</h1><p class="lead">' . __e('Forumun görünümü hazır temalarla gelir; renkleri, köşe yuvarlaklığını, genişlikleri ve yazı tipini düzenleyebilir, kendi temalarınızı ekleyebilirsiniz. Ziyaretçi ve üyeler sayfa altındaki «Tema» düğmesiyle seçim yapar (Ayarlar → Görünüm).') . '</p>';
    $h .= '<p class="hint tm-note">' . __h('Logo ve favicon: {link}.', ['link' => '<a href="/yonetim/ayarlar/genel/">' . __e('Ayarlar → Genel → Logo adresi') . '</a>']) . ' · '
        . __h('Tema seçimi ve varsayılan tema ayarları: {link}.', ['link' => '<a href="/yonetim/ayarlar/gorunum/">' . __e('Ayarlar → Görünüm') . '</a>']) . '</p><div class="tm-grid">';
    foreach ($all as $r) {
        $i++; $id = (int)$r['id']; $full = $r['full']; $fails = count(theme_contrast_fails($full)); $isDef = $r['slug'] === $def;
        $h .= '<section class="tm-card' . ($r['etkin'] ? '' : ' off') . '">' . tm_strip($full) . '<div class="tm-body"><div class="tm-name"><b>' . e(theme_title($r)) . '</b>';
        if ($isDef) $h .= ' <span class="badge2 green">' . __e('Varsayılan') . '</span>';
        if ($r['yerlesik']) $h .= ' <span class="badge2 blue">' . __e('Yerleşik') . '</span>';
        $h .= ' <span class="badge2' . ($r['etkin'] ? '' : ' orange') . '">' . ($r['etkin'] ? __e('Etkin') : __e('Pasif')) . '</span></div>'
            . '<div class="hint">' . ($r['mod'] === 'dark' ? __e('Koyu') : __e('Açık')) . ' · <code>' . e($r['slug']) . '</code> · '
            . ($fails ? '<span class="tm-aa bad" title="' . __e('WCAG AA eşiğinin altında kalan renk çiftleri var; düzenleyicide listelenir.') . '">' . e(__('AA altı: {n}', ['n' => (string)$fails])) . '</span>' : '<span class="tm-aa ok">' . __e('AA uyumlu') . '</span>') . '</div></div>'
            . '<div class="tm-acts"><a class="btn sm" href="/yonetim/temalar/' . $id . '/">' . __e('Düzenle') . '</a>'
            . adm_btn('/yonetim/temalar/' . $id . '/cogalt/', __e('Çoğalt'), [], 'ghost sm')
            . (!$isDef ? adm_btn('/yonetim/temalar/' . $id . '/varsayilan/', __e('Varsayılan yap'), [], 'ghost sm') : '')
            . (!$isDef ? adm_btn('/yonetim/temalar/' . $id . '/etkin/', $r['etkin'] ? __e('Pasifleştir') : __e('Etkinleştir'), ['durum' => $r['etkin'] ? '0' : '1'], 'ghost sm') : '')
            . '<a class="btn ghost sm" href="/yonetim/temalar/' . $id . '/disa-aktar/">' . __e('Dışa aktar') . '</a>'
            . ($i > 1 ? adm_btn('/yonetim/temalar/' . $id . '/sira/', '↑', ['yon' => 'yukari'], 'ghost sm') : '') . ($i < $n ? adm_btn('/yonetim/temalar/' . $id . '/sira/', '↓', ['yon' => 'asagi'], 'ghost sm') : '')
            . ($r['yerlesik'] ? adm_btn('/yonetim/temalar/' . $id . '/sifirla/', __e('Varsayılana dön'), [], 'ghost sm', __('Bu tema ilk (fabrika) değerlerine döndürülsün mü? Yaptığınız renk değişiklikleri kaybolur.')) : adm_btn('/yonetim/temalar/' . $id . '/sil/', __e('Sil'), [], 'danger sm', __('Bu tema silinsin mi? Onu seçmiş üyeler varsayılan temaya döner.')))
            . '</div></section>';
    }
    $h .= '</div>';
    // yeni tema + içe aktarma
    $opts = ''; foreach ($all as $r) $opts .= '<option value="' . (int)$r['id'] . '">' . e(theme_title($r)) . '</option>';
    $h .= '<div class="grid2 tm-forms"><section class="card"><div class="card-h">' . __e('Yeni tema') . '</div><div class="card-b"><form method="post" action="/yonetim/temalar/yeni/">' . csrf_field()
        . '<label for="tm_n_ad">' . __e('Tema adı') . '</label><input id="tm_n_ad" name="baslik" maxlength="60" required>'
        . '<label for="tm_n_baz">' . __e('Başlangıç noktası') . '</label><select id="tm_n_baz" name="baz">' . $opts . '</select><p class="hint">' . __e('Seçtiğiniz temanın renkleri kopyalanır; sonra düzenleyicide değiştirirsiniz.') . '</p>'
        . '<button class="btn">' . __e('Oluştur') . '</button></form></div></section>'
        . '<section class="card"><div class="card-h">' . __e('Tema içe aktar (JSON)') . '</div><div class="card-b"><form method="post" action="/yonetim/temalar/ice-aktar/" enctype="multipart/form-data">' . csrf_field()
        . '<label for="tm_i_f">' . __e('Dosya') . '</label><input id="tm_i_f" type="file" name="dosya" accept=".json,application/json">'
        . '<label for="tm_i_t">' . __e('ya da JSON metni') . '</label><textarea id="tm_i_t" name="json" rows="4" maxlength="65536" placeholder="{&quot;format&quot;:&quot;ybs-forum-theme&quot;, …}"></textarea>'
        . '<p class="hint">' . __e('Yalnız izinli değişken adları ve geçerli renk/ölçü biçimleri kabul edilir; en çok 64 KB.') . '</p><button class="btn">' . __e('İçe aktar') . '</button></form></div></section></div>';
    // Ek CSS
    $old = tm_old(0); $css = $old['v']['css'] ?? theme_extra_css();
    $h .= '<section class="card"><div class="card-h">' . __e('Ek CSS (site geneli)') . '</div><div class="card-b"><form method="post" action="/yonetim/temalar/ek-css/">' . csrf_field()
        . '<p class="hint">' . __e('Tüm temaların ardından yüklenir; yalnız yönetici düzenler. Güvenlik için şunlar kabul edilmez: “<” karakteri, @import, expression(), javascript:, dış adresler (http://, //) ve site dışına giden url(…). En çok 20 KB. Önce renkleri tema düzenleyicisinden değiştirmeyi deneyin.') . '</p>'
        . '<textarea name="css" rows="10" maxlength="22000" spellcheck="false" class="tm-code" placeholder=".block-h h2 { letter-spacing: .2px; }">' . e($css) . '</textarea>'
        . '<div class="row" style="margin-top:10px"><button class="btn">' . __e('Ek CSS\'i kaydet') . '</button><span class="hint">' . e(__('{n} / 20 KB', ['n' => number_format(strlen($css) / 1024, 1)])) . '</span></div></form></div></section>';
    admin_page(N_('Temalar'), $h);
});

// ================================================================ düzenleyici
route('GET', '/yonetim/temalar/(?<id>\d+)/', function (string $id) {
    require_admin(); $r = tm_theme_or_404($id); $tid = (int)$r['id'];
    $old = tm_old($tid); $mod = $old['mod'] ?? $r['mod']; $baslik = $old['baslik'] ?? ($r['yerlesik'] ? __($r['baslik']) : $r['baslik']);
    $vals = theme_vars_full(theme_vars_check((array)($old['v'] ?? []))['vars'] + $r['full'], $mod, $r['yerlesik'] ? $r['slug'] : null);
    $rawv = []; foreach ((array)($old['v'] ?? []) as $k => $x) if (is_string($k) && is_string($x) && mb_strlen($x) <= 240) $rawv[$k] = $x;          // hatalı gönderimde yazılanlar olduğu gibi geri gelir (düzeltilebilsin)
    $defs = theme_var_defs(); $groups = theme_groups(); $fonts = theme_fonts(); $shadows = theme_shadows();
    $h = tm_head() . '<div class="page-head"><div><h1 class="page">' . e(__('Tema düzenle: {ad}', ['ad' => $baslik])) . '</h1><p class="lead" style="margin:0">' . __e('Sağdaki önizleme değişiklikleri kaydetmeden anında gösterir. Kaydedince forumun tamamına uygulanır.') . '</p></div><a class="btn ghost" href="/yonetim/temalar/">← ' . __e('Temalar') . '</a></div>';
    $h .= '<div class="tm-edit"><form method="post" id="tema-form" class="tm-form" autocomplete="off">' . csrf_field();
    $h .= '<section class="card"><div class="card-b"><div class="tm-top"><div><label for="tm_baslik">' . __e('Tema adı') . '</label><input id="tm_baslik" name="baslik" maxlength="60" value="' . e($baslik) . '" required></div>'
        . '<div><span class="tm-lbl">' . __e('Mod (tarayıcı denetimleri ve tarama çubuğu için)') . '</span><div class="tm-radios"><label class="chk"><input type="radio" name="mod" value="light"' . ($mod === 'light' ? ' checked' : '') . '> ' . __e('Açık') . '</label>'
        . '<label class="chk"><input type="radio" name="mod" value="dark"' . ($mod === 'dark' ? ' checked' : '') . '> ' . __e('Koyu') . '</label></div></div></div>'
        . '<p class="hint" style="margin:6px 0 0">' . __e('Adres (slug):') . ' <code>' . e($r['slug']) . '</code>' . ($r['yerlesik'] ? ' · ' . __e('Yerleşik tema: silinemez, «Varsayılana dön» ile ilk hâline gelir.') : '') . '</p></div></section>';
    foreach ($groups as $gk => $gl) {
        $h .= '<section class="card tm-grp"><div class="card-h">' . __e($gl) . '</div><div class="card-b tm-fields">';
        foreach ($defs as $name => $d) {
            if ($d['group'] !== $gk) continue; $v = $vals[$name]; $fid = 'v_' . substr($name, 2); $hint = $d['hint'] !== '' ? '<small class="hint">' . __e($d['hint']) . '</small>' : '';
            $h .= '<div class="tm-f"><label for="' . e($fid) . '">' . __e($d['label']) . ' <code class="tm-var">' . e($name) . '</code></label>';
            if ($d['type'] === 'color') {
                $rv = $rawv[$name] ?? $v; $badc = theme_color_norm($rv) === null;
                $h .= '<div class="tm-c"><input type="color" class="tm-pick" data-var="' . e($name) . '" value="' . e($v) . '" aria-label="' . __e($d['label']) . '"><input type="text" id="' . e($fid) . '" class="tm-hex' . ($badc ? ' bad' : '') . '" name="v[' . e($name) . ']" data-var="' . e($name) . '" value="' . e($rv) . '" maxlength="7" pattern="#[0-9A-Fa-f]{3}([0-9A-Fa-f]{3})?" spellcheck="false"></div>';
            } elseif ($d['type'] === 'px') {
                $n = (float)rtrim($v, 'px');
                $h .= '<div class="tm-c"><input type="range" id="' . e($fid) . '" class="tm-range" name="v[' . e($name) . ']" data-var="' . e($name) . '" data-unit="px" min="' . (int)$d['min'] . '" max="' . (int)$d['max'] . '" step="' . (!empty($d['dec']) ? '0.5' : ((int)$d['max'] > 100 ? '10' : '1')) . '" value="' . e((string)$n) . '"><output class="tm-out">' . e($v) . '</output></div>';
            } elseif ($d['type'] === 'font') {
                $h .= '<select id="' . e($fid) . '" name="v[' . e($name) . ']" data-var="' . e($name) . '">';
                foreach ($fonts as $fk => [$fl, $fs]) $h .= '<option value="' . e($fk) . '" data-stack="' . e($fs) . '"' . ($v === $fk ? ' selected' : '') . '>' . __e($fl) . '</option>';
                $h .= '</select>';
            } else {                                                                                                   // gölge: hazır seçenekler + elle düzenlenebilir metin
                $h .= '<div class="tm-c"><select class="tm-shsel" aria-label="' . __e('Gölge ön ayarı') . '"><option value="">' . __e('Özel') . '</option>';
                foreach ($shadows as $sk => [$sl, $sv]) $h .= '<option value="' . e($sv) . '"' . ($v === $sv ? ' selected' : '') . '>' . __e($sl) . '</option>';
                $h .= '</select></div><input type="text" id="' . e($fid) . '" class="tm-shtxt" name="v[' . e($name) . ']" data-var="' . e($name) . '" value="' . e($rawv[$name] ?? $v) . '" maxlength="220" spellcheck="false">';
            }
            $h .= $hint . '</div>';
        }
        $h .= '</div></section>';
    }
    $h .= '<div class="savebar"><button class="btn">' . __e('Kaydet') . '</button><a class="btn ghost" href="/yonetim/temalar/">' . __e('Vazgeç') . '</a></div></form>';
    // sağ sütun: canlı önizleme + kontrast + işlemler
    $h .= '<aside class="tm-prev"><section class="card"><div class="card-h"><span>' . __e('Canlı önizleme') . '</span><span class="hint">' . __e('kaydetmeden') . '</span></div>'
        . '<iframe id="tm-frame" title="' . __e('Tema önizlemesi') . '" src="/yonetim/temalar/onizleme/" loading="eager"></iframe></section>'
        . '<section class="card"><div class="card-h"><span>' . __e('Kontrast (WCAG AA)') . '</span><span id="tm-aa-sum" class="hint"></span></div><div class="card-b"><div id="tm-aa-warn" class="tm-warn" role="status" hidden></div><ul id="tm-aa" class="tm-aa-list"></ul><p class="hint" style="margin:8px 0 0">' . __e('Normal yazı için en az 4,5:1 gerekir. Sarı uyarılar kaydı engellemez; okunabilirlik için düzeltmeniz önerilir.') . '</p></div></section></aside></div>';
    // veri (JSON) ve betik
    $pairs = []; foreach (theme_contrast_pairs() as [$l, $f, $b, $mn]) $pairs[] = [__($l), $f, $b, $mn];
    $der = []; foreach (theme_derived_defs() as $k => $dv) $der[$k] = $dv;
    $data = ['pairs' => $pairs, 'derived' => $der, 'builtin' => ['light' => theme_builtin()['okyanus']['vars'], 'dark' => theme_builtin()['dark']['vars']],
        't' => ['ok' => __('Tüm renk çiftleri WCAG AA eşiğini geçiyor.'), 'bad' => __('{n} çift AA eşiğinin altında'), 'pass' => __('geçti'), 'leave' => __('Kaydedilmemiş değişiklikler var; sayfadan ayrılmak istiyor musunuz?')]];
    $h .= '<script type="application/json" id="tm-data">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>'
        . '<script src="/assets/tema-edit.js?v=' . tm_asset_v('tema-edit.js') . '" defer></script>';
    admin_page(N_('Tema düzenle'), $h);
});

route('POST', '/yonetim/temalar/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id); $tid = (int)$r['id'];
    $in = []; foreach ((array)($_POST['v'] ?? []) as $k => $v) if (is_string($k) && is_string($v)) $in[$k] = trim($v);
    $baslik = theme_title_clean(post('baslik')); $mod = post('mod') === 'dark' ? 'dark' : 'light';
    $chk = theme_vars_check($in);
    $errs = $chk['errors']; if ($baslik === '') $errs[] = __('Tema adı boş olamaz.');
    if ($errs) { foreach (array_slice($errs, 0, 6) as $m) flash($m, 'err'); tm_keep($tid, $in, $baslik, $mod); tm_back('/yonetim/temalar/' . $tid . '/'); }
    if (($e = theme_update($tid, $baslik, $mod, $chk['vars'])) !== null) { flash($e, 'err'); tm_back('/yonetim/temalar/' . $tid . '/'); }
    unset($_SESSION['tm_old'][$tid]); mod_log('theme_save', 'theme', $tid, $r['slug']);
    $fails = count(theme_contrast_fails(theme_vars_full($chk['vars'], $mod, $r['yerlesik'] ? $r['slug'] : null)));
    flash(__('Tema kaydedildi.') . ($fails ? ' ' . __('Dikkat: {n} renk çifti WCAG AA eşiğinin altında.', ['n' => (string)$fails]) : ''));
    tm_back('/yonetim/temalar/' . $tid . '/');
});

// ================================================================ işlemler
route('POST', '/yonetim/temalar/(?<id>\d+)/cogalt/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id);
    $nid = theme_create(theme_title($r) . ' (' . __('kopya') . ')', $r['mod'], $r['full']);
    if (is_array($nid)) { flash($nid['hata'], 'err'); tm_back(); }
    mod_log('theme_copy', 'theme', (int)$nid, $r['slug']); flash(__('Tema çoğaltıldı.')); tm_back('/yonetim/temalar/' . (int)$nid . '/');
});
route('POST', '/yonetim/temalar/(?<id>\d+)/sil/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id);
    if (($e = theme_delete((int)$r['id'])) !== null) flash($e, 'err'); else { mod_log('theme_delete', 'theme', (int)$r['id'], $r['slug']); flash(__('Tema silindi.')); }
    tm_back();
});
route('POST', '/yonetim/temalar/(?<id>\d+)/sifirla/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id);
    if (($e = theme_reset_builtin((int)$r['id'])) !== null) flash($e, 'err'); else { mod_log('theme_reset', 'theme', (int)$r['id'], $r['slug']); flash(__('Tema ilk değerlerine döndürüldü.')); }
    tm_back();
});
route('POST', '/yonetim/temalar/(?<id>\d+)/varsayilan/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id);
    if (($e = theme_make_default((int)$r['id'])) !== null) flash($e, 'err'); else { mod_log('theme_default', 'theme', (int)$r['id'], $r['slug']); flash(__('Varsayılan tema değiştirildi.')); }
    tm_back();
});
route('POST', '/yonetim/temalar/(?<id>\d+)/etkin/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id); $on = post('durum') === '1';
    if (($e = theme_set_enabled((int)$r['id'], $on)) !== null) flash($e, 'err'); else { mod_log($on ? 'theme_enable' : 'theme_disable', 'theme', (int)$r['id'], $r['slug']); flash($on ? __('Tema etkinleştirildi.') : __('Tema pasifleştirildi.')); }
    tm_back();
});
route('POST', '/yonetim/temalar/(?<id>\d+)/sira/', function (string $id) {
    csrf_check(); require_admin(); $r = tm_theme_or_404($id); theme_move((int)$r['id'], post('yon') === 'yukari' ? -1 : 1); mod_log('theme_move', 'theme', (int)$r['id'], $r['slug']); tm_back();
});
route('POST', '/yonetim/temalar/yeni/', function () {
    csrf_check(); require_admin(); $b = theme_by_id((int)post('baz')) ?: theme_by_slug('okyanus');
    $nid = theme_create(post('baslik'), $b['mod'] ?? 'light', $b['full'] ?? []);
    if (is_array($nid)) { flash($nid['hata'], 'err'); tm_back(); }
    mod_log('theme_new', 'theme', (int)$nid, post('baslik')); flash(__('Tema oluşturuldu.')); tm_back('/yonetim/temalar/' . (int)$nid . '/');
});
route('GET', '/yonetim/temalar/(?<id>\d+)/disa-aktar/', function (string $id) {
    require_admin(); $r = tm_theme_or_404($id);
    header('Content-Type: application/json; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: attachment; filename="ybs-tema-' . $r['slug'] . '.json"');
    echo json_encode(theme_export($r), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT); exit;
});
route('POST', '/yonetim/temalar/ice-aktar/', function () {
    csrf_check(); require_admin(); $json = post('json');
    $f = $_FILES['dosya'] ?? null;
    if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string)$f['tmp_name'])) {
        if ((int)$f['size'] > 65536) { flash(__('Dosya çok büyük (en çok 64 KB).'), 'err'); tm_back(); }
        $json = (string)file_get_contents((string)$f['tmp_name'], false, null, 0, 65537);
    }
    if (trim($json) === '') { flash(__('Bir JSON dosyası seçin ya da metni yapıştırın.'), 'err'); tm_back(); }
    [$nid, $err] = theme_import($json);
    if ($err !== null) { flash($err, 'err'); tm_back(); }
    mod_log('theme_import', 'theme', (int)$nid, ''); flash(__('Tema içe aktarıldı.')); tm_back('/yonetim/temalar/' . (int)$nid . '/');
});
route('POST', '/yonetim/temalar/ek-css/', function () {
    csrf_check(); require_admin(); $css = str_replace("\r\n", "\n", (string)($_POST['css'] ?? '')); if (!is_string($_POST['css'] ?? '')) $css = '';
    if (trim($css) === '') { unset($_SESSION['tm_old'][0]); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['theme_extra_css', '']); theme_touch(); mod_log('theme_css', 'theme', 0, 'temizlendi'); flash(__('Ek CSS temizlendi.')); tm_back(); }
    $c = theme_css_check($css);
    if (!$c['ok']) { foreach ($c['errors'] as $m) flash($m, 'err'); $_SESSION['tm_old'][0] = ['v' => ['css' => mb_substr($css, 0, 22000)]]; tm_back(); }
    unset($_SESSION['tm_old'][0]); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['theme_extra_css', $c['css']]); theme_touch();
    mod_log('theme_css', 'theme', 0, strlen($c['css']) . ' bayt'); flash(__('Ek CSS kaydedildi.')); tm_back();
});

// ================================================================ önizleme belgesi
route('GET', '/yonetim/temalar/onizleme/', function () {
    require_admin();
    header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $v = fn(string $f) => tm_asset_v($f);
    $css = ''; foreach (['forum.css', 'forum2.css', 'editor.css', 'dropzone.css', 'modal.css', 'warn.css', 'pm.css'] as $f) $css .= '<link rel="stylesheet" href="/assets/' . $f . '?v=' . $v($f) . '">';
    $av = fn(string $c, string $n) => '<span class="av ' . $c . '" style="background:hsl(' . ((ord($n[0]) * 47) % 360) . ',48%,32%)">' . e(mb_strtoupper($n[0])) . '</span>';
    echo '<!doctype html><html lang="' . e(lang_meta()['html']) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . __e('Tema önizlemesi') . '</title>' . $css . '<style>body{min-width:0}.pv-wrap{padding:10px 12px}.pv-wrap .hdr .wrap,.pv-wrap .foot .wrap{padding:0 14px}main.wrap{padding-top:10px;min-height:0}</style></head><body>'
        . '<header class="hdr"><div class="wrap"><div class="hdr-top" style="min-height:54px"><b style="font-size:20px;letter-spacing:.3px">' . e(setting('board_title', 'Forum')) . '</b><div class="hdr-note">' . __e('Örnek üst başlık') . '</div></div>'
        . '<div class="navrow"><nav class="tabs"><a href="#">' . __e('Ana sayfa') . '</a><a class="on" href="#">' . __e('Forum') . '</a><a href="#">' . __e('Neler yeni') . '</a></nav><div class="navr"><a class="pill" href="#">' . __e('Giriş yap') . '</a><a class="pill" href="#">' . __e('Ara') . '</a></div></div></div></header>'
        . '<div class="subnav"><div class="wrap"><a href="#">' . __e('Yeni mesajlar') . '</a><a href="#">' . __e('Forumlarda ara') . '</a></div></div>'
        . '<main class="wrap"><div class="crumbs"><a href="#">' . __e('Forum') . '</a><span class="sep">›</span><b>' . __e('Genel') . '</b></div><h1 class="page">' . __e('Örnek konu başlığı') . '</h1>'
        . '<p class="lead">' . __e('Bu küçük panel, seçtiğiniz renklerin gerçek forum bileşenlerinde nasıl göründüğünü gösterir.') . '</p>'
        . '<p class="row"><a class="btn" href="#">' . __e('Ana düğme') . '</a><a class="btn ghost" href="#">' . __e('İkincil') . '</a><a class="btn accent" href="#">' . __e('Vurgu') . '</a><a class="btn danger" href="#">' . __e('Sil') . '</a><a class="btn sm" href="#">' . __e('Küçük') . '</a></p>'
        . '<div class="notice info">' . __e('Bilgi: yeni bir özellik yayında.') . '</div><div class="notice warn">' . __e('Uyarı: bakım yaklaşıyor.') . '</div><div class="flash ok">' . __e('Başarılı: ayarlar kaydedildi.') . '</div><div class="flash err">' . __e('Hata: işlem tamamlanamadı.') . '</div>'
        . '<section class="block"><div class="block-h"><h2>' . __e('Forumlar') . '</h2><p>' . __e('Kategori açıklaması') . '</p></div>'
        . '<div class="node unread"><div class="ic">' . ui_bubble() . '</div><div><a class="nt" href="#">' . __e('Genel tartışma') . '</a><div class="nd">' . __e('Her konunun konuşulduğu yer') . '</div></div><div class="stat"><div>' . __e('Konular') . '<b>128</b></div><div>' . __e('Mesajlar') . '<b>2,4K</b></div></div><div class="last"><div class="lt"><a class="t" href="#">' . __e('Örnek konu başlığı') . '</a><div>' . e(ago(time() - 600)) . '</div></div></div></div>'
        . '<div class="thread sticky unread"><div class="av-c">' . $av('m', 'Ali') . '</div><div><div><span class="pin">📌</span><span class="prefix blue">' . __e('Duyuru') . '</span><a class="tt" href="#">' . __e('Sabitlenmiş okunmamış konu') . '</a></div><div class="meta"><a href="#">Ali</a><span>·</span><span>' . e(ago(time() - 7200)) . '</span></div></div><div class="stat"><span>' . __e('Cevaplar:') . '</span><b>12</b><span>' . __e('Görüntüleme:') . '</span><b>340</b></div><div class="last"><div class="lt"><a href="#">' . e(ago(time() - 900)) . '</a><br>Ayşe</div>' . $av('s', 'Ayşe') . '</div></div>'          // i18n-ok
        . '<div class="thread"><div class="av-c">' . $av('m', 'Veli') . '</div><div><div><span class="prefix green">' . __e('Çözüldü') . '</span><a class="tt" href="#">' . __e('Okunmuş konu başlığı') . '</a></div><div class="meta"><a href="#">Veli</a><span>·</span><span>' . e(ago(time() - 86400 * 3)) . '</span></div></div><div class="stat"><span>' . __e('Cevaplar:') . '</span><b>3</b><span>' . __e('Görüntüleme:') . '</span><b>52</b></div><div class="last"><div class="lt"><a href="#">' . e(ago(time() - 86400)) . '</a><br>Ali</div>' . $av('s', 'Ali') . '</div></div></section>'
        . '<section class="block msgs"><article class="msg-box"><aside class="user-col">' . $av('md', 'Ali') . '<a class="un" href="#">Ali</a><div class="ut">' . __e('Onbaşı') . '</div><span class="ubn staff">' . __e('Moderatör') . '</span><span class="ubn accent">' . __e('Üye') . '</span></aside>'
        . '<div class="msg-main"><div class="msg-head"><span>' . e(fdatetime(time() - 3600)) . '</span><span class="acts"><a href="#">#1</a></span></div><div class="msg-body"><div class="bb-quote"><div class="bq-head">Veli ' . __e('yazdı:') . '</div><div class="bq-body">' . __e('Alıntılanan örnek metin burada görünür.') . '</div></div>'
        . '<p>' . __e('Mesaj metni, bir') . ' <a href="#">' . __e('bağlantı') . '</a>, <span class="mention">@Ayşe</span> ' . __e('ve satır içi') . ' <code class="bb-icode">kod</code> ' . __e('içerir.') . '</p><pre class="bb-code">function ornek() { return 42; }</pre></div>'          // i18n-ok
        . '<div class="msg-warn" role="note"><span class="msg-warn-i" aria-hidden="true">!</span><div><b>' . __e('Uyarı:') . '</b> ' . __e('Lütfen forum kurallarına uyalım.') . '</div></div>'
        . '<div class="react-bar"><span class="react-pill">👍 3</span><span class="react-pill">❤️ 1</span></div><div class="msg-foot"><a href="#">' . __e('Alıntıla') . '</a><a href="#">' . __e('Yanıtla') . '</a><span class="grow"></span><a href="#">' . __e('Şikâyet et') . '</a></div></div></article></section>'
        . '<section class="card"><div class="card-h">' . __e('Form alanları') . '</div><div class="card-b"><label for="pv1">' . __e('Metin alanı') . '</label><input id="pv1" type="text" value="' . __e('Örnek metin') . '"><label for="pv2">' . __e('Seçim') . '</label><select id="pv2"><option>' . __e('Birinci seçenek') . '</option></select><label for="pv3">' . __e('Çok satırlı') . '</label><textarea id="pv3" style="min-height:70px" placeholder="' . __e('Yer tutucu metin') . '"></textarea>'
        . '<p class="row" style="margin-top:12px"><span class="pg cur">1</span><a class="pg" href="#">2</a><a class="pg" href="#">3</a><span class="hint">' . __e('Soluk yardımcı metin') . '</span></p></div></section></main>'
        . '<footer class="foot"><div class="wrap"><div class="links"><a href="#">' . __e('Bize ulaşın') . '</a><a href="#">' . __e('Gizlilik politikası') . '</a></div><div class="copy">' . __e('Alt bilgi metni') . '</div></div></footer></body></html>';
    exit;
});
