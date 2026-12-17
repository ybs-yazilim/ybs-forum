# YBS Forum — Üretim güvenlik kılavuzu (aaPanel / Nginx / Apache + PHP-FPM)

Bu kılavuz, forumu **kendi sunucusuna kuran müşteri** (ya da biz) için yazıldı: kopyala-yapıştır komutlar ve örnek yapılandırmalar içerir.
Uygulamanın kendi korumaları (CSRF, çıktı kaçışı, hız sınırları, kaba kuvvet kilidi…) hazırdır; **bu kılavuzdaki adımlar sunucu tarafını** (site kökü, dosya izinleri, php.ini, MySQL, HTTPS, yedek) kapatır.
Geliştirme deposunda ayrıca: `deploy/GUVENLIK-RAPORU.md` (bulgu listesi) ve `tools/guvenlik_test.php` (otomatik güvenlik sınaması; müşteri paketine girmez).

Dosyalar: `deploy/nginx-ornek.conf` · `deploy/apache-vhost-ornek.conf` · `deploy/apache-ornek.htaccess` (kök dizini değiştirilemeyen barındırma) · `deploy/php-ini-onerileri.ini`

---

## 1) En önemli kural: site kökü = `public/`

```
/www/wwwroot/forum.ornek.com/
├── public/        ← SİTE KÖK DİZİNİ (web'den görünen tek klasör)
├── app/  db/  storage/  tools/  deploy/  docs/  plugins/  config.php   ← web'e KAPALI
```

aaPanel: **Site → Ayarlar → Site dizini → Çalışma dizini = `/public`** (ya da siteyi eklerken kök olarak `/www/wwwroot/forum.ornek.com/public` verin).
`config.php` (veritabanı parolası), `storage/` (oturumlar, ekler, günlükler), `app/` (kaynak kod), `db/` (şema), `tools/` ve `deploy/` kök yanlış ayarlanırsa **internetten indirilebilir** olur.

**Doğrulama (kurulumdan hemen sonra; hepsi 403/404 dönmeli):**
```bash
for p in /config.php /app/lib/core.php /db/schema.sql /storage/logs/php-error.log /storage/sessions/ /storage/attachments/ /tools/guvenlik_test.php /deploy/GUVENLIK.md /plugins/reklam/plugin.php /.git/config /README.md /composer.json /_ed.php; do
  printf "%s  %s\n" "$(curl -s -o /dev/null -w '%{http_code}' https://forum.ornek.com$p)" "$p"; done
curl -sI https://forum.ornek.com/ | grep -i -E 'content-security|strict-transport|x-content-type|x-frame|server|x-powered'
```
`Server:` başlığında sürüm görünmemeli (`server_tokens off;` / `ServerTokens Prod`), `X-Powered-By` olmamalı.
(Geliştirme deposundaki `tools/guvenlik_test.php` aynı sınamayı yerel sunucuya karşı otomatik yapar; canlıda yukarıdaki `curl` döngüsünü kullanın.)

**Kök dizini değiştiremiyorsanız** (cPanel `public_html`): `deploy/apache-ornek.htaccess` dosyasını proje köküne `.htaccess` olarak koyun **ya da** (daha güvenli) projeyi `public_html`'in üst klasörüne yükleyip yalnızca `public/` içeriğini `public_html`'e koyun. Yine de yukarıdaki `curl` denetimini yapın.

**Kurulum sihirbazı (`/kur/`)**: kurulum bitince kendini kilitler (`config.php` ve `storage/kurulum.kilit` oluşur) ama **`public/kur/` klasörünü silin**. Kurulumdan ÖNCE siteyi internete açacaksanız `storage/kurulum.anahtar` dosyasına rastgele bir metin yazın: sihirbaz o metni sorar (kurulum penceresinde başkasının siteyi ele geçirmesini önler). Elle (config.php yazarak) kurulan sitelerde de `public/kur/` silinmelidir.

**Geliştirme/deneme dosyaları**: `public/` altında `index.php` ve (yalnız `php -S` için) `router.php` dışında dosya bırakmayın (`_ed.php`, `_rt.php`, `_t.js`, `_sample.txt`, yedekler…). `public/.htaccess` `index.php` dışındaki PHP'yi zaten engeller; Nginx örneği de öyle. Geliştirme deposundaki `tools/guvenlik_test.php --strict` bunu denetler.

---

## 2) aaPanel adım adım

1. **PHP**: sürüm **8.3 ya da 8.4** (PHP 8.2'nin güvenlik desteği 31/12/2026'da biter; 8.1 ve altı desteksizdir). Eklentiler: `fileinfo`, `exif`, `gd` (JPEG/PNG/WebP), `mbstring`, `curl`, `openssl`, `pdo_mysql`, `intl`, `opcache`, `zip`.
2. **php.ini**: `deploy/php-ini-onerileri.ini` değerlerini uygulayın (`display_errors=Off`, `expose_php=Off`, `disable_functions`, `open_basedir`, bellek/yükleme sınırları, oturum bayrakları).
3. **Veritabanı**: aaPanel → Veritabanı → ekle (utf8mb4). Bölüm 5'teki en az yetkili kullanıcıyı kullanın.
4. **Site**: alan adı + `www`, PHP sürümü, **kök = `public/`** (Bölüm 1), "Siteler arası saldırıları engelle (open_basedir)" AÇIK.
5. **Nginx/Apache yapılandırması**: `deploy/nginx-ornek.conf` içindeki `location` blokları (gizli dosya engeli, tek giriş `index.php`, `limit_req`) site yapılandırmasına eklenir.
6. **SSL**: Let's Encrypt (ya da Cloudflare "Full (strict)" + Origin sertifikası). Sonra Yönetim → Ayarlar → Güvenlik → **HTTPS'e zorla**: AÇIK.
7. **Cron** (aaPanel → Cron → Shell betiği; web kullanıcısı olarak çalıştırın):
   ```
   * * * * *  /www/server/php/84/bin/php /www/wwwroot/forum.ornek.com/tools/mail_worker.php >/dev/null 2>&1
   30 4 * * * /www/server/php/84/bin/php /www/wwwroot/forum.ornek.com/tools/bakim.php >/dev/null 2>&1
   ```
   (`bakim.php`: eski önbellek/oturum/hız sınırı kayıtlarını siler — depoyu şişmekten korur.)
8. **config.php** (`config.example`/kurulum sihirbazı üretir): `'debug' => false` **ZORUNLU**; `storage` konumu proje içinde kalır:
   ```php
   return ['dsn' => 'mysql:host=127.0.0.1;dbname=forum;charset=utf8mb4', 'dbname' => 'forum', 'user' => 'forum_app', 'pass' => '…', 'debug' => false,
           'base_url' => 'https://forum.ornek.com', 'storage' => __DIR__ . '/storage'];
   ```
   Cloudflare dışı bir ters vekil (kendi Nginx/HAProxy) arkasındaysanız `'trusted_proxies' => ['127.0.0.1']` ekleyin; **eklemezseniz herkes aynı IP görünür** (giriş kilidi/hız sınırı yanlış çalışır). Cloudflare için gerek yok (aralıklar koda gömülü) — ya da Nginx `real_ip` bloğunu açın.

---

## 3) Dosya sahipliği ve izinleri

PHP-FPM kullanıcısı (aaPanel'de `www`) projeyi okuyabilmeli, yalnızca `storage/` yazılabilmeli:

```bash
cd /www/wwwroot/forum.ornek.com
chown -R www:www .
find . -type d -exec chmod 750 {} \;
find . -type f -exec chmod 640 {} \;
chmod 640 config.php
chmod 700 storage/sessions                # oturum kimlikleri düz dosya adlarıdır: başkaları okuyamamalı
chmod -R u+rwX,g-w,o-rwx storage          # ekler, avatarlar, önbellek, günlükler web kullanıcısına özel
chmod 640 storage/logs/php-error.log 2>/dev/null || true     # günlük (yol/SQL hatası) ortak sunucuda başkalarınca okunamasın
# Nginx kullanıcısı PHP-FPM'den farklıysa public/ için grup okuma yeterlidir (assets/ dosyalarını nginx doğrudan sunar):
#   chgrp -R nginx public && chmod -R g+rX public
```
**Asla** `chmod 777` kullanmayın. Yedekler, `.sql`, `.zip`, `.bak` dosyaları `public/` içinde tutulmaz.

---

## 4) PHP ve web sunucusu sertleştirme özeti

| Konu | Ayar | Neden |
|---|---|---|
| `display_errors` | Off | hata ayrıntısı (yol, SQL) ziyaretçiye gitmez; uygulama zaten `debug=false` iken kapatır |
| `expose_php` | Off | `X-Powered-By` sürüm sızdırma (uygulama başlığı ayrıca siler) |
| `disable_functions` | `exec, shell_exec, system, passthru, popen, proc_open, show_source, highlight_file, dl, symlink, link, mail, pcntl_*` | olası bir açığın uzaktan komuta dönüşmesini zorlaştırır. Forum bunları KULLANMAZ (e-posta kendi SMTP istemcisiyle gider) |
| `open_basedir` | site klasörü + `/tmp` + PHP kitaplıkları | başka sitelere/sistem dosyalarına erişimi keser |
| `allow_url_fopen` | Off | forum dış istekleri cURL ile yapar |
| `session.cookie_secure/httponly/samesite` | 1 / 1 / Lax | uygulama aynılarını çalışma anında ayarlar; sunucu varsayılanı da sıkı olsun |
| `upload_max_filesize` / `post_max_size` | 50M / 64M | forum ek sınırı (Yönetim → Dosya yükleme) bunu aşamaz |
| `memory_limit` | 256M | resim işleme (uygulama 30 MP üstü resmi reddeder) |
| `server_tokens off` / `ServerTokens Prod` | — | sürüm sızdırma |
| Nginx `limit_req` | `deploy/nginx-ornek.conf` | `/giris/`, `/kayit/`, `/parola-sifirla/` için IP başına sınır (uygulamanın kendi kilitlerine ek) |

**Yükleme klasörlerinde kod çalıştırma yok**: ekler `storage/attachments/*.data` (rastgele ad, uzantısız anlamda) olarak **web kökünün dışında** durur ve yalnızca `/attachments/ID/` rotasıyla (yetki denetimli) sunulur; `public/` içinde `index.php` dışındaki PHP çalışmaz. Reklam eklentisinin afiş yüklemesi `plugins/reklam/assets/yuklenen/` altındadır (yalnızca png/jpg/gif/webp, yeniden adlandırılır, `/eklenti-dosya/` rotasıyla sunulur).

---

## 5) MySQL / MariaDB

```sql
-- uygulama kullanıcısı: yalnızca kendi veritabanında, yalnızca gereken yetkiler (FILE, SUPER, GRANT, PROCESS YOK)
CREATE USER 'forum_app'@'127.0.0.1' IDENTIFIED BY '<en az 24 karakter rastgele>';
GRANT SELECT, INSERT, UPDATE, DELETE ON forum.* TO 'forum_app'@'127.0.0.1';
-- Yalnızca güncelleme/eklenti kurulumu penceresinde (tools/sema_guncelle.php, Yönetim → Eklentiler → Kur) geçici olarak:
GRANT CREATE, ALTER, INDEX, DROP, REFERENCES ON forum.* TO 'forum_app'@'127.0.0.1';
-- iş bitince: REVOKE CREATE, ALTER, INDEX, DROP, REFERENCES ON forum.* FROM 'forum_app'@'127.0.0.1';

-- yedek kullanıcısı (ayrı):
CREATE USER 'forum_yedek'@'127.0.0.1' IDENTIFIED BY '<başka parola>';
GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER ON forum.* TO 'forum_yedek'@'127.0.0.1';
```
* `bind-address = 127.0.0.1` (ya da `skip-networking`); dışarıya 3306 açmayın. `local_infile = 0`. Anonim kullanıcıları silin (`mysql_secure_installation`).
* Forumda **tetikleyici, yordam, olay yok** (iş mantığı PHP'dedir) — yedeği `--no-tablespaces --single-transaction` ile alın.
* Parolayı `config.php` dışında bir yere (e-posta, sohbet, depo) koymayın.

---

## 6) HTTPS, Cloudflare ve ağ

* **Cloudflare** → SSL/TLS: *Full (strict)*; *Always Use HTTPS*; *Minimum TLS 1.2*; *HSTS*: uygulama zaten `Strict-Transport-Security` gönderir (includeSubDomains: tüm alt alan adlarınızın HTTPS'li olduğundan emin olun).
* **Önbellek**: "Cache Everything" kuralı KULLANMAYIN. `/attachments/*` ve `/yonetim/*` için *Bypass cache*. (Üyelere özel belgeler `Cache-Control: private` ile gelir; yine de kural koymayın.) *Rocket Loader* ve *Auto Minify* KAPALI (satır içi betikleri bozar).
* **WAF/Bot**: *Managed Rules* açık; *Bot Fight Mode* açık; `POST /giris/`, `/kayit/`, `/parola-sifirla/` için hız sınırlama kuralı (örn. IP başına 10 dakikada 20 istek → challenge). CAPTCHA: Yönetim → Ayarlar → **Bot koruması** → Cloudflare Turnstile ya da reCAPTCHA (yerleşik toplama sorusu botları durdurmaz).
* **Yönetim paneli**: Yönetim → Ayarlar → Güvenlik → "Yönetim paneline izinli IP adresleri" (kendi adresinizi yazın; yanlış yazarsanız panele giremezsiniz — uygulama kendi IP'nizi listede yoksa kaydı reddeder) **ya da** Cloudflare Access/Zero Trust ile `/yonetim/*` önüne ikinci bir kimlik katmanı koyun. Forumda iki adımlı doğrulama (TOTP) henüz YOK; yönetici hesabı için uzun, benzersiz parola + IP kısıtı şarttır.
* **Kaynak sunucuyu gizleyin**: güvenlik duvarında 80/443'ü yalnızca Cloudflare aralıklarına açın (aralıklar: cloudflare.com/ips). Aksi halde saldırgan Cloudflare'i atlayıp doğrudan sunucuya gelir.
* **Gerçek IP**: Bölüm 2/8. Giriş kilidi, hız sınırı ve moderatör IP bilgisi gerçek ziyaretçi adresine göre çalışır; yanlış kurulumda herkes tek IP görünür (kilitlenme) — kurulumdan sonra `Yönetim → Giriş güvenliği` sayfasında adreslerin Cloudflare adresi DEĞİL ziyaretçi adresi olduğunu doğrulayın.

---

## 7) Uygulama ayarları denetim listesi (Yönetim → Ayarlar)

| Ayar | Önerilen |
|---|---|
| Genel → Forum adresi | `https://…` (parola sıfırlama/doğrulama bağlantıları BUNDAN türer; Host başlığından değil) |
| Güvenlik → HTTPS'e zorla | AÇIK |
| Güvenlik → Yönetim paneline izinli IP | dolu |
| Güvenlik → Hesap başına başarısız giriş hakkı | 10 (varsayılan), kilit süresi 15 dk |
| Güvenlik → Mesajlarda IP kaydetme | KVKK politikanıza göre |
| Bot koruması | Turnstile/reCAPTCHA; kayıt + parola sıfırlama + iletişim formu AÇIK |
| Üyelik → E-posta doğrulaması | AÇIK (SMTP çalıştıktan sonra) — doğrulanmamış hesaplar sahte e-postayla spam açar |
| Dosya yükleme → Misafirler ekleri indirebilsin | KAPALI (varsayılan) |
| Dosya yükleme → İzinli uzantılar | gereken en az küme; `svg, html, js, php, exe` ASLA eklemeyin (uygulama zaten reddeder) |
| E-posta (SMTP) | TLS (STARTTLS/SSL) — sertifika doğrulaması uygulamada AÇIK; SPF + DKIM + DMARC alan adı DNS'inde tanımlı olsun |
| Performans → Sayfa önbelleği | AÇIK |
| `config.php` → `debug` | **false** |
| Entegrasyon API'si (Yönetim → API) | Kullanmıyorsanız KAPALI; kullanıyorsanız her entegrasyon için ayrı anahtar, **en az kapsam** (e-posta/özel alan kapsamlarını yalnızca gerekene), **IP izin listesi**, bitiş tarihi; HTTPS zorunluluğu AÇIK. Anahtar yalnızca oluşturulurken bir kez görünür; sızdıysa hemen «İptal» |
| E-posta → geri dönenler (bounce) kutusu | TLS (993/995) + doğrulamalı sertifika; bu kutuyu yalnızca forum okusun (başka insan/uygulama kullanmasın) |
| Üye temizliği (varsa) | Önce «deneme (dry-run)» ile çalıştırın; acil durdurma anahtarını (`cleanup_kill`) bilin; silinen üye yedeği `storage/yedek/*.csv` e-posta içerir — klasör web kökü DIŞINDA, izin 750, düzenli temizleyin (KVKK saklama süresi) |
| Diller → dil paketi yükle | Yalnızca güvenilir kaynaktan paket yükleyin. Paket saf veridir (kod çalıştırmaz) ve çeviri metinleri her yerde kaçışlanır; yine de yanıltıcı/oltalama amaçlı bir çeviri kullanıcıyı kandırabilir |

Eklentiler (`plugins/`): yalnızca güvenilir kaynaktan olanları kurun. Reklam eklentisinin "HTML/JavaScript kodu" alanı **yöneticinin yazdığı kodu olduğu gibi** tüm ziyaretçilere sunar (AdSense için gerekli); yönetici hesabı ele geçirilirse tüm ziyaretçilere betik gönderilebilir — bu yüzden yönetici hesabını koruyun (IP kısıtı, benzersiz parola). CSP izin listesine (Reklam → Ayarlar) yalnızca gerçekten kullandığınız ağları ekleyin; `https://*` gibi geniş joker KULLANMAYIN.

---

## 8) Gerçek ziyaretçi IP'si (Cloudflare / ters vekil)

Uygulama `CF-Connecting-IP` / `X-Forwarded-For` başlıklarına **yalnızca güvenilir kaynaktan** gelen isteklerde güvenir: Cloudflare aralıkları koda gömülüdür; başka vekil için `config.php`'ye `'trusted_proxies' => ['10.0.0.0/8']` yazın. Başlıkları sahteleyen bir istemci kendi adresini değiştiremez (geliştirme deposundaki `tools/guvenlik_test.php` bunu sınar). İki seçenek:
1. **Nginx `real_ip`** (`deploy/nginx-ornek.conf` en altı): PHP `REMOTE_ADDR`'ı doğrudan gerçek IP görür.
2. Hiçbir şey yapmayın (Cloudflare aralıklarından gelen istekte uygulama `CF-Connecting-IP`'yi kendisi okur).

Kendi ters vekilinizi (Nginx → Apache) kullanıyorsanız `trusted_proxies` ve vekilin `X-Forwarded-For` eklediğinden emin olun; `trusted_proxies` içine **genel internet aralığı yazmayın**.

---

## 9) Yedekleme

Veritabanı + `storage/attachments` + `storage/avatars` + `config.php` (parola içerir: ayrıca şifreleyin). Örnek günlük betik (`/root/forum-yedek.sh`, `chmod 700`):
```bash
#!/bin/bash
set -euo pipefail; umask 077
D=/yedek/forum/$(date +%F); mkdir -p "$D"
mysqldump --single-transaction --quick --no-tablespaces -u forum_yedek -p"$(cat /root/.forum_yedek_parola)" forum | gzip > "$D/db.sql.gz"
tar -czf "$D/dosyalar.tar.gz" -C /www/wwwroot/forum.ornek.com storage/attachments storage/avatars config.php
find /yedek/forum -mindepth 1 -maxdepth 1 -mtime +14 -exec rm -rf {} +          # 14 gün sakla
# uzak, şifreli kopya (örnek):  gpg --symmetric --cipher-algo AES256 "$D/db.sql.gz" && rclone copy "$D" uzak:forum-yedek/$(date +%F)
```
Kurallar: yedekler **site kökünün ve web kullanıcısının erişiminin dışında** durur; **geri yükleme düzenli denenir** (yedeğin geri açıldığını görmeden güvenmeyin); yedek dosyaları veritabanındaki **tüm üye e-postalarını ve parola özetlerini** içerir — ona göre koruyun (şifreleme, erişim kısıtı). Bir üyenin KVKK silme isteği geldiğinde yedek saklama süresi ve silme politikanızı belgeleyin.

---

## 10) Güncelleme politikası

* **PHP**: desteklenen sürümde kalın (8.3/8.4); aaPanel güncellemelerini ayda bir uygulayın. **MySQL/MariaDB**, işletim sistemi paketleri: `unattended-upgrades` (güvenlik) açık.
* **Forum güncellemesi** (yeni sürüm dosyaları): 1) Yönetim → Önbellek ve bakım → **Bakım modunu aç**, 2) veritabanı + storage **yedeği**, 3) dosyaları değiştirin (`config.php` ve `storage/` korunur: `rsync --exclude config.php --exclude storage`), 4) `php tools/sema_guncelle.php` (şemayı yükseltir), 5) Yönetim → Önbelleği temizle, 6) bakım modunu kapatın, 7) `Yönetim → Pano → Sistem kontrolleri` kartı yeşil olmalı. Sürüm notlarındaki güvenlik maddelerini aynı gün uygulayın.
* **Güvenlik sınaması** (geliştiriciler için): her sürümden önce yerel ortamda `php tools/guvenlik_test.php --strict` (⚠ AÇIK ve ✗ olmamalı).
* Bağımlılık yok: forum üçüncü taraf PHP kitaplığı kullanmaz → `composer`/`npm` kaynaklı tedarik zinciri riski yoktur. Dış betikler: Google Fonts CSS (CSP'de izinli), isteğe bağlı reCAPTCHA/Turnstile/AdSense/Analytics (yalnızca etkinleştirince ve çerez onayından sonra).

---

## 11) İzleme ve olay müdahalesi

**Günlükler**: `Yönetim → Sistem → Sunucu hata günlüğü` (uygulama hataları), `Yönetim → Giriş güvenliği` (başarısız girişler, kilitler, en çok deneyen adresler), `Yönetim → Yönetim günlüğü` (moderatör/yönetici işlemleri), Nginx/Apache erişim günlüğü. Hata günlüğü ve erişim günlüklerini `logrotate` ile döndürün.

**fail2ban örneği** (Nginx; başarısız giriş formu 200 döner, başarılı giriş 302'dir):
```ini
# /etc/fail2ban/filter.d/ybs-giris.conf
[Definition]
failregex = ^<HOST> .* "POST /giris/ HTTP/[0-9.]+" 200 
# /etc/fail2ban/jail.d/ybs.local
[ybs-giris]
enabled = true
port = http,https
filter = ybs-giris
logpath = /www/wwwlogs/forum.ornek.com.log
maxretry = 15
findtime = 600
bantime = 3600
```
(Cloudflare arkasında günlükte gerçek IP görünmesi için `real_ip` bloğunu açın; yoksa Cloudflare adreslerini yasaklarsınız.)

**Bir yönetici/üye hesabı ele geçirildiyse**
1. Bakım modunu açın. 2. Hesabın parolasını sıfırlayın ve **tüm oturumları iptal edin**: `UPDATE users SET session_epoch=session_epoch+1 WHERE id=…;` (tüm üyeler için `WHERE 1`; herkes yeniden giriş yapar). 3. `Yönetim günlüğü`'nde şüpheli işlemleri (ayar, grup, menü, reklam, eklenti) inceleyin. 4. Reklam/HTML alanlarını, menü bağlantılarını, duyuruları, sayfaları kontrol edin. 5. Gizli anahtarları yenileyin: `app_secret` (`DELETE FROM settings WHERE k='app_secret'` → bir sonraki istekte yenisi üretilir), SMTP parolası, Google/Facebook/reCAPTCHA/Turnstile gizli anahtarları, veritabanı parolası (`config.php`). 6. Etkilenen üyelere bildirim (KVKK: ihlal bildirimi yükümlülüğünüzü hukuk danışmanınızla değerlendirin).

**Veri sızıntısı şüphesi (SQL dökümü, yedek)**: tüm üyeler için parola sıfırlama zorlayın (`UPDATE users SET pass_hash='' WHERE …` + toplu e-posta), `session_epoch` artırın, e-posta/IP verilerinin nelerin sızdığını belirleyip bildirim sürecini başlatın.

---

## 12) Uygulamanın yerleşik korumaları (özet)

* **SQL**: tüm sorgular PDO hazırlıklı (`emulate_prepares=false`); dinamik kısımlar (sıralama, `IN (…)`, alan adları) beyaz liste/`intval` ile.
* **XSS**: her çıktı `e()` ile kaçırılır; BBCode çıktısı etiket/öznitelik beyaz listesinden, adres şeması beyaz listesinden (`http(s)`, `mailto`, site içi yol) geçer; `[img]` site içi yol yalnızca resim klasörlerinden; JSON-LD `JSON_HEX_TAG`. **CSP**: `default-src 'self'`, `object-src 'none'`, `base-uri 'none'`, `form-action 'self'`, `frame-ancestors 'self'`. **Bilinen artık risk**: `script-src` hâlâ `'unsafe-inline'` içerir (satır içi betik/olay işleyicileri kullanılıyor); bu yüzden XSS koruması **çıktı kaçışına** dayanır — yeni kod yazarken her değişkeni `e()` ile kaçırın.
* **CSRF**: tüm durum değiştiren POST rotalarında belirteç (`_t` / `X-CSRF`, `hash_equals`); çerez `SameSite=Lax; HttpOnly` (+`Secure` HTTPS'te). Oturumsuz iki uç (çerez onayı, görüntülenme sayacı) aynı-site başlığı (`Sec-Fetch-Site`/`Origin`) + hız sınırı kullanır.
* **Oturum**: giriş/çıkışta kimlik yenilenir (`session_regenerate_id`), `use_strict_mode`, parola değişince/sıfırlanınca tüm oturumlar düşer (`session_epoch`), yasaklı/devre dışı hesabın oturumu anında geçersiz. Parolalar bcrypt (eski phpass girişte bcrypt'e yükseltilir).
* **Kaba kuvvet / bot**: hesap+adres, hesap geneli ve adres sayaçları; deneme hakkı parola bakılmadan önce ayrılır; CAPTCHA; kayıt zaman tuzağı + bot tuzağı + hız sınırı; parola sıfırlama hesap var/yok bilgisini sızdırmaz, jeton 192 bit + SHA-256 özet + 1 saat + tek kullanım.
* **Dosya yükleme**: uzantı beyaz listesi + gerçek MIME (`finfo`) + resimde `getimagesize` + **GD ile yeniden kodlama** (EXIF/çok biçimli saldırı temizlenir) + 30 MP sınırı; saklanan MIME beyaz listeden (`svg/html/xml` asla satır içi sunulmaz); sunum `nosniff` + `CSP: sandbox` + `Content-Disposition: attachment` (resim/PDF hariç) + yetki denetimi (özel konuşma ekleri yalnızca katılımcılara).
* **Yetki**: izinler sunucuda zorlanır (grup izin matrisi); moderatör, yönetici/moderatör hesaplarını düzenleyemez ve kimseyi Yönetici/Moderatör grubuna alamaz; yönetim rotaları `require_admin/require_mod/require_mod_cap` + CSRF.
* **Dış istekler (SSRF)**: yalnızca sabit https adresleri; yönlendirme izlenmez; yanıt boyutu sınırlı; TLS doğrulamalı.
* **E-posta**: kendi SMTP istemcisi; konu/ad base64 başlık kodlamalı; alıcı adresi CR/LF/`<>`'ten arındırılır → başlık/komut enjeksiyonu yok; alıcı yalnızca üyenin kendi adresi (veya yöneticinin tanımlı iletişim adresi): forum bir "e-posta aktarıcısı" değildir.
* **Entegrasyon API'si** (`/api/v1/`): oturum/çerez/CORS yok; anahtar yalnızca `Authorization: Bearer` başlığında (adres sorgusunda reddedilir), veritabanında yalnız SHA-256 özetiyle; kapsam + IP izin listesi + bitiş + iptal; anahtar başına dakika sınırı ve IP başına başarısız-deneme kilidi; yanıtlarda parola özeti/oturum/IP yok; e-posta ve özel alanlar yalnızca ilgili kapsamla; engel listesi yalnızca EKLENİR (API ile kaldırılamaz); giden eşitleme SSRF korumalı (IP sınıflama, DNS sabitleme, yönlendirme yok, TLS doğrulamalı, HMAC imzalı).
* **E-posta imzaları**: abonelikten çıkış/yeniden abonelik/sessize alma bağlantıları HMAC-SHA256 imzalı belirteçtir (adres belirteçte yok, kapsam imzanın içinde, `hash_equals`); iletiler imzalı Message-ID/VERP taşır (sahte "geri dönen posta" bir üyeyi etkileyemez); bülten yalnızca açık rızası olan ve engel listesinde olmayan üyelere gider.
* **Çok dilli arayüz**: dil paketi saf JSON veridir (anahtar/değer boyut ve karakter sınırlı; kod/dizin adı kısıtlı; PHP üretimi `var_export` ile); çeviriler her çıktıda `e()` ile kaçırılır (`__e()`, `__h()`); ziyaretçi sayfa önbelleği dil bazlıdır (`Vary: Accept-Language`).
* **Tema / «Ek CSS»**: yalnız yönetici; CSS HTML'e basılmaz, ayrı `/tema.css` (text/css, nosniff, çerezsiz) dosyasındadır; değişkenler tür beyaz listesiyle (renk/ölçü/gölge/yazı tipi) doğrulanır. Ek CSS'te `<`, `@import`, `expression()`, `javascript:`, dış adres (`//`, `://`), dizge-URL alan işlevler (`image-set()`, `src()`, `image()`, `cross-fade()`, `element()`, `paint()`) ve site dışı `url()` reddedilir; kaçışlar çözülmüş kopya üzerinde denetlenir; desen motoru hata verirse denetim ATLANMAZ (reddedilir). Not: site CSP'si `img-src *` olduğundan bu denetim tek savunmadır.
* **E-posta etkileşim eklentisi (kampanyalar)**: ana şalter KAPALI başlar; kuru çalıştırma ve acil durdurma; engel listesi ve bülten rızası her kampanyada (varsayılan kitle «yalnız rıza verenler»; «tüm aktif üyeler» kipi yalnızca yasal sorumluluk kutusu işaretlenince açılır); sunset (uzun süredir girmeyene pazarlama durur); saatlik/günlük/aylık ve üye başı sınırlar; doğum günü yalnız paylaşmaya izin verenlere; yönetim önizlemesi `sandbox` CSP'li (şablon HTML'i yönetici oturumunda betik çalıştıramaz).
* **Üye temizliği**: yalnız yönetici; yönetici/moderatör/kendi hesabı/yasaklı hesap ASLA silinmez; silmeden önce CSV yedeği (yazılamazsa silinmez); iki adımlı oturum-bağlı tek kullanımlık onay; acil durdurma + kuru çalıştırma; e-posta geri dönmesine dayalı silme yalnız forumun KENDİ gözlemlediği kaynaklardan (dış API kaynaklı bildirim yalnız posta engeller); «yıldırma» kapısı yalnız POST'ta, yönetici/moderatörden muaf, doğrulama ara sayfası geçerli CSRF olmadan gösterilmez.
* **Hizmet engelleme**: BBCode derinlik/etiket sınırı (kalıcı çökertme düzeltildi), tüm kullanıcı girdili düzenli ifadeler doğrusal, arama/kayıt/parola/şikâyet/önizleme hız sınırları, sayfa önbelleği yalnızca bilinen sorgu parametreleriyle.

---

## 13) Yayına almadan önce son kontrol listesi

- [ ] Site kökü `public/`; yukarıdaki `curl` denetimi hepsi 403/404
- [ ] `public/` içinde `index.php`/`router.php`/`assets/`/`.htaccess` dışında bir şey yok; `public/kur/` silindi
- [ ] `config.php`: `debug=false`, izin 640, `public/` DIŞINDA
- [ ] PHP 8.3/8.4; `display_errors=Off`, `expose_php=Off`, `disable_functions`, `open_basedir`
- [ ] MySQL kullanıcısı en az yetkili; 3306 dışarıya kapalı
- [ ] HTTPS + "HTTPS'e zorla"; HSTS başlığı geliyor; Cloudflare Full (strict)
- [ ] Gerçek IP doğru (Yönetim → Giriş güvenliği'nde ziyaretçi adresleri görünüyor)
- [ ] Yönetici IP kısıtı / Cloudflare Access; yönetici parolası uzun ve benzersiz
- [ ] Bot koruması (Turnstile/reCAPTCHA) + e-posta doğrulaması + SMTP/SPF/DKIM/DMARC
- [ ] Cron'lar çalışıyor (`mail_worker`, `bakim`); günlük döndürme; yedek + geri yükleme denendi
- [ ] `Yönetim → Pano → Sistem kontrolleri` kartında kırmızı/sarı yok
- [ ] API kullanılmıyorsa kapalı; kullanılıyorsa her anahtar en az kapsam + IP izin listesi + bitiş tarihli; eski/sızmış anahtar iptal edilmiş
- [ ] `storage/yedek/` ve `storage/` altındaki her şey web kökü dışında; `public/` içinde `_*.js`/`_*.php` geçici dosya yok
- [ ] (geliştirici sürümünde) `php tools/guvenlik_test.php --strict` temiz
