<?php
declare(strict_types=1);
/** Akışlar (yeni mesajlar, son etkinlik, takip edilenler, RSS), açılır pencereler, okundu işaretleme, çerez onayı, iletişim, yardım merkezi. */

function feed_threads(string $extraWhere, array $extraParams, int $limit, int $offset, string $order = 't.last_post_at DESC'): array
{
    return all('SELECT t.*, u.avatar_ver AS av, lu.avatar_ver AS lav, n.title AS node_title, n.slug AS node_slug, ' . unread_sql() . ' AS unread
        FROM threads t JOIN nodes n ON n.id=t.node_id LEFT JOIN users u ON u.id=t.user_id LEFT JOIN users lu ON lu.id=t.last_user_id ' . unread_joins() . "
        WHERE t.state='visible' $extraWhere ORDER BY $order LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, unread_params() + $extraParams);
}
function feed_count(string $extraWhere, array $extraParams): int
{
    return (int)val('SELECT COUNT(*) FROM threads t ' . unread_joins() . " WHERE t.state='visible' $extraWhere", array_intersect_key(unread_params(), [':uid' => 1, ':uid2' => 1]) + $extraParams);
}
function feed_render(string $heading, array $threads, array $pg, string $base, array $tabs = [], ?string $emptyMsg = null): void       // $heading / $emptyMsg ÇEVRİLMİŞ düz metin gelir (görünümde e() uygulanır)
{
    $emptyMsg ??= __('Gösterilecek konu yok.');                 // varsayılan sabit ifade olmak zorunda: çeviri çalışma anında yapılır
    $prefixes = array_column(all('SELECT * FROM prefixes'), null, 'id');
    render('feed', compact('heading', 'threads', 'pg', 'base', 'tabs', 'prefixes', 'emptyMsg') + ['title' => $heading . ' — ' . setting('board_title'), 'noindex' => true]);
}

// ---------------------------------------------------------------- yeni / son mesajlar (/son-mesajlar/, /yeni-mesajlar/, okundu): app/routes_x_arama.php
route('GET', '/izlenenler/', function () {
    $u = require_login();
    $where = ' AND t.id IN (SELECT thread_id FROM thread_watch WHERE user_id=' . (int)$u['id'] . ')';
    $pg = paginate(feed_count($where, []), 25, (int)get('sayfa', '1'));
    feed_render(__('Takip edilen konular'), feed_threads($where, [], $pg['per'], $pg['offset']), $pg, '/izlenenler/?', [], __('Henüz bir konuyu takip etmiyorsunuz. Konu sayfasındaki “Takip et” düğmesini kullanın.'));
});
route('POST', '/forumlar/okundu/', function () {
    csrf_check(); $u = require_login();
    q('UPDATE users SET read_marker=? WHERE id=?', [time(), $u['id']]);
    q('DELETE FROM thread_read WHERE user_id=? AND read_at<?', [$u['id'], time() - 3600]);
    flash(__('Tüm forumlar okundu olarak işaretlendi.'));
    $back = $_SERVER['HTTP_REFERER'] ?? '/'; redirect(safe_path((string)(parse_url($back, PHP_URL_PATH) ?: '/')));       // GÜVENLİK: Referer yolu "//kotu.example" olabilir (açık yönlendirme) → yalnızca site içi yol
});
route('POST', '/forums/(?<id>\d+)/okundu/', function (string $id) {
    csrf_check(); $u = require_login(); $n = node_get((int)$id) ?: not_found();
    $ids = [(int)$n['id']]; $q = [(int)$n['id']];
    while ($q) { $p = array_shift($q); foreach (all('SELECT id FROM nodes WHERE parent_id=?', [$p]) as $c) { $ids[] = (int)$c['id']; $q[] = (int)$c['id']; } }
    foreach ($ids as $nid) q('INSERT INTO node_read (user_id,node_id,read_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE read_at=VALUES(read_at)', [$u['id'], $nid, time()]);
    flash(__('“{baslik}” okundu olarak işaretlendi.', ['baslik' => (string)$n['title']])); redirect(url_node($n));
});

// ---------------------------------------------------------------- son etkinlik / haber akışı / profil mesajları: app/routes_x_arama.php

// ---------------------------------------------------------------- RSS
/** RSS çıktısı: $node null ise tüm forumlar, verilirse o forum/kategori (alt forumlarıyla). */
function rss_output(?array $node = null): void
{
    header('Content-Type: application/rss+xml; charset=utf-8'); header('Cache-Control: public, max-age=600');
    $base = site_url();
    $self = $node ? url_node($node) . 'index.rss' : '/rss/';
    $where = "t.state='visible'"; $par = [];
    if ($node) {                                                     // düğüm + tüm alt düğümleri
        $ids = [(int)$node['id']]; $edge = $ids;
        for ($i = 0; $i < 6 && $edge; $i++) { $in = implode(',', array_fill(0, count($edge), '?')); $edge = array_map('intval', array_column(all("SELECT id FROM nodes WHERE parent_id IN ($in)", $edge), 'id')); $ids = array_merge($ids, $edge); }
        $where .= ' AND t.node_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; $par = $ids;
    }
    echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
    $rssLang = str_replace('_', '-', lang_meta((string)setting('lang_default', LANG_BASE))['og']);        // akışın dili = forumun varsayılan içerik dili (okuyucunun arayüz dili değil); Türkçe: tr-TR
    echo '<title>' . e(($node ? $node['title'] . ' — ' : '') . setting('board_title')) . '</title><link>' . e($base) . ($node ? url_node($node) : '/') . '</link><description>' . e(setting('board_description')) . '</description><language>' . e($rssLang) . '</language>';
    echo '<atom:link href="' . e($base . $self) . '" rel="self" type="application/rss+xml"/>';
    foreach (all("SELECT t.*, (SELECT message FROM posts WHERE id=t.first_post_id) AS msg, n.title AS node_title FROM threads t JOIN nodes n ON n.id=t.node_id WHERE $where ORDER BY t.last_post_at DESC LIMIT 25", $par) as $t) {
        $link = $base . url_thread($t);
        echo '<item><title>' . e($t['title']) . '</title><link>' . e($link) . '</link><guid isPermaLink="true">' . e($link) . '</guid><pubDate>' . date('r', (int)$t['created_at']) . '</pubDate>'
           . '<category>' . e($t['node_title']) . '</category><description>' . e(BBCode::plain((string)$t['msg'], 400)) . '</description></item>';
    }
    echo '</channel></rss>'; exit;
}
route('GET', '/rss/', fn() => rss_output());
// eski XenForo besleme adresleri: /iso-kategori/-/index.rss (hepsi) ve /iso-kategori/forum-adi.ID/index.rss
route('GET', '/forums/(?<x>-|[^/]*?\.\d+)/index\.rss', function (string $x) {
    if ($x === '-') rss_output();
    preg_match('~\.(\d+)$~', $x, $m); $n = one('SELECT * FROM nodes WHERE id=?', [(int)($m[1] ?? 0)]);
    if (!$n) node_redirect((string)(int)($m[1] ?? 0), 1, 'index.rss');
    rss_output($n ?: not_found(__('Forum bulunamadı.')));
});

// ---------------------------------------------------------------- açılır pencereler (bildirim / özel mesaj)
route('GET', '/bildirimler/pencere/', function () {
    $u = me(); if (!$u) { http_response_code(401); exit; }
    $rows = all('SELECT a.*, fu.avatar_ver FROM alerts a LEFT JOIN users fu ON fu.id=a.from_user_id WHERE a.user_id=? ORDER BY a.created_at DESC, a.id DESC LIMIT 12', [$u['id']]);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    if (!$rows) { echo '<div class="pop-empty">' . __e('Henüz bildiriminiz yok.') . '</div>'; }
    foreach ($rows as $a) {
        [$html, $href] = alert_text($a);
        echo '<a class="pop-i' . ($a['read_at'] ? '' : ' unread') . '" href="' . e($href) . '">' . ui_avatar((int)$a['from_user_id'], (int)($a['avatar_ver'] ?? 0), (string)$a['from_username'], 's', 's')
           . '<span class="txt">' . $html . '<small>' . e(ago((int)$a['created_at'])) . '</small></span></a>';
    }
    q('UPDATE alerts SET read_at=? WHERE user_id=? AND read_at=0', [time(), $u['id']]);
    q('UPDATE users SET alerts_unread=0 WHERE id=?', [$u['id']]);
    exit;
});
route('GET', '/mesajlar/pencere/', function () {
    $u = me(); if (!$u) { http_response_code(401); exit; }
    $rows = all("SELECT c.*, cu.last_read_at, lu.avatar_ver FROM conversation_users cu JOIN conversations c ON c.id=cu.conversation_id LEFT JOIN users lu ON lu.id=c.last_user_id
        WHERE cu.user_id=? AND cu.state='active' ORDER BY c.last_message_at DESC LIMIT 10", [$u['id']]);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    if (!$rows) { echo '<div class="pop-empty">' . __e('Henüz özel mesajınız yok.') . '</div>'; exit; }
    foreach ($rows as $c) {
        $unread = $c['last_message_at'] > $c['last_read_at'] && $c['last_user_id'] != $u['id'];
        echo '<a class="pop-i' . ($unread ? ' unread' : '') . '" href="/mesajlar/' . (int)$c['id'] . '/">' . ui_avatar((int)$c['last_user_id'], (int)($c['avatar_ver'] ?? 0), (string)$c['last_username'], 's', 's')
           . '<span class="txt">' . e($c['title']) . '<small>' . e($c['last_username']) . ' · ' . e(ago((int)$c['last_message_at'])) . '</small></span></a>';
    }
    exit;
});

// ---------------------------------------------------------------- çerez onayı, görüntülenme sayacı
// GÜVENLİK: bu iki uç oturumsuz çalışır (önbellekli sayfada CSRF belirteci yoktur) → CSRF yerine "aynı site" başlığı (Sec-Fetch-Site / Origin) denetlenir + hız sınırı.
route('POST', '/cerez-onay/', function () {
    header('Content-Type: application/json');
    if (!same_origin_request()) { http_response_code(403); echo '{"ok":false}'; exit; }
    if (!rate_limit('cerez:' . ip_key(), 30, 3600)) { http_response_code(429); echo '{"ok":false}'; exit; }          // consent_log tablosu şişirilemesin
    $c = post('choice') === 'all' ? 'all' : 'necessary';
    q('INSERT INTO consent_log (ip_hash,choice,created_at) VALUES (?,?,?)', [substr(hash('sha256', client_ip() . 'ybsf'), 0, 16), $c, time()]);
    echo json_encode(['ok' => true]); exit;
});
route('POST', '/sayac/(?<id>\d+)/', function (string $id) {
    // önbellekli sayfalarda da konu görüntülenmesini sayar (aynı ziyaretçi için saatte bir)
    header('Content-Type: application/json');
    if (!same_origin_request()) { http_response_code(403); echo '{"ok":false}'; exit; }
    if (setting('views_count', '1') !== '1') { echo '{"ok":true}'; exit; }
    $t = one("SELECT id FROM threads WHERE id=? AND state='visible'", [(int)$id]);
    $seen = array_filter(explode(',', (string)($_COOKIE['ybsv'] ?? '')));
    if ($t && !in_array((string)(int)$id, $seen, true) && rate_limit('view:' . client_ip(), 120, 3600)) {
        q('UPDATE threads SET view_count=view_count+1 WHERE id=?', [(int)$id]);
        $seen[] = (string)(int)$id; setcookie('ybsv', implode(',', array_slice($seen, -25)), ['expires' => time() + 3600, 'path' => '/', 'samesite' => 'Lax']);
    }
    echo '{"ok":true}'; exit;
});

// ---------------------------------------------------------------- duyurular (site geneli) ve çerez onaylı betikler
add_action('site_notices', function () {
    $dismissed = array_filter(explode(',', (string)($_COOKIE['ybsn'] ?? '')));
    $fromSearch = (bool)preg_match('~(google|bing|yandex|duckduckgo|yahoo|facebook|t\.co)~i', $_SERVER['HTTP_REFERER'] ?? '');
    foreach (all('SELECT * FROM notices WHERE active=1 ORDER BY display_order,id') as $n) {
        if (in_array((string)$n['id'], $dismissed, true)) continue;
        if ($n['only_search'] && !$fromSearch) continue;
        echo '<div class="notice ' . e((string)($n['style'] ?: 'primary')) . '" data-notice="' . (int)$n['id'] . '">' . ($n['dismissible'] ? '<button class="x" type="button" aria-label="' . __e('Kapat') . '">×</button>' : '') . BBCode::render((string)$n['message']) . '</div>';
    }
});
// Analytics betiği ve CSP izni app/lib/seo.php içinde (önbellekten sunulan sayfalarda rota dosyaları yüklenmez).

// ---------------------------------------------------------------- iletişim formu
route('GET', '/bize-ulasin/', function () { render('contact', ['v' => [], 'errors' => [], 'sent' => false, 'title' => __('Bize ulaşın') . ' — ' . setting('board_title'), 'canonical' => '/bize-ulasin/']); });
route('POST', '/bize-ulasin/', function () {
    csrf_check();
    $v = ['name' => mb_substr(post('name'), 0, 80), 'email' => post('email'), 'subject' => mb_substr(post('subject'), 0, 150), 'message' => mb_substr(post('message'), 0, 5000)];
    $err = [];
    if (post('website_url') !== '') { redirect('/'); }                       // bot tuzağı
    if (!rate_limit('iletisim:' . ip_key(), 3, 3600)) too_many(__('Bu adresten çok fazla mesaj gönderildi. Daha sonra tekrar deneyin.'));
    if (!me() && ($ce = captcha_check('contact')) !== null) $err[] = $ce;       // ziyaretçiler için bot doğrulaması (Yönetim → Bot koruması)
    if ($v['name'] === '') $err[] = __('Adınızı yazın.');
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err[] = __('Geçerli bir e-posta adresi yazın.');
    if ($v['subject'] === '') $err[] = __('Konu yazın.');
    if (mb_strlen($v['message']) < 10) $err[] = __('Mesajınız en az 10 karakter olmalı.');
    if ($err) { render('contact', ['v' => $v, 'errors' => $err, 'sent' => false, 'title' => __('Bize ulaşın'), 'noindex' => true]); return; }
    insert('contact_messages', $v + ['ip' => setting('hide_ip_posts') === '1' ? '' : client_ip(), 'created_at' => time()]);
    $to = trim((string)setting('contact_email'));
    if ($to !== '') {                                                            // yönetici bildirimi: forumun varsayılan dilinde (alıcı = site yöneticisi)
        [$mailFrom, $mailSubject, $mailBody] = __in((string)setting('lang_default', LANG_BASE), fn() => [__('Forum iletişim'), __('[İletişim] {konu}', ['konu' => $v['subject']]),
            __('Gönderen: {ad} <{eposta}>', ['ad' => $v['name'], 'eposta' => $v['email']]) . "\n\n" . $v['message']]);
        queue_mail($to, $mailFrom, $mailSubject, $mailBody);
    }
    render('contact', ['v' => [], 'errors' => [], 'sent' => true, 'title' => __('Bize ulaşın'), 'noindex' => true]);
});

// ---------------------------------------------------------------- yardım merkezi
route('GET', '/yardim/', function () {
    $pages = all('SELECT slug,title FROM pages WHERE published=1 AND in_help=1 ORDER BY sort,title');
    render('help_index', ['pages' => $pages, 'title' => __('Yardım') . ' — ' . setting('board_title'), 'canonical' => '/yardim/', 'help_slug' => '']);
});
route('GET', '/yardim/(?<slug>[a-z0-9-]+)/', function (string $slug) {
    $p = one('SELECT * FROM pages WHERE slug=? AND published=1', [$slug]) ?: not_found(__('Yardım sayfası bulunamadı.'));
    $pages = all('SELECT slug,title FROM pages WHERE published=1 AND in_help=1 ORDER BY sort,title');
    $body = strtr((string)$p['body'], ['{{board_title}}' => setting('board_title'), '{{contact_email}}' => setting('contact_email') ?: 'info@' . (parse_url(site_url(), PHP_URL_HOST) ?: 'forum'),
        '{{board_url}}' => site_url(), '{{company}}' => setting('company_name') ?: setting('board_title'), '{{updated}}' => fdate((int)$p['updated_at'] ?: time())]);
    render('help_page', ['page' => $p, 'body' => $body, 'pages' => $pages, 'help_slug' => $slug, 'title' => $p['title'] . ' — ' . setting('board_title'), 'canonical' => '/yardim/' . $slug . '/']);
});
route('GET', '/kurallar/', function () { redirect('/yardim/kullanim-kosullari/', 301); });
