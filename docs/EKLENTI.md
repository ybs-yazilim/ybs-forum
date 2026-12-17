# Eklenti geliştirme (YBS Forum)

Eklenti = `plugins/<ad>/` klasörü. Çekirdeğe dokunmadan yeni özellik, sayfa, ayar ve yönetim menüsü eklersiniz.

```
plugins/ornek/
  plugin.json   {"slug":"ornek","name":"Örnek","version":"1.0.0","author":"…","description":"…"}
  plugin.php    ana dosya (etkinken her istekte yüklenir)
  schema.sql    (isteğe bağlı) kurulumda çalışır; CREATE TABLE IF NOT EXISTS … ; ayrımı `;`
  views/ assets/ (isteğe bağlı)
```
Kurulum: Yönetim → Eklentiler → **Kur** (tabloları oluşturur ve etkinleştirir). Kapat/aç aynı sayfadan.

## API (plugin.php içinde)
| İşlev | Ne yapar |
|---|---|
| `add_action('olay', fn)` / `add_filter('olay', fn)` | olay dinler / değeri dönüştürür |
| `plugin_route('GET', '/yol/(?<id>\d+)/', fn)` | yeni adres (çekirdek rotalardan sonra) |
| `plugin_setting('slug','anahtar',varsayilan)` / `plugin_set(...)` | eklenti ayarı (veritabanında, JSON) |
| `plugin_view('slug','dosya',[...])` / `plugin_asset('slug','dosya')` | kendi görünümü / dosya adresi |
| `slot_mark('ad_slot', …)` | **önbellek-güvenli alan işaretçisi** (görünümde); sayfa önbellekte olsa bile içerik HER istekte üretilir |

## Çekirdeğin olayları
`head`, `body_top`, `footer`, `consent_head` (çerez onayına bağlı head betiği, alan işaretçisi), `consent_scripts`, `site_notices`, `ad_slot($konum,$bağlam)`,
`thread_ai($konuNo)`; `user_registered`, `user_login`, `thread_created`, `post_created`; süzgeçler: `admin_menu` (yönetim menüsü), `settings_schema` (ayar grubu/alanı),
`perm_defs` (yeni izin), `csp_extra` (güvenlik başlığı), `upload_allowed`, `thread_description`, `nav_items`, `post_html`, `bbcode_custom_tag`.

### E-posta olayları (app/lib/mail.php — eklentiler engel listesini/rıza kurallarını ZAYIFLATAMAZ, yalnız ek kısıt koyar)
| Olay | Tür | Ne işe yarar |
|---|---|---|
| `mail_send_veto($null, $satır, $üye)` | süzgeç | gönderim ANINDA iptal nedeni (kısa kod: `'sunset'`, `'durdur'`, `'gizlilik'`…) döndürerek kuyruk kaydını iptal eder; `null` = karışma |
| `mail_send_defer(0, $satır, $üye)` | süzgeç | iptal ETMEDEN sonraya bırakır: gelecekteki UNIX zamanı döndürülürse `not_before` o ana çekilir (izinli saat penceresi) |
| `mail_consent_waived(false, $satır, $üye)` | süzgeç | `true` → yalnız bülten RIZASI şartı kalkar; engel listesi, üye durumu, adres geçerliliği ve bülteni AÇIKÇA kapatmış (`mail_news=0`) üye YİNE engellenir |
| `mail_notify_intercept($bool, $üye, $tercih, …)` | süzgeç | yanıt/bildirim e-postasını çekirdek toplulaştırmasından önce devralır (`true` = çekirdek yazmaz) |
| `mail_worker_tick($durum)` | olay | `tools/mail_worker.php` her çalışmasında (dakikada bir): zamanlayıcılar buradan çalışır; `$durum['only']` yalnız sınamada alıcı kalıbıdır |
| `mail_sent($satır, $sonuç)` | olay | bir ileti gönderildiğinde |
| `eposta_overview_extra($html)` | süzgeç | Yönetim → E-posta → Genel bakış sayfasına kart ekler |
Örnek eklenti: `plugins/eposta-etkilesim/` (kampanya motoru; tüm bu olayları kullanır). Kuyruğa yazmak için `queue_mail($alıcı,$ad,$konu,$metin,['category'=>'digest','user_id'=>$uid,'campaign_id'=>N,'html'=>$gövdeHtml,'not_before'=>$ts])`. `campaign_id` 9001-9007 «E-posta Etkileşim» eklentisine AYRILMIŞTIR (şalter/sunset/izinli saat kancaları yalnız bu numaralara uygulanır); başka modüller bu aralığı kullanmasın.

## Asgari örnek
```php
<?php // plugins/merhaba/plugin.php
add_action('thread_ai', function (int $tid) { echo '<div class="notice">Merhaba, konu #' . $tid . '</div>'; });
add_filter('admin_menu', function (array $m) { $m[] = ['/yonetim/eklenti/merhaba/', 'Merhaba', 'info']; return $m; });
plugin_route('GET', '/yonetim/eklenti/merhaba/', function () { require_admin(); admin_page(N_('Merhaba'), '<h1 class="page">Merhaba</h1>'); });
```
Yönetim sayfalarında yardımcılar: `admin_page($baslik,$html)`, `adm_btn()`, `adm_tabs()`, `adm_chart()`, `adm_icon('ad')`; güvenlik: `csrf_check()`, `require_admin()`, `e()` ile kaçış, veritabanı için `q()/all()/one()/val()` (hazırlıklı sorgu).
**Kurallar:** sorguları daima parametreyle yazın; çıktıyı `e()` ile kaçırın; dışa istek yapıyorsanız süre aşımı koyun; yönetici dışı kişiye anahtar/parola göstermeyin; test için asla zararlı kod kalıbı yazmayın.
