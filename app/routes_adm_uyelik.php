<?php
declare(strict_types=1);
/**
 * Üyelik ve ödül yönetimi (XenForo yönetim panelindeki karşılıkları):
 *   Ödüller (kupalar) · Ünvan merdiveni · Grup terfileri · Uyarı türleri · Özel profil alanları
 * Mantık: app/lib/rewards.php (ödül/puan/terfi) ve app/lib/fields.php (profil alanları).
 * Arayüz metinleri çevrilebilir yazılır (i18n: __e/__h/__n/N_); İngilizce karşılıklar lang/en/yonetim-2.json içindedir.
 */

add_filter('admin_menu_core', function (array $m): array {
    foreach ([['/yonetim/oduller/', N_('Ödüller (kupalar)'), 'check'], ['/yonetim/unvanlar/', N_('Ünvan merdiveni'), 'users'], ['/yonetim/terfiler/', N_('Grup terfileri'), 'shield'],
              ['/yonetim/uyari-turleri/', N_('Uyarı türleri'), 'alert'], ['/yonetim/profil-alanlari/', N_('Profil alanları'), 'file']] as [$u, $t, $i]) $m[N_('Üyeler')][] = [$u, $t, $i, 'admin'];
    return $m;
});
function adm_silform(string $action, string $confirm): string
{
    return '<form method="post" action="' . e($action) . '" style="display:inline" data-c="' . e($confirm) . '" onsubmit="return confirm(this.dataset.c)">' . csrf_field() . '<button class="btn ghost sm">' . __e('Sil') . '</button></form>';
}
/** Anahtar/açma düğmesi. $label ve $help HAZIR HTML'dir (çağıran __e() ile verir; kullanıcı verisi içeriyorsa e() ile kaçışlanmış olmalı). */
function adm_sw(string $name, string $label, $on, string $help = ''): string
{
    return '<label class="sw"><input type="hidden" name="' . $name . '" value="0"><input type="checkbox" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . '><span class="tg"></span><span>' . $label . '</span></label>' . ($help !== '' ? '<div class="hint">' . $help . '</div>' : '');
}
function adm_save(string $table, array $f, int $id): int
{
    if ($id) { q("UPDATE `$table` SET " . implode(',', array_map(fn($k) => "`$k`=?", array_keys($f))) . ' WHERE id=?', array_merge(array_values($f), [$id])); return $id; }
    return insert($table, $f);
}

// ================================================================ ödüller (kupalar)
function trophy_criteria_text(int $msg, int $rea): string
{
    if (!$msg && !$rea) return __('Elle verilir (otomatik ölçüt yok)');
    return $rea ? __n('En az {n} mesaj ve {r} tepki puanı', 'En az {n} mesaj ve {r} tepki puanı', $msg, ['r' => num($rea)]) : __n('En az {n} mesaj', 'En az {n} mesaj', $msg);
}
route('GET', '/yonetim/oduller/', function () {
    require_admin();
    $rows = all('SELECT t.*, (SELECT COUNT(*) FROM user_trophies ut WHERE ut.trophy_id=t.id) AS n FROM trophies t ORDER BY t.points, t.id');
    $h = '<h1 class="page">' . __e('Ödüller (kupalar)') . '</h1><p class="lead">'
       . __h('Üyeler mesaj yazıp tepki aldıkça bu ödülleri kendiliğinden kazanır. Ödül puanları toplanır; mesajın yanındaki ünvan (Er, Onbaşı, …) {unvan}ne göre bu puandan belirlenir. İki ölçüt birlikte aranır (ikisi de gerekir); ikisi de 0 ise ödül otomatik verilmez.',
             ['unvan' => '<a href="/yonetim/unvanlar/">' . __e('ünvan merdiveni') . '</a>']) . '</p>'
       . '<section class="card"><table class="t"><tr><th>' . __e('Ödül') . '</th><th>' . __e('Ölçüt') . '</th><th>' . __e('Puan') . '</th><th>' . __e('Kazanan üye') . '</th><th></th></tr>';
    foreach ($rows as $t) $h .= '<tr><td><b>' . e($t['title']) . '</b></td><td>' . e(trophy_criteria_text((int)$t['min_messages'], (int)$t['min_reactions'])) . '</td><td>' . (int)$t['points'] . '</td><td>' . num((int)$t['n'])
        . '</td><td style="white-space:nowrap"><a class="btn ghost sm" href="/yonetim/odul/' . (int)$t['id'] . '/">' . __e('Düzenle') . '</a> ' . adm_silform('/yonetim/odul/sil/' . (int)$t['id'] . '/', __('Bu ödül ve üyelerin bu ödül kazanımları silinsin mi? Üyelerin ödül puanı yeniden hesaplanır.')) . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="5"><div class="empty">' . __e('Ödül yok.') . '</div></td></tr>';
    $h .= '</table></section><div class="row" style="margin-top:12px"><a class="btn" href="/yonetim/odul/0/">' . __e('+ Yeni ödül') . '</a>'
        . '<form method="post" action="/yonetim/oduller/hesapla/" style="display:inline">' . csrf_field() . '<button class="btn ghost">' . __e('Yeniden hesapla') . '</button></form></div>'
        . '<p class="hint">' . __e('«Yeniden hesapla»: tüm üyeler için eksik ödülleri verir, ödül puanlarını kazanımların toplamıyla eşitler ve grup terfilerini uygular. Ödül ya da terfi kuralını kaydettiğinizde bu işlem kendiliğinden yapılır; ayrıca bir üye mesaj yazdığında ya da tepki aldığında kendi ödülleri anında güncellenir.') . '</p>';
    admin_page(N_('Ödüller (kupalar)'), $h);
});
route('GET', '/yonetim/odul/(?<id>\d+)/', function (string $id) {
    require_admin();
    $t = (int)$id ? (one('SELECT * FROM trophies WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'description' => '', 'points' => 10, 'min_messages' => 0, 'min_reactions' => 0, 'display_order' => 0];
    $num = fn(string $n, string $l, $v, string $help = '') => '<label>' . $l . '</label><input name="' . $n . '" type="number" value="' . (int)$v . '" min="0" max="10000000" style="max-width:180px">' . ($help !== '' ? '<div class="hint">' . $help . '</div>' : '');
    $h = '<h1 class="page">' . ($t['id'] ? __e('Ödülü düzenle') : __e('Yeni ödül')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
       . '<label>' . __e('Ad (üyenin gördüğü ödül adı)') . '</label><input name="title" value="' . e($t['title']) . '" required maxlength="100">'
       . '<label>' . __e('Açıklama') . '</label><input name="description" value="' . e($t['description']) . '" maxlength="255"><div class="hint">' . __e('Boş bırakırsanız ölçütlerden otomatik yazılır.') . '</div>'
       . $num('points', __e('Ödül puanı'), $t['points'], __e('Üyenin ödül puanı = kazandığı ödüllerin puanlarının toplamı.'))
       . $num('min_messages', __e('En az mesaj sayısı'), $t['min_messages'])
       . $num('min_reactions', __e('En az tepki puanı'), $t['min_reactions'], __e('Üyenin aldığı beğeni/tepkilerin toplam puanı (profilindeki «Tepki puanı»).'))
       . $num('display_order', __e('Sıra'), $t['display_order'])
       . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/oduller/">' . __e('Vazgeç') . '</a></div></form>';
    admin_page(N_('Ödül'), $h);
});
route('POST', '/yonetim/odul/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; $title = mb_substr(post('title'), 0, 100);
    if ($title === '') { flash(__('Ödül adı gerekli.'), 'err'); redirect('/yonetim/odul/' . $id . '/'); }
    $msg = max(0, min(10000000, (int)post('min_messages'))); $rea = max(0, min(10000000, (int)post('min_reactions')));
    $id = adm_save('trophies', ['title' => $title, 'description' => mb_substr(post('description'), 0, 255) ?: trophy_criteria_text($msg, $rea), 'points' => max(0, min(100000, (int)post('points'))),
        'min_messages' => $msg, 'min_reactions' => $rea, 'display_order' => (int)post('display_order')], $id);
    [$a, $b, $c] = rewards_recalc_all(); page_cache_bump(); mod_log('trophy_save', 'trophy', $id, $title);
    flash(__('Ödül kaydedildi. Yeni verilen ödül: {a} · puanı değişen üye: {b} · terfi alan üye: {c}.', ['a' => $a, 'b' => $b, 'c' => $c])); redirect('/yonetim/oduller/');
});
route('POST', '/yonetim/odul/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    q('DELETE FROM user_trophies WHERE trophy_id=?', [$id]); q('DELETE FROM trophies WHERE id=?', [$id]); rewards_recalc_all(); page_cache_bump(); mod_log('trophy_delete', 'trophy', $id);
    flash(__('Ödül silindi; üyelerin ödül puanları yeniden hesaplandı.')); redirect('/yonetim/oduller/');
});
route('POST', '/yonetim/oduller/hesapla/', function () {
    csrf_check(); require_admin(); [$a, $b, $c] = rewards_recalc_all(); page_cache_bump(); mod_log('rewards_recalc', 'trophy', 0, "$a/$b/$c");
    flash(__('Yeniden hesaplandı. Yeni verilen ödül: {a} · puanı değişen üye: {b} · terfi alan üye: {c}.', ['a' => $a, 'b' => $b, 'c' => $c])); redirect('/yonetim/oduller/');
});

// ================================================================ ünvan merdiveni
route('GET', '/yonetim/unvanlar/', function () {
    require_admin(); $rows = all('SELECT * FROM user_titles ORDER BY min_points');
    $h = '<h1 class="page">' . __e('Ünvan merdiveni') . '</h1><p class="lead">'
       . __h('Mesajın ve profilin yanında görünen ünvan, üyenin {oduller} göre belirlenir: puanı «En az puan» değerine ulaşan üye, ulaştığı en yüksek satırdaki ünvanı alır. Kendisine özel ünvan verilen üyede o görünür. Ünvanın neye göre belirleneceği (ödül puanı / mesaj sayısı) {ayar} bölümünde seçilir.',
             ['oduller' => '<a href="/yonetim/oduller/">' . __e('ödül puanına') . '</a>', 'ayar' => '<a href="/yonetim/ayarlar/uyelik/">' . __e('Ayarlar → Üyelik') . '</a>']) . '</p>'
       . '<form method="post" class="form"><section class="card"><table class="t"><tr><th style="width:200px">' . __e('En az puan') . '</th><th>' . __e('Ünvan') . '</th></tr>';
    foreach ($rows as $r) $h .= '<tr><td><input name="pts[]" type="number" min="0" max="100000000" value="' . (int)$r['min_points'] . '"></td><td><input name="ttl[]" value="' . e($r['title']) . '" maxlength="80"></td></tr>';
    for ($k = 0; $k < 3; $k++) $h .= '<tr><td><input name="pts[]" type="number" min="0" max="100000000" placeholder="' . __e('puan') . '"></td><td><input name="ttl[]" maxlength="80" placeholder="' . __e('Yeni ünvan') . '"></td></tr>';
    admin_page(N_('Ünvan merdiveni'), $h . '</table></section>' . csrf_field() . '<div class="savebar"><button class="btn">' . __e('Kaydet') . '</button></div>'
        . '<p class="hint">' . __e('Bir ünvanı silmek için ünvan kutusunu boşaltıp kaydedin. En az bir ünvan kalmalıdır.') . '</p></form>');
});
route('POST', '/yonetim/unvanlar/', function () {
    csrf_check(); require_admin();
    $pts = $_POST['pts'] ?? []; $ttl = $_POST['ttl'] ?? []; $map = [];
    foreach (is_array($pts) ? $pts : [] as $i => $p) {
        $t = is_array($ttl) && is_string($ttl[$i] ?? null) ? trim(mb_substr($ttl[$i], 0, 80)) : ''; $p = is_string($p) ? trim($p) : '';
        if ($t !== '' && $p !== '' && ctype_digit($p)) $map[(int)min((int)$p, 100000000)] = $t;
    }
    if (!$map) { flash(__('En az bir ünvan (puan + ad) gerekli.'), 'err'); redirect('/yonetim/unvanlar/'); }
    $db = db(); $db->beginTransaction();
    try { $db->exec('DELETE FROM user_titles'); $st = $db->prepare('INSERT INTO user_titles (min_points,title) VALUES (?,?)'); foreach ($map as $p => $t) $st->execute([$p, $t]); $db->commit(); }
    catch (Throwable $e) { $db->rollBack(); flash(__('Kaydedilemedi.'), 'err'); redirect('/yonetim/unvanlar/'); }
    page_cache_bump();
    mod_log('titles_save', 'settings', 0, count($map) . ' ünvan');        // i18n-ok: yönetim günlüğü kaydı (veritabanına yazılır, arayüz metni değil)
    flash(__n('Ünvan merdiveni kaydedildi ({n} ünvan).', 'Ünvan merdiveni kaydedildi ({n} ünvan).', count($map))); redirect('/yonetim/unvanlar/');
});

// ================================================================ grup terfileri
function promotion_summary(array $p, array $gname): string
{
    $o = [];
    if ($p['need_valid']) $o[] = __('durumu geçerli');
    if ((int)$p['min_messages']) $o[] = __n('{n} mesaj', '{n} mesaj', (int)$p['min_messages']);
    if ((int)$p['min_points']) $o[] = __n('{n} ödül puanı', '{n} ödül puanı', (int)$p['min_points']);
    if (trim((string)$p['need_groups']) !== '') $o[] = __('şu gruplardan birinde: {gruplar}', ['gruplar' => implode(', ', array_map(fn($g) => $gname[(int)$g] ?? "#$g", array_filter(explode(',', (string)$p['need_groups']))))]);
    return $o ? implode(' · ', $o) : __('ölçüt yok (herkes)');
}
route('GET', '/yonetim/terfiler/', function () {
    require_admin(); $gname = array_column(all('SELECT id,title FROM groups_'), 'title', 'id'); $rows = all('SELECT * FROM group_promotions ORDER BY id');
    $h = '<h1 class="page">' . __e('Grup terfileri') . '</h1><p class="lead">'
       . __h('Üye ölçütleri sağlayınca ona {ek} otomatik eklenir (örn. 100 ödül puanına ulaşan üye «Özel Üye» grubuna girer). Eklenen grup sonradan kendiliğinden kaldırılmaz. Yönetim yetkisi veren bir gruba puanla otomatik terfi vermemenizi öneririz; eski forumdaki «Administrator» terfileri güvenlik için kapalı aktarıldı.',
             ['ek' => '<b>' . __e('ek grup') . '</b>']) . '</p>'
       . '<section class="card"><table class="t"><tr><th>' . __e('Kural') . '</th><th>' . __e('Durum') . '</th><th>' . __e('Eklenen grup') . '</th><th>' . __e('Ölçüt') . '</th><th></th></tr>';
    foreach ($rows as $p) $h .= '<tr><td>' . e($p['title']) . '</td><td>' . ($p['active'] ? '<span class="prefix green">' . __e('Etkin') . '</span>' : '<span class="prefix">' . __e('Kapalı') . '</span>') . '</td><td>' . e($gname[(int)$p['add_group_id']] ?? ('#' . $p['add_group_id'])) . '</td><td>'
        . e(promotion_summary($p, $gname)) . '</td><td style="white-space:nowrap"><a class="btn ghost sm" href="/yonetim/terfi/' . (int)$p['id'] . '/">' . __e('Düzenle') . '</a> ' . adm_silform('/yonetim/terfi/sil/' . (int)$p['id'] . '/', __('Bu terfi kuralı silinsin mi? (Üyelere daha önce eklenen gruplar kalır.)')) . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="5"><div class="empty">' . __e('Terfi kuralı yok.') . '</div></td></tr>';
    admin_page(N_('Grup terfileri'), $h . '</table></section><div class="row" style="margin-top:12px"><a class="btn" href="/yonetim/terfi/0/">' . __e('+ Yeni terfi kuralı') . '</a>'
        . '<form method="post" action="/yonetim/terfiler/uygula/" style="display:inline">' . csrf_field() . '<button class="btn ghost">' . __e('Şimdi uygula') . '</button></form></div>');
});
route('GET', '/yonetim/terfi/(?<id>\d+)/', function (string $id) {
    require_admin(); $groups = all('SELECT id,title FROM groups_ WHERE id<>1 ORDER BY id');
    $p = (int)$id ? (one('SELECT * FROM group_promotions WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'active' => 1, 'add_group_id' => 5, 'min_messages' => 0, 'min_points' => 100, 'need_valid' => 1, 'need_groups' => ''];
    $need = array_map('intval', array_filter(explode(',', (string)$p['need_groups'])));
    $h = '<h1 class="page">' . ($p['id'] ? __e('Terfi kuralını düzenle') : __e('Yeni terfi kuralı')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
       . '<label>' . __e('Kural adı (yalnızca yönetimde görünür)') . '</label><input name="title" value="' . e($p['title']) . '" maxlength="120" required>'
       . adm_sw('active', __e('Etkin'), $p['active'])
       . '<label>' . __e('Eklenecek grup') . '</label><select name="add_group_id" style="max-width:300px">';
    foreach ($groups as $g) $h .= '<option value="' . (int)$g['id'] . '"' . ((int)$g['id'] === (int)$p['add_group_id'] ? ' selected' : '') . '>' . e($g['title']) . '</option>';
    $h .= '</select><div class="hint" style="color:#b3261e">' . __e('Dikkat: yönetim yetkisi veren bir gruba puanla otomatik terfi vermeyin.') . '</div>'
       . '<label>' . __e('En az mesaj sayısı') . '</label><input name="min_messages" type="number" min="0" value="' . (int)$p['min_messages'] . '" style="max-width:180px">'
       . '<label>' . __e('En az ödül puanı') . '</label><input name="min_points" type="number" min="0" value="' . (int)$p['min_points'] . '" style="max-width:180px">'
       . adm_sw('need_valid', __e('Yalnızca durumu «geçerli» olan üyeler (yasaklı/onay bekleyen hariç)'), $p['need_valid'])
       . '<label>' . __e('Üye şu gruplardan birinde olmalı (isteğe bağlı)') . '</label><div>';
    foreach ($groups as $g) $h .= '<label class="chk-row"><input type="checkbox" name="need_groups[]" value="' . (int)$g['id'] . '"' . (in_array((int)$g['id'], $need, true) ? ' checked' : '') . '> ' . e($g['title']) . '</label>';
    admin_page(N_('Terfi kuralı'), $h . '</div><div class="hint">' . __e('Hiçbiri işaretli değilse grup şartı aranmaz.') . '</div></div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/terfiler/">' . __e('Vazgeç') . '</a></div></form>');
});
route('POST', '/yonetim/terfi/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; $title = mb_substr(post('title'), 0, 120); $gid = (int)post('add_group_id');
    if ($title === '' || !val('SELECT 1 FROM groups_ WHERE id=? AND id<>1', [$gid])) { flash(__('Kural adı ve geçerli bir grup gerekli.'), 'err'); redirect('/yonetim/terfi/' . $id . '/'); }
    $need = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['need_groups'] ?? null) ? $_POST['need_groups'] : []), fn($g) => $g > 1)));
    $id = adm_save('group_promotions', ['title' => $title, 'active' => post('active') === '1' ? 1 : 0, 'add_group_id' => $gid, 'min_messages' => max(0, (int)post('min_messages')), 'min_points' => max(0, (int)post('min_points')),
        'need_valid' => post('need_valid') === '1' ? 1 : 0, 'need_groups' => implode(',', $need)], $id);
    [, , $c] = rewards_recalc_all(); mod_log('promotion_save', 'promotion', $id, $title); flash(__('Terfi kuralı kaydedildi. Terfi alan üye: {c}.', ['c' => $c])); redirect('/yonetim/terfiler/');
});
route('POST', '/yonetim/terfi/sil/(?<id>\d+)/', function (string $id) { csrf_check(); require_admin(); q('DELETE FROM group_promotions WHERE id=?', [(int)$id]); mod_log('promotion_delete', 'promotion', (int)$id); flash(__('Terfi kuralı silindi.')); redirect('/yonetim/terfiler/'); });
route('POST', '/yonetim/terfiler/uygula/', function () { csrf_check(); require_admin(); [, , $c] = rewards_recalc_all(); mod_log('promotion_apply', 'promotion', 0, (string)$c); flash(__('Terfiler uygulandı. Terfi alan üye: {c}.', ['c' => $c])); redirect('/yonetim/terfiler/'); });

// ================================================================ uyarı türleri
route('GET', '/yonetim/uyari-turleri/', function () {
    require_admin(); $rows = all('SELECT * FROM warning_types ORDER BY display_order,id');
    $h = '<h1 class="page">' . __e('Uyarı türleri') . '</h1><p class="lead">'
       . __h('Bir üyeyi uyarırken seçilen hazır türler: başlık, puan, geçerlilik süresi ve üyeye görünen açıklama şablonu otomatik dolar. Şablonda {ad} (üye adı), {baslik} (konu adı) ve {adres} (mesaj adresi) kullanılabilir.',
             ['ad' => '<code>{name}</code>', 'baslik' => '<code>{title}</code>', 'adres' => '<code>{url}</code>']) . '</p>'
       . '<section class="card"><table class="t"><tr><th>' . __e('Tür') . '</th><th>' . __e('Puan') . '</th><th>' . __e('Geçerlilik') . '</th><th>' . __e('Şablon') . '</th><th></th></tr>';
    foreach ($rows as $w) $h .= '<tr><td><b>' . e($w['title']) . '</b></td><td>' . (int)$w['points'] . '</td><td>' . ((int)$w['expiry_days'] ? e(__n('{n} gün', '{n} gün', (int)$w['expiry_days'], ['n' => (int)$w['expiry_days']])) : __e('Süresiz')) . '</td><td>' . e(mb_strimwidth(preg_replace('~\s+~', ' ', (string)$w['message']), 0, 70, '…')) . '</td>'
        . '<td style="white-space:nowrap"><a class="btn ghost sm" href="/yonetim/uyari-turu/' . (int)$w['id'] . '/">' . __e('Düzenle') . '</a> ' . adm_silform('/yonetim/uyari-turu/sil/' . (int)$w['id'] . '/', __('Bu uyarı türü silinsin mi? (Verilmiş uyarılar etkilenmez.)')) . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="5"><div class="empty">' . __e('Uyarı türü yok.') . '</div></td></tr>';
    admin_page(N_('Uyarı türleri'), $h . '</table></section><a class="btn" href="/yonetim/uyari-turu/0/">' . __e('+ Yeni uyarı türü') . '</a>');
});
route('GET', '/yonetim/uyari-turu/(?<id>\d+)/', function (string $id) {
    require_admin(); $w = (int)$id ? (one('SELECT * FROM warning_types WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'points' => 1, 'expiry_days' => 30, 'message' => __("{name},\n\nMesajınız ([url={url}]{title}[/url]) forum kurallarına uymuyor. Lütfen kurallara dikkat edin."), 'display_order' => 0];
    $h = '<h1 class="page">' . ($w['id'] ? __e('Uyarı türünü düzenle') : __e('Yeni uyarı türü')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
       . '<label>' . __e('Başlık') . '</label><input name="title" value="' . e($w['title']) . '" required maxlength="120">'
       . '<label>' . __e('Puan') . '</label><input name="points" type="number" min="0" max="20" value="' . (int)$w['points'] . '" style="max-width:140px">'
       . '<label>' . __e('Geçerlilik (gün, 0 = süresiz)') . '</label><input name="expiry_days" type="number" min="0" max="3650" value="' . (int)$w['expiry_days'] . '" style="max-width:140px">'
       . '<label>' . __e('Üyeye görünen açıklama şablonu (BBCode)') . '</label><textarea name="message" style="min-height:140px">' . e((string)$w['message']) . '</textarea><div class="hint">'
       . __h('{name} üye adı · {title} konu adı · {url} mesaj adresi', ['name' => '<code>{name}</code>', 'title' => '<code>{title}</code>', 'url' => '<code>{url}</code>']) . '</div>'
       . '<label>' . __e('Sıra') . '</label><input name="display_order" type="number" value="' . (int)$w['display_order'] . '" style="max-width:140px">'
       . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/uyari-turleri/">' . __e('Vazgeç') . '</a></div></form>';
    admin_page(N_('Uyarı türü'), $h);
});
route('POST', '/yonetim/uyari-turu/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; $title = mb_substr(post('title'), 0, 120);
    if ($title === '') { flash(__('Başlık gerekli.'), 'err'); redirect('/yonetim/uyari-turu/' . $id . '/'); }
    $id = adm_save('warning_types', ['title' => $title, 'points' => max(0, min(20, (int)post('points'))), 'expiry_days' => max(0, min(3650, (int)post('expiry_days'))),
        'message' => mb_substr((string)($_POST['message'] ?? ''), 0, 4000), 'display_order' => (int)post('display_order')], $id);
    mod_log('warning_type_save', 'warning_type', $id, $title); flash(__('Uyarı türü kaydedildi.')); redirect('/yonetim/uyari-turleri/');
});
route('POST', '/yonetim/uyari-turu/sil/(?<id>\d+)/', function (string $id) { csrf_check(); require_admin(); q('DELETE FROM warning_types WHERE id=?', [(int)$id]); mod_log('warning_type_delete', 'warning_type', (int)$id); flash(__('Uyarı türü silindi.')); redirect('/yonetim/uyari-turleri/'); });

// ================================================================ özel profil alanları
/** Alan türleri ve görünürlük seçenekleri: etiketler N_() ile işaretli (const içinde işlev çağrılamaz); gösterirken __($etiket). */
function adm_field_types(): array { return ['text' => N_('Metin'), 'number' => N_('Sayı (yalnız rakam)'), 'url' => N_('Web adresi'), 'radio' => N_('Tek seçim (seçeneklerden biri)'), 'checkbox' => N_('Çoklu seçim (birden fazla işaretlenebilir)')]; }
function adm_field_vis(): array { return ['public' => N_('Herkes (ziyaretçiler dahil)'), 'members' => N_('Yalnızca giriş yapmış üyeler'), 'private' => N_('Üyenin kendisi ve yönetim'), 'staff' => N_('Yalnızca yönetici ve moderatörler')]; }
route('GET', '/yonetim/profil-alanlari/', function () {
    require_admin(); $rows = all('SELECT f.*, (SELECT COUNT(*) FROM user_field_values v WHERE v.field_id=f.id) AS n FROM user_fields f ORDER BY f.display_order, f.id');
    $types = adm_field_types(); $visOpts = adm_field_vis();
    $h = '<h1 class="page">' . __e('Profil alanları') . '</h1><p class="lead">'
       . __e('Üyelerden kayıtta ya da profilinde istenen ek bilgiler (ad-soyad, cep numarası, kariyer…). Kayıtta sorulan zorunlu alanlar doldurulmadan kayıt tamamlanmaz. Her alanın profilde kimlere gösterileceğini seçersiniz; kişisel veri (cep numarası vb.) için «yalnızca yönetim» önerilir.') . '</p>'
       . '<section class="card"><table class="t"><tr><th>' . __e('Alan') . '</th><th>' . __e('Tür') . '</th><th>' . __e('Kayıtta') . '</th><th>' . __e('Zorunlu') . '</th><th>' . __e('Profilde kim görür') . '</th><th>' . __e('Dolu üye') . '</th><th></th></tr>';
    foreach ($rows as $f) $h .= '<tr><td><b>' . e($f['title']) . '</b>' . ($f['active'] ? '' : ' <span class="prefix">' . __e('Kapalı') . '</span>') . '<div class="hint">' . e($f['field_key']) . '</div></td><td>' . e(isset($types[$f['type']]) ? __($types[$f['type']]) : $f['type']) . '</td><td>' . ($f['on_register'] ? __e('Evet') : '—')
        . '</td><td>' . ($f['required'] ? __e('Evet') : '—') . '</td><td>' . e(isset($visOpts[$f['visibility']]) ? __($visOpts[$f['visibility']]) : $f['visibility']) . '</td><td>' . num((int)$f['n']) . '</td><td style="white-space:nowrap"><a class="btn ghost sm" href="/yonetim/profil-alani/' . (int)$f['id'] . '/">' . __e('Düzenle') . '</a> '
        . adm_silform('/yonetim/profil-alani/sil/' . (int)$f['id'] . '/', __n('Bu alan ve üyelerin bu alana girdiği {n} değer silinsin mi? Geri alınamaz.', 'Bu alan ve üyelerin bu alana girdiği {n} değer silinsin mi? Geri alınamaz.', (int)$f['n'], ['n' => (int)$f['n']])) . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Alan yok.') . '</div></td></tr>';
    admin_page(N_('Profil alanları'), $h . '</table></section><a class="btn" href="/yonetim/profil-alani/0/">' . __e('+ Yeni alan') . '</a>');
});
route('GET', '/yonetim/profil-alani/(?<id>\d+)/', function (string $id) {
    require_admin();
    $f = (int)$id ? (one('SELECT * FROM user_fields WHERE id=?', [(int)$id]) ?: not_found()) : ['id' => 0, 'field_key' => '', 'title' => '', 'description' => '', 'type' => 'text', 'choices' => '', 'max_length' => 0, 'required' => 0, 'on_register' => 0, 'editable' => 1, 'visibility' => 'members', 'display_order' => 99, 'active' => 1];
    $ch = ''; foreach (field_choices($f) as $k => $l) $ch .= $k . '=' . $l . "\n";
    $sel = function (string $n, array $opts, string $cur) { $o = '<select name="' . $n . '" style="max-width:380px">'; foreach ($opts as $k => $l) $o .= '<option value="' . e((string)$k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . e(__($l)) . '</option>'; return $o . '</select>'; };
    $h = '<h1 class="page">' . ($f['id'] ? __e('Alanı düzenle') : __e('Yeni profil alanı')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
       . '<label>' . __e('Başlık (üyenin gördüğü ad)') . '</label><input name="title" value="' . e($f['title']) . '" required maxlength="120">'
       . '<label>' . __e('Açıklama (alanın altında küçük yazı)') . '</label><input name="description" value="' . e($f['description']) . '" maxlength="255">'
       . '<label>' . __e('Tür') . '</label>' . $sel('type', adm_field_types(), (string)$f['type']) . ($f['id'] ? '<div class="hint">' . __e('Türü değiştirmek mevcut değerleri bozabilir; yalnızca gerekirse değiştirin.') . '</div>' : '')
       . '<label>' . __e('Seçenekler (yalnızca tek/çoklu seçim için)') . '</label><textarea name="choices" style="min-height:110px" placeholder="' . str_replace("\n", '&#10;', __e("1=Baş Denetçi\n2=Denetçi")) . '">' . e($ch) . '</textarea><div class="hint">'
       . __h('Her satıra bir seçenek: {kod}. Anahtar yazmazsanız otomatik numara verilir. Var olan bir anahtarı silerseniz o seçeneği seçmiş üyelerde değer görünmez.', ['kod' => '<code>' . __e('anahtar=Etiket') . '</code>']) . '</div>'
       . '<label>' . __e('En çok karakter (metin/sayı/adres için; 0 = 500)') . '</label><input name="max_length" type="number" min="0" max="500" value="' . (int)$f['max_length'] . '" style="max-width:140px">'
       . adm_sw('on_register', __e('Kayıt formunda sor'), $f['on_register']) . adm_sw('required', __e('Zorunlu (boş bırakılamaz)'), $f['required'], __e('Kayıtta ve profil kaydederken doldurulması şart olur.'))
       . adm_sw('editable', __e('Üye profilinden değiştirebilsin'), $f['editable']) . adm_sw('active', __e('Etkin'), $f['active'])
       . '<label>' . __e('Profilde kim görür') . '</label>' . $sel('visibility', adm_field_vis(), (string)$f['visibility'])
       . '<label>' . __e('Sıra') . '</label><input name="display_order" type="number" value="' . (int)$f['display_order'] . '" style="max-width:140px">'
       . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/profil-alanlari/">' . __e('Vazgeç') . '</a></div></form>';
    admin_page(N_('Profil alanı'), $h);
});
route('POST', '/yonetim/profil-alani/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; $title = mb_substr(post('title'), 0, 120);
    $type = array_key_exists(post('type'), adm_field_types()) ? post('type') : 'text'; $vis = array_key_exists(post('visibility'), adm_field_vis()) ? post('visibility') : 'members';
    $choices = null;
    if ($type === 'radio' || $type === 'checkbox') {
        $ch = []; $next = 1;
        foreach (preg_split('~\R~', (string)($_POST['choices'] ?? '')) ?: [] as $line) {
            $line = trim($line); if ($line === '') continue;
            if (str_contains($line, '=')) { [$k, $l] = array_map('trim', explode('=', $line, 2)); if (!preg_match('~^[A-Za-z0-9_-]{1,20}$~', $k) || $l === '') continue; }
            else { while (isset($ch[(string)$next])) $next++; $k = (string)$next; $l = $line; }
            $ch[$k] = mb_substr($l, 0, 80);
        }
        if (count($ch) < 2) { flash(__('Tek/çoklu seçim için en az iki seçenek yazın.'), 'err'); redirect('/yonetim/profil-alani/' . $id . '/'); }
        $choices = json_encode($ch, JSON_UNESCAPED_UNICODE);
    }
    if ($title === '') { flash(__('Başlık gerekli.'), 'err'); redirect('/yonetim/profil-alani/' . $id . '/'); }
    $f = ['title' => $title, 'description' => mb_substr(post('description'), 0, 255), 'type' => $type, 'choices' => $choices, 'max_length' => max(0, min(500, (int)post('max_length'))), 'required' => post('required') === '1' ? 1 : 0,
          'on_register' => post('on_register') === '1' ? 1 : 0, 'editable' => post('editable') === '1' ? 1 : 0, 'visibility' => $vis, 'display_order' => (int)post('display_order'), 'active' => post('active') === '1' ? 1 : 0];
    if (!$id) {                                                       // yeni alan: benzersiz anahtar
        $key = substr(slugify($title) ?: 'alan', 0, 30); while (val('SELECT 1 FROM user_fields WHERE field_key=?', [$key])) $key = substr($key, 0, 24) . '-' . substr(bin2hex(random_bytes(2)), 0, 3);
        $f['field_key'] = $key;
    }
    $id = adm_save('user_fields', $f, $id); page_cache_bump(); mod_log('field_save', 'user_field', $id, $title); flash(__('Profil alanı kaydedildi.')); redirect('/yonetim/profil-alanlari/');
});
route('POST', '/yonetim/profil-alani/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; q('DELETE FROM user_field_values WHERE field_id=?', [$id]); q('DELETE FROM user_fields WHERE id=?', [$id]);
    page_cache_bump(); mod_log('field_delete', 'user_field', $id); flash(__('Profil alanı ve değerleri silindi.')); redirect('/yonetim/profil-alanlari/');
});
