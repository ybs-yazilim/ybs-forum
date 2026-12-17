<?php
declare(strict_types=1);
/**
 * Yönetim paneli — İÇERİK sayfaları (public/index.php `routes_adm_*.php` dosyalarını kendiliğinden yükler; her sayfa kendi menü satırını ekler):
 *   Konu önekleri   /yonetim/onekler/    prefixes
 *   Tepkiler        /yonetim/tepkiler/   reaction_types (puan değişince / tür silinince mesaj ve üye tepki puanları TOPLU yeniden hesaplanır)
 *   İfadeler        /yonetim/ifadeler/   smilies (emoji kodları)
 * Hepsi yalnızca yönetici; POST'larda CSRF; her değişiklik yönetim günlüğüne (mod_log) yazılır ve ziyaretçi sayfa önbelleği temizlenir.
 * Bu dosyadaki yardımcılar `adi_` önekini taşır (başka dosyalarla ad çakışması olmasın).
 * Genişletme noktası: tepki puanları toplu yeniden hesaplandıktan sonra do_action('reaction_scores_changed', array $mesajNumaraları, array $üyeNumaraları) çağrılır
 * (üyelerin ödül/rütbe puanı gibi tepki puanına bağlı hesaplar bu olaya bağlanabilir).
 * Arayüz metinleri çevrilebilir yazılır (i18n: __e/__h/__n/N_); İngilizce karşılıklar lang/en/yonetim-2.json içindedir.
 */

add_filter('admin_menu_core', function (array $m): array {
    $m[N_('İçerik')][] = ['/yonetim/onekler/', N_('Konu önekleri'), 'flag', 'admin'];
    $m[N_('İçerik')][] = ['/yonetim/tepkiler/', N_('Tepkiler'), 'zap', 'admin'];
    $m[N_('İçerik')][] = ['/yonetim/ifadeler/', N_('İfadeler'), 'message', 'admin'];
    return $m;
});

// ================================================================ ORTAK YARDIMCILAR
/** Tek satırlık metin: denetim karakterlerini (satır sonu, sekme…) boşluğa çevirip kırpar. */
function adi_line(string $s): string { return trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s)); }
/** Tam sayı alanı: boşsa $default; geçersiz ya da aralık dışıysa null. */
function adi_int(string $s, int $lo, int $hi, ?int $default = null): ?int
{
    if ($s === '') return $default;
    $v = filter_var($s, FILTER_VALIDATE_INT, ['options' => ['min_range' => $lo, 'max_range' => $hi]]);
    return $v === false ? null : $v;
}
/** Emoji alanı: 1–16 karakter; boşluk, denetim karakteri, HTML işareti (< > &) ve tırnak içeremez (ifadeler mesaj HTML'ine ham yazıldığı için). Hata iletisi ya da null. */
function adi_emoji_error(string $s): ?string
{
    $n = mb_strlen($s);
    if ($n < 1 || $n > 16) return __('Emoji 1 ile 16 karakter arasında olmalı.');
    if (preg_match('/[\p{Z}\p{Cc}<>&"\']/u', $s)) return __('Emoji boşluk, HTML işareti (< > &) ya da tırnak içeremez.');
    return null;
}
/** Hatalı gönderimde yazılanlar bir sonraki form açılışına taşınır (flash + yönlendirme düzeninde alanlar boşalmasın). */
function adi_keep(string $k, array $v): void { $_SESSION['adi_old'][$k] = $v; }
function adi_old(string $k): ?array { $v = $_SESSION['adi_old'][$k] ?? null; unset($_SESSION['adi_old'][$k]); return is_array($v) ? $v : null; }
/** AUTO_INCREMENT'i olmayan tablolara (prefixes, reaction_types) satır ekler: numara MAX+1; aynı anda eklemede çakışırsa yeniden dener. */
function adi_insert_numbered(string $table, array $row): int
{
    for ($try = 0; ; $try++) {
        $id = (int)val("SELECT COALESCE(MAX(id),0)+1 FROM `$table`");
        try { insert($table, ['id' => $id] + $row); return $id; }
        catch (PDOException $e) { if ($try >= 4 || (int)($e->errorInfo[1] ?? 0) !== 1062) throw $e; }
    }
}

// ================================================================ KONU ÖNEKLERİ
/** Seçilebilir renkler: public/assets/forum.css içindeki ".prefix.<ad>" kurallarıyla birebir (yalnızca CSS'te gerçekten tanımlı olanlar). Etiketler N_() ile işaretli; gösterirken __($etiket). */
function adi_prefix_colors(): array
{
    return ['default' => N_('Gri (varsayılan)'), 'blue' => N_('Mavi'), 'skyblue' => N_('Açık mavi'), 'green' => N_('Yeşil'), 'olive' => N_('Zeytin'), 'yellow' => N_('Sarı'), 'orange' => N_('Turuncu'), 'red' => N_('Kırmızı'), 'accent' => N_('Vurgulu (turuncu çerçeve)')];
}
/** CSS'te tanımlı eş adlar: yeni seçim olarak sunulmaz; yalnızca eski kayıtlar bozulmasın diye tanınır. */
function adi_prefix_aliases(): array { return ['danger' => N_('Kırmızı (danger)'), 'success' => N_('Yeşil (success)'), 'warning' => N_('Turuncu (warning)')]; }
/** Önizleme stilleri: forum.css'teki önek kuralları ".pxv" kapsamına alınmış kopyası (yönetim paneli stilleriyle karışmasın, forumdaki görünüm aynen çıksın). */
function adi_prefix_css(): string
{
    return '<style>.pxv{--c1:#edf6fd;--accent:#f0a030}:root[data-theme=dark] .pxv{--c1:#14283a;--accent:#f3b252}'
        . '.pxv .prefix{display:inline-block;white-space:nowrap;font-size:12px;font-weight:600;border-radius:3px;padding:0 7px;margin-right:6px;line-height:19px;vertical-align:1px;background:#d7dde3;color:#27384a;border:1px solid transparent}'
        . '.pxv .prefix.yellow{background:#f6c000;color:#3a2b00}.pxv .prefix.blue{background:#1f78d1;color:#fff}.pxv .prefix.olive{background:#7d7d00;color:#fff}'
        . '.pxv .prefix.accent{background:var(--c1);border-color:var(--accent);color:#8a5200}.pxv .prefix.skyblue{background:#2fa8d8;color:#fff}'
        . '.pxv .prefix.red,.pxv .prefix.danger{background:#c62828;color:#fff}.pxv .prefix.green,.pxv .prefix.success{background:#2e8b57;color:#fff}'
        . '.pxv .prefix.orange,.pxv .prefix.warning{background:#e9801a;color:#fff}.pxv .prefix.default{background:#d7dde3}</style>' . adi_box_css();
}
/** Önizleme kutusu (önek, tepki ve ifade formlarında ortak). */
function adi_box_css(): string
{
    return '<style>.pxbox{display:flex;align-items:center;gap:4px;border:1px solid var(--a-line);border-radius:8px;padding:14px 16px;background:var(--a-card);max-width:560px}</style>';
}

route('GET', '/yonetim/onekler/', function () {
    require_admin();
    $rows = all('SELECT * FROM prefixes ORDER BY display_order, id'); $names = adi_prefix_colors() + adi_prefix_aliases();
    $used = []; foreach (all('SELECT prefix_id, COUNT(*) c FROM threads WHERE prefix_id>0 GROUP BY prefix_id') as $r) $used[(int)$r['prefix_id']] = (int)$r['c'];
    $h = adi_prefix_css() . '<h1 class="page">' . __e('Konu önekleri') . '</h1><p class="lead">'
        . __e('Konu başlığının önünde görünen renkli etiketler (ör. «Önemli», «Duyuru»). Üyeler konu açarken ya da konuyu düzenlerken bir önek seçebilir. Bir önek silinirse onu kullanan konular öneksiz kalır; konuların kendisi silinmez.') . '</p>';
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Önizleme') . '</th><th>' . __e('Başlık') . '</th><th>' . __e('Renk') . '</th><th>' . __e('Sıra') . '</th><th>' . __e('Kullanan konu') . '</th><th></th></tr>';
    foreach ($rows as $r) {
        $id = (int)$r['id']; $n = $used[$id] ?? 0; $cls = (string)$r['css_class'] ?: 'default';
        $conf = __('«{ad}» öneki silinsin mi?', ['ad' => $r['title']]) . ($n ? ' ' . __n('Bu öneki kullanan {n} konu öneksiz kalacak (konular silinmez).', 'Bu öneki kullanan {n} konu öneksiz kalacak (konular silinmez).', $n) : '');
        $h .= '<tr><td><span class="pxv">' . ui_prefix($r) . '</span></td><td>' . e($r['title']) . '</td><td>' . e(isset($names[$cls]) ? __($names[$cls]) : __('{renk} (tanımsız)', ['renk' => $cls])) . '</td><td class="nw">' . (int)$r['display_order'] . '</td><td class="nw">' . num($n) . '</td>'
            . '<td class="nw"><a class="btn ghost sm" href="/yonetim/onekler/' . $id . '/">' . __e('Düzenle') . '</a> ' . adm_btn('/yonetim/onekler/sil/' . $id . '/', __e('Sil'), [], 'danger sm', $conf) . '</td></tr>';
    }
    if (!$rows) $h .= '<tr><td colspan="6"><div class="empty">' . __e('Henüz önek yok.') . '</div></td></tr>';
    admin_page(N_('Konu önekleri'), $h . '</table></div></section><a class="btn" href="/yonetim/onekler/0/">' . __e('+ Yeni önek') . '</a>');
});
route('GET', '/yonetim/onekler/(?<id>\d+)/', function (string $id) {
    require_admin(); $id = (int)$id;
    $r = $id ? (one('SELECT * FROM prefixes WHERE id=?', [$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'css_class' => 'default', 'display_order' => 1 + (int)val('SELECT COALESCE(MAX(display_order),0) FROM prefixes')];
    if ($old = adi_old('px' . $id)) $r = $old + $r;
    $cur = (string)$r['css_class'] ?: 'default'; $colors = adi_prefix_colors(); $opts = '';
    if (!isset($colors[$cur])) $opts .= '<option value="' . e($cur) . '" selected>' . __e('Mevcut: {renk}', ['renk' => isset(adi_prefix_aliases()[$cur]) ? __(adi_prefix_aliases()[$cur]) : __('{renk} (tanımsız, varsayılan görünür)', ['renk' => $cur])]) . '</option>';
    foreach ($colors as $k => $l) $opts .= '<option value="' . e($k) . '"' . ($cur === $k ? ' selected' : '') . '>' . e(__($l)) . '</option>';
    $used = $id ? (int)val('SELECT COUNT(*) FROM threads WHERE prefix_id=?', [$id]) : 0;
    $h = adi_prefix_css() . '<h1 class="page">' . ($id ? __e('Öneki düzenle') : __e('Yeni önek')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
        . '<label for="px_title">' . __e('Başlık') . ' <span class="hint">' . __e('(1–60 karakter)') . '</span></label><input id="px_title" name="title" value="' . e($r['title']) . '" required maxlength="60" style="max-width:340px">'
        . '<label for="px_class">' . __e('Renk') . '</label><select id="px_class" name="css_class" style="max-width:340px">' . $opts . '</select>'
        . '<label for="px_order">' . __e('Sıra') . '</label><input id="px_order" name="display_order" type="number" value="' . e($r['display_order']) . '" style="max-width:120px">'
        . '<div class="hint" style="margin-top:4px">' . __e('Küçük sayı önce listelenir (konu açarken önek listesi de bu sırayı kullanır).') . '</div>'
        . '<label>' . __e('Önizleme') . ' <span class="hint">' . __e('(forumdaki görünüm)') . '</span></label><div class="pxbox"><span class="pxv"><span class="prefix default" id="px_prev">' . __e('Önek') . '</span></span><b>' . __e('Örnek konu başlığı') . '</b></div>'
        . ($id ? '<p class="hint" style="margin-top:10px">' . e(__n('Bu öneki şu an {n} konu kullanıyor.', 'Bu öneki şu an {n} konu kullanıyor.', $used)) . '</p>' : '')
        . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/onekler/">' . __e('Vazgeç') . '</a></div></form>'
        . '<script>(function(){var t=document.getElementById("px_title"),c=document.getElementById("px_class"),p=document.getElementById("px_prev"),d=p.textContent;'
        . 'function u(){p.className="prefix "+(c.value.replace(/[^a-z0-9]/gi,"").toLowerCase()||"default");p.textContent=t.value.trim()||d}'
        . 't.addEventListener("input",u);c.addEventListener("change",u);u()})();</script>';
    admin_page($id ? N_('Önek düzenle') : N_('Yeni önek'), $h);
});
route('POST', '/yonetim/onekler/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    $cur = $id ? (one('SELECT * FROM prefixes WHERE id=?', [$id]) ?: not_found()) : null;
    $title = adi_line(post('title')); $cls = post('css_class'); $colors = adi_prefix_colors();
    $ord = adi_int(post('display_order'), -100000, 100000, $cur ? (int)$cur['display_order'] : 1 + (int)val('SELECT COALESCE(MAX(display_order),0) FROM prefixes'));
    $err = []; $tl = mb_strlen($title);
    if ($tl < 1 || $tl > 60) $err[] = __('Önek başlığı 1 ile 60 karakter arasında olmalı.');
    if (!isset($colors[$cls]) && !($cur && $cls === ((string)$cur['css_class'] ?: 'default'))) $err[] = __('Geçersiz renk seçildi.');
    if ($ord === null) $err[] = __('Sıra bir tam sayı olmalı.');
    if ($err) {
        foreach ($err as $m) flash($m, 'err');
        adi_keep('px' . $id, ['title' => $title, 'css_class' => isset($colors[$cls]) ? $cls : (string)($cur['css_class'] ?? 'default'), 'display_order' => post('display_order')]);
        redirect('/yonetim/onekler/' . $id . '/');
    }
    if ($id) q('UPDATE prefixes SET title=?, css_class=?, display_order=? WHERE id=?', [$title, $cls, $ord, $id]);
    else $id = adi_insert_numbered('prefixes', ['title' => $title, 'css_class' => $cls, 'display_order' => $ord]);
    page_cache_bump(); mod_log('prefix_save', 'prefix', $id, $title); flash(__('Önek kaydedildi.')); redirect('/yonetim/onekler/');
});
route('POST', '/yonetim/onekler/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    $r = one('SELECT * FROM prefixes WHERE id=?', [$id]);
    if (!$r) { flash(__('Önek bulunamadı (zaten silinmiş olabilir).'), 'err'); redirect('/yonetim/onekler/'); }
    $pdo = db(); $pdo->beginTransaction();
    try {
        $n = q('UPDATE threads SET prefix_id=0 WHERE prefix_id=?', [$id])->rowCount();      // konular silinmez, yalnızca öneksiz kalır
        q('DELETE FROM prefixes WHERE id=?', [$id]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    page_cache_bump();
    mod_log('prefix_delete', 'prefix', $id, $r['title'] . ' (' . $n . ' konu öneksiz kaldı)');        // i18n-ok: yönetim günlüğü kaydı (veritabanına yazılır, arayüz metni değil)
    flash($n ? __n('Önek silindi; {n} konu öneksiz kaldı.', 'Önek silindi; {n} konu öneksiz kaldı.', $n) : __('Önek silindi.')); redirect('/yonetim/onekler/');
});

// ================================================================ TEPKİLER
/**
 * Tepki puanlarını TOPLU yeniden hesaplar — app/routes_post.php'deki tek mesajlık hesapla AYNI formül:
 *   posts.reaction_score = o mesajdaki tepkilerin puan toplamı; users.reaction_score = üyenin aldığı (content_user_id) tüm tepkilerin puan toplamı.
 * Yalnızca verilen mesaj/üye numaraları işlenir (parça parça, her parça tek UPDATE; tepkisi kalmayanlar 0 olur). Döner: [mesaj sayısı, üye sayısı].
 */
function adi_rx_recompute(array $postIds, array $userIds): array
{
    $posts = array_values(array_unique(array_map('intval', $postIds))); $users = array_values(array_unique(array_map('intval', $userIds)));
    foreach (array_chunk($posts, 500) as $c)
        q('UPDATE posts p SET p.reaction_score=(SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.post_id=p.id) WHERE p.id IN (' . implode(',', $c) . ')');
    foreach (array_chunk($users, 500) as $c)
        q('UPDATE users u SET u.reaction_score=(SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.content_user_id=u.id) WHERE u.id IN (' . implode(',', $c) . ')');
    return [count($posts), count($users)];
}
/** Bir tepki türünü almış mesaj ve üye numaraları: [[mesaj…], [üye…]] (tür silinmeden ÖNCE çağrılmalı). */
function adi_rx_affected(int $typeId): array
{
    return [q('SELECT DISTINCT post_id FROM reactions WHERE reaction_id=?', [$typeId])->fetchAll(PDO::FETCH_COLUMN),
            q('SELECT DISTINCT content_user_id FROM reactions WHERE reaction_id=? AND content_user_id>0', [$typeId])->fetchAll(PDO::FETCH_COLUMN)];
}

route('GET', '/yonetim/tepkiler/', function () {
    require_admin();
    $rows = all('SELECT * FROM reaction_types ORDER BY display_order, id'); $only = count($rows) <= 1;
    $used = []; foreach (all('SELECT reaction_id, COUNT(*) c FROM reactions GROUP BY reaction_id') as $r) $used[(int)$r['reaction_id']] = (int)$r['c'];
    $h = '<h1 class="page">' . __e('Tepkiler') . '</h1><p class="lead">' . __e('Üyelerin mesajlara verebildiği tepkiler (Beğen, Sevdim…). Her tepkinin bir puanı vardır; mesajın ve mesaj sahibinin «tepki puanı», aldıkları tepkilerin puanlarının toplamıdır.') . '</p>';
    $h .= '<section class="card"><div class="card-b"><b>' . __e('Puan değişirse ne olur?') . '</b><div class="hint" style="margin-top:4px">'
        . __e('Bir tepkinin puanını değiştirdiğinizde ya da tepkiyi sildiğinizde (verilmiş tüm tepkileri de silinir), o tepkiyi almış tüm mesajların ve mesaj sahiplerinin tepki puanı otomatik yeniden hesaplanır. Üyelerin ödül ve rütbe puanları bu toplama bağlıdır; bu yüzden değişiklik üyelerin görünen puanını etkileyebilir. Büyük forumlarda işlem birkaç saniye sürebilir. Forumda en az bir tepki türü her zaman kalmalıdır.') . '</div></div></section>';
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Tepki') . '</th><th>' . __e('Puan') . '</th><th>' . __e('Sıra') . '</th><th>' . __e('Verilen tepki') . '</th><th></th></tr>';
    foreach ($rows as $r) {
        $id = (int)$r['id']; $n = $used[$id] ?? 0; $sc = (int)$r['score'];
        $conf = __n('«{ad}» tepkisi silinsin mi? Bu tepkiyle verilmiş {n} tepki de silinir; etkilenen mesajların ve üyelerin tepki puanı yeniden hesaplanır. Bu işlem geri alınamaz.', '«{ad}» tepkisi silinsin mi? Bu tepkiyle verilmiş {n} tepki de silinir; etkilenen mesajların ve üyelerin tepki puanı yeniden hesaplanır. Bu işlem geri alınamaz.', $n, ['ad' => $r['title']]);
        $h .= '<tr><td><span style="font-size:20px;line-height:1;margin-right:8px">' . e($r['emoji']) . '</span><b>' . e($r['title']) . '</b></td>'
            . '<td><span class="prefix' . ($sc > 0 ? ' green' : ($sc < 0 ? ' red' : '')) . '">' . ($sc > 0 ? '+' : '') . $sc . '</span></td><td class="nw">' . (int)$r['display_order'] . '</td><td class="nw">' . num($n) . '</td>'
            . '<td class="nw"><a class="btn ghost sm" href="/yonetim/tepkiler/' . $id . '/">' . __e('Düzenle') . '</a> '
            . ($only ? '<span class="hint">' . __e('Son tür silinemez') . '</span>' : adm_btn('/yonetim/tepkiler/sil/' . $id . '/', __e('Sil'), [], 'danger sm', $conf)) . '</td></tr>';
    }
    if (!$rows) $h .= '<tr><td colspan="5"><div class="empty">' . __e('Henüz tepki türü yok; en az bir tane ekleyin.') . '</div></td></tr>';
    admin_page(N_('Tepkiler'), $h . '</table></div></section><a class="btn" href="/yonetim/tepkiler/0/">' . __e('+ Yeni tepki') . '</a>');
});
route('GET', '/yonetim/tepkiler/(?<id>\d+)/', function (string $id) {
    require_admin(); $id = (int)$id;
    $r = $id ? (one('SELECT * FROM reaction_types WHERE id=?', [$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'emoji' => '', 'score' => 1, 'display_order' => 1 + (int)val('SELECT COALESCE(MAX(display_order),0) FROM reaction_types')];
    if ($old = adi_old('rt' . $id)) $r = $old + $r;
    $used = $id ? (int)val('SELECT COUNT(*) FROM reactions WHERE reaction_id=?', [$id]) : 0;
    $h = '<h1 class="page">' . ($id ? __e('Tepkiyi düzenle') : __e('Yeni tepki')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
        . '<label for="rt_title">' . __e('Ad') . ' <span class="hint">' . __e('(1–60 karakter)') . '</span></label><input id="rt_title" name="title" value="' . e($r['title']) . '" required maxlength="60" style="max-width:340px">'
        . '<label for="rt_emoji">' . __e('Emoji') . ' <span class="hint">' . __e('(1–16 karakter; ör. 👍 ❤️ 😆)') . '</span></label><input id="rt_emoji" name="emoji" value="' . e($r['emoji']) . '" required style="max-width:180px">'
        . '<label for="rt_score">' . __e('Puan') . ' <span class="hint">' . __e('(−10 ile 10 arası tam sayı)') . '</span></label><input id="rt_score" name="score" type="number" min="-10" max="10" step="1" value="' . e($r['score']) . '" required style="max-width:120px">'
        . '<div class="hint" style="margin-top:4px">' . __e('Pozitif puan mesajın ve yazarının tepki puanını artırır, 0 yalnızca emoji gösterir, negatif puan düşürür.')
        . ($id ? ' ' . e(__n('Puanı değiştirirseniz bu tepkiyi almış mesajların ve üyelerin puanı yeniden hesaplanır (şu an {n} tepki kullanıyor).', 'Puanı değiştirirseniz bu tepkiyi almış mesajların ve üyelerin puanı yeniden hesaplanır (şu an {n} tepki kullanıyor).', $used)) : '') . '</div>'
        . '<label for="rt_order">' . __e('Sıra') . '</label><input id="rt_order" name="display_order" type="number" value="' . e($r['display_order']) . '" style="max-width:120px">'
        . '<label>' . __e('Önizleme') . '</label><div class="pxbox"><span id="rt_prev" style="font-size:22px;line-height:1;margin-right:8px"></span><b id="rt_prevt" data-d="' . __e('Tepki') . '"></b><span class="hint" id="rt_prevs" data-t="' . __e('puan: {n}') . '" style="margin-left:10px"></span></div>'
        . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/tepkiler/">' . __e('Vazgeç') . '</a></div></form>'
        . adi_box_css()
        . '<script>(function(){var t=document.getElementById("rt_title"),e=document.getElementById("rt_emoji"),s=document.getElementById("rt_score"),a=document.getElementById("rt_prev"),b=document.getElementById("rt_prevt"),c=document.getElementById("rt_prevs");'
        . 'function u(){a.textContent=e.value.trim()||"🙂";b.textContent=t.value.trim()||b.dataset.d;var n=parseInt(s.value,10);c.textContent=isNaN(n)?"":c.dataset.t.replace("{n}",(n>0?"+":"")+n)}'
        . '[t,e,s].forEach(function(x){x.addEventListener("input",u)});u()})();</script>';
    admin_page($id ? N_('Tepki düzenle') : N_('Yeni tepki'), $h);
});
route('POST', '/yonetim/tepkiler/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    $cur = $id ? (one('SELECT * FROM reaction_types WHERE id=?', [$id]) ?: not_found()) : null;
    $title = adi_line(post('title')); $emoji = post('emoji'); $score = adi_int(post('score'), -10, 10);
    $ord = adi_int(post('display_order'), -100000, 100000, $cur ? (int)$cur['display_order'] : 1 + (int)val('SELECT COALESCE(MAX(display_order),0) FROM reaction_types'));
    $err = []; $tl = mb_strlen($title);
    if ($tl < 1 || $tl > 60) $err[] = __('Tepki adı 1 ile 60 karakter arasında olmalı.');
    if ($m = adi_emoji_error($emoji)) $err[] = $m;
    if ($score === null) $err[] = __('Puan -10 ile 10 arasında bir tam sayı olmalı.');
    if ($ord === null) $err[] = __('Sıra bir tam sayı olmalı.');
    if ($err) {
        foreach ($err as $m) flash($m, 'err');
        adi_keep('rt' . $id, ['title' => $title, 'emoji' => $emoji, 'score' => post('score'), 'display_order' => post('display_order')]);
        redirect('/yonetim/tepkiler/' . $id . '/');
    }
    $msg = __('Tepki kaydedildi.'); $detail = $title;
    if ($id) {
        $pdo = db(); $pdo->beginTransaction();
        try {
            q('UPDATE reaction_types SET title=?, emoji=?, score=?, display_order=? WHERE id=?', [$title, $emoji, $score, $ord, $id]);
            if ((int)$cur['score'] !== $score) {          // puan değişti → o tepkiyi almış tüm mesaj ve üyelerin puanı yeniden hesaplanır
                [$pids, $uids] = adi_rx_affected($id); [$np, $nu] = adi_rx_recompute($pids, $uids);
                $msg .= ' ' . __('Puan değiştiği için {p} mesajın ve {u} üyenin tepki puanı yeniden hesaplandı.', ['p' => num($np), 'u' => num($nu)]);
                $detail .= ' (puan ' . (int)$cur['score'] . ' → ' . $score . '; ' . $np . ' mesaj, ' . $nu . ' üye yeniden hesaplandı)';        // i18n-ok: yönetim günlüğü kaydı (veritabanına yazılır, arayüz metni değil)
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    } else $id = adi_insert_numbered('reaction_types', ['title' => $title, 'emoji' => $emoji, 'score' => $score, 'display_order' => $ord]);
    if (isset($pids)) do_action('reaction_scores_changed', $pids, $uids);       // genişletme noktası: ödül/terfi gibi puana bağlı sistemler dinleyebilir (işlem tamamlandıktan sonra)
    page_cache_bump(); mod_log('reaction_type_save', 'reaction_type', $id, $detail); flash($msg); redirect('/yonetim/tepkiler/');
});
route('POST', '/yonetim/tepkiler/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    $pdo = db(); $pdo->beginTransaction(); $res = null;
    try {
        $types = q('SELECT id, title FROM reaction_types FOR UPDATE')->fetchAll();       // satırları kilitler: iki yönetici aynı anda son iki türü silemesin
        $t = null; foreach ($types as $x) if ((int)$x['id'] === $id) $t = $x;
        if (!$t) $res = [__('Tepki türü bulunamadı (zaten silinmiş olabilir).'), 'err'];
        elseif (count($types) <= 1) $res = [__('Son tepki türü silinemez: forumda en az bir tepki türü kalmalı.'), 'err'];
        else {
            [$pids, $uids] = adi_rx_affected($id);
            $nr = q('DELETE FROM reactions WHERE reaction_id=?', [$id])->rowCount();
            q('DELETE FROM reaction_types WHERE id=?', [$id]);
            [$np, $nu] = adi_rx_recompute($pids, $uids);
            $res = [__n('«{ad}» tepkisi silindi; {n} tepki kaldırıldı, {p} mesajın ve {u} üyenin tepki puanı yeniden hesaplandı.', '«{ad}» tepkisi silindi; {n} tepki kaldırıldı, {p} mesajın ve {u} üyenin tepki puanı yeniden hesaplandı.', $nr, ['ad' => $t['title'], 'p' => num($np), 'u' => num($nu)]), 'ok'];
            $log = [$t['title'] . ' (' . $nr . ' tepki silindi; ' . $np . ' mesaj, ' . $nu . ' üye yeniden hesaplandı)'];        // i18n-ok: yönetim günlüğü kaydı (veritabanına yazılır, arayüz metni değil)
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if (isset($log)) { do_action('reaction_scores_changed', $pids, $uids); page_cache_bump(); mod_log('reaction_type_delete', 'reaction_type', $id, $log[0]); }
    flash($res[0], $res[1]); redirect('/yonetim/tepkiler/');
});

// ================================================================ İFADELER (emoji kodları)
route('GET', '/yonetim/ifadeler/', function () {
    require_admin(); $rows = all('SELECT * FROM smilies ORDER BY title, id');
    $h = '<h1 class="page">' . __e('İfadeler (emoji kodları)') . '</h1><p class="lead">'
        . __h('Mesajlarda yazılan kısa kodların (ör. {a} ya da {b}) emojiye dönüşmesini sağlar. Kod, önünde ve arkasında boşluk (ya da satır başı/sonu) olan ayrı bir sözcük olarak yazıldığında değişir.', ['a' => '<code>:)</code>', 'b' => '<code>:ok:</code>']) . '</p>';
    if (setting('smilies_enabled', '1') !== '1') $h .= '<div class="flash err">'
        . __h('İfadeleri emojiye çevirme şu an KAPALI; aşağıdaki kodlar mesajlarda çalışmaz. {baglanti} bölümünden açabilirsiniz.', ['baglanti' => '<a href="/yonetim/ayarlar/mesaj/">' . __e('Ayarlar → Mesajlar ve konular') . '</a>']) . '</div>';
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Önizleme') . '</th><th>' . __e('Kod') . '</th><th>' . __e('Başlık') . '</th><th>' . __e('Emoji') . '</th><th></th></tr>';
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $h .= '<tr><td><span style="font-size:22px;line-height:1">' . e($r['emoji']) . '</span></td><td><code>' . e($r['code']) . '</code></td><td>' . e($r['title']) . '</td><td class="nw">' . e($r['emoji']) . '</td>'
            . '<td class="nw"><a class="btn ghost sm" href="/yonetim/ifadeler/' . $id . '/">' . __e('Düzenle') . '</a> ' . adm_btn('/yonetim/ifadeler/sil/' . $id . '/', __e('Sil'), [], 'danger sm', __('«{kod}» ifadesi silinsin mi?', ['kod' => $r['code']])) . '</td></tr>';
    }
    if (!$rows) $h .= '<tr><td colspan="5"><div class="empty">' . __e('Henüz ifade yok.') . '</div></td></tr>';
    $help = one("SELECT id FROM pages WHERE slug='ifadeler'");        // herkese açık yardım sayfasındaki ifade listesi elle yazılmıştır (tablodan üretilmez)
    admin_page(N_('İfadeler'), $h . '</table></div></section><a class="btn" href="/yonetim/ifadeler/0/">' . __e('+ Yeni ifade') . '</a> <span class="hint" style="margin-left:8px">' . e(__n('{n} ifade', '{n} ifade', count($rows))) . '</span>'
        . ($help ? '<p class="hint" style="margin-top:14px">' . __h('Not: Yardım bölümündeki «İfadeler» sayfası elle yazılmış bir metindir; kodları ekler/değiştirirseniz o sayfayı da güncelleyin ({duzenle}).', ['duzenle' => '<a href="/yonetim/sayfa/' . (int)$help['id'] . '/">' . __e('sayfayı düzenle') . '</a>']) . '</p>' : ''));
});
route('GET', '/yonetim/ifadeler/(?<id>\d+)/', function (string $id) {
    require_admin(); $id = (int)$id;
    $r = $id ? (one('SELECT * FROM smilies WHERE id=?', [$id]) ?: not_found()) : ['id' => 0, 'title' => '', 'code' => '', 'emoji' => ''];
    if ($old = adi_old('sm' . $id)) $r = $old + $r;
    $h = '<h1 class="page">' . ($id ? __e('İfadeyi düzenle') : __e('Yeni ifade')) . '</h1><form method="post" class="form wide"><section class="card"><div class="card-b">' . csrf_field()
        . '<label for="sm_title">' . __e('Başlık') . ' <span class="hint">' . __e('(1–100 karakter; yalnızca yönetimde görünür)') . '</span></label><input id="sm_title" name="title" value="' . e($r['title']) . '" required maxlength="100" style="max-width:340px">'
        . '<label for="sm_code">' . __e('Kod') . ' <span class="hint">' . __e('(2–40 karakter, boşluksuz; ör. :) ya da :ok:)') . '</span></label><input id="sm_code" name="code" value="' . e($r['code']) . '" required style="max-width:240px" autocomplete="off">'
        . '<label for="sm_emoji">' . __e('Emoji') . ' <span class="hint">' . __e('(1–16 karakter)') . '</span></label><input id="sm_emoji" name="emoji" value="' . e($r['emoji']) . '" required style="max-width:180px" autocomplete="off">'
        . '<label>' . __e('Önizleme') . '</label><div class="pxbox"><code id="sm_pc"></code><span style="margin:0 8px">→</span><span id="sm_pe" style="font-size:24px;line-height:1"></span></div>'
        . '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button> <a class="btn ghost" href="/yonetim/ifadeler/">' . __e('Vazgeç') . '</a></div></form>'
        . adi_box_css()
        . '<script>(function(){var c=document.getElementById("sm_code"),e=document.getElementById("sm_emoji"),a=document.getElementById("sm_pc"),b=document.getElementById("sm_pe");'
        . 'function u(){a.textContent=c.value.trim()||":)";b.textContent=e.value.trim()||"🙂"}[c,e].forEach(function(x){x.addEventListener("input",u)});u()})();</script>';
    admin_page($id ? N_('İfade düzenle') : N_('Yeni ifade'), $h);
});
route('POST', '/yonetim/ifadeler/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id;
    if ($id) one('SELECT id FROM smilies WHERE id=?', [$id]) ?: not_found();
    $title = adi_line(post('title')); $code = post('code'); $emoji = post('emoji');
    $err = []; $tl = mb_strlen($title); $cl = mb_strlen($code);
    if ($tl < 1 || $tl > 100) $err[] = __('Başlık 1 ile 100 karakter arasında olmalı.');
    if ($cl < 2 || $cl > 40) $err[] = __('Kod 2 ile 40 karakter arasında olmalı.');
    elseif (preg_match('/[\s\p{Z}\p{Cc}]/u', $code)) $err[] = __('Kod boşluk içeremez (mesajda tek bir sözcük olarak aranır).');
    elseif ($d = one('SELECT id, title FROM smilies WHERE code=? AND id<>?', [$code, $id])) $err[] = __('«{kod}» kodu zaten kullanılıyor («{ad}» ifadesi). Başka bir kod seçin.', ['kod' => $code, 'ad' => $d['title']]);
    if ($m = adi_emoji_error($emoji)) $err[] = $m;
    if (!$err) {
        try {
            if ($id) q('UPDATE smilies SET title=?, code=?, emoji=? WHERE id=?', [$title, $code, $emoji, $id]);
            else $id = insert('smilies', ['title' => $title, 'code' => $code, 'emoji' => $emoji]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e;
            $err[] = __('«{kod}» kodu zaten kullanılıyor. Başka bir kod seçin.', ['kod' => $code]);      // aynı anda başka bir yönetici aynı kodu eklemiş olabilir
        }
    }
    if ($err) { foreach ($err as $m) flash($m, 'err'); adi_keep('sm' . $id, ['title' => $title, 'code' => $code, 'emoji' => $emoji]); redirect('/yonetim/ifadeler/' . $id . '/'); }
    page_cache_bump(); mod_log('smiley_save', 'smiley', $id, $code . ' → ' . $emoji); flash(__('İfade kaydedildi.')); redirect('/yonetim/ifadeler/');
});
route('POST', '/yonetim/ifadeler/sil/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $id = (int)$id; $r = one('SELECT * FROM smilies WHERE id=?', [$id]);
    if (!$r) { flash(__('İfade bulunamadı (zaten silinmiş olabilir).'), 'err'); redirect('/yonetim/ifadeler/'); }
    q('DELETE FROM smilies WHERE id=?', [$id]);
    page_cache_bump(); mod_log('smiley_delete', 'smiley', $id, $r['code'] . ' (' . $r['title'] . ')'); flash(__('İfade silindi.')); redirect('/yonetim/ifadeler/');
});
