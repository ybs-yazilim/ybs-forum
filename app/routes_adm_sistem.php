<?php
declare(strict_types=1);
/**
 * Yönetim paneli — SİSTEM sayfaları (public/index.php `routes_adm_*.php` dosyalarını kendiliğinden yükler; her sayfa kendi menü satırını ekler):
 *   Yönetici ve moderatörler   /yonetim/yetkililer/     (menü: Üyeler)  — yetkili listesi + moderatör atama/kaldırma
 *   Sunucu hata günlüğü        /yonetim/hata-gunlugu/   (menü: Sistem)  — storage/logs/php-error.log'un son kayıtları
 * Hepsi yalnızca yönetici; POST'larda CSRF; her işlem yönetim günlüğüne (mod_log) yazılır. Bu dosyadaki yardımcılar `ads_` önekini taşır.
 * Arayüz metinleri çevrilebilir yazılır (i18n: __e/__h/__n/N_); İngilizce karşılıklar lang/en/yonetim-2.json içindedir.
 */

add_filter('admin_menu_core', function (array $m): array {
    $m[N_('Üyeler')][] = ['/yonetim/yetkililer/', N_('Yönetici ve moderatörler'), 'user', 'admin'];
    $m[N_('Sistem')][] = ['/yonetim/hata-gunlugu/', N_('Sunucu hata günlüğü'), 'alert', 'admin'];
    return $m;
});

// ================================================================ YÖNETİCİ VE MODERATÖRLER
route('GET', '/yonetim/yetkililer/', function () {
    require_admin();
    $rows = all('SELECT u.id, u.username, u.group_id, u.is_admin, u.is_mod, u.is_banned, u.state, u.message_count, u.last_seen, g.title gtitle
                 FROM users u LEFT JOIN groups_ g ON g.id=u.group_id WHERE u.is_admin=1 OR u.is_mod=1 ORDER BY u.is_admin DESC, u.username_lc');
    $nAdmin = 0; $nMod = 0; foreach ($rows as $r) { if ($r['is_admin']) $nAdmin++; else $nMod++; }
    $states = ['email_confirm' => N_('E-posta onayı bekliyor'), 'moderated' => N_('Onay bekliyor'), 'rejected' => N_('Reddedildi'), 'disabled' => N_('Devre dışı')];
    $h = '<h1 class="page">' . __e('Yönetici ve moderatörler') . '</h1><p class="lead">'
        . __e('Yönetici ya da moderatör yetkisi olan tüm hesaplar. Moderatörler şikâyet, onay kuyruğu, yasak ve uyarı gibi moderasyon sayfalarını kullanır; ayarlar, gruplar ve eklentiler yalnızca yöneticiye açıktır. Yönetici hesapları bu sayfadan değiştirilemez.') . '</p>';
    $h .= '<div class="tiles"><div class="tile"><div class="l">' . __e('Yönetici') . '</div><div class="n">' . num($nAdmin) . '</div></div><div class="tile ok"><div class="l">' . __e('Yalnızca moderatör') . '</div><div class="n">' . num($nMod) . '</div></div></div>';
    $h .= '<section class="card"><div class="card-h">' . __e('Moderatör ata') . '</div><div class="card-b"><form method="post" action="/yonetim/yetkililer/ekle/" class="row">' . csrf_field()
        . '<input name="username" placeholder="' . __e('Üye adı (tam olarak)') . '" required maxlength="60" autocomplete="off" style="max-width:280px"><button class="btn">' . __e('Moderatör yap') . '</button></form>'
        . '<p class="hint" style="margin-top:8px">' . __e('Üye adını eksiksiz yazın (büyük/küçük harf fark etmez). Yalnızca etkin (doğrulanmış, yasaksız) üyeler moderatör yapılabilir.') . '</p></div></section>';
    $h .= '<section class="card"><div class="tscroll"><table class="t"><tr><th>' . __e('Üye') . '</th><th>' . __e('Grup') . '</th><th>' . __e('Yetki') . '</th><th>' . __e('Mesaj') . '</th><th>' . __e('Son görülme') . '</th><th></th></tr>';
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $role = ($r['is_admin'] ? '<span class="badge2 blue">' . __e('Yönetici') . '</span> ' : '') . ($r['is_mod'] ? '<span class="badge2 green">' . __e('Moderatör') . '</span> ' : '')
            . ($r['is_banned'] ? '<span class="prefix red">' . __e('Yasaklı') . '</span> ' : '') . (isset($states[$r['state']]) ? '<span class="prefix orange">' . e(__($states[$r['state']])) . '</span>' : '');
        $act = $r['is_admin'] ? '<span class="hint" title="' . __e('Yönetici hesapları bu sayfadan değiştirilemez') . '">' . __e('Değiştirilemez') . '</span>'
            : '<a class="btn ghost sm" href="/yonetim/uye/' . $id . '/">' . __e('Yönet') . '</a> ' . adm_btn('/yonetim/yetkililer/kaldir/' . $id . '/', __e('Moderatörlüğü kaldır'), [], 'danger sm',
                __('«{ad}» adlı üyenin moderatörlüğü kaldırılsın mı? Üye normal üye olarak kalır; grubu değişmez.', ['ad' => $r['username']]));
        $h .= '<tr><td><a href="' . e(url_user($r)) . '" target="_blank">' . e($r['username']) . '</a></td><td>' . e((string)($r['gtitle'] ?? '—')) . '</td><td>' . $role . '</td><td class="nw">' . num((int)$r['message_count'])
            . '</td><td class="nw">' . e(fdatetime((int)$r['last_seen'])) . '</td><td class="nw">' . $act . '</td></tr>';
    }
    if (!$rows) $h .= '<tr><td colspan="6"><div class="empty">' . __e('Yetkili hesap bulunamadı.') . '</div></td></tr>';
    admin_page(N_('Yönetici ve moderatörler'), $h . '</table></div></section><p class="hint">'
        . __h('Moderatör yetkisi grup üyeliğinden bağımsızdır; üyenin grubunu değiştirmek için {uyeler} sayfasından üyeyi açın.', ['uyeler' => '<a href="/yonetim/uyeler/">' . __e('Üyeler') . '</a>']) . '</p>');
});
route('POST', '/yonetim/yetkililer/ekle/', function () {
    csrf_check(); require_admin(); $name = mb_substr(post('username'), 0, 60);
    $u = $name !== '' ? one('SELECT * FROM users WHERE username_lc=?', [mb_strtolower($name)]) : null;
    if (!$u) flash(__('«{ad}» adında bir üye bulunamadı. Üye adını tam olarak yazın.', ['ad' => $name]), 'err');
    elseif ($u['is_admin']) flash(__('«{ad}» bir yöneticidir; yönetici hesapları bu sayfadan değiştirilemez.', ['ad' => $u['username']]), 'err');
    elseif ($u['is_mod']) flash(__('«{ad}» zaten moderatör.', ['ad' => $u['username']]), 'err');
    elseif ($u['is_banned'] || $u['state'] !== 'valid') flash(__('«{ad}» moderatör yapılamaz: hesap etkin değil (yasaklı ya da doğrulanmamış).', ['ad' => $u['username']]), 'err');
    else {
        q('UPDATE users SET is_mod=1 WHERE id=? AND is_admin=0', [$u['id']]);          // koşul: yönetici satırına asla dokunulmaz
        mod_log('staff_mod_add', 'user', (int)$u['id'], $u['username']); flash(__('«{ad}» artık moderatör.', ['ad' => $u['username']]));
    }
    redirect('/yonetim/yetkililer/');
});
route('POST', '/yonetim/yetkililer/kaldir/(?<id>\d+)/', function (string $id) {
    csrf_check(); require_admin(); $u = one('SELECT * FROM users WHERE id=?', [(int)$id]);
    if (!$u) flash(__('Üye bulunamadı.'), 'err');
    elseif ($u['is_admin']) flash(__('«{ad}» bir yöneticidir; yönetici hesapları bu sayfadan değiştirilemez.', ['ad' => $u['username']]), 'err');
    elseif (!$u['is_mod']) flash(__('«{ad}» zaten moderatör değil.', ['ad' => $u['username']]), 'err');
    else {
        q('UPDATE users SET is_mod=0 WHERE id=? AND is_admin=0', [$u['id']]);          // koşul: yönetici satırına asla dokunulmaz
        mod_log('staff_mod_remove', 'user', (int)$u['id'], $u['username']); flash(__('«{ad}» artık moderatör değil.', ['ad' => $u['username']]));
    }
    redirect('/yonetim/yetkililer/');
});

// ================================================================ SUNUCU HATA GÜNLÜĞÜ
/** Uygulamanın hata günlüğü (public/index.php bu dosyaya yazar). Sayfa YALNIZCA bu sabit yolu okur/temizler; dışarıdan yol alınmaz. */
function ads_log_file(): string { return dirname(__DIR__) . '/storage/logs/php-error.log'; }
/**
 * Dosyanın SON $maxBytes baytını okuyup satırlara böler (dosya ne kadar büyük olursa olsun tamamı belleğe alınmaz).
 * Döner: [satırlar (eskiden yeniye, en çok $maxLines), daha eski içerik gösterilmiyor mu?]
 */
function ads_log_tail(string $file, int $maxBytes = 131072, int $maxLines = 300): array
{
    $size = (int)@filesize($file); $fh = $size > 0 ? @fopen($file, 'rb') : false;
    if (!$fh) return [[], false];
    $from = max(0, $size - $maxBytes);
    if ($from > 0) fseek($fh, $from - 1);                        // bir önceki baytı da oku: kesim satır başına denk geliyor mu?
    $buf = (string)fread($fh, $maxBytes + 1); fclose($fh);
    if ($from > 0) {
        $prev = $buf[0] ?? ''; $buf = (string)substr($buf, 1);
        if ($prev !== "\n") { $nl = strpos($buf, "\n"); if ($nl !== false) $buf = (string)substr($buf, $nl + 1); }      // ortadan başlayan ilk (yarım) satırı at (hiç satır sonu yoksa dev tek satırın sonu gösterilir)
    }
    $buf = rtrim($buf, "\r\n"); $lines = $buf === '' ? [] : (preg_split('/\r\n|\n|\r/', $buf) ?: []);
    return [array_slice($lines, -$maxLines), $from > 0 || count($lines) > $maxLines];
}
/** PHP'nin günlük satırı başına koyduğu "[25-Nov-2026 12:34:56 Europe/Istanbul]" damgasını gg/aa/yyyy biçimine çevirir (kullanıcıya görünen tarihler gg/aa/yyyy). */
function ads_log_date(string $line): string
{
    static $mon = ['Jan' => '01', 'Feb' => '02', 'Mar' => '03', 'Apr' => '04', 'May' => '05', 'Jun' => '06', 'Jul' => '07', 'Aug' => '08', 'Sep' => '09', 'Oct' => '10', 'Nov' => '11', 'Dec' => '12'];
    return (string)preg_replace_callback('~^\[(\d{2})-([A-Za-z]{3})-(\d{4}) (\d{2}:\d{2}:\d{2})([^\]]*)\]~',
        fn(array $m) => isset($mon[$m[2]]) ? '[' . $m[1] . '/' . $mon[$m[2]] . '/' . $m[3] . ' ' . $m[4] . $m[5] . ']' : $m[0], $line, 1);
}

route('GET', '/yonetim/hata-gunlugu/', function () {
    require_admin(); $f = ads_log_file(); $exists = is_file($f); $size = $exists ? (int)@filesize($f) : 0;
    $h = '<h1 class="page">' . __e('Sunucu hata günlüğü') . '</h1><p class="lead">'
        . __h('Uygulamanın yakaladığı PHP ve uygulama hataları {dosya} dosyasına yazılır. Burada son kayıtlar, en yenisi üstte olacak şekilde görünür; dosya çok büyük olsa bile yalnızca sonundaki 128 KB okunur.', ['dosya' => '<code>storage/logs/php-error.log</code>']) . '</p>';
    if (!$exists || $size === 0) {
        $h .= '<section class="card"><div class="empty">' . ($exists ? __e('Günlük dosyası boş.') : __e('Henüz günlük dosyası yok.')) . ' ' . __e('Uygulama bir hata aldığında kayıtlar burada görünür.')
            . '<div class="hint" style="margin-top:6px">' . __e('Hata kaydı olmaması iyi bir işarettir.') . '</div></div></section>';
        admin_page(N_('Sunucu hata günlüğü'), $h); return;
    }
    if (!is_readable($f)) {
        admin_page(N_('Sunucu hata günlüğü'), $h . '<section class="card"><div class="empty">' . __e('Günlük dosyası okunamıyor; sunucudaki dosya izinlerini denetleyin.') . '</div></section>'); return;
    }
    [$lines, $cut] = ads_log_tail($f);
    $entries = [];                                                // PHP günlüğünde bir kayıt "[tarih] …" ile başlar; "#0 …" gibi izleme satırları kayda bağlanır
    foreach ($lines as $ln) {
        if (!$entries || preg_match('~^\[\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2}[^\]]*\]~', $ln)) $entries[] = [$ln]; else $entries[count($entries) - 1][] = $ln;
    }
    $entries = array_reverse($entries);                           // en yeni üstte (kayıt içi satır sırası korunur)
    $h .= '<div class="tiles"><div class="tile"><div class="l">' . __e('Dosya boyutu') . '</div><div class="n" style="font-size:19px">' . e(fmt_bytes((float)$size)) . '</div></div>'
        . '<div class="tile"><div class="l">' . __e('Son değişiklik') . '</div><div class="n" style="font-size:19px">' . e(fdatetime((int)@filemtime($f))) . '</div></div>'
        . '<div class="tile ' . ($entries ? 'warn' : 'ok') . '"><div class="l">' . __e('Gösterilen kayıt') . '</div><div class="n" style="font-size:19px">' . num(count($entries)) . '</div><div class="s">' . e(__n('{n} satır', '{n} satır', count($lines))) . ($cut ? ' · ' . __e('daha eskiler gösterilmiyor') : '') . '</div></div></div>';
    $h .= '<style>.elog{background:#101c28;color:#d6e4f0;font:12.5px/1.55 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}.elog .e{padding:7px 16px;border-top:1px solid rgba(255,255,255,.07);white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word}'
        . '.elog .e:first-child{border-top:0}.elog .e.bad{color:#ffb8b8;box-shadow:inset 3px 0 0 #e04b4b}.elog .e.warn{color:#ffdca8;box-shadow:inset 3px 0 0 #f5a21f}</style>';
    $h .= '<section class="card"><div class="card-h"><span>' . __e('Son kayıtlar') . ' <span class="hint">' . __e('(en yeni üstte)') . '</span></span><span class="row"><a class="btn ghost sm" href="/yonetim/hata-gunlugu/">' . __e('Yenile') . '</a>'
        . adm_btn('/yonetim/hata-gunlugu/temizle/', __e('Günlüğü temizle'), [], 'danger sm', __('Sunucu hata günlüğü tamamen silinsin mi? Bu işlem geri alınamaz.')) . '</span></div><div class="elog">';
    foreach ($entries as $en) {
        $head = ads_log_date($en[0]); $en[0] = $head;
        $sev = preg_match('~Fatal error|Parse error|Uncaught|\[forum\]~i', $head) ? 'bad' : (preg_match('~Warning|Deprecated|Notice|\[eklenti\]~i', $head) ? 'warn' : '');
        $h .= '<div class="e ' . $sev . '">' . e(implode("\n", array_map(fn(string $s) => mb_strlen($s) > 3000 ? mb_substr($s, 0, 3000) . ' … ' . __('(satır kısaltıldı)') : $s, $en))) . '</div>';
    }
    admin_page(N_('Sunucu hata günlüğü'), $h . ($entries ? '' : '<div class="empty">' . __e('Günlükte gösterilecek kayıt yok (yalnızca boş satırlar).') . '</div>') . '</div></section>');
});
route('POST', '/yonetim/hata-gunlugu/temizle/', function () {
    csrf_check(); require_admin(); $f = ads_log_file();
    if (!is_file($f)) { flash(__('Günlük dosyası zaten yok; temizlenecek bir şey kalmadı.')); redirect('/yonetim/hata-gunlugu/'); }
    $size = (int)@filesize($f); $fh = @fopen($f, 'cb');
    if (!$fh || !flock($fh, LOCK_EX)) { if ($fh) fclose($fh); flash(__('Günlük dosyası temizlenemedi (yazma izni yok).'), 'err'); redirect('/yonetim/hata-gunlugu/'); }
    ftruncate($fh, 0); fflush($fh); flock($fh, LOCK_UN); fclose($fh);                // dosya silinmez, boşaltılır (PHP ekleme kipiyle yazmaya devam eder)
    mod_log('error_log_clear', 'log', 0, 'php-error.log temizlendi (' . fmt_bytes((float)$size) . ')');        // i18n-ok: yönetim günlüğü kaydı (veritabanına yazılır, arayüz metni değil)
    flash(__('Sunucu hata günlüğü temizlendi ({boyut}).', ['boyut' => fmt_bytes((float)$size)]));
    redirect('/yonetim/hata-gunlugu/');
});
