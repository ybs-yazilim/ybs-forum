<?php
// E-posta kuyruğunu işler. Cron (HER DAKİKA):  * * * * * php /yol/tools/mail_worker.php
//   · saatlik sınır (kayan 60 dk; varsayılan 150) ve kategori önceliği/adil sıra app/lib/mail.php'dedir; doğrulama, parola sıfırlama, özel mesaj sınırdan muaftır
//   · SMTP bağlantısı parti içinde yeniden kullanılır; pazarlama iletileri saatlik kotaya yayılır (24-30 sn arayla); en çok 50 sn çalışır, kilit (storage/mail_worker.lock) üst üste binmeyi önler
//   · seçenekler: --max=N (en çok ileti) · --seconds=S · --no-pace (yayma yok) · --force (SMTP bekleme süresini yok say) · --only=KALIP (yalnız sınama: SQL LIKE ile bu alıcıları işle) · --quiet
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
foreach (['core', 'bbcode', 'plugins', 'seo', 'settings_schema', 'perms', 'mail', 'ui', 'gate', 'http', 'auth', 'captcha', 'oauth', 'attach', 'rewards', 'fields', 'privacy'] as $f) require "app/lib/$f.php";
plugins_boot();                                                   // eklentiler (kampanya zamanlayıcısı, gönderim süzgeçleri) yüklensin
$o = getopt('', ['max::', 'seconds::', 'only::', 'no-pace', 'force', 'quiet']);
[$ok, $bad] = process_mail_queue(max(1, (int)($o['max'] ?? 500)), ['pace' => !isset($o['no-pace']), 'seconds' => max(5, min(280, (int)($o['seconds'] ?? 50))), 'force' => isset($o['force']), 'only' => (string)($o['only'] ?? '')]);
$st = $GLOBALS['YBS_MAIL_LAST'] ?? [];
do_action('mail_worker_tick', $st + ['only' => (string)($o['only'] ?? '')]);          // --only: kampanya üretimi de yalnız bu alıcılarla sınırlanır (sınama)                               // eklenti zamanlayıcıları (örn. E-posta Etkileşim kampanya üretimi) aynı cron satırından çalışır
if (!isset($o['quiet'])) echo date('d/m/Y H:i') . " gönderilen: $ok, hatalı: $bad"
    . (!empty($st['cancelled']) ? ', iptal: ' . $st['cancelled'] : '') . (!empty($st['deferred']) ? ', ertelenen: ' . $st['deferred'] : '') . (!empty($st['suppressed']) ? ', engellenen adres: ' . $st['suppressed'] : '')
    . (!empty($st['waiting']) ? ', sınır nedeniyle bekleyen: ' . $st['waiting'] : '') . (!empty($st['locked']) ? ' (başka bir işçi çalışıyor)' : '') . (!empty($st['paused']) ? ' (SMTP hatası nedeniyle duraklatıldı)' : '')
    . (!empty($st['error']) ? ' · hata: ' . $st['error'] : '') . "\n";
