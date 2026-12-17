<?php
declare(strict_types=1);
/**
 * Üye profili ve Üyeler dizini — XenForo düzeninde; yer değiştirme (sayfa yenileme) olmadan çalışır.
 *
 * PROFİL  /uyeler/ad.ID/ (iç yol /members/ad.ID/): başlık kartı + sekmeler (Profil mesajları · Son aktivite · Gönderiler · Hakkında).
 *         JavaScript yokken sekmeler ?sekme=… ile tam sayfa açılır; uye.js sekme içeriğini &parca=1 (yalnız parça) ile yerinde getirir; &sayfa=N «daha fazla göster».
 *         İşlemler (hepsi form[data-ajax] → JSON, JavaScript yokken düz POST + yönlendirme):
 *           /members/ID/takip/ (takip) · /members/ID/yoksay/ (yok say) · /members/ID/duvar/ (profil mesajı) ·
 *           /members/duvar/ID/yorum/ · /members/duvar/ID/sil/ · /members/duvar/yorum/ID/sil/
 *         Pencereler (X-Overlay parçası): /members/ID/ip/ (İP adresleri) · /members/ID/ortak-ip/ (Paylaşılan IP'ler) — yalnız moderatör.
 *         Sayfa: /members/ID/konular/ («tüm konularını bul»).
 * DİZİN   /uyeler/ (genel bakış) · /uyeler/{en-cok-mesaj,en-yuksek-tepki,dogum-gunu,yonetim-kadrosu,liste}/ · /uyeler/bul/?q= (JSON, otomatik tamamlama).
 *         «member_list» ayarı kapalıyken dizin sayfalarını yalnızca moderatör görür (profiller açık kalır).
 * GİZLİLİK app/lib/privacy.php: priv_view_profile · priv_post_profile · priv_view_identities · priv_start_conversation ve show_online_status ·
 *         show_current_activity · show_birthday · show_birth_year tercihleri (Hesap → Gizlilik formu onları yazar, burası yalnız okur).
 * Biçim: app/views/member.php, uye_*.php, members.php · public/assets/uye.css + uye.js.
 * Pencere / yerinde işlem sözleşmesi routes_x_moderasyon.php + modal.js + ajax.js ile ortaktır.
 */

// Etiketler N_() ile «çevrilecek» işaretlidir (const içinde işlev çağrılamadığı için define()); EKRANA BASARKEN __($etiket) ile çevrilir.
define('UYE_TABS', [   // anahtar => [etiket, adres karması (XenForo ile aynı)]
    'profil-mesajlari' => [N_('Profil mesajları'), 'profile-posts'],
    'aktivite'         => [N_('Son aktivite'), 'latest-activity'],
    'gonderiler'       => [N_('Gönderiler'), 'recent-content'],
    'hakkinda'         => [N_('Hakkında'), 'about'],
]);
define('UYE_DIR', [    // dizin alt sayfaları: adres parçası => [menü etiketi, sayfa başlığı]
    'en-cok-mesaj'    => [N_('En çok mesaj'), N_('En çok mesaj')],
    'en-yuksek-tepki' => [N_('En yüksek tepki puanı'), N_('En yüksek tepki puanı')],
    'dogum-gunu'      => [N_('Bugün doğum günü olanlar'), N_('Bugün doğum günü olanlar')],
    'yonetim-kadrosu' => [N_('Yönetim kadrosu'), N_('Yönetim kadrosu')],
]);
const UYE_COLS = 'id,username,avatar_ver,title,message_count,reaction_score,trophy_points,joined_at,last_seen,is_admin,is_mod,group_id,secondary_groups';

// ================================================================ 1) yardımcılar
/** Dizin adresleri: kök /uyeler/ sabittir, alt sayfalar üye adres önekini (Ayarlar → Adres yapısı) izler. */
function uye_dir_url(string $sub = ''): string { return $sub === '' ? '/uyeler/' : '/' . url_prefixes()['members'] . '/' . $sub . '/'; }
/** Dizin bu ziyaretçiye açık mı? («member_list» kapalıyken yalnızca moderatör.) */
function uye_dir_open(): bool { return setting('member_list') === '1' || is_mod(); }
/** Dizin sayfalarının kapısı: ziyaretçi girişe, giriş yapmış ama yetkisiz üye 403'e gider (gate_view_perms ile aynı kural). */
function uye_dir_gate(): void
{
    if (uye_dir_open()) return;
    if (!me()) { flash(__('Bu içeriği görmek için giriş yapmalısınız.'), 'err'); redirect('/giris/?git=' . urlencode($_SERVER['REQUEST_URI'] ?? '/')); }
    http_response_code(403); render('error', ['code' => 403, 'msg' => __('Üye listesi bu forumda kapalı.'), 'noindex' => true]); exit;
}
/** Gizlilik tercihi açık mı? Kayıt yoksa varsayılan: açık (çevrimiçi durum, doğum günü, doğum yılı gösterilir). */
function uye_on(int $uid, string $key): bool { return user_pref($uid, $key, '1') !== '0'; }
function uye_url(array $r): string { return url_user(['username' => (string)($r['username'] ?? ''), 'id' => (int)($r['id'] ?? 0)]); }
/** Üyeyi yükler (yoksa 404/JSON). $writable: yazma işlemlerinde (takip, yok say, profil mesajı) onay bekleyen / devre dışı hesaplar yalnız moderatöre açıktır. */
function uye_load(string $id, bool $writable = false): array
{
    $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: x_missing(__('Üye bulunamadı.'));
    if ($writable && $u['state'] !== 'valid' && !is_mod()) x_missing(__('Üye bulunamadı.'));
    return $u;
}
function uye_snippet(string $bb, int $len = 170): string { return filter_bad_words(BBCode::plain($bb, $len)); }
function uye_is_online(array $u): bool { return (int)$u['last_seen'] > time() - max(1, (int)setting('online_window', '15')) * 60; }
function uye_age(?string $dob): ?int
{
    if (!$dob || !preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $dob, $m) || (int)$m[1] < 1900) return null;
    try { $a = (new DateTimeImmutable($dob))->diff(new DateTimeImmutable('today'))->y; } catch (Throwable) { return null; }
    return $a >= 0 && $a < 125 ? $a : null;
}
/** Doğum günü metni, ETKİN DİLİN tarih biçimiyle (varsayılan d/m/Y → 31/03/1990); yılsızsa aynı biçimden yıl bileşeni çıkarılır (31/03). Geçersiz tarihte (örn. 00-00) eski ham gösterime döner. */
function uye_birthday_text(int $y, int $mo, int $d, bool $year): string
{
    $raw = sprintf('%02d/%02d', $d, $mo) . ($year ? sprintf('/%04d', $y) : '');
    $f = (string)(lang_meta()['date'] ?? 'd/m/Y');
    if (!checkdate($mo, $d, $year ? $y : 2000)) return $raw;                       // 2000 artık yıldır: yılsız gösterimde 29 Şubat da geçerli
    if (!$year) { $f = trim((string)preg_replace('~[Yyo]~', '', $f), " /.,-"); if ($f === '') return $raw; }
    try { return (new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year ? $y : 2000, $mo, $d), new DateTimeZone('UTC')))->format($f); } catch (Throwable) { return $raw; }
}
/** Doğum günü satırı: ['text' => '31/03/1990' | '31/03' (dilin tarih biçimiyle), 'age' => ?int] ya da gizliyse null. Üyenin kendisi her zaman görür. */
function uye_birthday(array $u, bool $self): ?array
{
    $dob = (string)($u['dob'] ?? ''); $uid = (int)$u['id'];
    if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $dob, $m)) return null;
    if (!$self && !uye_on($uid, 'show_birthday')) return null;
    $year = ($self || uye_on($uid, 'show_birth_year')) && (int)$m[1] >= 1900;
    return ['text' => uye_birthday_text((int)$m[1], (int)$m[2], (int)$m[3], $year), 'age' => $year ? uye_age($dob) : null];
}
/** Küçük dosya önbelleği (yalnız dizin genel bakışı için; en çok $ttl sn eski olabilir). */
function uye_cached(string $key, int $ttl, callable $fn): array
{
    $f = page_cache_dir() . '/uye-' . preg_replace('~[^A-Za-z0-9_-]~', '', $key) . '.json';
    if (is_file($f) && time() - (int)filemtime($f) < $ttl) { $d = json_decode((string)@file_get_contents($f), true); if (is_array($d)) return $d; }
    $d = $fn(); $tmp = $f . '.' . getmypid(); @file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_UNICODE)); @rename($tmp, $f);
    return $d;
}
/** Giriş yapmış izleyicinin yok saydığı üyeler (üye no → true). Onların profil mesajı/yorumları kapalı bir kutuda gelir (Göster ile açılır). */
function uye_ignored(): array
{
    static $set = null; if ($set !== null) return $set;
    $set = []; $me = me();
    if ($me) foreach (all('SELECT ignored_user_id FROM ignores WHERE user_id=?', [$me['id']]) as $r) $set[(int)$r['ignored_user_id']] = true;
    return $set;
}
function uye_follow_form(array $u, bool $on): string
{
    return '<form class="pf-af" method="post" action="/members/' . (int)$u['id'] . '/takip/" data-ajax data-pf-follow>' . csrf_field()
        . '<button type="submit" class="pf-btn' . ($on ? ' on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . ($on ? __e('Takibi bırak') : __e('Takip et')) . '</button></form>';
}
function uye_ignore_form(array $u, bool $on): string
{
    return '<form class="pf-af" method="post" action="/members/' . (int)$u['id'] . '/yoksay/" data-ajax data-pf-ignore'
        . ($on ? '' : ' data-confirm="' . __e('{ad} yok sayılsın mı? Bu üyenin size ilettiği bildirimler artık gelmez.', ['ad' => $u['username']]) . '"') . '>' . csrf_field()
        . '<button type="submit" class="pf-btn' . ($on ? ' on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . ($on ? __e('Yok sayma') : __e('Yok say')) . '</button></form>';
}
/** «Moderatör araçları» menüsü: [[etiket, adres, pencere mi]] — her madde kendi izniyle görünür. */
function uye_mod_menu(array $u): array
{
    $me = me(); if (!$me) return [];
    $uid = (int)$u['id']; $self = (int)$me['id'] === $uid; $o = [];
    if (mod_can('mod_warn') && warn_can_target($u)) $o[] = [__('Uyar'), "/members/$uid/warn/", true];
    if (mod_can('mod_warn') && !$self) $o[] = [(int)$u['warning_points'] > 0 ? __n('Uyarılar ({n} puan)', 'Uyarılar ({n} puan)', (int)$u['warning_points']) : __('Uyarılar'), "/members/$uid/warnings/", false];
    if (is_mod()) {
        $o[] = [__('İP adresleri'), "/members/$uid/ip/", true];
        $o[] = [__("Paylaşılan IP'ler"), "/members/$uid/ortak-ip/", true];
        if (!$u['is_admin'] && !$self && !($u['is_mod'] && !is_admin())) $o[] = [__('Üye yasakla'), "/members/$uid/yasakla/", true];
        $o[] = [__('Düzenle'), "/yonetim/uye/$uid/", false];
        if (is_admin()) $o[] = [__('Üye temizliği'), "/yonetim/temizlik/uye/$uid/", false];
    }
    return $o;
}
/** Renkli grup etiketleri: user_banners() ile aynı, ama aynı metin iki kez (örn. "Moderatör" bayrağı + grup etiketi) çıkmaz; grubun renkli etiketi korunur. [[metin, stil], …] */
function uye_banners(array $u): array
{
    $out = []; $at = [];
    foreach (user_banners($u, x_groups()) as [$t, $st]) { $k = mb_strtolower($t); if (isset($at[$k])) { $out[$at[$k]][1] = $st; continue; } $at[$k] = count($out); $out[] = [$t, $st]; }
    return $out;
}
/** Profil başlık kartının tüm bayrakları (görünüm yalnızca çizer). */
function uye_head_ctx(array $u, ?array $me, bool $canView): array
{
    $uid = (int)$u['id']; $self = $me && (int)$me['id'] === $uid; $staff = is_mod();
    $seeOnline = $self || $staff || uye_on($uid, 'show_online_status');           // «çevrimiçi durumumu göster» kapalıysa yalnız kendisi ve yönetim görür
    $seeAct = $self || $staff || uye_on($uid, 'show_current_activity');
    $online = $seeOnline && uye_is_online($u);
    $bd = $canView ? uye_birthday($u, (bool)$self) : null;
    $c = ['self' => (bool)$self, 'banners' => uye_banners($u), 'rank' => user_title_for($u), 'age' => $bd['age'] ?? null, 'online' => $online, 'now' => $online && $seeAct,
          'seeOnline' => $seeOnline && $canView, 'hiddenSeen' => !uye_on($uid, 'show_online_status'), 'following' => false, 'ignoring' => false, 'canFollow' => false, 'canIgnore' => false, 'canMsg' => false,
          'mod' => uye_mod_menu($u)];
    if ($me && !$self) {
        $c['following'] = (bool)val('SELECT 1 FROM follows WHERE user_id=? AND follow_user_id=?', [$me['id'], $uid]);
        $c['ignoring'] = (bool)val('SELECT 1 FROM ignores WHERE user_id=? AND ignored_user_id=?', [$me['id'], $uid]);
        $c['canFollow'] = can('follow'); $c['canIgnore'] = $c['ignoring'] || !($u['is_admin'] || $u['is_mod']);
        $c['canMsg'] = can('send_pm') && privacy_allows($me, $u, 'priv_start_conversation');
    }
    return $c;
}

// ================================================================ 2) profil sekmeleri (veri + HTML)
/** Profil mesajları: [mesajlar, yorumlar (mesaj no → satırlar), daha var mı]. */
function uye_wall_data(int $profileId, int $page, int $per = 20): array
{
    $rows = all('SELECT pp.*, u.avatar_ver FROM profile_posts pp LEFT JOIN users u ON u.id=pp.user_id WHERE pp.profile_user_id=? ORDER BY pp.created_at DESC, pp.id DESC LIMIT ' . ($per + 1) . ' OFFSET ' . (($page - 1) * $per), [$profileId]);
    $more = count($rows) > $per; $rows = array_slice($rows, 0, $per); $cm = [];
    if ($rows) foreach (all('SELECT c.*, u.avatar_ver FROM profile_post_comments c LEFT JOIN users u ON u.id=c.user_id WHERE c.profile_post_id IN (' . x_in(array_column($rows, 'id')) . ') ORDER BY c.id') as $c) $cm[(int)$c['profile_post_id']][] = $c;
    return [$rows, $cm, $more];
}
/** Profil mesajı listesi bölgesi (sayfada da, yazma/silme sonrası yerinde yenilemede de AYNI görünüm). */
function uye_wall_html(array $u, int $page = 1, bool $itemsOnly = false): string
{
    [$posts, $cm, $more] = uye_wall_data((int)$u['id'], $page);
    return x_view('uye_wall_list', ['u' => $u, 'me' => me(), 'posts' => $posts, 'cm' => $cm, 'more' => $more, 'page' => $page, 'items' => $itemsOnly]);
}
/** Tek profil mesajı (yorumlarıyla) — yorum yazılınca/silinince kutu bütünüyle yenilenir. */
function uye_pp_html(int $ppid, array $owner): string
{
    $pp = one('SELECT pp.*, u.avatar_ver FROM profile_posts pp LEFT JOIN users u ON u.id=pp.user_id WHERE pp.id=?', [$ppid]); if (!$pp) return '';
    $cm = all('SELECT c.*, u.avatar_ver FROM profile_post_comments c LEFT JOIN users u ON u.id=c.user_id WHERE c.profile_post_id=? ORDER BY c.id', [$ppid]);
    return x_view('uye_pp', ['pp' => $pp, 'comments' => $cm, 'u' => $owner, 'me' => me()]);
}
/** «Son aktivite»: üyenin konuları, cevapları, profil mesajları ve yorumları (yeniden eskiye). Döner [öğeler, daha var mı]. */
function uye_activity(array $u, ?array $viewer, int $page, int $per = 15): array
{
    $uid = (int)$u['id']; $need = $page * $per + 1; $ev = [];
    foreach (all("SELECT p.id, p.created_at, p.message, t.first_post_id, t.title FROM posts p JOIN threads t ON t.id=p.thread_id
        WHERE p.user_id=? AND p.state='visible' AND t.state='visible' ORDER BY p.created_at DESC, p.id DESC LIMIT $need", [$uid]) as $r)
        $ev[] = ['k' => (int)$r['first_post_id'] === (int)$r['id'] ? 'thread' : 'reply', 'at' => (int)$r['created_at'], 'id' => (int)$r['id'], 'title' => (string)$r['title'], 'href' => url_post((int)$r['id']), 'snip' => uye_snippet((string)$r['message'])];
    foreach (all("SELECT pp.id, pp.created_at, pp.message, pp.profile_user_id, tu.username target FROM profile_posts pp LEFT JOIN users tu ON tu.id=pp.profile_user_id
        WHERE pp.user_id=? ORDER BY pp.created_at DESC, pp.id DESC LIMIT $need", [$uid]) as $r)
        $ev[] = ['k' => 'wall', 'at' => (int)$r['created_at'], 'id' => (int)$r['id'], 'tid' => (int)$r['profile_user_id'], 'target' => (string)$r['target'], 'snip' => uye_snippet((string)$r['message'])];
    foreach (all("SELECT c.id, c.created_at, c.message, pp.profile_user_id, tu.username target FROM profile_post_comments c JOIN profile_posts pp ON pp.id=c.profile_post_id LEFT JOIN users tu ON tu.id=pp.profile_user_id
        WHERE c.user_id=? ORDER BY c.created_at DESC, c.id DESC LIMIT $need", [$uid]) as $r)
        $ev[] = ['k' => 'comment', 'at' => (int)$r['created_at'], 'id' => (int)$r['id'], 'tid' => (int)$r['profile_user_id'], 'target' => (string)$r['target'], 'snip' => uye_snippet((string)$r['message'])];
    usort($ev, fn($a, $b) => [$b['at'], $b['id']] <=> [$a['at'], $a['id']]);
    $off = ($page - 1) * $per; $more = count($ev) > $off + $per; $out = [];
    foreach (array_slice($ev, $off, $per) as $e) {                           // başkasının profiline yazılanlar: o profil bu izleyiciye açıksa
        if (in_array($e['k'], ['wall', 'comment'], true) && $e['tid'] !== $uid) {
            $t = one('SELECT id,is_admin,is_mod FROM users WHERE id=?', [$e['tid']]);
            if (!$t || !privacy_allows($viewer, $t, 'priv_view_profile')) continue;
        }
        $out[] = $e;
    }
    return [$out, $more];
}
/** «Gönderiler»: üyenin görünür mesajları (forum adıyla). Döner [satırlar, daha var mı]. */
function uye_posts(array $u, int $page, int $per = 20): array
{
    $rows = all("SELECT p.id, p.created_at, p.message, p.position, t.id tid, t.title, t.reply_count, t.first_post_id, n.id nid, n.type ntype, n.slug nslug, n.node_name nname, n.title ntitle
        FROM posts p JOIN threads t ON t.id=p.thread_id JOIN nodes n ON n.id=t.node_id
        WHERE p.user_id=? AND p.state='visible' AND t.state='visible' ORDER BY p.created_at DESC, p.id DESC LIMIT " . ($per + 1) . ' OFFSET ' . (($page - 1) * $per), [(int)$u['id']]);
    return [array_slice($rows, 0, $per), count($rows) > $per];
}
/** «Hakkında» verisi: doğum günü, alanlar (kişisel / iletişim), ödüller… */
function uye_about_ctx(array $u, ?array $me): array
{
    $uid = (int)$u['id']; $self = $me && (int)$me['id'] === $uid;
    $idKeys = ['facebook', 'twitter', 'gtalk', 'skype', 'yahoo', 'instagram', 'linkedin', 'telegram', 'whatsapp', 'discord', 'youtube', 'tiktok'];    // «kimlik» (iletişim) alanları: priv_view_identities ile korunur
    $keyOf = []; foreach (user_fields() as $f) $keyOf[(string)$f['title']] = (string)$f['field_key'];
    $fields = []; $idents = [];
    foreach (profile_field_rows($uid, $me) as [$t, $h]) { if (in_array($keyOf[$t] ?? '', $idKeys, true)) $idents[] = [$t, $h]; else $fields[] = [$t, $h]; }
    $canId = privacy_allows($me, $u, 'priv_view_identities');
    $canMsg = $me && !$self && can('send_pm') && privacy_allows($me, $u, 'priv_start_conversation');
    $g = x_groups(); $gt = []; foreach (array_unique(array_merge([(int)$u['group_id']], array_filter(array_map('intval', explode(',', (string)$u['secondary_groups']))))) as $gid) if (isset($g[$gid]) && $gid !== 1) $gt[] = (string)$g[$gid]['title'];
    $site = trim((string)$u['website']);
    return ['bd' => uye_birthday($u, (bool)$self), 'fields' => $fields, 'idents' => $canId ? $idents : [], 'identHidden' => !$canId && $idents, 'canMsg' => $canMsg,
        'location' => trim((string)$u['location']), 'site' => preg_match('~^https?://[^\s<>"\']+$~i', $site) ? $site : '', 'about' => trim((string)$u['about']),
        'sig' => can('use_signature', $u) && trim((string)$u['signature']) !== '' ? (string)$u['signature'] : '', 'groups' => $gt,
        'trophies' => all('SELECT t.title, t.description, t.points, ut.awarded_at FROM user_trophies ut JOIN trophies t ON t.id=ut.trophy_id WHERE ut.user_id=? ORDER BY t.points DESC, ut.awarded_at DESC, t.id DESC', [$uid])];
}
/** Bir sekmenin içeriği (HTML). $frag: yalnız parça isteği; $page>1 ile «daha fazla göster» → yalnız yeni öğeler. */
function uye_pane_html(string $tab, array $u, ?array $me, int $page, bool $frag): string
{
    $v = ['tab' => $tab, 'u' => $u, 'me' => $me, 'page' => $page, 'items' => $frag && $page > 1];
    if ($tab === 'aktivite') [$v['events'], $v['more']] = uye_activity($u, $me, $page);
    elseif ($tab === 'gonderiler') [$v['posts'], $v['more']] = uye_posts($u, $page);
    elseif ($tab === 'hakkinda') $v += uye_about_ctx($u, $me);
    else {
        [$v['posts'], $v['cm'], $v['more']] = uye_wall_data((int)$u['id'], $page);
        $self = $me && (int)$me['id'] === (int)$u['id'];
        $v['compose'] = !$me ? 'guest' : (!can('profile_post') ? 'none' : (privacy_allows($me, $u, 'priv_post_profile') || $self ? 'yes' : 'private'));
    }
    return x_view('uye_pane', $v);
}

// ================================================================ 3) profil sayfası
route('GET', '/members/(?<slug>[^/]*?)\.?(?<id>\d+)/', function (string $slug, string $id) {
    $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: not_found(__('Üye bulunamadı.'));
    $canon = url_user($u);
    if (rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) !== $canon) { $qs = (string)($_SERVER['QUERY_STRING'] ?? ''); redirect($canon . ($qs !== '' ? '?' . $qs : ''), 301); }
    $me = me(); $tab = get('sekme'); if (!isset(UYE_TABS[$tab])) $tab = 'profil-mesajlari';
    $page = max(1, min(60, (int)get('sayfa', '1'))); $canView = privacy_allows($me, $u, 'priv_view_profile');
    if (get('parca') === '1') {                                                       // uye.js: yalnız sekme içeriği (yerleşimsiz)
        header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
        if (!$canView) { http_response_code(403); echo '<div class="pf-note">' . __e('Bu üyenin profili yalnızca belirli kişilere açık.') . '</div>'; return; }
        echo uye_pane_html($tab, $u, $me, $page, true); return;
    }
    $head = uye_head_ctx($u, $me, $canView);
    $index = $canView && $tab === 'profil-mesajlari' && $page === 1 && $u['state'] === 'valid' && setting('seo_noindex_members') !== '1';
    $ld = '';
    if ($index) {
        $person = ['@type' => 'Person', 'name' => (string)$u['username'], 'url' => seo_abs($canon)];
        if ((int)$u['avatar_ver'] > 0) $person['image'] = seo_abs(avatar_url((int)$u['id'], (int)$u['avatar_ver'], 'l'));
        $ld = seo_ld([seo_breadcrumb([[__('Ana sayfa'), '/'], [(string)$u['username'], $canon]]), ['@type' => 'ProfilePage', 'dateCreated' => date('c', (int)$u['joined_at']), 'mainEntity' => $person]]);
    }
    render('member', ['u' => $u, 'me' => $me, 'head' => $head, 'tab' => $tab, 'canView' => $canView, 'canon' => $canon, 'pane' => $canView ? uye_pane_html($tab, $u, $me, $page, false) : '',
        'title' => $u['username'] . ' — ' . setting('board_title'), 'canonical' => $canon, 'noindex' => !$index, 'extra_head' => $ld,
        'desc' => $canView ? __('{ad} adlı üyenin profili: {mesaj} mesaj, {tepki} tepki puanı.', ['ad' => $u['username'], 'mesaj' => num((int)$u['message_count']), 'tepki' => num((int)$u['reaction_score'])]) : __('{ad} adlı üyenin profili.', ['ad' => $u['username']])]);
});
/** «tüm konularını bul»: üyenin açtığı konular (ortak konu satırlarıyla). */
route('GET', '/members/(?:[^/]*?\.)?(?<id>\d+)/konular/', function (string $id) {
    $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: not_found(__('Üye bulunamadı.'));
    $canon = url_user($u) . 'konular/';
    if (rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) !== $canon) { $qs = (string)($_SERVER['QUERY_STRING'] ?? ''); redirect($canon . ($qs !== '' ? '?' . $qs : ''), 301); }
    $where = ' AND t.user_id=' . (int)$u['id'];
    $pg = paginate(feed_count($where, []), 25, (int)get('sayfa', '1'));
    render('uye_konular', ['u' => $u, 'pg' => $pg, 'base' => $canon, 'threads' => feed_threads($where, [], $pg['per'], $pg['offset'], 't.created_at DESC'), 'prefixes' => array_column(all('SELECT * FROM prefixes'), null, 'id'),
        'title' => __('{ad} adlı üyenin konuları', ['ad' => $u['username']]) . ' — ' . setting('board_title'), 'noindex' => true]);
});

// ================================================================ 4) takip · yok say
route('POST', '/members/(?:[^/]*?\.)?(?<id>\d+)/takip/', function (string $id) {
    x_csrf(); $me = x_login(); if (!can('follow')) x_deny(__('Üyeleri takip etme izniniz yok.'));
    $f = uye_load($id, true); $back = url_user($f);
    if ((int)$f['id'] === (int)$me['id']) x_fail(__('Kendinizi takip edemezsiniz.'), 422, $back);
    $on = (bool)val('SELECT 1 FROM follows WHERE user_id=? AND follow_user_id=?', [$me['id'], $f['id']]);
    if ($on) { q('DELETE FROM follows WHERE user_id=? AND follow_user_id=?', [$me['id'], $f['id']]); $msg = __('{ad} artık takip edilmiyor.', ['ad' => $f['username']]); }
    else { q('INSERT IGNORE INTO follows (user_id,follow_user_id,created_at) VALUES (?,?,?)', [$me['id'], $f['id'], time()]); alert((int)$f['id'], 'follow', $me, 'user', (int)$me['id']); $msg = __('{ad} takip ediliyor.', ['ad' => $f['username']]); }
    page_cache_bump();
    x_ok($msg, x_lazy(fn() => ['replace' => [['sel' => '[data-pf-follow]', 'html' => uye_follow_form($f, !$on)]]]), $back);
});
route('POST', '/members/(?:[^/]*?\.)?(?<id>\d+)/yoksay/', function (string $id) {
    x_csrf(); $me = x_login(); $f = uye_load($id, true); $back = url_user($f);
    if ((int)$f['id'] === (int)$me['id']) x_fail(__('Kendinizi yok sayamazsınız.'), 422, $back);
    $on = (bool)val('SELECT 1 FROM ignores WHERE user_id=? AND ignored_user_id=?', [$me['id'], $f['id']]);
    if ($on) { q('DELETE FROM ignores WHERE user_id=? AND ignored_user_id=?', [$me['id'], $f['id']]); $msg = __('{ad} artık yok sayılmıyor.', ['ad' => $f['username']]); }
    else {
        if ($f['is_admin'] || $f['is_mod']) x_fail(__('Yönetici ve moderatörler yok sayılamaz.'), 422, $back);
        q('INSERT IGNORE INTO ignores (user_id,ignored_user_id) VALUES (?,?)', [$me['id'], $f['id']]);
        q('DELETE FROM follows WHERE user_id=? AND follow_user_id=?', [$me['id'], $f['id']]);          // yok sayılan üye takip edilemez
        $msg = __('{ad} yok sayılıyor.', ['ad' => $f['username']]);
    }
    page_cache_bump();
    x_ok($msg, x_lazy(fn() => ['replace' => [['sel' => '[data-pf-ignore]', 'html' => uye_ignore_form($f, !$on)], ['sel' => '[data-pf-follow]', 'html' => uye_follow_form($f, false)]]]), $back);
});

// ================================================================ 5) profil mesajları ve yorumları
route('POST', '/members/(?:[^/]*?\.)?(?<id>\d+)/duvar/', function (string $id) {
    x_csrf(); $me = x_login(); if (!can('profile_post')) x_deny(__('Profil mesajı yazma izniniz yok.'));
    $f = uye_load($id, true); $back = url_user($f);
    if (!privacy_allows($me, $f, 'priv_view_profile') || !privacy_allows($me, $f, 'priv_post_profile')) x_deny(__('Bu üyenin profiline mesaj yazamazsınız.'));      // göremediği profile yazan, yanıtla duvarı okuyamasın
    if (!rate_limit('duvar:' . $me['id'], 20, 3600)) x_fail(__('Çok fazla profil mesajı gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.'), 429, $back);
    $m = mb_substr(post('message'), 0, 2000);
    if ($m === '') x_fail(__('Mesaj boş olamaz.'), 422, $back);
    if ($pr = message_problem($m, 1)) x_fail($pr, 422, $back);
    $pid = insert('profile_posts', ['profile_user_id' => $f['id'], 'user_id' => $me['id'], 'username' => $me['username'], 'created_at' => time(), 'message' => $m]);
    alert((int)$f['id'], 'profile_post', $me, 'user', (int)$f['id']);
    page_cache_bump();
    x_ok(__('Profil mesajınız yayınlandı.'), x_lazy(fn() => ['regions' => ['pf-posts' => uye_wall_html($f)], 'ppid' => $pid]), $back . '#pp-' . $pid);
});
/** Profil mesajını silebilenler: yazarı, profil sahibi, moderatör. */
function uye_can_delete(array $me, int $authorId, int $ownerId): bool { return is_mod() || (int)$me['id'] === $authorId || (int)$me['id'] === $ownerId; }
route('POST', '/members/duvar/(?<id>\d+)/sil/', function (string $id) {
    x_csrf(); $me = x_login(); $pp = one('SELECT * FROM profile_posts WHERE id=?', [(int)$id]) ?: x_missing(__('Profil mesajı bulunamadı.'));
    $owner = one('SELECT * FROM users WHERE id=?', [$pp['profile_user_id']]); $back = $owner ? url_user($owner) : '/';
    if (!uye_can_delete($me, (int)$pp['user_id'], (int)$pp['profile_user_id'])) x_deny();
    q('DELETE FROM profile_post_comments WHERE profile_post_id=?', [$pp['id']]); q('DELETE FROM profile_posts WHERE id=?', [$pp['id']]);
    if ((int)$pp['user_id'] !== (int)$me['id']) mod_log('profile_post_delete', 'user', (int)$pp['profile_user_id'], mb_substr($pp['username'] . ': ' . BBCode::plain((string)$pp['message'], 80), 0, 200));
    page_cache_bump();
    $left = (int)val('SELECT COUNT(*) FROM profile_posts WHERE profile_user_id=?', [$pp['profile_user_id']]);
    x_ok(__('Profil mesajı silindi.'), x_lazy(fn() => ['remove' => ['#pp-' . (int)$pp['id']]] + (!$left && $owner ? ['regions' => ['pf-posts' => uye_wall_html($owner)]] : [])), $back);
});
route('POST', '/members/duvar/(?<id>\d+)/yorum/', function (string $id) {
    x_csrf(); $me = x_login(); if (!can('profile_post')) x_deny(__('Yorum yazma izniniz yok.'));
    $pp = one('SELECT * FROM profile_posts WHERE id=?', [(int)$id]) ?: x_missing(__('Profil mesajı bulunamadı.'));
    $owner = uye_load((string)$pp['profile_user_id'], true); $back = url_user($owner) . '#pp-' . (int)$pp['id'];
    if (!privacy_allows($me, $owner, 'priv_view_profile') || !privacy_allows($me, $owner, 'priv_post_profile')) x_deny(__('Bu üyenin profiline yorum yazamazsınız.'));
    if ((int)val('SELECT COUNT(*) FROM profile_post_comments WHERE profile_post_id=?', [$pp['id']]) >= 300) x_fail(__('Bu mesaja daha fazla yorum eklenemez.'), 422, $back);       // sayfa şişmesin
    if (!rate_limit('duvaryorum:' . $me['id'], 40, 3600)) x_fail(__('Çok fazla yorum gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.'), 429, $back);
    $m = mb_substr(post('message'), 0, 1000);
    if ($m === '') x_fail(__('Yorum boş olamaz.'), 422, $back);
    if ($pr = message_problem($m, 1)) x_fail($pr, 422, $back);
    insert('profile_post_comments', ['profile_post_id' => $pp['id'], 'user_id' => $me['id'], 'username' => $me['username'], 'created_at' => time(), 'message' => $m]);
    alert((int)$owner['id'], 'profile_post', $me, 'user', (int)$owner['id']);          // alert_text() «yorum» türünü bilmez; profil sahibine «profilinize mesaj yazdı» bildirimi gider
    page_cache_bump();
    x_ok(__('Yorumunuz eklendi.'), x_lazy(fn() => ['replace' => [['sel' => '#pp-' . (int)$pp['id'], 'html' => uye_pp_html((int)$pp['id'], $owner)]], 'ppid' => (int)$pp['id']]), $back);
});
route('POST', '/members/duvar/yorum/(?<id>\d+)/sil/', function (string $id) {
    x_csrf(); $me = x_login(); $c = one('SELECT * FROM profile_post_comments WHERE id=?', [(int)$id]) ?: x_missing(__('Yorum bulunamadı.'));
    $pp = one('SELECT * FROM profile_posts WHERE id=?', [$c['profile_post_id']]) ?: x_missing(__('Profil mesajı bulunamadı.')); $owner = one('SELECT * FROM users WHERE id=?', [$pp['profile_user_id']]) ?: x_missing(__('Üye bulunamadı.'));
    if (!uye_can_delete($me, (int)$c['user_id'], (int)$pp['profile_user_id'])) x_deny();
    q('DELETE FROM profile_post_comments WHERE id=?', [$c['id']]);
    if ((int)$c['user_id'] !== (int)$me['id']) mod_log('profile_comment_delete', 'user', (int)$pp['profile_user_id'], mb_substr($c['username'] . ': ' . BBCode::plain((string)$c['message'], 80), 0, 200));
    page_cache_bump();
    x_ok(__('Yorum silindi.'), x_lazy(fn() => ['replace' => [['sel' => '#pp-' . (int)$pp['id'], 'html' => uye_pp_html((int)$pp['id'], $owner)]], 'ppid' => (int)$pp['id']]), url_user($owner) . '#pp-' . (int)$pp['id']);
});

// ================================================================ 6) moderatör pencereleri: İP adresleri · Paylaşılan IP'ler
function uye_ip_gate(string $id): array
{
    x_dlg_user(); if (!is_mod()) x_dlg_deny();
    return one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: x_dlg_missing();
}
route('GET', '/members/(?:[^/]*?\.)?(?<id>\d+)/ip/', function (string $id) {
    $u = uye_ip_gate($id); $hide = setting('hide_ip_posts') === '1'; $rows = []; $others = [];
    if (!$hide) {
        $rows = all("SELECT ip, COUNT(*) c, MIN(created_at) first_at, MAX(created_at) last_at FROM posts WHERE user_id=? AND ip<>'' GROUP BY ip ORDER BY last_at DESC LIMIT 40", [(int)$u['id']]);
        $rows = array_values(array_filter($rows, fn($r) => filter_var($r['ip'], FILTER_VALIDATE_IP)));
        if ($rows) foreach (all('SELECT ip, user_id, MAX(username) username, COUNT(*) c FROM posts WHERE ip IN (' . implode(',', array_fill(0, count($rows), '?')) . ') AND user_id<>? AND user_id>0 GROUP BY ip, user_id ORDER BY c DESC',
            array_merge(array_column($rows, 'ip'), [(int)$u['id']])) as $o) $others[$o['ip']][] = $o;
    }
    x_dialog('uye_ip', ['u' => $u, 'hide' => $hide, 'rows' => $rows, 'others' => $others, 'back' => url_user($u)], __('İP adresleri'));
});
route('GET', '/members/(?:[^/]*?\.)?(?<id>\d+)/ortak-ip/', function (string $id) {
    $u = uye_ip_gate($id); $hide = setting('hide_ip_posts') === '1'; $rows = [];
    if (!$hide) $rows = all("SELECT o.user_id, MAX(o.username) username, COUNT(*) c, MAX(o.created_at) last_at, GROUP_CONCAT(DISTINCT o.ip ORDER BY o.ip SEPARATOR ',') ips
        FROM posts o WHERE o.user_id<>? AND o.user_id>0 AND o.ip IN (SELECT DISTINCT ip FROM posts WHERE user_id=? AND ip<>'') GROUP BY o.user_id ORDER BY c DESC, last_at DESC LIMIT 50", [(int)$u['id'], (int)$u['id']]);
    x_dialog('uye_ortak_ip', ['u' => $u, 'hide' => $hide, 'rows' => $rows, 'back' => url_user($u)], __("Paylaşılan IP'ler"));
});

// ================================================================ 7) Üyeler dizini
/** Genel bakış blokları (en çok mesaj, en yüksek tepki, bugün doğanlar, yönetim kadrosu, en yeniler) — en çok 2 dk eski olabilir. */
function uye_top(string $col, int $n): array
{
    $col = $col === 'reaction_score' ? 'reaction_score' : 'message_count';
    return uye_cached("top-$col-$n", 120, fn() => all("SELECT id,username,avatar_ver,$col AS n FROM users WHERE state='valid' AND is_banned=0 AND $col>0 ORDER BY $col DESC, id LIMIT $n"));
}
/** Bugün doğum günü olanlar için koşul + parametreler (doğum günü gizleyenler hariç; 28 Şubat'ta artık olmayan yılda 29 Şubat'ta doğanlar da). */
function uye_bday_where(): array
{
    $m = (int)date('n'); $d = (int)date('j'); $leap = $m === 2 && $d === 28 && !checkdate(2, 29, (int)date('Y'));
    return ["u.state='valid' AND u.is_banned=0 AND u.dob IS NOT NULL AND MONTH(u.dob)=? AND (DAY(u.dob)=?" . ($leap ? ' OR DAY(u.dob)=29' : '') . ") AND NOT EXISTS (SELECT 1 FROM user_prefs p WHERE p.user_id=u.id AND p.k='show_birthday' AND p.v='0')", [$m, $d]];
}
function uye_bday_cols(): string { return "u.id,u.username,u.avatar_ver,u.title,u.message_count,u.reaction_score,u.trophy_points,u.dob,u.is_admin,u.is_mod,u.group_id,u.secondary_groups,COALESCE((SELECT p.v FROM user_prefs p WHERE p.user_id=u.id AND p.k='show_birth_year'),'1') AS sy"; }
function uye_bday_rows(int $limit, int $offset = 0): array
{
    [$w, $p] = uye_bday_where();
    $rows = all('SELECT ' . uye_bday_cols() . " FROM users u WHERE $w ORDER BY u.username_lc LIMIT $limit OFFSET $offset", $p);
    foreach ($rows as &$r) $r['n'] = $r['sy'] !== '0' ? uye_age((string)$r['dob']) : null; unset($r);
    return $rows;
}
function uye_staff_rows(int $limit = 200): array
{
    return all("SELECT " . UYE_COLS . " FROM users WHERE state='valid' AND is_banned=0 AND (is_admin=1 OR is_mod=1) ORDER BY is_admin DESC, username_lc LIMIT $limit");
}
function uye_newest(int $n = 12): array { return uye_cached("newest-$n", 120, fn() => all("SELECT id,username,avatar_ver FROM users WHERE state='valid' ORDER BY id DESC LIMIT $n")); }
function uye_canon_dir(string $sub): void
{
    if (rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) !== uye_dir_url($sub)) { $qs = (string)($_SERVER['QUERY_STRING'] ?? ''); redirect(uye_dir_url($sub) . ($qs !== '' ? '?' . $qs : ''), 301); }
}

route('GET', '/uyeler/', function () {
    uye_dir_gate();
    if (get('q') !== '' || get('sayfa') !== '') {                       // eski düz liste adresleri (/uyeler/?q=…&sayfa=N) → Kayıtlı üyeler (eskiden mesaj sayısına göre sıralıydı)
        redirect(uye_dir_url('liste') . '?' . http_build_query(array_filter(['q' => get('q'), 'sirala' => 'mesaj', 'sayfa' => get('sayfa')], fn($v) => $v !== '')), 301);
    }
    $top = ['msg' => uye_top('message_count', 5), 'react' => uye_top('reaction_score', 5), 'bday' => uye_cached('bday5-' . date('Ymd'), 300, fn() => uye_bday_rows(5)),
            'staff' => uye_cached('staff5', 300, fn() => array_map(fn($r) => ['id' => $r['id'], 'username' => $r['username'], 'avatar_ver' => $r['avatar_ver'], 'n' => null], array_slice(uye_staff_rows(5), 0, 5)))];
    render('members', ['cur' => '', 'top' => $top, 'newest' => uye_newest(), 'title' => __('Üyeler') . ' — ' . setting('board_title'), 'canonical' => '/uyeler/',
        'desc' => __('Dikkate değer üyeler: en çok mesaj yazanlar, en yüksek tepki puanına sahip üyeler, bugün doğum günü olanlar ve yönetim kadrosu.')]);
});
foreach (UYE_DIR as $sub => [$label, $heading]) {
    route('GET', '/members/' . $sub . '/', function () use ($sub, $label, $heading) {
        uye_dir_gate(); uye_canon_dir($sub);
        $page = max(1, (int)get('sayfa', '1')); $per = 30; $groups = [];
        if ($sub === 'dogum-gunu') {
            [$w, $p] = uye_bday_where(); $pg = paginate((int)val("SELECT COUNT(*) FROM users u WHERE $w", $p), $per, $page); $rows = uye_bday_rows($per, $pg['offset']);
        } elseif ($sub === 'yonetim-kadrosu') {
            $all = uye_staff_rows(); $pg = paginate(count($all), $per, $page); $rows = array_slice($all, $pg['offset'], $per);
            foreach ($rows as $r) $groups[$r['is_admin'] ? __('Yöneticiler') : __('Moderatörler')][] = $r;
        } else {
            $col = $sub === 'en-yuksek-tepki' ? 'reaction_score' : 'message_count'; $w = "state='valid' AND is_banned=0 AND $col>0";
            $pg = paginate((int)val("SELECT COUNT(*) FROM users WHERE $w"), $per, $page);
            $rows = all('SELECT ' . UYE_COLS . ", $col AS n FROM users WHERE $w ORDER BY $col DESC, id LIMIT {$pg['per']} OFFSET {$pg['offset']}");
        }
        render('uye_dir', ['cur' => $sub, 'label' => __($label), 'heading' => __($heading), 'rows' => $rows, 'groups' => $groups, 'pg' => $pg, 'newest' => uye_newest(), 'start' => $pg['offset'],
            'unit' => ['en-cok-mesaj' => __('mesaj'), 'en-yuksek-tepki' => __('tepki puanı'), 'dogum-gunu' => __('yaş')][$sub] ?? '',
            'title' => __($heading) . ' — ' . __('Üyeler') . ' — ' . setting('board_title'), 'canonical' => uye_dir_url($sub) . ($pg['page'] > 1 ? '?sayfa=' . $pg['page'] : ''), 'noindex' => $pg['page'] > 1]);
    });
}
/** Kayıtlı üyeler: ad ara + sırala (ad / katılım / mesaj), sayfalı. */
route('GET', '/members/liste/', function () {
    uye_dir_gate(); uye_canon_dir('liste');
    $qs = get('q'); $sort = in_array(get('sirala'), ['ad', 'katilim', 'mesaj'], true) ? get('sirala') : 'ad'; $w = "state='valid'"; $p = [];
    if ($qs !== '') { $w .= ' AND username_lc LIKE ?'; $p[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_strtolower($qs)) . '%'; }
    $order = ['ad' => 'username_lc', 'katilim' => 'joined_at DESC, id DESC', 'mesaj' => 'message_count DESC, id'][$sort];
    $pg = paginate((int)val("SELECT COUNT(*) FROM users WHERE $w", $p), 30, (int)get('sayfa', '1'));
    $rows = all('SELECT ' . UYE_COLS . " FROM users WHERE $w ORDER BY $order LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
    render('uye_liste', ['cur' => 'liste', 'rows' => $rows, 'pg' => $pg, 'q' => $qs, 'sort' => $sort, 'newest' => uye_newest(), 'title' => __('Kayıtlı üyeler') . ' — ' . setting('board_title'),
        'canonical' => '/uyeler/liste/', 'noindex' => $qs !== '' || $pg['page'] > 1 || get('sirala') !== '']);
});
/** Üye bul (otomatik tamamlama): ad önekiyle en çok 10 üye. Üyeler her zaman kullanabilir; ziyaretçi yalnız dizin herkese açıksa. */
route('GET', '/members/bul/', function () {
    $me = me();
    if (!$me && setting('member_list') !== '1') json_out(['ok' => false, 'error' => __('Bu işlem için giriş yapmalısınız.'), 'login' => true], 401);
    if (!rate_limit('uyebul:' . ($me ? 'u' . $me['id'] : ip_key()), $me ? 120 : 40, 60)) json_out(['ok' => false, 'error' => __('Çok fazla istek gönderdiniz. Lütfen biraz bekleyin.')], 429);
    $q = ltrim(mb_strtolower(trim(get('q'))), '@');
    if (mb_strlen($q) < 2) json_out(['ok' => true, 'results' => []]);
    $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($q, 0, 60)) . '%';
    $out = [];
    foreach (all("SELECT id,username,avatar_ver,title,message_count,trophy_points FROM users WHERE username_lc LIKE ? AND state='valid' AND is_banned=0 ORDER BY (username_lc=?) DESC, username_lc LIMIT 10", [$like, $q]) as $r)
        $out[] = ['id' => (int)$r['id'], 'username' => (string)$r['username'], 'title' => user_title_for($r), 'avatar_url' => avatar_url((int)$r['id'], (int)$r['avatar_ver'], 's'), 'url' => uye_url($r)];
    json_out(['ok' => true, 'results' => $out]);
});
