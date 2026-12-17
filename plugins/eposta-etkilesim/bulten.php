<?php
declare(strict_types=1);
if (!function_exists('add_action')) { http_response_code(404); exit; }
/**
 * BÜLTEN: {son_konular} yer tutucusu — en son açılan konular, kapak görselli renkli kartlar (2 sütun).
 * Görseller /eposta/bulten/... adresinden verilir: forum ekleri «Cross-Origin-Resource-Policy: same-origin» taşıdığı için posta istemcilerinde açılmaz.
 */
const EM_BULTEN_RENK = ['#1b7fb5', '#2a9d5b', '#e8710a', '#c0396b', '#6a4fc4', '#0e8a8f'];

/** Konu için hazır kapak adı: başlık/forum adındaki standart numarası; yoksa sırayla genel kapaklar. */
function em_bulten_kapak(string $metin, int $i): string
{
    foreach (['9001', '14001', '45001', '27001', '22000', '17025', '16949', '13485', '50001'] as $no) if (str_contains($metin, $no)) return $no;
    return 'genel' . ($i % 3 + 1);
}
/** Yayındaki konunun ilk mesajına eklenmiş yatay resim (bizim kapak grafikleri); yoksa 0. */
function em_bulten_ek(int $postId): int
{
    return (int)val("SELECT id FROM attachments WHERE post_id=? AND mime IN ('image/png','image/jpeg') AND width>=600 AND height>0 AND width>height ORDER BY id LIMIT 1", [$postId]);
}
/** [HTML, düz metin] */
function em_block_son_konular(int $n = 6): array
{
    $ts = all("SELECT t.id,t.title,t.first_post_id,n.title AS node_title FROM threads t JOIN nodes n ON n.id=t.node_id
        WHERE t.state='visible' AND n.type='forum' AND t.sticky=0" . em_skip_sql() . ' ORDER BY t.created_at DESC LIMIT ' . max(1, min(12, $n)));
    if (!$ts) return ['', ''];
    $kart = []; $duz = '';
    foreach ($ts as $i => $x) {
        $url = mail_site_url() . url_thread(['id' => $x['id'], 'title' => $x['title']]); $r = EM_BULTEN_RENK[$i % 6];
        $ek = em_bulten_ek((int)$x['first_post_id']);
        $img = mail_site_url() . ($ek ? '/eposta/bulten/ek/' . $ek . '/' : '/eposta/bulten/kapak/' . em_bulten_kapak($x['title'] . ' ' . $x['node_title'], $i) . '.png');
        $baslik = mb_strlen((string)$x['title']) > 62 ? rtrim(mb_substr((string)$x['title'], 0, 60)) . '…' : (string)$x['title'];
        $kart[] = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f8fb;border-radius:8px;border-bottom:4px solid ' . $r . '">'
            . '<tr><td><a href="' . e($url) . '"><img src="' . e($img) . '" width="266" alt="' . e((string)$x['node_title']) . '" style="display:block;width:100%;height:auto;border:0;border-radius:8px 8px 0 0;background:' . $r . ';color:#ffffff"></a></td></tr>'
            . '<tr><td style="padding:10px 10px 2px;font-size:11px;font-weight:bold;color:' . $r . '">' . e(mb_substr((string)$x['node_title'], 0, 34)) . '</td></tr>'
            . '<tr><td height="58" valign="top" style="padding:0 10px;font-size:14px;line-height:1.35"><a href="' . e($url) . '" style="color:#16365c;font-weight:bold;text-decoration:none">' . e($baslik) . '</a></td></tr>'
            . '<tr><td style="padding:8px 10px 12px"><a href="' . e($url) . '" style="display:inline-block;background:' . $r . ';color:#ffffff;font-size:12px;font-weight:bold;text-decoration:none;border-radius:5px;padding:7px 16px">Oku →</a></td></tr></table>';
        $duz .= '- ' . $x['title'] . "\n  " . $url . "\n";
    }
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px">';
    foreach (array_chunk($kart, 2) as $cift) $h .= '<tr><td width="50%" valign="top" style="padding:0 5px 12px 0">' . $cift[0] . '</td><td width="50%" valign="top" style="padding:0 0 12px 5px">' . ($cift[1] ?? '') . '</td></tr>';
    return [$h . '</table>', rtrim($duz) . "\n"];
}
function em_bulten_gonder(string $dosya, string $mime): void
{
    if (!is_file($dosya)) not_found();
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($dosya)); header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Resource-Policy: cross-origin'); header("Content-Security-Policy: sandbox; default-src 'none'"); header('Cache-Control: public, max-age=604800');
    readfile($dosya); exit;
}
plugin_route('GET', '/eposta/bulten/kapak/(?<ad>[a-z0-9]+)\.png', function (string $ad) { em_bulten_gonder(__DIR__ . '/bulten/' . $ad . '.png', 'image/png'); });
/* Yalnız YAYINDAKİ bir konunun ilk mesajındaki resim verilir (özel mesaj, silinmiş ya da onay bekleyen içerik asla). */
plugin_route('GET', '/eposta/bulten/ek/(?<id>\d+)/', function (string $id) {
    $a = one("SELECT a.stored_path,a.mime FROM attachments a JOIN posts p ON p.id=a.post_id JOIN threads t ON t.first_post_id=p.id JOIN nodes n ON n.id=t.node_id
        WHERE a.id=? AND a.conv_message_id=0 AND p.state='visible' AND t.state='visible' AND n.type='forum' AND a.mime IN ('image/png','image/jpeg')", [(int)$id]);
    if (!$a) not_found();
    em_bulten_gonder(cfg('storage') . '/' . $a['stored_path'], (string)$a['mime']);
});
