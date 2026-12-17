<?php
// E-posta Etkileşim zamanlayıcısı (elle ya da ayrı cron): php plugins/eposta-etkilesim/worker.php [--dry] [--force]
//   Normalde GEREKMEZ: tools/mail_worker.php (her dakika) aynı zamanlayıcıyı çağırır. Bu betik yalnız elle/ayrı çalıştırma içindir.
//   --dry   kuru çalıştırma: kime ne gideceğini hesaplar, HİÇBİR ŞEY yazmaz · --force  aralık/izinli saat denetimini atlar (ana şalter yine gerekir).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__, 2));
foreach (['core', 'bbcode', 'plugins', 'seo', 'settings_schema', 'perms', 'mail', 'ui', 'gate', 'http', 'auth', 'captcha', 'oauth', 'attach', 'rewards', 'fields', 'privacy'] as $f) require "app/lib/$f.php";
plugins_boot();
if (!function_exists('em_tick')) { fwrite(STDERR, "eposta-etkilesim eklentisi etkin değil.\n"); exit(1); }       // i18n-ok: komut satırı çıktısı
$o = getopt('', ['dry', 'force', 'only::']); $dry = isset($o['dry']);
if (!$dry && isset($o['force']) && em_cfg('master') !== '1') { fwrite(STDERR, "Ana şalter kapalı; önce yönetimden açın (ya da --dry kullanın).\n"); exit(1); }       // i18n-ok: komut satırı çıktısı
$r = em_tick(['force' => isset($o['force']) || $dry, 'dry' => $dry, 'only' => (string)($o['only'] ?? '')]);
echo date('d/m/Y H:i') . ($r['ran'] ? ' kuyruğa alınan: ' . (array_sum($r['enq']) ?: 0) . ($r['enq'] ? ' (' . implode(', ', array_map(fn($k, $n) => "$k=$n", array_keys($r['enq']), $r['enq'])) . ')' : '') . ($r['dry'] ? ' [kuru çalıştırma]' : '') : ' çalışmadı: ' . $r['why']) . "\n";       // i18n-ok: komut satırı çıktısı
