<?php
declare(strict_types=1);
/**
 * Uyarılar (XenForo'daki gibi): mesaj / üye uyarma formu (tam sayfa + açılır pencere), hazır uyarı türleri, puan + süre, özel konuşma başlatma,
 * içerik eylemi (sil / herkese açık uyarı yayınla), üyenin uyarı listesi, uyarı ayrıntısı (süresini bitir / sil), «Uyarılarınız».
 * Rotalar: /posts/ID/warn/ · /members/ID/warn/ · /members/ID/warnings/ · /warnings/ID/ · /warnings/ID/{sil,bitir}/ · /hesap/uyarilar/
 * Biçim/davranış: app/views/warn.php, app/views/warnings.php, public/assets/warn.js + warn.css.
 * Pencere ve yerinde işlem sözleşmesi routes_x_moderasyon.php / modal.js / ajax.js ile ortaktır: form[data-ajax] → JSON {ok, msg, replace, redirect} · hata {ok:false, errors}.
 */

/** Süre (sayı + birim) → bitiş zamanı; 0 = süresiz. */
function warn_expiry_ts(int $n, string $unit): int
{
    if ($n < 1) return 0;
    $u = ['days' => 'days', 'weeks' => 'weeks', 'months' => 'months', 'years' => 'years'][$unit] ?? 'days';
    return (int)(strtotime("+$n $u") ?: 0);
}
/** Üyenin geçerli (süresi dolmamış) uyarı puanını yeniden hesaplar. */
function warn_recount(int $uid): void
{
    q('UPDATE users SET warning_points=(SELECT COALESCE(SUM(points),0) FROM warnings WHERE user_id=? AND (expires_at=0 OR expires_at>?)) WHERE id=?', [$uid, time(), $uid]);
}
/** Herkese açık uyarı kutusu (mesajın altında görünür). Konu sayfası ve yerinde yenilenen mesaj kutusu aynı biçimi kullanır. */
function warn_notice_html(string $text): string
{
    return '<div class="msg-warn" role="note"><span class="msg-warn-i" aria-hidden="true">!</span><div><b>' . __e('Uyarı:') . '</b> ' . e($text) . '</div></div>';
}
/** Bu üye uyarılabilir mi? Tam moderatör herkesi (kendisi hariç); grup izniyle uyaranlar yönetici/moderatörü ve kendilerini uyaramaz. */
function warn_can_target(array $u): bool
{
    $me = me(); if (!$me || (int)$u['id'] === (int)$me['id']) return false;
    return is_mod() || !($u['is_admin'] || $u['is_mod']);
}
/** Pencere (GET) kapısı: giriş + uyarı izni; pencere isteğinde hata, küçük HTML parçası olarak döner. */
function warn_gate(): array { $me = x_dlg_user(); if (!mod_can('mod_warn')) x_dlg_deny(); return $me; }

/** Uyarı türleri + şablon değişkenleri doldurulmuş mesaj metinleri (form bunları veri öznitelikleri olarak taşır). */
function warn_defs(array $u, ?array $p, ?array $t): array
{
    $rl = lang_of_user((int)$u['id']);                          // uyarı iletisi UYARILAN üyeye gider → şablon onun dilinde kurulur (tür başlığı etiketi ise denetçinin dilinde)
    $base = ['{name}' => (string)$u['username'], '{url}' => site_url() . ($p ? url_post((int)$p['id']) : url_user($u))];
    $defs = []; try { $defs = all('SELECT * FROM warning_types ORDER BY display_order,id'); } catch (Throwable) {}
    foreach ($defs as &$d) {
        $src = (string)$d['message']; $tpl = __in($rl, fn() => __($src));
        $title = $t ? (string)$t['title'] : ($tpl !== $src ? __in($rl, fn() => __('profiliniz')) : 'profiliniz');          // i18n-ok (şablon çevrilmediyse yönetici içeriği Türkçedir: yer tutucu da kaynak metin kalır)
        $d['title'] = __((string)$d['title']);                  // tohum (varsayılan) uyarı türleri çevrilir; özel olanlar olduğu gibi kalır
        $d['msg'] = strtr($tpl, $base + ['{title}' => $title]);
    }
    return $defs;
}
function warn_default_values(): array
{
    return ['def' => 0, 'custom_title' => '', 'points_enable' => 1, 'points' => 1, 'expiry_enable' => 1, 'expiry_value' => 1, 'expiry_unit' => 'months', 'notes' => '',
            'start_conversation' => 0, 'conv_title' => '', 'conv_message' => '', 'open_invite' => 0, 'conv_locked' => 0, 'content_action' => '', 'delete_reason' => '', 'public_warning' => ''];
}
/** Formu çizer: pencere isteğinde yalnızca parça, değilse tam sayfa. */
function warn_show(array $u, ?array $p, ?array $t, array $v = [], array $errors = []): void
{
    $ov = is_overlay(); $isPost = $p !== null;
    $vars = ['u' => $u, 'p' => $p, 't' => $t, 'defs' => warn_defs($u, $p, $t), 'v' => $v + warn_default_values(), 'errors' => $errors, 'overlay' => $ov, 'canDelete' => is_mod(),
             'action' => $isPost ? '/posts/' . (int)$p['id'] . '/warn/' : '/members/' . (int)$u['id'] . '/warn/',
             'title' => __('Üyeyi uyar: {ad}', ['ad' => $u['username']]), 'noindex' => true];
    if ($ov) { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); render('warn', $vars, false); return; }
    render('warn', $vars);
}
/** İçeriği (ilk mesajsa konuyu) yumuşak siler — moderasyon modülünün ortak silme işlevleriyle (sebep, günlük, sayaçlar orada). Döner: [başarı, ileti, konu silindi mi]. */
function warn_delete_content(array $p, array $t, string $reason, array $me): array
{
    $first = (int)$t['first_post_id'] === (int)$p['id'];
    $r = $first ? x_delete_thread($me, $t, false, $reason) : x_delete_post($me, $p, $t, false, $reason);
    return [(bool)$r['ok'], (string)$r['msg'], $first && $r['ok']];
}

/** Yükleme: uyarılacak üye (+ mesaj). $dialog: pencere (GET) hatası parça olarak döner. */
function warn_load_post(int $pid, bool $dialog): array
{
    $p = one('SELECT * FROM posts WHERE id=?', [$pid]) ?: ($dialog ? x_dlg_missing() : x_missing());
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]) ?: ($dialog ? x_dlg_missing() : x_missing());
    $u = $p['user_id'] ? one('SELECT * FROM users WHERE id=?', [$p['user_id']]) : null;
    if (!$u) { if ($dialog) x_msg_frag(__('Bu mesajın sahibi (silinmiş üye) uyarılamaz.'), 404); x_fail(__('Bu mesajın sahibi (silinmiş üye) uyarılamaz.'), 404); }
    return [$p, $t, $u];
}
function warn_load_user(int $uid, bool $dialog): array { return one('SELECT * FROM users WHERE id=?', [$uid]) ?: ($dialog ? x_dlg_missing() : x_missing()); }

/** Formu doğrular, uyarıyı kaydeder, bildirim/konuşma/içerik eylemini uygular. */
function warn_save(array $u, ?array $p, ?array $t): void
{
    $me = x_login(); if (!mod_can('mod_warn') || !warn_can_target($u)) x_deny();
    $errs = []; $ov = post('_ov') === '1';
    $defId = (int)post('warning_definition_id'); $def = $defId > 0 ? one('SELECT * FROM warning_types WHERE id=?', [$defId]) : null;
    if ($defId > 0 && !$def) $errs[] = __('Seçtiğiniz uyarı türü bulunamadı.');
    $title = $def ? (string)$def['title'] : mb_substr(post('custom_title'), 0, 200);
    if ($title === '') $errs[] = __('Lütfen bir uyarı türü seçin ya da «Özel uyarı» için bir başlık yazın.');
    $pe = post('points_enable') === '1'; $pts = $pe ? max(0, min(1000, (int)post('points'))) : 0;
    $ee = post('expiry_enable') === '1'; $expN = (int)post('expiry_value'); $unit = post('expiry_unit', 'months');
    if ($ee && $expN < 1) $errs[] = __('Geçerlilik süresi en az 1 olmalı (ya da «Puan geçerlilik süresi» kutusunu kapatın).');
    $expTs = $ee ? warn_expiry_ts($expN, $unit) : 0;
    $conv = post('start_conversation') === '1'; $cTitle = mb_substr(post('conversation_title'), 0, 150); $cMsg = post('conversation_message');
    if ($conv && ($cTitle === '' || mb_strlen(trim($cMsg)) < 2)) $errs[] = __('Özel konuşma için bir başlık ve mesaj yazın.');
    $act = $p ? post('content_action') : ''; if (!in_array($act, ['', 'delete', 'public'], true)) $act = '';
    $delReason = mb_substr(post('delete_reason'), 0, 255); $pub = mb_substr(post('public_warning'), 0, 255);
    if ($act === 'delete') {
        if (!is_mod()) $errs[] = __('İçeriği silme yetkiniz yok.');
        elseif ((int)$t['first_post_id'] === (int)$p['id'] ? $t['state'] === 'deleted' : $p['state'] === 'deleted') $errs[] = __('Bu içerik zaten silinmiş.');
    }
    if ($act === 'public' && $pub === '') $errs[] = __('Herkese açık uyarı için bir metin yazın.');
    if ($errs) {
        if (x_json()) json_out(['ok' => false, 'errors' => $errs], 422);
        http_response_code(422);
        warn_show($u, $p, $t, ['def' => $defId, 'custom_title' => post('custom_title'), 'points_enable' => (int)$pe, 'points' => (int)post('points', '1'), 'expiry_enable' => (int)$ee, 'expiry_value' => $expN,
            'expiry_unit' => $unit, 'notes' => post('notes'), 'start_conversation' => (int)$conv, 'conv_title' => $cTitle, 'conv_message' => $cMsg, 'open_invite' => (int)(post('open_invite') === '1'),
            'conv_locked' => (int)(post('conversation_locked') === '1'), 'content_action' => $act, 'delete_reason' => $delReason, 'public_warning' => $pub], $errs);
        return;
    }
    $wid = insert('warnings', ['user_id' => $u['id'], 'post_id' => $p ? $p['id'] : 0, 'by_user_id' => $me['id'], 'title' => $title, 'notes' => post('notes'), 'points' => $pts,
        'expires_at' => $expTs, 'created_at' => time(), 'definition_id' => $def ? $def['id'] : 0, 'content_title' => $t ? mb_substr((string)$t['title'], 0, 255) : '']);
    warn_recount((int)$u['id']);
    alert((int)$u['id'], 'warning', $me, 'warning', $wid, $title);
    mod_log('warning', $p ? 'post' : 'user', $p ? (int)$p['id'] : (int)$u['id'], $title . ' → ' . $u['username']);
    if ($conv) conv_start($me, [$u], $cTitle, $cMsg, post('open_invite') === '1', post('conversation_locked') === '1');
    $notice = false; $deleted = false; $threadGone = false;
    if ($p && $act === 'public') { q('UPDATE posts SET warning_message=?, warning_id=? WHERE id=?', [$pub, $wid, $p['id']]); $notice = true; }
    if ($p && $act === 'delete') [$deleted, , $threadGone] = warn_delete_content($p, $t, $delReason, $me);
    if ($notice || $deleted) page_cache_bump();
    $back = $u ? url_user($u) : '/';
    if ($p) { $nd = $threadGone ? node_get((int)$t['node_id']) : null; $back = $nd ? url_node($nd) : url_post((int)$p['id']); }
    $msg = __('Uyarı verildi: {ad}', ['ad' => $u['username']]) . ($deleted ? ' · ' . __('içerik silindi') : '') . ($notice ? ' · ' . __('herkese açık uyarı yayınlandı') : '') . '.';
    $data = [];
    if (x_json()) {
        if ($p && $ov && !$threadGone) $data['replace'] = [['sel' => '#post-' . (int)$p['id'], 'html' => x_post_html((int)$p['id'])]];       // pencere: mesaj kutusu yerinde yenilenir
        elseif (!$ov || $threadGone) $data['redirect'] = $back;                                                                             // tam sayfa form / konu silindi: ilgili sayfaya
    }
    x_ok($msg, $data, $back);
}

route('GET', '/posts/(?<id>\d+)/warn/', function (string $id) {
    warn_gate(); [$p, $t, $u] = warn_load_post((int)$id, true); if (!warn_can_target($u)) x_dlg_deny(); warn_show($u, $p, $t);
});
route('POST', '/posts/(?<id>\d+)/warn/', function (string $id) { x_csrf(); [$p, $t, $u] = warn_load_post((int)$id, false); warn_save($u, $p, $t); });
route('GET', '/members/(?:[^/]*?\.)?(?<id>\d+)/warn/', function (string $id) {
    warn_gate(); $u = warn_load_user((int)$id, true); if (!warn_can_target($u)) x_dlg_deny(); warn_show($u, null, null);
});
route('POST', '/members/(?:[^/]*?\.)?(?<id>\d+)/warn/', function (string $id) { x_csrf(); warn_save(warn_load_user((int)$id, false), null, null); });

// ---------------------------------------------------------------- uyarı listesi / ayrıntı / hesabım
/** Bir üyenin uyarı listesi. $staff: yönetici/moderatör görünümü (veren, notlar, işlemler). */
function warn_list_page(array $u, bool $staff): void
{
    $rows = all('SELECT w.*, m.username by_name FROM warnings w LEFT JOIN users m ON m.id=w.by_user_id WHERE w.user_id=? ORDER BY w.created_at DESC, w.id DESC LIMIT 200', [$u['id']]);
    render('warnings', ['mode' => 'list', 'u' => $u, 'rows' => $rows, 'staff' => $staff, 'self' => !$staff, 'title' => $staff ? __('Uyarılar: {ad}', ['ad' => $u['username']]) : __('Uyarılarınız'), 'noindex' => true]);
}
route('GET', '/members/(?:[^/]*?\.)?(?<id>\d+)/warnings/', function (string $id) {
    $me = require_login(); $u = one('SELECT * FROM users WHERE id=?', [(int)$id]) ?: not_found();
    if (mod_can('mod_warn')) { warn_list_page($u, true); return; }
    if ((int)$me['id'] === (int)$u['id']) redirect('/hesap/uyarilar/');
    forbid();
});
route('GET', '/hesap/uyarilar/', function () { warn_list_page(require_login(), false); });
route('GET', '/warnings/(?<id>\d+)/', function (string $id) {
    $me = x_dlg_user(); $w = one('SELECT w.*, m.username by_name FROM warnings w LEFT JOIN users m ON m.id=w.by_user_id WHERE w.id=?', [(int)$id]) ?: x_dlg_missing();
    $staff = mod_can('mod_warn'); if (!$staff && (int)$w['user_id'] !== (int)$me['id']) x_dlg_deny();
    $u = one('SELECT * FROM users WHERE id=?', [$w['user_id']]) ?: x_dlg_missing();
    $vars = ['mode' => 'detail', 'w' => $w, 'u' => $u, 'staff' => $staff, 'self' => !$staff, 'overlay' => is_overlay(), 'title' => __('Uyarı: {baslik}', ['baslik' => $w['title']]), 'noindex' => true];
    if (is_overlay()) { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); render('warnings', $vars, false); return; }
    render('warnings', $vars);
});
/** Uyarıyı siler (puanı geri alınır, herkese açık metni kalkar) ya da süresini hemen bitirir. */
$warnAct = function (string $act) {
    return function (string $id) use ($act) {
        x_csrf(); x_login(); if (!is_mod()) x_deny(); $w = one('SELECT * FROM warnings WHERE id=?', [(int)$id]) ?: x_missing(); $uid = (int)$w['user_id'];
        if ($act === 'sil') {
            q('DELETE FROM warnings WHERE id=?', [$w['id']]);
            q("UPDATE posts SET warning_message='', warning_id=0 WHERE warning_id=?", [$w['id']]);
            mod_log('warning_del', 'user', $uid, (string)$w['title']); $msg = __('Uyarı silindi; puanı geri alındı.');
        } else {
            q('UPDATE warnings SET expires_at=? WHERE id=? AND (expires_at=0 OR expires_at>?)', [time(), $w['id'], time()]);
            mod_log('warning_expire', 'user', $uid, (string)$w['title']); $msg = __('Uyarının süresi bitirildi; puanı artık sayılmıyor.');
        }
        warn_recount($uid); page_cache_bump();
        $back = '/members/' . $uid . '/warnings/';
        x_ok($msg, x_json() ? ['redirect' => $back] : [], $back);
    };
};
route('POST', '/warnings/(?<id>\d+)/sil/', $warnAct('sil'));
route('POST', '/warnings/(?<id>\d+)/bitir/', $warnAct('bitir'));
