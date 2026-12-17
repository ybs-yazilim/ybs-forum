<?php
declare(strict_types=1);
/**
 * Bot koruması (CAPTCHA): yerleşik soru, Google reCAPTCHA v2 (kutucuk) / v3 (görünmez, puanlı), Cloudflare Turnstile.
 * Sağlayıcı, anahtarlar ve hangi formlarda sorulacağı Yönetim → Ayarlar → Bot koruması'ndan seçilir.
 * Anahtarlar eksikse güvenli yedek olarak yerleşik soru kullanılır (form korumasız kalmaz).
 */
// Etiketler: const dizide N_() çağrılamaz; çeviri anahtarları routes_admin3.php → adm_captcha_label_keys() içinde N_() ile işaretlidir, gösterirken __() uygulanır.
const CAPTCHA_PROVIDERS = [
    'none' => 'Kapalı (önerilmez)',                                                      // i18n-ok
    'builtin' => 'Yerleşik soru (toplama işlemi)',                                       // i18n-ok
    'recaptcha_v2' => 'Google reCAPTCHA v2 — “Ben robot değilim” kutucuğu',              // i18n-ok
    'recaptcha_v3' => 'Google reCAPTCHA v3 — görünmez, puanlı',                          // i18n-ok
    'turnstile' => 'Cloudflare Turnstile — hafif ve gizlilik dostu',                     // i18n-ok
];

/** [site anahtarı, gizli anahtar] */
function captcha_keys(string $p): array
{
    return match ($p) {
        'recaptcha_v2' => [trim((string)setting('recaptcha_v2_site')), trim((string)setting('recaptcha_v2_secret'))],
        'recaptcha_v3' => [trim((string)setting('recaptcha_v3_site')), trim((string)setting('recaptcha_v3_secret'))],
        'turnstile' => [trim((string)setting('turnstile_site')), trim((string)setting('turnstile_secret'))],
        default => ['', ''],
    };
}
/** Etkin sağlayıcı (anahtarları eksik dış sağlayıcı → yerleşik soru). */
function captcha_provider(): string
{
    $p = (string)setting('captcha_provider', 'builtin');
    if (!isset(CAPTCHA_PROVIDERS[$p])) return 'builtin';
    if (in_array($p, ['recaptcha_v2', 'recaptcha_v3', 'turnstile'], true)) { [$s, $k] = captcha_keys($p); if ($s === '' || $k === '') return 'builtin'; }
    return $p;
}
/** Bu formda CAPTCHA sorulmalı mı? $escalated: başarısız girişlerden sonra zorunlu kılınan durum. */
function captcha_required(string $ctx, bool $escalated = false): bool
{
    if (captcha_provider() === 'none') return false;
    return match ($ctx) {
        'register' => setting('captcha_on_register', '1') === '1',
        'reset' => setting('captcha_on_reset', '1') === '1',
        'contact' => setting('captcha_on_contact', '1') === '1',
        'login' => $escalated || setting('captcha_on_login', '0') === '1',
        default => false,
    };
}
/** Yerleşik soru: tek kullanımlık, 30 dakika geçerli. */
function captcha_new(): string
{
    $a = random_int(2, 9); $b = random_int(2, 9); $_SESSION['cap'] = ['a' => $a + $b, 't' => time()];
    return "$a + $b = ?";
}
/** Formun içine konacak HTML (gerekmiyorsa boş). Dış sağlayıcılar auth.js tarafından tembel yüklenir. */
function captcha_widget(string $ctx, bool $escalated = false): string
{
    if (!captcha_required($ctx, $escalated)) return '';
    $p = captcha_provider();
    if ($p === 'builtin') return '<label for="cq">' . __e('Doğrulama: {soru}', ['soru' => captcha_new()]) . '</label><input id="cq" name="captcha" type="text" inputmode="numeric" required autocomplete="off">';
    [$site] = captcha_keys($p);
    $o = '<div class="captcha-slot" data-captcha="' . e($p) . '" data-sitekey="' . e($site) . '" data-action="' . e($ctx) . '"></div>'
       . '<noscript><div class="hint">' . __e('Güvenlik doğrulaması için JavaScript gerekir.') . '</div></noscript>';
    if ($p === 'recaptcha_v3') $o .= '<div class="hint captcha-note">' . __h('Bu form reCAPTCHA ile korunur; Google {gizlilik} ve {sartlar} geçerlidir.', [
        'gizlilik' => '<a href="https://policies.google.com/privacy" rel="noopener" target="_blank">' . __e('Gizlilik Politikası') . '</a>',
        'sartlar' => '<a href="https://policies.google.com/terms" rel="noopener" target="_blank">' . __e('Hizmet Şartları') . '</a>']) . '</div>';
    return $o;
}
/** Gönderilen CAPTCHA yanıtını doğrular. Döner: hata iletisi ya da null (geçti / gerekmiyor). */
function captcha_check(string $ctx, bool $escalated = false): ?string
{
    if (!captcha_required($ctx, $escalated)) return null;
    $p = captcha_provider();
    if ($p === 'builtin') {
        $c = $_SESSION['cap'] ?? null; unset($_SESSION['cap']);               // tek kullanımlık: yeniden denenemez
        $in = post('captcha');
        if ($in === '') return __('Lütfen doğrulama sorusunu yanıtlayın.');
        return (is_array($c) && time() - (int)$c['t'] < 1800 && preg_match('~^\d{1,3}$~', $in) && (int)$in === (int)$c['a']) ? null : __('Doğrulama sorusunun cevabı yanlış.');
    }
    [, $secret] = captcha_keys($p);
    $field = $p === 'turnstile' ? 'cf-turnstile-response' : ($p === 'recaptcha_v3' ? 'captcha_token' : 'g-recaptcha-response');
    $resp = $_POST[$field] ?? '';
    if (!is_string($resp) || $resp === '' || strlen($resp) > 4096) return __('Lütfen güvenlik doğrulamasını tamamlayın.');
    $dev = cfg('debug') ? rtrim((string)setting('dev_captcha_base', ''), '/') : '';       // yalnızca yerel sınama (hata ayıklama açıkken)
    $url = $dev !== '' ? $dev . '/siteverify' : ($p === 'turnstile' ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify' : 'https://www.google.com/recaptcha/api/siteverify');
    $r = http_json('POST', $url, ['form' => ['secret' => $secret, 'response' => $resp, 'remoteip' => client_ip()]]);
    if ($r === null) return __('Doğrulama hizmetine ulaşılamadı. Lütfen birazdan tekrar deneyin.');
    if (empty($r['success'])) return __('Güvenlik doğrulaması başarısız. Lütfen tekrar deneyin.');
    if ($p === 'recaptcha_v3') {
        $min = max(10, min(90, (int)setting('captcha_v3_score', '50'))) / 100;
        if ((float)($r['score'] ?? 0) < $min || (isset($r['action']) && $r['action'] !== $ctx)) return __('Güvenlik doğrulaması geçilemedi. Lütfen tekrar deneyin; sorun sürerse yönetici ile iletişime geçin.');
    }
    return null;
}
/** İçerik Güvenlik Politikası (CSP) için sağlayıcının alan adları. */
function captcha_csp(): array
{
    return match (captcha_provider()) {
        'recaptcha_v2', 'recaptcha_v3' => ['script' => ['https://www.google.com/recaptcha/', 'https://www.gstatic.com/recaptcha/', 'https://www.recaptcha.net/recaptcha/'],
            'frame' => ['https://www.google.com/recaptcha/', 'https://recaptcha.google.com/recaptcha/', 'https://www.recaptcha.net/recaptcha/']],
        'turnstile' => ['script' => ['https://challenges.cloudflare.com'], 'frame' => ['https://challenges.cloudflare.com']],
        default => ['script' => [], 'frame' => []],
    };
}
