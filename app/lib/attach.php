<?php
declare(strict_types=1);
/**
 * Ek (resim / belge) bağlantıları ve erişim kuralları — TEK yer (BBCode, konu sayfası, özel mesajlar buradan üretir).
 *  - Her ek, dosya TÜRÜNÜ gösteren bir kart olarak çizilir (Word / Excel / PDF / PowerPoint / ZIP … renkli simge + tür adı + boyut).
 *  - RESİM: tıklayınca sayfada galeri penceresi (lightbox, public/assets/lightbox.js) açılır; JavaScript yoksa resim yeni sekmede görüntülenir (indirilmez).
 *  - BELGE/DOSYA: üye indirir. Misafirde kart AYNI görünür (yanında uyarı yazısı yoktur); tıklayınca giriş/kayıt penceresi ve açıklama çıkar.
 *  - Misafir kuralı Ayarlar → Dosya yükleme → "Misafirler ekleri indirebilsin" ile belirlenir (varsayılan KAPALI): kapalıyken ziyaretçi yalnızca resmi GÖRÜR,
 *    hiçbir dosyayı indiremez (sunucu tarafında /attachments/ rotası da zorlar; bağlantıyı gizlemek tek başına yeterli değildir).
 */
function attach_can_download(): bool { return me() !== null || setting('guest_download', '0') === '1'; }

// ================================================================ GÜVENLİK: erişim denetimi + güvenli sunum (/attachments/ rotası bunları ÇAĞIRMALIDIR)
/**
 * Bu ek, şu anki ziyaretçiye gösterilebilir mi? İNDİRMEDEN ÖNCE çağrılır (ek numaraları ardışık tamsayıdır: denetim yoksa herkes her eki çekebilir).
 *  - Özel konuşma eki (conv_message_id>0): yalnızca konuşmanın ETKİN katılımcıları. Yönetici/moderatör bile okuyamaz (özel yazışma gizlidir).
 *  - Mesaj eki: mesaj VE konu yayında (visible) ise herkes (genel izin kapısı gate_view_perms zaten uygulanır);
 *    onay bekleyen (moderated) ise yazarı + onay yetkisi olanlar + moderatör; silinmiş (deleted) ise yalnız moderatör.
 *  - Henüz bir mesaja/konuşmaya bağlanmamış (post_id=0, conv_message_id=0) ek: yükleyen + moderatör.
 */
function attach_can_view(array $a): bool
{
    $me = me(); $uid = $me ? (int)$me['id'] : 0;
    if ((int)($a['conv_message_id'] ?? 0) > 0) {
        return $uid > 0 && (bool)val("SELECT 1 FROM conversation_messages cm JOIN conversation_users cu ON cu.conversation_id=cm.conversation_id AND cu.user_id=? AND cu.state='active' WHERE cm.id=?",
            [$uid, (int)$a['conv_message_id']]);
    }
    if ((int)($a['post_id'] ?? 0) > 0) {
        $r = one('SELECT p.state ps, p.user_id pu, t.state ts, t.user_id tu FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.id=?', [(int)$a['post_id']]);
        if (!$r) return is_mod();                                                     // sahipsiz ek: yalnızca moderatör
        if ($r['ps'] === 'visible' && $r['ts'] === 'visible') return true;
        if (is_mod()) return true;
        if ($r['ps'] === 'deleted' || $r['ts'] === 'deleted') return false;
        return $uid > 0 && ((int)$r['pu'] === $uid || (int)$r['tu'] === $uid || mod_can('mod_approve'));      // onay bekleyen içerik
    }
    return $uid > 0 && (is_mod() || (int)($a['user_id'] ?? 0) === $uid);
}
/** Depolanan MIME türü yalnızca bilinen güvenli türlerden biri olabilir; svg/html/xml/js gibi "çalışabilir" türler (dosya uzantısı pdf/doc… gibi görünse bile) octet-stream olur. */
function attach_clean_mime(string $mime, string $ext = ''): string
{
    static $ok = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf', 'application/zip', 'application/vnd.rar', 'application/x-rar-compressed', 'application/x-7z-compressed', 'application/gzip', 'application/x-tar',
        'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'text/plain', 'text/csv', 'application/rtf', 'text/rtf', 'application/octet-stream'];
    $mime = strtolower(trim(explode(';', $mime)[0]));
    if (in_array($mime, $ok, true) || str_starts_with($mime, 'application/vnd.openxmlformats-officedocument.') || str_starts_with($mime, 'application/vnd.oasis.opendocument.')
        || in_array($mime, ['application/vnd.ms-office', 'application/x-ole-storage', 'application/cdfv2', 'application/vnd.ms-excel.sheet.macroenabled.12', 'application/vnd.ms-word.document.macroenabled.12'], true)) return $mime;
    return 'application/octet-stream';
}
/** Tarayıcıda SAYFA İÇİNDE (inline) gösterilebilecek tek türler: raster resimler ve PDF. Diğerleri (svg dahil) her zaman indirilir. */
function attach_inline_ok(string $mime): bool { return in_array(strtolower($mime), ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'], true); }
/** Cache-Control değeri: yalnızca YAYINDAKİ içeriğin resimleri ortak (CDN/vekil) önbelleğe girebilir; belge, özel konuşma ve gizli içerik "private" olur. */
function attach_cache_control(array $a): string
{
    $public = (int)($a['conv_message_id'] ?? 0) === 0 && (int)($a['post_id'] ?? 0) > 0 && in_array(strtolower((string)$a['mime']), ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
        && (bool)val("SELECT 1 FROM posts p JOIN threads t ON t.id=p.thread_id WHERE p.id=? AND p.state='visible' AND t.state='visible'", [(int)$a['post_id']]);
    return $public ? 'public, max-age=86400' : 'private, max-age=600';
}
/** Şu anki sayfa (giriş sonrası dönülecek güvenli yol). */
function attach_here(): string { return safe_path((string)($_SERVER['REQUEST_URI'] ?? '/')); }
function attach_kb(array $a): string
{
    $b = (int)($a['file_size'] ?? 0);
    return $b >= 1048576 ? lang_num($b / 1048576, 1) . ' MB' : lang_num(max(1, (int)round($b / 1024))) . ' KB';       // sayı ayraçları etkin dilin biçimiyle (Türkçe: 1,5 MB · 1.024 KB)
}
/** Dosya türü: [simge yazısı (uzantı), tür adı, renk sınıfı]. */
function attach_type(array $a): array
{
    $ext = strtolower((string)pathinfo((string)($a['filename'] ?? ''), PATHINFO_EXTENSION)); $mime = (string)($a['mime'] ?? '');
    $tile = $ext !== '' ? strtoupper(substr($ext, 0, 4)) : __('DOSYA');
    return match (true) {                                                               // tür adları düz metindir (çıktıda e() uygulanır)
        in_array($ext, ['doc', 'docx', 'dot', 'dotx', 'rtf', 'odt'], true) => [$tile, __('Word belgesi'), 'word'],
        in_array($ext, ['xls', 'xlsx', 'xlsm', 'csv', 'ods'], true) => [$tile, __('Excel tablosu'), 'excel'],
        in_array($ext, ['ppt', 'pptx', 'pps', 'ppsx', 'odp'], true) => [$tile, __('PowerPoint sunumu'), 'ppt'],
        $ext === 'pdf' || $mime === 'application/pdf' => ['PDF', __('PDF belgesi'), 'pdf'],
        in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz'], true) => [$tile, __('Sıkıştırılmış dosya'), 'zip'],
        $ext === 'txt' => ['TXT', __('Metin dosyası'), 'txt'],
        str_starts_with($mime, 'image/') => [$tile, __('Resim'), 'img'],
        default => [$tile, __('Dosya'), 'file'],
    };
}
/** Kartın iç yapısı: tür simgesi + ad + (tür · boyut) + indirme oku. Misafir ve üye için AYNI görünür. */
function attach_card_inner(array $a): string
{
    [$tile, $label, $cls] = attach_type($a);
    return '<span class="fi-ico t-' . $cls . '">' . e($tile) . '</span><span class="fi-txt"><span class="fi-name">' . e((string)$a['filename']) . '</span>'
        . '<span class="fi-meta">' . e($label . ' · ' . attach_kb($a)) . '</span></span>'
        . '<svg class="fi-dl" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M11 3h2v9.2l3.3-3.3 1.4 1.4L12 16.1 6.3 10.3l1.4-1.4 3.3 3.3V3zM5 18h14v2H5z"/></svg>';
}
/** Resim bağlantısı. $thumb=true: resmin kendisi (yazı içi); false: tür kartı (yazının altındaki "Ekler" listesi). */
function attach_image_link(int $id, array $a, bool $thumb = true): string
{
    $n = e((string)$a['filename']); $href = '/attachments/' . $id . '/?inline=1';
    $dl = attach_can_download() ? ' data-dl="/attachments/' . $id . '/?indir=1"' : '';          // indirme düğmesi yalnızca üyede
    if ($thumb) return '<a href="' . $href . '" target="_blank" class="bb-attach-img" data-lb="' . $id . '" data-name="' . $n . '"' . $dl . '><img src="' . $href . '" alt="' . $n . '" loading="lazy"></a>';
    return '<a href="' . $href . '" target="_blank" class="bb-attach-imglink fileitem" data-lb="' . $id . '" data-name="' . $n . '"' . $dl . '>' . attach_card_inner($a) . '</a>';
}
/** Belge/dosya kartı: üyeye indirme; misafire (indirme kapalıyken) AYNI görünümde, tıklayınca giriş/kayıt penceresi. */
function attach_file_link(int $id, array $a, bool $withSize = false): string
{
    if (attach_can_download()) return '<a class="bb-attach-file fileitem" href="/attachments/' . $id . '/" title="' . __e('İndir') . '">' . attach_card_inner($a) . '</a>';
    return '<a class="bb-attach-file fileitem locked" href="/giris/?why=dosya&amp;git=' . rawurlencode(attach_here()) . '" data-auth rel="nofollow">' . attach_card_inner($a) . '</a>';
}
/** Misafire dosya yok: giriş/kayıt penceresine yönlendirir; dönüş adresi dosyanın tıklandığı sayfa (aynı site Referer'ı), yoksa ana sayfa. */
function attach_login_required(): void
{
    $git = '/'; $p = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($p && isset($p['host']) && strcasecmp((string)$p['host'], (string)parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0 && !str_starts_with((string)($p['path'] ?? ''), '/attachments/'))
        $git = safe_path(($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : ''));
    redirect('/giris/?why=dosya&git=' . rawurlencode($git));
}
