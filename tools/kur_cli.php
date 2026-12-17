<?php
declare(strict_types=1);
/**
 * Komut satırı kurulumu (sihirbazın aynısı; otomasyon, Docker ve sınama için). Command-line installer (same as the web wizard; for automation, Docker and tests).
 *   php tools/kur_cli.php --db-host=localhost --db-port=3306 --db-name=forum --db-user=kullanici --db-pass='…' [--db-create] \
 *       --site-title="Forum Adı" --site-url=https://forum.ornek.com --admin-user=yonetici --admin-email=ben@ornek.com --admin-pass='…' [--site-desc="…"] [--no-sample] \
 *       [--lang=tr|en] [--config=/yol/config.php] [--storage=/yol/storage]
 * --lang: kurulum ve forum dili (varsayılan tr): iletiler, tohum veriler (grup/ödül/uyarı adları, yardım ve yasal sayfalar, karşılama konusu) ve `lang_default` ayarı bu dilde olur. Diğer diller kurulumdan sonra
 *         Yönetim → Görünüm → Diller sayfasından dil paketi olarak yüklenir.
 * Parolalar komut geçmişinde kalmasın diye ortam değişkenleriyle de verilebilir: YBS_DB_PASS, YBS_ADMIN_PASS.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/install/kurulum.php';
$o = []; foreach (array_slice($argv, 1) as $a) { if (preg_match('~^--([a-z-]+)(?:=(.*))?$~s', $a, $m)) $o[$m[1]] = $m[2] ?? '1'; }
$lang = (string)($o['lang'] ?? 'tr');
if (!kur_lang_ok($lang)) { fwrite(STDERR, "--lang must be tr or en / --lang tr ya da en olmalı\n"); exit(2); }
kur_lang_boot(!empty($o['storage']) ? ['storage_dir' => $o['storage']] : []); kur_lang_set($lang);
$need = ['db-name', 'db-user', 'site-title', 'site-url', 'admin-user', 'admin-email'];
foreach ($need as $k) if (empty($o[$k])) { fwrite(STDERR, __('Eksik parametre: --{ad}', ['ad' => $k]) . "\n" . __('(Kullanım için dosyanın başındaki açıklamaya bakın.)') . "\n"); exit(2); }
$in = ['db' => ['host' => $o['db-host'] ?? 'localhost', 'port' => (int)($o['db-port'] ?? 3306), 'name' => $o['db-name'], 'user' => $o['db-user'], 'pass' => $o['db-pass'] ?? (getenv('YBS_DB_PASS') ?: '')],
    'db_create' => isset($o['db-create']), 'site_title' => $o['site-title'], 'site_url' => $o['site-url'], 'site_desc' => $o['site-desc'] ?? '', 'admin_user' => $o['admin-user'],
    'admin_email' => $o['admin-email'], 'admin_pass' => $o['admin-pass'] ?? (getenv('YBS_ADMIN_PASS') ?: ''), 'sample' => !isset($o['no-sample']), 'lang' => $lang];
if (!empty($o['config'])) $in['config_path'] = $o['config'];
if (!empty($o['storage'])) $in['storage_dir'] = $o['storage'];
$r = kur_install($in, function (string $m): void { echo '  • ' . $m . "\n"; });
if (!$r['ok']) { fwrite(STDERR, __('HATA: {hata}', ['hata' => $r['error']]) . "\n"); exit(1); }
echo "\n" . __('Kurulum tamamlandı. Yönetici: {ad} · Giriş: {adres}', ['ad' => $in['admin_user'], 'adres' => $in['site_url'] . '/giris/']) . "\n";
if (!empty($r['warn'])) echo __('Uyarı: {metin}', ['metin' => $r['warn']]) . "\n";
echo "\n" . __('Sunucuda şu zamanlanmış görevleri tanımlayın (crontab -e):') . "\n"; foreach (kur_cron_lines() as $l) echo "  $l\n";
echo "\n" . __('Sonraki adımlar: Yönetim → Ayarlar → E-posta (SMTP), Genel (site bilgileri), Sayfalar (şartlar/gizlilik metinleri), Diller (yeni dil paketi). Rehber: deploy/GUVENLIK.md') . "\n";
