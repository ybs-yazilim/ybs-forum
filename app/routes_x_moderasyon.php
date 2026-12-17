<?php
declare(strict_types=1);
/**
 * Moderasyon araçları — XenForo tarzı pencereler ve YERİNDE (sayfayı yenilemeden) çalışan işlemler.
 *
 *  - Silme pencereleri (mesaj / konu / toplu): «Sadece görünürlükten kaldır» (kim/ne zaman/neden saklanır) ya da «Kalıcı olarak sil»
 *    (satırlar + ekler/dosyalar + tepkiler + yer imleri + geçmiş + şikâyetler + anket); yazara bildirim (site içi + e-posta).
 *  - Silinmiş mesaj yer tutucusu (yalnız moderatör), geri yükleme, düzenleme geçmişi + sürüme dönme, IP bilgisi, toplu (inline) moderasyon,
 *    konu araçları (başlığı düzenle, taşı, yasakla, moderatör eylemleri), şikâyet penceresi, çoklu alıntı.
 *
 * SÖZLEŞME (AJAX): `X-Requested-With: fetch` ya da `Accept: application/json` taşıyan POST'lar JSON alır; düz form gönderimi eskisi gibi
 * flash + yönlendirme yapar (JavaScript kapalıyken de çalışır). Pencere parçaları (GET) `X-Overlay: 1` ile yalnızca HTML parçası döner, başlıksız tam sayfa.
 * Başarılı JSON: {ok:true, msg, replace:[{sel,html}], remove:[sel], regions:{ad:html}, pos:{id:no}, redirect?}; hata: {ok:false, error}.
 *
 * İZİNLER: tam moderasyon is_mod(); sabitle/onayla grup izniyle (mod_stick/mod_approve) — routes_post.php. Kalıcı silme, geri yükleme, geçmiş, IP, toplu işlem,
 * taşıma, yasaklama, günlük: yalnız is_mod(). Yazar kendi mesajını (delete_own) yalnız YUMUŞAK siler; onay bekleyen mesajı mod_approve grubu da yumuşak siler.
 */

// ================================================================ 1) AJAX / pencere yardımcıları
function x_json(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch' || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json'); }
/** Başarı: JSON ya da flash + yönlendirme. */
function x_ok(string $msg, array $data = [], string $to = '/'): never
{
    if (x_json()) { json_out(['ok' => true, 'msg' => $msg] + $data); exit; }
    if ($msg !== '') flash($msg);
    redirect($to);
}
/** Yalnız AJAX isteğinde çalıştırılan (HTML üreten) veri: düz form gönderiminde boşuna hesaplanmaz. */
function x_lazy(callable $f): array { return x_json() ? $f() : []; }
/** Hata: JSON ya da flash(err) + yönlendirme. */
function x_fail(string $msg, int $code = 400, string $to = '/'): never
{
    if (x_json()) { json_out(['ok' => false, 'error' => $msg], $code); exit; }
    flash($msg, 'err'); redirect($to);
}
function x_deny(?string $msg = null): never { if (x_json()) { json_out(['ok' => false, 'error' => $msg ?? __('Bu işlem için izniniz yok.')], 403); exit; } forbid(); exit; }
function x_missing(?string $msg = null): never { $msg ??= __('İçerik bulunamadı.'); if (x_json()) { json_out(['ok' => false, 'error' => $msg], 404); exit; } not_found($msg); exit; }
/** csrf_check() gibi; AJAX isteğinde başarısızlık JSON döner (sayfa yenilensin diye reload:true). */
function x_csrf(): void
{
    if (!me() && x_json()) { json_out(['ok' => false, 'error' => __('Bu işlem için giriş yapmalısınız.'), 'login' => true], 401); exit; }       // misafirde belirteç anlamsız: önce giriş
    $t = $_POST['_t'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (x_json() && !(is_string($t) && hash_equals(csrf_token(), $t))) { json_out(['ok' => false, 'error' => __('Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'), 'reload' => true], 400); exit; }
    csrf_check();
}
function x_login(): array
{
    if (!me() && x_json()) { json_out(['ok' => false, 'error' => __('Bu işlem için giriş yapmalısınız.'), 'login' => true], 401); exit; }
    return require_login();
}
/** Pencere (GET) hataları: X-Overlay ise küçük HTML parçası, değilse olağan sayfa. */
function x_msg_frag(string $msg, int $code = 403): never { http_response_code($code); header('Cache-Control: no-store'); render('x_msg', ['msg' => $msg], false); exit; }
function x_dlg_user(): array { $u = me(); if ($u) return $u; if (is_overlay()) x_msg_frag(__('Bu işlem için giriş yapmalısınız.'), 401); return require_login(); }
function x_dlg_deny(): never { if (is_overlay()) x_msg_frag(__('Bu işlem için izniniz yok.'), 403); forbid(); exit; }
function x_dlg_missing(): never { if (is_overlay()) x_msg_frag(__('İçerik bulunamadı.'), 404); not_found(); exit; }
/** Bir görünüm dosyasını (app/views/$view.php) yalın bir kapsamda çalıştırıp HTML döner. */
function x_view(string $view, array $vars = []): string
{
    return (function () use ($view, $vars): string { extract($vars, EXTR_SKIP); ob_start(); require __DIR__ . '/views/' . $view . '.php'; return (string)ob_get_clean(); })();
}
/** Pencere: X-Overlay başlığıyla yalnız parça, aksi halde (JavaScript kapalı) aynı içerik tam sayfada. */
function x_dialog(string $view, array $vars, string $title): void
{
    header('Cache-Control: no-store');
    if (is_overlay()) { render($view, $vars, false); return; }
    render('x_page', ['inner' => x_view($view, $vars), 'title' => $title, 'back' => (string)($vars['back'] ?? '/'), 'noindex' => true]);
}
function x_icon(string $n, int $s = 16): string
{
    static $p = [
        'trash' => 'M9 3h6l1 2h4v2H4V5h4l1-2zM6 9h12l-1 12H7L6 9zm4 2v8h1.5v-8H10zm3.5 0v8H15v-8h-1.5z',
        'share' => 'M18 16.1c-.8 0-1.5.3-2 .8l-7.1-4.2c.1-.2.1-.5.1-.7s0-.5-.1-.7L16 7.2c.5.5 1.2.8 2 .8 1.7 0 3-1.3 3-3s-1.3-3-3-3-3 1.3-3 3c0 .2 0 .5.1.7L8 9.8C7.5 9.3 6.8 9 6 9c-1.7 0-3 1.3-3 3s1.3 3 3 3c.8 0 1.5-.3 2-.8l7.1 4.2c-.1.2-.1.4-.1.6 0 1.6 1.3 2.9 2.9 2.9s2.9-1.3 2.9-2.9-1.2-2.9-2.8-2.9z',
        'star' => 'M22 9.24l-7.19-.62L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21 12 17.27 18.18 21l-1.63-7.03L22 9.24zM12 15.4l-3.76 2.27 1-4.28-3.32-2.88 4.38-.38L12 6.1l1.71 4.04 4.38.38-3.32 2.88 1 4.28L12 15.4z',
        'star-fill' => 'M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z',
        'check' => 'M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm-9 14-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z',
        'eye' => 'M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
    ];
    if ($n === 'dots') return '<svg class="ic" viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" aria-hidden="true" fill="currentColor"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>';
    return '<svg class="ic" viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" aria-hidden="true" fill="currentColor"><path d="' . ($p[$n] ?? '') . '"/></svg>';
}

// ================================================================ 2) veri yardımcıları
function x_groups(): array { static $g = null; return $g ??= array_column(all('SELECT * FROM groups_'), null, 'id'); }
function x_rtypes(): array { static $r = null; return $r ??= array_column(all('SELECT * FROM reaction_types ORDER BY display_order'), null, 'id'); }
function x_in(array $ids): string { return implode(',', array_map('intval', $ids)) ?: '0'; }
/** id listesi: ids[]=1&ids[]=2 ya da ids=1,2,3 (en çok 100) */
function x_ids(string $k = 'ids'): array
{
    $v = $_POST[$k] ?? $_GET[$k] ?? [];
    if (is_string($v)) $v = explode(',', $v);
    if (!is_array($v)) return [];
    return array_slice(array_values(array_unique(array_filter(array_map('intval', array_filter($v, 'is_scalar'))))), 0, 100);
}
function x_names(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
    return array_column(all('SELECT id,username FROM users WHERE id IN (' . x_in($ids) . ')'), 'username', 'id');
}
/** JavaScript kapalıyken dönülecek adres: ?back= / back alanı (yalnız site içi yol), yoksa mesajın bulunduğu sayfa. */
function x_back(array $t, int $pid = 0): string
{
    $b = safe_path(post('back') !== '' ? post('back') : get('back'), '');
    if ($b !== '') return $b;
    $page = 1; if ($pid && ($r = thread_page_for($pid))) $page = (int)$r['page'];
    return url_thread($t, $page) . ($pid ? '#post-' . $pid : '');
}
function x_log_detail(string $title, string $reason): string { return $title . ($reason !== '' ? ' · Sebep: ' . $reason : ''); }
function x_crumbs_html(array $crumbs): string
{
    $h = '<div class="crumbs" data-region="crumbs"><a href="/">' . __e('Ana sayfa') . '</a><span class="sep">›</span><a href="/forums/">' . __e('Forum') . '</a>';
    foreach ($crumbs as $c) $h .= '<span class="sep">›</span><a href="' . e(url_node($c)) . '">' . e($c['title']) . '</a>';
    return $h . '<span class="sep">›</span></div>';
}
/** Forum seçeneği listesi (kategori başlıkları devre dışı, alt forumlar girintili). */
function x_forum_options(int $selected = 0): string
{
    $rows = all('SELECT id,parent_id,type,title FROM nodes ORDER BY parent_id, display_order, id'); $kids = [];
    foreach ($rows as $r) $kids[(int)$r['parent_id']][] = $r;
    $h = ''; $walk = function (int $pid, int $d) use (&$walk, &$h, $kids, $selected) {
        foreach ($kids[$pid] ?? [] as $n) {
            $pad = str_repeat('— ', $d);
            if ($n['type'] === 'forum') $h .= '<option value="' . (int)$n['id'] . '"' . ((int)$n['id'] === $selected ? ' selected' : '') . '>' . e($pad . $n['title']) . '</option>';
            elseif ($n['type'] === 'category') $h .= '<option disabled>' . e($pad . '▾ ' . $n['title']) . '</option>';
            $walk((int)$n['id'], $d + 1);
        }
    };
    $walk(0, 0); return $h;
}
function x_react_bar(array $rx, array $rtypes): string
{
    if (!$rx) return '';
    $h = '<div class="react-bar">';
    foreach ($rx as $rid => $cnt) $h .= '<span class="react-pill" title="' . e(__((string)($rtypes[$rid]['title'] ?? ''))) . '">' . e($rtypes[$rid]['emoji'] ?? '') . ' ' . (int)$cnt . '</span>';
    return $h . '</div>';
}
function x_react_label(?array $type): string { return $type ? $type['emoji'] . ' ' . __((string)$type['title']) : '👍 ' . __('Beğen'); }
function x_react_summary(int $pid): array
{
    $rx = []; foreach (all('SELECT reaction_id, COUNT(*) c FROM reactions WHERE post_id=? GROUP BY reaction_id ORDER BY c DESC', [$pid]) as $r) $rx[(int)$r['reaction_id']] = (int)$r['c'];
    return $rx;
}
/** Konudaki görünür mesajların sıra numaraları (#N) — silme/geri yükleme sonrası sayfadaki numaralar buradan güncellenir. */
function x_pos_map(int $tid, int $fromId): array
{
    $m = []; foreach (all("SELECT id, position FROM posts WHERE thread_id=? AND state='visible' AND id>=? ORDER BY id LIMIT 300", [$tid, $fromId]) as $r) $m[(int)$r['id']] = (int)$r['position'] + 1;
    return $m;
}
/** Metinden konu bul: numara, /konu/ad.123/ ya da tam adres. */
function x_thread_from_input(string $s): ?array
{
    $s = trim($s); if ($s === '') return null;
    if (ctype_digit($s)) $id = (int)$s;
    elseif (preg_match('~\.(\d+)(?:/|$|\?|#)~', $s, $m) || preg_match('~/threads/(\d+)~', $s, $m)) $id = (int)$m[1];
    else return null;
    return one('SELECT * FROM threads WHERE id=?', [$id]);
}

// ---- mesaj kutusu bağlamı (konu sayfası ve AJAX yanıtları AYNI görünümü kullanır: app/views/_post.php, _post_deleted.php)
function x_post_ctx(int $pid, bool $plain = false): ?array
{
    $p = one('SELECT * FROM posts WHERE id=?', [$pid]); if (!$p) return null;
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]); if (!$t) return null;
    $me = me(); $pg = thread_page_for($pid);
    return ['p' => $p, 't' => $t, 'a' => $p['user_id'] ? one('SELECT * FROM users WHERE id=?', [$p['user_id']]) : null, 'groups' => x_groups(),
        'files' => all('SELECT * FROM attachments WHERE post_id=? ORDER BY id', [$pid]), 'rx' => x_react_summary($pid), 'rtypes' => x_rtypes(),
        'myrx' => $me ? ((int)val('SELECT reaction_id FROM reactions WHERE user_id=? AND post_id=?', [$me['id'], $pid]) ?: null) : null,
        'bookmarked' => $me ? (bool)val('SELECT 1 FROM bookmarks WHERE user_id=? AND post_id=?', [$me['id'], $pid]) : false,
        'me' => $me, 'mod' => is_mod(), 'canWarn' => mod_can('mod_warn'), 'threadPath' => url_thread($t, (int)($pg['page'] ?? 1)), 'plain' => $plain, 'by' => ''];
}
/** Mesajın SON durumundaki HTML'i: normal kutu, silinmişse (yalnız moderatöre) yer tutucu; görünmeyecekse ''. */
function x_post_html(int $pid): string
{
    $c = x_post_ctx($pid); if (!$c) return '';
    if ($c['p']['state'] === 'deleted') {
        if (!is_mod()) return '';
        $c['by'] = (int)$c['p']['deleted_by'] ? (string)val('SELECT username FROM users WHERE id=?', [$c['p']['deleted_by']]) : '';
        return x_view('_post_deleted', ['c' => $c]);
    }
    return x_view('_post', ['c' => $c]);
}
/** Konu başlığı/araç çubuğu/uyarı şeridi bağlamı. */
function x_thread_ctx(array $t, ?array $node = null, ?array $crumbs = null, ?array $prefix = null, bool $prefixKnown = false): array
{
    $me = me(); $node = $node ?? (node_get((int)$t['node_id']) ?: ['id' => 0, 'parent_id' => 0, 'type' => 'forum', 'title' => '', 'slug' => '']);
    $crumbs = $crumbs ?? array_merge(node_crumbs($node), [$node]);
    if (!$prefixKnown) $prefix = $t['prefix_id'] ? one('SELECT * FROM prefixes WHERE id=?', [$t['prefix_id']]) : null;
    $first = one('SELECT id,user_id,created_at FROM posts WHERE id=?', [$t['first_post_id']]);
    return ['t' => $t, 'node' => $node, 'crumbs' => $crumbs, 'prefix' => $prefix, 'me' => $me, 'mod' => is_mod(), 'canStick' => mod_can('mod_stick'), 'canApprove' => mod_can('mod_approve'),
        'canEdit' => (bool)($me && $first && edit_allowed($me, $first)), 'watching' => $me ? (bool)val('SELECT 1 FROM thread_watch WHERE user_id=? AND thread_id=?', [$me['id'], $t['id']]) : false,
        'delBy' => (int)$t['deleted_by'] ? (string)val('SELECT username FROM users WHERE id=?', [$t['deleted_by']]) : ''];
}
function x_thread_regions(array $t, array $which = ['head', 'tbar', 'banner']): array
{
    $c = x_thread_ctx($t); $out = [];
    foreach ($which as $r) $out[$r] = match ($r) { 'head' => x_view('_thread_head', $c), 'tbar' => x_view('_thread_bar', $c), 'banner' => x_view('_thread_banner', $c), 'crumbs' => x_crumbs_html($c['crumbs']), default => '' };
    return $out;
}

// ================================================================ 3) silme / geri yükleme (çekirdek işlevler)
/** Mesajı silme düzeyi: 'full' (moderatör) · 'own' (yazarı, delete_own) · 'queue' (mod_approve grubu: yalnız onay bekleyen) · '' (yok). */
function x_post_delete_level(array $u, array $p): string
{
    if (is_mod()) return 'full';
    if ((int)$p['user_id'] === (int)$u['id'] && can('delete_own')) return $p['state'] === 'deleted' ? '' : 'own';
    if ($p['state'] === 'moderated' && mod_can('mod_approve')) return 'queue';
    return '';
}
function x_recount(array $threads = [], array $nodes = [], array $users = []): void
{
    foreach (array_unique(array_map('intval', $threads)) as $i) if ($i) recount_thread($i);
    foreach (array_unique(array_map('intval', $nodes)) as $i) if ($i) recount_node($i);
    foreach (array_unique(array_map('intval', $users)) as $i) if ($i) recount_user($i);
}
function x_user_scores(int $uid): void
{
    q('UPDATE users SET reaction_score=(SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.content_user_id=?) WHERE id=?', [$uid, $uid]);
}
/** Ek dosyasını diskten siler (yalnızca storage/attachments altında; aynı dosyayı kullanan başka kayıt varsa dokunmaz). */
function x_unlink_attachment(array $a): void
{
    $rel = (string)($a['stored_path'] ?? ''); if ($rel === '' || str_contains($rel, '..')) return;
    if (val('SELECT 1 FROM attachments WHERE stored_path=? LIMIT 1', [$rel])) return;
    $base = realpath(cfg('storage') . '/attachments'); $f = realpath(cfg('storage') . '/' . $rel);
    if ($base && $f && str_starts_with($f, $base . DIRECTORY_SEPARATOR) && is_file($f)) @unlink($f);
}
/** Mesajları KALICI siler: ekler (satır + dosya), tepkiler, yer imleri, düzenleme geçmişi, şikâyetler, bağlı bildirimler, mesaj satırı. Döner: puanı etkilenen üyeler. */
function x_purge_posts(array $pids): array
{
    $pids = array_values(array_filter(array_map('intval', $pids))); if (!$pids) return [];
    $in = x_in($pids); $users = [];
    $atts = all("SELECT * FROM attachments WHERE post_id IN ($in)");
    q("DELETE FROM attachments WHERE post_id IN ($in)");
    foreach ($atts as $a) x_unlink_attachment($a);
    foreach (all("SELECT DISTINCT content_user_id FROM reactions WHERE post_id IN ($in)") as $r) $users[(int)$r['content_user_id']] = true;
    foreach (all("SELECT DISTINCT user_id FROM posts WHERE id IN ($in)") as $r) $users[(int)$r['user_id']] = true;
    q("DELETE FROM reactions WHERE post_id IN ($in)"); q("DELETE FROM bookmarks WHERE post_id IN ($in)"); q("DELETE FROM edit_history WHERE post_id IN ($in)");
    q("DELETE FROM reports WHERE post_id IN ($in)"); q("UPDATE warnings SET post_id=0 WHERE post_id IN ($in)");
    // bu mesajlara bağlı bildirimler (yanıt/alıntı/tepki) artık açılamaz; sayaçlar yeniden hesaplanır
    $who = all("SELECT DISTINCT user_id FROM alerts WHERE content_type='post' AND content_id IN ($in) AND type IN ('reply','quote','reaction')");
    q("DELETE FROM alerts WHERE content_type='post' AND content_id IN ($in) AND type IN ('reply','quote','reaction')");
    foreach ($who as $r) q('UPDATE users SET alerts_unread=(SELECT COUNT(*) FROM alerts WHERE user_id=? AND read_at=0) WHERE id=?', [$r['user_id'], $r['user_id']]);
    q("DELETE FROM posts WHERE id IN ($in)");
    foreach (array_keys($users) as $uid) if ($uid) x_user_scores($uid);
    return array_keys($users);
}
/** Konuyu KALICI siler (tüm mesajlar + ekler + tepkiler + anket + izleme). Sayaçları günceller. */
function x_thread_hard_delete(array $t): void
{
    $tid = (int)$t['id'];
    $pids = array_map('intval', array_column(all('SELECT id FROM posts WHERE thread_id=?', [$tid]), 'id')); $users = [];
    foreach (array_chunk($pids, 400) as $chunk) $users = array_merge($users, x_purge_posts($chunk));
    foreach (all('SELECT id FROM polls WHERE thread_id=?', [$tid]) as $pl) { q('DELETE FROM poll_votes WHERE poll_id=?', [$pl['id']]); q('DELETE FROM poll_options WHERE poll_id=?', [$pl['id']]); }
    q('DELETE FROM polls WHERE thread_id=?', [$tid]); q('DELETE FROM thread_watch WHERE thread_id=?', [$tid]); q('DELETE FROM thread_read WHERE thread_id=?', [$tid]);
    q('DELETE FROM posts WHERE thread_id=?', [$tid]); q('DELETE FROM threads WHERE id=?', [$tid]);
    recount_node((int)$t['node_id']);
    foreach (array_unique($users) as $uid) recount_user((int)$uid);
}
/**
 * Yazara bildirim: site içi (bildirim zili) + e-posta kuyruğu (üyenin «özel mesaj» e-posta tercihi izin veriyorsa). Moderasyon bildirimi «yok say» listesine takılmaz.
 * $mail: [konu, gövde] döndüren işlev — e-posta ALICININ dilinde (__in(lang_of_user)) çağrılır; kategori 'alert' (saatlik sınıra dahil; 'pm' muaf olurdu).
 */
function x_alert(int $to, array $from, string $type, string $ctype, int $cid, string $extra, callable $mail, string $link): bool
{
    if ($to <= 0 || $to === (int)$from['id']) return false;
    $r = one('SELECT id,username FROM users WHERE id=?', [$to]); if (!$r) return false;
    insert('alerts', ['user_id' => $to, 'from_user_id' => (int)$from['id'], 'from_username' => (string)$from['username'], 'type' => $type, 'content_type' => $ctype, 'content_id' => $cid,
        'extra' => mb_substr($extra, 0, 250), 'created_at' => time()]);
    q('UPDATE users SET alerts_unread=alerts_unread+1 WHERE id=?', [$to]);
    [$subject, $text] = __in(lang_of_user($to), function () use ($mail, $r, $link) {
        [$s, $b] = $mail();
        return [mb_substr($s, 0, 150) . ' — ' . setting('board_title'), __('Merhaba {ad},', ['ad' => (string)$r['username']]) . "\n\n" . $b . "\n\n" . __('Forum: {adres}', ['adres' => $link])];
    });
    notify_email($to, 'notify_email_pm', $subject, $text, ['category' => 'alert']);
    return true;
}
/** Silme bildirimi. extra = "tür:kip\nbaşlık\nsebep" (alert_text() çözer). E-posta metni alıcının dilinde kurulur. */
function x_notify_delete(array $u, string $kind, bool $hard, array $t, int $ownerId, int $postId, string $reason): void
{
    $extra = $kind . ':' . ($hard ? 'hard' : 'soft') . "\n" . mb_substr((string)$t['title'], 0, 80) . "\n" . mb_substr($reason, 0, 150);
    if ($kind === 'post') { $ctype = $hard ? 'thread' : 'post'; $cid = $hard ? (int)$t['id'] : $postId; }
    else { $ctype = 'node'; $cid = (int)$t['node_id']; }
    $node = $kind === 'thread' ? node_get((int)$t['node_id']) : null;          // konu silindiyse bağlantı forum sayfasına; mesaj silindiyse konuya
    $mail = function () use ($kind, $hard, $t, $reason): array {
        $v = ['baslik' => (string)$t['title']];
        if ($kind === 'post') { $subj = $hard ? __('Mesajınız kalıcı olarak silindi') : __('Mesajınız yayından kaldırıldı'); $line = $hard ? __('“{baslik}” konusundaki mesajınız bir moderatör tarafından kalıcı olarak silindi.', $v) : __('“{baslik}” konusundaki mesajınız bir moderatör tarafından yayından kaldırıldı.', $v); }
        else { $subj = $hard ? __('Konunuz kalıcı olarak silindi') : __('Konunuz yayından kaldırıldı'); $line = $hard ? __('“{baslik}” konunuz bir moderatör tarafından kalıcı olarak silindi.', $v) : __('“{baslik}” konunuz bir moderatör tarafından yayından kaldırıldı.', $v); }
        return [$subj, $line . ($reason !== '' ? "\n" . __('Sebep: {neden}', ['neden' => $reason]) : '')];
    };
    x_alert($ownerId, $u, 'delete', $ctype, $cid, $extra, $mail, site_url() . ($kind === 'post' ? url_thread($t) : ($node ? url_node($node) : '/')));
}
/**
 * Tek mesajı siler (yumuşak ya da kalıcı). İZİN DENETİMİ ÇAĞIRANDA yapılır (x_post_delete_level()). Başka modüller de (örn. uyarıdaki «içeriği sil») bunu çağırabilir:
 *   $r = x_delete_post(me(), $postRow, $threadRow, false, 'sebep');  → ['ok'=>bool, 'msg'=>string, 'mode'=>'soft'|'hard', 'was_visible'=>bool]
 * İlk mesaj silinemez (konuyu silin). $recount=false: toplu işlemde sayaçlar çağıran tarafından x_recount() ile bir kerede güncellenir.
 */
function x_delete_post(array $u, array $p, array $t, bool $hard, string $reason = '', bool $notify = false, string $notifyReason = '', bool $recount = true): array
{
    $pid = (int)$p['id'];
    if ((int)$t['first_post_id'] === $pid) return ['ok' => false, 'msg' => __('İlk mesaj silinemez; konuyu silin.')];
    if (!$hard && $p['state'] === 'deleted') return ['ok' => false, 'msg' => __('Mesaj zaten silinmiş.')];
    $reason = mb_substr(trim($reason), 0, 255); $wasVisible = $p['state'] === 'visible';
    if ($hard) {
        // 'delete' bildirimleri mesaj yerine konuya bağlanır (mesaj artık yok)
        q("UPDATE alerts a JOIN posts pp ON pp.id=a.content_id SET a.content_type='thread', a.content_id=pp.thread_id WHERE a.content_type='post' AND a.type='delete' AND a.content_id=?", [$pid]);
        x_purge_posts([$pid]);
        mod_log('post_hard_delete', 'post', $pid, x_log_detail((string)$t['title'], $reason));
    } else {
        q("UPDATE posts SET state='deleted', deleted_by=?, deleted_at=?, delete_reason=? WHERE id=?", [$u['id'], time(), $reason, $pid]);
        mod_log('post_delete', 'post', $pid, x_log_detail((string)$t['title'], $reason));
    }
    if ($recount) x_recount([(int)$t['id']], [(int)$t['node_id']], [(int)$p['user_id']]);
    if ($notify && (int)$p['user_id'] > 0 && (int)$p['user_id'] !== (int)$u['id']) x_notify_delete($u, 'post', $hard, $t, (int)$p['user_id'], $pid, mb_substr(trim($notifyReason), 0, 150));
    do_action('post_deleted', $pid);
    return ['ok' => true, 'msg' => $hard ? __('Mesaj kalıcı olarak silindi.') : __('Mesaj silindi.'), 'mode' => $hard ? 'hard' : 'soft', 'was_visible' => $wasVisible];
}
/** Konuyu siler (yumuşak: konu 410 olur, moderatör banner + geri yükleme görür; kalıcı: her şey gider). İzin denetimi çağıranda. */
function x_delete_thread(array $u, array $t, bool $hard, string $reason = '', bool $notify = false, string $notifyReason = ''): array
{
    $tid = (int)$t['id']; $reason = mb_substr(trim($reason), 0, 255);
    if (!$hard && $t['state'] === 'deleted') return ['ok' => false, 'msg' => __('Konu zaten silinmiş.')];
    if ($hard) {
        x_thread_hard_delete($t);
        q("UPDATE alerts SET content_type='node', content_id=? WHERE content_type='thread' AND content_id=? AND type IN ('delete','move')", [(int)$t['node_id'], $tid]);
        mod_log('thread_hard_delete', 'thread', $tid, x_log_detail((string)$t['title'], $reason));
    } else {
        q("UPDATE threads SET state='deleted', deleted_by=?, deleted_at=?, delete_reason=? WHERE id=?", [$u['id'], time(), $reason, $tid]);
        recount_node((int)$t['node_id']);
        mod_log('thread_delete', 'thread', $tid, x_log_detail((string)$t['title'], $reason));
    }
    if ($notify && (int)$t['user_id'] > 0 && (int)$t['user_id'] !== (int)$u['id']) x_notify_delete($u, 'thread', $hard, $t, (int)$t['user_id'], 0, mb_substr(trim($notifyReason), 0, 150));
    do_action('thread_deleted', $tid);
    return ['ok' => true, 'msg' => $hard ? __('Konu kalıcı olarak silindi.') : __('Konu silindi.'), 'mode' => $hard ? 'hard' : 'soft'];
}

// ================================================================ 4) silme pencereleri ve işlemleri
/** Mesaj silme penceresi. */
route('GET', '/posts/(?<id>\d+)/sil/', function (string $id) {
    $u = x_dlg_user(); $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    $lv = x_post_delete_level($u, $p); if ($lv === '') x_dlg_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]) ?: x_dlg_missing();
    if ((int)$t['first_post_id'] === (int)$p['id']) {                       // ilk mesaj tek başına silinmez → konu silme penceresi
        if (is_mod()) redirect('/threads/' . (int)$t['id'] . '/sil/' . (get('back') !== '' ? '?back=' . rawurlencode(get('back')) : ''));
        if (is_overlay()) x_msg_frag(__('İlk mesaj silinemez; konuyu silin.'), 422);
        flash(__('İlk mesaj silinemez; konuyu silin.'), 'err'); redirect(url_thread($t));
    }
    $author = $p['user_id'] ? one('SELECT id,username FROM users WHERE id=?', [$p['user_id']]) : null;
    x_dialog('x_delete', ['kind' => 'post', 'level' => $lv, 'action' => '/posts/' . (int)$p['id'] . '/sil/', 'author' => ($lv === 'full' && $author && (int)$author['id'] !== (int)$u['id']) ? $author : null,
        'already' => $p['state'] === 'deleted', 'back' => x_back($t, (int)$p['id']), 'count' => 1, 'ids' => []], __('Mesajı sil'));
});
route('POST', '/posts/(?<id>\d+)/sil/', function (string $id) {
    x_csrf(); $u = x_login(); $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_missing(__('Mesaj bulunamadı.'));
    $lv = x_post_delete_level($u, $p); if ($lv === '') x_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]) ?: x_missing(__('Konu bulunamadı.'));
    $hard = post('mode') === 'hard'; if ($hard && $lv !== 'full') x_deny(__('Kalıcı silme yalnızca moderatörler içindir.'));
    $r = x_delete_post($u, $p, $t, $hard, post('reason'), $lv === 'full' && post('notify') === '1', post('notify_reason'));
    if (!$r['ok']) x_fail($r['msg'], 422, url_thread($t));
    $d = x_lazy(function () use ($p, $t, $hard) {
        $sel = '#post-' . (int)$p['id']; $d = [];
        if ($hard || !is_mod()) $d['remove'] = [$sel]; else $d['replace'] = [['sel' => $sel, 'html' => x_post_html((int)$p['id'])]];
        return $d + ['pos' => x_pos_map((int)$t['id'], (int)$p['id']), 'regions' => x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$t['id']]) ?: $t, ['head'])];
    });
    x_ok($r['msg'], $d, x_back($t, $hard ? 0 : (int)$p['id']));
});
/** Silinmiş mesajı geri yükle (yalnız moderatör). */
route('POST', '/posts/(?<id>\d+)/geri-yukle/', function (string $id) {
    x_csrf(); $u = x_login(); if (!is_mod()) x_deny();
    $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_missing(__('Mesaj bulunamadı.'));
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]) ?: x_missing(__('Konu bulunamadı.'));
    if ($p['state'] !== 'deleted') x_fail(__('Mesaj silinmiş değil.'), 422, url_thread($t));
    q("UPDATE posts SET state='visible', deleted_by=0, deleted_at=0, delete_reason='' WHERE id=?", [$p['id']]);
    x_recount([(int)$t['id']], [(int)$t['node_id']], [(int)$p['user_id']]);
    mod_log('post_undelete', 'post', (int)$p['id'], (string)$t['title']); do_action('post_restored', (int)$p['id']);
    x_ok(__('Mesaj geri yüklendi.'), x_lazy(fn() => ['replace' => [['sel' => '#post-' . (int)$p['id'], 'html' => x_post_html((int)$p['id'])]], 'pos' => x_pos_map((int)$t['id'], (int)$p['id']),
        'regions' => x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$t['id']]) ?: $t, ['head'])]), x_back($t, (int)$p['id']));
});
/** Konu silme penceresi (yalnız moderatör). */
route('GET', '/threads/(?<id>\d+)/sil/', function (string $id) {
    $u = x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    $author = $t['user_id'] ? one('SELECT id,username FROM users WHERE id=?', [$t['user_id']]) : null;
    x_dialog('x_delete', ['kind' => 'thread', 'level' => 'full', 'action' => '/threads/' . (int)$t['id'] . '/sil/', 'author' => ($author && (int)$author['id'] !== (int)$u['id']) ? $author : null,
        'already' => $t['state'] === 'deleted', 'back' => safe_path(get('back'), url_thread($t)), 'count' => 1, 'ids' => []], __('Konuyu sil'));
});
route('POST', '/threads/(?<id>\d+)/sil/', function (string $id) {
    x_csrf(); $u = x_login(); if (!is_mod()) x_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_missing(__('Konu bulunamadı.'));
    $hard = post('mode') === 'hard';
    $r = x_delete_thread($u, $t, $hard, post('reason'), post('notify') === '1', post('notify_reason'));
    if (!$r['ok']) x_fail($r['msg'], 422, url_thread($t));
    $node = node_get((int)$t['node_id']); $to = $node ? url_node($node) : '/';
    if ($hard || !x_json()) x_ok($r['msg'], ['redirect' => $to], $to);       // kalıcı silmede konu sayfası kalmaz → forum sayfasına
    x_ok($r['msg'], x_lazy(fn() => ['regions' => x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$t['id']]) ?: $t)]), $to);
});
route('POST', '/threads/(?<id>\d+)/geri-yukle/', function (string $id) {
    x_csrf(); x_login(); if (!is_mod()) x_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_missing(__('Konu bulunamadı.'));
    if ($t['state'] !== 'deleted') x_fail(__('Konu silinmiş değil.'), 422, url_thread($t));
    q("UPDATE threads SET state='visible', deleted_by=0, deleted_at=0, delete_reason='' WHERE id=?", [$t['id']]);
    recount_node((int)$t['node_id']); mod_log('thread_undelete', 'thread', (int)$t['id'], (string)$t['title']); do_action('thread_restored', (int)$t['id']);
    x_ok(__('Konu geri yüklendi.'), x_lazy(fn() => ['regions' => x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$t['id']]) ?: $t)]), url_thread($t));
});

// ---- toplu (inline) moderasyon: silme penceresi, taşıma penceresi ve işlem uçları
route('GET', '/posts/toplu/sil/', function () {
    $u = x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $ids = x_ids(); if (!$ids) { if (is_overlay()) x_msg_frag(__('Önce mesaj seçin.'), 422); flash(__('Önce mesaj seçin.'), 'err'); redirect('/'); }
    $rows = all('SELECT user_id FROM posts WHERE id IN (' . x_in($ids) . ')'); $others = 0; foreach ($rows as $r) if ((int)$r['user_id'] > 0 && (int)$r['user_id'] !== (int)$u['id']) $others++;
    x_dialog('x_delete', ['kind' => 'posts', 'level' => 'full', 'action' => '/posts/toplu/', 'author' => $others ? ['id' => 0, 'username' => ''] : null, 'already' => false,
        'back' => safe_path(get('back'), '/'), 'count' => count($ids), 'ids' => $ids, 'tid' => (int)get('tid')], __('Mesajları sil'));
});
route('GET', '/posts/toplu/tasi/', function () {
    x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $ids = x_ids(); if (!$ids) { if (is_overlay()) x_msg_frag(__('Önce mesaj seçin.'), 422); flash(__('Önce mesaj seçin.'), 'err'); redirect('/'); }
    x_dialog('x_postmove', ['ids' => $ids, 'tid' => (int)get('tid'), 'back' => safe_path(get('back'), '/')], __('Mesajları taşı'));
});
route('POST', '/posts/toplu/', function () {
    x_csrf(); $u = x_login(); if (!is_mod()) x_deny();
    $act = post('act'); if (!in_array($act, ['sil', 'onayla', 'onay-kaldir'], true)) x_fail(__('Geçersiz işlem.'), 422);
    $ids = x_ids(); if (!$ids) x_fail(__('Önce mesaj seçin.'), 422);
    $hard = $act === 'sil' && post('mode') === 'hard'; $reason = post('reason'); $notify = post('notify') === '1'; $nr = post('notify_reason'); $cur = (int)post('tid');
    $posts = all('SELECT * FROM posts WHERE id IN (' . x_in($ids) . ') ORDER BY id'); $threads = []; $done = 0; $skipped = 0; $replace = []; $remove = []; $tids = []; $nids = []; $uids = []; $minId = [];
    foreach ($posts as $p) {
        $tid = (int)$p['thread_id']; $threads[$tid] ??= one('SELECT * FROM threads WHERE id=?', [$tid]); $t = $threads[$tid]; if (!$t) { $skipped++; continue; }
        $first = (int)$t['first_post_id'] === (int)$p['id'];
        if ($act === 'sil') { $r = x_delete_post($u, $p, $t, $hard, $reason, $notify, $nr, false); if (!$r['ok']) { $skipped++; continue; } }
        elseif ($act === 'onayla') { if ($p['state'] !== 'moderated') { $skipped++; continue; } q("UPDATE posts SET state='visible' WHERE id=?", [$p['id']]); mod_log('post_approve', 'post', (int)$p['id'], (string)$t['title']); }
        else { if ($p['state'] !== 'visible' || $first) { $skipped++; continue; } q("UPDATE posts SET state='moderated' WHERE id=?", [$p['id']]); mod_log('post_unapprove', 'post', (int)$p['id'], (string)$t['title']); }
        $done++; $tids[$tid] = true; $nids[(int)$t['node_id']] = true; $uids[(int)$p['user_id']] = true; $minId[$tid] = min($minId[$tid] ?? PHP_INT_MAX, (int)$p['id']);
        if ($act === 'sil' && ($hard || !is_mod())) $remove[] = '#post-' . (int)$p['id']; else $replace[] = (int)$p['id'];
    }
    x_recount(array_keys($tids), array_keys($nids), array_keys($uids));
    $d = ['skipped' => $skipped, 'done' => $done, 'remove' => $remove];
    if (x_json()) {
        $rep = []; foreach ($replace as $pid) $rep[] = ['sel' => '#post-' . $pid, 'html' => x_post_html($pid)];
        $d['replace'] = $rep;
        if ($cur && isset($tids[$cur])) { $d['pos'] = x_pos_map($cur, (int)$minId[$cur]); $d['regions'] = x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$cur]) ?: $threads[$cur], ['head']); }
    }
    if (!$done) x_fail($skipped ? __('Seçili mesajlara işlem uygulanamadı (ilk mesaj, silinmiş ya da uygun olmayan durum).') : __('Seçili mesajlara işlem uygulanamadı.'), 422, safe_path(post('back'), '/'));
    $okMsg = match (true) {
        $act === 'sil' && $hard => __n('{n} mesaj kalıcı olarak silindi.', '{n} mesaj kalıcı olarak silindi.', $done),
        $act === 'sil' => __n('{n} mesaj silindi.', '{n} mesaj silindi.', $done),
        $act === 'onayla' => __n('{n} mesaj onaylandı.', '{n} mesaj onaylandı.', $done),
        default => __n('{n} mesaj onay bekleyenlere alındı.', '{n} mesaj onay bekleyenlere alındı.', $done),
    };
    x_ok($okMsg . ($skipped ? ' ' . __n('{n} mesaj atlandı.', '{n} mesaj atlandı.', $skipped) : ''), $d, safe_path(post('back'), '/'));
});
/** Seçili mesajları başka bir (ya da yeni) konuya taşır. İlk mesajlar taşınamaz. */
route('POST', '/posts/toplu/tasi/', function () {
    x_csrf(); $u = x_login(); if (!is_mod()) x_deny();
    $ids = x_ids(); if (!$ids) x_fail(__('Önce mesaj seçin.'), 422);
    $posts = array_values(array_filter(all('SELECT p.*, t.first_post_id fp, t.node_id nid FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.id IN (' . x_in($ids) . ') ORDER BY p.id'), fn($p) => (int)$p['fp'] !== (int)$p['id']));
    if (!$posts) x_fail(__('Taşınabilir mesaj yok (bir konunun ilk mesajı taşınamaz).'), 422);
    $target = null; $mode = post('target') === 'new' ? 'new' : 'old';
    if ($mode === 'old') { $target = x_thread_from_input(post('thread')); if (!$target) x_fail(__('Hedef konu bulunamadı. Konu adresini ya da numarasını yazın.'), 422); }
    else {
        $title = mb_substr(post('title'), 0, 150); if (mb_strlen($title) < 5) x_fail(__('Yeni konu başlığı en az 5 karakter olmalı.'), 422);
        $f = $posts[0]; $tid = insert('threads', ['node_id' => (int)$f['nid'], 'title' => $title, 'user_id' => (int)$f['user_id'], 'username' => (string)$f['username'], 'created_at' => (int)$f['created_at'], 'state' => 'visible']);
        $target = one('SELECT * FROM threads WHERE id=?', [$tid]);
    }
    $move = []; $src = []; $nodes = [(int)$target['node_id']];
    foreach ($posts as $p) { if ((int)$p['thread_id'] === (int)$target['id']) continue; $move[] = (int)$p['id']; $src[(int)$p['thread_id']] = true; $nodes[] = (int)$p['nid']; }
    if (!$move) x_fail(__('Mesajlar zaten bu konuda.'), 422);
    q('UPDATE posts SET thread_id=? WHERE id IN (' . x_in($move) . ')', [$target['id']]);
    x_recount(array_merge(array_keys($src), [(int)$target['id']]), $nodes);
    mod_log('post_move', 'thread', (int)$target['id'], count($move) . ' mesaj → ' . $target['title']);
    $cur = (int)post('tid'); $d = ['remove' => array_map(fn($i) => '#post-' . $i, $move)];
    if (x_json() && $cur && isset($src[$cur]) && ($ct = one('SELECT * FROM threads WHERE id=?', [$cur]))) { $d['pos'] = x_pos_map($cur, min($move)); $d['regions'] = x_thread_regions($ct, ['head']); }
    x_ok(__n('{n} mesaj “{baslik}” konusuna taşındı.', '{n} mesaj “{baslik}” konusuna taşındı.', count($move), ['baslik' => $target['title']]), $d + ['link' => url_thread($target)], safe_path(post('back'), url_thread($target)));
});

// ================================================================ 5) konu araçları: başlığı düzenle · taşı · yasakla · günlük
route('GET', '/threads/(?<id>\d+)/duzenle/', function (string $id) {
    $u = x_dlg_user(); $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    $first = one('SELECT * FROM posts WHERE id=?', [$t['first_post_id']]); if (!$first || !edit_allowed($u, $first)) x_dlg_deny();
    x_dialog('x_thread_edit', ['t' => $t, 'prefixes' => all('SELECT * FROM prefixes ORDER BY display_order,id'), 'back' => safe_path(get('back'), url_thread($t))], __('Başlığı düzenle'));
});
route('POST', '/threads/(?<id>\d+)/duzenle/', function (string $id) {
    x_csrf(); $u = x_login(); $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_missing(__('Konu bulunamadı.'));
    $first = one('SELECT * FROM posts WHERE id=?', [$t['first_post_id']]); if (!$first || !edit_allowed($u, $first)) x_deny();
    $title = mb_substr(post('title'), 0, 150); if (mb_strlen($title) < 5) x_fail(__('Başlık en az 5 karakter olmalı.'), 422, url_thread($t));
    $px = (int)post('prefix_id'); if ($px && !val('SELECT 1 FROM prefixes WHERE id=?', [$px])) $px = 0;
    q('UPDATE threads SET title=?, prefix_id=? WHERE id=?', [$title, $px, $t['id']]); recount_node((int)$t['node_id']);
    if ((int)$t['user_id'] !== (int)$u['id']) mod_log('thread_edit', 'thread', (int)$t['id'], $t['title'] . ' → ' . $title);
    $t = one('SELECT * FROM threads WHERE id=?', [$t['id']]);
    x_ok(__('Başlık güncellendi.'), x_lazy(fn() => ['regions' => x_thread_regions($t), 'title' => $title . ' — ' . (node_get((int)$t['node_id'])['title'] ?? ''), 'url' => url_thread($t)]), url_thread($t));
});
route('GET', '/threads/(?<id>\d+)/tasi/', function (string $id) {
    $u = x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    $owner = $t['user_id'] ? one('SELECT id,username FROM users WHERE id=?', [$t['user_id']]) : null;
    x_dialog('x_move', ['t' => $t, 'options' => x_forum_options((int)$t['node_id']), 'owner' => ($owner && (int)$owner['id'] !== (int)$u['id']) ? $owner : null, 'back' => safe_path(get('back'), url_thread($t))], __('Konuyu taşı'));
});
route('POST', '/threads/(?<id>\d+)/tasi/', function (string $id) {
    x_csrf(); $u = x_login(); if (!is_mod()) x_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_missing(__('Konu bulunamadı.'));
    $to = (int)post('node_id'); $n = $to ? node_get($to) : null;
    if (!$n || $n['type'] !== 'forum') x_fail(__('Geçerli bir hedef forum seçin.'), 422, url_thread($t));
    if ((int)$n['id'] === (int)$t['node_id']) x_fail(__('Konu zaten bu forumda.'), 422, url_thread($t));
    $from = (int)$t['node_id']; q('UPDATE threads SET node_id=? WHERE id=?', [$to, $t['id']]); recount_node($from); recount_node($to);
    mod_log('thread_tasi', 'thread', (int)$t['id'], $t['title'] . ' → ' . $n['title']);
    if (post('notify') === '1' && (int)$t['user_id'] > 0) x_alert((int)$t['user_id'], $u, 'move', 'thread', (int)$t['id'], mb_substr((string)$t['title'], 0, 100) . "\n" . mb_substr((string)$n['title'], 0, 100),
        fn() => [__('Konunuz taşındı'), __('“{baslik}” konunuz bir moderatör tarafından “{forum}” forumuna taşındı.', ['baslik' => (string)$t['title'], 'forum' => (string)$n['title']])], site_url() . url_thread($t));
    $t = one('SELECT * FROM threads WHERE id=?', [$t['id']]);
    x_ok(__('Konu “{forum}” forumuna taşındı.', ['forum' => $n['title']]), x_lazy(fn() => ['regions' => x_thread_regions($t, ['head', 'tbar', 'banner', 'crumbs'])]), url_thread($t));
});
/** Konunun yazarını yasakla (yönetimdeki yasaklama ile aynı kurallar). */
route('GET', '/members/(?<id>\d+)/yasakla/', function (string $id) {
    $u = x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $m = one('SELECT id,username,is_admin,is_mod,is_banned FROM users WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    $why = $m['is_admin'] ? __('Yönetici yasaklanamaz.') : ((int)$m['id'] === (int)$u['id'] ? __('Kendinizi yasaklayamazsınız.') : (($m['is_mod'] && !is_admin()) ? __('Moderatörü yalnızca yönetici yasaklayabilir.') : ''));
    x_dialog('x_ban', ['m' => $m, 'why' => $why, 'back' => safe_path(get('back'), '/')], __('Kullanıcıyı yasakla'));
});
route('POST', '/members/(?<id>\d+)/yasakla/', function (string $id) {
    x_csrf(); $me = x_login(); if (!is_mod()) x_deny();
    $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: x_missing(__('Üye bulunamadı.'));
    if ($u['is_admin'] || (int)$u['id'] === (int)$me['id'] || ($u['is_mod'] && !is_admin())) x_fail(__('Bu üye yasaklanamaz.'), 403, '/');
    $days = max(0, min(3650, (int)post('days'))); $reason = mb_substr(post('reason'), 0, 250);
    q('UPDATE users SET is_banned=1 WHERE id=?', [$u['id']]);
    q('REPLACE INTO bans (user_id,by_user_id,reason,created_at,ends_at) VALUES (?,?,?,?,?)', [$u['id'], $me['id'], $reason, time(), $days ? time() + $days * 86400 : 0]);
    mod_log('ban', 'user', (int)$u['id'], $u['username'] . ($days ? " ($days gün)" : ' (süresiz)') . ($reason !== '' ? ' · Sebep: ' . $reason : ''));      // i18n-ok (moderasyon günlüğü kaydı: veri, çevrilmez)
    x_ok(__('{ad} yasaklandı.', ['ad' => $u['username']]), [], safe_path(post('back'), '/'));
});
/** Konunun moderasyon günlüğü. */
route('GET', '/threads/(?<id>\d+)/gunluk/', function (string $id) {
    x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    $rows = all("SELECT l.*, u.username FROM mod_log l LEFT JOIN users u ON u.id=l.user_id WHERE (l.content_type='thread' AND l.content_id=?) OR (l.content_type='post' AND l.content_id IN (SELECT id FROM posts WHERE thread_id=?)) ORDER BY l.id DESC LIMIT 60", [$t['id'], $t['id']]);
    x_dialog('x_log', ['t' => $t, 'rows' => $rows, 'back' => url_thread($t)], __('Moderatör eylemleri'));
});

// ================================================================ 6) IP bilgisi · düzenleme geçmişi · sürüme dönme
route('GET', '/posts/(?<id>\d+)/ip/', function (string $id) {
    x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_dlg_missing(); $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]);
    $hide = setting('hide_ip_posts') === '1'; $ip = (string)$p['ip']; $valid = !$hide && $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP);
    $others = $valid ? all('SELECT user_id, username, COUNT(*) c, MAX(created_at) last_at FROM posts WHERE ip=? AND user_id<>? GROUP BY user_id, username ORDER BY last_at DESC LIMIT 30', [$ip, (int)$p['user_id']]) : [];
    x_dialog('x_ip', ['p' => $p, 't' => $t, 'hide' => $hide, 'ip' => $valid ? $ip : '', 'others' => $others, 'back' => x_back($t ?: ['id' => 0, 'title' => ''], (int)$p['id'])], __('IP bilgisi'));
});
/** Düzenleme sürümleri (yeniden eskiye): [id(0=güncel), metin, düzenleyen, zaman, neden]. */
function x_versions(array $p): array
{
    $h = all('SELECT e.*, u.username FROM edit_history e LEFT JOIN users u ON u.id=e.user_id WHERE e.post_id=? ORDER BY e.id', [$p['id']]); $v = [];
    if (!$h) return [['id' => 0, 'text' => (string)$p['message'], 'by' => (string)$p['username'], 'uid' => (int)$p['user_id'], 'at' => (int)$p['created_at'], 'reason' => '', 'cur' => true]];
    $n = count($h);
    $v[] = ['id' => 0, 'text' => (string)$p['message'], 'by' => (string)($h[$n - 1]['username'] ?? ''), 'uid' => (int)$h[$n - 1]['user_id'], 'at' => (int)$h[$n - 1]['edited_at'], 'reason' => (string)$h[$n - 1]['reason'], 'cur' => true];
    for ($i = $n - 1; $i >= 0; $i--)      // h[i].old_message = i. düzenlemeden ÖNCEKİ metin; onu yazan: h[i-1] (i=0 ise mesajın yazarı)
        $v[] = ['id' => (int)$h[$i]['id'], 'text' => (string)$h[$i]['old_message'], 'by' => $i > 0 ? (string)($h[$i - 1]['username'] ?? '') : (string)$p['username'], 'uid' => $i > 0 ? (int)$h[$i - 1]['user_id'] : (int)$p['user_id'],
            'at' => $i > 0 ? (int)$h[$i - 1]['edited_at'] : (int)$p['created_at'], 'reason' => $i > 0 ? (string)$h[$i - 1]['reason'] : '', 'cur' => false];
    return $v;
}
/** Kelime düzeyinde basit fark (HTML): eklenenler <ins>, silinenler <del>. Çok uzun metinlerde bütün blok değişmiş sayılır. */
function x_word_diff(string $old, string $new): string
{
    $tok = fn(string $s) => preg_split('~(\s+)~u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $a = $tok($old); $b = $tok($new); $ka = array_map(fn($x) => trim($x) === '' ? ' ' : $x, $a); $kb = array_map(fn($x) => trim($x) === '' ? ' ' : $x, $b);
    $pre = 0; $n = count($a); $m = count($b);
    while ($pre < $n && $pre < $m && $ka[$pre] === $kb[$pre]) $pre++;
    $suf = 0; while ($suf < $n - $pre && $suf < $m - $pre && $ka[$n - 1 - $suf] === $kb[$m - 1 - $suf]) $suf++;
    $out = []; $push = function (string $k, string $s) use (&$out) { if ($out && $out[count($out) - 1][0] === $k) $out[count($out) - 1][1] .= $s; else $out[] = [$k, $s]; };
    for ($i = 0; $i < $pre; $i++) $push('=', $b[$i]);
    $A = array_slice($a, $pre, $n - $pre - $suf); $B = array_slice($b, $pre, $m - $pre - $suf); $KA = array_slice($ka, $pre, $n - $pre - $suf); $KB = array_slice($kb, $pre, $m - $pre - $suf);
    $x = count($A); $y = count($B);
    if ($x * $y > 1000000) { if ($x) $push('-', implode('', $A)); if ($y) $push('+', implode('', $B)); }
    else {
        $L = array_fill(0, $x + 1, array_fill(0, $y + 1, 0));
        for ($i = $x - 1; $i >= 0; $i--) for ($j = $y - 1; $j >= 0; $j--) $L[$i][$j] = $KA[$i] === $KB[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        $i = $j = 0;
        while ($i < $x && $j < $y) {
            if ($KA[$i] === $KB[$j]) { $push('=', $B[$j]); $i++; $j++; }
            elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) { $push('-', $A[$i]); $i++; }
            else { $push('+', $B[$j]); $j++; }
        }
        for (; $i < $x; $i++) $push('-', $A[$i]);
        for (; $j < $y; $j++) $push('+', $B[$j]);
    }
    for ($i = $n - $suf; $i < $n; $i++) $push('=', $b[$m - ($n - $i)]);
    $h = ''; foreach ($out as [$k, $s]) $h .= $k === '=' ? e($s) : ($k === '-' ? '<del>' . e($s) . '</del>' : '<ins>' . e($s) . '</ins>');
    return $h;
}
route('GET', '/posts/(?<id>\d+)/gecmis/', function (string $id) {
    x_dlg_user(); if (!is_mod()) x_dlg_deny();
    $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_dlg_missing(); $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]);
    $v = x_versions($p); $att = array_column(all('SELECT * FROM attachments WHERE post_id=?', [$p['id']]), null, 'id');
    foreach ($v as $i => &$x) { $x['diff'] = isset($v[$i + 1]) ? x_word_diff($v[$i + 1]['text'], $x['text']) : ''; $x['html'] = BBCode::render($x['text'], $att); } unset($x);
    x_dialog('x_history', ['p' => $p, 'versions' => $v, 'back' => x_back($t ?: ['id' => 0, 'title' => ''], (int)$p['id'])], __('Düzenleme geçmişi'));
});
route('POST', '/posts/(?<id>\d+)/surume-don/', function (string $id) {
    x_csrf(); $u = x_login(); if (!is_mod()) x_deny();
    $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_missing(__('Mesaj bulunamadı.'));
    $h = one('SELECT * FROM edit_history WHERE id=? AND post_id=?', [(int)post('eh'), $p['id']]) ?: x_fail(__('Sürüm bulunamadı.'), 404, '/');
    if ((string)$h['old_message'] === (string)$p['message']) x_fail(__('Bu zaten güncel sürüm.'), 422, '/');
    $why = __('Önceki sürüme dönüldü'); $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]);
    insert('edit_history', ['post_id' => $p['id'], 'user_id' => $u['id'], 'old_message' => $p['message'], 'edited_at' => time(), 'reason' => $why]);
    q('UPDATE posts SET message=?, edited_at=?, edit_count=edit_count+1, edit_reason=? WHERE id=?', [$h['old_message'], time(), $why, $p['id']]);
    mod_log('post_revert', 'post', (int)$p['id'], (string)($t['title'] ?? '') . ' · sürüm ' . fdatetime((int)$h['edited_at']));      // i18n-ok (moderasyon günlüğü kaydı: veri)
    x_ok(__('Mesaj seçilen sürüme döndürüldü.'), x_lazy(fn() => ['replace' => [['sel' => '#post-' . (int)$p['id'], 'html' => x_post_html((int)$p['id'])]]]), x_back($t ?: ['id' => 0, 'title' => ''], (int)$p['id']));
});

// ================================================================ 7) şikâyet penceresi
/** Şikâyet türleri: kod => etiket (geçerli dilde). $raw=true: Türkçe KAYNAK etiketler — şikâyet kaydına yazılan kanonik metin (yönetimde görünümde __() ile çevrilebilsin diye). */
function x_report_categories(bool $raw = false): array
{
    $c = ['spam' => N_('Spam / reklam'), 'abuse' => N_('Hakaret / taciz'), 'inappropriate' => N_('Uygunsuz içerik'), 'copyright' => N_('Telif hakkı ihlali'), 'other' => N_('Diğer')];
    return $raw ? $c : array_map(fn($l) => __($l), $c);
}
route('GET', '/posts/(?<id>\d+)/bildir/', function (string $id) {
    $u = x_dlg_user(); if (!can('report')) x_dlg_deny();
    $p = one('SELECT p.*, t.title FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.id=?', [(int)$id]) ?: x_dlg_missing();
    if (!is_overlay()) { render('report', ['p' => $p, 'title' => __('Mesajı bildir'), 'noindex' => true]); return; }       // JavaScript yok: eski tam sayfa
    header('Cache-Control: no-store'); render('x_report', ['p' => $p, 'cats' => x_report_categories(), 'back' => url_post((int)$p['id'])], false);
});
route('POST', '/posts/(?<id>\d+)/bildir/', function (string $id) {
    x_csrf(); $u = x_login(); if (!can('report')) x_deny();
    $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_missing(__('Mesaj bulunamadı.'));
    if (!rate_limit('rapor:' . $u['id'], 10, 3600)) { if (x_json()) { json_out(['ok' => false, 'error' => __('Çok fazla bildirim gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.')], 429); exit; } too_many(); }
    $cats = x_report_categories(true); $cat = $cats[post('category')] ?? ''; $why = mb_substr(post('reason'), 0, 1000);
    if (mb_strlen($why) < 3 && $cat === '') x_fail(__('Lütfen kısa bir gerekçe yazın.'), 422, "/posts/$id/bildir/");
    insert('reports', ['post_id' => $p['id'], 'user_id' => $u['id'], 'username' => $u['username'], 'reason' => mb_substr(trim(($cat !== '' ? "[$cat] " : '') . $why), 0, 1000), 'created_at' => time()]);
    $r = thread_page_for((int)$p['id']);
    x_ok(__('Bildiriminiz moderatörlere iletildi. Teşekkürler.'), [], url_thread($r['t'] ?? ['id' => 0, 'title' => ''], (int)($r['page'] ?? 1)) . '#post-' . (int)$p['id']);
});

// ================================================================ 8) çoklu alıntı
/** [QUOTE] metni: en çok 10 görünür mesaj (sıra id'ye göre). */
function x_quote_text(int $tid, array $ids): string
{
    $out = '';
    $th = one('SELECT state FROM threads WHERE id=?', [$tid]);
    if (!$th || ($th['state'] !== 'visible' && !is_mod())) return '';                // silinmiş / onay bekleyen konunun mesajları alıntı ucundan okunamaz
    foreach (array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 10) as $qid) {
        if (!($qp = one("SELECT * FROM posts WHERE id=? AND thread_id=? AND state='visible'", [$qid, $tid]))) continue;
        $clean = trim(BBCode::stripQuotes((string)$qp['message']));                  // doğrusal süre (kapanışsız [quote] yığını işlemciyi kilitleyemez)
        $out .= '[QUOTE="' . str_replace('"', '', (string)$qp['username']) . ', post: ' . $qp['id'] . ', member: ' . $qp['user_id'] . '"]' . "\n" . $clean . "\n[/QUOTE]\n\n";
    }
    return $out;
}
route('GET', '/threads/(?<id>\d+)/alinti/', function (string $id) {
    $u = me(); if (!$u) { json_out(['ok' => false, 'error' => __('Giriş yapmalısınız.'), 'login' => true], 401); exit; }
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]); if (!$t || !can('reply') || (!$t['is_open'] && !is_mod())) { json_out(['ok' => false, 'error' => __('Bu konuya yanıt yazamazsınız.')], 403); exit; }
    $text = x_quote_text((int)$t['id'], x_ids());
    json_out(['ok' => $text !== '', 'text' => $text, 'error' => $text === '' ? __('Alıntılanacak mesaj bulunamadı.') : '']); exit;
});
