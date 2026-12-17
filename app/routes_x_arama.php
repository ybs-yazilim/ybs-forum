<?php
declare(strict_types=1);
/**
 * Gelişmiş arama · «Neler yeni» merkezi · «Şu anki ziyaretçiler» (XenForo karşılıkları).
 *  /ara/                       gelişmiş arama (Her şeyi ara · Konuları ara · Profil mesajlarında ara); paylaşılabilir GET adresleri
 *  /neler-yeni/                özet · /son-mesajlar/ = /yeni-mesajlar/ yeni mesajlar (süzgeçli) · /yeni-mesajlar/okundu/ yerinde «Okundu say»
 *  /yeni-profil-mesajlari/     profil mesajları · /haber-akisi/ haber akışı · /son-etkinlik/ son aktivite («Daha fazla göster» yerinde)
 *  /online/                    şu anki ziyaretçiler (yalnızca giriş yapmış üyeler izlenir; body_top olayıyla tek UPSERT)
 * Çekirdek rota dosyalarındaki (routes_main.php /ara/, routes_feed.php son-mesajlar/son-etkinlik/yeni-profil-mesajlari) eski blokların YERİNİ alır.
 * Motor: app/arama/sorgu.php · merkez veri işlevleri: app/arama/yeni.php · çevrimiçi izleme: app/arama/online.php · görünümler: app/views/search.php, feed.php, activity.php, arama_*.php
 * Davranış/biçim: public/assets/arama.js + arama.css. Test: tools/arama_test.php
 */
foreach (['sorgu', 'yeni', 'online'] as $arf) require_once __DIR__ . '/arama/' . $arf . '.php';

// ================================================================ gelişmiş arama
route('GET', '/ara/', function () {
    require_perm('search'); require_perm('view_forums');             // forumu görme izni olmayan grup arama ile içerik göremez
    $c = ar_criteria($_GET); $modify = get('degistir') === '1';
    if ($c['t'] === 'profile' && !can('view_members')) { $c['errors'][] = __('Profil mesajlarında arama yapma izniniz yok.'); $c['runnable'] = false; }
    $v = ['c' => $c, 'res' => null, 'pg' => null, 'total' => 0, 'capped' => false, 'ms' => 0, 'timeout' => false, 'modify' => $modify];
    $title = __('Ara') . ' — ' . setting('board_title');
    if ($c['runnable'] && !$modify) {
        $u = me(); $base = max(5, (int)setting('search_per_min', '40'));       // yönetim: Performans → «Dakikada en çok arama» (üyeye 1,5 kat, ziyaretçiye yarısı)
        $ok = $u ? rate_limit('ara-u:' . (int)$u['id'], max(10, (int)round($base * 1.5)), 60) : rate_limit('ara:' . ip_key(), max(5, intdiv($base, 2)), 60);
        if (!$ok) too_many(__('Çok fazla arama yaptınız. Lütfen bir dakika bekleyip tekrar deneyin.'));
        try {
            $r = ar_run($c); $total = count($r['rows']); $pg = paginate($total, AR_PER_PAGE, $c['page']);
            $v = ['res' => ar_hydrate(array_slice($r['rows'], $pg['offset'], $pg['per']), $c), 'pg' => $pg, 'total' => $total, 'capped' => $r['capped'], 'ms' => $r['ms']] + $v;
            $title = __('Arama sonuçları: {sorgu}', ['sorgu' => mb_substr($c['q'] !== '' ? $c['q'] : $c['u'], 0, 60)]) . ' — ' . setting('board_title');
        } catch (ArAramaZamanAsimi) { http_response_code(503); header('Retry-After: 30'); $v['timeout'] = true; }
    }
    $v['c'] = $c;
    header('Cache-Control: no-store');
    render('search', $v + ['title' => $title, 'noindex' => true]);
});

// ================================================================ «Neler yeni»: yeni mesajlar
$arThreads = function () {
    $f = ar_thread_filters($_GET); $per = max(5, min(100, (int)setting('threads_per_page', '25')));
    [$rows, $pg] = ar_thread_list($f, $per);
    $note = $f['all'] ? '' : (me() ? __('Aşağıdaki konular son oturumunuzdan bu yana güncellenmiştir.') : __('Aşağıdaki konular son {n} gün içinde güncellenmiştir.', ['n' => UNREAD_DAYS]));
    $empty = $f['all'] ? __('Gösterilecek konu bulunamadı.') : __('Okunmamış yeni mesajınız yok. Tüm son konulara bakmak için «{suzgec}» süzgecini kaldırın.', ['suzgec' => ar_unread_chip_label()]);
    render('feed', ['hub' => true, 'f' => $f, 'heading' => __('Yeni mesajlar'), 'threads' => $rows, 'pg' => $pg, 'base' => '/son-mesajlar/?', 'tabs' => [], 'prefixes' => ar_prefixes(),
        'emptyMsg' => $empty, 'note' => $note, 'title' => __('Yeni mesajlar') . ' — ' . setting('board_title'), 'noindex' => true]);
};
foreach (['/son-mesajlar/', '/yeni-mesajlar/'] as $arPath) route('GET', $arPath, $arThreads);
/** «Okundu say»: tüm forumlar okundu işaretlenir. JSON (ajax.js) istekte liste bölgesi yerinde yenilenir; düz POST'ta flash + yönlendirme. */
route('POST', '/yeni-mesajlar/okundu/', function () {
    x_csrf(); $u = x_login(); $now = time();
    q('UPDATE users SET read_marker=? WHERE id=?', [$now, $u['id']]);
    q('DELETE FROM thread_read WHERE user_id=? AND read_at<?', [$u['id'], $now - 3600]);
    $back = safe_path(post('back'), '/son-mesajlar/'); $data = [];
    if (x_json()) {
        parse_str((string)parse_url($back, PHP_URL_QUERY), $g); $g = is_array($g) ? $g : [];
        $f = ar_thread_filters($g); $f['page'] = 1; $per = max(5, min(100, (int)setting('threads_per_page', '25')));
        [$rows, $pg] = ar_thread_list($f, $per, $now);
        $data['replace'] = [['sel' => '#ar-list', 'html' => ar_view('arama_liste', ['threads' => $rows, 'pg' => $pg, 'prefixes' => ar_prefixes(),
            'emptyMsg' => $f['all'] ? __('Gösterilecek konu bulunamadı.') : __('Okunmamış yeni mesajınız yok. Tüm son konulara bakmak için «{suzgec}» süzgecini kaldırın.', ['suzgec' => ar_unread_chip_label()]),
            'note' => $f['all'] ? '' : __('Aşağıdaki konular son oturumunuzdan bu yana güncellenmiştir.'), 'pageUrl' => fn($p) => ar_thread_url($f, ['sayfa' => $p > 1 ? $p : ''])])]];
    }
    x_ok(__('Tüm forumlar okundu olarak işaretlendi.'), $data, $back);
});

// ================================================================ «Neler yeni»: profil mesajları · özet
route('GET', '/yeni-profil-mesajlari/', function () {
    require_perm('view_members');
    [$rows, $pg] = ar_profile_list(20, (int)get('sayfa', '1'));
    render('arama_pp', ['rows' => $rows, 'pg' => $pg, 'title' => __('Yeni profil mesajları') . ' — ' . setting('board_title'), 'noindex' => true]);
});
route('GET', '/neler-yeni/', function () {
    require_perm('view_forums');
    $f = ar_thread_filters([]); [$threads] = ar_thread_list($f, 8);
    if (!$threads) { $f['all'] = true; [$threads] = ar_thread_list($f, 8); }                 // okunmamış yoksa en son konular (özet sayfası boş kalmasın)
    $pp = can('view_members') ? ar_profile_list(4, 1)[0] : [];
    render('arama_ozet', ['threads' => $threads, 'prefixes' => ar_prefixes(), 'pp' => $pp, 'ev' => ar_events('all', '', 8), 'title' => __('Neler yeni') . ' — ' . setting('board_title'), 'noindex' => true]);
});

// ================================================================ «Neler yeni»: son aktivite · haber akışı
/** Etkinlik akışı sayfası ($mode: all | feed). İmleçli istek + (X-Requested-With: fetch | Accept: json) → JSON parçası {ok, html, next}. */
$arFeed = function (string $mode) {
    return function () use ($mode) {
        require_perm('view_forums');
        $u = me(); $cursor = get('onceki'); if ($cursor !== '' && !ar_cursor_parse($cursor)) $cursor = '';
        $feed = $mode === 'feed'; $base = $feed ? '/haber-akisi/' : '/son-etkinlik/';
        $v = ['tab' => $feed ? 'haber' : 'etkinlik', 'heading' => $feed ? __('Haber akışınız') : __('Son aktivite'), 'base' => $base, 'prompt' => null, 'first' => $cursor === '',
              'ev' => ['items' => [], 'next' => '', 'mode' => $mode], 'emptyMsg' => __('Gösterilecek etkinlik yok.')];
        if ($feed && !$u) $v['prompt'] = __('Haber akışınızı görmek için giriş yapın. Takip ettiğiniz üyelerin etkinlikleri ve izlediğiniz forumlardaki yeni konular burada listelenir.');
        elseif ($feed && array_sum(ar_feed_sources()) === 0) $v['emptyMsg'] = __('Henüz kimseyi takip etmiyorsunuz ve izlediğiniz bir forum yok. Bir üyenin profilinde «Takip et» düğmesine basarak haber akışınızı oluşturun.');
        else { $v['ev'] = ar_events($mode, $cursor, 20); if ($feed) $v['emptyMsg'] = __('Takip ettiğiniz üyelerin ya da izlediğiniz forumların henüz bir etkinliği yok.'); }
        if ($cursor !== '' && x_json()) json_out(['ok' => true, 'html' => ar_events_html($v['ev']['items']), 'next' => $v['ev']['next']]);
        render('activity', $v + ['title' => $v['heading'] . ' — ' . setting('board_title'), 'noindex' => true]);
    };
};
route('GET', '/son-etkinlik/', $arFeed('all'));
route('GET', '/haber-akisi/', $arFeed('feed'));

// ================================================================ şu anki ziyaretçiler
route('GET', '/online/', function () {
    $u = me();
    if (!$u && setting('member_list') !== '1') { flash(__('Bu sayfayı görmek için giriş yapmalısınız.'), 'err'); redirect('/giris/?git=' . urlencode('/online/')); }
    require_perm('view_members');
    if ($u) ar_presence_touch((int)$u['id'], true);                                   // bu sayfadaki satırım güncel görünsün
    $tab = get('t') === 'uyeler' ? 'uyeler' : 'herkes';
    $d = ar_online_data($tab, (int)get('sayfa', '1'));
    if (x_json()) json_out(['ok' => true, 'html' => ar_view('arama_online_liste', ['rows' => $d['rows'], 'staff' => $d['staff']]), 'stats' => ar_view('arama_online_ist', $d)]);
    header('Cache-Control: no-store');
    render('arama_online', $d + ['title' => __('Şu anki ziyaretçiler') . ' — ' . setting('board_title'), 'noindex' => true]);
});
// eski XenForo adresleri: /online (eğik çizgisiz) ve /whats-new/{posts,profile-posts,latest-activity,news-feed}
route('GET', '/online', fn() => redirect('/online/' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), 301));
route('GET', '/whats-new/(?<k>posts|profile-posts|latest-activity|news-feed)/?', function (string $k) {
    redirect(['posts' => '/son-mesajlar/', 'profile-posts' => '/yeni-profil-mesajlari/', 'latest-activity' => '/son-etkinlik/', 'news-feed' => '/haber-akisi/'][$k], 301);
});
add_action('body_top', 'ar_presence_hook');                                            // üye izleme: layout'un body_top olayı (sayfa önbelleğindeki ziyaretçi sayfalarında çalışmaz)
