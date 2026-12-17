<?php
declare(strict_types=1);
/**
 * Dış hizmetlere (Google / Facebook / CAPTCHA doğrulama) güvenli HTTP isteği:
 * TLS doğrulamalı, yönlendirme İZLEMEZ (SSRF/açık yönlendirme koruması), kısa zaman aşımı, yanıt boyutu AKIŞ sırasında sınırlı.
 * SSRF: adres kodda sabittir (Google/Facebook/CAPTCHA) ya da yönetimden gelen sağlayıcı adresidir; yine de yalnızca https kabul edilir —
 * düz http YALNIZCA hata ayıklama açıkken ve yalnızca yerel adrese (sahte sağlayıcı sınaması: tools/sahte_dis.php) izinlidir.
 */
function http_json(string $method, string $url, array $o = []): ?array
{
    if (!function_exists('curl_init')) return null;
    $p = parse_url($url); $scheme = strtolower((string)($p['scheme'] ?? '')); $host = strtolower((string)($p['host'] ?? ''));
    if ($host === '' || isset($p['user']) || isset($p['pass'])) return null;
    $local = $scheme === 'http' && cfg('debug') && in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
    if ($scheme !== 'https' && !$local) return null;
    $ch = curl_init($url);
    $h = ['Accept: application/json'];
    if (!empty($o['bearer'])) $h[] = 'Authorization: Bearer ' . preg_replace('~[\x00-\x20]~', '', (string)$o['bearer']);
    $body = ''; $cap = 1048576;
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false, CURLOPT_NOSIGNAL => true,
        CURLOPT_USERAGENT => 'YBS-Forum/1.0', CURLOPT_HTTPHEADER => $h, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => $local ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => $cap,
        CURLOPT_WRITEFUNCTION => function ($c, string $chunk) use (&$body, $cap): int { $body .= $chunk; return strlen($body) > $cap ? 0 : strlen($chunk); }];      // Content-Length vermeyen sunucuya karşı: 1 MB'ı aşınca kes
    // Sunucuda CA paketi tanımlı değilse (MAMP vb.) sistemin paketini kullan
    $ca = (string)(ini_get('curl.cainfo') ?: ini_get('openssl.cafile'));
    if ($ca === '' || !is_file($ca)) foreach (['/etc/ssl/cert.pem', '/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $c) {
        if (is_file($c)) { $opt[CURLOPT_CAINFO] = $c; break; }
    }
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($o['form'] ?? []); }
    curl_setopt_array($ch, $opt);
    curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if (PHP_VERSION_ID < 80500) curl_close($ch);
    if ($body === '' || strlen($body) > $cap) return null;
    $j = json_decode($body, true);
    return is_array($j) ? $j + ['_http' => $code] : null;
}
