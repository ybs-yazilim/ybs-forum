# YBS Forum — Kurulum Rehberi

YBS Forum; PHP ve MySQL/MariaDB ile çalışan, hızlı ve güvenli bir forum yazılımıdır. Bu rehber, paketi kendi sunucunuza **birkaç dakikada** kurmanızı anlatır.

## 0. Dil / Language

**TR —** Forum **çok dillidir**: Türkçe ve İngilizce pakete yerleşik gelir. Kurulum sihirbazı **ilk adımda dil sorar** (Türkçe / English); seçtiğiniz dil hem sihirbazın hem de forumun varsayılan dili olur ve örnek veriler (grup, ödül ve uyarı adları, örnek forumlar, karşılama konusu, yardım ve yasal sayfalar) o dilde oluşturulur. Başka bir dil (Almanca, Arapça, Rusça…) **dil paketi** olarak sonradan eklenir: *Yönetim → Görünüm → Diller* sayfasından şablonu indirin, çevirin ve tek bir JSON dosyası olarak yükleyin (paketler yalnızca veri içerir, hiçbir kod çalıştırılmaz). Üyeler sayfanın altındaki dil seçiciyle istediği dili seçer; tarayıcı dili otomatik algılanabilir (*Ayarlar → Dil ve bölge*).

**EN —** The forum is **multilingual**: Turkish and English are built in. The installation wizard **asks for the language first** (Türkçe / English); the language you choose becomes the default language of both the wizard and the forum, and the sample data (group, trophy and warning names, sample forums, welcome topic, help and legal pages) is created in that language. Other languages (German, Arabic, Russian…) are added later as **language packs**: in *Admin → Appearance → Languages* download the template, translate it and upload it as a single JSON file (packs contain data only; no code is ever run). Members pick their language with the switcher at the bottom of the page; the browser language can be detected automatically (*Settings → Language and region*).

### Quick install (English)

1. **Requirements:** PHP 8.1+ (8.2+ recommended) with `pdo_mysql, mbstring, json, ctype, fileinfo, openssl, session, gd (JPEG+PNG)`, MySQL 5.7+/MariaDB 10.3+, Apache (mod_rewrite) or Nginx, HTTPS.
2. **Upload** the zip, unpack it and set the web server **document root to the `public/` folder** (`config.php`, `app/`, `db/`, `storage/` must not be reachable from the web). The web user must be able to create `config.php` and write to `storage/`.
3. **Create an empty database** (utf8mb4) and a user for it.
4. Open `https://your-site/kur/`, **choose English**, check the requirements, enter the database, site and administrator details, press *Start installation*. (Command line: `php tools/kur_cli.php --lang=en --db-name=… --db-user=… --site-title=… --site-url=… --admin-user=… --admin-email=…`.)
5. **Cron jobs** (shown at the end of the wizard): `* * * * * php …/tools/mail_worker.php` and `15 3 * * * php …/tools/bakim.php`.
6. In *Admin → Settings → E-mail* enter your SMTP details; edit the *Terms*, *Privacy policy* and *Cookie policy* pages (they are **general templates, not legal advice**); delete the `public/kur` folder; follow `deploy/GUVENLIK.md`.

## 1. Gereksinimler

| | Gerekli | Önerilen |
|---|---|---|
| PHP | 8.1 | **8.2 veya üstü** (güncel, yamalı sürüm) |
| Veritabanı | MySQL 5.7 / MariaDB 10.3 | MySQL 8 / MariaDB 10.6+ |
| PHP eklentileri | pdo_mysql, mbstring, json, ctype, fileinfo, openssl, session, gd (JPEG + PNG) | curl, GD WebP |
| Web sunucusu | Apache (mod_rewrite, `.htaccess` açık) veya Nginx | HTTPS (Let's Encrypt/Cloudflare) |
| Disk | 200 MB + eklerin boyutu | |

aaPanel, cPanel, Plesk gibi panellerin hepsiyle çalışır. Kurulum sihirbazı sunucunuzu otomatik denetler.

## 2. Dosyaları yükleyin

1. Zip dosyasını sunucunuza yükleyip açın (ör. `/www/wwwroot/forum.ornek.com/`).
2. **Site kök dizinini (document root) `public/` klasörüne ayarlayın.** Bu çok önemlidir: `config.php`, `db/`, `storage/` ve `app/` klasörleri internetten erişilebilir olmamalıdır.
   - aaPanel: Site → Ayarlar → Site dizini → Çalışma dizini: `/public`
   - cPanel: Alan adı → Document Root: `.../public`
3. Klasör izinleri: web sunucusu kullanıcısı proje klasöründe **config.php oluşturabilmeli** ve `storage/` klasörüne yazabilmelidir (ör. `chown -R www:www .` ve `storage/` için `chmod 750`).

## 3. Veritabanı oluşturun

Panelinizden boş bir veritabanı ve bir kullanıcı oluşturun (karakter seti `utf8mb4`). Kullanıcıya yalnızca bu veritabanı için yetki verin (SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP).

## 4. Kurulum sihirbazı

Tarayıcıdan `https://forum.ornek.com/kur/` adresini açın:

1. **Dil** — Türkçe ya da English (sihirbazın ve forumun varsayılan dili; sonradan Yönetim → Diller sayfasından değişir ve yeni diller eklenir).
2. **Gereksinimler** — kırmızı satır kalmamalı.
3. **Bilgiler** — veritabanı bilgileri («Bağlantıyı sına» düğmesi var), site adı, site adresi, yönetici kullanıcı adı / e-posta / parola.
4. **Tamamlandı** — kurulum bittiğinde yapılacaklar listesi görünür.

Sihirbaz yalnızca **boş** bir veritabanına kurulum yapar; mevcut verilerinize dokunmaz. Kurulum bitince kendini kilitler (`storage/kurulum.kilit`). Güvenlik için sunucudan `public/kur` klasörünü silin.

> Kurulum bitmeden siteyi herkese açık yayınlamak zorundaysanız `storage/kurulum.anahtar` dosyası oluşturup içine rastgele bir metin yazın; sihirbaz bu metni soracaktır.

### Komut satırından kurulum (isteğe bağlı)

```bash
php tools/kur_cli.php --db-host=localhost --db-name=forum --db-user=kullanici --db-pass='...' \
  --site-title="Forum Adı" --site-url=https://forum.ornek.com \
  --admin-user=yonetici --admin-email=ben@ornek.com --admin-pass='...' [--lang=tr|en]
```

`--lang=en` kurulumu İngilizce yapar (varsayılan `tr`): iletiler, örnek veriler ve `lang_default` ayarı seçilen dilde olur. / `--lang=en` installs in English (default `tr`).

## 5. Zamanlanmış görevler (cron)

Kurulum sonunda ekranda yolunuza göre hazır satırlar gösterilir. Örnek:

```
* * * * * php /www/wwwroot/forum.ornek.com/tools/mail_worker.php >/dev/null 2>&1
15 3 * * * php /www/wwwroot/forum.ornek.com/tools/bakim.php >/dev/null 2>&1
*/10 * * * * php /www/wwwroot/forum.ornek.com/tools/bounce_worker.php >/dev/null 2>&1
30 4 * * * php /www/wwwroot/forum.ornek.com/tools/temizlik.php >/dev/null 2>&1
*/5 * * * * php /www/wwwroot/forum.ornek.com/tools/api_sync.php >/dev/null 2>&1
```

`bounce_worker.php` (geri dönen e-posta kutusunu okur; Ayarlar → Geri dönen posta kutusu tanımlıysa çalışır), `temizlik.php` (Yönetim → Üyeler → Üye temizliği; otomatik silme politikası varsayılan olarak kısıtlıdır, ilk günlerde «kuru çalıştırma» ile deneyin), `api_sync.php` (Yönetim → Sistem → Entegrasyon (API); API varsayılan KAPALIDIR). Kapalı özelliklerin işçileri hemen çıkar, zararsızdır. / The bounce, cleanup and API-sync workers exit immediately when their features are off.

`mail_worker.php` bildirim e-postalarını ve parola sıfırlamayı gönderir (ve «E-posta Etkileşim» eklentisinin kampanya zamanlayıcısını çalıştırır); **çalışmazsa e-postalar gitmez.** `bounce_worker.php` yalnız Ayarlar → *Geri dönen posta kutusu* AÇIKSA iş yapar: geri dönen/şikâyet edilen iletileri okuyup adresleri engel listesine yazar (üye silmez).

## 6. İlk ayarlar

- **Yönetim paneli:** `https://forum.ornek.com/yonetim/`
- **Ayarlar → E-posta:** SMTP bilgilerinizi girin, «Test e-postası» ile deneyin, sonra **E-posta gönderimini aç**. Ardından Ayarlar → Üyelik'ten e-posta doğrulamasını açabilirsiniz.
- **Forumlar:** kendi kategori/forum yapınızı kurun; örnek yapıyı silebilirsiniz.
- **Sayfalar:** «Şartlar ve kurallar», «Gizlilik politikası», «Çerez politikası» metinleri **şablondur**; kendi bilgilerinize göre düzenleyin ve hukuki gözden geçirme yaptırın.
- **Ayarlar → Genel:** logo (`/assets/` altına dosyanızı koyup adresini yazın), alt bilgi, firma unvanı.
- **Görünüm → Diller:** dilleri etkinleştirin/pasifleştirin, varsayılan dili seçin, **dil paketi yükleyin** (yeni dil), herhangi bir dildeki metinleri tek tek düzeltin («Metinleri düzenle»). Çeviri şablonu bu sayfadan (ya da `php tools/dil_tara.php --export=de`) indirilir; paketi yüklemeden denetlemek için `php tools/dil_tara.php --paket=dosya.json`. Çeviri düzeltmeleriniz `storage/lang/` altında saklanır (güncellemede ezilmez).
- **Ayarlar → Güvenlik:** HTTPS'e zorla, giriş güvenliği, CAPTCHA (yerleşik soru ya da reCAPTCHA / Turnstile).

## 7. Güvenlik denetim listesi

Ayrıntılı rehber: `deploy/GUVENLIK.md`. Kısaca:

- [ ] Site kökü `public/` ve `config.php` internetten açılmıyor (`https://forum.ornek.com/config.php` → 404 olmalı).
- [ ] HTTPS açık; Ayarlar → Güvenlik → «HTTPS'e zorla» işaretli.
- [ ] `config.php` içinde `'debug' => false`.
- [ ] PHP güncel (8.2+), `display_errors=Off`, `expose_php=Off`.
- [ ] `public/kur` klasörü silindi.
- [ ] Veritabanı kullanıcısı yalnızca bu veritabanına yetkili.
- [ ] Düzenli yedek: veritabanı + `storage/` (ekler, avatarlar) + `config.php`.

## 8. Güncelleme

1. Veritabanını ve `storage/` klasörünü yedekleyin.
2. Yeni paketteki dosyaları üzerine kopyalayın (**`config.php` ve `storage/` klasörünü ezmeyin**; yüklediğiniz dil paketleri ve metin düzeltmeleriniz `storage/lang/` altında kalır, yerleşik çeviriler `lang/` klasöründedir).
3. `php tools/sema_guncelle.php` komutunu çalıştırın (eksik tablo/sütunları ekler, veri silmez).
4. Yönetim → Araçlar → Önbelleği temizle.

## 9. Sorun giderme

| Belirti | Çözüm |
|---|---|
| Beyaz sayfa / 500 | `storage/logs/php-error.log` dosyasına bakın (Yönetim → Sistem → Sunucu hata günlüğü). |
| Her adres 404 veriyor | Apache'de `AllowOverride All` ve `mod_rewrite` açık olmalı; Nginx'te `deploy/nginx-ornek.conf` kullanın. |
| E-posta gitmiyor | Ayarlar → E-posta'da SMTP + «E-posta gönderimini aç»; cron'daki `mail_worker.php` çalışıyor mu? |
| Resim yüklenmiyor | PHP `gd` eklentisi, `upload_max_filesize` / `post_max_size` ve `storage/` yazma izni. |
| Sihirbaz «kurulum yapılmış» diyor | `config.php` ya da `storage/kurulum.kilit` var; yeniden kurmak için ikisini de (ve boş bir veritabanını) hazırlayın. |
| Dil paketi yüklenmiyor | JSON, UTF-8 ve en çok 5 MB olmalı; `meta.code` (örn. `de`) geçerli olmalı, `tr`/`en` kodlu paket yüklenemez; `storage/lang/` yazılabilir olmalı. Raporu yükleme sonrası Diller sayfasında görürsünüz. |

## 10. Teknik özet

PHP 8.1+ (çatısız, kendi çekirdeği), PDO ile MySQL/MariaDB, saf JavaScript (jQuery/React yok), kendi CSS'i (açık/koyu tema, mobil uyumlu). Tüm veritabanı sorguları hazırlıklı ifadelerle çalışır; çıktılar kaçışlanır; formlarda CSRF koruması, giriş için kaba kuvvet koruması ve CAPTCHA, yüklenen resimler yeniden kodlanır. Eklenti sistemi için `docs/EKLENTI.md` dosyasına bakın.
