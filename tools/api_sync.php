<?php
/**
 * DIŞ ENTEGRASYON eşitleme işçisi (docs/API.md). Cron: her 5 dakikada bir (satır: yönetim → Entegrasyon → Eşitleme sayfasında ve docs/API.md'de yazılıdır).
 * Çalışma zamanını KENDİSİ karar verir (yönetimdeki zamanlama: her 1/3/6/12/24 saatte ya da belirli saatlerde, yerel saat dilimi):
 *   1) değişiklik taramasını güncel tutar (api_scan: GET /changes akışı; itme kapalı olsa da çalışır),  2) günde bir eski kayıtları temizler,
 *   3) zamanı geldiyse (ya da yeniden deneme zamanı gelen paket varsa) bekleyen değişiklikleri YBS alıcısına imzalı toplu isteklerle gönderir.
 * Seçenekler:  --force  zamanlamayı yok say, şimdi eşitle   --dry  kuru çalıştırma (yalnız sayılar, ağ yok)   --scan  yalnız tara   --status  durum özeti
 * Acil durdurma (yönetimden) açıkken hiçbir şey GÖNDERİLMEZ. Dış ağa yalnız yönetimde tanımlı hedefe çıkılır (SSRF korumalı).
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
foreach (['core', 'bbcode', 'plugins', 'settings_schema', 'perms', 'mail', 'ui', 'gate', 'fields'] as $l) require_once "app/lib/$l.php";
require_once 'app/api/sync.php';
$o = getopt('', ['force', 'dry', 'scan', 'status', 'help']); $now = date('d/m/Y H:i');
if (isset($o['help'])) { echo "Kullanım: php tools/api_sync.php [--force] [--dry] [--scan] [--status]\n"; exit(0); }
api_schema_ensure();
if (isset($o['status'])) { echo json_encode(api_sync_status(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n"; exit(0); }
if (isset($o['scan'])) { $r = api_scan(true); echo "$now tarama: " . json_encode($r) . "\n"; exit(0); }
if (isset($o['dry'])) { $r = api_sync_run(['dry' => true]); echo "$now kuru çalıştırma: " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"; exit(0); }
$r = api_sync_tick(['force' => isset($o['force'])]);
echo "$now tarama: " . ($r['scan']['ran'] ? ($r['scan']['users'] . ' üye, ' . $r['scan']['changes'] . ' değişiklik, ' . $r['scan']['ms'] . ' ms') : 'atlandı (' . ($r['scan']['reason'] ?? '') . ')')
   . ' · eşitleme: ' . ($r['sync'] === null ? 'zamanı gelmedi' : json_encode($r['sync'], JSON_UNESCAPED_UNICODE)) . "\n";
exit(($r['sync']['status'] ?? '') === 'error' ? 1 : 0);
