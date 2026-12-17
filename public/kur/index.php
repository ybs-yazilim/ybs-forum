<?php
declare(strict_types=1);
/**
 * YBS Forum kurulum sihirbazı. Adresi: https://siteniz/kur/ — kurulum bitince kendini kilitler (storage/kurulum.kilit); güvenlik için bu klasörü silin.
 * Adımlar: 1) dil seçimi (Türkçe / English)  2) sunucu gereksinimleri  3) veritabanı + site + yönetici bilgileri (tek form)  4) sonuç. Parolalar sunucuda saklanmaz; yalnızca CSRF belirteci oturumdadır.
 * Sihirbazın dili: ?dil= > form alanı > oturum > çerez (ybsf_lang) > tarayıcı dili > Türkçe; seçilen dil kurulan forumun varsayılan dili olur ve tohum veriler o dilde üretilir (veritabanı gerekmez).
 * İsteğe bağlı kilit: storage/kurulum.anahtar dosyası oluşturursanız (içine rastgele bir metin yazın) sihirbaz o metni sorar — kurulum bitmeden siteyi yayına açmak zorunda kalırsanız önerilir.
 */
require dirname(__DIR__, 2) . '/app/install/kurulum.php';

header('Cache-Control: no-store'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow'); header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('ybs_kur'); session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => $https, 'path' => '/kur/']);
@session_start();
if (empty($_SESSION['t'])) $_SESSION['t'] = bin2hex(random_bytes(24));
$tok = (string)$_SESSION['t'];
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$post = fn(string $k, string $d = '') => is_string($_POST[$k] ?? null) ? trim((string)$_POST[$k]) : $d;

// ---- dil (veritabanı yok): ?dil= > form alanı > oturum > çerez > tarayıcı > Türkçe
kur_lang_boot();
$picked = is_string($_GET['dil'] ?? null) && kur_lang_ok($_GET['dil']) ? $_GET['dil'] : null;
$cookieLang = is_string($_COOKIE['ybsf_lang'] ?? null) && kur_lang_ok($_COOKIE['ybsf_lang']) ? $_COOKIE['ybsf_lang'] : null;
$lang = kur_lang_set($picked ?? (kur_lang_ok($post('dil')) ? $post('dil') : null) ?? ($_SESSION['dil'] ?? null) ?? $cookieLang ?? kur_lang_detect());
if ($picked !== null) {
    $_SESSION['dil'] = $picked; setcookie('ybsf_lang', $picked, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);   // forum açılınca da aynı dil (lang_default de aynı olacak)
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') { header('Location: ?adim=' . max(1, min(3, (int)($_GET['adim'] ?? 2)))); exit; }
}
$_SESSION['dil'] = $lang;

function kur_page(string $title, string $body, int $step = 0): void
{
    global $e, $lang; $steps = [__('Dil'), __('Gereksinimler'), __('Bilgiler'), __('Tamamlandı')]; $m = lang_meta($lang);
    echo '<!doctype html><html lang="' . $e($m['html']) . '" dir="' . $e($m['dir']) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . $e($title) . ' — ' . $e(__('Forum kurulumu')) . '</title><style>'
        . ':root{--c4:#2577b1;--c5:#185886;--c1:#edf6fd;--c2:#bcdef5;--line:#dde3e9;--muted:#6b7886;--ok:#16a34a;--bad:#c62828;--warn:#b86e00}*{box-sizing:border-box}'
        . 'body{margin:0;font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#eef1f5;color:#1c2733}header{background:linear-gradient(135deg,#185886,#2577b1);color:#fff;padding:22px 16px}'
        . 'header div,main{max-width:760px;margin:0 auto}header h1{margin:0;font-size:22px;font-weight:600}header p{margin:4px 0 0;opacity:.85;font-size:13.5px}header a{color:#fff}main{padding:18px 14px 60px}'
        . '.steps{display:flex;gap:6px;margin:0 0 16px;padding:0;list-style:none;font-size:13px}.steps li{flex:1;text-align:center;padding:7px;border-radius:8px;background:#fff;border:1px solid var(--line);color:var(--muted)}.steps li.on{background:var(--c4);color:#fff;border-color:var(--c4);font-weight:600}.steps li.done{color:var(--ok)}'
        . '.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px 20px;margin-bottom:16px;box-shadow:0 1px 3px rgba(16,42,67,.06)}.card h2{margin:0 0 10px;font-size:17px;color:var(--c5)}'
        . 'table{width:100%;border-collapse:collapse}td{padding:7px 4px;border-top:1px solid var(--line);vertical-align:top;font-size:14px}td:first-child{white-space:nowrap;width:34%;font-weight:600}.ok{color:var(--ok);font-weight:700}.warn{color:var(--warn);font-weight:700}.bad{color:var(--bad);font-weight:700}'
        . 'label{display:block;font-weight:600;margin:12px 0 4px;font-size:13.5px}input[type=text],input[type=password],input[type=email],input[type=url],input[type=number]{width:100%;padding:9px 11px;border:1px solid var(--c2);border-radius:8px;font:inherit;background:#fff}'
        . 'input:focus{outline:0;border-color:var(--c4);box-shadow:0 0 0 3px rgba(71,167,235,.2)}.row{display:grid;grid-template-columns:1fr 120px;gap:10px}.hint{font-size:12.5px;color:var(--muted);margin-top:4px}'
        . '.chk{display:flex;gap:9px;align-items:flex-start;font-weight:400;margin:12px 0 0}.chk input{margin-top:4px}.btn{display:inline-block;background:var(--c4);color:#fff;border:0;border-radius:8px;padding:10px 20px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}'
        . '.btn:hover{background:var(--c5)}.btn.ghost{background:#fff;color:var(--c4);border:1px solid var(--c2)}.btn[disabled]{opacity:.5;cursor:not-allowed}.err{background:#fdecec;border:1px solid #f1b5b5;color:#8a1c1c;padding:10px 14px;border-radius:8px;margin-bottom:14px}'
        . '.okbox{background:#eaf7ef;border:1px solid #b7e1c5;color:#17633a;padding:10px 14px;border-radius:8px;margin-bottom:14px}pre{background:#0f2233;color:#d9ecff;padding:12px 14px;border-radius:8px;overflow:auto;font-size:13px}.bar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:16px}'
        . '.langs{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:14px 0}.langs a{display:block;text-align:center;padding:22px 10px;border:2px solid var(--c2);border-radius:12px;background:#fff;color:var(--c5);font-size:20px;font-weight:600;text-decoration:none}.langs a:hover,.langs a.on{border-color:var(--c4);background:var(--c1)}.langs small{display:block;font-size:12.5px;font-weight:400;color:var(--muted);margin-top:4px}'
        . '#sinama{font-size:13.5px}</style></head><body><header><div><h1>' . $e(__('Forum kurulumu')) . '</h1><p>' . $e(__('YBS Forum {s} — birkaç dakikada hazır', ['s' => kur_version()])) . ($step > 1 && $step < 4 ? ' · <a href="?adim=1">🌐 ' . $e(kur_langs()[$lang] ?? $lang) . ' (' . $e(__('değiştir')) . ')</a>' : '') . '</p></div></header><main>';
    if ($step) { echo '<ol class="steps">'; foreach ($steps as $i => $s) echo '<li class="' . ($i + 1 === $step ? 'on' : ($i + 1 < $step ? 'done' : '')) . '">' . ($i + 1) . '. ' . $e($s) . '</li>'; echo '</ol>'; }
    echo $body . '</main></body></html>';
}

// ---- kurulu mu?
if (kur_installed()) {
    http_response_code(403);
    kur_page(__('Kurulum tamamlanmış'), '<div class="card"><h2>' . $e(__('Kurulum zaten yapılmış')) . '</h2><p>' . $e(__('Bu sihirbaz kilitlidir. Siteyi açmak için ana sayfaya gidin.')) . ' <a href="/">' . $e(__('Ana sayfa')) . '</a></p><p class="hint">' . __h('Güvenlik için sunucudaki {dizin} klasörünü silmeniz önerilir.', ['dizin' => '<b>public/kur</b>']) . '</p></div>');
    exit;
}
// ---- isteğe bağlı kurulum anahtarı
$keyFile = kur_storage_dir() . '/kurulum.anahtar';
if (is_file($keyFile) && empty($_SESSION['anahtar_ok'])) {
    $want = trim((string)file_get_contents($keyFile)); $bad = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($tok, $post('t')) && $want !== '' && hash_equals($want, $post('anahtar'))) { $_SESSION['anahtar_ok'] = 1; header('Location: ./'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') $bad = true;
    kur_page(__('Kurulum anahtarı'), '<div class="card"><h2>' . $e(__('Kurulum anahtarı')) . '</h2>' . ($bad ? '<div class="err">' . $e(__('Anahtar yanlış.')) . '</div>' : '') . '<p>' . __h('Bu kurulum korumalı. Sunucudaki {dosya} dosyasının içindeki metni yazın.', ['dosya' => '<code>storage/kurulum.anahtar</code>']) . '</p>'
        . '<form method="post"><input type="hidden" name="t" value="' . $e($tok) . '"><label for="a">' . $e(__('Anahtar')) . '</label><input id="a" name="anahtar" type="password" autocomplete="off" required><div class="bar"><button class="btn">' . $e(__('Devam')) . '</button></div></form></div>');
    exit;
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? $post('action') : '';
$v = ['db_host' => $post('db_host', 'localhost'), 'db_port' => $post('db_port', '3306'), 'db_name' => $post('db_name'), 'db_user' => $post('db_user'), 'db_create' => $post('db_create'),
    'site_title' => $post('site_title'), 'site_url' => $post('site_url', ($https ? 'https' : 'http') . '://' . preg_replace('~[^A-Za-z0-9.:-]~', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))),
    'site_desc' => $post('site_desc'), 'admin_user' => $post('admin_user', __('yonetici')), 'admin_email' => $post('admin_email'), 'sample' => $_SERVER['REQUEST_METHOD'] === 'POST' ? $post('sample') : '1'];
$dbFrom = fn() => ['host' => $v['db_host'], 'port' => (int)$v['db_port'], 'name' => $v['db_name'], 'user' => $v['db_user'], 'pass' => (string)($_POST['db_pass'] ?? '')];

// ---- veritabanı bağlantı sınaması (AJAX)
if ($action === 'sina') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($tok, $post('t'))) { http_response_code(400); echo json_encode(['ok' => false, 'error' => __('Oturum doğrulaması başarısız; sayfayı yenileyin.')], JSON_UNESCAPED_UNICODE); exit; }
    $r = kur_check_db($dbFrom(), $v['db_create'] === '1');
    echo json_encode($r['ok'] ? ['ok' => true, 'msg' => __('Bağlantı başarılı ({s}).', ['s' => $r['version']]) . ($r['created'] ? ' ' . __('Veritabanı oluşturuldu.') : '') . ((int)$r['tables'] > 0 ? ' ' . __('DİKKAT: veritabanı boş değil ({n} tablo) — kurulum boş veritabanı ister.', ['n' => (int)$r['tables']]) : ' ' . __('Veritabanı boş, kuruluma hazır.')) . ($r['warn'] ? ' ' . $r['warn'] : ''), 'empty' => (int)$r['tables'] === 0]
        : ['ok' => false, 'error' => $r['error']], JSON_UNESCAPED_UNICODE); exit;
}

$error = '';
// ---- kurulum
if ($action === 'kur') {
    if (!hash_equals($tok, $post('t'))) $error = __('Oturum doğrulaması başarısız; sayfayı yenileyip tekrar deneyin.');
    elseif (($_POST['admin_pass'] ?? '') !== ($_POST['admin_pass2'] ?? '')) $error = __('Yönetici parolaları aynı değil.');
    else {
        @set_time_limit(180);
        $r = kur_install(['db' => $dbFrom(), 'db_create' => $v['db_create'] === '1', 'site_title' => $v['site_title'], 'site_url' => $v['site_url'], 'site_desc' => $v['site_desc'], 'admin_user' => $v['admin_user'],
            'admin_email' => $v['admin_email'], 'admin_pass' => (string)($_POST['admin_pass'] ?? ''), 'sample' => $v['sample'] === '1', 'lang' => $lang]);
        if ($r['ok']) {
            $_SESSION = []; $_SESSION['dil'] = $lang; $cron = implode("\n", kur_cron_lines());
            kur_page(__('Kurulum tamamlandı'), '<div class="card"><h2>' . $e(__('Kurulum tamamlandı')) . ' 🎉</h2><div class="okbox">' . __h('Forumunuz hazır. Yönetici hesabı: {ad}', ['ad' => '<b>' . $e($v['admin_user']) . '</b>']) . '</div><ul>'
                . implode('', array_map(fn($s) => '<li>' . $e($s) . '</li>', $r['steps'])) . '</ul>' . ($r['warn'] ? '<p class="hint">' . $e($r['warn']) . '</p>' : '')
                . '<div class="bar"><a class="btn" href="' . $e($v['site_url']) . '/giris/">' . $e(__('Yönetici olarak giriş yap')) . '</a><a class="btn ghost" href="/">' . $e(__('Siteyi aç')) . '</a></div></div>'
                . '<div class="card"><h2>' . $e(__('Şimdi yapmanız gerekenler')) . '</h2><ol><li>' . __h('{baslik} (e-posta kuyruğu ve bakım): sunucuda {komut} ile şunları ekleyin (aaPanel: Cron → Shell betiği):', ['baslik' => '<b>' . $e(__('Zamanlanmış görevler')) . '</b>', 'komut' => '<code>crontab -e</code>']) . '<pre>' . $e($cron) . '</pre></li>'
                . '<li>' . __h('{baslik} Yönetim → Ayarlar → E-posta bölümüne SMTP bilgilerinizi girin; çalıştıktan sonra Ayarlar → Üyelik’ten e-posta doğrulamasını açın.', ['baslik' => '<b>' . $e(__('E-posta (SMTP):')) . '</b>']) . '</li>'
                . '<li>' . __h('{baslik} Yönetim → Sayfalar → «Şartlar», «Gizlilik politikası», «Çerez politikası» metinlerini kendi bilgilerinize göre düzenleyin (hukuki gözden geçirme önerilir).', ['baslik' => '<b>' . $e(__('Yasal sayfalar:')) . '</b>']) . '</li>'
                . '<li>' . __h('{baslik} Yönetim → Diller sayfasından yeni diller (dil paketi) ekleyebilir, metinleri düzeltebilirsiniz.', ['baslik' => '<b>' . $e(__('Diller:')) . '</b>']) . '</li>'
                . '<li>' . __h('{baslik} sunucudaki {dizin} klasörünü silin (kurulum kilitli olduğundan çalışmaz). Rehber: {rehber} (HTTPS, php.ini, dosya izinleri).', ['baslik' => '<b>' . $e(__('Güvenlik:')) . '</b>', 'dizin' => '<code>public/kur</code>', 'rehber' => '<code>deploy/GUVENLIK.md</code>']) . '</li></ol></div>', 4);
            exit;
        }
        $error = $r['error'];
    }
}

// ---- adım 1: dil seçimi
$step = (int)($_GET['adim'] ?? ($action === 'kur' ? 3 : 1));
if ($step <= 1 && $action !== 'kur') {
    $names = kur_langs(); $btn = '';
    foreach ($names as $c => $n) $btn .= '<a href="?dil=' . $e($c) . '&amp;adim=2"' . ($c === $lang ? ' class="on"' : '') . ' lang="' . $e($c) . '">' . $e($n) . '<small>' . $e(__in($c, fn() => __('Kurulumu bu dilde yap'))) . '</small></a>';
    kur_page(__('Dil seçimi'), '<div class="card"><h2>🌐 ' . $e(__in('tr', fn() => __('Dil seçimi'))) . ' / ' . $e(__in('en', fn() => __('Dil seçimi'))) . '</h2><div class="langs">' . $btn . '</div>'
        . '<p>' . $e(__in('tr', fn() => __('Sihirbazın ve forumun varsayılan dili. Kurulumdan sonra Yönetim → Diller sayfasından değiştirebilir, yeni diller (dil paketi) ekleyebilirsiniz.'))) . '</p>'
        . '<p class="hint">' . $e(__in('en', fn() => __('Sihirbazın ve forumun varsayılan dili. Kurulumdan sonra Yönetim → Diller sayfasından değiştirebilir, yeni diller (dil paketi) ekleyebilirsiniz.'))) . '</p></div>', 1);
    exit;
}

// ---- adım 2: gereksinimler
[$reqs, $reqOk] = kur_requirements();
if ($step === 2 && $action !== 'kur') {
    $rows = ''; foreach ($reqs as [$ad, $d, $ac]) $rows .= '<tr><td>' . $e($ad) . '</td><td><span class="' . ($d === 'ok' ? 'ok' : ($d === 'warn' ? 'warn' : 'bad')) . '">' . ($d === 'ok' ? '✓ ' . $e(__('Uygun')) : ($d === 'warn' ? '! ' . $e(__('Uyarı')) : '✕ ' . $e(__('Eksik')))) . '</span> <span class="hint">' . $e($ac) . '</span></td></tr>';
    kur_page(__('Gereksinimler'), '<div class="card"><h2>' . $e(__('Sunucu gereksinimleri')) . '</h2><table>' . $rows . '</table><div class="bar">' . ($reqOk ? '<a class="btn" href="?adim=3">' . $e(__('Devam')) . '</a><span class="hint">' . $e(__('Her şey uygun.')) . '</span>' : '<a class="btn" href="?adim=2">' . $e(__('Yeniden denetle')) . '</a><span class="bad">' . $e(__('Kırmızı satırları düzeltmeden devam edilemez.')) . '</span>') . '</div></div>'
        . '<p class="hint">' . $e(__('Gereksinim: PHP {s}+ (8.2 veya üstü önerilir), MySQL 5.7+ ya da MariaDB 10.3+. Kurulum veritabanı boş olmalıdır; mevcut veriye dokunulmaz.', ['s' => KUR_MIN_PHP])) . '</p>', 2);
    exit;
}
if (!$reqOk) { header('Location: ?adim=2'); exit; }

// ---- adım 3: bilgiler
$js = json_encode(['test' => __('Sınanıyor…'), 'fail' => __('Sınama yapılamadı.'), 'busy' => __('Kuruluyor…')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
kur_page(__('Bilgiler'), ($error !== '' ? '<div class="err">' . $e($error) . '</div>' : '') . '<form method="post" autocomplete="off"><input type="hidden" name="t" value="' . $e($tok) . '"><input type="hidden" name="action" value="kur"><input type="hidden" name="dil" value="' . $e($lang) . '">'
    . '<div class="card"><h2>' . $e(__('1. Veritabanı')) . '</h2><p class="hint">' . $e(__('Barındırma panelinizden (aaPanel, cPanel…) boş bir MySQL/MariaDB veritabanı ve kullanıcısı oluşturun; bilgilerini aşağıya yazın.')) . '</p>'
    . '<div class="row"><div><label for="dh">' . $e(__('Sunucu')) . '</label><input id="dh" name="db_host" type="text" value="' . $e($v['db_host']) . '" required></div><div><label for="dp">' . $e(__('Port')) . '</label><input id="dp" name="db_port" type="number" value="' . $e($v['db_port']) . '" min="1" max="65535"></div></div>'
    . '<label for="dn">' . $e(__('Veritabanı adı')) . '</label><input id="dn" name="db_name" type="text" value="' . $e($v['db_name']) . '" required><label for="du">' . $e(__('Kullanıcı adı')) . '</label><input id="du" name="db_user" type="text" value="' . $e($v['db_user']) . '" required>'
    . '<label for="dw">' . $e(__('Parola')) . '</label><input id="dw" name="db_pass" type="password" autocomplete="new-password"><label class="chk"><input type="checkbox" name="db_create" value="1"' . ($v['db_create'] === '1' ? ' checked' : '') . '><span>' . $e(__('Veritabanı yoksa oluşturmayı dene (kullanıcının yetkisi varsa)')) . '</span></label>'
    . '<div class="bar"><button type="button" class="btn ghost" id="sina">' . $e(__('Bağlantıyı sına')) . '</button><span id="sinama" class="hint"></span></div></div>'
    . '<div class="card"><h2>' . $e(__('2. Site')) . '</h2><label for="st">' . $e(__('Site adı')) . '</label><input id="st" name="site_title" type="text" value="' . $e($v['site_title']) . '" maxlength="80" required placeholder="' . $e(__('Örn. Kalite Forumu')) . '">'
    . '<label for="su">' . $e(__('Site adresi')) . '</label><input id="su" name="site_url" type="url" value="' . $e($v['site_url']) . '" required><div class="hint">' . $e(__('Ziyaretçilerin kullanacağı adres (örn. https://forum.ornek.com). Sonda eğik çizgi olmasın. Canlıda HTTPS kullanın.')) . '</div>'
    . '<label for="sd">' . $e(__('Kısa açıklama')) . ' <span class="hint">(' . $e(__('isteğe bağlı')) . ')</span></label><input id="sd" name="site_desc" type="text" value="' . $e($v['site_desc']) . '" maxlength="200">'
    . '<label class="chk"><input type="checkbox" name="sample" value="1"' . ($v['sample'] === '1' ? ' checked' : '') . '><span>' . $e(__('Örnek forum yapısı ve karşılama konusu oluştur (sonradan silebilirsiniz)')) . '</span></label></div>'
    . '<div class="card"><h2>' . $e(__('3. Yönetici hesabı')) . '</h2><label for="au">' . $e(__('Kullanıcı adı')) . '</label><input id="au" name="admin_user" type="text" value="' . $e($v['admin_user']) . '" required pattern="[\p{L}\p{N}_.\-]{3,30}"><div class="hint">' . $e(__('3–30 karakter; harf, rakam, _ . - (tahmin edilmesi kolay «admin» yerine farklı bir ad önerilir).')) . '</div>'
    . '<label for="ae">' . $e(__('E-posta')) . '</label><input id="ae" name="admin_email" type="email" value="' . $e($v['admin_email']) . '" required><label for="ap">' . $e(__('Parola')) . '</label><input id="ap" name="admin_pass" type="password" minlength="10" autocomplete="new-password" required><div class="hint">' . $e(__('En az 10 karakter; harf, rakam ve simge karıştırın.')) . '</div>'
    . '<label for="ap2">' . $e(__('Parola (tekrar)')) . '</label><input id="ap2" name="admin_pass2" type="password" minlength="10" autocomplete="new-password" required></div>'
    . '<div class="bar"><a class="btn ghost" href="?adim=2">← ' . $e(__('Geri')) . '</a><button class="btn" id="kur">' . $e(__('Kurulumu başlat')) . '</button><span class="hint">' . $e(__('Birkaç saniye sürer; sayfayı kapatmayın.')) . '</span></div></form>'
    . '<script>(function(){var L=' . $js . ',b=document.getElementById("sina"),o=document.getElementById("sinama"),f=b.form;b.addEventListener("click",function(){var d=new FormData(f);d.set("action","sina");o.textContent=L.test;o.className="hint";fetch("",{method:"POST",body:d,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){o.textContent=j.ok?j.msg:j.error;o.className=j.ok?(j.empty?"ok":"warn"):"bad"}).catch(function(){o.textContent=L.fail;o.className="bad"})});f.addEventListener("submit",function(){var k=document.getElementById("kur");k.disabled=true;k.textContent=L.busy})})();</script>', 3);
