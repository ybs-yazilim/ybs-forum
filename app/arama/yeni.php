<?php
declare(strict_types=1);
/**
 * «Neler yeni» merkezi (XenForo «Neler yeni»): ortak sekme çubuğu, yeni/son mesajlar (süzgeçli), yeni profil mesajları, haber akışı ve son aktivite.
 * Veri işlevleri burada, rotalar app/routes_x_arama.php içindedir; görünümler: app/views/feed.php · arama_pp.php · activity.php · arama_olay.php · arama_ozet.php.
 * Aktivite akışı «imleç» (zaman-tür sırası-no) ile sayfalanır: «Daha fazla göster» sonraki grubu yerinde getirir (JSON parçası), JavaScript yoksa düz bağlantıdır.
 */

// Sekme etiketleri N_() ile «çevrilecek» işaretlidir (const içinde işlev çağrılamadığı için define()); EKRANA BASARKEN __() ile çevrilir (ar_hub_tabs).
define('AR_HUB_TABS', ['ozet' => [N_('Neler yeni'), '/neler-yeni/'], 'mesaj' => [N_('Yeni mesajlar'), '/son-mesajlar/'], 'profil' => [N_('Yeni profil mesajları'), '/yeni-profil-mesajlari/'],
                       'haber' => [N_('Haber akışınız'), '/haber-akisi/'], 'etkinlik' => [N_('Son aktivite'), '/son-etkinlik/']]);

/** Görünüm dosyasını yalın kapsamda çalıştırıp HTML döner (AJAX parçaları ve iç içe kullanım için). */
function ar_view(string $name, array $vars = []): string
{
    return (function () use ($name, $vars): string { extract($vars, EXTR_SKIP); ob_start(); require dirname(__DIR__) . '/views/' . $name . '.php'; return (string)ob_get_clean(); })();
}
/** Ortak sekme çubuğu. $right: çubuğun sağ ucundaki öğe (örn. «Okundu say» düğmesi). */
function ar_hub_tabs(string $active, string $right = ''): string
{
    $h = '<nav class="ar-tabs" aria-label="' . __e('Neler yeni') . '">';
    foreach (AR_HUB_TABS as $k => [$label, $url]) $h .= '<a class="ar-tab' . ($k === $active ? ' on' : '') . '" href="' . e($url) . '"' . ($k === $active ? ' aria-current="page"' : '') . '>' . __e($label) . '</a>';
    return $h . ($right !== '' ? '<div class="ar-tabs-r">' . $right . '</div>' : '') . '</nav>';
}
/** «Konu aç…» açılır menüsü (XenForo'daki turuncu düğme): yazma izni olan üyeye, konu açılabilen forumlar kategorilere göre listelenir. */
function ar_new_thread_menu(): string
{
    if (!me() || !can('post_thread')) return '';
    $by = []; foreach (all("SELECT id,parent_id,title FROM nodes WHERE type='forum' AND allow_posting=1 ORDER BY display_order,id") as $r) $by[(int)$r['parent_id']][] = $r;
    $t = ar_forum_tree(); $h = '';
    foreach ($by as $pid => $forums) {
        $cat = $t['by'][$pid]['title'] ?? ''; if ($cat !== '') $h .= '<div class="ar-dd-g">' . e($cat) . '</div>';
        foreach ($forums as $f) $h .= '<a class="ar-dd-i" href="/yeni-konu/' . (int)$f['id'] . '/">' . e($f['title']) . '</a>';
    }
    return $h === '' ? '' : '<details class="ar-dd ar-newthread"><summary class="btn accent">' . __e('Konu aç…') . '</summary><div class="ar-dd-menu ar-dd-scroll"><div class="ar-dd-h">' . __e('Konuyu hangi foruma açacaksınız?') . '</div>' . $h . '</div></details>';
}
/** Zaman etiketi: <time> + «Dün, 04:50» / gg/aa/yyyy; üzerine gelince tam tarih-saat. */
function ar_time(int $ts): string { return '<time datetime="' . e(date('c', $ts)) . '" title="' . e(fdatetime($ts)) . '">' . e(ago($ts)) . '</time>'; }
function ar_actor(array $r, string $idK = 'user_id', string $nameK = 'username', string $avK = 'avatar_ver'): array
{
    $id = (int)($r[$idK] ?? 0); $name = (string)($r[$nameK] ?? '');
    return ['id' => $id, 'name' => $name !== '' ? $name : __('Silinmiş üye'), 'av' => (int)($r[$avK] ?? 0), 'url' => $id > 0 && $name !== '' ? url_user(['username' => $name, 'id' => $id]) : ''];
}
function ar_actor_link(array $a): string { return $a['url'] !== '' ? '<a class="ar-u" href="' . e($a['url']) . '">' . e($a['name']) . '</a>' : '<b>' . e($a['name']) . '</b>'; }

// ================================================================ 1) yeni / son mesajlar (konu listesi)
/** «göster: Okunmamış» (üyede) / «göster: Yeni» (ziyaretçide) süzgeç etiketi — çubuktaki düğmede ve «sonuç yok» iletisinde AYNI metin. */
function ar_unread_chip_label(): string { return me() ? __('göster: Okunmamış') : __('göster: Yeni'); }
/** Konu listesi süzgeçleri (GET): tur=tum (okunmuş olanlar da) · izlenen=1 · forum=ID · gun=1|7|30|365 · baslatan=üye adı · sayfa. */
function ar_thread_filters(array $g): array
{
    $s = fn(string $k): string => is_string($g[$k] ?? null) ? trim((string)$g[$k]) : '';
    $f = ['all' => $s('tur') === 'tum', 'watched' => $s('izlenen') === '1' && (bool)me(), 'forum' => (int)$s('forum'), 'days' => (int)$s('gun'), 'starter' => ar_clean($s('baslatan'), 60), 'page' => max(1, (int)$s('sayfa')), 'starter_id' => 0, 'notes' => []];
    if (!in_array($f['days'], [1, 7, 30, 365], true)) $f['days'] = 0;
    if ($f['forum'] > 0 && !isset(ar_forum_tree()['by'][$f['forum']])) $f['forum'] = 0;
    if ($f['starter'] !== '') {
        $id = val('SELECT id FROM users WHERE username_lc=?', [mb_strtolower($f['starter'])]);
        if ($id) $f['starter_id'] = (int)$id; else { $f['notes'][] = __('Üye bulunamadı: {ad}', ['ad' => $f['starter']]); $f['starter_id'] = -1; }
    }
    return $f;
}
/** Süzgeçleri koruyan adres ($over ile değiştirilir). */
function ar_thread_url(array $f, array $over = []): string
{
    $v = $over + ['tur' => $f['all'] ? 'tum' : '', 'izlenen' => $f['watched'] ? '1' : '', 'forum' => $f['forum'] ?: '', 'gun' => $f['days'] ?: '', 'baslatan' => $f['starter'], 'sayfa' => $f['page'] > 1 ? $f['page'] : ''];
    $qs = []; foreach ($v as $k => $x) if ($x !== '' && $x !== null && $x !== 0) $qs[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$x);
    return '/son-mesajlar/' . ($qs ? '?' . implode('&', $qs) : '');
}
/** Konu listesi: [satırlar, toplam]. Adlandırılmış parametreler (core.php unread_* işlevleriyle uyumlu); LIMIT/OFFSET tam sayıya çevrilir. */
function ar_thread_list(array $f, int $per, ?int $marker = null): array
{
    $w = ["t.state='visible'"]; $par = [];
    $joins = unread_joins(); $uj = array_intersect_key(unread_params(), [':uid' => 1, ':uid2' => 1]);
    $up = unread_params(); if ($marker !== null) $up[':marker'] = $marker;                 // $marker: «okundu say» sonrası (me() önbelleği eski okuma zamanını tutar)
    if (!$f['all']) { $w[] = unread_sql('t', '2'); $par += unread_params('2'); if ($marker !== null) $par[':marker2'] = $marker; }
    if ($f['watched'] && ($u = me())) { $w[] = 't.id IN (SELECT thread_id FROM thread_watch WHERE user_id=:wu)'; $par[':wu'] = (int)$u['id']; }
    if ($f['forum'] > 0) {
        $ids = ar_expand_forums([$f['forum']]) ?: [0]; $ph = [];
        foreach ($ids as $i => $id) { $ph[] = ':nf' . $i; $par[':nf' . $i] = (int)$id; }
        $w[] = 't.node_id IN (' . implode(',', $ph) . ')';
    }
    if ($f['days'] > 0) { $w[] = 't.last_post_at >= :since'; $par[':since'] = time() - $f['days'] * 86400; }
    if ($f['starter_id'] !== 0) { $w[] = 't.user_id=:stu'; $par[':stu'] = (int)$f['starter_id']; }          // -1 = üye bulunamadı → sonuç yok
    $where = implode(' AND ', $w);
    $total = (int)val("SELECT COUNT(*) FROM threads t $joins WHERE $where", $uj + $par);
    $pg = paginate($total, $per, $f['page']);
    $rows = all('SELECT t.*, u.avatar_ver AS av, lu.avatar_ver AS lav, n.title AS node_title, n.slug AS node_slug, ' . unread_sql() . " AS unread
        FROM threads t JOIN nodes n ON n.id=t.node_id LEFT JOIN users u ON u.id=t.user_id LEFT JOIN users lu ON lu.id=t.last_user_id $joins
        WHERE $where ORDER BY t.last_post_at DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $up + $par);
    return [$rows, $pg];
}
/** Süzgeç çubuğu: seçili süzgeçler (kaldırılabilir) + «Filtreler» açılır formu. */
function ar_thread_filterbar(array $f): string
{
    $chips = []; $x = ' <span aria-hidden="true">✕</span><span class="sr">' . __e('Kaldır') . '</span></a>';
    $chips[] = $f['all'] ? '' : '<a class="ar-chip" href="' . e(ar_thread_url($f, ['tur' => 'tum', 'sayfa' => ''])) . '" title="' . __e('Süzgeci kaldır') . '">' . e(ar_unread_chip_label()) . $x;
    if ($f['watched']) $chips[] = '<a class="ar-chip" href="' . e(ar_thread_url($f, ['izlenen' => '', 'sayfa' => ''])) . '">' . __e('göster: İzlediklerim') . $x;
    if ($f['forum'] > 0) $chips[] = '<a class="ar-chip" href="' . e(ar_thread_url($f, ['forum' => '', 'sayfa' => ''])) . '">' . e(__('forum: {ad}', ['ad' => ar_forum_tree()['by'][$f['forum']]['title']])) . $x;
    if ($f['days'] > 0) $chips[] = '<a class="ar-chip" href="' . e(ar_thread_url($f, ['gun' => '', 'sayfa' => ''])) . '">' . __e(['1' => N_('son 1 gün'), '7' => N_('son 1 hafta'), '30' => N_('son 1 ay'), '365' => N_('son 1 yıl')][(string)$f['days']]) . $x;
    if ($f['starter'] !== '') $chips[] = '<a class="ar-chip" href="' . e(ar_thread_url($f, ['baslatan' => '', 'sayfa' => ''])) . '">' . e(__('başlatan: {ad}', ['ad' => $f['starter']])) . $x;
    $chips = array_values(array_filter($chips));
    return ar_view('arama_filtre', ['f' => $f, 'chips' => $chips]);
}

// ================================================================ 2) profil mesajları
/** Profil mesajları (en yeni önce): görünürlük = sahibin «profil görünürlüğü» gizlilik tercihi + yok sayılanlar. Döner [satırlar, sayfalama]. */
function ar_profile_list(int $per, int $page): array
{
    $w = ["o.state='valid'"]; $p = [];
    if ($f = ar_priv_sql('pp.profile_user_id', 'priv_view_profile', $p)) $w[] = $f;
    if ($ig = ar_ignored_ids()) $w[] = 'pp.user_id NOT IN (' . ar_in($ig, $p) . ')';
    $where = implode(' AND ', $w);
    $total = (int)val("SELECT COUNT(*) FROM profile_posts pp JOIN users o ON o.id=pp.profile_user_id WHERE $where", $p);
    $pg = paginate($total, $per, $page);
    $rows = all("SELECT pp.id, pp.profile_user_id, pp.user_id, pp.username, pp.created_at, pp.message, o.username AS oname, u.avatar_ver
        FROM profile_posts pp JOIN users o ON o.id=pp.profile_user_id LEFT JOIN users u ON u.id=pp.user_id WHERE $where
        ORDER BY pp.created_at DESC, pp.id DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $p);
    $cm = [];
    if ($rows) {                                           // yorum sayıları (üye profili modülünün tablosu varsa)
        try { $q = []; $in = ar_in(array_map(fn($r) => (int)$r['id'], $rows), $q); foreach (all("SELECT profile_post_id, COUNT(*) c FROM profile_post_comments WHERE profile_post_id IN ($in) GROUP BY profile_post_id", $q) as $r) $cm[(int)$r['profile_post_id']] = (int)$r['c']; }
        catch (Throwable) {}
    }
    foreach ($rows as &$r) $r['comments'] = $cm[(int)$r['id']] ?? 0;
    unset($r);
    return [$rows, $pg];
}

// ================================================================ 3) etkinlik akışı (son aktivite / haber akışı)
const AR_EV_RANK = ['post' => 4, 'reaction' => 3, 'profile' => 2, 'trophy' => 1];

function ar_cursor_parse(string $s): ?array { return preg_match('~^(\d{1,11})-([1-4])-(\d{1,12})$~', $s, $m) ? [(int)$m[1], (int)$m[2], (int)$m[3]] : null; }
/** «İmleçten sonra gelenler» koşulu — sıralama: zaman ↓, tür sırası ↓, no ↓ (kaynağın sabit sırası $rank). */
function ar_cursor_sql(?array $cur, int $rank, string $tsCol, string $idCol, array &$w, array &$p): void
{
    if (!$cur) return;
    [$ts, $rk, $id] = $cur;
    if ($rank < $rk) { $w[] = "$tsCol <= ?"; $p[] = $ts; }
    elseif ($rank === $rk) { $w[] = "($tsCol < ? OR ($tsCol = ? AND $idCol < ?))"; array_push($p, $ts, $ts, $id); }
    else { $w[] = "$tsCol < ?"; $p[] = $ts; }
}
function ar_node_of(array $r): array
{
    return ['title' => (string)$r['ntitle'], 'url' => url_node(['id' => (int)$r['node_id'], 'slug' => (string)($r['nslug'] ?? ''), 'node_name' => (string)($r['nname'] ?? ''), 'type' => (string)($r['ntype'] ?? 'forum'), 'title' => (string)$r['ntitle']])];
}
/** Ortak actor süzgeçleri: haber akışı gizliliği (üyenin tercihi), yok sayılanlar. */
function ar_actor_filters(string $col, array &$w, array &$p): void
{
    if ($f = ar_priv_sql($col, 'priv_view_news_feed', $p)) $w[] = $f;
    if ($ig = ar_ignored_ids()) $w[] = "$col NOT IN (" . ar_in($ig, $p) . ')';
}
/** Sorguyu indeks ipucuyla çalıştırır ($sql içindeki {IDX} yer tutucusu); indeks yoksa (şema henüz güncellenmemiş: hata 1176) ipucusuz yeniden dener. */
function ar_all_idx(string $sql, string $hint, array $p): array
{
    try { return all(str_replace('{IDX}', $hint, $sql), $p); }
    catch (PDOException $e) { if ((int)($e->errorInfo[1] ?? 0) !== 1176) throw $e; return all(str_replace('{IDX}', '', $sql), $p); }
}
/** Mesajlar: yanıt + yeni konu olayları. $mode feed: takip edilen üyeler + izlenen forumlardaki yeni konular. */
function ar_ev_posts(int $n, ?array $cur, string $mode, array $st): array
{
    $w = []; $p = [];
    $w[] = 'p.state IN (' . ar_in($st, $p) . ')'; $w[] = 't.state IN (' . ar_in($st, $p) . ')';
    ar_cursor_sql($cur, AR_EV_RANK['post'], 'p.created_at', 'p.id', $w, $p);
    ar_actor_filters('p.user_id', $w, $p);
    if ($mode === 'feed') {
        $me = (int)me()['id'];
        $w[] = '(p.user_id IN (SELECT follow_user_id FROM follows WHERE user_id=?) OR (p.id=t.first_post_id AND p.user_id<>? AND t.node_id IN (SELECT node_id FROM node_watch WHERE user_id=?)))';
        array_push($p, $me, $me, $me);
    }
    $out = [];
    foreach (all('SELECT p.id, p.created_at, p.user_id, p.username, p.state, LEFT(p.message, 900) AS msg, t.id AS tid, t.title, t.state AS tstate, t.first_post_id, t.node_id, n.title AS ntitle, n.slug AS nslug, n.node_name AS nname, n.type AS ntype, u.avatar_ver
        FROM posts p JOIN threads t ON t.id=p.thread_id JOIN nodes n ON n.id=t.node_id LEFT JOIN users u ON u.id=p.user_id WHERE ' . implode(' AND ', $w) . ' ORDER BY p.created_at DESC, p.id DESC LIMIT ' . ($n + 1), $p) as $r) {
        $a = ar_actor($r); $first = (int)$r['first_post_id'] === (int)$r['id']; $th = ['id' => (int)$r['tid'], 'title' => (string)$r['title']]; $nd = ar_node_of($r);
        $state = $r['tstate'] !== 'visible' ? (string)$r['tstate'] : (string)$r['state'];
        $link = '<a class="ar-l" href="' . e($first ? url_thread($th) : url_post((int)$r['id'])) . '">' . e($r['title']) . '</a>';
        $html = $first ? __h('{kim}, {forum} forumunda {konu} başlıklı bir konu başlattı.', ['kim' => ar_actor_link($a), 'forum' => '<a href="' . e($nd['url']) . '">' . e($nd['title']) . '</a>', 'konu' => $link])
                       : __h('{kim}, {konu} başlıklı konuya cevap yazdı.', ['kim' => ar_actor_link($a), 'konu' => $link]);
        $out[] = ['type' => $first ? 'thread' : 'reply', 'ts' => (int)$r['created_at'], 'rank' => AR_EV_RANK['post'], 'id' => (int)$r['id'], 'actor' => $a, 'html' => $html, 'snip' => BBCode::plain((string)$r['msg'], 170), 'state' => $state];
    }
    return $out;
}
/** Tepkiler: «A, B üyesinin … konudaki mesajına 👍 Beğen tepkisi verdi». */
function ar_ev_reactions(int $n, ?array $cur, string $mode, array $st): array
{
    $w = []; $p = [];
    $w[] = 'p.state IN (' . ar_in($st, $p) . ')'; $w[] = 't.state IN (' . ar_in($st, $p) . ')';
    ar_cursor_sql($cur, AR_EV_RANK['reaction'], 'r.created_at', 'r.id', $w, $p);
    ar_actor_filters('r.user_id', $w, $p);
    if ($mode === 'feed') { $w[] = 'r.user_id IN (SELECT follow_user_id FROM follows WHERE user_id=?)'; $p[] = (int)me()['id']; }
    $out = [];
    foreach (ar_all_idx('SELECT STRAIGHT_JOIN r.id, r.created_at, r.user_id, ru.username, ru.avatar_ver, rt.emoji, rt.title AS rtitle, p.id AS pid, p.user_id AS puid, p.username AS pname, p.state, LEFT(p.message, 900) AS msg, t.id AS tid, t.title, t.state AS tstate
        FROM reactions r {IDX} JOIN posts p ON p.id=r.post_id JOIN threads t ON t.id=p.thread_id JOIN users ru ON ru.id=r.user_id LEFT JOIN reaction_types rt ON rt.id=r.reaction_id
        WHERE ' . implode(' AND ', $w) . ' ORDER BY r.created_at DESC, r.id DESC LIMIT ' . ($n + 1), 'FORCE INDEX (ix_created)', $p) as $r) {
        $a = ar_actor($r); $owner = ar_actor(['user_id' => $r['puid'], 'username' => $r['pname']]);
        $state = $r['tstate'] !== 'visible' ? (string)$r['tstate'] : (string)$r['state'];
        $konu = '<a class="ar-l" href="' . e(url_post((int)$r['pid'])) . '">' . e($r['title']) . '</a>'; $tepki = '<b class="ar-rx">' . e(trim((string)$r['emoji'] . ' ' . __((string)$r['rtitle']))) . '</b>';        // varsayılan (tohum) tepki adları çevrilir; özel adlar olduğu gibi kalır
        $html = $owner['url'] !== '' ? __h('{kim}, {sahip} kullanıcısının {konu} başlıklı konudaki mesajına {tepki} tepkisi verdi.', ['kim' => ar_actor_link($a), 'sahip' => ar_actor_link($owner), 'konu' => $konu, 'tepki' => $tepki])
                                     : __h('{kim}, bir üyenin {konu} başlıklı konudaki mesajına {tepki} tepkisi verdi.', ['kim' => ar_actor_link($a), 'konu' => $konu, 'tepki' => $tepki]);
        $out[] = ['type' => 'reaction', 'ts' => (int)$r['created_at'], 'rank' => AR_EV_RANK['reaction'], 'id' => (int)$r['id'], 'actor' => $a, 'html' => $html, 'snip' => BBCode::plain((string)$r['msg'], 170), 'state' => $state];
    }
    return $out;
}
/** Profil mesajları: «A, B üyesinin profiline bir mesaj yazdı» (sahibin profil görünürlüğü ve yazarın haber akışı tercihi uygulanır). */
function ar_ev_profile(int $n, ?array $cur, string $mode): array
{
    $w = ["o.state='valid'"]; $p = [];
    ar_cursor_sql($cur, AR_EV_RANK['profile'], 'pp.created_at', 'pp.id', $w, $p);
    if ($f = ar_priv_sql('pp.profile_user_id', 'priv_view_profile', $p)) $w[] = $f;
    ar_actor_filters('pp.user_id', $w, $p);
    if ($mode === 'feed') { $w[] = 'pp.user_id IN (SELECT follow_user_id FROM follows WHERE user_id=?)'; $p[] = (int)me()['id']; }
    $out = [];
    foreach (ar_all_idx('SELECT STRAIGHT_JOIN pp.id, pp.created_at, pp.user_id, pp.username, pp.profile_user_id, pp.message, o.username AS oname, u.avatar_ver
        FROM profile_posts pp {IDX} JOIN users o ON o.id=pp.profile_user_id LEFT JOIN users u ON u.id=pp.user_id WHERE ' . implode(' AND ', $w) . ' ORDER BY pp.created_at DESC, pp.id DESC LIMIT ' . ($n + 1), 'FORCE INDEX (ix_created)', $p) as $r) {
        $a = ar_actor($r); $o = ar_actor(['user_id' => $r['profile_user_id'], 'username' => $r['oname']]);
        $html = (int)$r['profile_user_id'] === (int)$r['user_id'] ? __h('{kim}, kendi profiline bir mesaj yazdı.', ['kim' => ar_actor_link($a)])
                                                                  : __h('{kim}, {sahip} kullanıcısının profiline bir mesaj yazdı.', ['kim' => ar_actor_link($a), 'sahip' => ar_actor_link($o)]);
        $out[] = ['type' => 'profile', 'ts' => (int)$r['created_at'], 'rank' => AR_EV_RANK['profile'], 'id' => (int)$r['id'], 'actor' => $a, 'html' => $html, 'snip' => BBCode::plain((string)$r['message'], 170), 'state' => 'visible'];
    }
    return $out;
}
/** Ödül açıklaması: varsayılan (tohum) açıklama = eşiklerden üretilen ölçüt metniyse etkin dile çevrilir; özel açıklamalar olduğu gibi kalır (yönetici ödül işlevi: trophy_criteria_text). */
function ar_trophy_desc(array $r): string
{
    $d = (string)$r['description'];
    if ($d === '' || !function_exists('trophy_criteria_text')) return $d;
    $m = (int)($r['min_messages'] ?? 0); $x = (int)($r['min_reactions'] ?? 0);
    return $d === __in(LANG_BASE, fn() => trophy_criteria_text($m, $x)) ? trophy_criteria_text($m, $x) : $d;
}
/** Kazanılan ödüller (kupalar). Sıra anahtarı: üye×100000+ödül (tek sayı). */
function ar_ev_trophies(int $n, ?array $cur, string $mode): array
{
    $w = ["u.state='valid'"]; $p = [];
    ar_cursor_sql($cur, AR_EV_RANK['trophy'], 'ut.awarded_at', '(ut.user_id*100000+ut.trophy_id)', $w, $p);
    ar_actor_filters('ut.user_id', $w, $p);
    if ($mode === 'feed') { $w[] = 'ut.user_id IN (SELECT follow_user_id FROM follows WHERE user_id=?)'; $p[] = (int)me()['id']; }
    $out = [];
    foreach (all('SELECT ut.user_id, ut.trophy_id, ut.awarded_at, u.username, u.avatar_ver, tr.title, tr.description, tr.points, tr.min_messages, tr.min_reactions
        FROM user_trophies ut JOIN users u ON u.id=ut.user_id JOIN trophies tr ON tr.id=ut.trophy_id WHERE ' . implode(' AND ', $w) . ' ORDER BY ut.awarded_at DESC, ut.user_id DESC, ut.trophy_id DESC LIMIT ' . ($n + 1), $p) as $r) {
        $a = ar_actor($r);
        $html = __h('{kim} yeni bir ödül kazandı: {odul}{puan}.', ['kim' => ar_actor_link($a), 'odul' => '<b class="ar-tr">🏆 ' . e(__((string)$r['title'])) . '</b>',
                                                                  'puan' => (int)$r['points'] > 0 ? ' <span class="ar-pts">' . e(__n('(+{n} puan)', '(+{n} puan)', (int)$r['points'])) . '</span>' : '']);
        $out[] = ['type' => 'trophy', 'ts' => (int)$r['awarded_at'], 'rank' => AR_EV_RANK['trophy'], 'id' => (int)$r['user_id'] * 100000 + (int)$r['trophy_id'], 'actor' => $a, 'html' => $html, 'snip' => ar_trophy_desc($r), 'state' => 'visible'];
    }
    return $out;
}
/**
 * Birleşik etkinlik akışı. $mode: 'all' (son aktivite) | 'feed' (haber akışı: takip edilen üyeler + izlenen forumlardaki yeni konular).
 * Döner: items (en çok $limit), next (sonraki grubun imleci ya da ''), mode.
 */
function ar_events(string $mode, string $cursor = '', int $limit = 20): array
{
    $cur = $cursor !== '' ? ar_cursor_parse($cursor) : null; $st = ar_states();
    $vm = can('view_members');                      // «Üye listesi ve profilleri görüntüle» izni olmayan grup profil mesajı / ödül akışını da görmez
    $all = array_merge(ar_ev_posts($limit, $cur, $mode, $st), ar_ev_reactions($limit, $cur, $mode, $st), $vm ? ar_ev_profile($limit, $cur, $mode) : [], $vm ? ar_ev_trophies($limit, $cur, $mode) : []);
    usort($all, fn($a, $b) => [$b['ts'], $b['rank'], $b['id']] <=> [$a['ts'], $a['rank'], $a['id']]);
    $more = count($all) > $limit; $items = array_slice($all, 0, $limit); $last = $items ? end($items) : null;
    return ['items' => $items, 'next' => $more && $last ? $last['ts'] . '-' . $last['rank'] . '-' . $last['id'] : '', 'mode' => $mode];
}
/** Haber akışı için görüntüleyenin takip/izleme durumu: [takip edilen üye sayısı, izlenen forum sayısı]. */
function ar_feed_sources(): array
{
    $u = me(); if (!$u) return [0, 0];
    return [(int)val('SELECT COUNT(*) FROM follows WHERE user_id=?', [$u['id']]), (int)val('SELECT COUNT(*) FROM node_watch WHERE user_id=?', [$u['id']])];
}
/** Etkinlik satırları (görünüm parçası) — sayfa ve «Daha fazla göster» yanıtı AYNI biçimi kullanır. */
function ar_events_html(array $items): string { return ar_view('arama_olay', ['items' => $items]); }
