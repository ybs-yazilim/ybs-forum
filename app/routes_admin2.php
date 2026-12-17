<?php
declare(strict_types=1);
/**
 * Yönetim paneli — 2. bölüm: ayarlar (şemadan), gruplar ve izinler, istatistik, araçlar ve bakım,
 * konu/mesaj yönetimi, yasaklar, uyarılar, duyurular, e-posta kuyruğu, iletişim mesajları.
 */

// ---------------------------------------------------------------- küçük yardımcılar
/**
 * Düğme etiketi HTML'dir (simge işaretlemesi + metin olabilir: adm_icon('trash') . ' Sil'). DERİN SAVUNMA: etiket yalnızca güvenli işaretleme içeriyorsa
 * (svg simge etiketleri, span/b/i/strong/em/small; olay/betik öznitelikleri YOK) olduğu gibi basılır; aksi halde — örn. çeviri paketinden gelen ham metin `<…>` taşıyorsa —
 * etiketin tamamı metin olarak kaçırılır. Çağıranlar yine de metni __e() ile vermelidir (ham __() vermek doğru değildir ama artık XSS'e dönüşmez).
 */
function adm_label(string $l): string
{
    if (!str_contains($l, '<') && !str_contains($l, '>')) return $l;
    static $tags = ['svg', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'g', 'span', 'b', 'i', 'strong', 'em', 'small'];
    // yalnızca çizim/biçim öznitelikleri; olay işleyicileri, style, href/src vb. İZİN LİSTESİNDE YOK
    static $attrs = ['viewbox', 'aria-hidden', 'class', 'd', 'points', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform'];
    $left = preg_replace_callback('~<(/?)([a-zA-Z][a-zA-Z0-9]*)((?:\s+[a-zA-Z][a-zA-Z0-9-]{0,30}(?:="[^"<>]{0,600}")?)*)\s*(/?)>~', function (array $m) use ($tags, $attrs): string {
        if (!in_array(strtolower($m[2]), $tags, true)) return "\0X\0";
        $a = trim($m[3]);
        if ($a !== '') {
            if ($m[1] === '/' || preg_match('~javascript:|vbscript:|data:|expression\(~i', $a)) return "\0X\0";
            foreach (preg_split('~\s+~', trim((string)preg_replace('~="[^"]*"~', '', $a)), -1, PREG_SPLIT_NO_EMPTY) as $n) if (!in_array(strtolower($n), $attrs, true)) return "\0X\0";
        }
        return '';
    }, $l);
    return ($left === null || str_contains($left, "\0X\0") || str_contains($left, '<') || str_contains($left, '>')) ? e($l) : $l;
}
/** Tek düğmelik POST formu (silme, kuyruk işlemi vb.). */
function adm_btn(string $action, string $label, array $hidden = [], string $cls = 'ghost sm', string $confirm = ''): string
{
    $h = '';
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    return '<form method="post" action="' . e($action) . '" style="display:inline"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . csrf_field() . $h . '<button class="btn ' . e($cls) . '">' . adm_label($label) . '</button></form>';
}
/** Sekmeler: [[anahtar, etiket, adres], …] */
function adm_tabs(array $tabs, string $cur): string
{
    $o = '<nav class="tabs">';
    foreach ($tabs as [$k, $l, $href]) $o .= '<a class="' . ($k === $cur ? 'on' : '') . '" href="' . e($href) . '">' . e($l) . '</a>';
    return $o . '</nav>';
}
/** Gün gün çubuk grafik (CSS). $series: [etiket => sayı] */
function adm_chart(string $title, array $series, string $unit = ''): string
{
    $max = max(1, max($series ?: [0])); $sum = array_sum($series);
    $o = '<section class="card"><div class="card-h"><span>' . e($title) . '</span><span class="hint">' . __e('Toplam: {n}', ['n' => num((int)$sum)]) . '</span></div><div class="card-b"><div class="bars">';
    foreach ($series as $l => $v) $o .= '<i style="height:' . max(1, (int)round($v / $max * 100)) . '%" title="' . e($l . ' — ' . num((int)$v) . ' ' . $unit) . '"></i>';
    $keys = array_keys($series);
    return $o . '</div><div class="bars-x"><span>' . e((string)reset($keys)) . '</span><span>' . __e('en yüksek: {n}', ['n' => num((int)$max)]) . '</span><span>' . e((string)end($keys)) . '</span></div></div></section>';
}
/** Son N günün günlük sayımı: [gg/aa => adet] (boş günler 0). */
function adm_daily(string $table, string $col, int $days = 30, string $where = '1'): array
{
    $start = strtotime('today') - ($days - 1) * 86400; $out = [];
    for ($i = 0; $i < $days; $i++) $out[date('d/m', $start + $i * 86400)] = 0;
    foreach (all("SELECT FLOOR(($col - ?) / 86400) d, COUNT(*) c FROM `$table` WHERE $col >= ? AND $where GROUP BY d", [$start, $start]) as $r) {
        $k = date('d/m', $start + (int)$r['d'] * 86400); if (isset($out[$k])) $out[$k] = (int)$r['c'];
    }
    return $out;
}
/** Yönlendirme için güvenli geri adresi: yalnızca aynı sitenin /yonetim/ sayfaları (Referer başlığına körü körüne güvenme). */
function admin_back(string $fallback): string
{
    $r = (string)($_SERVER['HTTP_REFERER'] ?? ''); $p = parse_url($r);
    if ($p && isset($p['host']) && strcasecmp((string)$p['host'], (string)parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0 && str_starts_with((string)($p['path'] ?? ''), '/yonetim/'))
        return $p['path'] . (isset($p['query']) ? '?' . $p['query'] : '');
    return $fallback;
}
function fmt_bytes(float $b): string
{
    foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $i => $u) { if ($b < 1024 || $i === 4) return ($i ? lang_num($b, 1) : (string)(int)$b) . ' ' . $u; $b /= 1024; }
    return '';
}
// ================================================================ AYARLAR (şemadan üretilir)
/** Sayısal ayarların izinli aralığı (yanlış değer siteyi bozmasın): anahtar => [en az, en çok] */
const SETTING_BOUNDS = ['threads_per_page' => [5, 100], 'posts_per_page' => [5, 100], 'page_cache_ttl' => [10, 86400], 'password_min' => [6, 64], 'username_min' => [2, 30], 'min_age' => [0, 100], 'username_max' => [5, 60], 'login_max_attempts' => [3, 100], 'login_lock_minutes' => [1, 1440],
    'max_attach_mb' => [1, 1024], 'attach_per_post' => [1, 50], 'signature_max' => [0, 2000], 'online_window' => [1, 120], 'search_per_min' => [5, 600], 'smtp_port' => [1, 65535], 'mail_queue_batch' => [1, 500],
    'min_post_length' => [1, 1000], 'register_per_hour' => [0, 1000], 'flood_seconds' => [0, 3600], 'edit_time_limit' => [0, 525600], 'alerts_retention_days' => [0, 3650],
    'login_ip_max_attempts' => [5, 1000], 'login_captcha_after' => [0, 50], 'form_min_seconds' => [0, 60], 'captcha_v3_score' => [10, 90]];

function setting_input(array $f, string $val): string
{
    $key = (string)$f[0]; $label = __((string)$f[1]); $type = (string)$f[2]; $help = (string)($f[4] ?? ''); if ($help !== '') $help = __($help); $opts = $f[5] ?? [];
    $n = 's[' . e($key) . ']'; $id = 's_' . e($key); $wrapStart = '<div class="fld" data-k="' . e(mb_strtolower($label . ' ' . $help . ' ' . $key)) . '">';
    $helpHtml = $help !== '' ? '<div class="help">' . e($help) . '</div>' : '';
    if ($type === 'bool')
        return $wrapStart . '<label class="sw"><input type="hidden" name="' . $n . '" value="0"><input type="checkbox" id="' . $id . '" name="' . $n . '" value="1"' . ($val === '1' ? ' checked' : '') . '><span class="tg"></span><span>' . e($label) . '</span></label>'
            . ($help !== '' ? '<div class="sw-help">' . e($help) . '</div>' : '') . '</div>';
    $o = $wrapStart . '<label for="' . $id . '">' . e($label) . '</label>';
    switch ($type) {
        case 'select':
            $o .= '<select id="' . $id . '" name="' . $n . '">';
            foreach ($opts as $k => $l) $o .= '<option value="' . e((string)$k) . '"' . ((string)$k === $val ? ' selected' : '') . '>' . e(__((string)$l)) . '</option>';
            $o .= '</select>'; break;
        case 'textarea': $o .= '<textarea id="' . $id . '" name="' . $n . '" rows="4">' . e($val) . '</textarea>'; break;
        case 'secret':
            $o .= '<input type="password" id="' . $id . '" name="' . $n . '" autocomplete="new-password" placeholder="' . ($val !== '' ? __e('•••••••• (kayıtlı — değiştirmek için yazın)') : __e('Yazın')) . '">';
            if ($val !== '') $o .= '<label class="chk"><input type="checkbox" name="clear[' . e($key) . ']" value="1"> ' . __e('Kayıtlı değeri sil') . '</label>';
            break;
        case 'color': $o .= '<input type="color" id="' . $id . '" name="' . $n . '" value="' . e(preg_match('~^#[0-9a-fA-F]{6}$~', $val) ? $val : '#0b9cc0') . '">'; break;
        case 'number': $o .= '<input type="number" id="' . $id . '" name="' . $n . '" value="' . e($val) . '" min="0" style="max-width:180px">'; break;
        case 'url': $o .= '<input type="url" id="' . $id . '" name="' . $n . '" value="' . e($val) . '" placeholder="https://">'; break;
        default: $o .= '<input type="text" id="' . $id . '" name="' . $n . '" value="' . e($val) . '">';
    }
    return $o . $helpHtml . '</div>';
}
/** Tek satırlık metin ayarlarında anahtara özgü biçim denetimi (sayfalara/e-postalara/SMTP komutlarına giren değerler). Döner: temiz değer ya da geçersizse null. */
function settings_text_check(string $key, string $v): ?string
{
    if ($v === '') return $v;
    switch ($key) {
        case 'logo_url':                                                  // <img src> ve <link rel=icon>: site içi yol ya da http(s); javascript:/data: değil
            return (!str_starts_with($v, '//') && preg_match('~^(?:/[^\s<>"\'\\\\]*|https?://[^\s<>"\'\\\\]+)$~', $v)) ? $v : null;
        case 'mail_from': case 'contact_email':
            return preg_match('~^[^\s@<>",;\\\\]{1,64}@[A-Za-z0-9.-]{1,190}$~', $v) ? $v : null;
        case 'smtp_host': return preg_match('~^[A-Za-z0-9._:-]{1,200}$~', $v) ? $v : null;
        case 'seo_ga_id': return preg_match('~^G-[A-Z0-9]{4,14}$~', $v) ? $v : null;
        case 'cookie_policy_slug': case 'privacy_policy_slug': case 'terms_slug': return preg_match('~^[a-z0-9-]{1,100}$~', $v) ? $v : null;
        case 'google_client_id': case 'facebook_app_id': return preg_match('~^[A-Za-z0-9._-]{1,200}$~', $v) ? $v : null;
        case 'facebook_graph_version': return preg_match('~^v\d{1,2}\.\d$~', $v) ? $v : null;
    }
    return $v;
}
/** Bir ayar grubunu yazar. Döner: [değişen anahtarlar, hata iletileri] */
function settings_save_group(array $group): array
{
    $in = is_array($_POST['s'] ?? null) ? $_POST['s'] : []; $clear = is_array($_POST['clear'] ?? null) ? $_POST['clear'] : [];
    $changed = []; $err = [];
    foreach ($group['fields'] as $f) {
        $key = (string)$f[0]; $label = __((string)$f[1]); $type = (string)$f[2]; $opts = $f[5] ?? []; $cur = (string)setting($key);
        if (!array_key_exists($key, $in) && $type !== 'secret') continue;
        $raw = is_string($in[$key] ?? null) ? str_replace("\r\n", "\n", (string)$in[$key]) : '';
        switch ($type) {
            case 'bool': $v = $raw === '1' ? '1' : '0'; break;
            case 'number': [$lo, $hi] = SETTING_BOUNDS[$key] ?? [0, 1000000]; $v = (string)max($lo, min($hi, (int)$raw)); break;
            case 'select': $v = array_key_exists($raw, $opts) ? $raw : $cur; break;
            case 'color': $v = preg_match('~^#[0-9a-fA-F]{6}$~', $raw) ? $raw : $cur; break;
            case 'url':
                $v = rtrim(trim($raw), '/');
                if ($v !== '' && !preg_match('~^https?://[^\s<>"\']+$~i', $v)) { $err[] = __('«{etiket}» geçerli bir adres olmalı (https://…).', ['etiket' => $label]); continue 2; }
                if ($key === 'board_url' && $v === '') continue 2;
                break;
            case 'urlpart':                 // adres öneki: /konu/ gibi tek sözcük
                $v = strtolower(trim($raw, " \t\n\r/"));
                if (!preg_match('~^[a-z0-9][a-z0-9-]{1,29}$~', $v)) { $err[] = __('«{etiket}» yalnızca küçük harf, rakam ve tire içermeli (2-30 karakter).', ['etiket' => $label]); continue 2; }
                if (in_array($v, URL_RESERVED, true) || ($key !== 'url_member' && $v === 'uyeler')) { $err[] = __('«{etiket}»: “{deger}” sistemin kendi adresi olarak ayrılmış; başka bir sözcük seçin.', ['etiket' => $label, 'deger' => $v]); continue 2; }
                foreach (['url_thread', 'url_forum', 'url_category', 'url_member'] as $ok)
                    if ($ok !== $key && strtolower(trim((string)(is_string($in[$ok] ?? null) ? $in[$ok] : setting($ok)), " \t\n\r/")) === $v) { $err[] = __('«{etiket}»: “{deger}” başka bir adres önekiyle aynı olamaz.', ['etiket' => $label, 'deger' => $v]); continue 3; }
                break;
            case 'secret':
                if (isset($clear[$key])) $v = ''; elseif (trim($raw) !== '') $v = trim((string)preg_replace('~[\x00-\x1f\x7f]+~', '', $raw)); else continue 2;
                break;
            case 'textarea': $v = mb_substr(trim($raw), 0, 20000); break;
            default:
                $v = mb_substr(trim((string)preg_replace('~[\x00-\x1f\x7f]+~', ' ', $raw)), 0, 1000);          // tek satırlık alan: satır sonu/denetim karakteri yok (SMTP komut/başlık enjeksiyonu)
                if (($nv = settings_text_check($key, $v)) === null) { $err[] = __('«{etiket}» geçerli biçimde değil.', ['etiket' => $label]); continue 2; }
                $v = $nv;
        }
        if ($key === 'admin_ip_allow' && trim($v) !== '' && !ip_in_list(client_ip(), $v)) {
            $err[] = __('Yönetim IP listesi kaydedilmedi: şu anki adresiniz ({ip}) listede yok; kendinizi dışarıda bırakmamak için reddedildi.', ['ip' => client_ip()]); continue;
        }
        if ($key === 'cookie_banner' && $v === '0' && $cur === '1') $err[] = __('Uyarı: çerez bildirimini kapatırsanız analitik/reklam çerezleri onaysız yüklenir; KVKK/GDPR için hukuki danışmanlık alın.');
        if ($v !== $cur) {
            q('REPLACE INTO settings (k,v) VALUES (?,?)', [$key, $v]); $changed[] = $key;
            if ($type === 'urlpart' && $cur !== '') {          // önceki ad "eski adres" olarak saklanır: Google'daki/dış bağlantılardaki adresler 301 ile yenisine gider
                $leg = json_decode((string)setting('url_legacy'), true); $leg = is_array($leg) ? $leg : [];
                $int = ['url_thread' => 'threads', 'url_forum' => 'forums', 'url_category' => 'categories', 'url_member' => 'members'][$key] ?? null;
                if ($int) { $leg[$int] = array_values(array_unique(array_merge((array)($leg[$int] ?? []), [$cur]))); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['url_legacy', json_encode($leg)]); }
            }
        }
    }
    return [$changed, $err];
}
/** Adres öneki olarak seçilemeyecek (sistemin kendi) yollar. */
const URL_RESERVED = ['threads', 'forums', 'members', 'posts', 'attachments', 'assets', 'avatar', 'yonetim', 'giris', 'kayit', 'cikis', 'hesap', 'mesajlar', 'ara', 'arama', 'yardim', 'rss', 'sitemap', 'robots', 'bildirimler',
    'auth', 'dogrula', 'parola-sifirla', 'bize-ulasin', 'cerez-onay', 'sayac', 'yeni-konu', 'yer-imleri', 'izlenenler', 'son-etkinlik', 'yeni-mesajlar', 'kurallar', 'forumlar', 'son-mesajlar', 'yeni-profil-mesajlari', 'index'];
route('GET', '/yonetim/ayarlar/', function () {
    require_admin(); $gi = ['genel' => 'home', 'uyelik' => 'user', 'mesaj' => 'message', 'dosya' => 'paperclip', 'eposta' => 'send', 'bildirim' => 'bell', 'guvenlik' => 'lock', 'seo' => 'search', 'cerez' => 'info', 'performans' => 'zap', 'captcha' => 'shield', 'sosyal' => 'users'];
    $h = '<h1 class="page">' . __e('Ayarlar') . '</h1><p class="lead">' . __e('Forumun tüm davranışı buradan yönetilir. Bir grubu seçin; değişiklikler kaydedildiği anda geçerli olur.') . '</p><div class="set-cards">';
    foreach (settings_schema() as $k => $g)
        $h .= '<a class="set-card" href="/yonetim/ayarlar/' . e($k) . '/"><span class="ic">' . adm_icon($gi[$k] ?? $g['icon']) . '</span><b>' . e(__($g['title'])) . '</b><span class="d">' . e(__($g['desc'])) . '</span><span class="n">' . e(__n('{n} ayar', '{n} ayar', count($g['fields']))) . '</span></a>';
    admin_page(N_('Ayarlar'), $h . '</div>');
});
route('GET', '/yonetim/ayarlar/(?<g>[a-z0-9_-]+)/', function (string $gk) {
    require_admin(); $schema = settings_schema(); $g = $schema[$gk] ?? not_found();
    $tabs = []; foreach ($schema as $k => $x) $tabs[] = [$k, __($x['title']), '/yonetim/ayarlar/' . $k . '/'];
    $h = '<h1 class="page">' . e(__($g['title'])) . '</h1><p class="lead">' . e(__($g['desc'])) . '</p>' . adm_tabs($tabs, $gk);
    if (!empty($g['note']) && is_callable($g['note'])) $h .= ($g['note'])();
    $h .= '<div class="setfind"><input type="search" id="setfind" placeholder="' . __e('Bu gruptaki ayarlarda ara…') . '" autocomplete="off"></div>';
    $h .= '<form method="post" id="setform">' . csrf_field() . '<section class="card setcard"><div class="card-b">';
    foreach ($g['fields'] as $f) $h .= setting_input($f, (string)setting((string)$f[0]));
    $h .= '</div></section><div class="savebar"><button class="btn">' . __e('Değişiklikleri kaydet') . '</button><span class="hint">' . __e('Kayıttan sonra ziyaretçi önbelleği otomatik temizlenir.') . '</span></div></form>';
    $h .= '<script>(function(){var i=document.getElementById("setfind");if(!i)return;i.addEventListener("input",function(){var q=i.value.toLowerCase().trim();document.querySelectorAll("#setform .fld").forEach(function(f){f.style.display=(!q||f.getAttribute("data-k").indexOf(q)>-1)?"":"none"})})})();</script>';
    admin_page($g['title'], $h);
});
route('POST', '/yonetim/ayarlar/(?<g>[a-z0-9_-]+)/', function (string $gk) {
    csrf_check(); require_admin(); $g = settings_schema()[$gk] ?? not_found();
    [$changed, $err] = settings_save_group($g);
    foreach ($err as $m) flash($m, 'err');
    if ($changed) { page_cache_bump(); mod_log('settings', 'settings', 0, $gk . ': ' . implode(', ', $changed)); flash(__n('Ayarlar kaydedildi ({n} değişiklik).', 'Ayarlar kaydedildi ({n} değişiklik).', count($changed))); }
    elseif (!$err) flash(__('Değişiklik yok.'));
    redirect('/yonetim/ayarlar/' . $gk . '/');
});

// ================================================================ GRUPLAR VE İZİNLER
route('GET', '/yonetim/gruplar/', function () {
    require_admin(); $tk = csrf_field();
    $groups = all('SELECT g.*, (SELECT COUNT(*) FROM users u WHERE u.group_id=g.id) members FROM groups_ g ORDER BY g.id');
    $styles = ['' => __('(yok)'), 'red' => __('Kırmızı'), 'olive' => __('Zeytin'), 'blue' => __('Mavi'), 'yellow' => __('Sarı'), 'green' => __('Yeşil'), 'orange' => __('Turuncu'), 'accent' => __('Vurgu (açık mavi)')];
    $h = '<h1 class="page">' . __e('Gruplar ve izinler') . '</h1><p class="lead">' . __h('Her üye bir gruba bağlıdır. Grubun mesajın yanında görünen etiketini ve yapabileceklerini buradan belirleyin. {yonetici} grubu her zaman tam yetkilidir.', ['yonetici' => '<b>' . __e('Yönetici') . '</b>']) . '</p>';
    $h .= '<form method="post" action="/yonetim/gruplar/meta/">' . $tk . '<section class="card"><div class="card-h">' . __e('Grup etiketleri') . '</div><div class="tscroll"><table class="t gtable"><tr><th>#</th><th>' . __e('Grup adı') . '</th><th>' . __e('Üye unvanı') . '</th><th>' . __e('Mesaj yanı etiketi') . '</th><th>' . __e('Etiket rengi') . '</th><th>' . __e('Üye') . '</th><th></th></tr>';
    foreach ($groups as $g) {
        $gid = (int)$g['id'];
        $h .= '<tr><td>' . $gid . '</td><td><input name="g[' . $gid . '][title]" value="' . e($g['title']) . '" maxlength="100"></td><td><input name="g[' . $gid . '][user_title]" value="' . e($g['user_title']) . '" maxlength="100"></td>'
            . '<td><input name="g[' . $gid . '][banner_text]" value="' . e($g['banner_text']) . '" maxlength="60"></td><td><select name="g[' . $gid . '][banner_style]">';
        foreach ($styles as $k => $l) $h .= '<option value="' . e($k) . '"' . ($k === (string)$g['banner_style'] ? ' selected' : '') . '>' . e($l) . '</option>';
        $h .= '</select></td><td>' . num((int)$g['members']) . '</td><td>' . ($gid > 5 && !(int)$g['members'] ? adm_btn('/yonetim/gruplar/sil/' . $gid . '/', __e('Sil'), [], 'danger sm', __('Bu grup silinsin mi?')) : '') . '</td></tr>';
    }
    $h .= '</table></div><div class="card-b"><button class="btn">' . __e('Etiketleri kaydet') . '</button></div></section></form>';

    // izin matrisi
    $cols = array_values(array_filter($groups, fn($g) => (int)$g['id'] !== 3));
    $h .= '<form method="post" action="/yonetim/gruplar/izin/">' . $tk . '<section class="card"><div class="card-h">' . __e('İzin matrisi') . ' <span class="hint">' . __e('İşaretli = grup bu işlemi yapabilir · “Kayıtlı olmayan” sütununda forum görüntülemeyi kapatırsanız site yalnızca üyelere açılır') . '</span></div><div class="tscroll"><table class="t perm-table"><tr><th>' . __e('İzin') . '</th>';
    foreach ($cols as $g) $h .= '<th>' . e(__((string)$g['title'])) . '<input type="hidden" name="perm_groups[]" value="' . (int)$g['id'] . '"></th>';
    $h .= '<th>' . __e('Yönetici') . '</th></tr>';
    foreach (perm_defs() as $cat => $perms) {
        $h .= '<tr class="cat"><td colspan="' . (count($cols) + 2) . '">' . e($cat) . '</td></tr>';
        foreach ($perms as $pk => $pl) {
            $h .= '<tr><td>' . e($pl) . '</td>';
            foreach ($cols as $g) {
                $gid = (int)$g['id']; $ov = $g['perms'] ? (json_decode((string)$g['perms'], true) ?: []) : [];
                $on = array_key_exists($pk, $ov) ? (int)$ov[$pk] === 1 : perm_default($gid, $pk);
                $guestLock = $gid === 1 && !in_array($pk, ['view_forums', 'view_members', 'view_attachments', 'search'], true);
                $h .= '<td>' . ($guestLock ? '<span class="hint" title="' . __e('Misafirler için anlamsız') . '">—</span>' : '<input type="checkbox" name="perm[' . $gid . '][' . e($pk) . ']" value="1"' . ($on ? ' checked' : '') . '>') . '</td>';
            }
            $h .= '<td><input type="checkbox" checked disabled></td></tr>';
        }
    }
    $h .= '</table></div><div class="card-b"><button class="btn">' . __e('İzinleri kaydet') . '</button></div></section></form>';
    $h .= '<section class="card"><div class="card-h">' . __e('Yeni grup') . '</div><div class="card-b"><form method="post" action="/yonetim/gruplar/yeni/" class="row">' . $tk . '<input name="title" placeholder="' . __e('Grup adı (ör. Editörler)') . '" required maxlength="100" style="max-width:320px"><button class="btn">' . __e('Grup oluştur') . '</button></form>'
        . '<p class="hint" style="margin-top:8px">' . __e('Yeni grup, normal üye izinleriyle başlar. Üyeyi gruba “Üyeler → Yönet” sayfasından atarsınız.') . '</p></div></section>';
    admin_page(N_('Gruplar ve izinler'), $h);
});
route('POST', '/yonetim/gruplar/meta/', function () {
    csrf_check(); require_admin(); $in = is_array($_POST['g'] ?? null) ? $_POST['g'] : []; $ok = ['', 'red', 'olive', 'blue', 'yellow', 'green', 'orange', 'accent'];
    foreach ($in as $gid => $f) {
        if (!is_array($f) || !val('SELECT 1 FROM groups_ WHERE id=?', [(int)$gid])) continue;
        $title = mb_substr(trim((string)($f['title'] ?? '')), 0, 100); if ($title === '') continue;
        $st = in_array($f['banner_style'] ?? '', $ok, true) ? (string)$f['banner_style'] : '';
        q('UPDATE groups_ SET title=?, user_title=?, banner_text=?, banner_style=? WHERE id=?', [$title, mb_substr(trim((string)($f['user_title'] ?? '')), 0, 100), mb_substr(trim((string)($f['banner_text'] ?? '')), 0, 60), $st, (int)$gid]);
    }
    page_cache_bump(); mod_log('groups_meta', 'group'); flash(__('Grup etiketleri kaydedildi.')); redirect('/yonetim/gruplar/');
});
route('POST', '/yonetim/gruplar/izin/', function () {
    csrf_check(); require_admin(); $in = is_array($_POST['perm'] ?? null) ? $_POST['perm'] : [];
    $gids = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['perm_groups'] ?? null) ? $_POST['perm_groups'] : []), fn($x) => $x > 0 && $x !== 3)));
    if (!$gids) { flash(__('İzin verisi alınamadı; hiçbir şey değiştirilmedi.'), 'err'); redirect('/yonetim/gruplar/'); }
    $keys = []; foreach (perm_defs() as $perms) foreach (array_keys($perms) as $k) $keys[] = $k;
    foreach (all('SELECT id FROM groups_ WHERE id IN (' . implode(',', $gids) . ')') as $g) {   // yalnızca formda görünen gruplar yazılır
        $gid = (int)$g['id']; $set = [];
        foreach ($keys as $k) {
            $guestLock = $gid === 1 && !in_array($k, ['view_forums', 'view_members', 'view_attachments', 'search'], true);
            $set[$k] = (!$guestLock && isset($in[$gid][$k])) ? 1 : 0;
        }
        q('UPDATE groups_ SET perms=? WHERE id=?', [json_encode($set), $gid]);
    }
    page_cache_bump(); mod_log('groups_perms', 'group'); flash(__('İzinler kaydedildi.')); redirect('/yonetim/gruplar/');
});
route('POST', '/yonetim/gruplar/yeni/', function () {
    csrf_check(); require_admin(); $t = mb_substr(post('title'), 0, 100);
    if ($t === '') { flash(__('Grup adı gerekli.'), 'err'); redirect('/yonetim/gruplar/'); }
    $id = max(6, (int)val('SELECT COALESCE(MAX(id),0)+1 FROM groups_'));
    q('INSERT INTO groups_ (id,title,user_title,css_class,priority,perms) VALUES (?,?,?,?,?,?)', [$id, $t, '', '', 10, '{}']);
    mod_log('group_new', 'group', $id, $t); flash(__('Grup oluşturuldu.')); redirect('/yonetim/gruplar/');
});
route('POST', '/yonetim/gruplar/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    if ($id <= 5 || val('SELECT 1 FROM users WHERE group_id=? OR FIND_IN_SET(?, secondary_groups)', [$id, (string)$id])) { flash(__('Bu grup silinemez (sistem grubu ya da üyesi var).'), 'err'); redirect('/yonetim/gruplar/'); }
    q('DELETE FROM groups_ WHERE id=?', [$id]); mod_log('group_del', 'group', $id); flash(__('Grup silindi.')); redirect('/yonetim/gruplar/');
});

// ================================================================ İSTATİSTİK
route('GET', '/yonetim/istatistik/', function () {
    require_mod(); $c = fn(string $sql, array $p = []) => (int)val($sql, $p);
    $now = time(); $d1 = $now - 86400; $d7 = $now - 7 * 86400; $d30 = $now - 30 * 86400;
    $h = '<h1 class="page">' . __e('İstatistik ve raporlar') . '</h1><p class="lead">' . __e('Son 30 günün hareketi, en çok okunan konular ve en aktif üyeler.') . '</p><div class="tiles">';
    foreach ([[__('Toplam üye'), $c('SELECT COUNT(*) FROM users'), ''], [__('Toplam konu'), $c("SELECT COUNT(*) FROM threads WHERE state='visible'"), ''], [__('Toplam mesaj'), $c("SELECT COUNT(*) FROM posts WHERE state='visible'"), ''],
              [__('Son 24 saat mesaj'), $c('SELECT COUNT(*) FROM posts WHERE created_at>?', [$d1]), 'ok'], [__('Son 7 gün mesaj'), $c('SELECT COUNT(*) FROM posts WHERE created_at>?', [$d7]), 'ok'],
              [__('Son 30 gün yeni üye'), $c('SELECT COUNT(*) FROM users WHERE joined_at>?', [$d30]), ''], [__('Son 15 dk çevrimiçi'), $c('SELECT COUNT(*) FROM users WHERE last_seen>?', [$now - 900]), 'warn'],
              [__('Toplam görüntülenme'), $c('SELECT COALESCE(SUM(view_count),0) FROM threads'), '']] as [$l, $n, $cls])
        $h .= '<div class="tile ' . $cls . '"><div class="l">' . e($l) . '</div><div class="n">' . num($n) . '</div></div>';
    $h .= '</div><div class="grid2">' . adm_chart(__('Günlük mesaj (son 30 gün)'), adm_daily('posts', 'created_at', 30, "state='visible'"), __('mesaj'))
        . adm_chart(__('Günlük yeni üye (son 30 gün)'), adm_daily('users', 'joined_at', 30), __('üye')) . '</div>';
    $h .= adm_chart(__('Günlük yeni konu (son 30 gün)'), adm_daily('threads', 'created_at', 30, "state='visible'"), __('konu'));

    $h .= '<div class="grid2"><section class="card"><div class="card-h">' . __e('En çok okunan konular') . '</div><table class="t"><tr><th>' . __e('Konu') . '</th><th>' . __e('Okunma') . '</th><th>' . __e('Yanıt') . '</th></tr>';
    foreach (all("SELECT id,title,view_count,reply_count FROM threads WHERE state='visible' ORDER BY view_count DESC LIMIT 10") as $t)
        $h .= '<tr><td><a href="' . e(url_thread($t)) . '">' . e(mb_strimwidth($t['title'], 0, 70, '…')) . '</a></td><td>' . num((int)$t['view_count']) . '</td><td>' . num((int)$t['reply_count']) . '</td></tr>';
    $h .= '</table></section><section class="card"><div class="card-h">' . __e('Son 30 günün en aktif üyeleri') . '</div><table class="t"><tr><th>' . __e('Üye') . '</th><th>' . __e('Mesaj') . '</th></tr>';
    foreach (all("SELECT user_id, username, COUNT(*) c FROM posts WHERE created_at>? AND state='visible' AND user_id>0 GROUP BY user_id, username ORDER BY c DESC LIMIT 10", [$d30]) as $r)
        $h .= '<tr><td><a href="' . e(url_user(['id' => $r['user_id'], 'username' => $r['username']])) . '">' . e($r['username']) . '</a></td><td>' . num((int)$r['c']) . '</td></tr>';
    $h .= '</table></section></div><div class="grid2"><section class="card"><div class="card-h">' . __e('Forumlara göre mesaj') . '</div><table class="t"><tr><th>' . __e('Forum') . '</th><th>' . __e('Konu') . '</th><th>' . __e('Mesaj') . '</th></tr>';
    foreach (all("SELECT id,slug,title,thread_count,post_count FROM nodes WHERE type='forum' ORDER BY post_count DESC LIMIT 12") as $n)
        $h .= '<tr><td><a href="' . e(url_node($n)) . '">' . e($n['title']) . '</a></td><td>' . num((int)$n['thread_count']) . '</td><td>' . num((int)$n['post_count']) . '</td></tr>';
    $h .= '</table></section><section class="card"><div class="card-h">' . __e('Üyeler ve çerez onayları') . '</div><div class="card-b"><dl class="kv">';
    foreach (all('SELECT g.title, COUNT(u.id) c FROM groups_ g LEFT JOIN users u ON u.group_id=g.id GROUP BY g.id, g.title ORDER BY g.id') as $r) $h .= '<dt>' . e(__((string)$r['title'])) . '</dt><dd>' . num((int)$r['c']) . '</dd>';
    $h .= '<dt>' . __e('Yasaklı üye') . '</dt><dd>' . num($c('SELECT COUNT(*) FROM users WHERE is_banned=1')) . '</dd><dt>' . __e('Onay bekleyen üye') . '</dt><dd>' . num($c("SELECT COUNT(*) FROM users WHERE state='moderated'")) . '</dd>';
    foreach (all('SELECT choice, COUNT(*) c FROM consent_log GROUP BY choice') as $r) $h .= '<dt>' . __e('Çerez: {secim}', ['secim' => $r['choice'] === 'all' ? __('tümünü kabul') : ($r['choice'] === 'necessary' ? __('yalnız zorunlu') : $r['choice'])]) . '</dt><dd>' . num((int)$r['c']) . '</dd>';
    admin_page(N_('İstatistik'), $h . '</dl></div></section></div>');
});

// ================================================================ ARAÇLAR VE BAKIM
route('GET', '/yonetim/araclar/', function () {
    require_admin(); $maint = setting('maintenance_mode') === '1';
    $cacheDir = page_cache_dir(); $cf = glob($cacheDir . '/*.html') ?: []; $cs = 0; foreach ($cf as $f) $cs += (int)@filesize($f);
    $dbsize = (float)val('SELECT COALESCE(SUM(data_length+index_length),0) FROM information_schema.tables WHERE table_schema=DATABASE()');
    $att = one('SELECT COUNT(*) c, COALESCE(SUM(file_size),0) s FROM attachments') ?: ['c' => 0, 's' => 0];
    $free = @disk_free_space(cfg('storage')) ?: 0;
    $exts = []; foreach (['pdo_mysql', 'gd', 'intl', 'mbstring', 'curl', 'zlib', 'fileinfo', 'openssl'] as $x) $exts[] = '<span class="prefix ' . (extension_loaded($x) ? 'green' : 'red') . '">' . $x . '</span>';
    $h = '<h1 class="page">' . __e('Önbellek ve bakım') . '</h1><p class="lead">' . __e('Sunucuyu hafif tutan düzenli işler ve acil durum araçları.') . '</p>';
    $h .= '<div class="grid2"><section class="card"><div class="card-h">' . __e('Hızlı işlemler') . '</div><div class="card-b tools">';
    $item = fn($t, $d, $btn) => '<div class="tool-row"><div><b>' . $t . '</b><div class="hint">' . $d . '</div></div>' . $btn . '</div>';
    $h .= $item(__e('Sayfa önbelleğini temizle'), e(__n('Ziyaretçilere sunulan hazır sayfalar ({n} dosya, {boyut}) silinir; ilk istekte yeniden üretilir.', 'Ziyaretçilere sunulan hazır sayfalar ({n} dosya, {boyut}) silinir; ilk istekte yeniden üretilir.', count($cf), ['boyut' => fmt_bytes($cs)])), adm_btn('/yonetim/araclar/onbellek/', __e('Temizle'), [], 'sm'))
         . $item(__e('Sayaçları yeniden hesapla'), __e('Forum, konu ve üye mesaj sayıları ile son mesaj bilgileri veriden yeniden üretilir.'), adm_btn('/yonetim/araclar/say/', __e('Hesapla'), [], 'sm', __('Tüm sayaçlar yeniden hesaplansın mı?')))
         . $item(__e('Eski kayıtları temizle'), __e('Okunmuş eski bildirimler, süresi dolmuş hız sınırı kayıtları, gönderilmiş e-postalar ve eski “okundu” izleri silinir (veritabanı küçülür).'), adm_btn('/yonetim/araclar/temizle/', __e('Temizle'), [], 'sm', __('Eski kayıtlar silinsin mi?')))
         . $item(__e('Bakım modu:') . ' ' . ($maint ? '<span class="prefix red">' . __e('AÇIK') . '</span>' : '<span class="prefix green">' . __e('kapalı') . '</span>'), __e('Açıkken yalnızca yöneticiler siteyi görür; ziyaretçilere bakım mesajı gösterilir.'), adm_btn('/yonetim/araclar/bakim/', $maint ? __e('Bakımı kapat') : __e('Bakım modunu aç'), [], $maint ? 'ok sm' : 'warn sm', $maint ? '' : __('Site ziyaretçilere kapatılacak. Emin misiniz?')))
         . $item(__e('Test e-postası'), __e('Hesabınızdaki adrese deneme e-postası gönderir (SMTP ayarlarını sınamak için).'), adm_btn('/yonetim/araclar/test-eposta/', __e('Gönder'), [], 'sm'))
         . $item(__e('E-posta kuyruğunu şimdi işle'), __e('Bekleyen bildirim e-postaları gönderilir.'), adm_btn('/yonetim/araclar/kuyruk/', __e('Şimdi gönder'), [], 'sm'));
    $h .= '</div></section><section class="card"><div class="card-h">' . __e('Sistem durumu') . '</div><div class="card-b"><dl class="kv">'
        . '<dt>PHP</dt><dd>' . e(PHP_VERSION) . ' · ' . e(PHP_SAPI) . '</dd><dt>MySQL</dt><dd>' . e((string)val('SELECT VERSION()')) . '</dd>'
        . '<dt>' . __e('Veritabanı boyutu') . '</dt><dd>' . fmt_bytes($dbsize) . '</dd><dt>' . __e('Ek dosyalar') . '</dt><dd>' . __e('{n} dosya · {boyut}', ['n' => num((int)$att['c']), 'boyut' => fmt_bytes((float)$att['s'])]) . '</dd>'
        . '<dt>' . __e('Boş disk alanı') . '</dt><dd>' . fmt_bytes((float)$free) . '</dd><dt>' . __e('Yükleme sınırı') . '</dt><dd>' . __e('{yukleme} (gönderi: {post})', ['yukleme' => ini_get('upload_max_filesize'), 'post' => ini_get('post_max_size')]) . '</dd>'
        . '<dt>' . __e('Bellek sınırı') . '</dt><dd>' . e(ini_get('memory_limit')) . '</dd><dt>' . __e('Eklentiler (PHP)') . '</dt><dd>' . implode(' ', $exts) . '</dd>'
        . '<dt>' . __e('Sayfa önbelleği') . '</dt><dd>' . (setting('page_cache', '1') === '1' ? __e('açık ({n} sn)', ['n' => (int)setting('page_cache_ttl', '300')]) : __e('kapalı')) . '</dd>'
        . '<dt>' . __e('Hata ayıklama') . '</dt><dd>' . (cfg('debug') ? '<span class="prefix red">' . __e('AÇIK') . '</span> ' . __e('(canlıda kapatın: config.php → debug=false)') : '<span class="prefix green">' . __e('kapalı') . '</span>') . '</dd>'
        . '<dt>HTTPS</dt><dd>' . ((!empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? '<span class="prefix green">' . __e('evet') . '</span>' : '<span class="prefix orange">' . __e('hayır (yerel/HTTP)') . '</span>') . '</dd>'
        . '</dl></div></section></div>';
    admin_page(N_('Önbellek ve bakım'), $h);
});
route('POST', '/yonetim/araclar/(?<act>[a-z-]+)/', function (string $act) {
    csrf_check(); $me = require_admin(); $msg = __('Tamam.');
    switch ($act) {
        case 'onbellek':
            $n = 0; foreach (glob(page_cache_dir() . '/*.html') ?: [] as $f) { if (@unlink($f)) $n++; }
            page_cache_bump(); $msg = __n('{n} önbellek dosyası silindi.', '{n} önbellek dosyası silindi.', $n); break;
        case 'say':
            q("UPDATE users u LEFT JOIN (SELECT user_id, COUNT(*) c FROM posts WHERE state='visible' GROUP BY user_id) x ON x.user_id=u.id SET u.message_count=COALESCE(x.c,0)");
            q("UPDATE threads t LEFT JOIN (SELECT thread_id, COUNT(*) c FROM posts WHERE state='visible' GROUP BY thread_id) x ON x.thread_id=t.id SET t.reply_count=GREATEST(COALESCE(x.c,1)-1,0)");
            foreach (all('SELECT id FROM nodes') as $n) recount_node((int)$n['id']);
            page_cache_bump(); $msg = __('Forum, konu ve üye sayaçları yeniden hesaplandı.'); break;
        case 'temizle':
            [$a, $b, $c, $d] = db_cleanup();
            $msg = __('Temizlendi: hız sınırı {a}, bildirim {b}, e-posta {c}, okundu izi {d} kayıt.', ['a' => $a, 'b' => $b, 'c' => $c, 'd' => $d]); break;
        case 'bakim':
            $v = setting('maintenance_mode') === '1' ? '0' : '1'; q('REPLACE INTO settings (k,v) VALUES (?,?)', ['maintenance_mode', $v]); page_cache_bump();
            $msg = $v === '1' ? __('Bakım modu AÇILDI. Yalnızca yöneticiler siteyi görebilir.') : __('Bakım modu kapatıldı.'); break;
        case 'test-eposta':
            [$mSub, $mBody] = __in(lang_of_user((int)$me['id']), fn() => [__('Test e-postası — {forum}', ['forum' => setting('board_title')]), __("Merhaba,\n\nBu ileti, forum yönetim panelinden gönderilen bir sınama e-postasıdır. Bunu okuyorsanız e-posta ayarlarınız çalışıyor.")]);          // e-posta ALICININ dilinde
            queue_mail((string)$me['email'], (string)$me['username'], $mSub, $mBody, ['category' => 'test', 'user_id' => (int)$me['id']]);
            [$ok, $bad] = process_mail_queue(5);
            if (setting('mail_enabled') !== '1') $msg = __('E-posta gönderimi KAPALI olduğu için ileti yalnızca günlük dosyasına yazıldı (Ayarlar → E-posta).');
            else $msg = $bad ? __('Gönderilemedi: {hata}', ['hata' => (string)val('SELECT error FROM mail_queue WHERE sent_at=0 ORDER BY id DESC LIMIT 1')]) : __('Test e-postası {eposta} adresine gönderildi.', ['eposta' => $me['email']]);
            break;
        case 'kuyruk': [$ok, $bad] = process_mail_queue(50); $msg = __('Kuyruk işlendi: {ok} gönderildi, {bad} hata.', ['ok' => $ok, 'bad' => $bad]); break;
        default: not_found();
    }
    mod_log('arac_' . $act, 'tool'); flash($msg); redirect($act === 'kuyruk' || $act === 'test-eposta' ? '/yonetim/eposta/' : '/yonetim/araclar/');
});

// ================================================================ KONU VE MESAJ YÖNETİMİ
route('GET', '/yonetim/icerik/', function () {
    require_mod(); $tur = get('tur') === 'mesaj' ? 'mesaj' : 'konu'; $qs = get('q'); $un = get('uye'); $ip = get('ip'); $st = get('durum', 'visible'); $node = (int)get('forum'); $page = max(1, (int)get('sayfa', '1')); $per = 30;
    if (!in_array($st, ['visible', 'moderated', 'deleted', 'all'], true)) $st = 'visible';
    $nodes = all("SELECT id,title FROM nodes WHERE type='forum' ORDER BY title");
    $h = '<h1 class="page">' . __e('Konu ve mesajlar') . '</h1><p class="lead">' . __e('Konu ve mesajları arayın, toplu olarak kilitleyin, taşıyın, silin veya geri getirin.') . '</p>';
    $h .= adm_tabs([['konu', __('Konular'), '/yonetim/icerik/?tur=konu'], ['mesaj', __('Mesajlar'), '/yonetim/icerik/?tur=mesaj']], $tur);
    $h .= '<form class="row filters" method="get"><input type="hidden" name="tur" value="' . $tur . '"><input name="q" value="' . e($qs) . '" placeholder="' . ($tur === 'konu' ? __e('Konu başlığında ara') : __e('Mesaj metninde ara')) . '" style="max-width:260px"><input name="uye" value="' . e($un) . '" placeholder="' . __e('Üye adı') . '" style="max-width:170px">';
    if ($tur === 'mesaj') $h .= '<input name="ip" value="' . e($ip) . '" placeholder="' . __e('IP adresi') . '" style="max-width:150px">';
    $h .= '<select name="forum" style="max-width:220px"><option value="0">' . __e('Tüm forumlar') . '</option>';
    foreach ($nodes as $n) $h .= '<option value="' . (int)$n['id'] . '"' . ($node === (int)$n['id'] ? ' selected' : '') . '>' . e($n['title']) . '</option>';
    $h .= '</select><select name="durum" style="max-width:160px">';
    foreach (['visible' => __('Yayında'), 'moderated' => __('Onay bekleyen'), 'deleted' => __('Silinmiş'), 'all' => __('Hepsi')] as $k => $l) $h .= '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    $h .= '</select><button class="btn">' . __e('Ara') . '</button></form>';

    $w = ['1=1']; $p = [];
    if ($st !== 'all') { $w[] = ($tur === 'konu' ? 't.state' : 'p.state') . '=?'; $p[] = $st; }
    if ($node) { $w[] = 't.node_id=?'; $p[] = $node; }
    if ($un !== '') { $w[] = ($tur === 'konu' ? 't.username' : 'p.username') . '=?'; $p[] = $un; }
    if ($tur === 'konu') {
        if ($qs !== '') { $w[] = 't.title LIKE ?'; $p[] = '%' . $qs . '%'; }
        $W = implode(' AND ', $w); $total = (int)val("SELECT COUNT(*) FROM threads t WHERE $W", $p); $pg = paginate($total, $per, $page);
        $rows = all("SELECT t.*, n.title ntitle FROM threads t LEFT JOIN nodes n ON n.id=t.node_id WHERE $W ORDER BY t.last_post_at DESC LIMIT $per OFFSET {$pg['offset']}", $p);
        $h .= '<form method="post" action="/yonetim/icerik/toplu/">' . csrf_field() . '<input type="hidden" name="tur" value="konu"><section class="card"><div class="tscroll"><table class="t"><tr><th style="width:34px"><input type="checkbox" id="chkall"></th><th>' . __e('Konu') . '</th><th>' . __e('Forum') . '</th><th>' . __e('Yazar') . '</th><th>' . __e('Yanıt') . '</th><th>' . __e('Son mesaj') . '</th><th>' . __e('Durum') . '</th></tr>';
        foreach ($rows as $t) $h .= '<tr><td><input type="checkbox" name="ids[]" value="' . (int)$t['id'] . '"></td><td><a href="' . e(url_thread($t)) . '" target="_blank">' . e(mb_strimwidth($t['title'], 0, 80, '…')) . '</a>'
            . ($t['sticky'] ? ' <span class="prefix orange">' . __e('Sabit') . '</span>' : '') . (!$t['is_open'] ? ' <span class="prefix red">' . __e('Kilitli') . '</span>' : '') . '</td><td>' . e($t['ntitle'] ?? '') . '</td><td>' . e($t['username']) . '</td><td class="nw">' . num((int)$t['reply_count']) . '</td><td class="nw">' . e(fdatetime((int)$t['last_post_at'])) . '</td><td class="nw">' . e($t['state']) . '</td></tr>';
        if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Kayıt bulunamadı.') . '</div></td></tr>';
        $h .= '</table></div><div class="card-b bulk"><select name="act"><option value="">' . __e('Toplu işlem seçin…') . '</option><option value="kilitle">' . __e('Kilitle') . '</option><option value="ac">' . __e('Kilidi aç') . '</option><option value="sabitle">' . __e('Sabitle') . '</option><option value="sabit-kaldir">' . __e('Sabitlemeyi kaldır') . '</option><option value="tasi">' . __e('Başka foruma taşı →') . '</option><option value="sil">' . __e('Sil (gizle)') . '</option><option value="geri-al">' . __e('Geri getir') . '</option></select>'
            . '<select name="hedef"><option value="0">' . __e('Hedef forum (taşıma için)') . '</option>';
        foreach ($nodes as $n) $h .= '<option value="' . (int)$n['id'] . '">' . e($n['title']) . '</option>';
        $h .= '</select><button class="btn" data-confirm-msg="' . __e('Seçili konulara işlem uygulansın mı?') . '">' . __e('Uygula') . '</button></div></section></form>';
    } else {
        if ($qs !== '') { $w[] = 'p.message LIKE ?'; $p[] = '%' . $qs . '%'; }
        if ($ip !== '') { $w[] = 'p.ip=?'; $p[] = $ip; }
        $W = implode(' AND ', $w); $total = (int)val("SELECT COUNT(*) FROM posts p JOIN threads t ON t.id=p.thread_id WHERE $W", $p); $pg = paginate($total, $per, $page);
        $rows = all("SELECT p.id,p.username,p.created_at,p.message,p.state,p.ip,p.thread_id,t.title,t.id tid FROM posts p JOIN threads t ON t.id=p.thread_id WHERE $W ORDER BY p.id DESC LIMIT $per OFFSET {$pg['offset']}", $p);
        $h .= '<form method="post" action="/yonetim/icerik/toplu/">' . csrf_field() . '<input type="hidden" name="tur" value="mesaj"><section class="card"><div class="tscroll"><table class="t"><tr><th style="width:34px"><input type="checkbox" id="chkall"></th><th>' . __e('Mesaj') . '</th><th>' . __e('Konu') . '</th><th>' . __e('Yazar') . '</th><th>IP</th><th>' . __e('Tarih') . '</th><th>' . __e('Durum') . '</th></tr>';
        foreach ($rows as $r) $h .= '<tr><td><input type="checkbox" name="ids[]" value="' . (int)$r['id'] . '"></td><td><a href="' . e(url_post((int)$r['id'])) . '" target="_blank">' . e(BBCode::plain((string)$r['message'], 90)) . '</a></td><td>' . e(mb_strimwidth($r['title'], 0, 40, '…')) . '</td><td>' . e($r['username']) . '</td><td class="nw">' . e((string)$r['ip']) . '</td><td class="nw">' . e(fdatetime((int)$r['created_at'])) . '</td><td class="nw">' . e($r['state']) . '</td></tr>';
        if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Kayıt bulunamadı.') . '</div></td></tr>';
        $h .= '</table></div><div class="card-b bulk"><select name="act"><option value="">' . __e('Toplu işlem seçin…') . '</option><option value="sil">' . __e('Sil (gizle)') . '</option><option value="geri-al">' . __e('Geri getir') . '</option><option value="onayla">' . __e('Onayla (yayına al)') . '</option></select><button class="btn">' . __e('Uygula') . '</button></div></section></form>';
    }
    $qsb = http_build_query(array_filter(['tur' => $tur, 'q' => $qs, 'uye' => $un, 'ip' => $ip, 'forum' => $node ?: '', 'durum' => $st]));
    $h .= '<p class="hint">' . e(__n('{n} kayıt', '{n} kayıt', $total)) . '</p>' . pager($pg, fn($i) => '/yonetim/icerik/?' . $qsb . '&sayfa=' . $i)
        . '<script>var a=document.getElementById("chkall");if(a)a.addEventListener("change",function(){document.querySelectorAll("input[name=\'ids[]\']").forEach(function(c){c.checked=a.checked})});</script>';
    admin_page(N_('Konu ve mesajlar'), $h);
});
route('POST', '/yonetim/icerik/toplu/', function () {
    csrf_check(); require_mod(); $tur = post('tur') === 'mesaj' ? 'mesaj' : 'konu'; $act = post('act');
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : []))));
    $ids = array_slice($ids, 0, 200);
    if (!$ids || $act === '') { flash(__('Önce kayıt ve işlem seçin.'), 'err'); redirect(admin_back('/yonetim/icerik/')); }
    $in = implode(',', $ids); $touchNodes = []; $touchThreads = []; $touchUsers = [];
    if ($tur === 'konu') {
        foreach (all("SELECT id,node_id FROM threads WHERE id IN ($in)") as $t) $touchNodes[(int)$t['node_id']] = true;
        switch ($act) {
            case 'kilitle': q("UPDATE threads SET is_open=0 WHERE id IN ($in)"); break;
            case 'ac': q("UPDATE threads SET is_open=1 WHERE id IN ($in)"); break;
            case 'sabitle': q("UPDATE threads SET sticky=1 WHERE id IN ($in)"); break;
            case 'sabit-kaldir': q("UPDATE threads SET sticky=0 WHERE id IN ($in)"); break;
            case 'sil': q("UPDATE threads SET state='deleted', deleted_by=?, deleted_at=?, delete_reason=? WHERE id IN ($in)", [me()['id'], time(), __('Yönetimden toplu silme')]); break;
            case 'geri-al': q("UPDATE threads SET state='visible', deleted_by=0, deleted_at=0, delete_reason='' WHERE id IN ($in)"); break;
            case 'tasi':
                $to = (int)post('hedef'); if (!val("SELECT 1 FROM nodes WHERE id=? AND type='forum'", [$to])) { flash(__('Geçerli bir hedef forum seçin.'), 'err'); redirect('/yonetim/icerik/'); }
                q("UPDATE threads SET node_id=? WHERE id IN ($in)", [$to]); $touchNodes[$to] = true; break;
            default: flash(__('Geçersiz işlem.'), 'err'); redirect('/yonetim/icerik/');
        }
    } else {
        foreach (all("SELECT p.id,p.thread_id,p.user_id,t.node_id FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.id IN ($in)") as $r) { $touchThreads[(int)$r['thread_id']] = true; $touchNodes[(int)$r['node_id']] = true; $touchUsers[(int)$r['user_id']] = true; }
        switch ($act) {
            case 'sil': q("UPDATE posts SET state='deleted', deleted_by=?, deleted_at=?, delete_reason=? WHERE id IN ($in)", [me()['id'], time(), __('Yönetimden toplu silme')]); break;
            case 'geri-al': case 'onayla': q("UPDATE posts SET state='visible', deleted_by=0, deleted_at=0, delete_reason='' WHERE id IN ($in)"); break;
            default: flash(__('Geçersiz işlem.'), 'err'); redirect('/yonetim/icerik/');
        }
        foreach (array_keys($touchThreads) as $tid) recount_thread($tid);
        foreach (array_keys($touchUsers) as $uid) recount_user($uid);
    }
    foreach (array_keys($touchNodes) as $nid) recount_node($nid);
    $actNames = ['kilitle' => N_('kilitle'), 'ac' => N_('ac'), 'sabitle' => N_('sabitle'), 'sabit-kaldir' => N_('sabit-kaldir'), 'tasi' => N_('tasi'), 'sil' => N_('sil'), 'geri-al' => N_('geri-al'), 'onayla' => N_('onayla')];       // işlem kodları: Türkçe çıktı kod adıyla aynı kalır, diğer dillerde okunur ad görünür
    page_cache_bump(); mod_log('toplu_' . $tur . '_' . $act, $tur, 0, __n('{n} kayıt', '{n} kayıt', count($ids))); flash(__n('{n} kayıt için “{islem}” işlemi uygulandı.', '{n} kayıt için “{islem}” işlemi uygulandı.', count($ids), ['islem' => __($actNames[$act] ?? $act)]));
    redirect(admin_back('/yonetim/icerik/'));
});

// ================================================================ YASAKLAR
route('GET', '/yonetim/yasaklar/', function () {
    require_mod();
    $rows = all('SELECT b.*, u.username, u.id uid, m.username by_name FROM bans b JOIN users u ON u.id=b.user_id LEFT JOIN users m ON m.id=b.by_user_id ORDER BY b.created_at DESC LIMIT 200');
    $h = '<h1 class="page">' . __e('Yasaklı üyeler') . '</h1><p class="lead">' . __e('Yasaklı üye giriş yapamaz ve yeni mesaj yazamaz. Süre verirseniz yasak süresi dolunca kendiliğinden kalkar.') . '</p>';
    $h .= '<section class="card"><div class="card-h">' . __e('Üye yasakla') . '</div><div class="card-b"><form method="post" action="/yonetim/yasaklar/ekle/" class="row">' . csrf_field()
        . '<input name="username" placeholder="' . __e('Üye adı') . '" required style="max-width:200px"><input name="reason" placeholder="' . __e('Gerekçe (üyeye gösterilmez)') . '" style="max-width:300px"><input name="days" type="number" min="0" value="0" title="' . __e('Gün (0 = süresiz)') . '" style="max-width:110px"><button class="btn danger">' . __e('Yasakla') . '</button></form><p class="hint" style="margin-top:8px">' . __e('Süre: gün cinsinden; 0 = süresiz.') . '</p></div></section>';
    $h .= '<section class="card"><table class="t"><tr><th>' . __e('Üye') . '</th><th>' . __e('Gerekçe') . '</th><th>' . __e('Veren') . '</th><th>' . __e('Başlangıç') . '</th><th>' . __e('Bitiş') . '</th><th></th></tr>';
    foreach ($rows as $r) $h .= '<tr><td><a href="/yonetim/uye/' . (int)$r['uid'] . '/">' . e($r['username']) . '</a></td><td>' . e((string)$r['reason']) . '</td><td>' . e((string)$r['by_name']) . '</td><td>' . e(fdate((int)$r['created_at'])) . '</td><td>' . ((int)$r['ends_at'] ? e(fdate((int)$r['ends_at'])) : __e('Süresiz')) . '</td><td>' . adm_btn('/yonetim/yasaklar/kaldir/' . (int)$r['uid'] . '/', __e('Yasağı kaldır'), [], 'sm') . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="6"><div class="empty">' . __e('Yasaklı üye yok.') . '</div></td></tr>';
    $h .= '</table></section>';
    if (is_admin()) $h .= '<p class="hint">' . __h('Yasaklı IP adresleri ve e-posta kalıpları için: {guvenlik} ve {uyelik}.', ['guvenlik' => '<a href="/yonetim/ayarlar/guvenlik/">' . __e('Ayarlar → Güvenlik') . '</a>', 'uyelik' => '<a href="/yonetim/ayarlar/uyelik/">' . __e('Ayarlar → Üyelik') . '</a>']) . '</p>';
    admin_page(N_('Yasaklar'), $h);
});
route('POST', '/yonetim/yasaklar/ekle/', function () {
    csrf_check(); $me = require_mod(); $u = one('SELECT * FROM users WHERE username_lc=?', [mb_strtolower(post('username'))]);
    if (!$u) { flash(__('Böyle bir üye yok.'), 'err'); redirect('/yonetim/yasaklar/'); }
    if ($u['is_admin'] || (int)$u['id'] === (int)$me['id'] || ($u['is_mod'] && !is_admin())) { flash(__('Bu üye yasaklanamaz.'), 'err'); redirect('/yonetim/yasaklar/'); }
    $days = max(0, (int)post('days'));
    q('UPDATE users SET is_banned=1 WHERE id=?', [$u['id']]);
    q('REPLACE INTO bans (user_id,by_user_id,reason,created_at,ends_at) VALUES (?,?,?,?,?)', [$u['id'], $me['id'], mb_substr(post('reason'), 0, 250), time(), $days ? time() + $days * 86400 : 0]);
    mod_log('ban', 'user', (int)$u['id'], $u['username'] . ($days ? ' (' . __n('{n} gün', '{n} gün', $days) . ')' : ' (' . __('süresiz') . ')')); flash(__('{ad} yasaklandı.', ['ad' => $u['username']])); redirect('/yonetim/yasaklar/');
});
route('POST', '/yonetim/yasaklar/kaldir/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_mod(); q('UPDATE users SET is_banned=0 WHERE id=?', [(int)$id]); q('DELETE FROM bans WHERE user_id=?', [(int)$id]);
    mod_log('unban', 'user', (int)$id); flash(__('Yasak kaldırıldı.')); redirect('/yonetim/yasaklar/');
});

// ================================================================ UYARILAR
route('GET', '/yonetim/uyarilar/', function () {
    require_mod_cap('mod_warn'); $full = is_mod();       // grup izniyle girenler listeyi görür; üye yönetim sayfasına bağlantı ve «Kaldır» yalnızca moderatörde
    $rows = all('SELECT w.*, u.username, m.username by_name FROM warnings w JOIN users u ON u.id=w.user_id LEFT JOIN users m ON m.id=w.by_user_id ORDER BY w.created_at DESC LIMIT 200');
    $h = '<h1 class="page">' . __e('Uyarılar') . '</h1><p class="lead">' . __e('Üyelere verilen uyarılar. Uyarı puanı, süresi dolunca otomatik düşer. Yeni uyarıyı üyenin “Yönet” sayfasından veya bir mesajdaki «Uyar» bağlantısından verirsiniz.') . '</p><section class="card"><table class="t"><tr><th>' . __e('Üye') . '</th><th>' . __e('Başlık') . '</th><th>' . __e('Puan') . '</th><th>' . __e('Veren') . '</th><th>' . __e('Tarih') . '</th><th>' . __e('Geçerlilik') . '</th><th></th></tr>';
    foreach ($rows as $r) { $act = !$r['expires_at'] || $r['expires_at'] > time();
        $h .= '<tr><td><a href="' . ($full ? '/yonetim/uye/' . (int)$r['user_id'] . '/' : e(url_user(['username' => $r['username'], 'id' => $r['user_id']]))) . '">' . e($r['username']) . '</a></td><td>' . e($r['title']) . '</td><td>' . (int)$r['points'] . '</td><td>' . e((string)$r['by_name']) . '</td><td>' . e(fdate((int)$r['created_at'])) . '</td><td>' . ($r['expires_at'] ? ($act ? __e('Bitiş: {tarih}', ['tarih' => fdate((int)$r['expires_at'])]) : '<span class="hint">' . __e('sona erdi') . '</span>') : __e('Süresiz')) . '</td><td>' . (!$full ? '' : adm_btn('/yonetim/uyarilar/sil/' . (int)$r['id'] . '/', __e('Kaldır'), [], 'danger sm', __('Uyarı kaldırılsın mı?'))) . '</td></tr>'; }
    if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Uyarı yok.') . '</div></td></tr>';
    admin_page(N_('Uyarılar'), $h . '</table></section>');
});
route('POST', '/yonetim/uyarilar/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_mod(); $w = one('SELECT user_id FROM warnings WHERE id=?', [(int)$id]);
    if ($w) { q('DELETE FROM warnings WHERE id=?', [(int)$id]); q('UPDATE users SET warning_points=(SELECT COALESCE(SUM(points),0) FROM warnings WHERE user_id=? AND (expires_at=0 OR expires_at>?)) WHERE id=?', [$w['user_id'], time(), $w['user_id']]); mod_log('warning_del', 'user', (int)$w['user_id']); }
    flash(__('Uyarı kaldırıldı.')); redirect('/yonetim/uyarilar/');
});

// ================================================================ DUYURULAR (site geneli bildirim şeritleri)
route('GET', '/yonetim/duyuru/', function () {
    require_admin(); $rows = all('SELECT * FROM notices ORDER BY display_order,id');
    $h = '<h1 class="page">' . __e('Duyurular') . '</h1><p class="lead">' . __e('Sitenin her sayfasının üstünde görünen duyuru şeritleri (kampanya, bakım haberi, üyelik daveti vb.). Metin BBCode kullanabilir.') . '</p>';
    $h .= '<section class="card"><table class="t"><tr><th>' . __e('Başlık') . '</th><th>' . __e('Durum') . '</th><th>' . __e('Sıra') . '</th><th></th></tr>';
    foreach ($rows as $n) $h .= '<tr><td>' . e($n['title']) . '</td><td>' . ($n['active'] ? '<span class="prefix green">' . __e('Yayında') . '</span>' : '<span class="prefix">' . __e('Kapalı') . '</span>') . ($n['only_search'] ? ' <span class="prefix orange">' . __e('yalnız aramadan gelenlere') . '</span>' : '') . '</td><td>' . (int)$n['display_order'] . '</td><td><a class="btn ghost sm" href="/yonetim/duyuru/' . (int)$n['id'] . '/">' . __e('Düzenle') . '</a> ' . adm_btn('/yonetim/duyuru/sil/' . (int)$n['id'] . '/', __e('Sil'), [], 'danger sm', __('Duyuru silinsin mi?')) . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="4"><div class="empty">' . __e('Duyuru yok.') . '</div></td></tr>';
    admin_page(N_('Duyurular'), $h . '</table></section><a class="btn" href="/yonetim/duyuru/0/">+ ' . __e('Yeni duyuru') . '</a>');
});
route('GET', '/yonetim/duyuru/(?<id>\d+)/', function (string $id) {
    require_admin(); $n = (int)$id ? (one('SELECT * FROM notices WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'message' => '', 'active' => 1, 'dismissible' => 1, 'style' => 'primary', 'only_search' => 0, 'display_order' => 10];
    $chk = fn($k, $l, $help = '') => '<label class="sw"><input type="hidden" name="' . $k . '" value="0"><input type="checkbox" name="' . $k . '" value="1"' . ($n[$k] ? ' checked' : '') . '><span class="tg"></span><span>' . $l . '</span></label>' . ($help ? '<div class="sw-help">' . $help . '</div>' : '');
    $h = '<h1 class="page">' . ($n['id'] ? __e('Duyuruyu düzenle') : __e('Yeni duyuru')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
       . '<label>' . __e('Başlık (yalnızca yönetimde görünür)') . '</label><input name="title" value="' . e($n['title']) . '" required maxlength="150"><label>' . __e('Metin (BBCode)') . '</label><textarea name="message" style="min-height:130px" required>' . e($n['message']) . '</textarea>'
       . '<label>' . __e('Renk') . '</label><select name="style" style="max-width:240px">';
    foreach (['primary' => __('Mavi (genel)'), 'info' => __('Açık mavi (bilgi)'), 'warn' => __('Turuncu (uyarı)'), 'danger' => __('Kırmızı (önemli)'), 'ok' => __('Yeşil (iyi haber)')] as $k => $l) $h .= '<option value="' . $k . '"' . ($n['style'] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    $h .= '</select><label>' . __e('Sıra') . '</label><input name="display_order" type="number" value="' . (int)$n['display_order'] . '" style="max-width:120px">'
       . $chk('active', __e('Yayında')) . $chk('dismissible', __e('Ziyaretçi kapatabilsin')) . $chk('only_search', __e('Yalnızca arama motorundan gelenlere göster'), __e('Google/Bing vb. yönlendirmesiyle gelen ziyaretçiler (üyelik daveti için ideal).'))
       . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/duyuru/">' . __e('Vazgeç') . '</a></div></form>';
    admin_page(N_('Duyuru'), $h);
});
route('POST', '/yonetim/duyuru/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    $f = ['title' => mb_substr(post('title'), 0, 150), 'message' => mb_substr((string)($_POST['message'] ?? ''), 0, 5000), 'active' => post('active') === '1' ? 1 : 0, 'dismissible' => post('dismissible') === '1' ? 1 : 0,
          'style' => in_array(post('style'), ['primary', 'info', 'warn', 'danger', 'ok'], true) ? post('style') : 'primary', 'only_search' => post('only_search') === '1' ? 1 : 0, 'display_order' => (int)post('display_order')];
    if ($f['title'] === '' || trim($f['message']) === '') { flash(__('Başlık ve metin gerekli.'), 'err'); redirect('/yonetim/duyuru/' . $id . '/'); }
    if ($id) { $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($f))); q("UPDATE notices SET $set WHERE id=?", array_merge(array_values($f), [$id])); } else insert('notices', $f);
    page_cache_bump(); mod_log('notice_save', 'notice', $id, $f['title']); flash(__('Duyuru kaydedildi.')); redirect('/yonetim/duyuru/');
});
route('POST', '/yonetim/duyuru/sil/(?<id>\d+)/', function (string $id) { csrf_check(); require_admin(); q('DELETE FROM notices WHERE id=?', [(int)$id]); page_cache_bump(); flash(__('Duyuru silindi.')); redirect('/yonetim/duyuru/'); });

// ================================================================ E-POSTA KUYRUĞU → app/routes_x_eposta.php (Genel bakış, Kuyruk, Engel listesi, Geri dönenler, Teslim edilebilirlik; /yonetim/eposta/yeniden/ ve /temizle/ orada)

// ================================================================ İLETİŞİM MESAJLARI
route('GET', '/yonetim/iletisim/', function () {
    require_admin(); $all = get('durum') === 'tum';
    $rows = all('SELECT * FROM contact_messages ' . ($all ? '' : 'WHERE handled=0 ') . 'ORDER BY created_at DESC LIMIT 100');
    $h = '<h1 class="page">' . __e('İletişim mesajları') . '</h1><p class="lead">' . __e('“Bize ulaşın” formundan gelenler. Yanıtlamak için e-posta bağlantısını kullanın; işiniz bitince “Tamamlandı” deyin.') . '</p>'
       . adm_tabs([['a', __('Bekleyenler'), '/yonetim/iletisim/'], ['t', __('Tümü'), '/yonetim/iletisim/?durum=tum']], $all ? 't' : 'a') . '<section class="card">';
    foreach ($rows as $r) $h .= '<div class="alert-item"><b>' . e($r['subject']) . '</b> — ' . e($r['name']) . ' &lt;<a href="mailto:' . e($r['email']) . '?subject=' . rawurlencode('Re: ' . $r['subject']) . '">' . e($r['email']) . '</a>&gt; · ' . e(fdatetime((int)$r['created_at'])) . ($r['handled'] ? ' <span class="prefix green">' . __e('Tamamlandı') . '</span>' : '')
        . '<div style="margin:6px 0;white-space:pre-wrap">' . e($r['message']) . '</div><div class="hint">IP: ' . e((string)$r['ip']) . '</div><div class="row" style="margin-top:6px">' . (!$r['handled'] ? adm_btn('/yonetim/iletisim/tamam/' . (int)$r['id'] . '/', __e('Tamamlandı'), [], 'sm') : '') . adm_btn('/yonetim/iletisim/sil/' . (int)$r['id'] . '/', __e('Sil'), [], 'danger sm', __('Mesaj silinsin mi?')) . '</div></div>';
    if (!$rows) $h .= '<div class="empty">' . __e('Mesaj yok.') . '</div>';
    admin_page(N_('İletişim mesajları'), $h . '</section>');
});
route('POST', '/yonetim/iletisim/(?<a>tamam|sil)/(?<id>\d+)/', function (string $a, string $id) {
    csrf_check(); require_admin();
    if ($a === 'tamam') q('UPDATE contact_messages SET handled=1 WHERE id=?', [(int)$id]); else q('DELETE FROM contact_messages WHERE id=?', [(int)$id]);
    redirect('/yonetim/iletisim/');
});
