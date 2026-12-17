<?php
declare(strict_types=1);
if (!function_exists('add_action')) { http_response_code(404); exit; }
/**
 * E-POSTA ETKİLEŞİM eklentisi — üyeleri foruma geri çeken kampanyalar (hoş geldin, doğum günü, aylık özet, «seni özledik», yıl dönümü, sunset).
 * Ayrıntı ve güvenlik kuralları: lib.php başlığı. Yönetim: Yönetim → E-posta → Kampanyalar (admin.php, yalnız bu adreslerde yüklenir).
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/bulten.php';
add_filter('admin_menu_core', function (array $m): array { $m[N_('E-posta')][] = ['/yonetim/eposta/kampanyalar/', N_('Kampanyalar'), 'megaphone', 'admin']; return $m; }, 30);
/** plugin.json'daki ad ve açıklama (Yönetim → Eklentiler sayfasında gösterilir) çeviri anahtarıdır; çıkarım aracı görsün diye burada işaretlenir (çalışma anında çağrılmaz). */
function em_meta_strings(): array
{
    return [N_('E-posta Etkileşim (kampanyalar)'), N_('Üyeleri foruma geri çeker: uzun süredir girmeyenlere yeni konulardan oluşan özet («seni özledik»), doğum günü, aylık özet, hoş geldin dizisi, yıl dönümü ve 1 yıl sonra otomatik durdurma (sunset). Hepsi yönetim panelinden düzenlenir; ana şalter KAPALI başlar, kuru çalıştırma ve acil durdurma vardır. Gönderim e-posta çekirdeğinin saatlik sınırına (varsayılan 150) ve engel listesine uyar; yanıt bildirimleri çekirdektedir.')];
}
/** Yönetim işleyicisini (admin.php) tembel yükleyerek çağırır. */
$em_route = function (string $method, string $pat, string $fn): void {
    plugin_route($method, $pat, function (...$a) use ($fn) { require_once __DIR__ . '/admin.php'; $fn(...$a); });
};
foreach ([['GET', '/yonetim/eposta/kampanyalar/', 'em_a_main'], ['POST', '/yonetim/eposta/kampanyalar/ayar/', 'em_a_save'], ['POST', '/yonetim/eposta/kampanyalar/salter/', 'em_a_master'], ['POST', '/yonetim/eposta/kampanyalar/acil-durdur/', 'em_a_stop'],
          ['POST', '/yonetim/eposta/kampanyalar/simdi/', 'em_a_run'], ['GET', '/yonetim/eposta/kampanyalar/kuru/', 'em_a_dry'], ['POST', '/yonetim/eposta/kampanyalar/izin-devam/', 'em_a_consent_resume'],
          ['GET', '/yonetim/eposta/kampanyalar/(?<k>[a-z0-9]+)/', 'em_a_camp'], ['POST', '/yonetim/eposta/kampanyalar/(?<k>[a-z0-9]+)/', 'em_a_camp_save'], ['GET', '/yonetim/eposta/kampanyalar/(?<k>[a-z0-9]+)/onizle/', 'em_a_preview'],
          ['POST', '/yonetim/eposta/kampanyalar/(?<k>[a-z0-9]+)/test/', 'em_a_test'], ['POST', '/yonetim/eposta/kampanyalar/(?<k>[a-z0-9]+)/varsayilan/', 'em_a_reset']] as [$m, $p, $f]) $em_route($m, $p, $f);
