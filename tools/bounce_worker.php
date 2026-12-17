<?php
// Geri dönen posta kutusunu (IMAP/POP3) okuyup işler. Cron (10 DAKİKADA BİR):  */10 * * * * php /yol/tools/bounce_worker.php
//   Ayarlar: Yönetim → E-posta → Geri dönen postalar (sunucu, kullanıcı, parola, klasör, işlenenleri taşı/sil). Kapalıysa hiçbir şey yapmaz.
//   İşlem: kalıcı hata (5.1.x «user unknown» …) → engel listesi (bounce_hard) ANINDA · geçici (4.x.x) → sayaç (7 günde 5 ⇒ bounce_soft) · şikâyet (ARF) → complaint · otomatik yanıtlar yoksayılır.
//   Seçenekler: --force (ayar kapalı olsa da çalış) · --max=N · --seconds=S · --quiet
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
foreach (['core', 'bbcode', 'plugins', 'seo', 'settings_schema', 'perms', 'mail', 'ui', 'gate', 'http', 'auth', 'captcha', 'oauth', 'attach', 'rewards', 'fields', 'privacy', 'bounce'] as $f) require "app/lib/$f.php";
$o = getopt('', ['force', 'max::', 'seconds::', 'quiet']);
$st = bounce_run(['force' => isset($o['force']), 'max' => (int)($o['max'] ?? 0) ?: mail_int('bounce_max_run', 1, 1000), 'seconds' => max(5, min(280, (int)($o['seconds'] ?? 100)))]);
if (isset($o['quiet'])) exit($st['error'] !== '' && $st['error'] !== 'disabled' ? 1 : 0);
if ($st['error'] === 'disabled') { echo date('d/m/Y H:i') . " geri dönen posta okuyucu kapalı (Ayarlar → Geri dönen postalar)\n"; exit(0); }
echo date('d/m/Y H:i') . ' getirilen: ' . $st['fetched'] . ', kalıcı: ' . $st['hard'] . ', geçici: ' . $st['soft'] . ', şikâyet: ' . $st['complaint'] . ', politika: ' . $st['policy'] . ', otomatik yanıt: ' . $st['auto'] . ', reddedilen: ' . $st['rejected']
    . ($st['unsub'] ? ', abonelik çıkışı: ' . $st['unsub'] : '') . ($st['error'] !== '' ? ' · HATA: ' . $st['error'] : '') . "\n";
exit($st['error'] !== '' ? 1 : 0);
