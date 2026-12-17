# YBS Forum — Dış Entegrasyon API'si (v1)

Forum üyelerini kendi ERP/CRM sisteminize («YBS sistemi») aktarmak, **doğru e-posta adreslerini** YBS **Reklam Yönetimi** (e-posta bülteni) modülüne vermek ve YBS tarafında bültenden çıkanları / geçersiz adresleri foruma geri bildirmek için kullanılır. İki mod **birlikte** çalışır:

| Mod | Kim başlatır | Ne zaman |
|---|---|---|
| **Çekme** (GET uç noktaları) | YBS | İstediği zaman (ör. her 15 dakikada bir) |
| **İtme** (isteğe bağlı) | Forum | Yönetimde belirlenen saatlerde (her 1/3/6/12/24 saatte ya da belirli saatlerde), imzalı toplu isteklerle |

> Tüm adresler `https://FORUM-ADRESİ/api/v1/…` biçimindedir. Bu belge `docs/` klasöründedir ve web'den yayınlanmaz.

---

## 1. DEĞİŞMEZLER (her uç nokta, eşitleme ve içe aktarma için geçerli)

1. **Bültenden çıkmış / engelli / geçersiz adres «pazarlama kişileri»ne ASLA girmez.** Eşitleme, tekrar çalıştırma, içe aktarma, API çağrısı — hiçbiri engeli kaldıramaz, hiçbiri bir üyenin bülten rızasını açamaz. **API'de engel kaldırma ucu YOKTUR.** Yeniden abonelik yalnız üyenin kendisinin çift onayıyla (e-postadaki bağlantı) olur.
2. YBS'ten gelen «çıkış / geçersiz / şikâyet» bildirimi foruma yalnız **eklenir** (`POST /suppressions`); adresin sahibi üyenin (adresi paylaşan tüm hesapların) bülten rızası **kapanır**. Mevcut kayıt yalnız **daha güçlü** bir nedene yükselir (`complaint` > `bounce_hard` > `unsubscribed` > `admin` > `bounce_soft`); zayıflatılamaz.
3. **«Doğru adres»** = hesap geçerli (`state='valid'`, yasaksız) **ve** e-posta sözdizimi geçerli **ve** engel listesinde yok **ve** açık rıza var (hesap ayarlarındaki «Haberler ve güncelleme e-postaları al»). Rızasız/engelli adresler üye aktarımında (CRM) görünebilir ama `marketing` alanı neden ile işaretlenir ve **reklam listesine hiç düşmez**.
4. Kişisel veri **en az ayrıcalıkla** verilir: kapsamlar ayrıdır (§4). E-posta yalnız `members:email`, özel profil alanları (ad-soyad, cep telefonu, kariyer, konum…) yalnız `members:profile` ile görünür. Doğum tarihi, IP adresi, parola özeti ve özel mesajlar hiçbir uç noktadan verilmez.
5. **Kaynak sabitlenir:** API'den eklenen her engel kaydının kaynağı sunucuda her zaman `ybs_api` yazılır (gövdedeki `source` alanı kabul edilir ama **yok sayılır**; serbest metin yalnız `note` alanındadır). **Dışarıdan bildirilen `bounce_hard` / `complaint` yalnız posta gönderimini engeller; üye silmeyi ya da hesap temizliğini tetiklemez.**
6. Güvenlik gereği **yönetici/moderatör hesaplarının adresi için `bounce_hard` ve `complaint` KABUL EDİLMEZ** (`protected_address`: bu nedenler parola sıfırlama gibi hesap kurtarma postasını da keser). `unsubscribed` kabul edilir.

---

## 2. Hızlı başlangıç

1. **Yönetim → Sistem → Entegrasyon (API)** sayfasını açın. API **varsayılan olarak KAPALIDIR**: «Genel ayarlar» bölümünde **«API'yi etkinleştir»** kutusunu işaretleyip kaydedin (kapalıyken `/api/v1/` — `ping` dahil — yalnız `503 api_disabled` verir).
2. **Yeni anahtar oluştur**: ad (ör. «YBS Reklam Yönetimi»), kapsamlar, **izinli IP adresi** (YBS sunucusunun çıkış adresi — şiddetle önerilir), isteğe bağlı bitiş tarihi (gg/aa/yyyy), dakikalık sınır. Anahtar **yalnız oluşturulurken BİR KEZ** gösterilir; kaybederseniz «Anahtarı yenile» ile yenisini üretirsiniz.
3. Deneyin:

```bash
curl -H "Authorization: Bearer ybsf_…" https://forum.ornek.com/api/v1/ping
```

```json
{"ok":true,"data":{"api":"ybs-forum","version":"1","time":"2026-11-25T14:03:00Z","forum":{"title":"…","url":"https://forum.ornek.com"},
 "key":{"id":3,"name":"YBS Reklam Yönetimi","scopes":["members:read","marketing:read","suppressions:write"],"expires_at":null,"rate_limit_per_minute":120},
 "changes":{"latest_id":1500}}}
```

> **Apache altında `Authorization` başlığı PHP'ye ulaşmıyorsa** (CGI/FastCGI): `public/.htaccess` içindeki `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` satırı bunu çözer (pakette hazırdır). Nginx + PHP-FPM'de ek ayar gerekmez.

---

## 3. Kimlik doğrulama ve güvenlik

* **Yalnız** `Authorization: Bearer <anahtar>` başlığı. **Adres sorgusunda anahtar kabul edilmez** (`?api_key=…`, `?access_token=…` → `400 key_in_query`; günlüklere sızar).
* Anahtar biçimi: `ybsf_` + 64 onaltılık karakter (256 bit rastgele). Sunucuda **düz saklanmaz**: yalnız SHA-256 özeti ve ilk 8 karakter (ayırt etmek için) tutulur; karşılaştırma sabit zamanlıdır; anahtar günlüğe yazılmaz.
* **HTTPS zorunlu** (ayar; `localhost` / `127.0.0.1` / `::1` muaf). Düz HTTP → `403 https_required`. Not: bu denetim kazara düz HTTP kullanımını önler; vekil başlığına (`X-Forwarded-Proto`, `CF-Visitor`) güvenir (Cloudflare «Flexible» uyumu için) — ağ saldırganına karşı koruma değildir, anahtarın gerçek korunması IP izin listesi ve TLS'tir.
* **IP izin listesi** (satır başına IP ya da CIDR; boş = her adres): dışı → `403 ip_not_allowed`.
* **Bitiş tarihi**: dolunca `401 expired_key`. **İptal**: anında `401 revoked_key` (geri alınamaz). **Yenile**: aynı kayıtta yeni gizli değer; eski anahtar **hemen** geçersiz.
* **Hız sınırı**: anahtar başına dakikada N istek (yönetimde; varsayılan 120) → `429 rate_limited` + `Retry-After`. Kimliği doğrulanmış her yanıtta `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset` (epoch) başlığı vardır.
* **Başarısız kimlik denemesi kilidi**: aynı IP'den (IPv6'da /64) 10 dakikada `api_fail_max` (varsayılan 10) başarısız deneme → o IP 10 dakika `429 locked_out`.
* Çerez/oturum **başlatılmaz**; **CORS yoktur** (tarayıcıdan çağrılamaz; `OPTIONS` ön kontrolü başarısız olur); her yanıt `Cache-Control: no-store`. **Yasaklı IP'ler** (Ayarlar → Güvenlik) API'ye de giremez. Bakım modunda API de `503` döner.
* Her istek kaydedilir (yol **sorgusuz**, kod, süre, anahtar, IP — **kişisel veri yok**); yönetimde son 100 istek görünür.

---

## 4. Kapsamlar (scopes)

| Kapsam | Verir |
|---|---|
| `members:read` | Üye listesi **e-postasız**: kimlik no, kullanıcı adı, durum, rol, gruplar, tarihler, sayaçlar, pazarlama durumu; `changes` akışı |
| `members:email` | Üyelerin e-posta adresleri (`members:read` ile birlikte) |
| `members:profile` | Özel profil alanları (ad-soyad, cep, kariyer, konum…) — **yalnız yönetici anahtarına verin** (`members:read` ile birlikte) |
| `marketing:read` | `GET /marketing/contacts` — **yalnız doğru adresler**; **e-posta, ad (ad-soyad profil alanı) ve üye numarası dahildir** |
| `suppressions:read` | `GET /suppressions` — engel listesi (adres, neden, kaynak, tarih). **Üye numarası** (adres↔üye eşleşmesi) yalnız anahtarda `members:email` de varsa verilir |
| `suppressions:write` | `POST /suppressions` — engel listesine **ekle** (kaldırma yok) |

Kapsamı olmayan uç nokta → `403 insufficient_scope` (`error.required_scope`). Kapsamsız alan yanıta **hiç girmez**.

---

## 5. Genel kurallar

* JSON, UTF-8. Başarı: `{"ok":true,"data":…}` (+ sayfalama alanları). Hata: `{"ok":false,"error":{"code":"…","message":"…"}}` — `code` sabittir (makine için), `message` forumun dilindedir (`Accept-Language`'e uyar).
* **Tarihler** makine biçimindedir: ISO 8601 UTC, `2026-11-25T14:03:00Z`. Süzgeçlerde (`updated_since`, `since`) ISO 8601 (`Z` ya da `±hh:mm`), yalnız tarih ya da unix saniyesi kabul edilir.
* E-posta adresleri **küçük harfe çevrilmiş (normalleştirilmiş)** verilir; `POST /suppressions`'ta da büyük/küçük harf fark etmez.
* **Sayfalama imleç tabanlıdır:** `limit` (1–500, varsayılan 100; 500'ü aşan değer 500'e kısılır) + yanıttaki `next_cursor` (opak; olduğu gibi geri gönderin). `next_cursor: null` = son sayfa.
* Yanıtlar 1,4 KB'ı aşar ve istemci `Accept-Encoding: gzip` gönderirse gzip'lidir.

### Hata kodları

| HTTP | `error.code` | Anlamı |
|---|---|---|
| 400 | `invalid_parameter` | Parametre geçersiz (`error.parameter` hangisi olduğunu söyler) |
| 400 | `invalid_json` | Gövde geçerli JSON değil |
| 400 | `key_in_query` | Anahtar adreste gönderilmiş |
| 401 | `missing_key` / `invalid_key` | Başlık yok / anahtar bilinmiyor ya da biçimsiz |
| 401 | `revoked_key` / `expired_key` | İptal edilmiş / süresi dolmuş |
| 403 | `ip_not_allowed` | IP izin listesi dışı |
| 403 | `insufficient_scope` | Kapsam yetersiz |
| 403 | `https_required` | Düz HTTP |
| 404 | `not_found` | Uç nokta / üye yok |
| 405 | `method_not_allowed` | Yöntem desteklenmiyor (`Allow` başlığı) |
| 409 | `cursor_ahead` | `since_id`, sunucudaki son numaradan büyük (yedekten dönülmüş olabilir → baştan eşitleyin) |
| 410 | `cursor_expired` | `since_id` artık saklanmıyor (→ üye listesini baştan çekin) |
| 413 | `payload_too_large` | Gövde 1 MB'tan büyük |
| 415 | `unsupported_media_type` | `Content-Type: application/json` değil |
| 422 | `validation_failed` / `too_many_items` | Gövde şekli hatalı / 500'den çok kayıt |
| 429 | `rate_limited` / `locked_out` | Hız sınırı / başarısız deneme kilidi (`Retry-After`) |
| 500 | `server_error` | Beklenmeyen hata (ayrıntı sunucu günlüğünde) |
| 503 | `api_disabled` | API kapalı (yönetici etkinleştirmedi / acil durum) |

---

## 6. Uç noktalar

### `GET /api/v1/ping`
Anahtarı doğrular: sürüm, sunucu zamanı, anahtar adı/kapsamları/bitişi, hız sınırı; `members:read` varsa `changes.latest_id`.

### `GET /api/v1/members` — `members:read`
Sorgu: `limit`, `cursor`, `updated_since` (verinin son değişim anından itibaren), `state` (`valid, email_confirm, moderated, rejected, disabled, banned`; virgülle birden çok).

```bash
curl -H "Authorization: Bearer $K" "https://forum.ornek.com/api/v1/members?limit=2&updated_since=2026-11-25T00:00:00Z"
```

```json
{"ok":true,"data":[
 {"id":24500,"username":"ali_veli","state":"valid","banned":false,"role":"member",
  "groups":[{"id":2,"title":"Üye"}],"joined_at":"2026-11-20T09:15:00Z","last_seen_at":"2026-11-25T13:50:00Z",
  "counters":{"messages":12,"reactions":3,"trophy_points":10,"warning_points":0},
  "updated_at":"2026-11-25T10:00:00Z",
  "marketing":{"eligible":true,"status":"subscribed","changed_at":"2026-11-25T10:00:00Z"},
  "email":"ali@ornek.com",
  "profile":{"location":"İzmir","website":"","fields":[{"key":"100","title":"Adınız Soyadınız","value":"Ali Veli"},{"key":"cep1","title":"Cep Numaranız","value":"05321112233"}]}}],
 "next_cursor":"YzE6MjQ1MDA","has_more":true,"count":1}
```

* `email` yalnız `members:email`, `profile` yalnız `members:profile` ile gelir (başka kapsamla bu alanlar hiç yoktur). Adresi olmayan üyede `email: null`.
* `role`: `member | moderator | admin`. `state`: `valid`, `email_confirm` (adres doğrulanmadı), `moderated` (onay bekliyor), `rejected`, `disabled`.
* **`marketing.status`:** `subscribed` (doğru adres, `eligible:true`) · `no_consent` (rıza yok) · `unsubscribed` (bültenden çıktı) · `bounced` (adres geçersiz / teslim hatası) · `complaint` (şikâyet) · `suppressed` (yönetici engeli) · `ineligible` (hesap geçerli/yasaksız değil ya da e-posta geçersiz). Yalnız `subscribed` pazarlamaya uygundur.
* `updated_at`: üyenin dışa verilen verisinin (e-posta, durum, grup, kullanıcı adı, profil, pazarlama durumu) forumca son görülen değişimi. **Sayaçlar (mesaj sayısı, son görülme) bunu etkilemez** — tazelemek için listeyi `updated_since` olmadan yeniden çekin.

### `GET /api/v1/members/{id}` — `members:read`
Tek üye (aynı biçim, `data` doğrudan nesnedir). Yok → `404 not_found`.

### `GET /api/v1/marketing/contacts` — `marketing:read`
**Yalnız doğru adresler.** Sorgu: `limit`, `cursor`.

```json
{"ok":true,"data":[{"member_id":24500,"email":"ali@ornek.com","name":"Ali Veli","consent_at":"2026-11-20T09:15:00Z","lang":"tr","source":"forum"}],
 "next_cursor":null,"has_more":false,"count":1}
```

* `name`: «ad-soyad» profil alanı (yönetimde seçilir), yoksa kullanıcı adı. `consent_at`: rıza açıldığı an (kaydı yoksa `null` — uydurulmaz). `lang`: üyenin dili (`tr`, `en`…).
* **Her çağrıda** hesap geçerliliği, e-posta sözdizimi, rıza ve engel listesi **o anda** denetlenir: bültenden çıkan biri bir sonraki çağrıda listede **yoktur**. Her sayfa engel listesine karşı iki kez denetlenir.

### `GET /api/v1/changes` — `members:read`
Artımlı eşitleme akışı. Sorgu: `since_id` (varsayılan 0), `limit` (≤ 500).

```json
{"ok":true,"data":[
 {"id":1501,"type":"created","member_id":24510,"at":"2026-11-25T14:00:00Z"},
 {"id":1502,"type":"suppressed","member_id":24500,"at":"2026-11-25T14:01:00Z"},
 {"id":1503,"type":"deleted","member_id":24400,"at":"2026-11-25T14:01:30Z"}],
 "next_since_id":1503,"latest_id":1503,"has_more":false,"count":3}
```

| `type` | Ne zaman |
|---|---|
| `created` | Yeni üye |
| `email_changed` | E-posta adresi değişti |
| `status_changed` | Durum / yasak / rol / grup değişti |
| `consent_changed` | Pazarlama durumu değişti: rıza açıldı/kapandı ya da hesap uygunluğu değişti |
| `suppressed` | Üyenin adresi **engel listesine girdi** (bültenden çıkış, geçersiz adres, şikâyet, yönetici engeli) |
| `updated` | Kullanıcı adı, konum, web sitesi ya da özel profil alanı değişti |
| `deleted` | Üye **silindi** — **mezar taşı**: yalnız `member_id`; başka hiçbir veri yoktur |

* Her satır `{id, type, member_id, at}`'tir; ayrıntı için `GET /members/{id}` çağrılır. Bir taramada bir üye için birden çok satır olabilir.
* Değişiklikler forumda **parmak izi taramasıyla** bulunur (çekirdeğe kanca yoktur): cron işçisi her 5 dakikada; ayrıca akış bayatsa (60 sn) bu çağrı taramayı kendisi çalıştırır — yani cron çalışmasa da akış taze kalır.
* **İlk tarama başlangıç çizgisidir:** mevcut üyeler için `created` yazılmaz. İlk dolumu `GET /members` ile yapın; sonra `latest_id`'den devam edin (aşağıdaki tarif).
* Akış numaraları **geri gitmez**. Eski kayıtlar 180 gün sonra budanır → bundan eski `since_id` için `410 cursor_expired`.

### `GET /api/v1/suppressions` — `suppressions:read`
Engel listesi. Sorgu: `since` (güncelleme anından itibaren), `cursor`, `limit`. Sıra: güncelleme anı, adres.

```json
{"ok":true,"data":[{"email":"kisi@ornek.com","reason":"unsubscribed","source":"link","member_id":24500,"created_at":"2026-11-20T09:00:00Z","updated_at":"2026-11-20T09:00:00Z"}],
 "next_cursor":null,"has_more":false,"count":1}
```
`reason`: `unsubscribed | bounce_hard | bounce_soft | complaint | admin`. `source`: `link` (e-postadaki bağlantı), `hesap`, `bounce_reader`, `ybs_api`, `admin`… Yönetici notları **verilmez**. `member_id` alanı **yalnız** anahtarda `members:email` kapsamı da varsa gelir (yoksa alan hiç yoktur); örnekte olduğu gibi tam biçim `members:email`'li anahtar içindir.

### `POST /api/v1/suppressions` — `suppressions:write`
`Content-Type: application/json`, en çok **500** kayıt, gövde ≤ 1 MB. Her kayıt ayrı ayrı denetlenip engel listesine yazılır; yoğun sunucuda bir çağrı saniyeler sürebilir (500 kayıt ≈ 5–10 sn) — **100'lük paketler önerilir** (istemci zaman aşımını ≥ 60 sn tutun). Çağrı tek veritabanı işlemidir: hata olursa hiçbir kayıt yazılmaz, aynı gövdeyi güvenle yeniden gönderebilirsiniz (idempotent).

```bash
curl -X POST -H "Authorization: Bearer $K" -H "Content-Type: application/json" \
  -d '{"items":[{"email":"kisi@ornek.com","reason":"unsubscribed","source":"ybs","note":"YBS bülten çıkışı"},{"email":"olu@ornek.com","reason":"bounce_hard"}]}' \
  https://forum.ornek.com/api/v1/suppressions
```

```json
{"ok":true,"data":{"added":1,"strengthened":1,"unchanged":0,"invalid":0,"errors":[]}}
```

* `reason`: **yalnız** `unsubscribed | bounce_hard | complaint`. `bounce_soft` ve `admin` API'den **kabul edilmez** (`reason_not_allowed`).
* **İdempotent:** aynı kayıt tekrar gönderilirse `unchanged`. Yeni adres → `added`; nedeni daha güçlü hâle gelen mevcut adres → `strengthened`; aynı ya da daha zayıf neden → `unchanged` (zayıflatma yok).
* Geçersiz satırlar `invalid` sayısına girer; `errors` (en çok 50) `{index, code}` listeler. Kodlar: `invalid_item` · `invalid_email` · `invalid_reason` · `reason_not_allowed` · `protected_address`.
* `source` alanı kabul edilir ama **yok sayılır** (sunucu `ybs_api` yazar); `note` ≤ 255 karakter.
* Adres bir üyeye (ya da aynı adresi paylaşan birkaç hesaba) aitse **hepsinin `mail_news` tercihi `0` olur** (rıza kapanır; asla açılmaz) ve akışta `suppressed` satırı oluşur.

---

## 7. YBS tarafı için eşitleme tarifi (çekme)

**İlk kurulum (bir kez)**
0. Forum sunucusunda **ilk taramayı elle başlatın**: `php tools/api_sync.php --scan` (≈ 23.000 üyede saniyeler sürer; yapılmazsa ilk `GET /changes` çağrısı yapar). Bu tarama başlangıç çizgisidir: mevcut üyeler için `created` yazılmaz.
1. `GET /ping` → `changes.latest_id`'yi **önce** kaydedin (sonradan olacak değişiklikleri kaçırmamak için).
2. `GET /members?limit=500` ile `next_cursor` bitene dek **tüm üyeleri** CRM'e aktarın (`marketing` alanını da saklayın).
3. `GET /marketing/contacts` ile **Reklam Yönetimi** listesini doldurun; `member_id`'yi saklayın.
4. `GET /suppressions` ile mevcut engel listesini YBS'in kendi «gönderilmez» listesine alın.

**Her döngü (ör. 5–15 dakikada bir)**
```
cursor = kayıtlı son_id
döngü:  r = GET /changes?since_id=cursor&limit=500
        her satır için member_id'yi tekilleştir:
           type == deleted        → CRM'den ve pazarlama listesinden SİL
           diğerleri              → GET /members/{id}; marketing.eligible == true ise listeye EKLE/GÜNCELLE (adres değiştiyse yeni adres),
                                    değilse (eligible:false) listeden ÇIKAR
        cursor = r.next_since_id (işlemeyi bitirdikten SONRA kaydedin)
        has_more ise döngüye devam
410 cursor_expired / 409 cursor_ahead → ilk kurulumu yeniden yapın
```
* Çıkış/geçersiz adres bildirimi için YBS'te: `POST /suppressions` (reason `unsubscribed` / `bounce_hard` / `complaint`). Forum onu **ekler**, üyenin rızasını kapatır; sonraki `GET /marketing/contacts` ve `changes` (`suppressed`) bunu yansıtır.
* **Dönemsel uzlaştırma** (günde bir): `GET /marketing/contacts`'ı baştan çekip YBS listesinde olup burada **olmayan** her adresi listeden çıkarın (kaçan bir olay olsa bile bülten rızası geri çekilmişleri göndermezsiniz).
* YBS kendi listesine adres **ekliyorsa** önce `GET /marketing/contacts`'taki üyeliği doğrulayın; forumda `eligible:false` olan adres YBS'e **hiçbir kaynaktan** (CSV, başka sistem) yeniden eklenmemelidir.

---

## 8. İtme (forum → YBS) — isteğe bağlı

**Yönetim → Entegrasyon → Eşitleme (itme)** sayfasında:

| Ayar | Açıklama |
|---|---|
| Hedef adres | YBS alıcı uç noktası (`http`/`https`) |
| İmza gizli anahtarı | HMAC-SHA256 için; «Yeni imza gizli anahtarı üret» ile üretilir, **bir kez** gösterilir |
| İtilecek veri | `members:read` (değişiklik listesi + üye nesneleri), `members:email`, `members:profile`, `marketing:read` (upsert/remove), `suppressions:read` (engel kayıtları; `member_id` yalnız `members:email` da seçiliyse) |
| Zamanlama | Her 1 / 3 / 6 / 12 / 24 saatte **ya da** belirli saatlerde (ör. `09:00, 18:30`), saat dilimi seçilebilir |
| Özel ağa izin ver | YBS yerel ağdaysa (aşağıya bakın) |
| Şimdi eşitle · Kuru çalıştırma · **Acil durdur** | Elle çalıştır / yalnız sayıları göster / tüm itmeyi durdur |

> «API'yi etkinleştir» yalnız **gelen** çağrıları (YBS → forum) yönetir; itme (forum → YBS) **ayrı** anahtarlarla yönetilir: «Zamanlanmış eşitleme etkin» ve «Acil durdur». İkisi de kapatılabilir.

**Cron** (sunucuda, her 5 dakikada; çalışma zamanını işçi kendisi karar verir):

```
*/5 * * * * php /yol/ybs-forum/tools/api_sync.php >/dev/null 2>&1
```
`php tools/api_sync.php --force` (zamanlamayı yok say), `--dry` (kuru çalıştırma), `--scan` (yalnız tarama), `--status` (durum JSON'u).

**İstek:** `POST <hedef adres>`, `Content-Type: application/json`, başlıklar: `X-YBS-Signature: t=<unix>, v1=<hex>` · `X-YBS-Batch: <paket no>` · `X-YBS-Attempt: <deneme>` · `X-YBS-Event: sync` · `User-Agent: YBS-Forum-Sync/1`.

```json
{"v":1,"event":"sync","batch":"9f3c1a7be2d04c55","attempt":1,"sent_at":"2026-11-25T14:03:00Z","site":"https://forum.ornek.com",
 "scopes":["members:read","marketing:read","suppressions:read"],"from_id":1500,"to_id":1503,
 "changes":[{"id":1501,"type":"created","member_id":24510,"at":"2026-11-25T14:00:00Z"}],
 "members":[ /* GET /members/{id} ile aynı nesneler (silinenler hariç) */ ],
 "marketing":{"upsert":[{"member_id":24510,"email":"yeni@ornek.com","name":"Yeni Üye","consent_at":"…","lang":"tr","source":"forum"}],
              "remove":[{"member_id":24500,"status":"unsubscribed"},{"member_id":24400,"status":"deleted"}]},
 "suppressions":[{"email":"kisi@ornek.com","reason":"unsubscribed","source":"link","at":"2026-11-25T14:01:00Z"}]}   /* member_id yalnız «members:email» da seçiliyse */
```
* **Paket ≤ 200 değişiklik** (+ ≤ 200 engel kaydı). Bölümler seçili kapsama göre gelir. `marketing.upsert` yalnız **doğru adresleri** taşır (engelli/rızasız adres **asla** girmez); `remove`, listeden çıkarılacak üyeleri nedeniyle söyler (`deleted` = üye silindi). `suppressions` alıcıya yalnız **eklenmesi** için bildirilir.
* **Alıcı:** imzayı doğrular; `2xx` döner (gövde önemsiz). `batch` numarası tekrar denemede **aynıdır** → alıcı tekilleştirebilir. İlk açılışta değişiklik akışı «şimdi»den başlar (geçmiş itilmez; ilk dolum çekmeyledir); mevcut **engel listesinin tamamı ilk itmede** gider.
* **Yeniden deneme:** başarısız (2xx dışı, zaman aşımı, bağlantı/TLS hatası, yönlendirme) paket 1 dk · 5 dk · 15 dk · 1 sa · 3 sa bekleyerek toplam **6 kez** denenir; altıncı başarısızlıkta **ölü mektup**: paket «dead», akış **durur**, yönetimde «Yeniden dene» / «Atla» düğmeleri belirir (atlanan paketi YBS `GET` ile çekebilir). Paket içeriği saklanmaz; her denemede aralıktan yeniden üretilir. **Teslimat günlüğü** yalnız sayı/aralık/kod içerir (kişisel veri yok).
* **SSRF koruması:** yalnız `http(s)`, kullanıcı bilgisi yok; adres çözümlenir ve çözülen **her** IP denetlenir; bağlantı **doğrulanmış IP'ye sabitlenir** (DNS yeniden bağlama koruması); **yönlendirme izlenmez**; zaman aşımı 10 sn; yanıt 64 KB ile sınırlı; vekil kullanılmaz. Bağlantı-yerel/metadata (`169.254.0.0/16`, `fe80::/10`, `100.100.100.200`, `fd00:ec2::254`), çok noktaya yayın, yerel kullanımlı NAT64 (`64:ff9b:1::/48`) ve ayrılmış aralıklar **her zaman reddedilir**. **Genel internet adresleri için `https://` zorunludur** (gövde e-posta/ad taşır; `http://` yalnızca özel ağda — «özel ağa izin ver» — kullanılabilir). Loopback ve özel ağ (`127/8`, `10/8`, `172.16/12`, `192.168/16`, `100.64/10`, `fc00::/7`, `::1`) yalnız **«özel ağa izin ver»** kutusu işaretliyse kabul edilir (YBS yerel ağdaysa).

### İmza doğrulama örnekleri

İmzalanan metin: `t` + `"."` + **ham gövde** (bayt bayt, JSON'u yeniden serileştirmeyin). Pencere: |şimdi − t| ≤ 300 sn.

**PHP**
```php
$hdr  = $_SERVER['HTTP_X_YBS_SIGNATURE'] ?? '';  $body = file_get_contents('php://input');
if (!preg_match('/^t=(\d{9,11}),\s*v1=([0-9a-f]{64})$/', $hdr, $m) || abs(time() - (int)$m[1]) > 300
    || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $body, $GIZLI_ANAHTAR), $m[2])) { http_response_code(401); exit; }
$paket = json_decode($body, true);   // aynı $paket['batch'] daha önce işlendiyse yok sayın
http_response_code(200);
```

**Python**
```python
import hmac, hashlib, re, time
def dogrula(header: str, body: bytes, gizli: str, tolerans: int = 300) -> bool:
    m = re.fullmatch(r"t=(\d{9,11}),\s*v1=([0-9a-f]{64})", header.strip())
    if not m or abs(time.time() - int(m.group(1))) > tolerans:
        return False
    beklenen = hmac.new(gizli.encode(), m.group(1).encode() + b"." + body, hashlib.sha256).hexdigest()
    return hmac.compare_digest(beklenen, m.group(2))
```

**Java (BeanShell uyumlu: jenerik/lambda yok)**
```java
import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;
import java.security.MessageDigest;

boolean dogrula(String header, String body, String gizli) throws Exception {
    java.util.regex.Matcher m = java.util.regex.Pattern.compile("^t=(\\d{9,11}),\\s*v1=([0-9a-f]{64})$").matcher(header.trim());
    if (!m.matches()) return false;
    long t = Long.parseLong(m.group(1));
    if (Math.abs(System.currentTimeMillis() / 1000L - t) > 300L) return false;
    Mac mac = Mac.getInstance("HmacSHA256");
    mac.init(new SecretKeySpec(gizli.getBytes("UTF-8"), "HmacSHA256"));
    byte[] ham = mac.doFinal((m.group(1) + "." + body).getBytes("UTF-8"));
    StringBuffer sb = new StringBuffer();
    for (int i = 0; i < ham.length; i++) sb.append(String.format("%02x", new Object[] { new Integer(ham[i] & 0xff) }));
    return MessageDigest.isEqual(sb.toString().getBytes("UTF-8"), m.group(2).getBytes("UTF-8"));
}
```

---

## 9. Manuel dışa aktarım (yedek yol)

**Yönetim → Entegrasyon → Dışa aktarım:** üyeleri **CSV/JSON** (kapsam seçimi: e-posta, profil alanları, yalnız geçerli üyeler) ve **pazarlama kişilerini (doğru adresler) CSV** indirin. Yalnız yönetici; aynı değişmezler geçerlidir (pazarlama CSV'sine yalnız doğru adresler girer; üye CSV'sinde `marketing_status` / `marketing_eligible` sütunları vardır); her indirme yönetim günlüğüne yazılır. CSV'de elektronik tablo formül enjeksiyonuna karşı `=`, `+`, `-`, `@` ile başlayan hücrelerin başına `'` konur; tarihler gg/aa/yyyy ss:dd, JSON'da ISO 8601'dir.

---

## 10. Güvenlik önerileri

* Her sisteme **ayrı anahtar** verin; **IP izni** yazın; gereksiz kapsam vermeyin. Özellikle `suppressions:write` ve `members:profile` anahtarlarını yalnız YBS sunucusunun IP'sine kilitleyin: `bounce_hard`/`complaint` bildirimi işlemsel postayı (parola sıfırlama, yanıt bildirimi) o adrese durdurur.
* Anahtarı sürüm denetimine, e-postaya, sohbete, adres sorgusuna **koymayın**; sızdıysa hemen **iptal edin** (anında geçersiz olur).
* Dönemsel olarak anahtarı **yenileyin**; kullanılmayanları **iptal edin** (son kullanım zamanı yönetimde görünür).
* İtme gizli anahtarını alıcıda gizli tutun; imzayı **her zaman** doğrulayın ve zaman penceresini uygulayın.
* «Özel ağa izin ver» yalnız hedefi **siz** belirliyorsanız açın.

## 11. Sorun giderme

| Belirti | Neden / çözüm |
|---|---|
| `503 api_disabled` | Yönetim → Entegrasyon (API) → «API'yi etkinleştir» |
| `401 missing_key` ama başlığı gönderiyorsunuz | Apache `Authorization`'ı düşürüyor → `.htaccess` satırı (§2) |
| `403 https_required` | `https://` adresini kullanın (vekil arkasındaysanız `X-Forwarded-Proto: https` iletilmeli) |
| `429 locked_out` | 10 dakikada çok sayıda hatalı anahtar; 10 dakika bekleyin, anahtarı düzeltin |
| `410 cursor_expired` / `409 cursor_ahead` | İlk kurulumu yeniden yapın (§7) |
| Akış bayat / `changes` boş | cron çalışmıyor olabilir (bu durumda çağrı taramayı kendisi yapar); `php tools/api_sync.php --status` |
| İtme «ölü paket» | Alıcıyı düzeltip «Yeniden dene»; `teslimat günlüğü`ndeki hata kodu nedenini söyler (`http_500`, `timeout`, `tls_error`, `redirect_not_followed`…) |
| `ssrf_private` | Hedef yerel/özel ağa çözülüyor → «özel ağa izin ver» |

**Sürüm politikası:** `/api/v1/` içinde alan **eklenebilir** (istemciniz bilinmeyen alanları yok saymalıdır); mevcut alanın anlamı/biçimi değişmez. Kırıcı değişiklik `/api/v2/` ile gelir.
