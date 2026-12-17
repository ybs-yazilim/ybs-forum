<?php
declare(strict_types=1);
/** Özel mesajlaşma (konuşmalar), bildirimler, parola sıfırlama. */

// ---------------------------------------------------------------- bildirimler
function alert_text(array $a): array
{
    $who = '<b>' . e($a['from_username'] ?: __('Birisi')) . '</b>';
    switch ($a['type']) {
        case 'reply': return [__h('{kim} izlediğiniz “{baslik}” konusuna yanıt yazdı.', ['kim' => $who], ['baslik' => $a['extra']]), url_post((int)$a['content_id'])];
        case 'quote': return [__h('{kim} mesajınızı “{baslik}” konusunda alıntıladı.', ['kim' => $who], ['baslik' => $a['extra']]), url_post((int)$a['content_id'])];
        case 'reaction':                                 // extra = «emoji başlık» (tepki türü adı tohum verisi olabilir → gösterimde çevrilir)
            $rx = (string)$a['extra']; $sp = strpos($rx, ' '); if ($sp !== false) $rx = substr($rx, 0, $sp + 1) . __(substr($rx, $sp + 1));
            return [__h('{kim} mesajınıza tepki verdi: {tepki}', ['kim' => $who], ['tepki' => $rx]), url_post((int)$a['content_id'])];
        case 'follow': return [__h('{kim} sizi takip etmeye başladı.', ['kim' => $who]), '/members/' . (int)$a['from_user_id'] . '/'];
        case 'profile_post': return [__h('{kim} profilinize mesaj yazdı.', ['kim' => $who]), '/members/' . (int)$a['content_id'] . '/'];
        case 'pm': return [__h('{kim} size özel mesaj gönderdi: {baslik}', ['kim' => $who], ['baslik' => $a['extra']]), '/mesajlar/' . (int)$a['content_id'] . '/'];
        case 'warning': return [__h('Bir moderatör sizi uyardı: {baslik}', ['baslik' => '<b>' . e(__((string)$a['extra'])) . '</b>']), '/hesap/uyarilar/'];
        case 'delete':                                   // moderatör içeriğinizi sildi (routes_x_moderasyon.php); extra = "tür:kip\nbaşlık\nsebep"
            [$k, $title, $why] = array_pad(explode("\n", (string)$a['extra'], 3), 3, ''); [$kind, $mode] = array_pad(explode(':', $k, 2), 2, 'soft');
            $href = '/'; $cid = (int)$a['content_id'];     // içerik sonradan tümden silinmişse bağlantı ana sayfaya düşer
            if ($a['content_type'] === 'post' && val('SELECT 1 FROM posts WHERE id=?', [$cid])) $href = url_post($cid);
            elseif ($a['content_type'] === 'thread' && ($tt = one('SELECT id,title FROM threads WHERE id=?', [$cid]))) $href = url_thread($tt);
            elseif ($a['content_type'] === 'node' && ($nn = node_get($cid))) $href = url_node($nn);
            $h = ['kim' => $who]; $t = ['baslik' => $title];
            $line = $kind === 'thread'
                ? ($mode === 'hard' ? __h('{kim} “{baslik}” konunuzu kalıcı olarak sildi.', $h, $t) : __h('{kim} “{baslik}” konunuzu yayından kaldırdı.', $h, $t))
                : ($mode === 'hard' ? __h('{kim} “{baslik}” konusundaki mesajınızı kalıcı olarak sildi.', $h, $t) : __h('{kim} “{baslik}” konusundaki mesajınızı yayından kaldırdı.', $h, $t));
            return [$line . ($why !== '' ? ' <i>' . __h('Sebep: {neden}', [], ['neden' => $why]) . '</i>' : ''), $href];
        case 'move':                                     // moderatör konunuzu başka foruma taşıdı; extra = "başlık\nhedef forum"
            [$title, $forum] = array_pad(explode("\n", (string)$a['extra'], 2), 2, '');
            $tt = one('SELECT id,title FROM threads WHERE id=?', [(int)$a['content_id']]);
            return [__h('{kim} “{baslik}” konunuzu “{forum}” forumuna taşıdı.', ['kim' => $who], ['baslik' => $title, 'forum' => $forum]), $tt ? url_thread($tt) : '/'];
    }
    return [e($a['type']), '/'];
}
// ---------------------------------------------------------------- özel mesajlar (konuşmalar)
function conv_member(int $cid, int $uid): ?array { return one("SELECT * FROM conversation_users WHERE conversation_id=? AND user_id=? AND state='active'", [$cid, $uid]); }
/** Okunmamış konuşma sayısı: son mesaj başkasındansa ya da üye «okunmadı say» demişse (last_read_at=0). */
function conv_unread_total(int $uid): int
{
    return (int)val("SELECT COUNT(*) FROM conversation_users cu JOIN conversations c ON c.id=cu.conversation_id
        WHERE cu.user_id=? AND cu.state='active' AND c.last_message_at>cu.last_read_at AND (c.last_user_id<>? OR cu.last_read_at=0)", [$uid, $uid]);
}
/**
 * Özel mesaj e-postası: üye izin verdiyse (Hesap → Bildirim tercihleri) ve bu konuşmada son okumasından beri henüz e-posta almadıysa gönderir.
 * Metin kısa bir özet + «forumda oku ve yanıtla» bağlantısı içerir (kişiyi siteye geri getirir); arka arkaya mesajlarda e-posta yağmuru olmaz.
 */
function pm_email(array $to, array $from, array $conv, string $message, bool $reply): void
{
    $uid = (int)$to['id']; $cid = (int)$conv['id'];
    if (!apply_filters('alert_allowed', true, $uid, 'pm', $from)) return;          // kanca: yıldırılan üyenin özel mesajı e-posta üretmez (üye temizliği)
    $row = one('SELECT last_read_at, notified_at FROM conversation_users WHERE conversation_id=? AND user_id=?', [$cid, $uid]);
    if (!$row || ((int)$row['notified_at'] > 0 && (int)$row['notified_at'] > (int)$row['last_read_at'])) return;         // okuyana kadar bir e-posta yeter
    if (!rate_limit('pmmail:' . $uid, 5, 3600)) return;                                                                   // bir üyeye saatte en çok 5 özel mesaj e-postası (taciz amaçlı e-posta yağmuru olmasın)
    q('UPDATE conversation_users SET notified_at=? WHERE conversation_id=? AND user_id=?', [time(), $cid, $uid]);
    mail_notify_pm($to, $from, ['id' => $cid, 'title' => (string)$conv['title']], $message, $reply);          // metin ALICININ dilinde üretilir, kategori 'pm' (app/lib/mail_tpl.php)
}
/**
 * Yeni özel konuşma açar (ilk mesajıyla); alıcılara bildirim + (izin verdilerse) e-posta gider. Uyarı formundaki «özel konuşma başlat» da bunu kullanır.
 * $to: alıcı kullanıcı satırları (gönderen hariç). Döner: [konuşma no, ilk mesaj no].
 */
function conv_start(array $from, array $to, string $title, string $message, bool $openInvite = false, bool $locked = false): array
{
    $now = time();
    $cid = insert('conversations', ['title' => $title, 'user_id' => $from['id'], 'username' => $from['username'], 'created_at' => $now, 'open_invite' => $openInvite ? 1 : 0, 'is_open' => $locked ? 0 : 1]);
    $mid = insert('conversation_messages', ['conversation_id' => $cid, 'user_id' => $from['id'], 'username' => $from['username'], 'created_at' => $now, 'message' => $message]);
    q('UPDATE conversations SET last_message_id=?, last_message_at=?, last_user_id=?, last_username=? WHERE id=?', [$mid, $now, $from['id'], $from['username'], $cid]);
    q('INSERT INTO conversation_users (conversation_id,user_id,last_read_at) VALUES (?,?,?)', [$cid, $from['id'], $now]);
    foreach ($to as $r) {
        if (!apply_filters('conversation_visible', true, $from, $r)) { q("INSERT INTO conversation_users (conversation_id,user_id,state,last_read_at) VALUES (?,?,'deleted_ignored',0)", [$cid, $r['id']]); continue; }     // kanca: false → alıcıya sessizce gösterilmez (üye temizliği: yıldırılan üye; «yok sayılan gönderen» ile aynı durum)
        q('INSERT INTO conversation_users (conversation_id,user_id,last_read_at) VALUES (?,?,0)', [$cid, $r['id']]);
        alert((int)$r['id'], 'pm', $from, 'conversation', $cid, $title, false);          // e-postayı pm_email gönderir (özetli, tekrarsız)
        q('UPDATE users SET convs_unread=convs_unread+1 WHERE id=?', [$r['id']]);
        pm_email($r, $from, ['id' => $cid, 'title' => $title], $message, false);
    }
    return [$cid, $mid];
}
/** Konuşma kenar çubuğundaki «katılımcılar» kutusunun içeriği (sayfada ve davet sonrası AJAX yanıtında aynı biçim; [data-pm-members] yerinde değiştirilir). */
function pm_members_html(array $c, array $me): string
{
    $rows = all("SELECT u.*, cu.state FROM conversation_users cu JOIN users u ON u.id=cu.user_id WHERE cu.conversation_id=? AND cu.state<>'deleted_ignored' ORDER BY (u.id=?) DESC, u.username", [$c['id'], $c['user_id']]);
    $h = '<div class="pm-side-b" data-pm-members><ul class="pm-people">';
    foreach ($rows as $r) {
        $t = user_title_for($r);
        $h .= '<li><a href="' . e(url_user($r)) . '">' . ui_avatar((int)$r['id'], (int)$r['avatar_ver'], (string)$r['username'], 'sm', 's') . '</a>'
            . '<span><a class="pn" href="' . e(url_user($r)) . '">' . e($r['username']) . '</a>' . ($t !== '' ? '<small>' . e($t) . '</small>' : '')
            . ($r['state'] === 'deleted' ? '<small>' . __e('konuşmadan ayrıldı') . '</small>' : '') . '</span></li>';
    }
    $h .= '</ul>';
    if ((int)$c['user_id'] === (int)$me['id'] || $c['open_invite'])
        $h .= '<form method="post" action="/mesajlar/' . (int)$c['id'] . '/davet/" class="pm-invite" data-ajax>' . csrf_field()
            . '<label for="pm-inv">' . __e('Başkalarını davet et') . '</label><div class="pm-inv-row"><input type="text" id="pm-inv" name="names" placeholder="' . __e('üye1, üye2…') . '" title="' . __e('Üye adı (virgülle ayırın)') . '" autocomplete="off" required><button class="btn sm">' . __e('Davet et') . '</button></div></form>';
    return $h . '</div>';
}
/** «Yıldız ver / kaldır» düğmesi (yıldız işleminden sonra yerinde değiştirilir). */
function pm_star_html(int $cid, bool $starred): string
{
    return '<form class="pm-act" method="post" action="/mesajlar/' . $cid . '/yildiz/" data-ajax data-pm-star>' . csrf_field()
        . '<button type="submit" class="' . ($starred ? 'on' : '') . '" title="' . ($starred ? __e('Yıldızı kaldır') : __e('Konuşmaya yıldız ver')) . '">' . ($starred ? '★ ' . __e('Yıldızı kaldır') : '☆ ' . __e('Yıldız ver')) . '</button></form>';
}

route('GET', '/mesajlar/', function () {
    $u = require_login(); $f = in_array(get('f'), ['okunmamis', 'yildizli'], true) ? get('f') : '';
    $where = "cu.user_id=? AND cu.state='active'" . ($f === 'yildizli' ? ' AND cu.starred=1' : '')
           . ($f === 'okunmamis' ? ' AND c.last_message_at>cu.last_read_at AND (c.last_user_id<>cu.user_id OR cu.last_read_at=0)' : '');
    $pg = paginate((int)val("SELECT COUNT(*) FROM conversation_users cu JOIN conversations c ON c.id=cu.conversation_id WHERE $where", [$u['id']]), 25, (int)get('sayfa', '1'));
    $convs = all("SELECT c.*, cu.last_read_at, cu.starred FROM conversation_users cu JOIN conversations c ON c.id=cu.conversation_id
        WHERE $where ORDER BY c.last_message_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$u['id']]);
    $people = []; $users = [];
    if ($convs) {
        $in = implode(',', array_map('intval', array_column($convs, 'id')));
        foreach (all("SELECT cu.conversation_id, u.id, u.username, u.avatar_ver FROM conversation_users cu JOIN users u ON u.id=cu.user_id WHERE cu.conversation_id IN ($in) AND cu.state<>'deleted_ignored' ORDER BY cu.conversation_id, u.username") as $r) $people[(int)$r['conversation_id']][] = $r;
        $ids = array_values(array_unique(array_merge(array_map('intval', array_column($convs, 'user_id')), array_map('intval', array_column($convs, 'last_user_id')))));
        foreach (all('SELECT id,username,avatar_ver FROM users WHERE id IN (' . implode(',', $ids) . ')') as $r) $users[(int)$r['id']] = $r;
    }
    render('conversations', compact('convs', 'pg', 'people', 'users', 'f') + ['title' => __('Özel mesajlar'), 'noindex' => true]);
});
route('GET', '/mesajlar/yeni/', function () {
    require_login(); require_perm('send_pm');
    render('conv_new', ['to' => get('kime'), 'subject' => '', 'message' => '', 'title' => __('Yeni mesaj'), 'noindex' => true]);
});
route('POST', '/mesajlar/yeni/', function () {
    csrf_check(); $u = require_login(); require_perm('send_pm'); flood_check($u);
    $names = array_values(array_filter(array_map('trim', explode(',', post('to')))));
    $subject = mb_substr(post('subject'), 0, 150); $msg = post('message');
    $rcpts = [];
    $again = function (string $err) use ($subject, $msg) { flash($err, 'err'); render('conv_new', ['to' => post('to'), 'subject' => $subject, 'message' => $msg, 'title' => __('Yeni mesaj'), 'noindex' => true]); };
    if (!is_mod() && !rate_limit('pm:' . (int)$u['id'], 6, 600)) { $again(__('Çok hızlı özel konuşma açıyorsunuz; birkaç dakika bekleyin.')); return; }      // 10 dakikada en çok 6 yeni konuşma (bildirim/e-posta yağmuru olmasın)
    foreach (array_slice($names, 0, 10) as $n) {
        $r = one('SELECT * FROM users WHERE username_lc=? AND state="valid"', [mb_strtolower($n)]);
        if (!$r) { $again(__('“{ad}” adlı üye bulunamadı.', ['ad' => $n])); return; }
        if ($r['id'] != $u['id'] && !privacy_allows($u, $r, 'priv_start_conversation')) { $again(__('“{ad}” üyesi yalnızca belirli kişilerden özel konuşma kabul ediyor.', ['ad' => $n])); return; }      // Hesap → Gizlilik
        if ($r['id'] != $u['id']) $rcpts[$r['id']] = $r;
    }
    if (!$rcpts || $subject === '' || mb_strlen($msg) < 2) { $again(__('Alıcı, konu ve mesaj gerekli.')); return; }
    if (mb_strlen($msg) > 60000) { $again(__('Mesaj çok uzun (en çok 60.000 karakter).')); return; }                 // özel mesajda da uzunluk sınırı (depolama / işlemci kötüye kullanımı)
    [$cid, $mid] = conv_start($u, array_values($rcpts), $subject, $msg, post('open_invite') === '1', post('conversation_locked') === '1');
    save_uploads(0, (int)$u['id'], $mid);
    flash(__('Mesaj gönderildi.')); redirect("/mesajlar/$cid/");
});
route('GET', '/mesajlar/(?<id>\d+)/', function (string $id) {
    $u = require_login(); $c = one('SELECT * FROM conversations WHERE id=?', [(int)$id]) ?: not_found();
    $cu = conv_member((int)$c['id'], (int)$u['id']); if (!$cu) forbid();
    $per = 20; $total = (int)val('SELECT COUNT(*) FROM conversation_messages WHERE conversation_id=?', [$c['id']]);
    $pages = max(1, (int)ceil($total / $per)); $page = get('sayfa') !== '' ? max(1, min($pages, (int)get('sayfa'))) : $pages;      // varsayılan: en yeni mesajların olduğu son sayfa
    $pg = paginate($total, $per, $page);
    $msgs = all("SELECT * FROM conversation_messages WHERE conversation_id=? ORDER BY id LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$c['id']]);
    $uids = array_values(array_unique(array_map('intval', array_column($msgs, 'user_id'))));
    $authors = $uids ? array_column(all('SELECT * FROM users WHERE id IN (' . implode(',', $uids) . ')'), null, 'id') : [];
    $groups = array_column(all('SELECT * FROM groups_'), null, 'id');
    $attach = []; if ($msgs) foreach (all('SELECT * FROM attachments WHERE conv_message_id IN (' . implode(',', array_map('intval', array_column($msgs, 'id'))) . ')') as $a) $attach[$a['conv_message_id']][] = $a;
    $message = '';                                                                                         // ?alinti=MESAJ_NO → yanıt kutusu alıntıyla açılır
    if (($qid = (int)get('alinti')) && ($qm = one('SELECT * FROM conversation_messages WHERE id=? AND conversation_id=?', [$qid, $c['id']]))) {
        $qt = BBCode::stripQuotes((string)$qm['message']);                                                   // doğrusal süre (iç içe [quote] yığını işlemciyi kilitleyemez)
        $message = '[quote="' . $qm['username'] . '"]' . trim((string)$qt) . "[/quote]\n";
    }
    $lastRead = (int)$cu['last_read_at'];
    $stats = ['replies' => (int)$c['reply_count'], 'people' => (int)val("SELECT COUNT(*) FROM conversation_users WHERE conversation_id=? AND state<>'deleted_ignored'", [$c['id']])];
    render('conversation', compact('c', 'msgs', 'authors', 'groups', 'attach', 'pg', 'cu', 'message', 'lastRead', 'stats') + ['title' => $c['title'], 'noindex' => true]);
    q('UPDATE conversation_users SET last_read_at=? WHERE conversation_id=? AND user_id=?', [time(), $c['id'], $u['id']]);
    q('UPDATE users SET convs_unread=? WHERE id=?', [conv_unread_total((int)$u['id']), $u['id']]);
});
route('POST', '/mesajlar/(?<id>\d+)/cevap/', function (string $id) {
    csrf_check(); $u = require_login(); require_perm('send_pm'); flood_check($u);
    if (!is_mod() && !rate_limit('pmr:' . (int)$u['id'], 30, 600)) { flash(__('Çok hızlı yanıt yazıyorsunuz; birkaç dakika bekleyin.'), 'err'); redirect('/mesajlar/' . (int)$id . '/'); }
    $c = one('SELECT * FROM conversations WHERE id=?', [(int)$id]) ?: not_found();
    if (!conv_member((int)$c['id'], (int)$u['id'])) forbid();
    if (!$c['is_open']) { flash(__('Bu konuşma kilitli; yanıt yazılamaz.'), 'err'); redirect("/mesajlar/$id/"); }
    $msg = post('message'); if (mb_strlen($msg) < 2 || mb_strlen($msg) > 60000) { flash(mb_strlen($msg) < 2 ? __('Mesaj çok kısa.') : __('Mesaj çok uzun (en çok 60.000 karakter).'), 'err'); redirect("/mesajlar/$id/"); }
    $now = time();
    $mid = insert('conversation_messages', ['conversation_id' => $c['id'], 'user_id' => $u['id'], 'username' => $u['username'], 'created_at' => $now, 'message' => $msg]);
    q('UPDATE conversations SET reply_count=reply_count+1, last_message_id=?, last_message_at=?, last_user_id=?, last_username=? WHERE id=?', [$mid, $now, $u['id'], $u['username'], $c['id']]);
    q('UPDATE conversation_users SET last_read_at=? WHERE conversation_id=? AND user_id=?', [$now, $c['id'], $u['id']]);
    foreach (all("SELECT u.* FROM conversation_users cu JOIN users u ON u.id=cu.user_id WHERE cu.conversation_id=? AND cu.user_id<>? AND cu.state<>'deleted_ignored'", [$c['id'], $u['id']]) as $r) {
        if (!apply_filters('conversation_visible', true, $u, $r)) continue;          // kanca: yıldırılan üyenin yanıtı alıcıyı sessizce atlar (okunmadı sayacı/bildirim/e-posta yok; üye temizliği)
        q("UPDATE conversation_users SET state='active' WHERE conversation_id=? AND user_id=?", [$c['id'], $r['id']]);
        alert((int)$r['id'], 'pm', $u, 'conversation', (int)$c['id'], $c['title'], false);
        q('UPDATE users SET convs_unread=convs_unread+1 WHERE id=?', [$r['id']]);
        pm_email($r, $u, $c, $msg, true);
    }
    save_uploads(0, (int)$u['id'], $mid);
    $last = max(1, (int)ceil(((int)val('SELECT COUNT(*) FROM conversation_messages WHERE conversation_id=?', [$c['id']])) / 20));
    redirect("/mesajlar/$id/" . ($last > 1 ? "?sayfa=$last" : '') . "#pm-$mid");
});
/** Konuşma işlemleri: yıldız · okunmadı say · konuşmadan ayrıl. form[data-ajax] ile yerinde çalışır (JSON); JavaScript yoksa düz POST + yönlendirme. */
$pmAct = function (string $act) {
    return function (string $id) use ($act) {
        x_csrf(); $u = x_login(); $c = one('SELECT * FROM conversations WHERE id=?', [(int)$id]) ?: x_missing();
        $cu = conv_member((int)$c['id'], (int)$u['id']); if (!$cu) x_deny();
        $data = []; $to = "/mesajlar/$id/";
        switch ($act) {
            case 'yildiz':
                $v = 1 - (int)$cu['starred']; q('UPDATE conversation_users SET starred=? WHERE conversation_id=? AND user_id=?', [$v, $c['id'], $u['id']]);
                $msg = $v ? __('Konuşmaya yıldız verildi.') : __('Yıldız kaldırıldı.'); $data = ['replace' => [['sel' => '[data-pm-star]', 'html' => pm_star_html((int)$c['id'], (bool)$v)]]]; break;
            case 'okunmadi':
                q('UPDATE conversation_users SET last_read_at=0 WHERE conversation_id=? AND user_id=?', [$c['id'], $u['id']]); $msg = __('Konuşma okunmadı olarak işaretlendi.'); break;
            default:
                q("UPDATE conversation_users SET state='deleted' WHERE conversation_id=? AND user_id=?", [$c['id'], $u['id']]); $msg = __('Konuşmadan ayrıldınız; listenizden kaldırıldı.');
                $to = '/mesajlar/'; $data = ['redirect' => $to];
        }
        q('UPDATE users SET convs_unread=? WHERE id=?', [conv_unread_total((int)$u['id']), $u['id']]);
        x_ok($msg, $data, $to);
    };
};
route('POST', '/mesajlar/(?<id>\d+)/yildiz/', $pmAct('yildiz'));
route('POST', '/mesajlar/(?<id>\d+)/okunmadi/', $pmAct('okunmadi'));
route('POST', '/mesajlar/(?<id>\d+)/sil/', $pmAct('ayril'));
route('POST', '/mesajlar/(?<id>\d+)/ayril/', $pmAct('ayril'));
route('POST', '/mesajlar/(?<id>\d+)/davet/', function (string $id) {
    x_csrf(); $u = x_login(); if (!can('send_pm')) x_deny(); $c = one('SELECT * FROM conversations WHERE id=?', [(int)$id]) ?: x_missing();
    if (!conv_member((int)$c['id'], (int)$u['id'])) x_deny();
    if ((int)$c['user_id'] !== (int)$u['id'] && !$c['open_invite']) x_deny(__('Bu konuşmaya yalnızca konuşmayı başlatan kişi davet ekleyebilir.'));
    if (!is_mod() && !rate_limit('pmdavet:' . (int)$u['id'], 30, 600)) x_fail(__('Çok hızlı davet ediyorsunuz; birkaç dakika bekleyin.'), 429, "/mesajlar/$id/");
    $names = array_values(array_filter(array_map('trim', explode(',', post('names')))));
    $have = (int)val("SELECT COUNT(*) FROM conversation_users WHERE conversation_id=? AND state<>'deleted_ignored'", [$c['id']]); $added = []; $errs = [];
    foreach (array_slice($names, 0, 10) as $n) {
        $r = one('SELECT * FROM users WHERE username_lc=? AND state="valid"', [mb_strtolower($n)]);
        if (!$r) { $errs[] = __('“{ad}” adlı üye bulunamadı.', ['ad' => $n]); continue; }
        if (conv_member((int)$c['id'], (int)$r['id'])) { $errs[] = __('“{ad}” zaten bu konuşmada.', ['ad' => $n]); continue; }
        if ((int)$r['id'] !== (int)$u['id'] && !privacy_allows($u, $r, 'priv_start_conversation')) { $errs[] = __('“{ad}” üyesi yalnızca belirli kişilerden özel konuşma kabul ediyor.', ['ad' => $n]); continue; }      // Hesap → Gizlilik: davetle de atlatılamaz
        if ($have + count($added) >= 20) { $errs[] = __('Bir konuşmada en fazla 20 katılımcı olabilir.'); break; }
        q("REPLACE INTO conversation_users (conversation_id,user_id,state,last_read_at,starred,notified_at) VALUES (?,?,'active',0,0,0)", [$c['id'], $r['id']]);
        alert((int)$r['id'], 'pm', $u, 'conversation', (int)$c['id'], $c['title'], false);
        q('UPDATE users SET convs_unread=convs_unread+1 WHERE id=?', [$r['id']]);
        pm_email($r, $u, $c, __in(lang_of_user((int)$r['id']), fn() => __('Sizi bu konuşmaya davet etti.')), false);          // e-postadaki özet ALICININ dilinde
        $added[] = $r;
    }
    if (!$added) x_fail($errs ? implode(' ', $errs) : __('Davet edilecek üyenin adını yazın.'), 422, "/mesajlar/$id/");
    $msg = __n('{n} kişi konuşmaya davet edildi.', '{n} kişi konuşmaya davet edildi.', count($added)) . ($errs ? ' ' . implode(' ', $errs) : '');
    x_ok($msg, x_lazy(fn() => ['replace' => [['sel' => '[data-pm-members]', 'html' => pm_members_html($c, $u)]]]), "/mesajlar/$id/");
});

// ---------------------------------------------------------------- parola sıfırlama
route('GET', '/parola-sifirla/', function () { render('reset', ['sent' => false, 'title' => __('Parola sıfırla'), 'noindex' => true]); });
route('POST', '/parola-sifirla/', function () {
    csrf_check();
    if (!rate_limit('sifirla:' . ip_key(), 5, 3600)) too_many();
    if (($ce = captcha_check('reset')) !== null) { flash($ce, 'err'); redirect('/parola-sifirla/'); }
    $email = mb_strtolower(post('email'));
    // aynı adrese e-posta yağdırma koruması: kota (e-posta + istek adresi) başınadır; başkası kotayı tüketip gerçek sahibin isteğini engelleyemez. Yanıt değişmez.
    $u = rate_limit('sifirla-e:' . $email . '|' . ip_key(), 3, 3600) ? one('SELECT * FROM users WHERE email=? AND state="valid" ORDER BY id LIMIT 1', [$email]) : null;
    if ($u && (int)val('SELECT COUNT(*) FROM password_resets WHERE user_id=? AND expires_at>?', [$u['id'], time()]) < 3) {
        $tok = bin2hex(random_bytes(24));
        q('INSERT INTO password_resets (token_hash,user_id,expires_at) VALUES (?,?,?)', [hash('sha256', $tok), $u['id'], time() + 3600]);
        [$mailSubject, $mailBody] = __in(lang_of_user((int)$u['id']), fn() => [__('Parola sıfırlama') . ' — ' . setting('board_title'),            // e-posta ALICININ dilinde
            __('Merhaba {ad},', ['ad' => (string)$u['username']]) . "\n\n" . __('Parolanızı sıfırlamak için 1 saat içinde şu bağlantıya tıklayın:') . "\n" . site_url() . '/parola-sifirla/' . $tok . "/\n\n" . __('Bu isteği siz yapmadıysanız bu e-postayı yok sayın.')]);
        queue_mail((string)$u['email'], (string)$u['username'], $mailSubject, $mailBody, ['category' => 'reset', 'user_id' => (int)$u['id']]);
        // e-posta burada GÖNDERİLMEZ (eşzamanlı SMTP yalnızca kayıtlı adreslerde gecikme yaratır = hesap var/yok sızıntısı); kuyruktan cron'daki mail_worker gönderir
    }
    render('reset', ['sent' => true, 'title' => __('Parola sıfırla'), 'noindex' => true]);   // hesap var/yok bilgisi sızdırılmaz
});
route('GET', '/parola-sifirla/(?<tok>[a-f0-9]{48})/', function (string $tok) {
    $r = one('SELECT * FROM password_resets WHERE token_hash=? AND expires_at>?', [hash('sha256', $tok), time()]) ?: not_found(__('Bağlantı geçersiz veya süresi dolmuş.'));
    render('reset_set', ['tok' => $tok, 'title' => __('Yeni parola'), 'noindex' => true]);
});
route('POST', '/parola-sifirla/(?<tok>[a-f0-9]{48})/', function (string $tok) {
    csrf_check();
    $r = one('SELECT * FROM password_resets WHERE token_hash=? AND expires_at>?', [hash('sha256', $tok), time()]) ?: not_found(__('Bağlantı geçersiz veya süresi dolmuş.'));
    $pw = (string)($_POST['password'] ?? '');
    $pwMin = max(6, (int)setting('password_min', '8'));
    if (mb_strlen($pw) < $pwMin) { flash(__('Parola en az {n} karakter olmalı.', ['n' => $pwMin]), 'err'); redirect("/parola-sifirla/$tok/"); }
    if (strlen($pw) > 1024) { flash(__('Parola en çok 1024 karakter olabilir.'), 'err'); redirect("/parola-sifirla/$tok/"); }
    q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($pw, PASSWORD_BCRYPT), $r['user_id']]);
    q('DELETE FROM password_resets WHERE user_id=?', [$r['user_id']]);
    session_revoke_all((int)$r['user_id']);               // sıfırlama: tüm eski oturumlar (saldırganın açtığı dahil) kapanır
    flash(__('Parolanız güncellendi. Şimdi giriş yapabilirsiniz.')); redirect('/giris/');
});
