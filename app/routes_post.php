<?php
declare(strict_types=1);
/** Yazma tarafı: konu/yanıt/düzenleme/silme, tepkiler, anket, izleme, yer imi, şikâyet, moderasyon, takip, profil mesajı. */

// ---------------------------------------------------------------- sayaçlar
function recount_thread(int $tid): void
{
    db()->exec('SET @p=-1');
    q("UPDATE posts SET position=(@p:=@p+1) WHERE thread_id=? AND state='visible' ORDER BY id", [$tid]);
    $stat = one("SELECT COUNT(*) c, MIN(id) f, MAX(id) l FROM posts WHERE thread_id=? AND state='visible'", [$tid]);
    $c = (int)$stat['c'];
    if ($c === 0) { q("UPDATE threads SET reply_count=0 WHERE id=?", [$tid]); return; }
    $last = one('SELECT id,user_id,username,created_at FROM posts WHERE id=?', [$stat['l']]);
    q('UPDATE threads SET reply_count=?, first_post_id=?, last_post_id=?, last_post_at=?, last_user_id=?, last_username=? WHERE id=?',
      [$c - 1, $stat['f'], $last['id'], $last['created_at'], $last['user_id'], $last['username'], $tid]);
}
function recount_node(int $nid): void
{
    $c = one("SELECT COUNT(*) tc, COALESCE(SUM(reply_count+1),0) pc FROM threads WHERE node_id=? AND state='visible'", [$nid]);
    $l = one("SELECT id,title,last_post_id,last_post_at,last_user_id,last_username FROM threads WHERE node_id=? AND state='visible' ORDER BY last_post_at DESC LIMIT 1", [$nid]);
    q('UPDATE nodes SET thread_count=?, post_count=?, last_post_id=?, last_thread_id=?, last_thread_title=?, last_post_at=?, last_user_id=?, last_username=? WHERE id=?',
      [$c['tc'], $c['pc'], $l['last_post_id'] ?? 0, $l['id'] ?? 0, $l['title'] ?? '', $l['last_post_at'] ?? 0, $l['last_user_id'] ?? 0, $l['last_username'] ?? '', $nid]);
}
function recount_user(int $uid): void
{
    q("UPDATE users SET message_count=(SELECT COUNT(*) FROM posts WHERE user_id=? AND state='visible') WHERE id=?", [$uid, $uid]);
    if (function_exists('rewards_check')) rewards_check($uid);          // yeni kupa / ödül puanı / grup terfisi
}
function alert(int $to, string $type, array $from, string $ctype, int $cid, string $extra = '', bool $email = true): void
{
    if ($to === 0 || $to === (int)($from['id'] ?? 0)) return;
    if (!apply_filters('alert_allowed', true, $to, $type, $from)) return;          // kanca: false → bildirim/e-posta üretilmez (üye temizliği: yıldırılan üyenin eylemleri)
    if (val('SELECT 1 FROM ignores WHERE user_id=? AND ignored_user_id=?', [$to, $from['id'] ?? 0])) return;
    if (!function_exists('alert_wanted') || alert_wanted($to, $type)) {          // Hesap → Tercihler: üye bu SİTE İÇİ bildirim türünü kapatmış olabilir (e-posta ayrı karar)
        insert('alerts', ['user_id' => $to, 'from_user_id' => $from['id'] ?? 0, 'from_username' => $from['username'] ?? '', 'type' => $type,
            'content_type' => $ctype, 'content_id' => $cid, 'extra' => mb_substr($extra, 0, 250), 'created_at' => time()]);
        q('UPDATE users SET alerts_unread=alerts_unread+1 WHERE id=?', [$to]);
    }
    // e-posta bildirimi (yanıt / alıntı / özel mesaj): metin ALICININ dilinde üretilir, yanıtlar toplulaştırılır, sıklık sınırları uygulanır (üye izin verdiyse kuyruğa yazılır → app/lib/mail_tpl.php)
    if ($email && in_array($type, ['reply', 'quote', 'pm'], true)) mail_notify_alert($to, $type, $from, $ctype, $cid, $extra);
}

// ---------------------------------------------------------------- dosya yükleme
/** Resmi GD ile yeniden kodlar: EXIF/gizli veri ve "resim görünümlü kod" (polyglot) temizlenir. */
function reencode_image(string $src, string $mime, string $dest): bool
{
    if (!function_exists('imagecreatefromstring')) return false;
    $img = @imagecreatefromstring((string)file_get_contents($src)); if (!$img) return false;
    $ok = false;
    switch ($mime) {
        case 'image/jpeg': $ok = imagejpeg($img, $dest, 88); break;
        case 'image/png': imagealphablending($img, false); imagesavealpha($img, true); $ok = imagepng($img, $dest, 6); break;
        case 'image/webp': $ok = function_exists('imagewebp') ? imagewebp($img, $dest, 88) : false; break;
        case 'image/gif': $ok = imagegif($img, $dest); break;
    }
    imagedestroy($img); return $ok;
}
/** Dosyanın ilk/son bölümünde sunucu tarafı kod ya da betik var mı? (resim/PDF/Office dışı metin türlerinde de uygulanır) */
function upload_looks_malicious(string $path): bool
{
    $fh = fopen($path, 'rb'); if (!$fh) return true; $head = (string)fread($fh, 4096); fseek($fh, max(0, filesize($path) - 4096)); $tail = (string)fread($fh, 4096); fclose($fh);
    return (bool)preg_match('~<\?php|<\?=|<script\b|#!/(bin|usr)/|<%@|eval\s*\(\s*base64_decode~i', $head . $tail);
}
/** fileinfo eklentisi olmayan sunucular için uzantıdan MIME türü (yükleme zaten izinli uzantı listesiyle sınırlıdır). */
function mime_by_ext(string $ext): string
{
    return ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'zip' => 'application/zip', 'rar' => 'application/vnd.rar', 'txt' => 'text/plain'][strtolower($ext)] ?? 'application/octet-stream';
}
function save_uploads(int $postId, int $userId, int $convMsgId = 0): int
{
    if (empty($_FILES['files']['name'][0])) return 0;
    if (!can('upload') && !is_mod()) { flash(__('Dosya yükleme izniniz yok.'), 'err'); return 0; }
    $room = max(0, (int)setting('attach_per_post', '10') - ($postId ? (int)val('SELECT COUNT(*) FROM attachments WHERE post_id=?', [$postId]) : 0));
    if ($room === 0) { flash(__('Bu mesaja daha fazla dosya eklenemez.'), 'err'); return 0; }
    $allowed = array_map('trim', explode(',', strtolower(setting('attach_exts', 'pdf,jpg,png'))));
    $max = (int)setting('max_attach_mb', '10') * 1048576;
    $dir = cfg('storage') . '/attachments'; @mkdir($dir, 0775, true);
    $saved = 0; $fi = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;   // fileinfo eklentisi yoksa uzantıdan tahmin edilir
    foreach ($_FILES['files']['name'] as $i => $name) {
        if ($saved >= $room) { flash(__n('Mesaj başına en çok {n} dosya eklenebilir; fazlası alınmadı.', 'Mesaj başına en çok {n} dosya eklenebilir; fazlası alınmadı.', (int)setting('attach_per_post', '10')), 'err'); break; }
        if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) continue;
        $tmp = $_FILES['files']['tmp_name'][$i]; $size = (int)$_FILES['files']['size'][$i];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) { flash(__('“{ad}” türü desteklenmiyor.', ['ad' => $name]), 'err'); continue; }
        if ($size > $max) { flash(__('“{ad}” çok büyük (en fazla {n} MB).', ['ad' => $name, 'n' => setting('max_attach_mb', '10')]), 'err'); continue; }
        $mime = attach_clean_mime(($fi ? $fi->file($tmp) : '') ?: mime_by_ext($ext), $ext); $w = $h = 0;          // svg/html/xml gibi çalışabilir türler octet-stream olarak saklanır
        if (!apply_filters('upload_allowed', true, $name, $mime)) { flash(__('“{ad}” eklenti tarafından reddedildi.', ['ad' => $name]), 'err'); continue; }
        if (in_array($ext, ['php', 'phtml', 'phar', 'php5', 'html', 'htm', 'js', 'svg', 'exe', 'sh', 'bat', 'htaccess'], true)) { flash(__('“{ad}” güvenlik nedeniyle yüklenemez.', ['ad' => $name]), 'err'); continue; }
        $stored = 'attachments/u' . time() . '-' . bin2hex(random_bytes(8)) . '.data'; $dest = cfg('storage') . '/' . $stored;
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $info = @getimagesize($tmp);
            if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) { flash(__('“{ad}” geçerli bir resim değil.', ['ad' => $name]), 'err'); continue; }
            if ($info[0] * $info[1] > 30000000) { flash(__('“{ad}” çok büyük (en çok 30 megapiksel).', ['ad' => $name]), 'err'); continue; }                    // sıkıştırma bombası: yeniden kodlamadan önce bellek tüketimini engelle
            [$w, $h] = $info; $mime = $info['mime'];
            if (!reencode_image($tmp, $mime, $dest)) { flash(__('“{ad}” işlenemedi.', ['ad' => $name]), 'err'); continue; }
            $size = (int)filesize($dest);
        } else {
            if (upload_looks_malicious($tmp)) { flash(__('“{ad}” zararlı içerik şüphesiyle reddedildi.', ['ad' => $name]), 'err'); continue; }
            if (!move_uploaded_file($tmp, $dest)) continue;
        }
        insert('attachments', ['post_id' => $postId, 'conv_message_id' => $convMsgId, 'user_id' => $userId,
            'filename' => mb_substr(basename($name), 0, 200), 'file_size' => $size, 'mime' => $mime, 'stored_path' => $stored,
            'width' => $w, 'height' => $h, 'created_at' => time()]);
        $saved++;
    }
    if ($postId && $saved) q('UPDATE posts SET attach_count=(SELECT COUNT(*) FROM attachments WHERE post_id=?) WHERE id=?', [$postId, $postId]);
    return $saved;
}

// ---------------------------------------------------------------- mesaj oluşturma
function flood_check(array $u): void
{
    if (is_mod() || can('no_flood')) return;
    $last = (int)val('SELECT MAX(created_at) FROM posts WHERE user_id=?', [$u['id']]);
    $wait = (int)setting('flood_seconds', '10') - (time() - $last);
    if ($wait > 0) { flash(__('Çok hızlı mesaj gönderiyorsunuz. {n} sn bekleyin.', ['n' => $wait]), 'err'); redirect(safe_path((string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? '/'), PHP_URL_PATH) ?: '/'))); }       // Referer başka siteye yönlendirme (açık yönlendirme) olamaz
}
/** Ayarlara göre mesaj denetimi (en kısa uzunluk, bağlantı izni). Sorun varsa kullanıcıya gösterilecek metni döner. */
function message_problem(string $msg, int $min = 0): ?string
{
    $min = $min ?: max(1, (int)setting('min_post_length', '2'));
    if (mb_strlen(trim($msg)) < $min) return __n('Mesaj en az {n} karakter olmalı.', 'Mesaj en az {n} karakter olmalı.', $min);
    if (mb_strlen($msg) > 60000) return __('Mesaj çok uzun.');
    if (!is_mod() && !can('post_links') && preg_match('~(https?://|www\.)\S+~i', $msg)) return __('Hesabınızın mesajlarda bağlantı paylaşma izni yok.');
    return null;
}
/** Üye bu mesajı düzenleyebilir mi? (moderatör her zaman; üye: izin + süre sınırı) */
function edit_allowed(array $u, array $p): bool
{
    if (is_mod()) return true;
    if ((int)$p['user_id'] !== (int)$u['id'] || !can('edit_own')) return false;
    $lim = (int)setting('edit_time_limit', '0');
    return $lim === 0 || time() - (int)$p['created_at'] <= $lim * 60;
}
function create_post(array $t, array $u, string $message): int
{
    $moderate = (!is_mod()) && !can('no_moderation') && ((int)val('SELECT moderate_replies FROM nodes WHERE id=?', [$t['node_id']]) === 1);
    $moderate = (bool)apply_filters('post_moderate', $moderate, $t, $u);            // kanca: true → mesaj onay kuyruğuna düşer (üye temizliği: yıldırılan üye)
    $pid = insert('posts', ['thread_id' => $t['id'], 'user_id' => $u['id'], 'username' => $u['username'], 'created_at' => time(),
        'message' => $message, 'state' => $moderate ? 'moderated' : 'visible', 'ip' => setting('hide_ip_posts') === '1' ? '' : client_ip()]);   // «Mesajlarda IP adresini kaydetme» ayarına uyulur
    if (!$moderate) {
        recount_thread((int)$t['id']); recount_node((int)$t['node_id']); recount_user((int)$u['id']);
        // izleyenlere bildirim
        foreach (all('SELECT user_id,email_notify FROM thread_watch WHERE thread_id=?', [$t['id']]) as $w) alert((int)$w['user_id'], 'reply', $u, 'post', $pid, $t['title'], (bool)$w['email_notify']);
        // alıntılananlara bildirim
        if (preg_match_all('~\[quote="[^"]*?post:\s*(\d+)~i', $message, $m)) {
            foreach (array_unique($m[1]) as $qp) { $owner = (int)val('SELECT user_id FROM posts WHERE id=?', [(int)$qp]); alert($owner, 'quote', $u, 'post', $pid, $t['title']); }
        }
    }
    do_action('post_created', $pid, $t, $u);
    return $pid;
}

// ---------------------------------------------------------------- yeni konu
route('GET', '/yeni-konu/(?<nid>\d+)/', function (string $nid) {
    require_login(); require_perm('post_thread');
    $node = node_get((int)$nid);
    if (!$node || $node['type'] !== 'forum' || !$node['allow_posting']) not_found(__('Bu foruma konu açılamaz.'));
    $prefixes = all('SELECT * FROM prefixes ORDER BY display_order,id');
    $must = (int)$node['require_prefix'] === 1 && type_prefixes();
    if ($must && !is_mod()) $prefixes = array_values(type_prefixes());               // üye yalnız konu türü etiketlerinden seçer; moderatör hepsini görür
    $keep = $_SESSION['compose_keep'] ?? null; unset($_SESSION['compose_keep']); if (!$keep || $keep['n'] !== (int)$node['id']) $keep = ['t' => '', 'm' => ''];      // eksik etiket yüzünden yazılan metin kaybolmasın
    render('compose', ['mode' => 'thread', 'node' => $node, 'prefixes' => $prefixes, 'mustPrefix' => $must, 'prefix_id' => (int)get('etiket'), 'title_v' => $keep['t'], 'message' => $keep['m'], 'title' => __('Yeni konu — {ad}', ['ad' => $node['title']]), 'noindex' => true]);
});
route('POST', '/yeni-konu/(?<nid>\d+)/', function (string $nid) {
    csrf_check(); $u = require_login(); require_perm('post_thread'); flood_check($u);
    $node = node_get((int)$nid);
    if (!$node || $node['type'] !== 'forum' || !$node['allow_posting']) not_found();
    $title = mb_substr(post('title'), 0, 150); $msg = post('message');
    if (mb_strlen($title) < 5 || mb_strlen($msg) < 5) { flash(__('Başlık ve mesaj en az 5 karakter olmalı.'), 'err'); redirect('/yeni-konu/' . (int)$nid . '/'); }
    if ($pr = message_problem($msg)) { flash($pr, 'err'); redirect('/yeni-konu/' . (int)$nid . '/'); }
    $prefix = (int)post('prefix_id');
    if ($prefix && !val('SELECT 1 FROM prefixes WHERE id=?', [$prefix])) $prefix = 0;
    if (!is_mod() && ($types = type_prefixes())) {                                    // tür etiketi ayarlıysa üye bunların dışında etiket seçemez
        if ((int)$node['require_prefix'] === 1) { if (!isset($types[$prefix])) { flash(__('Lütfen konu türünü seçin.'), 'err'); $_SESSION['compose_keep'] = ['n' => (int)$node['id'], 't' => $title, 'm' => $msg]; redirect('/yeni-konu/' . (int)$nid . '/'); } }
        elseif ($prefix && !isset($types[$prefix])) $prefix = 0;
    }
    $moderate = !is_mod() && !can('no_moderation') && (int)$node['moderate_threads'] === 1;
    $moderate = (bool)apply_filters('thread_moderate', $moderate, $node, $u);          // kanca: true → konu onay kuyruğuna düşer (üye temizliği: yıldırılan üye)
    $tid = insert('threads', ['node_id' => $node['id'], 'title' => $title, 'user_id' => $u['id'], 'username' => $u['username'],
        'created_at' => time(), 'prefix_id' => $prefix, 'state' => $moderate ? 'moderated' : 'visible']);
    $pid = insert('posts', ['thread_id' => $tid, 'user_id' => $u['id'], 'username' => $u['username'], 'created_at' => time(),
        'message' => $msg, 'state' => 'visible', 'ip' => setting('hide_ip_posts') === '1' ? '' : client_ip()]);
    save_uploads($pid, (int)$u['id']);
    // anket
    $pq = mb_substr(post('poll_q'), 0, 200); $opts = array_values(array_filter(array_map('trim', preg_split('~\R~', post('poll_opts')))));
    if ($pq !== '' && count($opts) >= 2 && can('create_poll')) {
        $plid = insert('polls', ['thread_id' => $tid, 'question' => $pq, 'max_votes' => post('poll_multi') === '1' ? 0 : 1]);
        foreach (array_slice($opts, 0, 20) as $i => $o) insert('poll_options', ['poll_id' => $plid, 'text' => mb_substr($o, 0, 200), 'display_order' => $i]);
    }
    recount_thread($tid); recount_node((int)$node['id']); recount_user((int)$u['id']);
    do_action('thread_created', $tid, $node, $u);
    autowatch_apply($u, (int)$tid, 'create');          // Hesap → Tercihler → «Oluşturduğum konuları otomatik takip et» (routes_x_hesap.php)
    flash($moderate ? __('Konunuz moderatör onayına gönderildi.') : __('Konu oluşturuldu.'));
    redirect(url_thread(['id' => $tid, 'title' => $title]));
});

// ---------------------------------------------------------------- yanıt
route('GET', '/threads/(?<id>\d+)/cevap/', function (string $id) {
    require_login(); require_perm('reply');
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: not_found();
    if ($t['state'] !== 'visible' && !is_mod() && !($t['state'] === 'moderated' && (int)$t['user_id'] === (int)$u['id'])) not_found();       // silinmiş / onay bekleyen konunun içeriği (alıntı ucu dahil) başkasına açılmaz
    if (!$t['is_open'] && !is_mod()) forbid();
    $msg = '';
    if (get('alinti') !== '') $msg = x_quote_text((int)$t['id'], explode(',', get('alinti')));       // tek (alinti=12) ya da çoklu alıntı (alinti=12,13,15) — routes_x_moderasyon.php
    render('compose', ['mode' => 'reply', 't' => $t, 'node' => node_get((int)$t['node_id']), 'message' => $msg, 'title' => __('Yanıt — {ad}', ['ad' => $t['title']]), 'noindex' => true]);
});
route('POST', '/threads/(?<id>\d+)/cevap/', function (string $id) {
    csrf_check(); $u = require_login(); require_perm('reply'); flood_check($u);
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: not_found();
    if ((!$t['is_open'] && !is_mod()) || $t['state'] === 'deleted') forbid();
    $msg = post('message');
    if ($pr = message_problem($msg)) { flash($pr, 'err'); redirect(url_thread($t)); }
    $pid = create_post($t, $u, $msg);
    save_uploads($pid, (int)$u['id']);
    autowatch_apply($u, (int)$t['id'], 'reply');       // Hesap → Tercihler → «Yanıt yazdığım konuları otomatik takip et» (routes_x_hesap.php)
    $state = val('SELECT state FROM posts WHERE id=?', [$pid]);
    flash($state === 'moderated' ? __('Mesajınız moderatör onayına gönderildi.') : __('Yanıtınız eklendi.'));
    $r = thread_page_for($pid); redirect(url_thread($t, $r['page'] ?? 1) . '#post-' . $pid);
});

// ---------------------------------------------------------------- düzenleme / silme
route('GET', '/posts/(?<id>\d+)/duzenle/', function (string $id) {
    $u = x_dlg_user(); $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_dlg_missing();
    if (!edit_allowed($u, $p)) x_dlg_deny();
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]);
    $first = (int)$t['first_post_id'] === (int)$p['id'];
    if (is_overlay()) { header('Cache-Control: no-store'); render('x_quickedit', ['p' => $p, 'message' => $p['message'], 'first' => $first], false); return; }      // hızlı düzenleme: mesaj gövdesinde yerinde editör (modal.js); JavaScript yoksa tam sayfa
    render('compose', ['mode' => 'edit', 't' => $t, 'node' => node_get((int)$t['node_id']), 'message' => $p['message'], 'title_v' => $t['title'], 'prefix_id' => $t['prefix_id'],
        'firstPost' => $first, 'prefixes' => $first ? all('SELECT * FROM prefixes ORDER BY display_order,id') : [], 'title' => __('Düzenle'), 'noindex' => true]);
});
route('POST', '/posts/(?<id>\d+)/duzenle/', function (string $id) {
    x_csrf(); $u = x_login(); $p = one('SELECT * FROM posts WHERE id=?', [(int)$id]) ?: x_missing(__('Mesaj bulunamadı.'));
    if (!edit_allowed($u, $p)) x_deny();
    $msg = post('message'); if ($pr = message_problem($msg)) x_fail($pr, 422, "/posts/$id/duzenle/");
    $t = one('SELECT * FROM threads WHERE id=?', [$p['thread_id']]); $why = mb_substr(post('edit_reason'), 0, 255);
    if ($msg !== $p['message']) {
        insert('edit_history', ['post_id' => $p['id'], 'user_id' => $u['id'], 'old_message' => $p['message'], 'edited_at' => time(), 'reason' => $why]);
        q('UPDATE posts SET message=?, edited_at=?, edit_count=edit_count+1, edit_reason=? WHERE id=?', [$msg, time(), $why, $p['id']]);
    }
    if ((int)$t['first_post_id'] === (int)$p['id'] && post('title') !== '') {
        $px = (int)post('prefix_id'); if ($px && !val('SELECT 1 FROM prefixes WHERE id=?', [$px])) $px = 0;
        q('UPDATE threads SET title=?, prefix_id=? WHERE id=?', [mb_substr(post('title'), 0, 150), $px, $t['id']]);
        recount_node((int)$t['node_id']); $t['title'] = post('title');
    }
    save_uploads((int)$p['id'], (int)$p['user_id']);
    if ($p['user_id'] != $u['id']) mod_log('post_edit', 'post', (int)$p['id'], x_log_detail((string)$t['title'], $why));
    $r = thread_page_for((int)$p['id']);
    x_ok(__('Mesaj güncellendi.'), x_json() ? ['replace' => [['sel' => '#post-' . (int)$p['id'], 'html' => x_post_html((int)$p['id'])]], 'regions' => x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$t['id']]) ?: $t, ['head'])] : [], url_thread($t, $r['page'] ?? 1) . '#post-' . $p['id']);
});
// (mesaj silme / geri yükleme: routes_x_moderasyon.php — silme penceresi, yumuşak/kalıcı silme, bildirim)

// ---------------------------------------------------------------- konu moderasyonu (sabitle · kilitle · onayla; konuyu sil / taşı / düzenle: routes_x_moderasyon.php)
$threadMod = function (string $act) {
    return function (string $id) use ($act) {
        x_csrf(); x_login();
        $cap = ['sabit' => 'mod_stick', 'onayla' => 'mod_approve'][$act] ?? null;          // sabitle/onayla: grup izniyle de olur; kilit yalnızca moderatör
        if (!($cap ? mod_can($cap) : is_mod())) x_deny();
        $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_missing(__('Konu bulunamadı.'));
        switch ($act) {
            case 'sabit': q('UPDATE threads SET sticky=1-sticky WHERE id=?', [$t['id']]); $msg = $t['sticky'] ? __('Konunun sabitlemesi kaldırıldı.') : __('Konu sabitlendi.'); break;
            case 'kilit': q('UPDATE threads SET is_open=1-is_open WHERE id=?', [$t['id']]); $msg = $t['is_open'] ? __('Konu kilitlendi.') : __('Konunun kilidi açıldı.'); break;
            case 'onayla': q("UPDATE threads SET state='visible' WHERE id=?" . (is_mod() ? '' : " AND state='moderated'"), [$t['id']]); recount_node((int)$t['node_id']); $msg = __('Konu onaylandı.'); break;
        }
        mod_log('thread_' . $act, 'thread', (int)$t['id'], $t['title']);
        x_ok($msg, x_json() ? ['regions' => x_thread_regions(one('SELECT * FROM threads WHERE id=?', [$t['id']]) ?: $t)] : [], url_thread($t));
    };
};
foreach (['sabit', 'kilit', 'onayla'] as $act) route('POST', '/threads/(?<id>\d+)/' . $act . '/', $threadMod($act));

// ---------------------------------------------------------------- tepkiler (AJAX + form)
route('POST', '/posts/(?<id>\d+)/tepki', function (string $id) {
    x_csrf(); $u = x_login(); header('Content-Type: application/json');
    if (!can('react')) { $m = __('Tepki verme izniniz yok.'); echo json_encode(['ok' => false, 'msg' => $m, 'error' => $m]); return; }
    $p = one("SELECT * FROM posts WHERE id=? AND state='visible'", [(int)$id]) ?: x_missing(__('Mesaj bulunamadı.'));
    $rid = (int)post('reaction_id', '1');
    $type = one('SELECT * FROM reaction_types WHERE id=?', [$rid]) ?: x_missing(__('Tepki türü bulunamadı.'));
    if ($p['user_id'] == $u['id']) { $m = __('Kendi mesajınıza tepki veremezsiniz.'); echo json_encode(['ok' => false, 'msg' => $m, 'error' => $m]); return; }
    $old = one('SELECT * FROM reactions WHERE post_id=? AND user_id=?', [$p['id'], $u['id']]);
    if ($old && (int)$old['reaction_id'] === $rid) { q('DELETE FROM reactions WHERE id=?', [$old['id']]); }
    else {
        if ($old) q('DELETE FROM reactions WHERE id=?', [$old['id']]);
        insert('reactions', ['post_id' => $p['id'], 'user_id' => $u['id'], 'reaction_id' => $rid, 'content_user_id' => $p['user_id'], 'created_at' => time()]);
        alert((int)$p['user_id'], 'reaction', $u, 'post', (int)$p['id'], $type['emoji'] . ' ' . $type['title']);
    }
    $score = (int)val('SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.post_id=?', [$p['id']]);
    q('UPDATE posts SET reaction_score=? WHERE id=?', [$score, $p['id']]);
    q('UPDATE users SET reaction_score=(SELECT COALESCE(SUM(rt.score),0) FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.content_user_id=?) WHERE id=?', [$p['user_id'], $p['user_id']]);
    if (function_exists('rewards_check')) rewards_check((int)$p['user_id']);          // alınan tepki puanı kupa/ünvan ölçütüdür
    // yerinde güncelleme için: düğme yazısı + tepki özeti (sayfa yenilenmez)
    $mine = one('SELECT rt.* FROM reactions r JOIN reaction_types rt ON rt.id=r.reaction_id WHERE r.post_id=? AND r.user_id=?', [$p['id'], $u['id']]);
    echo json_encode(['ok' => true, 'mine' => $mine ? (int)$mine['id'] : 0, 'label' => x_react_label($mine), 'bar' => x_react_bar(x_react_summary((int)$p['id']), x_rtypes())], JSON_UNESCAPED_UNICODE);
});

// ---------------------------------------------------------------- anket oyu
route('POST', '/threads/(?<id>\d+)/oy/', function (string $id) {
    csrf_check(); $u = require_login(); require_perm('vote_poll');
    $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: not_found();
    if ($t['state'] !== 'visible') not_found();                                      // silinmiş / onay bekleyen konuya oy verilmez
    $pl = one('SELECT * FROM polls WHERE thread_id=?', [$t['id']]) ?: not_found();
    if ($pl['close_at'] && $pl['close_at'] < time()) { flash(__('Anket kapandı.'), 'err'); redirect(url_thread($t)); }
    $opts = array_unique(array_map('intval', (array)($_POST['opt'] ?? [])));
    if (!$opts) { flash(__('Bir seçenek seçin.'), 'err'); redirect(url_thread($t)); }
    if ($pl['max_votes'] > 0) $opts = array_slice($opts, 0, (int)$pl['max_votes']);
    // Aynı üyenin paralel isteklerle oyu şişirmesi (yarış durumu) kapatıldı: anket satırı kilitlenir, "oy kullandı mı" denetimi kilit içinde yapılır, sayaç yalnız gerçekten eklenen satır için artar.
    $pdo = db(); $pdo->beginTransaction(); $dup = false; $n = 0;
    try {
        q('SELECT id FROM polls WHERE id=? FOR UPDATE', [$pl['id']]);
        if (val('SELECT 1 FROM poll_votes WHERE poll_id=? AND user_id=?', [$pl['id'], $u['id']])) $dup = true;
        else {
            foreach ($opts as $o) {
                if (!val('SELECT 1 FROM poll_options WHERE id=? AND poll_id=?', [$o, $pl['id']])) continue;
                if (q('INSERT IGNORE INTO poll_votes (poll_id,option_id,user_id,voted_at) VALUES (?,?,?,?)', [$pl['id'], $o, $u['id'], time()])->rowCount() === 1) { q('UPDATE poll_options SET votes=votes+1 WHERE id=?', [$o]); $n++; }
            }
            if ($n) q('UPDATE polls SET voter_count=voter_count+1 WHERE id=?', [$pl['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if ($dup) { flash(__('Zaten oy kullandınız.'), 'err'); redirect(url_thread($t)); }
    flash($n ? __('Oyunuz kaydedildi.') : __('Geçerli bir seçenek seçilmedi.'), $n ? 'ok' : 'err'); redirect(url_thread($t));
});

// ---------------------------------------------------------------- izleme, yer imi, takip, profil mesajı
route('POST', '/threads/(?<id>\d+)/izle/', function (string $id) {
    x_csrf(); $u = x_login(); $t = one('SELECT * FROM threads WHERE id=?', [(int)$id]) ?: x_missing(__('Konu bulunamadı.'));
    if (val('SELECT 1 FROM thread_watch WHERE user_id=? AND thread_id=?', [$u['id'], $t['id']])) { q('DELETE FROM thread_watch WHERE user_id=? AND thread_id=?', [$u['id'], $t['id']]); $on = false; $msg = __('Konu takibi kapatıldı.'); }
    else { q('INSERT INTO thread_watch (user_id,thread_id,email_notify) VALUES (?,?,?)', [$u['id'], $t['id'], user_pref((int)$u['id'], 'notify_email_reply') === '1' ? 1 : 0]); $on = true; $msg = __('Konu takip ediliyor; yanıtlarda bildirim alacaksınız.'); }
    x_ok($msg, ['on' => $on, 'label' => $on ? __('Takibi bırak') : __('Takip et')], url_thread($t));
});
route('POST', '/posts/(?<id>\d+)/yerimi/', function (string $id) {
    x_csrf(); $u = x_login(); if (!can('bookmark')) x_deny(__('Yer imi ekleme izniniz yok.')); $pid = (int)$id;
    $has = (bool)val('SELECT 1 FROM bookmarks WHERE user_id=? AND post_id=?', [$u['id'], $pid]);
    if ($has) { q('DELETE FROM bookmarks WHERE user_id=? AND post_id=?', [$u['id'], $pid]); $on = false; $msg = __('Yer imi kaldırıldı.'); }          // kaldırmak her zaman serbest (içerik silinmiş olsa bile)
    else {
        // eklemek yalnız görünür içeriğe: silinmiş / onay bekleyen mesajın numarası yer imi listesinden okunamasın
        if (!val("SELECT 1 FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.id=? AND ((p.state='visible' AND t.state='visible') OR ?)", [$pid, is_mod() ? 1 : 0])) x_missing(__('Mesaj bulunamadı.'));
        q('INSERT IGNORE INTO bookmarks (user_id,post_id,created_at) VALUES (?,?,?)', [$u['id'], $pid, time()]); $on = true; $msg = __('Yer imi eklendi.');
    }
    $r = thread_page_for($pid);
    x_ok($msg, ['on' => $on, 'icon' => x_icon($on ? 'star-fill' : 'star'), 'tip' => $on ? __('Yer imini kaldır') : __('Yer imi ekle')], $r ? url_thread($r['t'], $r['page']) . '#post-' . $pid : '/yer-imleri/');
});
// (yer imleri listesi: /hesap/yer-imleri/ — routes_x_hesap.php; eski /yer-imleri/ oraya yönlenir)
// (takip + profil mesajı: routes_x_uyeler.php — yerinde / JSON ve düz POST yolları)

// ---------------------------------------------------------------- şikâyet: GET/POST /posts/ID/bildir/ → routes_x_moderasyon.php (pencere + yerinde gönderim; JavaScript yoksa eski tam sayfa)
