<?php
declare(strict_types=1);
if (!function_exists('add_action')) { http_response_code(404); exit; }
/** Reklam Yönetimi eklentisi — çekirdeğin eklenti API'si üzerine kuruludur (örnek eklenti). */

/** Konum etiketleri: N_() çeviri anahtarı olarak işaretler (const dizide işlev çağrılamadığından define()); gösterirken __($etiket). */
define('REKLAM_SLOTS', [
    'head'               => N_('Sayfa <head> kodu (AdSense otomatik reklam vb.; çerez onayı gerekir)'),
    'content_top'        => N_('Sayfa üstü (tüm sayfalar)'),
    'content_bottom'     => N_('Sayfa altı (tüm sayfalar)'),
    'forum_list_top'     => N_('Ana sayfa — en üst (Son mesajlar öncesi)'),
    'before_nodes'       => N_('Ana sayfa — Son mesajlar ile kategoriler arası'),
    'between_categories' => N_('Ana sayfa — kategoriler arası'),
    'forum_list_bottom'  => N_('Ana sayfa — kategoriler sonrası'),
    'sidebar_bottom'     => N_('Kenar çubuğu — alt (tüm sayfalarda)'),
    'node_top'           => N_('Forum sayfası — liste üstü'),
    'thread_top'         => N_('Konu — mesajlar üstü'),
    'between_posts'      => N_('Konu — her 5 mesajdan sonra'),
    'thread_bottom'      => N_('Konu — mesajlar altı'),
]);

/** plugin.json'daki ad ve açıklama (Yönetim → Eklentiler sayfasında gösterilir) çeviri anahtarıdır; çıkarım aracı görsün diye burada işaretlenir (çalışma anında çağrılmaz). */
function reklam_meta_strings(): array
{
    return [N_('Reklam Yönetimi'), N_('Forumun her bölgesine reklam yerleştirir: afiş ve HTML/JS kodu, konum, tarih aralığı, forum hedefleme, üye grubu hariç tutma, gösterim/tıklama istatistiği, ads.txt ve harici reklam ağları için güvenlik izinleri.')];
}

function reklam_is_bot(): bool { return (bool)preg_match('~bot|crawl|spider|slurp|facebookexternalhit|bingpreview|headless~i', $_SERVER['HTTP_USER_AGENT'] ?? ''); }

/** Konuma uygun, etkin ve hedefe uyan reklamlardan ağırlıklı rastgele birini seçer. */
function reklam_pick(string $slot, array $ctx): ?array
{
    $now = time();
    $ads = all('SELECT * FROM ads WHERE slot=? AND active=1 AND (starts_at=0 OR starts_at<=?) AND (ends_at=0 OR ends_at>=?)', [$slot, $now, $now]);
    $u = me(); $gid = $u ? (string)$u['group_id'] : '1'; $node = (int)($ctx['node'] ?? 0);
    $ok = [];
    foreach ($ads as $a) {
        if ($a['exclude_groups'] !== '' && in_array($gid, explode(',', $a['exclude_groups']), true)) continue;
        if ($u && ($u['is_admin']) && plugin_setting('reklam', 'hide_for_admins', '1') === '1') continue;
        if ($a['node_ids'] !== '' && $node && !in_array((string)$node, explode(',', $a['node_ids']), true)) continue;
        if ($a['node_ids'] !== '' && !$node) continue;
        if (!empty($a['consent']) && setting('cookie_banner', '1') === '1' && ($_COOKIE['ybsf_consent'] ?? '') !== 'all') continue;
        $ok[] = $a;
    }
    if (!$ok) return null;
    $total = array_sum(array_map(fn($a) => max(1, (int)$a['weight']), $ok)); $r = random_int(1, $total);
    foreach ($ok as $a) { $r -= max(1, (int)$a['weight']); if ($r <= 0) return $a; }
    return $ok[0];
}

add_action('ad_slot', function (string $slot, array $ctx = []) {
    $a = reklam_pick($slot, $ctx); if (!$a) return;
    if (!reklam_is_bot()) {
        q('UPDATE ads SET views=views+1 WHERE id=?', [$a['id']]);
        q('INSERT INTO ad_stats (ad_id,day,views) VALUES (?,CURDATE(),1) ON DUPLICATE KEY UPDATE views=views+1', [$a['id']]);
    }
    $bare = !empty($a['bare']);
    echo '<div class="ybs-ad ybs-ad-' . e($slot) . ($bare ? ' bare' : '') . '" data-ad="' . (int)$a['id'] . '">' . ($bare ? '' : '<span class="ybs-ad-label">' . __e('Reklam') . '</span>');
    if ($a['kind'] === 'image' && $a['image_url'] !== '') {
        $img = '<img src="' . e($a['image_url']) . '" alt="' . e($a['alt'] ?: $a['title']) . '" loading="lazy" referrerpolicy="no-referrer">';
        echo $a['link_url'] !== '' ? '<a href="/r/' . (int)$a['id'] . '/" rel="sponsored nofollow noopener" target="_blank">' . $img . '</a>' : $img;
    } else {
        echo (string)$a['html'];            // yalnızca yöneticinin girdiği güvenilir HTML/JS
    }
    echo '</div>';
});

// <head> içine konan reklam kodları (ör. AdSense otomatik reklam betiği) — yalnızca çerez onayından sonra
// (consent_head bir "alan işaretçisi"dir: sayfa önbelleğe alınsa bile onay durumu HER İSTEKTE ayrı değerlendirilir)
add_action('consent_head', function () {
    if (setting('cookie_banner', '1') === '1' && ($_COOKIE['ybsf_consent'] ?? '') !== 'all') return;
    $u = me(); if ($u && $u['is_admin'] && plugin_setting('reklam', 'hide_for_admins', '1') === '1') return;
    foreach (all("SELECT html FROM ads WHERE slot='head' AND active=1 AND kind='html'") as $a) echo (string)$a['html'], "\n";
});

// reklam stilleri
add_action('head', function () { echo '<style>.ybs-ad{position:relative;margin:0 0 14px;text-align:center;background:var(--card);border:1px solid var(--line);border-radius:6px;padding:16px 10px 10px;overflow:hidden}.ybs-ad img{max-width:100%;height:auto;border-radius:3px}.ybs-ad-label{position:absolute;top:2px;left:8px;font-size:10px;letter-spacing:.5px;color:var(--muted);text-transform:uppercase}.ybs-ad iframe{max-width:100%}.ybs-ad.bare{border:0;background:none;padding:0;margin:0 0 16px;text-align:left;overflow:visible}</style>'; });

// CSP: harici reklam ağları için yönetimden eklenen adresler
add_filter('csp_extra', function (string $csp) {
    $hosts = array_filter(array_map('trim', preg_split('~[\s,]+~', (string)plugin_setting('reklam', 'csp_hosts', ''))));
    $hosts = array_filter($hosts, fn($h) => (bool)preg_match('~^https://[a-z0-9*.-]+(:\d+)?$~i', $h));
    if (!$hosts) return $csp;
    $add = implode(' ', $hosts);
    foreach (['script-src', 'frame-src', 'img-src', 'connect-src'] as $d) {
        if (preg_match('~(^|; )' . $d . ' [^;]*~', $csp)) $csp = preg_replace('~(^|; )(' . $d . ' [^;]*)~', '$1$2 ' . $add, $csp, 1);
        else $csp .= '; ' . $d . " 'self' " . $add;
    }
    return $csp;
});

// tıklama sayacı + yönlendirme
plugin_route('GET', '/r/(?<id>\d+)/', function (string $id) {
    $a = one('SELECT * FROM ads WHERE id=? AND active=1', [(int)$id]);
    if (!$a || !preg_match('~^https?://~i', $a['link_url'])) not_found();
    if (!reklam_is_bot() && rate_limit('adclick:' . client_ip() . ':' . $a['id'], 5, 3600)) {
        q('UPDATE ads SET clicks=clicks+1 WHERE id=?', [$a['id']]);
        q('INSERT INTO ad_stats (ad_id,day,clicks) VALUES (?,CURDATE(),1) ON DUPLICATE KEY UPDATE clicks=clicks+1', [$a['id']]);
    }
    header('Referrer-Policy: no-referrer'); redirect($a['link_url'], 302);
});
plugin_route('GET', '/ads\.txt', function () { header('Content-Type: text/plain; charset=utf-8'); echo (string)plugin_setting('reklam', 'ads_txt', ''); exit; });

// yönetim menüsü + sayfalar
add_filter('admin_menu', function (array $tabs) { $tabs[] = ['/yonetim/reklamlar/', N_('Reklamlar'), 'dollar']; return $tabs; });      // menü etiketini ve başlığı çekirdek (admin_layout / admin_page) çevirir: N_() ile verilir, çift çeviri olmaz

plugin_route('GET', '/yonetim/reklamlar/', function () {
    require_admin(); $ads = all('SELECT * FROM ads ORDER BY active DESC, slot, id'); $tk = e(csrf_token());
    $tot = one('SELECT COALESCE(SUM(views),0) v, COALESCE(SUM(clicks),0) c FROM ads');
    $h = '<div class="page-head"><h1 class="page">' . __e('Reklamlar') . '</h1><div class="row"><a class="btn ghost" href="/yonetim/reklamlar/ayar/">' . __e('Ayarlar / ads.txt') . '</a><a class="btn" href="/yonetim/reklam/0/">+ ' . __e('Yeni reklam') . '</a></div></div>';
    $h .= '<div class="tiles"><div class="tile"><div class="l">' . __e('Reklam sayısı') . '</div><div class="n">' . count($ads) . '</div></div><div class="tile"><div class="l">' . __e('Toplam gösterim') . '</div><div class="n">' . num((int)$tot['v']) . '</div></div><div class="tile"><div class="l">' . __e('Toplam tıklama') . '</div><div class="n">' . num((int)$tot['c']) . '</div></div></div>';
    $h .= '<section class="card"><table class="t"><tr><th>' . __e('Reklam') . '</th><th>' . __e('Konum') . '</th><th>' . __e('Tür') . '</th><th>' . __e('Gösterim') . '</th><th>' . __e('Tıklama') . '</th><th>' . __e('TO') . '</th><th>' . __e('Durum') . '</th><th></th></tr>';
    foreach ($ads as $a) {
        $ctr = $a['views'] ? round($a['clicks'] * 100 / $a['views'], 2) . '%' : '—';
        $exp = $a['ends_at'] && $a['ends_at'] < time() ? ' <span class="prefix red">' . __e('Süresi doldu') . '</span>' : '';
        $h .= '<tr><td><b>' . e($a['title']) . '</b>' . $exp . '</td><td>' . e(isset(REKLAM_SLOTS[$a['slot']]) ? __(REKLAM_SLOTS[$a['slot']]) : $a['slot']) . '</td><td>' . e($a['kind']) . '</td><td>' . num((int)$a['views']) . '</td><td>' . num((int)$a['clicks']) . '</td><td>' . $ctr . '</td>'
           . '<td>' . ($a['active'] ? '<span class="prefix green">' . __e('Yayında') . '</span>' : '<span class="prefix">' . __e('Kapalı') . '</span>') . '</td><td style="white-space:nowrap"><a href="/yonetim/reklam/' . (int)$a['id'] . '/">' . __e('Düzenle') . '</a> '
           . '<form method="post" action="/yonetim/reklam/' . (int)$a['id'] . '/ac-kapa/" style="display:inline"><input type="hidden" name="_t" value="' . $tk . '"><button class="btn sm ghost">' . ($a['active'] ? __e('Kapat') : __e('Aç')) . '</button></form> '
           . '<form method="post" action="/yonetim/reklam/' . (int)$a['id'] . '/sil/" style="display:inline" data-confirm="' . e(__('Reklam silinsin mi?')) . '"><input type="hidden" name="_t" value="' . $tk . '"><button class="btn sm danger">' . __e('Sil') . '</button></form></td></tr>';
    }
    if (!$ads) $h .= '<tr><td colspan="8" class="empty">' . __e('Henüz reklam yok. “Yeni reklam” ile ekleyin.') . '</td></tr>';
    admin_page(N_('Reklamlar'), $h . '</table></section>');
});

plugin_route('GET', '/yonetim/reklam/(?<id>\d+)/', function (string $id) {
    require_admin();
    $a = (int)$id ? (one('SELECT * FROM ads WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'slot' => 'thread_top', 'kind' => 'image', 'html' => '', 'image_url' => '', 'link_url' => '', 'alt' => '', 'weight' => 1, 'active' => 1, 'starts_at' => 0, 'ends_at' => 0, 'exclude_groups' => '', 'node_ids' => '', 'consent' => 0, 'bare' => 0];
    $groups = all('SELECT id,title FROM groups_ ORDER BY id'); $ex = $a['exclude_groups'] === '' ? [] : explode(',', $a['exclude_groups']);
    $d = fn($t) => $t ? date('Y-m-d', (int)$t) : '';
    $h = '<h1 class="page">' . ($a['id'] ? __e('Reklamı düzenle') : __e('Yeni reklam')) . '</h1><form method="post" enctype="multipart/form-data" class="form wide"><input type="hidden" name="_t" value="' . e(csrf_token()) . '">';
    $h .= '<label>' . __e('Başlık (yalnızca yönetimde görünür)') . '</label><input name="title" value="' . e($a['title']) . '" required maxlength="150">';
    $h .= '<label>' . __e('Konum') . '</label><select name="slot">'; foreach (REKLAM_SLOTS as $k => $l) $h .= '<option value="' . $k . '"' . ($a['slot'] === $k ? ' selected' : '') . '>' . e(__($l)) . '</option>'; $h .= '</select>';
    $h .= '<label>' . __e('Tür') . '</label><select name="kind"><option value="image"' . ($a['kind'] === 'image' ? ' selected' : '') . '>' . __e('Afiş (resim + bağlantı)') . '</option><option value="html"' . ($a['kind'] === 'html' ? ' selected' : '') . '>' . __e('HTML / JavaScript kodu (Google AdSense vb.)') . '</option></select>';
    $h .= '<fieldset style="border:1px solid var(--line);padding:4px 14px 12px;margin-top:10px;border-radius:5px"><legend class="hint">' . __e('Afiş ayarları') . '</legend><label>' . __e('Resim adresi (https://…) veya yükle') . '</label><input name="image_url" value="' . e($a['image_url']) . '"><input type="file" name="image_file" accept="image/png,image/jpeg,image/gif,image/webp" style="margin-top:6px"><label>' . __e('Tıklayınca gidilecek adres') . '</label><input name="link_url" value="' . e($a['link_url']) . '" placeholder="https://…"><label>' . __e('Alternatif metin') . '</label><input name="alt" value="' . e($a['alt']) . '"></fieldset>';
    $h .= '<label>' . __e('HTML / JS kodu (yalnızca “HTML” türünde)') . '</label><textarea name="html" style="min-height:130px;font-family:monospace;font-size:13px">' . e((string)$a['html']) . '</textarea><div class="hint">' . __e('Harici ağ kullanıyorsanız adresini “Ayarlar” bölümünde güvenlik izin listesine ekleyin.') . '</div>';
    $h .= '<div class="row"><div><label>' . __e('Ağırlık (çok reklamda döndürme oranı)') . '</label><input name="weight" type="number" min="1" max="100" value="' . (int)$a['weight'] . '" style="max-width:130px"></div><div><label>' . __e('Başlangıç') . '</label><input name="starts" type="date" value="' . $d($a['starts_at']) . '"></div><div><label>' . __e('Bitiş') . '</label><input name="ends" type="date" value="' . $d($a['ends_at']) . '"></div></div>';
    $h .= '<label>' . __e('Yalnızca bu forumlarda göster (düğüm numaraları, virgülle; boş = hepsi)') . '</label><input name="node_ids" value="' . e($a['node_ids']) . '" placeholder="21,92">';
    $h .= '<label>' . __e('Bu gruplara GÖSTERME') . '</label><div class="row">'; foreach ($groups as $g) $h .= '<label style="margin:0;font-weight:400"><input type="checkbox" name="ex[]" value="' . (int)$g['id'] . '" style="width:auto"' . (in_array((string)$g['id'], $ex, true) ? ' checked' : '') . '> ' . e($g['title']) . '</label>'; $h .= '</div>';
    $h .= '<label class="sw"><input type="checkbox" name="active" value="1"' . ($a['active'] ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Yayında') . '</span></label>'
        . '<label class="sw"><input type="checkbox" name="consent" value="1"' . (!empty($a['consent']) ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Çerez onayı gerekir (AdSense/izleme betikleri için)') . '</span></label><div class="sw-help">' . __e('Ziyaretçi “Tümünü kabul et” demeden gösterilmez (KVKK/GDPR).') . '</div>'
        . '<label class="sw"><input type="checkbox" name="bare" value="1"' . (!empty($a['bare']) ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Çerçevesiz göster (“Reklam” etiketi olmadan, vitrin gibi)') . '</span></label>'
        . '<div style="margin-top:14px"><button class="btn">' . __e('Kaydet') . '</button></div></form>';
    admin_page(N_('Reklam'), $h);
});
plugin_route('POST', '/yonetim/reklam/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    $slot = array_key_exists(post('slot'), REKLAM_SLOTS) ? post('slot') : 'thread_top';
    $img = post('image_url');
    if (!empty($_FILES['image_file']['tmp_name']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
        $info = @getimagesize($_FILES['image_file']['tmp_name']);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
        if ($ext && $_FILES['image_file']['size'] < 3 * 1048576) {
            $dir = plugin_dir('reklam') . '/assets/yuklenen'; @mkdir($dir, 0775, true);
            $name = bin2hex(random_bytes(8)) . '.' . $ext; move_uploaded_file($_FILES['image_file']['tmp_name'], "$dir/$name");
            $img = plugin_asset('reklam', 'yuklenen/' . $name);
        } else flash(__('Afiş yüklenemedi (png/jpg/gif/webp, en çok 3 MB).'), 'err');
    }
    if ($img !== '' && !preg_match('~^(https?://|/)~i', $img)) $img = '';
    $link = post('link_url'); if ($link !== '' && !preg_match('~^https?://~i', $link)) $link = '';
    $nodes = implode(',', array_filter(array_map('intval', explode(',', post('node_ids')))));
    $f = ['title' => mb_substr(post('title'), 0, 150), 'slot' => $slot, 'kind' => post('kind') === 'html' ? 'html' : 'image', 'html' => (string)($_POST['html'] ?? ''), 'image_url' => $img, 'link_url' => $link,
          'alt' => mb_substr(post('alt'), 0, 200), 'weight' => max(1, min(100, (int)post('weight'))), 'active' => post('active') === '1' ? 1 : 0,
          'starts_at' => post('starts') ? (int)strtotime(post('starts') . ' 00:00:00') : 0, 'ends_at' => post('ends') ? (int)strtotime(post('ends') . ' 23:59:59') : 0,
          'exclude_groups' => implode(',', array_map('intval', (array)($_POST['ex'] ?? []))), 'node_ids' => $nodes,
          'consent' => post('consent') === '1' ? 1 : 0, 'bare' => post('bare') === '1' ? 1 : 0];
    if ($id) { $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($f))); q("UPDATE ads SET $set WHERE id=?", array_merge(array_values($f), [$id])); }
    else { $f['created_at'] = time(); $id = insert('ads', $f); }
    page_cache_bump(); mod_log('ad_save', 'ad', $id, $f['title']); flash(__('Reklam kaydedildi.')); redirect('/yonetim/reklamlar/');
});
plugin_route('POST', '/yonetim/reklam/(?<id>\d+)/ac-kapa/', function (string $id) { csrf_check(); require_admin(); q('UPDATE ads SET active=1-active WHERE id=?', [(int)$id]); page_cache_bump(); redirect('/yonetim/reklamlar/'); });
plugin_route('POST', '/yonetim/reklam/(?<id>\d+)/sil/', function (string $id) { csrf_check(); require_admin(); q('DELETE FROM ads WHERE id=?', [(int)$id]); q('DELETE FROM ad_stats WHERE ad_id=?', [(int)$id]); page_cache_bump(); mod_log('ad_delete', 'ad', (int)$id); redirect('/yonetim/reklamlar/'); });

plugin_route('GET', '/yonetim/reklamlar/ayar/', function () {
    require_admin();
    $h = '<h1 class="page">' . __e('Reklam ayarları') . '</h1><form method="post" class="form wide"><input type="hidden" name="_t" value="' . e(csrf_token()) . '">'
       . '<label>' . __e('Güvenlik izin listesi: harici reklam ağı adresleri (https://…, boşluk veya virgülle)') . '</label><textarea name="csp_hosts" style="min-height:90px">' . e((string)plugin_setting('reklam', 'csp_hosts', '')) . '</textarea>'
       . '<div class="hint">' . __e('Örnek (AdSense): https://pagead2.googlesyndication.com https://*.googlesyndication.com https://*.doubleclick.net https://googleads.g.doubleclick.net https://tpc.googlesyndication.com') . '</div>'
       . '<label><input type="checkbox" name="hide_for_admins" value="1" style="width:auto" ' . (plugin_setting('reklam', 'hide_for_admins', '1') === '1' ? 'checked' : '') . '> ' . __e('Yöneticilere reklam gösterme') . '</label>'
       . '<label>' . __e('ads.txt içeriği (/ads.txt adresinde yayınlanır)') . '</label><textarea name="ads_txt" style="min-height:90px;font-family:monospace">' . e((string)plugin_setting('reklam', 'ads_txt', '')) . '</textarea>'
       . '<div style="margin-top:14px"><button class="btn">' . __e('Kaydet') . '</button></div></form>';
    admin_page(N_('Reklam ayarları'), $h);
});
plugin_route('POST', '/yonetim/reklamlar/ayar/', function () {
    csrf_check(); require_admin();
    plugin_set('reklam', 'csp_hosts', trim((string)($_POST['csp_hosts'] ?? ''))); plugin_set('reklam', 'ads_txt', (string)($_POST['ads_txt'] ?? ''));
    plugin_set('reklam', 'hide_for_admins', post('hide_for_admins') === '1' ? '1' : '0'); page_cache_bump(); flash(__('Ayarlar kaydedildi.')); redirect('/yonetim/reklamlar/ayar/');
});
