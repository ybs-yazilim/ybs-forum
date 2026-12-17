<?php
declare(strict_types=1);
/** Teknik SEO yardımcıları: JSON-LD (yapılandırılmış veri), sayfalama bağlantıları, kırıntı. */

function seo_abs(string $path): string { return site_url() . $path; }
function seo_ld(array $graph): string
{
    $graph = apply_filters('seo_json_ld', $graph);
    return '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
}
function seo_breadcrumb(array $items): array
{   // $items: [[ad, yol], ...]
    $list = []; foreach ($items as $i => [$name, $path]) $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => seo_abs($path)];
    return ['@type' => 'BreadcrumbList', 'itemListElement' => $list];
}
function seo_prev_next(int $page, int $pages, callable $urlFor): string
{
    $o = '';
    if ($page > 1) $o .= '<link rel="prev" href="' . e(seo_abs($urlFor($page - 1))) . '">' . "\n";
    if ($page < $pages) $o .= '<link rel="next" href="' . e(seo_abs($urlFor($page + 1))) . '">' . "\n";
    return $o;
}
function seo_site_graph(): array
{
    $base = seo_abs('/');
    return [
        ['@type' => 'Organization', '@id' => $base . '#org', 'name' => setting('board_title'), 'url' => $base],
        ['@type' => 'WebSite', '@id' => $base . '#site', 'url' => $base, 'name' => setting('board_title'), 'inLanguage' => 'tr-TR', 'description' => setting('board_description'),
         'publisher' => ['@id' => $base . '#org'],
         'potentialAction' => ['@type' => 'SearchAction', 'target' => seo_abs('/ara/') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
    ];
}

// Google Analytics (yalnız çerez onayından sonra). BURADA kalmalı: ziyaretçi sayfa önbelleği isabetinde rota dosyaları yüklenmez,
// yalnız kitaplıklar ve eklentiler yüklenir; rota dosyasında kalırsa önbellekli sayfalarda ölçüm ve CSP izni kaybolur.
add_action('consent_scripts', function () {
    $id = trim((string)setting('seo_ga_id'));
    if (($_COOKIE['ybsf_consent'] ?? '') !== 'all' || !preg_match('~^G-[A-Z0-9]{4,14}$~', $id)) return;
    echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($id) . '"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag("js",new Date());gtag("config","' . e($id) . '",{anonymize_ip:true});</script>';
});
add_filter('csp_extra', function (string $csp) {
    if (preg_match('~^G-~', (string)setting('seo_ga_id')) && ($_COOKIE['ybsf_consent'] ?? '') === 'all') {
        $csp = preg_replace('~(script-src [^;]*)~', '$1 https://www.googletagmanager.com', $csp, 1);
        $csp .= '; connect-src \'self\' https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com';
    }
    return $csp;
});
