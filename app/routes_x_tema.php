<?php
declare(strict_types=1);
/**
 * Tema uçları (kitaplık: app/lib/theme.php; yönetim sayfaları: routes_adm_gorunum.php):
 *   GET  /tema.css            → etkin temaların CSS'i (varsayılan :root, diğerleri :root[data-theme="slug"], Ek CSS). ETag + ?v=<imzalı sürüm> (uzun önbellek).
 *                               public/index.php bunu oturumsuz hızlı yoldan da sunar (çerez/oturum açılmaz); bu rota yedektir.
 *   POST /tema/sec/<slug>/    → tema seçimi (CSRF + yalnız etkin tema): çereze (ybsf_theme, 1 yıl) ve giriş yapmışsa üye tercihine (user_prefs.theme) yazar.
 *                               Ziyaretçide tercih yalnız tarayıcıdadır (localStorage + çerez; sayfa önbelleği temadan bağımsız). İmzasız GET ile tema DEĞİŞTİRİLMEZ.
 *                               Fetch (X-Requested-With: fetch) → JSON {ok,msg,theme,mode}; düz form → yönlendirme (git alanı ya da Referer; yalnız site içi yol).
 */
route('GET', '/tema\.css', function () { theme_serve_css(); });

route('POST', '/tema/sec/(?<slug>[a-z0-9-]+)/', function (string $slug) {
    x_csrf();
    $u = me(); $ref = (string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?: '/');
    $back = safe_path(post('git', $ref), '/');
    if (!rate_limit('tema:' . ($u ? 'u' . $u['id'] : client_ip()), 30, 60)) x_fail(__('Çok fazla istek gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.'), 429, $back);
    if (!theme_choice_on()) x_fail(__('Tema seçimi yönetici tarafından kapatılmış.'), 403, $back);
    $en = theme_enabled_map();
    if (!isset($en[$slug])) x_fail(__('Bu tema seçilemez.'), 422, $back);
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    if (!headers_sent()) setcookie('ybsf_theme', $slug, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => false, 'samesite' => 'Lax']);
    if ($u) user_pref_set((int)$u['id'], 'theme', $slug);
    x_ok(__('Tema değiştirildi.'), ['theme' => $slug, 'mode' => $en[$slug]['mod']], $back);
});
