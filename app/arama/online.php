<?php
declare(strict_types=1);
/**
 * «Şu anki ziyaretçiler» (/online/) + çevrimiçi üye izleme.
 *  - İzleme: giriş yapmış üyenin her tam sayfa görüntülemesinde (layout'un body_top olayı) `online_activity` tablosuna TEK indeksli UPSERT yazılır;
 *    oturum başına en çok 60 sn'de bir (adres değişince ≥15 sn). İşlem hata verirse sayfa etkilenmez (olay işleyicisi hataları yutar) ve oturum boyunca tekrar denenmez.
 *  - Kayıtlı konum TUTULMAZ: tür + kimlik saklanır, görüntülenirken konu/forum/üye başlığı GÜNCEL ve görüntüleyene görünürlük kuralıyla okunur (silinen/onay bekleyen konu başlığı sızmaz).
 *    Özel alanlar (hesap, mesajlar, yönetim, arama sorgusu…) yalnızca genel bir ifade olarak kaydedilir; adres/sorgu saklanmaz.
 *  - Gizlilik: üyenin «çevrimiçi durumunu göster» / «şu anki etkinliğini göster» tercihleri (user_prefs: show_online_status / show_current_activity; varsayılan açık) uygulanır;
 *    yönetici/moderatör herkesi, üye kendini her zaman görür.
 *  - Ziyaretçi (giriş yapmamış) sayısı İZLENMEZ: sayfa önbelleği ziyaretçiye PHP çalıştırmadan hazır sayfa verir, bu yüzden ziyaretçi görüntülemesi doğru ve ucuz sayılamaz.
 */

const AR_ONLINE_PER_PAGE = 50;

/** İstek yolu → [tür, kimlik, adres, başlık anlık görüntüsü]. Özel sayfalar için adres/başlık boş bırakılır. */
function ar_presence_classify(string $path): array
{
    // Dönen dördüncü değer yalnızca `online_activity.label` sütununa yazılan iç anlık görüntüdür; ekranda GÖSTERİLMEZ (konum cümlesi ar_online_where() ile görüntüleme anında dile göre üretilir).
    if ($path === '/') return ['home', 0, '/', 'Ana sayfa'];    // i18n-ok
    if (preg_match('~^/threads/(?:[^/]*?\.)?(\d+)/~', $path, $m)) {
        $t = one("SELECT id,title,state FROM threads WHERE id=?", [(int)$m[1]]);
        return $t && $t['state'] === 'visible' ? ['thread', (int)$t['id'], url_thread($t), (string)$t['title']] : ['other', 0, '', ''];
    }
    if (preg_match('~^/forums/(?:[^/]*?\.)?(\d+)/~', $path, $m) || preg_match('~^/forums/([^/.]+)/~', $path, $m2)) {
        $n = isset($m[1]) && ctype_digit($m[1]) ? node_get((int)$m[1]) : one('SELECT * FROM nodes WHERE node_name=? LIMIT 1', [(string)($m2[1] ?? '')]);
        return $n ? ['node', (int)$n['id'], url_node($n), (string)$n['title']] : ['other', 0, '', ''];
    }
    if (preg_match('~^/members/(?:[^/]*?\.)?(\d+)/~', $path, $m)) {
        $u = one("SELECT id,username FROM users WHERE id=? AND state='valid'", [(int)$m[1]]);
        return $u ? ['member', (int)$u['id'], url_user($u), (string)$u['username']] : ['other', 0, '', ''];
    }
    if ($path === '/uyeler/' || $path === '/members/') return ['members', 0, '/uyeler/', 'Üye listesi'];    // i18n-ok
    if (str_starts_with($path, '/ara/')) return ['search', 0, '/ara/', 'Arama']; // i18n-ok — arama sorgusu kaydedilmez
    if (preg_match('~^/(neler-yeni|son-mesajlar|yeni-mesajlar|son-etkinlik|yeni-profil-mesajlari|haber-akisi)/~', $path)) return ['new', 0, '/neler-yeni/', 'Neler yeni'];    // i18n-ok
    if (str_starts_with($path, '/online/')) return ['online', 0, '/online/', 'Şu anki ziyaretçiler'];    // i18n-ok
    if (preg_match('~^/(yardim|bize-ulasin|kurallar)/~', $path)) return ['help', 0, '', 'Yardım'];    // i18n-ok
    return ['other', 0, '', ''];
}
/** Üyenin geçerli isteğini kaydeder (çağıran kısıtlama yapar; $force: kısıtlamayı atla). Hata verirse oturum boyunca bir daha denenmez. */
function ar_presence_touch(int $uid, bool $force = false): void
{
    if (!empty($_SESSION['ar_oa_err'])) return;
    $now = time(); $path = request_path(); $sig = md5($path);
    [$last, $lastSig] = (array)($_SESSION['ar_oa'] ?? [0, '']) + [0, ''];
    $age = $now - (int)$last;
    $touch = max(0, (int)setting('online_touch_seconds', '60')); $move = max(0, (int)setting('online_move_seconds', '15'));      // gizli ayarlar: yazma aralığı / adres değişince en kısa aralık (sn)
    if (!$force && $last && !($age >= $touch || ($lastSig !== $sig && $age >= $move))) return;
    try {
        [$kind, $ref, $url, $label] = ar_presence_classify($path);
        q('INSERT INTO online_activity (user_id,last_seen,kind,ref_id,url,label) VALUES (?,?,?,?,?,?)
           ON DUPLICATE KEY UPDATE last_seen=VALUES(last_seen), kind=VALUES(kind), ref_id=VALUES(ref_id), url=VALUES(url), label=VALUES(label)', [$uid, $now, $kind, $ref, mb_substr($url, 0, 255), mb_substr($label, 0, 255)]);
        $_SESSION['ar_oa'] = [$now, $sig];
        if (random_int(1, 150) === 1) q('DELETE FROM online_activity WHERE last_seen<?', [$now - 2 * 86400]);
    } catch (Throwable $e) { $_SESSION['ar_oa_err'] = 1; error_log('[arama] çevrimiçi izleme kapatıldı: ' . $e->getMessage()); }
}
/** layout'un body_top olayı: yalnızca giriş yapmış üyenin başarılı (200) GET sayfa görüntülemesi. */
function ar_presence_hook(): void
{
    if (!empty($GLOBALS['YBS_HEAD']) || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || http_response_code() !== 200) return;
    $u = me(); if (!$u) return;
    ar_presence_touch((int)$u['id']);
}

/** Konum cümlesi (HTML). Güncel veriyle çözülür; görünürlük yoksa genel ifade. */
function ar_online_where(array $r, array $res): string
{
    if ($r['kind'] === null) return '';                                   // henüz sayfa görüntülemesi kaydı yok (yalnızca son görülme zamanı var): konum uydurulmaz
    $kind = (string)$r['kind']; $id = (int)$r['ref_id'];
    switch ($kind) {
        case 'thread': if (isset($res['t'][$id])) return __h('Görüntülenen konu {baglanti}', ['baglanti' => '<a href="' . e(url_thread($res['t'][$id])) . '">' . e($res['t'][$id]['title']) . '</a>']); break;
        case 'node': if (isset($res['n'][$id])) return __h('Görüntülenen forum {baglanti}', ['baglanti' => '<a href="' . e(url_node($res['n'][$id])) . '">' . e($res['n'][$id]['title']) . '</a>']); break;
        case 'member': if (isset($res['u'][$id])) return __h('Görüntülenen üye profili {baglanti}', ['baglanti' => '<a href="' . e(url_user($res['u'][$id])) . '">' . e($res['u'][$id]['username']) . '</a>']); break;
        case 'home': return __e('Ana sayfa görüntüleniyor');
        case 'members': return __e('Üye listesi görüntüleniyor');
        case 'search': return __e('Arama yapıyor');
        case 'new': return __e('«Neler yeni» sayfalarına bakıyor');
        case 'online': return __e('Şu anki ziyaretçilere bakıyor');
        case 'help': return __e('Yardım sayfalarına bakıyor');
    }
    return __e('Forumda geziniyor');
}
/**
 * /online/ verisi. $tab: herkes | uyeler. Döner: rows (sayfadaki üyeler), total (görünen), hidden (gizli — yalnızca personel için sayı), pg, tab, window (dk), tabs (sekme listesi).
 */
function ar_online_data(string $tab, int $page): array
{
    $viewer = me(); $staff = $viewer && (!empty($viewer['is_admin']) || !empty($viewer['is_mod'])); $win = max(1, (int)setting('online_window', '15')); $cut = time() - $win * 60;
    // kimlikler iki ucuz indeksli sorguyla toplanır (IN (… UNION …) alt sorgusu MySQL 5.7'de üye başına yeniden çalışır → yavaş)
    $ids = array_values(array_unique(array_map('intval', array_merge(
        array_column(all('SELECT user_id FROM online_activity WHERE last_seen>? ORDER BY last_seen DESC LIMIT 500', [$cut]), 'user_id'),
        array_column(all('SELECT id FROM users WHERE last_seen>? ORDER BY last_seen DESC LIMIT 500', [$cut]), 'id')))));
    $rows = [];
    if ($ids) {
        $p = []; $in = ar_in(array_slice($ids, 0, 700), $p);
        $rows = all("SELECT u.id, u.username, u.avatar_ver, u.title, u.message_count, u.trophy_points, u.is_admin, u.is_mod, u.last_seen AS ulast, oa.last_seen AS alast, oa.kind, oa.ref_id
            FROM users u LEFT JOIN online_activity oa ON oa.user_id=u.id WHERE u.state='valid' AND u.id IN ($in)", $p);
        usort($rows, fn($a, $b) => [max((int)$b['ulast'], (int)$b['alast']), (int)$b['id']] <=> [max((int)$a['ulast'], (int)$a['alast']), (int)$a['id']]);
        $rows = array_slice($rows, 0, 500);
    }
    $prefs = [];
    if ($rows) {
        $p = ['show_online_status', 'show_current_activity']; $in = ar_in(array_map(fn($r) => (int)$r['id'], $rows), $p);
        foreach (all("SELECT user_id,k,v FROM user_prefs WHERE k IN (?,?) AND user_id IN ($in)", $p) as $x) $prefs[(int)$x['user_id']][$x['k']] = (string)$x['v'];
    }
    $vis = []; $hidden = 0; $t = []; $n = []; $uu = [];
    foreach ($rows as $r) {
        $id = (int)$r['id']; $self = $viewer && (int)$viewer['id'] === $id;
        $r['hide_online'] = ($prefs[$id]['show_online_status'] ?? '1') === '0'; $r['hide_act'] = ($prefs[$id]['show_current_activity'] ?? '1') === '0';
        if ($r['hide_online'] && !$staff && !$self) { $hidden++; continue; }
        if ($r['hide_online']) $hidden++;
        $r['last'] = max((int)$r['ulast'], (int)$r['alast']);
        $r['show_where'] = !$r['hide_act'] || $staff || $self;
        $vis[] = $r;
    }
    $total = count($vis); $pg = paginate($total, AR_ONLINE_PER_PAGE, $page); $slice = array_slice($vis, $pg['offset'], $pg['per']);
    // konum çözümleme: tek sorguda konu/forum/üye (görüntüleyenin görebildiği durumlar)
    $ids = ['thread' => [], 'node' => [], 'member' => []];
    foreach ($slice as $r) if ($r['show_where'] && isset($ids[$r['kind']]) && (int)$r['ref_id'] > 0) $ids[$r['kind']][] = (int)$r['ref_id'];
    $res = ['t' => [], 'n' => [], 'u' => []]; $st = ar_states();
    if ($ids['thread']) { $p = []; $in = ar_in($ids['thread'], $p); $sp = ar_in($st, $p); foreach (all("SELECT id,title FROM threads WHERE id IN ($in) AND state IN ($sp)", $p) as $x) $res['t'][(int)$x['id']] = $x; }
    if ($ids['node']) { $p = []; $in = ar_in($ids['node'], $p); foreach (all("SELECT * FROM nodes WHERE id IN ($in)", $p) as $x) $res['n'][(int)$x['id']] = $x; }
    if ($ids['member']) { $p = []; $in = ar_in($ids['member'], $p); foreach (all("SELECT id,username FROM users WHERE id IN ($in) AND state='valid'", $p) as $x) $res['u'][(int)$x['id']] = $x; }
    foreach ($slice as &$r) $r['where_html'] = $r['show_where'] ? ar_online_where($r, $res) : '';
    unset($r);
    return ['rows' => $slice, 'total' => $total, 'hidden' => $staff ? $hidden : 0, 'pg' => $pg, 'tab' => $tab, 'window' => $win, 'staff' => $staff, 'members' => (int)val("SELECT COUNT(*) FROM users WHERE state='valid'")];
}
