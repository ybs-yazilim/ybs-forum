<?php
// Cron (günde bir, gece): php tools/bakim.php — veritabanını ve önbelleği hafif tutar (yönetimdeki “Eski kayıtları temizle” ile aynı iş).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
foreach (['core', 'bbcode', 'plugins', 'seo', 'settings_schema', 'perms', 'mail', 'ui', 'gate', 'rewards'] as $f) require "app/lib/$f.php";
[$a, $b, $c, $d] = db_cleanup();
$sr = session_reap(500000);        // süresi dolan oturum dosyaları (ziyaretçi 2 saat, girişli 32 gün)
$n = 0; foreach (glob(page_cache_dir() . '/*.html') ?: [] as $f) { if (time() - (int)@filemtime($f) > 86400 && @unlink($f)) $n++; }
echo date('d/m/Y H:i') . " temizlendi: hız sınırı $a, bildirim $b, e-posta $c, okundu izi $d, eski önbellek dosyası $n, eski oturum dosyası $sr\n";
