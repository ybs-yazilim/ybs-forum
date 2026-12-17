<?php
declare(strict_types=1);
/**
 * YBS Forum — eklenti (plugin) altyapısı.
 *
 * Eklenti = plugins/<slug>/ klasörü:
 *   plugin.json   {"slug":"reklam","name":"Reklam Yönetimi","version":"1.0.0","author":"…","description":"…","requires":"1.0"}
 *   plugin.php    ana dosya: API fonksiyonlarını kullanarak kanca/rota/menü kaydeder.
 *   (isteğe bağlı) views/, assets/, schema.sql
 *
 * API (eklenti kodunda kullanılır):
 *   add_action(string $olay, callable $fn, int $oncelik = 10)    olay: echo/side-effect  → do_action($olay, ...$args)
 *   add_filter(string $olay, callable $fn, int $oncelik = 10)    değer dönüştürür        → apply_filters($olay, $deger, ...$args)
 *   plugin_route('GET', '/yol/(?<id>\d+)/', fn)                   yeni rota (çekirdek rotalardan sonra)
 *   plugin_setting($slug, $anahtar, $varsayilan) / plugin_set($slug, $anahtar, $deger)
 *   plugin_view($slug, 'dosya', $degiskenler)                     eklentinin kendi görünümünü render eder
 *   plugin_asset($slug, 'dosya')                                  /eklenti-dosya/<slug>/<dosya> adresi
 *
 * Çekirdeğin sunduğu olaylar (örnekler):
 *   head, body_top, footer, content_top, content_bottom         — sayfa iskeleti
 *   ad_slot(konum, bağlam)                                      — reklam/ekleme alanları
 *   user_registered($uid), thread_created($tid), post_created($pid), post_deleted($pid), user_login($uid)
 *   filter: post_html($html,$post), post_message($msg), nav_items($items), admin_menu($items), seo_json_ld($arr,$ctx),
 *           bbcode_custom_tag($html,$tag,$arg,$icerik), csp_extra($str), upload_allowed($bool,$dosyaAdi,$mime)
 */

$GLOBALS['YBS_HOOKS'] = ['actions' => [], 'filters' => []];
$GLOBALS['YBS_PLUGINS'] = [];       // slug => manifest
$GLOBALS['YBS_PLUGIN_ROUTES'] = [];
$GLOBALS['YBS_CUR_PLUGIN'] = null;

function add_action(string $name, callable $fn, int $prio = 10): void { $GLOBALS['YBS_HOOKS']['actions'][$name][$prio][] = $fn; }
function add_filter(string $name, callable $fn, int $prio = 10): void { $GLOBALS['YBS_HOOKS']['filters'][$name][$prio][] = $fn; }
function do_action(string $name, ...$args): void
{
    $h = $GLOBALS['YBS_HOOKS']['actions'][$name] ?? null; if (!$h) return;
    ksort($h);
    foreach ($h as $fns) foreach ($fns as $fn) {
        try { $fn(...$args); } catch (Throwable $e) { plugin_error($name, $e); }
    }
}
function apply_filters(string $name, $value, ...$args)
{
    $h = $GLOBALS['YBS_HOOKS']['filters'][$name] ?? null; if (!$h) return $value;
    ksort($h);
    foreach ($h as $fns) foreach ($fns as $fn) {
        try { $value = $fn($value, ...$args); } catch (Throwable $e) { plugin_error($name, $e); }
    }
    return $value;
}
function has_hook(string $name): bool { return !empty($GLOBALS['YBS_HOOKS']['actions'][$name]) || !empty($GLOBALS['YBS_HOOKS']['filters'][$name]); }
/** Bir olayın çıktısını string olarak toplar (ör. reklam alanları). */
function slot(string $name, ...$args): string { if (!has_hook($name)) return ''; ob_start(); do_action($name, ...$args); return (string)ob_get_clean(); }
function plugin_error(string $hook, Throwable $e): void
{
    error_log("[eklenti] $hook: " . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (cfg('debug')) echo '<!-- eklenti hatası (' . e($hook) . '): ' . e($e->getMessage()) . ' -->';
}

function plugin_route(string $method, string $pattern, callable $handler): void { $GLOBALS['YBS_PLUGIN_ROUTES'][] = [$method, $pattern, $handler]; }
function plugin_dir(string $slug): string { return dirname(__DIR__, 2) . '/plugins/' . preg_replace('~[^a-z0-9_-]~', '', $slug); }
function plugin_view(string $slug, string $view, array $vars = []): string
{
    $f = plugin_dir($slug) . '/views/' . preg_replace('~[^a-zA-Z0-9_./-]~', '', $view) . '.php';
    if (!is_file($f)) return '';
    extract($vars, EXTR_SKIP); ob_start(); require $f; return (string)ob_get_clean();
}
function plugin_asset(string $slug, string $file): string { return '/eklenti-dosya/' . rawurlencode($slug) . '/' . ltrim($file, '/'); }

function plugin_setting(string $slug, string $key, $default = null)
{
    static $cache = [];
    if (!isset($cache[$slug])) { $r = one('SELECT settings FROM plugins WHERE slug=?', [$slug]); $cache[$slug] = $r && $r['settings'] ? (json_decode($r['settings'], true) ?: []) : []; }
    return $cache[$slug][$key] ?? $default;
}
function plugin_set(string $slug, string $key, $value): void
{
    $r = one('SELECT settings FROM plugins WHERE slug=?', [$slug]); $s = $r && $r['settings'] ? (json_decode($r['settings'], true) ?: []) : [];
    $s[$key] = $value; q('UPDATE plugins SET settings=? WHERE slug=?', [json_encode($s, JSON_UNESCAPED_UNICODE), $slug]);
}

// plugins klasöründeki her eklentinin plugin.json dosyasını tarar.
function plugins_discover(): array
{
    $out = [];
    foreach (glob(dirname(__DIR__, 2) . '/plugins/*/plugin.json') ?: [] as $f) {
        $m = json_decode((string)file_get_contents($f), true);
        if (!is_array($m) || empty($m['slug']) || !preg_match('~^[a-z0-9_-]+$~', $m['slug']) || $m['slug'] !== basename(dirname($f))) continue;
        $out[$m['slug']] = $m + ['name' => $m['slug'], 'version' => '0.0.0', 'author' => '', 'description' => ''];
    }
    ksort($out);
    return $out;
}
/** Etkin eklentileri yükler (çekirdek rotalardan SONRA, dispatch'ten ÖNCE çağrılır). */
function plugins_boot(): void
{
    try { $enabled = array_column(all('SELECT slug FROM plugins WHERE enabled=1'), 'slug'); } catch (Throwable) { return; }
    $found = plugins_discover();
    foreach ($enabled as $slug) {
        if (!isset($found[$slug])) continue;
        $main = plugin_dir($slug) . '/plugin.php';
        if (!is_file($main)) continue;
        $GLOBALS['YBS_CUR_PLUGIN'] = $slug; $GLOBALS['YBS_PLUGINS'][$slug] = $found[$slug];
        try { (static function ($file) { require $file; })($main); }
        catch (Throwable $e) { error_log("[eklenti] $slug yüklenemedi: " . $e->getMessage()); }
        $GLOBALS['YBS_CUR_PLUGIN'] = null;
    }
    foreach ($GLOBALS['YBS_PLUGIN_ROUTES'] as [$m, $p, $h]) route($m, $p, $h);
}
function plugin_install(string $slug): void
{
    $found = plugins_discover(); if (!isset($found[$slug])) throw new RuntimeException('Eklenti bulunamadı.');
    q('INSERT IGNORE INTO plugins (slug,enabled,installed_at,settings) VALUES (?,0,?,?)', [$slug, time(), '{}']);
    $sql = plugin_dir($slug) . '/schema.sql';
    if (is_file($sql)) { foreach (array_filter(array_map('trim', explode(';', (string)file_get_contents($sql)))) as $stmt) db()->exec($stmt); }
    $inst = plugin_dir($slug) . '/install.php';
    if (is_file($inst)) { (static function ($f) { require $f; })($inst); }
}

// eklenti dosyaları (yalnızca assets/ altı, güvenli türler)
route('GET', '/eklenti-dosya/(?<slug>[a-z0-9_-]+)/(?<file>[A-Za-z0-9_./-]+)', function (string $slug, string $file) {
    if (str_contains($file, '..')) not_found();
    $f = plugin_dir($slug) . '/assets/' . $file; $real = realpath($f);
    if (!$real || !str_starts_with($real, realpath(plugin_dir($slug) . '/assets') ?: '#') || !is_file($real)) not_found();
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2'];
    $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION)); if (!isset($types[$ext])) not_found();
    header('Content-Type: ' . $types[$ext]); header('Cache-Control: public, max-age=86400'); header('X-Content-Type-Options: nosniff');
    if ($ext === 'svg') header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'");         // SVG doğrudan açılırsa betik çalışmasın (<img> içinde zaten çalışmaz)
    readfile($real); exit;
});
