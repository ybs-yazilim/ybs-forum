<?php
/**
 * Var olan veritabanını (eski içe aktarmayla/önceki sürümle kurulmuş) güncel şemaya getirir. Tekrar çalıştırılabilir, veri silmez:
 *  - db/schema.sql içindeki tüm "CREATE TABLE IF NOT EXISTS" ifadelerini çalıştırır (yalnızca eksik tabloları kurar),
 *  - sonradan eklenen sütunları ekler (aşağıdaki liste).
 * Kullanım:  php tools/sema_guncelle.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
$cfg = require 'config.php';
$pdo = new PDO($cfg['dsn'], $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4']);
$have = fn(string $t, string $c) => (bool)$pdo->query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=" . $pdo->quote($t) . " AND column_name=" . $pdo->quote($c))->fetchColumn();

$sql = (string)file_get_contents('db/schema.sql'); $made = 0;
$before = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn();
foreach (preg_split('~;\s*\n~', preg_replace('~^\s*--.*$~m', '', $sql)) ?: [] as $st) { $st = trim($st); if ($st !== '') $pdo->exec($st); }
$after = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn();
echo 'Yeni kurulan tablo: ' . ($after - $before) . "\n";

$cols = [   // [tablo, sütun, tanım]
    ['trophies', 'min_reactions', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['trophies', 'display_order', 'INT NOT NULL DEFAULT 0'],
    ['users', 'dob', 'DATE NULL AFTER website'],
    ['nodes', 'node_name', "VARCHAR(100) NOT NULL DEFAULT '' AFTER slug"],
    // moderasyon: yumuşak silme (kim/ne zaman/neden), düzenleme nedeni — sütun sırası db/schema.sql ile aynıdır (hepsi sona eklenir)
    ['threads', 'deleted_by', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['threads', 'deleted_at', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['threads', 'delete_reason', "VARCHAR(255) NOT NULL DEFAULT ''"],
    ['posts', 'edit_reason', "VARCHAR(255) NOT NULL DEFAULT ''"],
    ['posts', 'deleted_by', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['posts', 'deleted_at', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['posts', 'delete_reason', "VARCHAR(255) NOT NULL DEFAULT ''"],
    ['edit_history', 'reason', "VARCHAR(255) NOT NULL DEFAULT ''"],
    // uyarılar (XenForo gibi): hazır tür numarası, içerik başlığı; herkese açık uyarıyı yayınlayan kayıt
    ['warnings', 'definition_id', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['warnings', 'content_title', "VARCHAR(255) NOT NULL DEFAULT ''"],
    ['posts', 'warning_id', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['conversation_users', 'notified_at', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    // e-posta altyapısı (app/lib/mail.php): kategori/öncelik/zamanlama/imzalı Message-ID/üye/kampanya/HTML — sıra db/schema.sql ile aynıdır
    ['mail_queue', 'category', "VARCHAR(16) NOT NULL DEFAULT 'alert'"],
    ['mail_queue', 'priority', 'TINYINT UNSIGNED NOT NULL DEFAULT 20'],
    ['mail_queue', 'not_before', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['mail_queue', 'message_id', "VARCHAR(120) NOT NULL DEFAULT ''"],
    ['mail_queue', 'user_id', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['mail_queue', 'campaign_id', 'INT UNSIGNED NOT NULL DEFAULT 0'],
    ['mail_queue', 'html', 'MEDIUMTEXT NULL'],
    ['users', 'discouraged', 'TINYINT UNSIGNED NOT NULL DEFAULT 0'],          // üye temizliği: yıldırma düzeyi (0-3)
];
foreach ($cols as [$t, $c, $def]) if (!$have($t, $c)) { $pdo->exec("ALTER TABLE `$t` ADD `$c` $def"); echo "  + $t.$c eklendi\n"; }
// indeksler (db/schema.sql ile aynı): son aktivite / yeni profil mesajları akışları zaman sütununa göre sıralar
$haveIdx = fn(string $t, string $i) => (bool)$pdo->query("SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=" . $pdo->quote($t) . " AND index_name=" . $pdo->quote($i) . " LIMIT 1")->fetchColumn();
foreach ([['reactions', 'ix_created', '(created_at)'], ['profile_posts', 'ix_created', '(created_at)'], ['user_trophies', 'ix_awarded', '(awarded_at)'],
          ['mail_queue', 'ix_due', '(sent_at, tries, not_before, priority)'], ['mail_queue', 'ix_sent', '(sent_at, category)'], ['mail_queue', 'ix_user', '(user_id)'],
          ['mail_queue', 'ix_camp', '(campaign_id, sent_at)'], ['mail_queue', 'ix_to', '(to_email, sent_at)'],
          ['threads', 'ix_last_user', '(last_user_id)'], ['conversation_messages', 'ix_user', '(user_id)']] as [$t, $i, $def])       // üye silme/ad değişimi büyük veride yavaşlamasın
    if (!$haveIdx($t, $i)) { $pdo->exec("ALTER TABLE `$t` ADD KEY `$i` $def"); echo "  + $t.$i indeksi eklendi\n"; }
echo "Şema güncel.\n";
