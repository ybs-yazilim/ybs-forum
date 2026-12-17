<?php
declare(strict_types=1);
/** Arayüz yardımcıları (görünümlerde kullanılır). */

function site_url(): string { $b = trim((string)setting('board_url')); return rtrim($b !== '' ? $b : cfg('base_url'), '/'); }

/** 1.234 → 1,2B değil; XenForo gibi: 4K, 107K, 1,2M */
function compact_num(int $n): string
{
    if ($n < 1000) return (string)$n;
    $dec = lang_meta()['dec'];                                                       // ondalık ayraç dile göre (tr: 1,2K · en: 1.2K)
    if ($n < 10000) return rtrim(rtrim(number_format($n / 1000, 1, $dec, ''), '0'), $dec) . 'K';
    if ($n < 1000000) return (int)round($n / 1000) . 'K';
    return rtrim(rtrim(number_format($n / 1000000, 1, $dec, ''), '0'), $dec) . 'M';
}

/** Avatar: yüklenmişse resim, yoksa üye numarasına göre renklenen baş harf. $size: xs|s|sm|m|md|lg */
function ui_avatar(int $uid, int $ver, string $name, string $size = 's', string $variant = 's'): string
{
    $name = $name !== '' ? $name : '?';
    if ($ver > 0 && $uid > 0) return '<img class="av ' . e($size) . '" src="' . e(avatar_url($uid, $ver, $variant)) . '" alt="' . e($name) . '" loading="lazy" width="48" height="48">';
    $h = ($uid * 47 + 13) % 360;
    return '<span class="av ' . e($size) . '" style="background:hsl(' . $h . ',48%,32%)" aria-label="' . e($name) . '">' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
}

/** Forum ikonu (konuşma balonu) — okunmamışsa turuncu çizgili */
function ui_bubble(): string
{
    return '<svg viewBox="0 0 36 36" aria-hidden="true"><path d="M18 5C9.7 5 3 10.2 3 16.7c0 3.5 1.9 6.6 5 8.8-.2 2.4-1.2 4.4-2.6 5.7 3.3 0 6.1-1.4 8-3.2 1.4.4 2.9.6 4.6.6 8.3 0 15-5.2 15-11.9S26.3 5 18 5z"/></svg>';
}

/** Önek etiketi */
function ui_prefix(?array $px): string
{
    if (!$px) return '';
    $c = preg_replace('~[^a-z0-9]~', '', strtolower((string)$px['css_class'])) ?: 'default';
    return '<span class="prefix ' . $c . '">' . e(__((string)$px['title'])) . '</span>';
}

/**
 * Konu satırı. $t: threads satırı + av (başlatan avatar), lav (son yazar avatar), node_title/node_id/node_slug (isteğe bağlı), unread (0/1).
 * Sayfa numaraları ve forum adı için $showNode=true.
 */
function ui_thread_row(array $t, array $prefixes, bool $showNode = false): string
{
    $px = $t['prefix_id'] && isset($prefixes[$t['prefix_id']]) ? $prefixes[$t['prefix_id']] : null;
    $unread = !empty($t['unread']);
    $per = max(1, (int)setting('posts_per_page', '20'));
    $pages = (int)ceil(((int)$t['reply_count'] + 1) / $per);
    $pgs = '';
    if ($pages > 1) { $pgs = '<span class="pgs">'; foreach (array_unique([1, 2, 3, $pages]) as $p) if ($p <= $pages) $pgs .= '<a href="' . e(url_thread($t, $p)) . '">' . $p . '</a>'; $pgs .= '</span>'; }
    $h = '<div class="thread' . ($unread ? ' unread' : '') . (!empty($t['sticky']) ? ' sticky' : '') . '">';
    $h .= '<div class="av-c">' . ui_avatar((int)$t['user_id'], (int)($t['av'] ?? 0), (string)$t['username'], 'm', 's') . '</div>';
    $h .= '<div><div>';
    if (!empty($t['sticky'])) $h .= '<span class="pin" title="' . __e('Sabit konu') . '">📌</span>';
    if (isset($t['is_open']) && !$t['is_open']) $h .= '<span title="' . __e('Kilitli') . '">🔒 </span>';
    $h .= ui_prefix($px) . '<a class="tt" href="' . e(url_thread($t)) . '">' . e($t['title']) . '</a>';
    if (($t['state'] ?? 'visible') === 'moderated') $h .= ' <span class="prefix orange">' . __e('Onay bekliyor') . '</span>';
    $h .= '</div><div class="meta"><a href="' . e(url_user(['username' => (string)$t['username'], 'id' => (int)$t['user_id']])) . '">' . e($t['username']) . '</a><span>·</span><span>' . e(ago((int)$t['created_at'])) . '</span>';
    if ($showNode && !empty($t['node_title'])) $h .= '<span>·</span><a href="' . e(url_node(['id' => $t['node_id'], 'slug' => $t['node_slug'] ?? '', 'title' => $t['node_title']])) . '">' . e($t['node_title']) . '</a>';
    $h .= $pgs . '</div></div>';
    $h .= '<div class="stat"><span>' . __e('Cevaplar:') . '</span><b>' . compact_num((int)$t['reply_count']) . '</b><span>' . __e('Görüntüleme:') . '</span><b>' . compact_num((int)$t['view_count']) . '</b></div>';
    $h .= '<div class="last"><div class="lt"><a href="' . e(url_post((int)$t['last_post_id'])) . '">' . e(ago((int)$t['last_post_at'])) . '</a><br>' . e($t['last_username']) . '</div>'
        . ui_avatar((int)$t['last_user_id'], (int)($t['lav'] ?? 0), (string)$t['last_username'], 's', 's') . '</div>';
    return $h . '</div>';
}

/** Paylaşım çubuğu (düz simge düğmeleri). */
function ui_share(string $path, string $title): string
{
    $u = rawurlencode(site_url() . $path); $t = rawurlencode($title);
    $ic = fn(string $glyph, string $extra = '') => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $glyph . '</svg>';
    $text = fn(string $s, int $size = 15) => '<text x="12" y="' . (12 + $size * 0.36) . '" text-anchor="middle" font-family="Georgia,serif" font-weight="700" font-size="' . $size . '">' . $s . '</text>';
    $items = [
        ['fb', 'Facebook', "https://www.facebook.com/sharer/sharer.php?u=$u", '<path d="M14 8h3V4h-3c-2.8 0-5 2.2-5 5v2H6v4h3v8h4v-8h3l1-4h-4V9c0-.6.4-1 1-1z"/>'],
        ['tw', 'X', "https://twitter.com/intent/tweet?url=$u&text=$t", '<path d="M4 4l6.8 9.2L4.2 20h2l5.5-5 3.8 5H20l-7.1-9.6L19.3 4h-2l-5 4.6L8.5 4H4z"/>'],
        ['rd', 'Reddit', "https://reddit.com/submit?url=$u&title=$t", $text('r/', 14)],
        ['pt', 'Pinterest', "https://pinterest.com/pin/create/button/?url=$u&description=$t", $text('P', 17)],
        ['tb', 'Tumblr', "https://www.tumblr.com/widgets/share/tool?canonicalUrl=$u&title=$t", $text('t', 18)],
        ['wa', 'WhatsApp', "https://api.whatsapp.com/send?text=$t%20$u", '<path d="M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3zm4.6 12.2c-.2.6-1.2 1.1-1.7 1.2-.4.1-1 .1-1.6-.1-.4-.1-.9-.3-1.5-.6-2.6-1.1-4.2-3.7-4.4-3.9-.1-.2-1-1.3-1-2.5s.6-1.8.9-2.1c.2-.2.5-.3.7-.3h.5c.2 0 .4 0 .5.4l.8 1.9c.1.1.1.3 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.5.2.3.7 1.2 1.5 1.9 1 .9 1.9 1.2 2.2 1.3.3.1.4.1.5-.1l.7-.9c.2-.2.4-.2.6-.1l1.8.9c.2.1.4.2.4.3.1.1.1.6-.1 1.2z"/>'],
        ['em', __('E-posta'), "mailto:?subject=$t&body=$u", '<path d="M3 6h18v12H3zm2 2v.5l7 4.5 7-4.5V8H5z" fill-rule="evenodd"/>'],
    ];
    $h = '';
    foreach ($items as [$cls, $label, $href, $glyph]) $h .= '<a class="sh ' . $cls . '" href="' . e($href) . '" target="_blank" rel="noopener nofollow" title="' . __e('{ad} ile paylaş', ['ad' => $label]) . '" aria-label="' . e($label) . '">' . $ic($glyph) . '</a>';
    $h .= '<button type="button" class="sh" data-copy="' . e(site_url() . $path) . '" title="' . __e('Bağlantıyı kopyala') . '" aria-label="' . __e('Bağlantıyı kopyala') . '">' . $ic('<path d="M10.6 13.4a3 3 0 0 0 4.2 0l3.5-3.5a3 3 0 0 0-4.2-4.2l-1 1 1.4 1.4 1-1a1 1 0 1 1 1.4 1.4l-3.5 3.5a1 1 0 0 1-1.4 0zm2.8-2.8a3 3 0 0 0-4.2 0L5.7 14.1a3 3 0 0 0 4.2 4.2l1-1-1.4-1.4-1 1a1 1 0 0 1-1.4-1.4l3.5-3.5a1 1 0 0 1 1.4 0z"/>') . '</button>';
    return $h;
}
