# Dil dosyaları / Language files

Kaynak dil Türkçe'dir; kodun içindeki Türkçe metin çeviri anahtarıdır (bkz. `app/lib/i18n.php` başlık açıklaması).

* `en.json` — yerleşik İngilizce: `{"meta": {...}, "strings": {"Türkçe metin": "English text"}}`
* `en/*.json` — İngilizce metinler, alan başına bir dosya (düz `{"Türkçe": "English"}` nesnesi). Hepsi birleştirilir.
* Diğer diller yönetim panelinden **dil paketi** (tek JSON dosyası: `meta` + `strings`) olarak yüklenir ve `storage/lang/<kod>/` altında saklanır.
* Çoğul: `__n('{n} yanıt', '{n} yanıt', $n)` — sözlük değeri `"{n} reply|{n} replies"` (dilin çoğul kuralına göre `|` ile ayrılmış biçimler).

## Birleştirme sırası ve ÇAKIŞAN anahtarlar

Sözlük dosyaları şu sırayla birleştirilir; aynı Türkçe anahtar birden çok dosyada varsa **SONRAKİ dosya kazanır** (kaybeden çeviri sessizce ezilir):

1. `lang/<kod>.json`
2. `lang/<kod>/*.json` (alfabetik: `api.json` < `diller.json` < `js.json` < `kurulum.json` < …)
3. `plugins/<eklenti>/lang/<kod>.json` (eklenti adına göre alfabetik)
4. `storage/lang/<kod>/pack.json` (yüklenen dil paketi)
5. `storage/lang/<kod>/override.json` (yönetim panelindeki «Metinleri düzenle» düzeltmeleri — her zaman en üstte)

Aynı anahtarı iki dosyada **farklı** çevirmeyin: `php tools/dil_tara.php --cakisan` (ya da `--hatalar`, `--dogrula=en`) çakışanları dosya adlarıyla listeler, çıkış kodu 1 olur. Aynı çeviriyle tekrar yalnız bilgidir ama gereksizdir; bir metnin çevirisini TEK dosyada tutun.
Ortak kısa sözcük iki bağlamda başka anlama geliyorsa (örn. «İptal» = *Cancel* / *Revoked*) çeviriyi değil **Türkçe metni** bağlama göre ayırın («İptal et» / «Yetkiyi iptal et»): anahtar tek, anlam tek olmalı.

## Dil paketi biçimi / Language pack format

Yeni dil = TEK bir JSON dosyası (veri; hiçbir kod çalıştırılmaz). Şablonu **Yönetim → Görünüm → Diller → «Şablonu indir»** ya da `php tools/dil_tara.php --export=de --cikti=de.json` ile üretin; doldurduktan sonra aynı sayfadan yükleyin (yüklemeden önce `php tools/dil_tara.php --paket=de.json` ile denetleyebilirsiniz).

```json
{
  "meta": {
    "code": "de", "name": "German", "native": "Deutsch", "version": "1.0", "author": "Ad Soyad",
    "dir": "ltr", "html": "de", "og": "de_DE",
    "plural": "one_other", "date": "d/m/Y", "datetime": "d/m/Y H:i", "time": "H:i", "dec": ",", "thou": ".",
    "fallback": "en"
  },
  "strings": { "Takip et": "Folgen", "{n} yanıt": "{n} Antwort|{n} Antworten" }
}
```

* `code`: `de`, `fr`, `pt-br` gibi (2–3 harf + isteğe bağlı alt etiket); `tr` ve `en` yerleşiktir, paketle değiştirilemez (düzeltmek için «Metinleri düzenle»).
* `plural`: `other` (1 biçim: ja, zh…), `one_other` (2: de, en, tr…), `fr` (2: 0 ve 1 tekil), `ru`/`pl`/`cs` (3), `ar` (6). Çoğul metinlerde değer biçimleri `|` ile ayırır (sayı = dilin kuralındaki biçim sayısı).
* `{ad}` yer tutucuları çeviride AYNEN kalır (yerleri değişebilir). Çeviriye HTML etiketi yazmayın (metin olarak gösterilir).
* Boş değer = «çevrilmemiş»: `fallback` dilindeki (varsayılan en), o da yoksa Türkçe özgün metin görünür. En çok 5 MB; anahtar ≤ 2000, değer ≤ 4000 karakter.
* `strings` bir JSON NESNESİ (`{"Türkçe metin": "çeviri"}`) olmalıdır; anahtarsız liste (`["a", "b"]`) reddedilir.
* `reference`, `orphans` ve `help` bölümleri (şablonda gelir) yüklemede yok sayılır.

