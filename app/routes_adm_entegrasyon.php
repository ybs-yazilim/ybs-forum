<?php
declare(strict_types=1);
/**
 * Yönetim → Sistem → «Entegrasyon (API)»: dış sistemlerin (ERP/CRM, YBS «Reklam Yönetimi») forum üyelerine ve e-posta engel listesine erişimi.
 *   /yonetim/entegrasyon/                anahtarlar (oluştur / iptal / yenile) + genel ayarlar + kullanım özeti + son 100 istek
 *   /yonetim/entegrasyon/esitleme/       forum → YBS ITMA ayarları, zamanlama, «Şimdi eşitle», kuru çalıştırma, acil durdurma, teslimat günlüğü
 *   /yonetim/entegrasyon/disa-aktar/     üyeleri CSV/JSON, pazarlama kişilerini (doğru adresler) CSV indir (yedek yol; her indirme günlüğe yazılır)
 * Yalnız yönetici; her POST'ta CSRF; işlemler mod_log ile günlüklü. Asıl kod app/api/admin.php'dedir (yalnız bu sayfalar açılınca yüklenir); API: app/api/*, belge: docs/API.md.
 */
add_filter('admin_menu_core', function (array $m): array { $m['Sistem'][] = ['/yonetim/entegrasyon/', __('Entegrasyon (API)'), 'plug', 'admin']; return $m; });   // i18n-ok: 'Sistem' menü grup anahtarıdır

route('GET', '/yonetim/entegrasyon/', function () { require_admin(); require_once __DIR__ . '/api/admin.php'; apia_page_keys(null); });
route('POST', '/yonetim/entegrasyon/ayar/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_save_general(); });
route('POST', '/yonetim/entegrasyon/anahtar/ekle/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_key_add(); });
route('POST', '/yonetim/entegrasyon/anahtar/(?<id>\d+)/iptal/', function (string $id) { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_key_revoke((int)$id); });
route('POST', '/yonetim/entegrasyon/anahtar/(?<id>\d+)/yenile/', function (string $id) { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_key_rotate((int)$id); });

route('GET', '/yonetim/entegrasyon/esitleme/', function () { require_admin(); require_once __DIR__ . '/api/admin.php'; apia_page_sync(null); });
route('POST', '/yonetim/entegrasyon/esitleme/kaydet/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_sync_save(); });
route('POST', '/yonetim/entegrasyon/esitleme/anahtar-uret/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_sync_secret_new(); });
route('POST', '/yonetim/entegrasyon/esitleme/calistir/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_sync_run_now(); });
route('POST', '/yonetim/entegrasyon/esitleme/durdur/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_sync_halt(); });
route('POST', '/yonetim/entegrasyon/esitleme/paket/(?<id>\d+)/(?<islem>yeniden|atla)/', function (string $id, string $islem) { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_sync_batch((int)$id, $islem); });

route('GET', '/yonetim/entegrasyon/disa-aktar/', function () { require_admin(); require_once __DIR__ . '/api/admin.php'; apia_page_export(); });
route('POST', '/yonetim/entegrasyon/disa-aktar/uyeler/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_export_members(); });
route('POST', '/yonetim/entegrasyon/disa-aktar/pazarlama/', function () { csrf_check(); require_admin(); require_once __DIR__ . '/api/admin.php'; apia_export_contacts(); });
