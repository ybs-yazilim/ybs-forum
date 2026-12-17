<?php
// Cron: saatte bir  →  php plugins/ai-ozet/worker.php 10   (her seferinde en çok 10 konu; günlük sınırı aşmaz)
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__, 2));
$app = getcwd() . '/app';
foreach (['core', 'bbcode', 'plugins', 'seo', 'settings_schema', 'perms', 'mail', 'ui', 'gate'] as $f) require "$app/lib/$f.php";
plugins_boot();
if (!function_exists('aio_batch')) { fwrite(STDERR, __('ai-ozet eklentisi etkin değil.') . "\n"); exit(1); }
[$ok, $bad, $last] = aio_batch(max(1, (int)($argv[1] ?? 10)));
echo date('d/m/Y H:i') . ' ' . __('özetlenen: {ok}, hata: {hata}', ['ok' => $ok, 'hata' => $bad]) . ($last ? " ($last)" : '') . "\n";
