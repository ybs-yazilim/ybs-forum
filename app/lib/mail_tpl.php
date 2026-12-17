<?php
declare(strict_types=1);
/**
 * E-POSTA ŞABLONLARI VE BİLDİRİM KURUCULARI (app/lib/mail.php yükler).
 *   · mail_html_shell(): mobil uyumlu, satır içi CSS'li HTML iskeleti (marka rengi + logo/forum adı; yönetimde Ayarlar → E-posta). E-posta istemcileri CSS değişkenlerini
 *     desteklemediği için burada renkler SATIR İÇİ değerdir (forum temalarındaki «sabit renk yazma» kuralı yalnız site arayüzü içindir).
 *   · mail_footer(): «bu postayı neden alıyorsunuz» + firma adı/adres + tercih/çıkış bağlantıları (HER iletide, gönderim anında alıcının dilinde eklenir).
 *   · YANIT BİLDİRİMLERİ (toplulaştırma): aynı konuda pencere (varsayılan 15 dk) içinde gelen birden çok yanıt TEK e-posta olur («3 yeni yanıt»); üye konuyu OKUYANA kadar aynı konudan
 *     ikinci e-posta gitmez; e-postada «bu konuyu sessize al» bağlantısı vardır; üye başına günlük sınır (mail_reply_per_day). Eklentiler 'mail_notify_intercept' süzgeciyle devralabilir.
 *   · Metinler ALICININ dilinde üretilir (__in(lang_of_user())).
 */

// ================================================================ HTML yapı taşları
function mail_brand(): string { $c = mail_cfg('mail_brand_color'); return preg_match('~^#[0-9a-fA-F]{6}$~', $c) ? $c : '#2577b1'; }
/** «Tek ana çağrı» düğmesi (tablo tabanlı: Outlook dahil her istemcide görünür). */
function mail_btn(string $url, string $label): string
{
    return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:18px 0"><tr><td style="background:' . e(mail_brand()) . ';border-radius:6px"><a href="' . e($url)
        . '" style="display:inline-block;padding:12px 26px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none">' . e($label) . '</a></td></tr></table>';
}
/** Satırdaki http(s) adreslerini bağlantıya çevirir; geri kalanı kaçışlar (sondaki noktalama bağlantıya dahil edilmez). */
function mail_linkify(string $s): string
{
    $o = '';
    foreach (preg_split('~(https?://[^\s<>"\']+)~i', $s, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $p) {
        if ($i % 2 === 0) { $o .= e($p); continue; }
        $url = rtrim($p, '.,;:!?)]»”’'); $tail = substr($p, strlen($url));
        $o .= '<a href="' . e($url) . '" style="color:' . e(mail_brand()) . '">' . e($url) . '</a>' . e($tail);
    }
    return $o;
}
/** Düz metin → HTML (paragraflar, satır sonları; tek başına duran adres satırı düğme + kopyalanabilir adres olur). */
function mail_text_to_html(string $text): string
{
    $out = '';
    foreach (preg_split('~\n{2,}~', str_replace(["\r\n", "\r"], "\n", trim($text))) ?: [] as $para) {
        $html = []; $buttons = '';
        foreach (explode("\n", trim($para, "\n")) as $ln) {
            if (preg_match('~^\s*(https?://\S+)\s*$~i', $ln, $m)) { $buttons .= mail_btn($m[1], __('Bağlantıyı aç')) . '<p style="margin:0 0 14px;font-size:12px;color:#6b7785;word-break:break-all">' . e($m[1]) . '</p>'; continue; }
            if (trim($ln) !== '') $html[] = mail_linkify($ln);
        }
        if ($html) $out .= '<p style="margin:0 0 14px">' . implode('<br>', $html) . '</p>';
        $out .= $buttons;
    }
    return $out;
}
/** Tam HTML belge. $o: title, pre (gizli önizleme metni), footer (HTML). */
function mail_html_shell(string $inner, array $o = []): string
{
    $site = (string)setting('board_title'); $title = (string)($o['title'] ?? $site); $pre = (string)($o['pre'] ?? ''); $logo = trim(mail_cfg('mail_logo_url'));
    $head = $logo !== '' && preg_match('~^https?://~i', $logo) ? '<img src="' . e($logo) . '" alt="' . e($site) . '" height="34" style="display:block;border:0;max-height:34px">'
        : '<span style="font-family:Arial,Helvetica,sans-serif;font-size:19px;font-weight:bold;color:#ffffff">' . e($site) . '</span>';
    return '<!doctype html><html lang="' . e(lang_meta()['html']) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f3f6f9">' . ($pre !== '' ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#f3f6f9">' . e($pre) . '</div>' : '')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f6f9"><tr><td align="center" style="padding:20px 10px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:8px;border-collapse:separate;font-family:Arial,Helvetica,sans-serif;color:#1f2933">'
        . '<tr><td style="background:' . e(mail_brand()) . ';padding:16px 24px;border-radius:8px 8px 0 0">' . $head . '</td></tr>'
        . '<tr><td style="padding:24px;font-size:15px;line-height:1.6;color:#1f2933">' . $inner . '</td></tr>'
        . '<tr><td style="padding:16px 24px 22px;border-top:1px solid #e5eaf0;font-size:12px;line-height:1.55;color:#6b7785;font-family:Arial,Helvetica,sans-serif">' . (string)($o['footer'] ?? '') . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}
/** Altbilgi (düz metin + HTML): neden alıyorsunuz · firma adı/adres · tercihler · çıkış. Alıcının dilinde (çağıran __in ile sarar). */
function mail_footer(array $r, ?array $u, string $unsub): array
{
    $cat = (string)$r['category']; $site = (string)setting('board_title'); $co = trim((string)setting('company_name')); if ($co === '') $co = $site;
    $addr = trim(str_replace(["\r\n", "\r", "\n"], ', ', mail_cfg('mail_company_address'))); $base = mail_site_url();
    $izinli = !$u || user_pref((int)$u['id'], 'mail_news', '0') === '1';          // rıza vermemiş üyeye (yönetimde «tüm aktif üyeler» seçiliyse) «izin verdiğiniz için aldınız» DENMEZ: gerçek dışı olurdu
    $reason = match ($cat) {
        'welcome', 'birthday', 'digest', 'reengage', 'news', 'anniversary' => $izinli ? __('Bu e-postayı, forum hesabınızda bülten ve duyuru e-postalarına izin verdiğiniz için aldınız.')
            : __('Bu e-postayı, {site} üyesi olduğunuz için aldınız. Bu tür e-postaları almak istemiyorsanız aşağıdaki bağlantıdan çıkabilirsiniz.', ['site' => $site]),
        'consent' => __('Bu e-postayı {site} üyesi olduğunuz için, e-posta izninizi sormak amacıyla yalnızca bir kez gönderdik.', ['site' => $site]),
        'reply' => __('Bu e-postayı, yazdığınız ya da izlediğiniz bir konuya yanıt geldiği için aldınız.'),
        'pm' => __('Bu e-postayı, size özel bir mesaj gönderildiği için aldınız.'),
        'alert' => __('Bu e-postayı, hesabınızla ilgili bir bildirim olduğu için aldınız.'),
        default => __('Bu e-posta, hesabınızla ilgili bir işlem nedeniyle otomatik olarak gönderilmiştir.'),
    };
    $org = $co . ($addr !== '' ? ' · ' . $addr : '') . ' · ' . $base;
    $t = ['-- ', $reason, $org]; $h = ['<p style="margin:0 0 8px">' . e($reason) . '</p>', '<p style="margin:0 0 8px">' . e($org) . '</p>'];
    $link = fn(string $url) => '<a href="' . e($url) . '" style="color:' . e(mail_brand()) . '">' . e($url) . '</a>';
    if ($u && !in_array($cat, ['verification', 'reset', 'test'], true)) {
        $p = $base . '/hesap/tercihler/'; $t[] = __('E-posta tercihlerinizi değiştirmek için: {adres}', ['adres' => $p]);
        $h[] = '<p style="margin:0 0 8px">' . e(__('E-posta tercihlerinizi değiştirmek için: {adres}', ['adres' => ''])) . $link($p) . '</p>';
    }
    if ($unsub !== '') {
        $key = mail_cat_marketing($cat) ? N_('Bu e-postaları almak istemiyorsanız buradan çıkabilirsiniz: {adres}') : N_('Yanıt bildirimi e-postalarını kapatmak için: {adres}');
        $t[] = __($key, ['adres' => $unsub]); $h[] = '<p style="margin:0 0 8px">' . e(__($key, ['adres' => ''])) . $link($unsub) . '</p>';
    }
    $custom = trim((string)setting('mail_footer')); if ($custom !== '' && $custom !== 'Bu e-postayı forum bildirim ayarlarınız nedeniyle aldınız.') { $t[] = $custom; $h[] = '<p style="margin:0 0 8px">' . e($custom) . '</p>'; }       // i18n-ok: eski varsayılan ayarla karşılaştırma (veri)
    return ['text' => implode("\n", $t), 'html' => implode('', $h)];
}

// ================================================================ hazır işlemsel iletiler
/** Yeniden abonelik onay e-postası. Döner: [konu, düz metin, İÇERİK HTML'i]. Çağıran alıcının dilinde sarar. */
function mail_tpl_resub(string $username, string $url): array
{
    $site = (string)setting('board_title');
    $subject = __('Bülten e-postalarını yeniden açmayı onaylayın') . ' — ' . $site;
    $text = __('Merhaba {ad},', ['ad' => $username]) . "\n\n" . __('{site} hesabınızda bülten ve duyuru e-postalarını yeniden açmak için bir istek aldık. Onaylamak için hesabınıza giriş yaptıktan sonra aşağıdaki bağlantıya tıklayın (72 saat geçerli):', ['site' => $site])
        . "\n\n" . $url . "\n\n" . __('Bu isteği siz yapmadıysanız bu e-postayı yok sayın; hiçbir değişiklik yapılmaz.');
    $html = '<p style="margin:0 0 14px">' . e(__('Merhaba {ad},', ['ad' => $username])) . '</p><p style="margin:0 0 14px">' . e(__('{site} hesabınızda bülten ve duyuru e-postalarını yeniden açmak için bir istek aldık. Onaylamak için hesabınıza giriş yaptıktan sonra aşağıdaki düğmeye tıklayın (72 saat geçerli):', ['site' => $site])) . '</p>'
        . mail_btn($url, __('Bülten e-postalarını aç')) . '<p style="margin:0 0 14px;font-size:12px;color:#6b7785;word-break:break-all">' . e($url) . '</p>'
        . '<p style="margin:0">' . e(__('Bu isteği siz yapmadıysanız bu e-postayı yok sayın; hiçbir değişiklik yapılmaz.')) . '</p>';
    return [mb_substr($subject, 0, 190), $text, $html];
}

// ================================================================ özel mesaj bildirimi
/**
 * Özel mesaj e-postası (alıcının dilinde; kategori 'pm' = saatlik sınırdan MUAF). Sıklık sınırı çağıranda kalır (routes_social.php pm_email: okunana kadar 1 e-posta + saatte en çok 5).
 * $to: alıcı üye satırı, $from: gönderen üye satırı, $conv: ['id','title'], $message: BBCode metin, $reply: konuşmaya yanıt mı.
 */
function mail_notify_pm(array $to, array $from, array $conv, string $message, bool $reply): void
{
    $uid = (int)$to['id']; $cid = (int)$conv['id'];
    [$subject, $text, $html] = __in(lang_of_user($uid), function () use ($to, $from, $conv, $message, $reply, $cid) {
        $who = (string)($from['username'] ?? __('Bir üye')); $title = (string)$conv['title']; $site = (string)setting('board_title');
        $subject = $reply ? __('{kim}, “{baslik}” konuşmasına yanıt yazdı', ['kim' => $who, 'baslik' => $title]) : __('{kim} size özel mesaj gönderdi: {baslik}', ['kim' => $who, 'baslik' => $title]);
        $excerpt = trim(BBCode::plain($message, 420)); $url = mail_site_url() . "/mesajlar/$cid/#son";
        $lead = $reply ? __('{kim}, “{baslik}” başlıklı özel konuşmada yeni bir yanıt yazdı:', ['kim' => $who, 'baslik' => $title]) : __('{kim}, “{baslik}” başlıklı özel konuşmada size mesaj gönderdi:', ['kim' => $who, 'baslik' => $title]);
        $text = __('Merhaba {ad},', ['ad' => (string)($to['username'] ?? '')]) . "\n\n" . $lead . "\n\n" . ($excerpt !== '' ? '┃ ' . str_replace("\n", "\n┃ ", $excerpt) . "\n\n" : '')
            . __('Mesajın tamamını okumak ve yanıtlamak için forumda açın:') . "\n" . $url . "\n\n" . __('(Giriş yapmanız istenirse, girdikten sonra doğrudan bu konuşmaya geçersiniz.)');
        $html = '<p style="margin:0 0 14px">' . e(__('Merhaba {ad},', ['ad' => (string)($to['username'] ?? '')])) . '</p><p style="margin:0 0 14px">' . e($lead) . '</p>'
            . ($excerpt !== '' ? '<div style="margin:0 0 14px;padding:10px 14px;border-left:4px solid ' . e(mail_brand()) . ';background:#f3f6f9;color:#374151">' . nl2br(e($excerpt), false) . '</div>' : '')
            . mail_btn($url, __('Mesajı oku ve yanıtla')) . '<p style="margin:0;font-size:12px;color:#6b7785">' . e(__('(Giriş yapmanız istenirse, girdikten sonra doğrudan bu konuşmaya geçersiniz.)')) . '</p>';
        return [mb_substr($subject, 0, 150) . ' — ' . $site, $text, $html];
    });
    notify_email($uid, 'notify_email_pm', $subject, $text, ['category' => 'pm', 'html' => $html]);
}

// ================================================================ yanıt / alıntı bildirimi (toplulaştırma)
/** Üyenin bu konuyu en son okuduğu an (konu okundusu, forum okundusu, «tümünü okundu say» işareti). */
function mail_read_at(int $uid, int $tid): int
{
    $t = (int)val('SELECT read_at FROM thread_read WHERE user_id=? AND thread_id=?', [$uid, $tid]);
    $n = (int)val('SELECT nr.read_at FROM node_read nr JOIN threads t ON t.node_id=nr.node_id WHERE nr.user_id=? AND t.id=?', [$uid, $tid]);
    $m = (int)val('SELECT read_marker FROM users WHERE id=?', [$uid]);
    return max($t, $n, $m);
}
/**
 * Yanıt/alıntı bildirimi: alert() çağrılarından gelir. Kapalıysa (e-posta kapalı + hata ayıklama yok, üye tercihi kapalı, üye etkin değil) hiçbir şey yazmaz.
 * Süzgeç 'mail_notify_intercept' (true dönerse eklenti devraldı). Aksi halde toplulaştırma hattı (mail_reply_enqueue).
 */
function mail_notify_alert(int $to, string $type, array $from, string $ctype, int $cid, string $extra): void
{
    static $map = ['reply' => 'notify_email_reply', 'quote' => 'notify_email_quote', 'pm' => 'notify_email_pm'];
    if (!isset($map[$type]) || (setting('mail_enabled') !== '1' && !cfg('debug'))) return;
    $u = one('SELECT id,username,email,state,is_banned FROM users WHERE id=?', [$to]);
    if (!$u || $u['email'] === '' || $u['state'] !== 'valid' || user_pref($to, $map[$type]) !== '1') return;
    if ($type === 'pm') { mail_notify_pm($u, $from, ['id' => $cid, 'title' => $extra], '', false); return; }
    $ctx = ['uid' => $to, 'type' => $type, 'from' => $from, 'ctype' => $ctype, 'cid' => $cid, 'title' => $extra];
    if (apply_filters('mail_notify_intercept', false, $ctx) === true) return;
    mail_reply_enqueue($u, $ctx);
}
/** Yanıt e-postasının içeriği (alıcının dilinde): [konu, düz metin, İÇERİK HTML'i]. $firstPid = ilk okunmamış yanıt, $count = yeni yanıt sayısı. */
function mail_reply_content(array $u, int $tid, int $firstPid, int $count, string $titleFallback): array
{
    return __in(lang_of_user((int)$u['id']), function () use ($u, $tid, $firstPid, $count, $titleFallback) {
        $uid = (int)$u['id']; $site = (string)setting('board_title'); $t = one('SELECT id,title FROM threads WHERE id=?', [$tid]); $title = $t ? (string)$t['title'] : $titleFallback; if ($title === '') $title = __('konu');
        $rows = all("SELECT id,username,message FROM posts WHERE thread_id=? AND id>=? AND user_id<>? AND state='visible' ORDER BY id DESC LIMIT 30", [$tid, $firstPid, $uid]);
        $n = max($count, 1); $last = $rows[0] ?? null; $names = [];
        foreach (array_reverse($rows) as $r) if (!in_array($r['username'], $names, true)) $names[] = (string)$r['username'];
        $who = $names ? implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? '…' : '') : __('Bir üye');
        $excerpt = $last ? trim(BBCode::plain((string)$last['message'], 300)) : '';
        $url = mail_site_url() . url_post($firstPid); $mute = mail_mute_url($uid, $tid);
        $subject = $n === 1 ? __('{kim}, “{baslik}” konusuna yanıt yazdı', ['kim' => $who, 'baslik' => $title]) : __n('“{baslik}” konusunda {n} yeni yanıt', '“{baslik}” konusunda {n} yeni yanıt', $n, ['baslik' => $title]);
        $lead = $n === 1 ? __('{kim}, “{baslik}” konusuna yanıt yazdı.', ['kim' => $who, 'baslik' => $title]) : __n('“{baslik}” konusunda {n} yeni yanıt var ({kim}).', '“{baslik}” konusunda {n} yeni yanıt var ({kim}).', $n, ['baslik' => $title, 'kim' => $who]);
        $text = __('Merhaba {ad},', ['ad' => (string)$u['username']]) . "\n\n" . $lead . "\n\n" . ($excerpt !== '' ? '┃ ' . str_replace("\n", "\n┃ ", $excerpt) . "\n\n" : '')
            . __('Yanıtları okumak için:') . "\n" . $url . "\n\n" . __('Bu konudan gelen e-postaları kapatmak için (tek tık):') . "\n" . $mute;
        $html = '<p style="margin:0 0 14px">' . e(__('Merhaba {ad},', ['ad' => (string)$u['username']])) . '</p><p style="margin:0 0 14px">' . e($lead) . '</p>'
            . ($excerpt !== '' ? '<div style="margin:0 0 14px;padding:10px 14px;border-left:4px solid ' . e(mail_brand()) . ';background:#f3f6f9;color:#374151">' . nl2br(e($excerpt), false) . '</div>' : '')
            . mail_btn($url, $n === 1 ? __('Yanıtı oku') : __('Yanıtları oku'))
            . '<p style="margin:0;font-size:12px;color:#6b7785"><a href="' . e($mute) . '" style="color:#6b7785">' . e(__('Bu konunun e-postalarını kapat')) . '</a></p>';
        return [mb_substr($subject . ' — ' . $site, 0, 190), $text, $html];
    });
}
/** Yanıt bildirimini kuyruğa alır/toplulaştırır (bkz. dosya başlığı). */
function mail_reply_enqueue(array $u, array $ctx): void
{
    $uid = (int)$u['id']; $pid = (int)$ctx['cid'];
    $p = $ctx['ctype'] === 'post' ? one('SELECT id,thread_id FROM posts WHERE id=?', [$pid]) : null; if (!$p) return;
    if (!mail_transactional_ok((string)$u['email'])) return;                                   // adres geçersiz/şikâyetli: boşuna kayıt açma
    $tid = (int)$p['thread_id']; $now = time(); $win = mail_int('mail_reply_window', 0, 180) * 60; $db = db();
    $own = !$db->inTransaction(); if ($own) $db->beginTransaction();             // aynı (kullanıcı, konu) için eşzamanlı yanıtlar sırayla işlenir (FOR UPDATE)
    $end = function () use ($db, $own): void { if ($own && $db->inTransaction()) $db->commit(); };
    try {
        $row = one('SELECT * FROM reply_notice WHERE user_id=? AND thread_id=? FOR UPDATE', [$uid, $tid]); $readAt = mail_read_at($uid, $tid);
        if ($row) {
            if ($pid <= (int)$row['last_post_id']) { $end(); return; }                  // aynı mesaj ikinci kez (hem izleme hem alıntı)
            if ((int)$row['queue_id'] > 0 && (int)$row['notified_at'] === 0) {                  // bekleyen toplulaştırılmış e-posta var → sayıyı artır, içeriği yenile
                $q = one('SELECT id,sent_at,tries FROM mail_queue WHERE id=?', [(int)$row['queue_id']]);
                if ($q && (int)$q['sent_at'] === 0 && (int)$q['tries'] < 5) {
                    $cnt = (int)$row['cnt'] + 1; q('UPDATE reply_notice SET cnt=?, last_post_id=? WHERE user_id=? AND thread_id=?', [$cnt, $pid, $uid, $tid]);
                    [$s, $tx, $h] = mail_reply_content($u, $tid, (int)$row['first_post_id'], $cnt, (string)$ctx['title']);
                    q('UPDATE mail_queue SET subject=?, body=?, html=? WHERE id=? AND sent_at=0', [mb_substr($s, 0, 200), $tx, $h, (int)$q['id']]);
                    $end(); return;
                }
            } elseif ((int)$row['notified_at'] > 0 && $readAt < (int)$row['notified_at']) {       // e-posta gitti, üye henüz okumadı → ikinci e-posta YOK (yalnız sayı artar)
                q('UPDATE reply_notice SET cnt=cnt+1, last_post_id=? WHERE user_id=? AND thread_id=?', [$pid, $uid, $tid]); $end(); return;
            }
        }
        if ((int)val("SELECT COUNT(*) FROM mail_queue WHERE user_id=? AND category='reply' AND created_at>?", [$uid, $now - 86400]) >= mail_int('mail_reply_per_day', 1, 200)) { $end(); return; }   // günlük sınır
        [$s, $tx, $h] = mail_reply_content($u, $tid, $pid, 1, (string)$ctx['title']);
        $qid = queue_mail((string)$u['email'], (string)$u['username'], $s, $tx, ['category' => 'reply', 'user_id' => $uid, 'not_before' => $win > 0 ? $now + $win : 0, 'html' => $h]);
        if ($qid > 0) q('REPLACE INTO reply_notice (user_id,thread_id,first_at,first_post_id,last_post_id,cnt,queue_id,notified_at) VALUES (?,?,?,?,?,?,?,0)', [$uid, $tid, $now, $pid, $pid, 1, $qid]);
        $end();
    } catch (Throwable $e) { if ($own && $db->inTransaction()) $db->rollBack(); error_log('[eposta] yanıt bildirimi: ' . $e->getMessage()); }
}
/** Gönderim anında: üye bu arada konuyu okuduysa e-posta iptal edilir (iptal nedeni) — «okunana kadar» kuralının ikinci yarısı. */
function mail_reply_check(array $r): ?string
{
    $n = one('SELECT user_id,thread_id,first_at FROM reply_notice WHERE queue_id=?', [(int)$r['id']]); if (!$n) return null;
    if (mail_read_at((int)$n['user_id'], (int)$n['thread_id']) >= (int)$n['first_at']) return 'okundu';
    return null;
}
