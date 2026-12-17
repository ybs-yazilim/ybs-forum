<?php
declare(strict_types=1);
/**
 * Dil seçimi uçları (kitaplık: app/lib/i18n.php; yönetim sayfası: routes_adm_gorunum.php):
 *   GET /dil/degistir/<kod>/?git=/adres  → dili çereze (ybsf_lang, 1 yıl) ve giriş yapmışsa üye tercihine (user_prefs.lang) yazar, git adresine döner.
 *        Siteler arası (cross-site) istekle dil DEĞİŞTİRİLMEZ (same_origin_request); git adresi yalnız site içi yol olabilir (safe_path).
 *   GET /dil/js/<kod>.js?v=…             → arayüz JavaScript'inin YBS.t('…') metinlerinin çeviri sözlüğü (window.YBS_L). Türkçe (kaynak dil) için gerekmez.
 */
route('GET', '/dil/degistir/(?<code>[a-z0-9-]+)/', function (string $code) {
    $ref = (string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?: '/');
    $back = safe_path(get('git', $ref), '/');
    $en = lang_enabled();
    if (!same_origin_request() || setting('lang_user_choice', '1') !== '1' || !isset($en[$code])) redirect($back);
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie('ybsf_lang', $code, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    if (!empty($_SESSION['uid'])) user_pref_set((int)$_SESSION['uid'], 'lang', $code);
    redirect($back);
});

route('GET', '/dil/js/(?<code>[a-z0-9-]+)\.js', function (string $code) {
    header('Content-Type: application/javascript; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    if (!isset(lang_available()[$code]) || $code === LANG_BASE) { http_response_code(404); echo "/* dil yok */\n"; return; }
    $ver = lang_version($code);
    header('Cache-Control: ' . (get('v') === $ver ? 'public, max-age=31536000, immutable' : 'public, max-age=300'));
    $dir = lang_store() . '/cache'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $cf = "$dir/js-$code-$ver.js";
    if (!is_file($cf)) {
        $dict = lang_dict($code); $map = [];
        foreach (lang_js_keys() as $k) if (isset($dict[$k])) $map[$k] = $dict[$k];
        $js = 'window.YBS_L=' . json_encode($map ?: new stdClass, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n";
        $tmp = $cf . '.' . getmypid(); if (@file_put_contents($tmp, $js) !== false) { @rename($tmp, $cf); foreach (glob("$dir/js-$code-*.js") ?: [] as $old) if ($old !== $cf) @unlink($old); }
        echo $js; return;
    }
    readfile($cf);
});
