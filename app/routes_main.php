<?php
declare(strict_types=1);
/** Okuma tarafı: ana sayfa, forum, konu, üye, arama, ek/avatar dosyaları, giriş/kayıt, site haritası. */

function vis_sql(string $col = 'state'): string
{
    if (is_mod()) return "$col<>'deleted'";
    return can('mod_approve') ? "$col IN ('visible','moderated')" : "$col='visible'";          // onay yetkisi olan üye onay bekleyenleri de görür (silinmişleri değil)
}
/** KONU SAYFASINDAKİ mesaj listesi koşulu: moderatör silinmiş mesajları da (yer tutucu olarak) görür → sayfalama bu kümeyle yapılır; diğerleri vis_sql() ile aynı. */
function post_list_sql(string $col = 'state'): string { return is_mod() ? '1=1' : vis_sql($col); }

/** Forum ağacı: kategori → forum → alt forum; sayaçlar alt ağaçla toplanır. */
function node_tree(): array
{
    $rows = all('SELECT n.*, u.avatar_ver AS last_avatar FROM nodes n LEFT JOIN users u ON u.id=n.last_user_id ORDER BY n.parent_id, n.display_order, n.id');
    $by = []; foreach ($rows as $r) { $r['kids'] = []; $r['agg_threads'] = (int)$r['thread_count']; $r['agg_posts'] = (int)$r['post_count']; $by[$r['id']] = $r; }
    foreach (array_reverse(array_keys($by)) as $id) { /* sıra önemsiz: aşağıda özyinelemeli topluyoruz */ }
    $kids = [];
    foreach ($by as $id => $n) $kids[$n['parent_id']][] = $id;
    $build = function (int $pid) use (&$build, &$by, &$kids): array {
        $out = [];
        foreach ($kids[$pid] ?? [] as $id) {
            $n = $by[$id];
            $n['kids'] = $build($id);
            foreach ($n['kids'] as $k) {
                $n['agg_threads'] += $k['agg_threads']; $n['agg_posts'] += $k['agg_posts'];
                if ($k['last_post_at'] > $n['last_post_at']) {
                    foreach (['last_post_id','last_thread_id','last_thread_title','last_post_at','last_user_id','last_username','last_avatar'] as $c) $n[$c] = $k[$c];
                }
            }
            $out[] = $n;
        }
        return $out;
    };
    return $build(0);
}
function node_get(int $id): ?array { return one('SELECT * FROM nodes WHERE id=?', [$id]); }
/**
 * Kaldırılan ya da birleştirilen forum adresi: «node_redirects» ayarında (JSON: {"eski numara ya da adres adı": yeni numara}) karşılığı varsa
 * yeni foruma kalıcı (301) yönlendirir; yoksa geri döner (çağıran 404 üretir).
 */
function node_redirect(string $key, int $page = 1, string $suffix = ''): void
{
    $m = json_decode((string)setting('node_redirects'), true);
    if (!is_array($m) || !isset($m[$key])) return;
    $n = node_get((int)$m[$key]);
    if ($n) redirect(url_node($n, 1) . $suffix, 301);       // sayfa numarası taşınmaz: birleşen forumda sıralama değişir
}
/** Konu türü etiketleri («type_prefix_ids» ayarı, virgülle numaralar): zorunlu seçim ve forumda süzme bu etiketlerle yapılır. */
function type_prefixes(): array
{
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)setting('type_prefix_ids')))));
    if (!$ids) return [];
    return array_column(all('SELECT * FROM prefixes WHERE id IN (' . implode(',', $ids) . ') ORDER BY display_order,id'), null, 'id');
}
function node_crumbs(array $n): array
{
    $c = []; $guard = 0;
    while ($n['parent_id'] && $guard++ < 8) { $n = node_get((int)$n['parent_id']); if (!$n) break; array_unshift($c, $n); }
    return $c;
}

// ---------------------------------------------------------------- ana sayfa
$home = function () {
    $tree = node_tree();
    $prefixes = array_column(all('SELECT * FROM prefixes'), null, 'id');
    $latest = all('SELECT t.*, u.avatar_ver AS av, lu.avatar_ver AS lav, n.title AS node_title, n.slug AS node_slug, ' . unread_sql() . ' AS unread
        FROM threads t JOIN nodes n ON n.id=t.node_id LEFT JOIN users u ON u.id=t.user_id LEFT JOIN users lu ON lu.id=t.last_user_id ' . unread_joins() . "
        WHERE t.state='visible' ORDER BY t.last_post_at DESC LIMIT 10", unread_params());
    $unanswered = [];
    if (($uc = max(0, min(20, (int)setting('home_unanswered_count', '0')))) > 0) {
        $skipN = array_filter(array_map('intval', explode(',', (string)setting('home_unanswered_skip_nodes'))));
        $skipP = array_filter(array_map('intval', explode(',', (string)setting('home_unanswered_skip_prefixes'))));
        $unanswered = all('SELECT t.*, u.avatar_ver AS av, lu.avatar_ver AS lav, n.title AS node_title, n.slug AS node_slug, ' . unread_sql() . ' AS unread
            FROM threads t JOIN nodes n ON n.id=t.node_id LEFT JOIN users u ON u.id=t.user_id LEFT JOIN users lu ON lu.id=t.last_user_id ' . unread_joins() . "
            WHERE t.state='visible' AND t.reply_count=0 AND t.is_open=1 AND t.sticky=0" . ($skipN ? ' AND t.node_id NOT IN (' . implode(',', $skipN) . ')' : '') . ($skipP ? ' AND t.prefix_id NOT IN (' . implode(',', $skipP) . ')' : '') . '
            ORDER BY t.created_at DESC LIMIT ' . $uc, unread_params());
    }
    $stats = ['threads' => (int)val("SELECT COUNT(*) FROM threads WHERE state='visible'"),
              'posts' => (int)val("SELECT COUNT(*) FROM posts WHERE state='visible'"),
              'members' => (int)val("SELECT COUNT(*) FROM users WHERE state='valid'")];
    $newest = one("SELECT id,username FROM users WHERE state='valid' ORDER BY id DESC LIMIT 1");
    $online = all("SELECT id,username,avatar_ver FROM users WHERE last_seen>? AND id NOT IN (SELECT user_id FROM user_prefs WHERE k='show_online_status' AND v='0') ORDER BY last_seen DESC LIMIT 40", [time() - (int)setting('online_window', '15') * 60]);       // «çevrimiçi durumumu göster» kapalı üyeler listede görünmez
    $newMembers = all("SELECT id,username,avatar_ver FROM users WHERE state='valid' ORDER BY id DESC LIMIT 12");
    render('index', compact('tree', 'stats', 'newest', 'online', 'latest', 'prefixes', 'newMembers', 'unanswered') + [
        'title' => setting('board_title') . ' — ' . mb_substr((string)setting('board_description'), 0, 70), 'canonical' => '/',
        'extra_head' => seo_ld(seo_site_graph()), 'sbKind' => 'home', 'sharePath' => '/', 'shareTitle' => setting('board_title')]);
};
route('GET', '/', $home);
route('GET', '/forums/', function () use ($home) {
    $c = '/' . url_prefixes()['forums'] . '/';                // forum listesi canlı sitede /iso-kategori/ idi
    if (request_path_raw() !== $c) redirect($c, 301);
    $home();
});

// ---------------------------------------------------------------- forum (düğüm)
function node_page(array $node, string $page = '1'): void {
    $canon = url_node($node, max(1, (int)$page));
    if (rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) !== $canon) redirect($canon, 301);
    $crumbs = node_crumbs($node);
    $kids = all('SELECT n.*, u.avatar_ver AS last_avatar FROM nodes n LEFT JOIN users u ON u.id=n.last_user_id WHERE n.parent_id=? ORDER BY n.display_order,n.id', [$node['id']]);
    $threads = []; $pg = paginate(0, 25, 1);
    $types = $node['type'] === 'forum' ? type_prefixes() : [];
    $fType = (int)get('etiket'); if (!isset($types[$fType])) $fType = 0;            // süzgeç: yalnız tanımlı tür etiketleri
    $fOpen = get('cevapsiz') === '1';
    $where = ($fType ? ' AND t.prefix_id=' . $fType : '') . ($fOpen ? ' AND t.reply_count=0' : '');
    $fq = http_build_query(array_filter(['etiket' => $fType ?: null, 'cevapsiz' => $fOpen ? 1 : null])); $fq = $fq !== '' ? '?' . $fq : '';
    if ($node['type'] === 'forum') {
        $per = max(5, min(100, (int)setting('threads_per_page', '25')));
        $pg = paginate((int)val('SELECT COUNT(*) FROM threads t WHERE t.node_id=? AND ' . vis_sql('t.state') . $where, [$node['id']]), $per, (int)$page);
        $threads = all('SELECT t.*, u.avatar_ver AS av, lu.avatar_ver AS lav, ' . unread_sql() . ' AS unread FROM threads t
            LEFT JOIN users u ON u.id=t.user_id LEFT JOIN users lu ON lu.id=t.last_user_id ' . unread_joins() . '
            WHERE t.node_id=:nid AND ' . vis_sql('t.state') . $where . ' ORDER BY t.sticky DESC, t.last_post_at DESC LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], unread_params() + [':nid' => $node['id']]);
    }
    $prefixes = array_column(all('SELECT * FROM prefixes'), null, 'id');
    $bc = [[__('Forumlar'), '/']]; foreach ($crumbs as $c) $bc[] = [$c['title'], url_node($c)]; $bc[] = [$node['title'], url_node($node)];
    $ld = seo_ld([seo_breadcrumb($bc), ['@type' => 'CollectionPage', 'name' => $node['title'], 'url' => seo_abs(url_node($node)), 'description' => $node['description'] ?: $node['title'], 'inLanguage' => 'tr-TR', 'isPartOf' => ['@id' => seo_abs('/') . '#site']]]);
    render('node', compact('node', 'crumbs', 'kids', 'threads', 'pg', 'prefixes', 'types', 'fType', 'fOpen', 'fq') + [
        'noindex' => $fq !== '',                                                   // süzülmüş görünümler arama motoruna kapalı; asıl adres canonical
        'title' => $node['title'] . ($pg['page'] > 1 ? ' — ' . __('Sayfa {n}', ['n' => $pg['page']]) : '') . ' — ' . setting('board_title'), 'canonical' => $canon,
        'desc' => ($node['description'] ?: $node['title']) . ($pg['page'] > 1 ? ' (' . __('Sayfa {n}', ['n' => $pg['page']]) . ')' : ''),
        'extra_head' => $ld . seo_prev_next($pg['page'], $pg['pages'], fn($p) => url_node($node, $p)),
    ]);
}
route('GET', '/forums/(?<slug>[^/]*?)\.(?<id>\d+)/(?:page-(?<page>\d+))?', function (string $slug, string $id, string $page = '1') {
    $n = node_get((int)$id); if (!$n) node_redirect((string)(int)$id);
    node_page($n ?: not_found(__('Forum bulunamadı.')), $page);
});
// XenForo: adı (node_name) verilmiş forumlar numarasız açılır: /iso-kategori/ISO-3834-Kaynakli-Imalat-Yeterlilik/
route('GET', '/forums/(?<name>[^/.]+)/(?:page-(?<page>\d+))?', function (string $name, string $page = '1') {
    $n = one('SELECT * FROM nodes WHERE node_name=? LIMIT 1', [$name]); if (!$n) node_redirect($name);
    node_page($n ?: not_found(__('Forum bulunamadı.')), $page);
});

// ---------------------------------------------------------------- konu
function thread_page_for(int $postId): ?array
{
    $p = one('SELECT p.id,p.thread_id,p.position,p.state,p.user_id FROM posts p WHERE p.id=?', [$postId]);
    if (!$p) return null;
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]);
    if (!$t) return null;
    // silinmiş / onay bekleyen içeriğin başlığı adreste sızmasın (yalnız moderatör, onay yetkilisi ve içeriğin sahibi bilir)
    if (($t['state'] !== 'visible' || $p['state'] === 'deleted') && !is_mod() && !mod_can('mod_approve') && (int)(me()['id'] ?? 0) !== (int)$t['user_id']) return null;
    $before = (int)val("SELECT COUNT(*) FROM posts WHERE thread_id=? AND id<? AND " . post_list_sql(), [$t['id'], $postId]);
    $per = max(5, min(100, (int)setting('posts_per_page', '20')));
    return ['t' => $t, 'page' => intdiv($before, $per) + 1, 'pid' => $postId];
}
route('GET', '/posts/(?<id>\d+)/', function (string $id) {
    $r = thread_page_for((int)$id) ?: not_found(__('Mesaj bulunamadı.'));
    redirect(url_thread($r['t'], $r['page']) . '#post-' . $r['pid'], 301);
});
// XenForo kısayolları: /konu/ad.ID/latest (son mesaj), /unread (okunmamış → son sayfa), /reply (yanıt formu)
route('GET', '/threads/(?<slug>[^/]*?)\.(?<id>\d+)/(?<act>latest|unread|reply)/?', function (string $slug, string $id, string $act) {
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: not_found(__('Konu bulunamadı.'));
    if ($act === 'reply') redirect('/threads/' . (int)$t['id'] . '/cevap/', 301);
    $last = (int)val('SELECT MAX(id) FROM posts WHERE thread_id=? AND ' . vis_sql(), [$t['id']]);
    $r = $last ? thread_page_for($last) : null;
    redirect($r ? url_thread($r['t'], $r['page']) . '#post-' . $r['pid'] : url_thread($t), 301);
});
route('GET', '/threads/(?<slug>[^/]*?)\.(?<id>\d+)/post-(?<pid>\d+)', function (string $slug, string $id, string $pid) {
    $r = thread_page_for((int)$pid) ?: not_found();
    redirect(url_thread($r['t'], $r['page']) . '#post-' . $r['pid'], 301);
});
route('GET', '/threads/(?<slug>[^/]*?)\.(?<id>\d+)/(?:page-(?<page>\d+))?', function (string $slug, string $id, string $page = '1') {
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: not_found(__('Konu bulunamadı.'));
    if ($t['state'] === 'deleted' && !is_mod()) { http_response_code(410); render('error', ['code' => 410, 'msg' => __('Bu konu kaldırılmış.'), 'noindex' => true]); return; }
    if ($t['state'] === 'moderated' && !mod_can('mod_approve') && (me()['id'] ?? 0) != $t['user_id']) not_found(__('Bu konu onay bekliyor.'));
    $canon = url_thread($t, max(1, (int)$page));
    if (rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) !== $canon) redirect($canon, 301);
    $node = node_get((int)$t['node_id']);
    $crumbs = array_merge(node_crumbs($node), [$node]);
    $per = max(5, min(100, (int)setting('posts_per_page', '20')));
    $pg = paginate((int)val('SELECT COUNT(*) FROM posts WHERE thread_id=? AND ' . post_list_sql(), [$t['id']]), $per, (int)$page);
    $posts = all('SELECT * FROM posts WHERE thread_id=? AND ' . post_list_sql() . ' ORDER BY id LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], [$t['id']]);
    $ids = array_column($posts, 'id');
    $uids = array_values(array_unique(array_column($posts, 'user_id')));
    $authors = $uids ? array_column(all('SELECT * FROM users WHERE id IN (' . implode(',', array_fill(0, count($uids), '?')) . ')', $uids), null, 'id') : [];
    $groups = array_column(all('SELECT * FROM groups_'), null, 'id');
    $attach = []; $rx = []; $myrx = []; $bookmarked = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (all("SELECT * FROM attachments WHERE post_id IN ($in) ORDER BY id", $ids) as $a) $attach[$a['post_id']][] = $a;
        foreach (all("SELECT post_id,reaction_id,COUNT(*) c FROM reactions WHERE post_id IN ($in) GROUP BY post_id,reaction_id ORDER BY c DESC", $ids) as $r) $rx[$r['post_id']][$r['reaction_id']] = $r['c'];
        if ($u = me()) {
            foreach (all("SELECT post_id,reaction_id FROM reactions WHERE user_id=? AND post_id IN ($in)", array_merge([$u['id']], $ids)) as $r) $myrx[$r['post_id']] = $r['reaction_id'];
            foreach (all("SELECT post_id FROM bookmarks WHERE user_id=? AND post_id IN ($in)", array_merge([$u['id']], $ids)) as $r) $bookmarked[$r['post_id']] = 1;
        }
    }
    $rtypes = array_column(all('SELECT * FROM reaction_types ORDER BY display_order'), null, 'id');
    $prefix = $t['prefix_id'] ? one('SELECT * FROM prefixes WHERE id=?', [$t['prefix_id']]) : null;
    // anket
    $poll = null;
    if ($pl = one('SELECT * FROM polls WHERE thread_id=?', [$t['id']])) {
        $opts = all('SELECT * FROM poll_options WHERE poll_id=? ORDER BY display_order,id', [$pl['id']]);
        $voted = ($u = me()) ? (int)val('SELECT COUNT(*) FROM poll_votes WHERE poll_id=? AND user_id=?', [$pl['id'], $u['id']]) > 0 : false;
        $closed = $pl['close_at'] && $pl['close_at'] < time();
        $pl['options'] = $opts; $pl['total_votes'] = array_sum(array_column($opts, 'votes'));
        $pl['can_vote'] = (bool)me() && !$voted && !$closed; $pl['closed'] = $closed; $poll = $pl;
    }
    $watching = ($u = me()) ? (bool)val('SELECT 1 FROM thread_watch WHERE user_id=? AND thread_id=?', [$u['id'], $t['id']]) : false;
    $allForums = is_mod() ? all("SELECT id,title FROM nodes WHERE type='forum' ORDER BY title") : [];
    // görüntülenme sayısı (oturum başına bir kez)
    if (empty($GLOBALS['YBS_HEAD']) && empty($_SESSION['seen_t'][$t['id']])) { $_SESSION['seen_t'][$t['id']] = 1; q('UPDATE threads SET view_count=view_count+1 WHERE id=?', [$t['id']]); }
    if (empty($GLOBALS['YBS_HEAD']) && ($u = me())) q('INSERT INTO thread_read (user_id,thread_id,read_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE read_at=VALUES(read_at)', [$u['id'], $t['id'], time()]);
    $first = $posts[0]['message'] ?? '';
    $fp = one('SELECT message, created_at, username, user_id FROM posts WHERE id=?', [$t['first_post_id']]) ?: ['message' => $first, 'created_at' => $t['created_at'], 'username' => $t['username'], 'user_id' => $t['user_id']];
    $bc = [[__('Forumlar'), '/']]; foreach ($crumbs as $c) $bc[] = [$c['title'], url_node($c)]; $bc[] = [$t['title'], url_thread($t)];
    $ldThread = ['@type' => 'DiscussionForumPosting', '@id' => seo_abs(url_thread($t)) . '#thread', 'mainEntityOfPage' => seo_abs(url_thread($t)), 'headline' => mb_substr($t['title'], 0, 110), 'inLanguage' => 'tr-TR',
        'text' => BBCode::plain($fp['message'], 400), 'datePublished' => date('c', (int)$t['created_at']), 'dateModified' => date('c', (int)($t['last_post_at'] ?: $t['created_at'])),
        'author' => ['@type' => 'Person', 'name' => $fp['username'] ?: __('Üye'), 'url' => $fp['user_id'] ? seo_abs('/members/' . (int)$fp['user_id'] . '/') : null],
        'publisher' => ['@id' => seo_abs('/') . '#org'], 'commentCount' => (int)$t['reply_count'],
        'interactionStatistic' => [['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => (int)$t['reply_count']], ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/ViewAction', 'userInteractionCount' => (int)$t['view_count']]]];
    $ldThread['author'] = array_filter($ldThread['author'], fn($v) => $v !== null);
    $ld = seo_ld([seo_breadcrumb($bc), $ldThread]);
    render('thread', compact('t', 'node', 'crumbs', 'posts', 'pg', 'authors', 'groups', 'attach', 'rx', 'myrx', 'rtypes', 'poll', 'prefix', 'watching', 'allForums', 'bookmarked') + [
        'title' => $t['title'] . ($pg['page'] > 1 ? ' — ' . __('Sayfa {n}', ['n' => $pg['page']]) : '') . ' — ' . $node['title'], 'canonical' => $canon, 'desc' => apply_filters('thread_description', BBCode::plain($first, 160), (int)$t['id']),
        'extra_head' => $ld . seo_prev_next($pg['page'], $pg['pages'], fn($p) => url_thread($t, $p)),
        'noindex' => $t['state'] !== 'visible',
    ]);
});

// ---------------------------------------------------------------- üyeler: /uyeler/ dizini + /uyeler/ad.ID/ profili → app/routes_x_uyeler.php

// ---------------------------------------------------------------- arama: gelişmiş arama /ara/ → app/routes_x_arama.php

// ---------------------------------------------------------------- ek ve avatar dosyaları
route('GET', '/attachments/(?:[^/]*?\.)?(?<id>\d+)/', function (string $id) {
    $a = one('SELECT * FROM attachments WHERE id=?', [(int)$id]) ?: not_found(__('Ek bulunamadı.'));
    if (!attach_can_view($a)) not_found(__('Ek bulunamadı.'));                                         // özel konuşma / silinmiş / onay bekleyen içeriğin eki: yetkisizse varlığı bile belli olmaz
    $f = cfg('storage') . '/' . $a['stored_path'];
    if (!is_file($f)) not_found(__('Ek dosyası bulunamadı.'));
    $mime = attach_clean_mime((string)$a['mime']);                                                 // svg/html/xml gibi çalışabilir türler octet-stream olur
    $img = in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true); $force = isset($_GET['indir']);       // indir = zorla indirme (galerideki "İndir" düğmesi)
    // Misafir kuralı (Ayarlar → Dosya yükleme → "Misafirler ekleri indirebilsin", varsayılan KAPALI): ziyaretçi yalnızca resmi GÖRÜR (yazı içinde / galeride);
    // belge/dosya indiremez, resmi de indiremez → giriş/kayıt penceresine yönlendirilir. Kural sunucuda zorlanır (bağlantıyı gizlemek yetmez).
    if (!me() && setting('guest_download', '0') !== '1' && (!$img || $force)) attach_login_required();
    if (empty($GLOBALS['YBS_HEAD'])) q('UPDATE attachments SET views=views+1 WHERE id=?', [$a['id']]);
    $inline = !$force && attach_inline_ok($mime);                                                 // yalnız raster resim ve PDF tarayıcıda görüntülenir; indir=1 indirmeyi zorlar
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($f));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($a['filename']));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Cache-Control: ' . attach_cache_control($a));                                        // yalnız yayındaki içeriğin resimleri ortak önbelleğe girer
    readfile($f); exit;
});
route('GET', '/avatar/(?<uid>\d+)/(?<size>[osml])\.jpg', function (string $uid, string $size) {
    $id = (int)$uid;
    foreach ([$size, 'o', 'l', 'm', 's'] as $s) {
        $f = cfg('storage') . "/avatars/$s/" . intdiv($id, 1000) . "/$id.jpg";
        if (is_file($f)) {
            header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($f)); header('Cache-Control: public, max-age=604800');
            readfile($f); exit;
        }
    }
    http_response_code(404); exit;
});

// (giriş / çıkış / kayıt / sosyal giriş rotaları routes_auth.php içindedir)

// ---------------------------------------------------------------- statik sayfalar, site haritası
route('GET', '/sitemap\.xml', function () {
    header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=3600');
    $base = site_url(); $n = (int)ceil((int)val("SELECT COUNT(*) FROM threads WHERE state='visible'") / 1000);
    echo '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    echo "<sitemap><loc>$base/sitemap-forumlar.xml</loc></sitemap>";
    for ($i = 1; $i <= max(1, $n); $i++) echo "<sitemap><loc>$base/sitemap-konular-$i.xml</loc></sitemap>";
    echo '</sitemapindex>'; exit;
});
route('GET', '/sitemap-forumlar\.xml', function () {
    header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=3600');
    $base = site_url(); echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    echo "<url><loc>$base/</loc><changefreq>hourly</changefreq><priority>1.0</priority></url>";
    foreach (all("SELECT * FROM nodes WHERE type='forum'") as $nd) echo '<url><loc>' . e($base . url_node($nd)) . '</loc>' . ($nd['last_post_at'] ? '<lastmod>' . date('c', (int)$nd['last_post_at']) . '</lastmod>' : '') . '<changefreq>daily</changefreq><priority>0.8</priority></url>';
    echo '</urlset>'; exit;
});
route('GET', '/sitemap-konular-(?<i>\d+)\.xml', function (string $i) {
    header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=3600');
    $base = site_url(); $off = max(0, ((int)$i - 1) * 1000);
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (all("SELECT id,title,last_post_at,reply_count FROM threads WHERE state='visible' ORDER BY id LIMIT 1000 OFFSET $off") as $t)
        echo '<url><loc>' . e($base . url_thread($t)) . '</loc><lastmod>' . date('c', (int)$t['last_post_at']) . '</lastmod><changefreq>' . ($t['last_post_at'] > time() - 90 * 86400 ? 'weekly' : 'yearly') . '</changefreq></url>';
    echo '</urlset>'; exit;
});
route('GET', '/robots\.txt', function () {
    header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /yonetim/\nDisallow: /giris/\nDisallow: /kayit/\nDisallow: /ara/\nDisallow: /r/\nDisallow: /mesajlar/\nDisallow: /dil/degistir/\nDisallow: /bildirimler/\nDisallow: /yer-imleri/\nDisallow: /cikis/\nDisallow: /parola-sifirla/\nDisallow: /posts/\n" . (trim((string)setting('seo_robots_extra')) !== '' ? trim((string)setting('seo_robots_extra')) . "\n" : '') . "Sitemap: " . site_url() . "/sitemap.xml\n"; exit;       // i18n-ok (robots.txt: makine metni, adres yolları)
});
