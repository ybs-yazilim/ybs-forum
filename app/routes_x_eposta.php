<?php
declare(strict_types=1);
/**
 * E-POSTA: yönetim sayfaları + abonelik uçları (public/index.php `routes_x_*.php` dosyalarını kendiliğinden yükler). Mantık: app/lib/mail.php, mail_smtp.php, mail_tpl.php, bounce.php.
 *
 * Yönetim (yalnız yönetici; her POST: csrf_check() + require_admin() EN BAŞTA, işlemler mod_log ile günlüklü):
 *   /yonetim/eposta/                       Genel bakış (kuyruk, saatlik hak, engel listesi sayıları, geri dönenler, çıkış oranı, kampanya istatistiği [eklenti])
 *   /yonetim/eposta/kuyruk/                Kuyruk listesi (süzgeç + iptal) · POST /yonetim/eposta/yeniden/ · /temizle/ · /devam/ · /kuyruk/iptal/<no>/
 *   /yonetim/eposta/engel-listesi/         Engel listesi (arama, neden süzgeci, CSV dışa aktarma, elle ekleme, ONAYLI kaldırma — suppress.php kural 2b)
 *   /yonetim/eposta/geri-donenler/         Geri dönen postalar (bounce) özeti · «Şimdi çalıştır» · «Bağlantıyı sına» (AJAX)
 *   /yonetim/eposta/teslim/                Teslim edilebilirlik denetimi: SPF/DKIM/DMARC (dns_get_record) + öneriler + dahili DKIM anahtarı
 *   Ayarlar: /yonetim/ayarlar/eposta/ (SMTP + sınırlar + marka) ve /yonetim/ayarlar/geridonen/ (IMAP/POP3 kutusu)
 * Herkese açık (oturumsuz; belirteç imzalı, HMAC — bkz. mail_token_make): /eposta/cik/<belirteç>/ (GET = onay sayfası, durum DEĞİŞTİRMEZ · POST = çıkış; RFC 8058 tek-tık POST),
 *   /eposta/yeniden/<belirteç>/ (çift onay: giriş + e-postadaki bağlantı), /eposta/sessiz/<belirteç>/ (bir konunun e-postalarını kapat),
 *   /eposta/izin/<belirteç>/ (izin isteği: GET onay sayfası, POST «Evet/Hayır»; 60 gün geçerli, adrese bağlı).
 */
require_once __DIR__ . '/lib/bounce.php';

// ================================================================ menü + ayar şeması
add_filter('admin_menu_core', function (array $m): array {
    $gS = N_('Ayarlar'); $gE = N_('E-posta');
    foreach ($m[$gS] ?? [] as $i => $it) if (in_array($it[0], ['/yonetim/eposta/', '/yonetim/ayarlar/eposta/', '/yonetim/ayarlar/geridonen/'], true)) unset($m[$gS][$i]);
    if (isset($m[$gS])) $m[$gS] = array_values($m[$gS]);
    $m[$gE] = [['/yonetim/eposta/', N_('Genel bakış'), 'mail', 'admin'], ['/yonetim/eposta/kuyruk/', N_('Kuyruk'), 'inbox', 'admin'], ['/yonetim/eposta/engel-listesi/', N_('Engel listesi'), 'ban', 'admin'],
        ['/yonetim/eposta/geri-donenler/', N_('Geri dönenler'), 'alert', 'admin'], ['/yonetim/eposta/teslim/', N_('Teslim edilebilirlik'), 'shield', 'admin'],
        ['/yonetim/ayarlar/eposta/', N_('E-posta ayarları'), 'send', 'admin'], ['/yonetim/ayarlar/geridonen/', N_('Geri dönen posta kutusu'), 'gear', 'admin']];
    return $m;
}, 20);
add_filter('settings_schema', function (array $s): array {
    $d = mail_defaults();
    if (isset($s['eposta'])) {
        $s['eposta']['desc'] = N_('Bildirim, bülten ve parola sıfırlama e-postalarının gönderimi: SMTP, saatlik sınır, teslim edilebilirlik ve görünüm.');
        $s['eposta']['fields'] = array_merge($s['eposta']['fields'], [
            ['mail_reply_to', N_('Yanıt adresi (Reply-To)'), 'text', $d['mail_reply_to'], N_('Üyeler e-postayı yanıtlarsa gideceği adres. Boşsa gönderen adresi kullanılır.')],
            ['mail_bounce_address', N_('Geri dönen posta adresi (zarf göndereni)'), 'text', $d['mail_bounce_address'], N_('Teslim edilemeyen iletilerin döneceği adres (örn. bounce@alanadiniz.com). Boşsa gönderen adresi kullanılır. «Geri dönen posta kutusu» ayarları bu adresin kutusunu okur.')],
            ['mail_verp', N_('VERP: zarf adresine imzalı kuyruk kimliği ekle'), 'bool', $d['mail_verp'], N_('Geri dönen posta doğrudan ilgili iletiye bağlanır (sahte geri dönen postaya karşı ek güvence). Posta sunucunuz «+» adreslemesini desteklemiyorsa KAPALI bırakın.')],
            ['mail_hourly_limit', N_('Saatte en çok e-posta (kayan 60 dakika)'), 'number', $d['mail_hourly_limit'], N_('Doğrulama, parola sıfırlama ve özel mesaj e-postaları bu sınıra DAHİL DEĞİLDİR (her zaman öncelikli gider). Yanıt/uyarı bildirimleri ve tüm bülten/kampanya e-postaları dahildir; sınır dolunca kalanlar kuyrukta bekler.')],
            ['mail_reserve_pct', N_('Yanıt/uyarı bildirimleri için ayrılan pay (%)'), 'number', $d['mail_reserve_pct'], N_('Saatlik sınırın bu kadarı kampanyalara KAPALIDIR; yanıt ve uyarı bildirimleri her zaman yer bulur (0-90).')],
            ['mail_pacing', N_('Bülten iletilerini saate yay'), 'bool', $d['mail_pacing'], N_('Açıkken kampanya iletileri saatlik kotaya göre eşit aralıkla (örn. 30 sn) gönderilir; ani yığılma spam filtrelerini tetikler.')],
            ['mail_pause_ms', N_('İletiler arası bekleme (ms)'), 'number', $d['mail_pause_ms'], N_('Her iletiden sonra kısa bekleme (0-5000).')],
            ['mail_reply_window', N_('Yanıt bildirimlerini toplulaştırma süresi (dk)'), 'number', $d['mail_reply_window'], N_('Aynı konuya bu süre içinde gelen birden çok yanıt TEK e-posta olur («3 yeni yanıt»). Üye konuyu okuyana kadar aynı konudan ikinci e-posta gitmez. 0 = bekleme yok.')],
            ['mail_reply_per_day', N_('Üye başına günlük en çok yanıt e-postası'), 'number', $d['mail_reply_per_day'], N_('Bir üyeye bir günde en çok bu kadar yanıt bildirimi gider (kötüye kullanıma karşı).')],
            ['dkim_selector', N_('DKIM seçici (selector)'), 'text', $d['dkim_selector'], N_('DNS\'te «seçici._domainkey.alanadi» kaydının adı. Dahili DKIM imzası ve denetim sayfası bunu kullanır (E-posta → Teslim edilebilirlik).')],
            ['dkim_domain', N_('DKIM alan adı (d=)'), 'text', $d['dkim_domain'], N_('Boşsa gönderen adresinin alan adı kullanılır (DMARC hizası için aynı kalmalı).')],
            ['mail_brand_color', N_('E-posta marka rengi'), 'color', $d['mail_brand_color'], N_('E-postadaki üst şerit ve düğme rengi (e-posta istemcileri CSS değişkeni desteklemediği için sabit renktir).')],
            ['mail_logo_url', N_('E-posta logo adresi (PNG/JPG)'), 'url', $d['mail_logo_url'], N_('https://… ile başlayan tam adres. Boşsa forum adı yazı olarak gösterilir. (SVG logolar çoğu e-posta istemcisinde görünmez.)')],
            ['mail_company_address', N_('Firma posta adresi (e-posta altbilgisi)'), 'textarea', $d['mail_company_address'], N_('ETK/KVKK gereği ticari e-postalarda gönderen kimliği ve adres bulunmalıdır; her iletinin altına eklenir.')],
        ]);
    }
    $s['geridonen'] = ['title' => N_('Geri dönen posta kutusu'), 'icon' => '📬', 'desc' => N_('Teslim edilemeyen iletilerin (bounce) döndüğü posta kutusunu (IMAP ya da POP3) okuyup geçersiz adresleri engel listesine yazar. Cron: */10 * * * * php tools/bounce_worker.php'),
        'note' => 'em_bounce_settings_note', 'fields' => [
        ['bounce_enabled', N_('Geri dönen postaları oku'), 'bool', $d['bounce_enabled'], N_('Kapalıyken bounce_worker hiçbir şey yapmaz.')],
        ['bounce_protocol', N_('Protokol'), 'select', $d['bounce_protocol'], N_('POP3\'te işlenen iletiler silinir (POP3 okundu işareti tutmaz).'), ['imap' => N_('IMAP'), 'pop3' => N_('POP3')]],
        ['bounce_host', N_('Sunucu'), 'text', $d['bounce_host'], N_('Örnek: mail.alanadiniz.com')],
        ['bounce_port', N_('Kapı numarası'), 'number', $d['bounce_port'], N_('IMAP: 993 (SSL) / 143 (STARTTLS) · POP3: 995 (SSL) / 110 (STARTTLS)')],
        ['bounce_secure', N_('Şifreleme'), 'select', $d['bounce_secure'], N_('Sertifika ve ana makine adı HER ZAMAN doğrulanır. «Yok» yalnız yerel sınama içindir; parola düz metin gider.'), ['ssl' => N_('SSL/TLS'), 'tls' => N_('STARTTLS'), 'none' => N_('Yok (önerilmez)')]],
        ['bounce_user', N_('Kullanıcı adı'), 'text', $d['bounce_user'], ''],
        ['bounce_pass', N_('Parola'), 'secret', '', N_('Kayıtlıysa boş bırakın; değiştirmek için yeni parola yazın.')],
        ['bounce_folder', N_('Klasör (IMAP)'), 'text', $d['bounce_folder'], N_('Okunacak klasör; genellikle INBOX.')],
        ['bounce_after', N_('İşlenen iletiler'), 'select', $d['bounce_after'], N_('IMAP: okundu işaretle / «İşlendi» klasörüne taşı / sil.'), ['move' => N_('İşlendi klasörüne taşı'), 'seen' => N_('Yalnız okundu işaretle'), 'delete' => N_('Sil')]],
        ['bounce_done_folder', N_('«İşlendi» klasörünün adı'), 'text', $d['bounce_done_folder'], N_('Yoksa oluşturulur.')],
        ['bounce_max_run', N_('Her çalışmada en çok ileti'), 'number', $d['bounce_max_run'], N_('Sunucuyu yormamak için (1-1000).')],
        ['bounce_max_kb', N_('İleti başına okunacak en çok boyut (KB)'), 'number', $d['bounce_max_kb'], N_('Büyük iletilerin yalnız başı okunur (32-4096).')],
        ['bounce_unsigned', N_('İmzasız geri dönenler'), 'select', $d['bounce_unsigned'], N_('Gönderdiğimiz iletilerin imzalı Message-ID\'sini taşımayan geri dönenler: yalnız gerçek DSN yapısındaysa VE adres son 30 günde bize ait bir iletiye gittiyse kabul edilir; «yoksay» seçilirse hiçbiri işlenmez (en güvenlisi, ama imza taşımayan eski MTA\'larda kalıcı hatalar kaçabilir).'), ['dsn' => N_('DSN yapısındaysa kabul et'), 'ignore' => N_('Yoksay (yalnız imzalılar)')]],
    ]];
    return $s;
});
/** «Geri dönen posta kutusu» ayar sayfasının üstü: son çalışma durumu + «Bağlantıyı sına» (AJAX) + izleme bağlantısı. */
function em_bounce_settings_note(): string
{
    $st = (array)(mail_state()['bounce_last'] ?? []); $tk = e(csrf_token());
    $h = '<section class="card" style="margin-bottom:14px"><div class="card-b"><div class="row" style="gap:12px;align-items:center;flex-wrap:wrap"><button type="button" class="btn sm" id="bsina" data-t="' . $tk . '">' . __e('Bağlantıyı sına') . '</button>'
        . '<span id="bsonuc" class="hint">' . ($st ? e(em_bounce_status_text($st)) : __e('Henüz çalışmadı.')) . '</span><a class="btn ghost sm" href="/yonetim/eposta/geri-donenler/">' . __e('Geri dönenler özeti') . '</a></div>'
        . '<p class="hint" style="margin-top:8px">' . __e('«Bağlantıyı sına» kaydedilmiş ayarlarla bağlanır, oturum açar ve bekleyen ileti sayısını gösterir; hiçbir şeyi değiştirmez. Önce ayarları kaydedin.') . '</p></div></section>'
        . '<script>(function(){var b=document.getElementById("bsina"),o=document.getElementById("bsonuc");if(!b)return;b.addEventListener("click",function(){b.disabled=true;o.textContent=' . json_encode(__('Bağlanıyor…'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        . 'var f=new FormData();f.append("_t",b.getAttribute("data-t"));fetch("/yonetim/eposta/geri-donenler/sina/",{method:"POST",body:f,credentials:"same-origin",headers:{"Accept":"application/json","X-Requested-With":"fetch"}}).then(function(r){return r.json()})'
        . '.then(function(j){o.textContent=j.msg||"";o.style.color=j.ok?"var(--a-ok,green)":"var(--a-err,red)";b.disabled=false}).catch(function(){o.textContent=' . json_encode(__('Bağlantı kurulamadı.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';b.disabled=false})})})();</script>';
    return $h;
}
function em_bounce_status_text(array $st): string
{
    if (!$st) return __('Henüz çalışmadı.');
    $when = fdatetime((int)($st['at'] ?? 0));
    if (($st['error'] ?? '') === 'disabled') return __('{zaman}: kapalı.', ['zaman' => $when]);
    if (($st['error'] ?? '') !== '') return __('{zaman}: HATA — {hata}', ['zaman' => $when, 'hata' => (string)$st['error']]);
    return __('{zaman}: {n} ileti işlendi (kalıcı {k}, geçici {g}, şikâyet {s}, otomatik yanıt {o}, reddedilen {r}).', ['zaman' => $when, 'n' => (int)($st['fetched'] ?? 0), 'k' => (int)($st['hard'] ?? 0), 'g' => (int)($st['soft'] ?? 0), 's' => (int)($st['complaint'] ?? 0), 'o' => (int)($st['auto'] ?? 0), 'r' => (int)($st['rejected'] ?? 0)]);
}

// ================================================================ yardımcılar
function em_badge(string $txt, string $cls = ''): string { return '<span class="prefix ' . e($cls) . '">' . e($txt) . '</span>'; }
function em_reason_badge(string $r): string { return em_badge((string)(mail_suppress_reasons()[$r] ?? $r), ['unsubscribed' => 'orange', 'bounce_hard' => 'red', 'complaint' => 'red', 'bounce_soft' => '', 'admin' => 'orange'][$r] ?? ''); }
function em_tile(string $label, string $value, string $cls = '', string $sub = ''): string
{
    return '<div class="tile ' . e($cls) . '"><div class="l">' . e($label) . '</div><div class="n">' . $value . '</div>' . ($sub !== '' ? '<div class="s">' . $sub . '</div>' : '') . '</div>';
}
function em_tabs(string $cur): string
{
    return adm_tabs(array_merge([['gen', __('Genel bakış'), '/yonetim/eposta/'], ['kuyruk', __('Kuyruk'), '/yonetim/eposta/kuyruk/'], ['engel', __('Engel listesi'), '/yonetim/eposta/engel-listesi/'], ['geri', __('Geri dönenler'), '/yonetim/eposta/geri-donenler/'],
        ['teslim', __('Teslim edilebilirlik'), '/yonetim/eposta/teslim/']], em_route_exists('/yonetim/eposta/kampanyalar/') ? [['kamp', __('Kampanyalar'), '/yonetim/eposta/kampanyalar/']] : []), $cur);
}
/** Bir yönetim yolu (rota) kayıtlı mı? (başka ajanların sayfalarına koşullu bağlantı) */
function em_route_exists(string $path): bool { global $ROUTES; foreach ($ROUTES ?? [] as [$m, $p]) if ($m === 'GET' && $p === $path) return true; return false; }
/** CSV hücresi: elektronik tablo formül enjeksiyonuna karşı = + - @ ile başlayanlar kesme işaretiyle başlatılır. */
function em_csv_cell($v): string { $s = (string)$v; return $s !== '' && strpbrk($s[0], "=+-@\t\r") !== false ? "'" . $s : $s; }
function em_json(array $d, int $code = 200): never { json_out($d, $code); exit; }

// ================================================================ 1) GENEL BAKIŞ
route('GET', '/yonetim/eposta/', function () {
    require_admin(); $now = time(); $b = mail_budget($now); $cnt = mail_queue_counts(); $st = mail_state(); $last = (array)($st['last_run'] ?? []);
    $on = setting('mail_enabled') === '1'; $paused = (int)($st['pause_until'] ?? 0) > $now;
    $h = '<h1 class="page">' . __e('E-posta') . '</h1><p class="lead">' . __e('Bildirim, bülten ve parola sıfırlama e-postaları isteği yavaşlatmamak için önce kuyruğa yazılır; sunucuda <code>php tools/mail_worker.php</code> her dakika çalıştırılmalıdır (cron). Doğrulama, parola sıfırlama ve özel mesaj e-postaları saatlik sınıra dahil değildir ve her zaman öncelikli gider.') . '</p>' . em_tabs('gen');
    // ---- uyarılar
    $warn = [];
    if (!$on) $warn[] = ['warn', __('E-posta gönderimi KAPALI: iletiler gönderilmez, yalnız günlük dosyasına yazılır.'), '/yonetim/ayarlar/eposta/'];
    if ($paused) $warn[] = ['bad', __('Gönderim duraklatıldı: {hata}', ['hata' => (string)($st['last_error'] ?? '')]) . ' ' . __('({zaman} sonra yeniden denenecek)', ['zaman' => fdatetime((int)$st['pause_until'])]), '/yonetim/ayarlar/eposta/'];
    elseif ($cnt['due'] > 0 && $on && $now - (int)($last['at'] ?? 0) > 300 && $b['left_all'] > 0) $warn[] = ['warn', __('Kuyrukta bekleyen e-posta var ama işçi son 5 dakikadır çalışmadı: cron satırını (php tools/mail_worker.php, her dakika) denetleyin.'), ''];
    if (trim(mail_cfg('mail_company_address')) === '') $warn[] = ['warn', __('Firma posta adresi girilmemiş: ticari e-postaların altbilgisinde gönderen adresi bulunmalıdır (ETK/KVKK).'), '/yonetim/ayarlar/eposta/'];
    if (mail_cfg('bounce_enabled') !== '1') $warn[] = ['warn', __('Geri dönen posta kutusu okunmuyor: geçersiz adreslere gönderim sürer ve gönderen itibarı düşer.'), '/yonetim/ayarlar/geridonen/'];
    else { $bl = (array)($st['bounce_last'] ?? []); if (($bl['error'] ?? '') !== '' && ($bl['error'] ?? '') !== 'disabled') $warn[] = ['bad', __('Geri dönen posta kutusu okunamadı: {hata}', ['hata' => (string)$bl['error']]), '/yonetim/eposta/geri-donenler/']; }
    $dns = (array)($st['dns'] ?? []); if (!$dns) $warn[] = ['warn', __('SPF / DKIM / DMARC henüz denetlenmedi: bunlar olmadan e-postalar spama düşer.'), '/yonetim/eposta/teslim/'];
    elseif (!empty($dns['bad'])) $warn[] = ['warn', __('Teslim edilebilirlik denetiminde {n} eksik var (SPF/DKIM/DMARC).', ['n' => (int)$dns['bad']]), '/yonetim/eposta/teslim/'];
    $mk = mail_cat_list('marketing'); $pm = implode(',', array_fill(0, count($mk), '?'));
    $sent30 = (int)val("SELECT COUNT(*) FROM mail_queue WHERE sent_at>? AND category IN ($pm)", array_merge([$now - 30 * 86400], $mk)); $unsub30 = (int)val("SELECT COUNT(*) FROM mail_events WHERE type='unsub' AND created_at>?", [$now - 30 * 86400]);
    $rate = $sent30 > 0 ? $unsub30 * 100 / $sent30 : 0.0;
    if ($sent30 >= 50 && $rate >= 1.0) $warn[] = [$rate >= 2.0 ? 'bad' : 'warn', __('Bülten çıkış oranı yüksek: son 30 günde %{oran} ({n} çıkış / {m} e-posta). İçerik sıklığını ve konuları gözden geçirin.', ['oran' => number_format($rate, 1, ',', '.'), 'n' => $unsub30, 'm' => $sent30]), ''];
    $pol = (int)val("SELECT COUNT(*) FROM bounce_log WHERE kind='policy' AND created_at>?", [$now - 7 * 86400]);
    if ($pol >= 5) $warn[] = ['warn', __('Son 7 günde {n} ileti gönderen itibarı/içerik nedeniyle reddedildi (5.7.x): SPF/DKIM/DMARC ve içerik/gönderim hızını denetleyin.', ['n' => $pol]), '/yonetim/eposta/teslim/'];
    foreach ($warn as [$cls, $msg, $href]) $h .= '<div class="flash ' . ($cls === 'bad' ? 'err' : 'warn') . '">' . e($msg) . ($href !== '' ? ' <a href="' . e($href) . '">' . __e('Aç →') . '</a>' : '') . '</div>';
    // ---- kutucuklar
    $today = (int)val('SELECT COUNT(*) FROM mail_queue WHERE sent_at>=?', [strtotime('today')]);
    $next = $b['left_all'] <= 0 ? __('sonraki hak: {zaman}', ['zaman' => fdatetime(mail_next_slot($now))]) : __('{n} hak kaldı', ['n' => $b['left_all']]);
    $h .= '<div class="tiles">' . em_tile(__('Bu saat (sınıra dahil)'), num($b['used_all']) . ' / ' . num($b['limit']), $b['left_all'] <= 0 ? 'bad' : ($b['left_all'] < $b['limit'] * 0.2 ? 'warn' : 'ok'), e($next))
        . em_tile(__('Bekleyen (gönderilmeye hazır)'), num($cnt['due']), $cnt['due'] ? 'warn' : '', $cnt['later'] ? e(__('{n} tanesi daha sonra', ['n' => $cnt['later']])) : '')
        . em_tile(__('Bugün gönderilen'), num($today), 'ok') . em_tile(__('Başarısız'), num($cnt['failed']), $cnt['failed'] ? 'bad' : '', e(__('{n} iptal', ['n' => $cnt['cancelled']])))
        . em_tile(__('E-posta gönderimi'), $on ? e(__('Gönderim açık')) : e(__('Gönderim kapalı')), $on ? ($paused ? 'bad' : 'ok') : 'warn', $last ? e(__('son çalışma: {zaman}', ['zaman' => fdatetime((int)($last['at'] ?? 0))])) : '<a href="/yonetim/ayarlar/eposta/">' . __e('SMTP ayarları') . '</a>') . '</div>';
    $h .= '<div class="row" style="margin-bottom:14px">' . adm_btn('/yonetim/araclar/kuyruk/', __e('Kuyruğu şimdi işle'), [], 'sm') . adm_btn('/yonetim/araclar/test-eposta/', __e('Test e-postası gönder'), [], 'ghost sm')
        . ($paused ? adm_btn('/yonetim/eposta/devam/', __e('Duraklatmayı kaldır ve dene'), [], 'warn sm') : '') . '<a class="btn ghost sm" href="/yonetim/ayarlar/eposta/">' . __e('E-posta ayarları') . '</a></div>';
    // ---- kategori tablosu
    $rows = all('SELECT category, SUM(sent_at=0 AND tries<5 AND not_before<=?) due, SUM(sent_at=0 AND tries<5 AND not_before>?) later, SUM(sent_at>?) hr, SUM(sent_at>=?) dy, SUM(sent_at>?) d30, SUM(sent_at=0 AND tries>=5 AND tries<?) fail FROM mail_queue GROUP BY category',
        [$now, $now, $now - 3600, strtotime('today'), $now - 30 * 86400, MAIL_CANCELLED]); $by = []; foreach ($rows as $r) $by[$r['category']] = $r;
    $h .= '<section class="card"><div class="card-h">' . __e('Kategori bazında') . '<span class="hint">' . __e('Sınırdan muaf: doğrulama · parola/hesap güvenliği · özel mesaj · sınama') . '</span></div><div class="tscroll"><table class="t"><tr><th>' . __e('Kategori') . '</th><th>' . __e('Saatlik sınır') . '</th><th>' . __e('Bekleyen') . '</th><th>' . __e('Zamanlanmış') . '</th><th>' . __e('Son 60 dk') . '</th><th>' . __e('Bugün') . '</th><th>' . __e('30 gün') . '</th><th>' . __e('Başarısız') . '</th></tr>';
    foreach (mail_categories() as $k => $c) { $r = $by[$k] ?? []; $h .= '<tr><td><b>' . e(__($c[0])) . '</b> <span class="hint">' . e($k) . '</span></td><td>' . ($c[2] ? em_badge(__('muaf'), 'green') : em_badge(__('dahil'), $c[3] ? 'orange' : '')) . '</td><td>' . num((int)($r['due'] ?? 0)) . '</td><td>' . num((int)($r['later'] ?? 0)) . '</td><td>' . num((int)($r['hr'] ?? 0)) . '</td><td>' . num((int)($r['dy'] ?? 0)) . '</td><td>' . num((int)($r['d30'] ?? 0)) . '</td><td>' . num((int)($r['fail'] ?? 0)) . '</td></tr>'; }
    $h .= '</table></div></section>';
    // ---- engel listesi + geri dönenler
    $sup = []; foreach (all('SELECT reason, COUNT(*) c FROM mail_suppressions GROUP BY reason') as $r) $sup[$r['reason']] = (int)$r['c'];
    $h .= '<div class="grid2"><section class="card"><div class="card-h"><span>' . __e('Engel listesi') . '</span><a href="/yonetim/eposta/engel-listesi/">' . __e('Aç / ara / dışa aktar') . '</a></div><div class="card-b"><table class="t">';
    foreach (mail_suppress_reasons() as $k => $l) $h .= '<tr><td>' . em_reason_badge($k) . '</td><td style="text-align:right">' . num($sup[$k] ?? 0) . '</td></tr>';
    $h .= '<tr><td><b>' . __e('Toplam') . '</b></td><td style="text-align:right"><b>' . num(array_sum($sup)) . '</b></td></tr></table><p class="hint" style="margin-top:8px">' . __e('Bültenden çıkanlar ve geçersiz adresler TEKRAR eklenmez; kaldırma yalnız adres sahibinin çift onayıyla ya da yöneticinin onaylı işlemiyle yapılır.') . '</p></div></section>';
    $bl = []; foreach (all('SELECT kind, COUNT(*) c FROM bounce_log WHERE created_at>? GROUP BY kind', [$now - 7 * 86400]) as $r) $bl[$r['kind']] = (int)$r['c'];
    $h .= '<section class="card"><div class="card-h"><span>' . __e('Geri dönenler (son 7 gün)') . '</span><a href="/yonetim/eposta/geri-donenler/">' . __e('Ayrıntı') . '</a></div><div class="card-b"><table class="t">';
    foreach (['hard' => __('Kalıcı hata (adres geçersiz)'), 'soft' => __('Geçici hata'), 'policy' => __('Gönderen/içerik reddi'), 'complaint' => __('Şikâyet (spam)'), 'auto' => __('Otomatik yanıt (yoksayıldı)')] as $k => $l) $h .= '<tr><td>' . e($l) . '</td><td style="text-align:right">' . num($bl[$k] ?? 0) . '</td></tr>';
    $h .= '</table><p class="hint" style="margin-top:8px">' . e(em_bounce_status_text((array)($st['bounce_last'] ?? []))) . '</p></div></section></div>';
    // ---- çıkış oranı + eklenti bölümü
    $h .= '<section class="card"><div class="card-h">' . __e('Bülten çıkış oranı (son 30 gün)') . '</div><div class="card-b"><b>' . e($sent30 > 0 ? '%' . number_format($rate, 2, ',', '.') : '—') . '</b> <span class="hint">' . e(__('{n} çıkış / {m} bülten-kampanya e-postası', ['n' => $unsub30, 'm' => $sent30])) . '</span></div></section>';
    $h .= (string)apply_filters('eposta_overview_extra', '');
    admin_page(N_('E-posta'), $h);
});
route('POST', '/yonetim/eposta/devam/', function () {
    csrf_check(); require_admin(); mail_state_set(['pause_until' => 0, 'level' => 0]); [$ok, $bad] = process_mail_queue(50, ['force' => true]);
    mod_log('eposta_devam', 'tool', 0, "ok=$ok bad=$bad"); flash(__('Duraklatma kaldırıldı: {ok} gönderildi, {bad} hata.', ['ok' => $ok, 'bad' => $bad]), $bad ? 'err' : 'ok'); redirect('/yonetim/eposta/');
});
route('POST', '/yonetim/eposta/yeniden/', function () {
    csrf_check(); require_admin(); $n = q('UPDATE mail_queue SET tries=0, error=\'\', not_before=0 WHERE sent_at=0 AND tries>=5 AND tries<?', [MAIL_CANCELLED])->rowCount();
    mod_log('eposta_yeniden', 'tool', 0, (string)$n); flash(__('{n} başarısız e-posta yeniden denenecek.', ['n' => $n])); redirect('/yonetim/eposta/kuyruk/');
});
route('POST', '/yonetim/eposta/temizle/', function () {
    csrf_check(); require_admin(); $n = q('DELETE FROM mail_queue WHERE sent_at=0')->rowCount();
    mod_log('eposta_temizle', 'tool', 0, (string)$n); flash(__('Bekleyen kuyruk boşaltıldı ({n} kayıt silindi).', ['n' => $n])); redirect('/yonetim/eposta/kuyruk/');
});

// ================================================================ 2) KUYRUK
route('GET', '/yonetim/eposta/kuyruk/', function () {
    require_admin(); $now = time(); $durum = get('durum'); $kat = get('kategori'); $ara = mb_substr(get('q'), 0, 100); $page = max(1, (int)get('sayfa', '1')); $per = 50;
    $w = ['1']; $p = [];
    $where = ['bekleyen' => 'sent_at=0 AND tries<5 AND not_before<=?', 'zamanli' => 'sent_at=0 AND tries<5 AND not_before>?', 'gonderilen' => 'sent_at>0 AND ?=?', 'basarisiz' => 'sent_at=0 AND tries>=5 AND tries<?', 'iptal' => 'sent_at=0 AND tries>=?'];
    if (isset($where[$durum])) { $w[] = $where[$durum]; $p = array_merge($p, $durum === 'gonderilen' ? [1, 1] : ($durum === 'basarisiz' || $durum === 'iptal' ? [MAIL_CANCELLED] : [$now])); } else $durum = '';
    if ($kat !== '' && isset(mail_categories()[$kat])) { $w[] = 'category=?'; $p[] = $kat; } else $kat = '';
    if ($ara !== '') { $w[] = 'to_email LIKE ?'; $p[] = '%' . str_replace(['%', '_'], ['\%', '\_'], $ara) . '%'; }
    $total = (int)val('SELECT COUNT(*) FROM mail_queue WHERE ' . implode(' AND ', $w), $p); $pg = paginate($total, $per, $page);
    $rows = all('SELECT * FROM mail_queue WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $p);
    $h = '<h1 class="page">' . __e('E-posta kuyruğu') . '</h1>' . em_tabs('kuyruk');
    $h .= '<form class="row filters" method="get"><select name="durum" style="max-width:180px"><option value="">' . __e('Tüm durumlar') . '</option>';
    foreach (['bekleyen' => __('Bekleyen'), 'zamanli' => __('Zamanlanmış'), 'gonderilen' => __('Gönderilen'), 'basarisiz' => __('Başarısız'), 'iptal' => __('İptal edilmiş')] as $k => $l) $h .= '<option value="' . $k . '"' . ($durum === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    $h .= '</select><select name="kategori" style="max-width:200px"><option value="">' . __e('Tüm kategoriler') . '</option>'; foreach (mail_categories() as $k => $c) $h .= '<option value="' . $k . '"' . ($kat === $k ? ' selected' : '') . '>' . e(__($c[0])) . '</option>';
    $h .= '</select><input name="q" value="' . e($ara) . '" placeholder="' . __e('Alıcı adresinde ara') . '" style="max-width:220px"><button class="btn sm">' . __e('Süz') . '</button></form>';
    $h .= '<div class="row" style="margin:10px 0">' . adm_btn('/yonetim/araclar/kuyruk/', __e('Kuyruğu şimdi işle'), [], 'sm') . adm_btn('/yonetim/eposta/yeniden/', __e('Başarısızları yeniden dene'), [], 'ghost sm') . adm_btn('/yonetim/eposta/temizle/', __e('Bekleyenleri sil'), [], 'danger sm', __('Gönderilmemiş TÜM e-postalar (doğrulama ve parola sıfırlama dahil) silinecek. Emin misiniz?')) . '</div>';
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>#</th><th>' . __e('Alıcı') . '</th><th>' . __e('E-posta konusu') . '</th><th>' . __e('Kategori') . '</th><th>' . __e('Oluşturuldu') . '</th><th>' . __e('Durum') . '</th><th></th></tr>';
    foreach ($rows as $r) {
        if ((int)$r['sent_at'] > 0) $s = em_badge(__('Gönderildi'), 'green') . ' <span class="hint">' . e(fdatetime((int)$r['sent_at'])) . '</span>';
        elseif ((int)$r['tries'] >= MAIL_CANCELLED) $s = em_badge(__('İptal edilmiş'), '') . ' <span class="hint">' . e((string)$r['error']) . '</span>';
        elseif ((int)$r['tries'] >= 5) $s = em_badge(__('Başarısız'), 'red') . ' <span class="hint">' . e((string)$r['error']) . '</span>';
        elseif ((int)$r['not_before'] > $now) $s = em_badge(__('Zamanlandı'), 'orange') . ' <span class="hint">' . e(fdatetime((int)$r['not_before'])) . ((int)$r['tries'] > 0 ? ' · ' . e(__('{n}. deneme', ['n' => (int)$r['tries'] + 1])) : '') . '</span>' . ($r['error'] !== '' ? ' <span class="hint">' . e((string)$r['error']) . '</span>' : '');
        else $s = em_badge(__('Bekliyor'), 'orange') . ($r['error'] !== '' ? ' <span class="hint">' . e((string)$r['error']) . '</span>' : '');
        $act = ((int)$r['sent_at'] === 0 && (int)$r['tries'] < 5) ? adm_btn('/yonetim/eposta/kuyruk/iptal/' . (int)$r['id'] . '/', __e('İptal'), [], 'ghost sm') : '';
        $h .= '<tr><td class="nw">' . (int)$r['id'] . '</td><td>' . e((string)$r['to_email']) . '</td><td>' . e(mb_strimwidth((string)$r['subject'], 0, 70, '…')) . '</td><td class="nw">' . e(mail_cat_label((string)$r['category'])) . ((int)$r['campaign_id'] ? ' <span class="hint">#' . (int)$r['campaign_id'] . '</span>' : '') . '</td><td class="nw">' . e(fdatetime((int)$r['created_at'])) . '</td><td>' . $s . '</td><td class="nw">' . $act . '</td></tr>';
    }
    if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Kayıt yok.') . '</div></td></tr>';
    $h .= '</table></div></section>' . pager($pg, fn($i) => '/yonetim/eposta/kuyruk/?' . http_build_query(['durum' => $durum, 'kategori' => $kat, 'q' => $ara, 'sayfa' => $i]));
    admin_page(N_('E-posta kuyruğu'), $h);
});
route('POST', '/yonetim/eposta/kuyruk/iptal/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $r = one('SELECT id,to_email,sent_at,tries FROM mail_queue WHERE id=?', [(int)$id]);
    if (!$r || (int)$r['sent_at'] > 0 || (int)$r['tries'] >= 5) flash(__('Bu kayıt iptal edilemez.'), 'err'); else { mail_queue_cancel((int)$r['id'], 'yonetici'); mod_log('eposta_iptal', 'mail', (int)$r['id'], (string)$r['to_email']); flash(__('E-posta iptal edildi.')); }
    redirect(admin_back('/yonetim/eposta/kuyruk/'));
});

// ================================================================ 3) ENGEL LİSTESİ
route('GET', '/yonetim/eposta/engel-listesi/', function () {
    require_admin(); $ara = mb_substr(get('q'), 0, 100); $neden = get('neden'); $page = max(1, (int)get('sayfa', '1')); $per = 50;
    $w = ['1']; $p = []; if ($ara !== '') { $w[] = 'email LIKE ?'; $p[] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($ara)) . '%'; } if (isset(mail_suppress_reasons()[$neden])) { $w[] = 'reason=?'; $p[] = $neden; } else $neden = '';
    $total = (int)val('SELECT COUNT(*) FROM mail_suppressions WHERE ' . implode(' AND ', $w), $p); $pg = paginate($total, $per, $page);
    $rows = all('SELECT * FROM mail_suppressions WHERE ' . implode(' AND ', $w) . ' ORDER BY updated_at DESC LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $p);
    $h = '<h1 class="page">' . __e('E-posta engel listesi') . '</h1><p class="lead">' . __e('Bültenden çıkanlar, kalıcı hata veren (geçersiz) adresler ve şikâyet edenler burada tutulur. Bu adreslere pazarlama e-postası ASLA gitmez; içe aktarma, eşitleme ya da kampanya bu kayıtları silemez. Bir adresi yalnızca sahibi (hesabından bülteni açıp e-postadaki bağlantıyla çift onay vererek) ya da siz (aşağıdan, onaylı ve günlüklü) kaldırabilirsiniz.') . '</p>' . em_tabs('engel');
    $h .= '<form class="row filters" method="get"><input name="q" value="' . e($ara) . '" placeholder="' . __e('Adreste ara') . '" style="max-width:240px"><select name="neden" style="max-width:220px"><option value="">' . __e('Tüm nedenler') . '</option>';
    foreach (mail_suppress_reasons() as $k => $l) $h .= '<option value="' . $k . '"' . ($neden === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    $h .= '</select><button class="btn sm">' . __e('Süz') . '</button><a class="btn ghost sm" href="/yonetim/eposta/engel-listesi/disa-aktar/?' . e(http_build_query(['q' => $ara, 'neden' => $neden])) . '">' . __e('CSV dışa aktar') . '</a></form>';
    $h .= '<section class="card"><div class="card-h">' . __e('Elle engelle') . '</div><div class="card-b"><form method="post" action="/yonetim/eposta/engel-listesi/ekle/" class="row" style="gap:10px;flex-wrap:wrap">' . csrf_field() . '<input name="email" type="email" required maxlength="190" placeholder="adres@ornek.com" style="max-width:260px"><input name="note" maxlength="200" placeholder="' . __e('Not (isteğe bağlı)') . '" style="max-width:260px"><button class="btn sm">' . __e('Engel listesine ekle') . '</button></form></div></section>';
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Adres') . '</th><th>' . __e('Neden') . '</th><th>' . __e('Kaynak') . '</th><th>' . __e('Üye') . '</th><th>' . __e('Not') . '</th><th>' . __e('Tarih') . '</th><th></th></tr>';
    foreach ($rows as $r) {
        $u = (int)$r['user_id'] ? one('SELECT id,username FROM users WHERE id=?', [(int)$r['user_id']]) : null;
        $act = '<form method="post" action="/yonetim/eposta/engel-listesi/kaldir/" class="row" style="gap:6px;flex-wrap:nowrap">' . csrf_field() . '<input type="hidden" name="email" value="' . e((string)$r['email']) . '"><label class="hint" style="white-space:nowrap"><input type="checkbox" name="onay" value="1" style="width:auto"> ' . __e('onaylıyorum') . '</label><button class="btn ghost sm">' . __e('Kaldır') . '</button></form>';
        $h .= '<tr><td>' . e((string)$r['email']) . '</td><td>' . em_reason_badge((string)$r['reason']) . '</td><td class="nw">' . e((string)$r['source']) . '</td><td>' . ($u ? '<a href="' . e(url_user($u)) . '" target="_blank">' . e((string)$u['username']) . '</a>' : '<span class="hint">—</span>') . '</td><td>' . e((string)$r['note']) . '</td><td class="nw">' . e(fdatetime((int)$r['updated_at'])) . '</td><td class="nw">' . $act . '</td></tr>';
    }
    if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Engel listesi boş.') . '</div></td></tr>';
    $h .= '</table></div></section><p class="hint">' . __e('Kaldırma uyarısı: «Bültenden çıktı» ve «Şikâyet» kayıtları adres sahibinin kendi iradesidir; kaldırmak yasal sorumluluk doğurabilir (ETK/KVKK). Kaldırma bülten rızasını AÇMAZ; üyenin rızası kapalı kalır. Her kaldırma yönetim günlüğüne yazılır.') . '</p>' . pager($pg, fn($i) => '/yonetim/eposta/engel-listesi/?' . http_build_query(['q' => $ara, 'neden' => $neden, 'sayfa' => $i]));
    admin_page(N_('E-posta engel listesi'), $h);
});
route('GET', '/yonetim/eposta/engel-listesi/disa-aktar/', function () {
    require_admin(); $ara = mb_substr(get('q'), 0, 100); $neden = get('neden'); $w = ['1']; $p = [];
    if ($ara !== '') { $w[] = 'email LIKE ?'; $p[] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($ara)) . '%'; } if (isset(mail_suppress_reasons()[$neden])) { $w[] = 'reason=?'; $p[] = $neden; }
    mod_log('eposta_engel_csv', 'tool', 0, $neden . ' ' . $ara);
    if (ob_get_level() > 0) ob_clean();                       // uygulamanın çıktı tamponu AÇIK kalır (public/index.php kapanışta başlıkları ve tamponu yönetir; tamponu kapatmak «headers already sent» uyarısı doğurur) — yalnız içeriği boşalt
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="engel-listesi-' . date('Ymd') . '.csv"'); header('Cache-Control: no-store'); echo "\xEF\xBB\xBF";
    $o = fopen('php://output', 'w'); fputcsv($o, ['email', 'reason', 'source', 'user_id', 'note', 'created_at', 'updated_at'], ';', '"', '\\');
    $st = db()->prepare('SELECT * FROM mail_suppressions WHERE ' . implode(' AND ', $w) . ' ORDER BY updated_at DESC LIMIT 200000'); $st->execute($p);          // satır satır okunur (tüm kayıtlar PHP dizisine yüklenmez)
    while ($r = $st->fetch())
        fputcsv($o, [em_csv_cell($r['email']), $r['reason'], em_csv_cell($r['source']), $r['user_id'], em_csv_cell($r['note']), date('Y-m-d H:i:s', (int)$r['created_at']), date('Y-m-d H:i:s', (int)$r['updated_at'])], ';', '"', '\\');
    fclose($o); exit;
});
route('POST', '/yonetim/eposta/engel-listesi/ekle/', function () {
    csrf_check(); $me = require_admin(); $e = mail_norm(post('email'));
    if (!mail_valid_syntax($e)) flash(__('Geçerli bir e-posta adresi girin.'), 'err');
    else { mail_suppress_add($e, 'admin', 'admin', 0, mb_substr(post('note'), 0, 200)); mod_log('eposta_engel_ekle', 'email', 0, $e); flash(__('Adres engel listesine eklendi.')); }
    redirect('/yonetim/eposta/engel-listesi/');
});
route('POST', '/yonetim/eposta/engel-listesi/kaldir/', function () {
    csrf_check(); $me = require_admin(); $e = mail_norm(post('email'));
    if (post('onay') !== '1') flash(__('Kaldırmak için «onaylıyorum» kutusunu işaretleyin.'), 'err');
    elseif (mail_suppressed($e) === null) flash(__('Adres zaten engel listesinde değil.'), 'err');
    else { mail_suppress_remove($e, 'yonetici:' . (int)$me['id']); mod_log('eposta_engel_kaldir', 'email', 0, $e); flash(__('Adres engel listesinden kaldırıldı (bülten rızası açılmadı).')); }
    redirect(admin_back('/yonetim/eposta/engel-listesi/'));
});

// ================================================================ 4) GERİ DÖNENLER
route('GET', '/yonetim/eposta/geri-donenler/', function () {
    require_admin(); $now = time(); $st = mail_state(); $bl = (array)($st['bounce_last'] ?? []); $kind = get('tur'); $page = max(1, (int)get('sayfa', '1'));
    $h = '<h1 class="page">' . __e('Geri dönen postalar') . '</h1><p class="lead">' . __e('Teslim edilemeyen iletiler (bounce) posta kutusundan okunur: kalıcı hatalar (geçersiz adres) engel listesine yazılır, geçici hatalar sayılır (7 günde 5 ⇒ engel), otomatik yanıtlar yoksayılır. Üyeler burada SİLİNMEZ.') . '</p>' . em_tabs('geri');
    $cnt = []; foreach (all('SELECT kind, COUNT(*) c FROM bounce_log WHERE created_at>? GROUP BY kind', [$now - 7 * 86400]) as $r) $cnt[$r['kind']] = (int)$r['c'];
    $ver = (int)val('SELECT COUNT(*) FROM bounce_log WHERE created_at>? AND verified=1', [$now - 7 * 86400]); $tot = array_sum($cnt);
    $h .= '<div class="tiles">' . em_tile(__('Kalıcı hata'), num($cnt['hard'] ?? 0), ($cnt['hard'] ?? 0) ? 'warn' : '', e(__('son 7 gün'))) . em_tile(__('Geçici hata'), num($cnt['soft'] ?? 0)) . em_tile(__('Gönderen/içerik reddi'), num($cnt['policy'] ?? 0), ($cnt['policy'] ?? 0) >= 5 ? 'bad' : '')
        . em_tile(__('Şikâyet'), num($cnt['complaint'] ?? 0), ($cnt['complaint'] ?? 0) ? 'bad' : '') . em_tile(__('İmzalı (doğrulanmış)'), num($ver) . ' / ' . num($tot), 'ok') . '</div>';
    $h .= '<section class="card"><div class="card-b"><div class="row" style="gap:10px;flex-wrap:wrap;align-items:center">' . adm_btn('/yonetim/eposta/geri-donenler/calistir/', __e('Şimdi çalıştır'), [], 'sm') . '<button type="button" class="btn ghost sm" id="bsina" data-t="' . e(csrf_token()) . '">' . __e('Bağlantıyı sına') . '</button><a class="btn ghost sm" href="/yonetim/ayarlar/geridonen/">' . __e('Posta kutusu ayarları') . '</a>'
        . (em_route_exists('/yonetim/temizlik/geri-donenler/') ? '<a class="btn warn sm" href="/yonetim/temizlik/geri-donenler/">' . __e('Geçersiz adresli üyeleri incele (Üye temizliği)') . '</a>' : '') . '<span id="bsonuc" class="hint">' . e(em_bounce_status_text($bl)) . '</span></div></div></section>'
        . '<script>(function(){var b=document.getElementById("bsina"),o=document.getElementById("bsonuc");if(!b)return;b.addEventListener("click",function(){b.disabled=true;o.textContent=' . json_encode(__('Bağlanıyor…'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';var f=new FormData();f.append("_t",b.getAttribute("data-t"));'
        . 'fetch("/yonetim/eposta/geri-donenler/sina/",{method:"POST",body:f,credentials:"same-origin",headers:{"Accept":"application/json","X-Requested-With":"fetch"}}).then(function(r){return r.json()}).then(function(j){o.textContent=j.msg||"";b.disabled=false}).catch(function(){o.textContent=' . json_encode(__('Bağlantı kurulamadı.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';b.disabled=false})})})();</script>';
    $w = '1'; $p = []; if (in_array($kind, ['hard', 'soft', 'policy', 'complaint', 'auto'], true)) { $w = 'kind=?'; $p[] = $kind; } else $kind = '';
    $total = (int)val("SELECT COUNT(*) FROM bounce_log WHERE $w", $p); $pg = paginate($total, 50, $page);
    $rows = all("SELECT * FROM bounce_log WHERE $w ORDER BY id DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $p);
    $h .= adm_tabs([['', __('Tümü'), '/yonetim/eposta/geri-donenler/'], ['hard', __('Kalıcı'), '/yonetim/eposta/geri-donenler/?tur=hard'], ['soft', __('Geçici'), '/yonetim/eposta/geri-donenler/?tur=soft'], ['policy', __('Politika'), '/yonetim/eposta/geri-donenler/?tur=policy'], ['complaint', __('Şikâyet'), '/yonetim/eposta/geri-donenler/?tur=complaint'], ['auto', __('Otomatik yanıt'), '/yonetim/eposta/geri-donenler/?tur=auto']], $kind);
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Tarih') . '</th><th>' . __e('Adres') . '</th><th>' . __e('Tür') . '</th><th>' . __e('Kod') . '</th><th>' . __e('Tanı') . '</th><th>' . __e('Doğrulama') . '</th><th>' . __e('İşlem') . '</th></tr>';
    $kc = ['hard' => 'red', 'soft' => 'orange', 'policy' => 'orange', 'complaint' => 'red', 'auto' => '', 'ignored' => '']; $kl = ['hard' => __('Kalıcı'), 'soft' => __('Geçici'), 'policy' => __('Politika'), 'complaint' => __('Şikâyet'), 'auto' => __('Otomatik'), 'ignored' => __('Yoksayıldı')];
    $al = ['suppressed' => __('engellendi'), 'counted' => __('sayıldı'), 'logged' => __('günlüğe yazıldı'), 'rejected' => __('reddedildi (doğrulanamadı)')];
    foreach ($rows as $r) $h .= '<tr><td class="nw">' . e(fdatetime((int)$r['created_at'])) . '</td><td>' . e((string)$r['email']) . '</td><td>' . em_badge($kl[$r['kind']] ?? (string)$r['kind'], $kc[$r['kind']] ?? '') . '</td><td class="nw">' . e((string)$r['code']) . '</td><td>' . e(mb_strimwidth((string)$r['diag'], 0, 120, '…')) . '</td><td class="nw">' . ((int)$r['verified'] ? em_badge(__('imzalı'), 'green') : em_badge(__('imzasız'), 'orange')) . '</td><td class="nw">' . e($al[$r['action']] ?? (string)$r['action']) . '</td></tr>';
    if (!$rows) $h .= '<tr><td colspan="7"><div class="empty">' . __e('Kayıt yok.') . '</div></td></tr>';
    $h .= '</table></div></section><p class="hint">' . __e('«İmzalı» = gönderdiğimiz iletinin imzalı kimliği geri dönen iletide doğrulandı. «İmzasız» kayıtlar yalnız gerçek DSN yapısındaysa ve adres son 30 günde bize ait bir iletiye gittiyse işlenir (Ayarlar → Geri dönen posta kutusu → İmzasız geri dönenler). Kayıtlar 90 gün sonra silinir.') . '</p>' . pager($pg, fn($i) => '/yonetim/eposta/geri-donenler/?' . http_build_query(['tur' => $kind, 'sayfa' => $i]));
    admin_page(N_('Geri dönen postalar'), $h);
});
route('POST', '/yonetim/eposta/geri-donenler/calistir/', function () {
    csrf_check(); require_admin(); $s = bounce_run(['force' => true, 'seconds' => 25]); mod_log('eposta_bounce_calistir', 'tool', 0, (string)$s['fetched']);
    flash(em_bounce_status_text($s), $s['error'] !== '' ? 'err' : 'ok'); redirect('/yonetim/eposta/geri-donenler/');
});
route('POST', '/yonetim/eposta/geri-donenler/sina/', function () { csrf_check(); require_admin(); em_json(bounce_test_connection()); });

// ================================================================ 5) TESLİM EDİLEBİLİRLİK
route('GET', '/yonetim/eposta/teslim/', function () {
    require_admin(); $st = mail_state(); $res = (array)($st['dns'] ?? []); $dom = mail_domain(); $sel = mail_cfg('dkim_selector'); $pub = trim((string)setting('dkim_public', '')); $dkOn = mail_cfg('dkim_enabled') === '1' && (string)setting('dkim_private', '') !== '';
    $h = '<h1 class="page">' . __e('Teslim edilebilirlik denetimi') . '</h1><p class="lead">' . __e('E-postaların spama düşmemesi için gönderen alan adının SPF, DKIM ve DMARC kayıtları doğru olmalıdır. Bu sayfa kayıtları DNS\'ten okuyup eksikleri ve önerilen kayıtları gösterir. Denetim yalnızca «Denetle» düğmesine basınca DNS sorgusu yapar.') . '</p>' . em_tabs('teslim');
    $h .= '<section class="card"><div class="card-h">' . __e('Gönderen kimliği') . '</div><div class="card-b"><dl class="kv"><dt>' . __e('Gönderen adresi') . '</dt><dd>' . e(mail_from_addr()) . '</dd><dt>' . __e('Alan adı') . '</dt><dd>' . e($dom) . '</dd><dt>' . __e('Zarf göndereni (bounce)') . '</dt><dd>' . e(mail_bounce_addr()) . '</dd><dt>SMTP</dt><dd>' . e((string)setting('smtp_host') ?: '—') . ' · ' . e((string)setting('smtp_secure', 'tls')) . '</dd></dl></div></section>';
    $h .= '<section class="card"><div class="card-h"><span>' . __e('SPF · DKIM · DMARC') . '</span>' . adm_btn('/yonetim/eposta/teslim/denetle/', __e('Denetle'), [], 'sm') . '</div><div class="card-b">';
    if (!$res) $h .= '<p class="hint">' . __e('Henüz denetlenmedi.') . '</p>';
    else { $h .= '<p class="hint">' . e(__('Son denetim: {zaman} · alan adı: {alan}', ['zaman' => fdatetime((int)($res['at'] ?? 0)), 'alan' => (string)($res['domain'] ?? '')])) . '</p><div class="checks">';
        foreach ((array)$res['items'] as [$k, $s, $title, $desc, $rec]) $h .= '<div class="ck"><div>' . em_badge($s === 'ok' ? 'OK' : ($s === 'warn' ? __('Uyarı') : __('Eksik')), $s === 'ok' ? 'green' : ($s === 'warn' ? 'orange' : 'red')) . '</div><div><b>' . e($title) . '</b><div class="hint">' . e($desc) . '</div>' . ($rec !== '' ? '<pre style="margin:6px 0 0;white-space:pre-wrap;word-break:break-all;background:var(--a-bg,#f3f6f9);padding:8px;border-radius:6px;font-size:12.5px">' . e($rec) . '</pre>' : '') . '</div></div>';
        $h .= '</div>'; }
    $h .= '</div></section>';
    $h .= '<section class="card"><div class="card-h">' . __e('Dahili DKIM imzası') . '</div><div class="card-b"><p class="hint">' . __e('SMTP sağlayıcınız zaten DKIM ile imzalıyorsa buna gerek yoktur. Aksi halde anahtar çifti üretip aşağıdaki TXT kaydını DNS\'e ekleyin, sonra imzalamayı açın. Özel anahtar yalnız sunucuda saklanır, hiçbir sayfada gösterilmez.') . '</p>';
    if ($pub === '') $h .= '<p>' . adm_btn('/yonetim/eposta/teslim/dkim-uret/', __e('DKIM anahtarı üret'), [], 'sm') . '</p>';
    else { $h .= '<p><b>' . __e('DNS kaydı (TXT)') . '</b><br><code>' . e($sel . '._domainkey.' . $dom) . '</code></p><pre style="white-space:pre-wrap;word-break:break-all;background:var(--a-bg,#f3f6f9);padding:8px;border-radius:6px;font-size:12.5px">' . e(mail_dkim_dns_value($pub)) . '</pre>'
        . '<div class="row" style="gap:8px;flex-wrap:wrap">' . adm_btn('/yonetim/eposta/teslim/dkim-ac/', $dkOn ? __e('İmzalamayı kapat') : __e('İmzalamayı aç'), [], $dkOn ? 'ghost sm' : 'sm') . adm_btn('/yonetim/eposta/teslim/dkim-sina/', __e('Yerel imza sınaması'), [], 'ghost sm')
        . adm_btn('/yonetim/eposta/teslim/dkim-uret/', __e('Yeni anahtar üret'), [], 'danger sm', __('Yeni anahtar üretilirse DNS kaydını güncelleyene kadar imza doğrulanmaz. Devam edilsin mi?')) . '</div><p class="hint">' . ($dkOn ? em_badge(__('imzalama açık'), 'green') : em_badge(__('imzalama kapalı'), 'orange')) . ' ' . e(__('Seçici ve alan adı: Ayarlar → E-posta → DKIM seçici / DKIM alan adı.')) . '</p>'; }
    $h .= '</div></section>';
    $checks = [[trim(mail_cfg('mail_company_address')) !== '', __('Firma adresi altbilgide'), __('Ayarlar → E-posta → Firma posta adresi')], [mail_cfg('bounce_enabled') === '1', __('Geri dönen posta kutusu okunuyor'), __('Ayarlar → Geri dönen posta kutusu')],
        [str_starts_with(mail_site_url(), 'https://'), __('Forum adresi HTTPS (çıkış bağlantıları güvenli)'), __('Ayarlar → Genel → Forum adresi')]];
    $h .= '<section class="card"><div class="card-h">' . __e('Kontrol listesi') . '</div><div class="checks">'; foreach ($checks as [$ok, $t, $where]) $h .= '<div class="ck"><div>' . em_badge($ok ? 'OK' : __('Eksik'), $ok ? 'green' : 'orange') . '</div><div><b>' . e($t) . '</b>' . ($where !== '' && !$ok ? '<div class="hint">' . e($where) . '</div>' : '') . '</div></div>';
    $h .= '</div></section><section class="card"><div class="card-h">' . __e('Spama düşmemek için') . '</div><div class="card-b"><ul class="hint" style="margin:0;padding-left:18px;line-height:1.7"><li>' . __e('Yalnızca açık rıza veren üyelere bülten gönderin; çıkış bağlantısı HER pazarlama iletisinde bulunur.') . '</li><li>' . __e('Yeni alan adı/IP ile ilk haftalarda düşük hacimle başlayın (saatlik sınır varsayılan 150).') . '</li><li>' . __e('Geçersiz adresleri hemen engel listesine alın (geri dönen posta kutusunu okuyun).') . '</li><li>' . __e('Konu satırında büyük harf, ünlem yığını ve «bedava/kazan» gibi sözcüklerden kaçının.') . '</li><li>' . __e('SMTP sunucusunun ters DNS (PTR) kaydı alan adınızla eşleşmeli.') . '</li></ul></div></section>';
    admin_page(N_('Teslim edilebilirlik'), $h);
});
route('POST', '/yonetim/eposta/teslim/denetle/', function () {
    csrf_check(); require_admin(); $r = mail_dns_check(); mail_state_set(['dns' => $r]); mod_log('eposta_dns_denetle', 'tool', 0, (string)$r['bad']); flash($r['bad'] ? __('Denetim tamam: {n} eksik/uyarı var.', ['n' => $r['bad']]) : __('Denetim tamam: SPF, DKIM ve DMARC uygun görünüyor.'), $r['bad'] ? 'err' : 'ok'); redirect('/yonetim/eposta/teslim/');
});
route('POST', '/yonetim/eposta/teslim/dkim-uret/', function () {
    csrf_check(); require_admin(); $k = mail_dkim_generate();
    if (!$k) flash(__('Anahtar üretilemedi (openssl eklentisi gerekli).'), 'err');
    else { q('REPLACE INTO settings (k,v) VALUES (?,?)', ['dkim_private', $k[0]]); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['dkim_public', $k[1]]); q('REPLACE INTO settings (k,v) VALUES (?,?)', ['dkim_enabled', '0']); mod_log('eposta_dkim_uret', 'tool'); flash(__('Yeni DKIM anahtarı üretildi. DNS kaydını ekledikten sonra «İmzalamayı aç» deyin.')); }
    redirect('/yonetim/eposta/teslim/');
});
route('POST', '/yonetim/eposta/teslim/dkim-ac/', function () {
    csrf_check(); require_admin(); $on = mail_cfg('dkim_enabled') !== '1';
    if ($on && ((string)setting('dkim_private', '') === '' || @openssl_pkey_get_private((string)setting('dkim_private', '')) === false)) { flash(__('Önce bir DKIM anahtarı üretin.'), 'err'); redirect('/yonetim/eposta/teslim/'); }
    q('REPLACE INTO settings (k,v) VALUES (?,?)', ['dkim_enabled', $on ? '1' : '0']); mod_log('eposta_dkim_ac', 'tool', 0, $on ? '1' : '0'); flash($on ? __('DKIM imzalama açıldı.') : __('DKIM imzalama kapatıldı.')); redirect('/yonetim/eposta/teslim/');
});
route('POST', '/yonetim/eposta/teslim/dkim-sina/', function () {
    csrf_check(); require_admin(); $pk = (string)setting('dkim_private', ''); $pub = (string)setting('dkim_public', '');
    if ($pk === '' || $pub === '') flash(__('Önce bir DKIM anahtarı üretin.'), 'err');
    else { $raw = mail_compose(['from' => mail_from_addr(), 'from_name' => 'Sinama', 'to' => 'sinama@example.invalid', 'subject' => 'DKIM sinamasi', 'text' => 'Hello', 'html' => '<p>Hello</p>', 'message_id' => '<sinama@' . mail_domain() . '>', 'dkim' => ['domain' => mail_domain(), 'selector' => mail_cfg('dkim_selector'), 'key' => $pk]]);
        flash(mail_dkim_verify($raw, $pub) ? __('Yerel sınama başarılı: imza oluşturuldu ve genel anahtarla doğrulandı.') : __('Yerel sınama BAŞARISIZ: özel ve genel anahtar eşleşmiyor.'), mail_dkim_verify($raw, $pub) ? 'ok' : 'err'); }
    redirect('/yonetim/eposta/teslim/');
});

// ================================================================ 6) HERKESE AÇIK UÇLAR (oturumsuz; belirteç imzalı)
/** Basit genel sayfa (site kabuğunda, indekslenmez). */
function em_public_page(string $title, string $inner, int $code = 200): void
{
    http_response_code($code); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
    render('eposta_sayfa', ['title' => $title . ' — ' . setting('board_title'), 'head' => $title, 'inner' => $inner, 'noindex' => true]);
}
/** Geçersiz/süresi geçmiş belirteç: TEK tip yanıt (hesap var/yok bilgisi sızmaz); hatalı denemeler IP başına sınırlanır. */
function em_bad_token(): never
{
    if (!rate_limit('epbad:' . ip_key(), 30, 3600)) too_many();
    em_public_page(__('Bağlantı geçersiz'), '<p>' . __e('Bu bağlantı geçersiz ya da süresi dolmuş. E-posta tercihlerinizi Hesap → Tercihler sayfasından değiştirebilirsiniz.') . '</p><p><a class="btn" href="/">' . __e('Ana sayfa') . '</a></p>', 400); exit;
}
const EM_TOK = '[A-Za-z0-9_.-]{20,200}';
route('GET', '/eposta/cik/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); if (!$t || !in_array($t['scope'], ['news', 'all', 'reply'], true)) em_bad_token();
    $u = one('SELECT id,email,state FROM users WHERE id=?', [$t['uid']]); if (!$u) em_bad_token();
    $opt = fn(string $v, string $l, string $d) => '<label style="display:block;margin:10px 0;font-weight:400"><input type="radio" name="scope" value="' . $v . '"' . ($t['scope'] === $v ? ' checked' : '') . ' style="width:auto"> <b>' . e($l) . '</b><div class="hint" style="margin-left:22px">' . e($d) . '</div></label>';
    em_public_page(__('E-posta tercihleri'), '<p>' . e(__('{adres} adresine gelen e-postaları durdurmak üzeresiniz. Neyi durdurmak istediğinizi seçip onaylayın:', ['adres' => mail_mask_email((string)$u['email'])])) . '</p>'
        . '<form method="post" action="/eposta/cik/' . e($tok) . '/" class="form">' . $opt('news', __('Yalnızca bülten ve duyurular'), __('Kampanya, özet ve hatırlatma e-postaları. Yanıt bildirimleri sürer.')) . $opt('reply', __('Yalnızca yanıt bildirimleri'), __('İzlediğiniz konulara gelen yanıt ve alıntı e-postaları.'))
        . $opt('all', __('Hepsi (güvenlik e-postaları hariç)'), __('Bülten ve tüm bildirim e-postaları. Hesap güvenliği e-postaları (doğrulama, parola sıfırlama) yine gelir.')) . '<div class="row" style="margin-top:14px"><button class="btn">' . __e('Çıkışı onayla') . '</button><a class="btn ghost" href="/">' . __e('Vazgeç') . '</a></div></form>');
});
route('POST', '/eposta/cik/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); if (!$t || !in_array($t['scope'], ['news', 'all', 'reply'], true)) em_bad_token();
    $oneClick = ($_POST['List-Unsubscribe'] ?? '') === 'One-Click';                                    // RFC 8058: posta istemcisi bağlantıya tek tıkla POST eder (belirteç tek kimlik doğrulamadır; yalnız çıkış yapar)
    $scope = $oneClick ? $t['scope'] : (in_array(post('scope'), ['news', 'reply', 'all'], true) ? post('scope') : $t['scope']);
    [$ok] = mail_apply_unsub($t['uid'], $scope, $t['cid'], 'link'); if (!$ok) em_bad_token();
    if ($oneClick) { header('Content-Type: text/plain; charset=utf-8'); echo 'OK'; exit; }
    $what = ['news' => __('Bülten ve duyuru e-postaları'), 'reply' => __('Yanıt bildirimleri'), 'all' => __('Bülten ve bildirim e-postaları')][$scope];
    em_public_page(__('İşlem tamamlandı'), '<p>' . e(__('{ne} durduruldu. Size bir daha göndermeyeceğiz.', ['ne' => $what])) . '</p><p class="hint">' . __e('Fikrinizi değiştirirseniz Hesap → Tercihler sayfasından yeniden açabilirsiniz (bülten için e-postanıza bir onay bağlantısı gönderilir).') . '</p><p><a class="btn" href="/">' . __e('Ana sayfa') . '</a></p>');
});
route('GET', '/eposta/yeniden/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); if (!$t || $t['scope'] !== 'resub') em_bad_token();
    $me = me(); if (!$me) { flash(__('Bülten e-postalarını açmak için önce giriş yapın; sonra bu bağlantıya yeniden tıklayın.'), 'err'); redirect('/giris/?git=' . urlencode('/eposta/yeniden/' . $tok . '/')); }
    if ((int)$me['id'] !== $t['uid']) em_bad_token();
    em_public_page(__('Bülten e-postalarını aç'), '<p>' . __e('Bülten ve duyuru e-postalarını yeniden açmak üzeresiniz. Onaylıyor musunuz?') . '</p><form method="post" action="/eposta/yeniden/' . e($tok) . '/">' . csrf_field() . '<div class="row"><button class="btn">' . __e('Evet, aç') . '</button><a class="btn ghost" href="/hesap/tercihler/">' . __e('Vazgeç') . '</a></div></form>');
});
route('POST', '/eposta/yeniden/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    csrf_check(); $t = mail_token_parse($tok); if (!$t || $t['scope'] !== 'resub') em_bad_token();
    $me = require_login(); if ((int)$me['id'] !== $t['uid']) em_bad_token();
    [$ok, $msg] = mail_resubscribe_confirm($t['uid'], $t['x']);
    em_public_page($ok ? __('İşlem tamamlandı') : __('Olmadı'), '<p>' . e($msg) . '</p><p><a class="btn" href="/hesap/tercihler/">' . __e('Tercihlerime git') . '</a></p>', $ok ? 200 : 400);
});
// İzin isteği e-postasındaki bağlantı: GET durum DEĞİŞTİRMEZ (posta tarayıcıları rıza veremez); yanıt yalnız sayfadaki düğmeyle (POST) kaydedilir. Oturum gerekmez: belirteç kimliktir.
route('GET', '/eposta/izin/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); $u = $t && $t['scope'] === 'consent' ? mail_consent_member($t['uid'], $t['x']) : null; if (!$u) em_bad_token();
    if (mail_news_state((int)$u['id'])['on']) { em_public_page(__('Bülten e-postaları açık'), '<p>' . __e('Bülten ve duyuru e-postaları hesabınızda zaten açık. İstediğiniz zaman Hesap → Tercihler sayfasından kapatabilirsiniz.') . '</p><p><a class="btn" href="/">' . __e('Ana sayfa') . '</a></p>'); return; }
    em_public_page(__('E-posta izni'), '<p>' . e(__('{adres} adresine ayda bir öne çıkan konuların özetini, duyuruları ve doğum günü tebriğini göndermek istiyoruz. Onaylıyor musunuz?', ['adres' => mail_mask_email((string)$u['email'])])) . '</p><p class="hint">' . __e('Hayır derseniz bu tür e-posta göndermeyiz. Hesabınızla ilgili e-postalar (parola sıfırlama, özel mesaj bildirimi) bundan etkilenmez.') . '</p>'
        . '<form method="post" action="/eposta/izin/' . e($tok) . '/"><div class="row" style="gap:8px;margin-top:14px"><button class="btn" name="cevap" value="evet">' . __e('Evet, almak istiyorum') . '</button><button class="btn ghost" name="cevap" value="hayir">' . __e('Hayır, teşekkürler') . '</button></div></form>');
});
route('POST', '/eposta/izin/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); $u = $t && $t['scope'] === 'consent' ? mail_consent_member($t['uid'], $t['x']) : null; if (!$u) em_bad_token();
    $c = post('cevap'); if (!in_array($c, ['evet', 'hayir'], true)) redirect('/eposta/izin/' . $tok . '/');
    [$ok, $msg] = mail_consent_answer($u, $c === 'evet', $t['cid']);
    em_public_page($ok ? __('İşlem tamamlandı') : __('Olmadı'), '<p>' . e($msg) . '</p><p><a class="btn" href="/">' . __e('Ana sayfa') . '</a></p>', $ok ? 200 : 400);
});
route('GET', '/eposta/sessiz/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); if (!$t || !preg_match('~^m(\d+)$~', $t['scope'], $m)) em_bad_token();
    $th = one('SELECT id,title FROM threads WHERE id=?', [(int)$m[1]]); if (!$th || !one('SELECT id FROM users WHERE id=?', [$t['uid']])) em_bad_token();
    em_public_page(__('Konuyu sessize al'), '<p>' . e(__('«{baslik}» konusundan gelen e-posta bildirimleri durdurulsun mu?', ['baslik' => (string)$th['title']])) . '</p><form method="post" action="/eposta/sessiz/' . e($tok) . '/"><div class="row"><button class="btn">' . __e('Evet, sessize al') . '</button><a class="btn ghost" href="/">' . __e('Vazgeç') . '</a></div></form><p class="hint">' . __e('Site içi bildirimler etkilenmez.') . '</p>');
});
route('POST', '/eposta/sessiz/(?<tok>' . EM_TOK . ')/', function (string $tok) {
    $t = mail_token_parse($tok); if (!$t || !preg_match('~^m(\d+)$~', $t['scope'], $m)) em_bad_token();
    $tid = (int)$m[1]; $th = one('SELECT id,title FROM threads WHERE id=?', [$tid]); if (!$th || !one('SELECT id FROM users WHERE id=?', [$t['uid']])) em_bad_token();
    q('UPDATE thread_watch SET email_notify=0 WHERE user_id=? AND thread_id=?', [$t['uid'], $tid]); user_pref_set($t['uid'], 'mute_t_' . $tid, (string)time());
    $n = one('SELECT queue_id FROM reply_notice WHERE user_id=? AND thread_id=? AND notified_at=0 AND queue_id>0', [$t['uid'], $tid]); if ($n) mail_queue_cancel((int)$n['queue_id'], 'sessiz');
    mail_event('mute', $t['uid'], 0, 'm');
    em_public_page(__('İşlem tamamlandı'), '<p>' . e(__('«{baslik}» konusundan e-posta bildirimi göndermeyeceğiz.', ['baslik' => (string)$th['title']])) . '</p><p class="hint">' . __e('Yeniden açmak için Hesap → Takip ettiklerim sayfasını kullanabilirsiniz.') . '</p><p><a class="btn" href="/">' . __e('Ana sayfa') . '</a></p>');
});
