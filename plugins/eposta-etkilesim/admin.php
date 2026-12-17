<?php
declare(strict_types=1);
if (!function_exists('add_action')) { http_response_code(404); exit; }
/**
 * E-POSTA ETKİLEŞİM — yönetim sayfaları (yalnız yönetici; her POST: csrf_check() + require_admin() EN BAŞTA, işlemler mod_log ile günlüklü).
 * plugin.php bu dosyayı yalnız /yonetim/eposta/kampanyalar/… adreslerinde yükler.
 */
function em_pint(string $k, int $min, int $max, int $d): int { $v = post($k); return $v === '' || !preg_match('~^-?\d+$~', $v) ? $d : max($min, min($max, (int)$v)); }
function em_save_cfg(array $kv): void { foreach ($kv as $k => $v) plugin_set(EM_SLUG, $k, $v); }
function em_camp_or_404(string $k): array { $c = em_camps()[$k] ?? null; if (!$c) not_found(); return $c; }
function em_lang_choice(): string { $l = get('dil'); $en = lang_enabled(); return isset($en[$l]) ? $l : lang_of_user((int)me()['id']); }

// ================================================================ ana sayfa
function em_a_main(): void
{
    require_admin(); $now = time(); $st = em_state(); $b = em_budget(); $on = em_cfg('master') === '1'; $dry = em_cfg('dry_run') === '1'; $res = (array)($st['last_result'] ?? []);
    $h = '<h1 class="page">' . __e('E-posta kampanyaları') . '</h1><p class="lead">' . __e('Üyeleri foruma geri çeken, düzenlenebilir e-posta kampanyaları: uzun süredir girmeyenlere yeni konular, doğum günü, aylık özet, hoş geldin dizisi, yıl dönümü. Gönderim hızı e-posta çekirdeğinin saatlik sınırına (varsayılan 150) ve engel listesine tabidir; bültenden çıkanlara ASLA gitmez. 1 yılı aşkın süredir girmeyenlere pazarlama durur (sunset).') . '</p>' . em_tabs('kamp');
    if (!$on) $h .= '<div class="flash warn">' . __e('Ana şalter KAPALI: hiçbir kampanya e-postası kuyruğa yazılmaz. Önce «Kuru çalıştır» ile kime ne gideceğine bakın, sonra şalteri açın.') . '</div>';
    elseif ($dry) $h .= '<div class="flash warn">' . __e('KURU ÇALIŞTIRMA kipi açık: şalter açık olsa da hiçbir e-posta kuyruğa yazılmaz; yalnız kime ne gideceği hesaplanır.') . '</div>';
    if (trim((string)mail_cfg('mail_company_address')) === '') $h .= '<div class="flash warn">' . __e('Firma adı ve posta adresi boş (Ayarlar → E-posta): bülten altbilgisinde gönderenin kimliği ve adresi bulunmalıdır (ETK).') . '</div>';
    if (setting('mail_enabled') !== '1') $h .= '<div class="flash warn">' . __e('E-posta gönderimi KAPALI (Ayarlar → E-posta): kampanya iletileri kuyruğa yazılır ama gönderilmez.') . '</div>';
    if (em_cfg('audience') === 'all') $h .= '<div class="flash err">' . __e('Hedef kitle: TÜM AKTİF ÜYELER (açık rıza şartı kaldırılmış). Engel listesi yine uygulanır; ancak rızası olmayan üyelere ticari e-posta göndermenin yasal sorumluluğu size aittir (ETK/KVKK).') . '</div>';
    $h .= '<div class="tiles">' . em_tile(__('Ana şalter'), $on ? e(__('AÇIK')) : e(__('KAPALI')), $on ? ($dry ? 'warn' : 'ok') : 'warn', $dry ? e(__('kuru çalıştırma')) : '')
        . em_tile(__('Bugün kuyruğa alınan'), num($b['day']) . ' / ' . num(em_int('daily_cap', 0, 100000)), $b['day_left'] <= 0 ? 'bad' : '', e(__('son saat: {n} / {m}', ['n' => $b['hour'], 'm' => em_int('hourly_cap', 0, 10000)])))
        . em_tile(__('Gönderilmeyi bekleyen'), num($b['pending']), $b['pending_left'] <= 0 ? 'warn' : '', e(__('üst sınır: {n}', ['n' => em_int('max_pending', 0, 100000)])))
        . em_tile(__('Zamanlayıcı'), $st['last_tick'] ?? 0 ? e(ago((int)$st['last_tick'])) : '—', '', e(em_window_ok() ? __('şu an izinli saat') : __('şu an izinli saat DIŞI')))
        . em_tile(__('Son çalışma'), $res ? num(array_sum((array)($res['enq'] ?? []))) : '—', '', $res ? e(__('{zaman} · {kip}', ['zaman' => fdatetime((int)$res['at']), 'kip' => !empty($res['dry']) ? __('kuru') : __('gerçek')])) : '') . '</div>';
    $h .= '<div class="row" style="margin-bottom:16px;gap:8px;flex-wrap:wrap"><a class="btn sm" href="/yonetim/eposta/kampanyalar/kuru/">' . __e('Kuru çalıştır (önizle)') . '</a>'
        . adm_btn('/yonetim/eposta/kampanyalar/salter/', $on ? __e('Ana şalteri KAPAT') : __e('Ana şalteri AÇ'), [], $on ? 'ghost sm' : 'warn sm', $on ? '' : __('Etkin kampanyalar kuyruğa yazılmaya başlayacak. Kuru çalıştırmayla kontrol ettiniz mi? Devam edilsin mi?'))
        . adm_btn('/yonetim/eposta/kampanyalar/simdi/', __e('Zamanlayıcıyı şimdi çalıştır'), [], 'ghost sm', __('Şimdi kuyruğa yazılacak (sınırlar geçerli). Devam edilsin mi?'))
        . adm_btn('/yonetim/eposta/kampanyalar/acil-durdur/', __e('ACİL DURDUR'), [], 'danger sm', __('Ana şalter kapatılacak ve kuyruktaki TÜM bekleyen kampanya e-postaları iptal edilecek. Emin misiniz?')) . '</div>';
    $h .= em_consent_card();
    // kampanya tablosu
    $since = $now - 30 * 86400; $ids = implode(',', array_values(EM_CID)); $q = []; foreach (all("SELECT campaign_id c, COUNT(*) q, SUM(sent_at>0) s FROM mail_queue WHERE campaign_id IN ($ids) AND created_at>? GROUP BY campaign_id", [$since]) as $r) $q[(int)$r['c']] = $r;
    $un = []; foreach (all("SELECT campaign_id c, COUNT(*) n FROM mail_events WHERE type='unsub' AND created_at>? AND campaign_id IN ($ids) GROUP BY campaign_id", [$since]) as $r) $un[(int)$r['c']] = (int)$r['n'];
    $h .= '<section class="card"><div class="card-h">' . __e('Kampanyalar') . '</div><div class="tscroll"><table class="t"><tr><th>' . __e('Kampanya') . '</th><th>' . __e('Durum') . '</th><th>' . __e('Ayar') . '</th><th>' . __e('30 gün: kuyruk / gönderilen / çıkış') . '</th><th></th></tr>';
    foreach (em_camps() as $k => [$cid, $cat, $label, $desc]) {
        $c = em_camp_cfg($k); $row = $q[$cid] ?? []; $par = match ($k) { 'consent' => __('günde en çok {n} istek · üye başına bir kez', ['n' => $c['daily']]), 'reengage' => __('{n} gün girmeyen · en çok {m} günde bir', ['n' => $c['inactive_days'], 'm' => $c['gap_days']]),'digest' => __('ayın {n}. gününden itibaren · {m} konu', ['n' => $c['day'], 'm' => $c['threads']]), 'welcome1', 'welcome2' => __('kayıttan {n} gün sonra', ['n' => $c['after_days']]), 'sunset' => em_cfg('sunset_notice') === '1' ? __('sunset bildirimi AÇIK') : __('sunset bildirimi kapalı'), default => '' };
        $h .= '<tr><td><b>' . e(__($label)) . '</b><div class="hint">' . e(__($desc)) . '</div></td><td>' . ((int)$c['on'] ? em_badge(__('etkin'), 'green') : em_badge(__('kapalı'), '')) . '</td><td class="hint">' . e((string)$par) . '</td><td class="nw">' . num((int)($row['q'] ?? 0)) . ' / ' . num((int)($row['s'] ?? 0)) . ' / ' . num($un[$cid] ?? 0) . '</td>'
            . '<td class="nw"><a class="btn ghost sm" href="/yonetim/eposta/kampanyalar/' . e($k) . '/">' . __e('Düzenle') . '</a> <a class="btn ghost sm" href="/yonetim/eposta/kampanyalar/' . e($k) . '/onizle/" target="_blank">' . __e('Önizle') . '</a></td></tr>';
    }
    $h .= '</table></div></section>';
    // genel ayarlar
    $dn = [1 => __('Pzt'), 2 => __('Sal'), 3 => __('Çar'), 4 => __('Per'), 5 => __('Cum'), 6 => __('Cmt'), 7 => __('Paz')]; $days = em_days();
    $f = fn(string $k, string $label, string $help = '', string $type = 'number', string $extra = '') => '<div><label>' . e($label) . '</label><input name="' . $k . '" type="' . $type . '" value="' . e(em_cfg($k)) . '" ' . $extra . ' style="max-width:150px">' . ($help !== '' ? '<div class="hint">' . e($help) . '</div>' : '') . '</div>';
    $h .= '<form method="post" action="/yonetim/eposta/kampanyalar/ayar/" class="form wide"><section class="card"><div class="card-h">' . __e('Genel ayarlar') . '</div><div class="card-b">' . csrf_field();
    $h .= '<label class="sw"><input type="hidden" name="dry_run" value="0"><input type="checkbox" name="dry_run" value="1"' . ($dry ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Kuru çalıştırma kipi (şalter açık olsa da GÖNDERME; yalnız hesapla)') . '</span></label>';
    $h .= '<label>' . __e('Kime gönderilsin?') . '</label><select name="audience"><option value="consent"' . (em_cfg('audience') !== 'all' ? ' selected' : '') . '>' . __e('Yalnız bülten rızası verenler (önerilen, yasal)') . '</option><option value="all"' . (em_cfg('audience') === 'all' ? ' selected' : '') . '>' . __e('Tüm aktif üyeler (rıza aranmaz — yasal sorumluluk sizde)') . '</option></select>'
        . '<div class="hint">' . __e('«Tüm aktif üyeler» seçilirse ETK/KVKK gereği rızası olmayan kişilere ticari ileti göndermiş olabilirsiniz. Engel listesi (bültenden çıkanlar, geçersiz adresler, şikâyet edenler) ve bültenini açıkça kapatmış üyeler HER İKİ KİPTE de dışarıda tutulur; çıkış bağlantısı her iletide bulunur.') . '</div>'
        . '<label class="chk" style="margin-top:6px"><input type="checkbox" name="onay_all" value="1"> ' . __e('«Tüm aktif üyeler» seçeneğinin yasal sorumluluğunu üstleniyorum') . '</label>';
    $h .= '<div class="grid3">' . $f('hour_from', __('İzinli saat: başlangıç'), '0-23', 'number', 'min="0" max="23"') . $f('hour_to', __('İzinli saat: bitiş'), '1-24', 'number', 'min="1" max="24"') . $f('tz', __('Saat dilimi'), __('örn. Europe/Istanbul'), 'text') . '</div>';
    $h .= '<label>' . __e('İzinli günler') . '</label><div class="row" style="gap:12px">'; foreach ($dn as $i => $l) $h .= '<label style="margin:0;font-weight:400"><input type="checkbox" name="days[]" value="' . $i . '" style="width:auto"' . (in_array($i, $days, true) ? ' checked' : '') . '> ' . e($l) . '</label>'; $h .= '</div>';
    $h .= '<div class="grid3">' . $f('daily_cap', __('Günlük en çok (kuyruğa alınan)'), '', 'number', 'min="0"') . $f('hourly_cap', __('Saatlik en çok (kuyruğa alınan)'), '', 'number', 'min="0"') . $f('month_cap', __('Aylık (30 gün) en çok'), '', 'number', 'min="0"') . '</div>';
    $h .= '<div class="grid3">' . $f('member_month_cap', __('Üye başına 30 günde en çok'), __('Hoş geldin/doğum günü dahil'), 'number', 'min="1"') . $f('member_gap_days', __('Aynı üyeye iki kampanya arası (gün)'), __('Doğum günü hariç'), 'number', 'min="0"') . $f('per_tick', __('Her çalışmada en çok üye'), '', 'number', 'min="1"') . '</div>';
    $h .= '<div class="grid3">' . $f('max_pending', __('Bekleyen kampanya iletisi üst sınırı'), __('Aşılırsa yenisi yazılmaz'), 'number', 'min="0"') . $f('sunset_days', __('Sunset: son girişten bu kadar gün sonra DUR'), __('Varsayılan 365 (1 yıl)'), 'number', 'min="30"') . $f('min_threads', __('Özet/«özledik» için en az yeni konu'), '', 'number', 'min="1"') . '</div>';
    $h .= '<label class="sw"><input type="hidden" name="sunset_notice" value="0"><input type="checkbox" name="sunset_notice" value="1"' . (em_cfg('sunset_notice') === '1' ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Sunset\'e girenlere tek bir «devam etmek ister misiniz» iletisi gönder (kampanyanın kendisi de açık olmalı)') . '</span></label>';
    $h .= '</div></section><div class="savebar"><button class="btn">' . __e('Kaydet') . '</button></div></form>';
    $dl = (array)($st['dry_last'] ?? []); if ($dl) { $h .= '<section class="card"><div class="card-h">' . __e('Son kuru çalıştırma') . ' <span class="hint">' . e(fdatetime((int)$dl['at'])) . '</span></div><div class="card-b"><p class="hint">' . e(implode(' · ', array_map(fn($k, $n) => (em_camps()[$k] ? __(em_camps()[$k][2]) : $k) . ': ' . $n, array_keys((array)$dl['enq']), (array)$dl['enq']))) . '</p></div></section>'; }
    admin_page(N_('E-posta kampanyaları'), $h);
}
function em_a_save(): void
{
    csrf_check(); $me = require_admin(); $cur = em_cfg('audience'); $err = [];
    $aud = post('audience') === 'all' ? 'all' : 'consent';
    if ($aud === 'all' && $cur !== 'all' && post('onay_all') !== '1') { $aud = 'consent'; $err[] = __('«Tüm aktif üyeler» için yasal sorumluluk kutusunu işaretlemelisiniz; hedef kitle DEĞİŞMEDİ.'); }
    $tz = post('tz'); if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) { $err[] = __('Geçersiz saat dilimi; değişmedi.'); $tz = em_cfg('tz'); }
    $days = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['days'] ?? [])), fn($x) => $x >= 1 && $x <= 7))); if (!$days) { $days = [1, 2, 3, 4, 5, 6, 7]; $err[] = __('En az bir gün seçilmeli; tüm günler izinli yapıldı.'); }
    $hf = em_pint('hour_from', 0, 23, 9); $ht = em_pint('hour_to', 1, 24, 20); if ($ht <= $hf) { $ht = min(24, $hf + 1); $err[] = __('Bitiş saati başlangıçtan sonra olmalı; düzeltildi.'); }
    em_save_cfg(['dry_run' => post('dry_run') === '1' ? '1' : '0', 'audience' => $aud, 'tz' => $tz, 'hour_from' => (string)$hf, 'hour_to' => (string)$ht, 'days' => implode(',', $days), 'daily_cap' => (string)em_pint('daily_cap', 0, 100000, 600),
        'hourly_cap' => (string)em_pint('hourly_cap', 0, 10000, 60), 'month_cap' => (string)em_pint('month_cap', 0, 1000000, 12000), 'member_month_cap' => (string)em_pint('member_month_cap', 1, 60, 4), 'member_gap_days' => (string)em_pint('member_gap_days', 0, 60, 2),
        'per_tick' => (string)em_pint('per_tick', 1, 500, 40), 'max_pending' => (string)em_pint('max_pending', 0, 100000, 400), 'sunset_days' => (string)em_pint('sunset_days', 30, 3650, 365), 'min_threads' => (string)em_pint('min_threads', 1, 20, 1), 'sunset_notice' => post('sunset_notice') === '1' ? '1' : '0']);
    mod_log('em_ayar', 'plugin', 0, 'audience=' . $aud . ' dry=' . post('dry_run')); foreach ($err as $m) flash($m, 'err'); flash(__('Ayarlar kaydedildi.')); redirect('/yonetim/eposta/kampanyalar/');
}
/** E-posta izni durumu: kaç üye izinli, kaç üyeye sorulabilir, istek yanıtları ve güvenlik freni. */
function em_consent_card(): string
{
    $c = em_camp_cfg('consent'); $g = em_consent_guard(); $cid = EM_CID['consent']; $daily = max(1, (int)$c['daily']); $mem = "u.state='valid' AND u.is_banned=0 AND u.email<>''";
    $tot = (int)val("SELECT COUNT(*) FROM users u WHERE $mem"); $yes = (int)val("SELECT COUNT(*) FROM users u JOIN user_prefs p ON p.user_id=u.id AND p.k='mail_news' AND p.v='1' WHERE $mem");
    $elig = (int)val('SELECT COUNT(*) FROM users u WHERE ' . em_consent_sql() . " AND u.last_seen>? AND u.joined_at<=? AND NOT EXISTS (SELECT 1 FROM em_sends e WHERE e.user_id=u.id AND e.camp='consent')", [em_sunset_edge(), time() - max(0, (int)$c['after_days']) * 86400]);
    $q = one('SELECT COALESCE(SUM(sent_at>0),0) s, COALESCE(SUM(sent_at=0 AND tries<5),0) p FROM mail_queue WHERE campaign_id=?', [$cid]) ?: ['s' => 0, 'p' => 0];
    $ey = (int)val("SELECT COUNT(DISTINCT user_id) FROM mail_events WHERE campaign_id=? AND type='consent' AND scope='evet'", [$cid]);
    $en = (int)val("SELECT COUNT(DISTINCT user_id) FROM mail_events WHERE campaign_id=? AND ((type='consent' AND scope='hayir') OR type='unsub')", [$cid]);
    $h = '<section class="card"><div class="card-h"><span>' . __e('E-posta izni') . '</span><a href="/yonetim/eposta/kampanyalar/consent/">' . __e('İzin isteği ayarları') . '</a></div><div class="card-b">';
    if ($g['paused']) $h .= '<div class="flash err">' . e(__('İzin isteği güvenlik freniyle DURDU ({zaman}): {n} gönderimde {h} kalıcı hata, {c} şikâyet. E-posta → Geri dönenler sayfasını inceleyin.', ['zaman' => fdatetime((int)$g['paused']['at']), 'n' => (int)$g['paused']['sent'], 'h' => (int)$g['paused']['hard'], 'c' => (int)$g['paused']['complaint']])) . '</div>' . adm_btn('/yonetim/eposta/kampanyalar/izin-devam/', __e('İzin isteğini sürdür'), [], 'warn sm', __('Sayım bu andan başlayacak ve gönderim sürecek. Devam edilsin mi?'));
    $h .= '<div class="tiles">' . em_tile(__('İzin veren üye'), num($yes) . ' / ' . num($tot), 'ok', '') . em_tile(__('Sorulabilecek üye'), num($elig), '', $elig ? e(__('günde {n} istekle yaklaşık {g} gün', ['n' => $daily, 'g' => (int)ceil($elig / $daily)])) : '')
        . em_tile(__('İstek: gönderilen / bekleyen'), num((int)$q['s']) . ' / ' . num((int)$q['p']), '', '') . em_tile(__('Yanıt: evet / hayır'), num($ey) . ' / ' . num($en), '', e(__('son 14 gün: kalıcı hata {h}, şikâyet {c}', ['h' => $g['hard'], 'c' => $g['complaint']]))) . '</div>';
    return $h . '<p class="hint">' . ((int)$c['on'] ? __e('İzin isteği etkin: ana şalter açıkken izinli saatlerde kuyruğa yazılır.') : __e('İzin isteği kapalı. Açmadan önce «Kuru çalıştır» ile kimlere gideceğine bakın ve kendinize bir test e-postası gönderin.')) . '</p></div></section>';
}
function em_a_consent_resume(): void
{
    csrf_check(); require_admin(); em_state_set(['consent_paused' => null, 'consent_resume_at' => time()]); mod_log('em_izin_devam', 'plugin', 0, ''); flash(__('İzin isteği yeniden başlatıldı.')); redirect('/yonetim/eposta/kampanyalar/');
}
function em_a_master(): void
{
    csrf_check(); require_admin(); $on = em_cfg('master') !== '1'; plugin_set(EM_SLUG, 'master', $on ? '1' : '0'); mod_log('em_salter', 'plugin', 0, $on ? 'acik' : 'kapali');
    flash($on ? __('Ana şalter AÇILDI: etkin kampanyalar zamanlayıcıyla kuyruğa yazılacak.') : __('Ana şalter kapatıldı: yeni kampanya e-postası yazılmaz; kuyruktakiler gönderilirken iptal edilir.')); redirect('/yonetim/eposta/kampanyalar/');
}
function em_a_stop(): void
{
    csrf_check(); require_admin(); plugin_set(EM_SLUG, 'master', '0'); $ids = implode(',', array_values(EM_CID));
    $n = q("UPDATE mail_queue SET tries=?, error=? WHERE campaign_id IN ($ids) AND sent_at=0 AND tries<5", [MAIL_CANCELLED, mb_substr('iptal: durdur · ' . mail_cancel_text('durdur'), 0, 250)])->rowCount();
    mod_log('em_acil_durdur', 'plugin', 0, (string)$n); flash(__('ACİL DURDURULDU: ana şalter kapandı, bekleyen {n} kampanya e-postası iptal edildi.', ['n' => $n])); redirect('/yonetim/eposta/kampanyalar/');
}
function em_a_run(): void
{
    csrf_check(); require_admin();
    if (em_cfg('master') !== '1') { flash(__('Önce ana şalteri açın.'), 'err'); redirect('/yonetim/eposta/kampanyalar/'); }
    $r = em_tick(['force' => true]); mod_log('em_simdi', 'plugin', 0, json_encode($r['enq'])); flash($r['ran'] ? __('Zamanlayıcı çalıştı: {n} e-posta kuyruğa alındı{kip}.', ['n' => array_sum($r['enq']), 'kip' => $r['dry'] ? ' (' . __('kuru çalıştırma') . ')' : '']) : __('Zamanlayıcı çalışmadı: {neden}', ['neden' => (string)$r['why']]));
    redirect('/yonetim/eposta/kampanyalar/');
}
function em_a_dry(): void
{
    require_admin(); $r = em_tick(['force' => true, 'dry' => true, 'per' => 200]);
    $h = '<h1 class="page">' . __e('Kuru çalıştırma') . '</h1><p class="lead">' . __e('Şu anda zamanlayıcı çalışsaydı kime hangi e-posta gidecekti? HİÇBİR ŞEY GÖNDERİLMEDİ ya da kuyruğa yazılmadı. Sınırlar (günlük/saatlik/üye başı) gerçek çalışmada ayrıca uygulanır.') . '</p>' . em_tabs('kamp');
    $h .= '<div class="row" style="margin-bottom:12px"><a class="btn ghost sm" href="/yonetim/eposta/kampanyalar/">' . __e('← Kampanyalar') . '</a></div>';
    $h .= '<section class="card"><div class="card-h">' . __e('Kampanya başına alıcı sayısı') . '</div><div class="card-b"><table class="t">'; $tot = 0;
    foreach (em_camps() as $k => [, , $label]) { $n = (int)($r['enq'][$k] ?? 0); $tot += $n; $h .= '<tr><td>' . e(__($label)) . '</td><td style="text-align:right"><b>' . num($n) . '</b></td></tr>'; }
    $h .= '<tr><td><b>' . __e('Toplam') . '</b></td><td style="text-align:right"><b>' . num($tot) . '</b></td></tr></table><p class="hint">' . __e('Kapalı kampanyalar sayılmaz. En çok 200 üye hesaplanır.') . '</p></div></section>';
    $h .= '<section class="card"><div class="card-h">' . __e('Örnekler (ilk 25)') . '</div><div class="tscroll"><table class="t"><tr><th>' . __e('Kampanya') . '</th><th>' . __e('Üye') . '</th><th>' . __e('Konu satırı') . '</th></tr>';
    foreach ($r['sample'] as [$k, $uid, $name, $subj]) $h .= '<tr><td>' . e(__(em_camps()[$k][2])) . '</td><td><a href="/yonetim/uye/' . (int)$uid . '/">' . e($name) . '</a></td><td>' . e($subj) . '</td></tr>';
    if (!$r['sample']) $h .= '<tr><td colspan="3"><div class="empty">' . __e('Şu anda gönderilecek e-posta yok.') . '</div></td></tr>';
    admin_page(N_('Kuru çalıştırma'), $h . '</table></div></section>');
}

// ================================================================ kampanya düzenleyici
function em_placeholders(): array
{
    return ['{ad}' => __('Üyenin adı'), '{site}' => __('Forum adı'), '{forum_adresi}' => __('Forum ana sayfa adresi'), '{tercihler_adresi}' => __('E-posta tercihleri adresi'), '{cikis_baglantisi}' => __('İmzalı çıkış bağlantısı (altbilgide zaten var)'),
        '{gun_sayisi}' => __('Son girişten bu yana gün'), '{konu_sayisi}' => __('Yeni konu sayısı'), '{ilk_konu}' => __('Seçilen ilk konunun başlığı (konu satırı için)'), '{son_konular}' => __('Son 6 konu: resimli renkli kartlar'), '{yeni_konular}' => __('Seçilen konular (başlık, özet, bağlantı)'), '{en_begenilenler}' => __('Ayın en beğenilen konuları (özet)'),
        '{konularina_gelen}' => __('Konularınıza gelen yanıt/tepki özeti'), '{yeni_odul}' => __('Yeni kazanılan ödül'), '{ay}' => __('Ay adı'), '{yil}' => __('Yıl'), '{yil_sayisi}' => __('Üyelik yılı'), '{mesaj_sayisi}' => __('Üyenin mesaj sayısı'),
        '{katki_cumlesi}' => __('«N mesajla katkıda bulundunuz» cümlesi'), '{dugme}' => __('TEK ana çağrı düğmesi'), '{evet_baglantisi}' => __('Yalnız izin isteğinde: onay sayfasının adresi')];
}
function em_a_camp(string $k): void
{
    require_admin(); [$cid, , $label, $desc] = em_camp_or_404($k); $c = em_camp_cfg($k); $lang = em_lang_choice(); $t = em_tpl($k, $lang); $en = lang_enabled(); $tabs = [];
    foreach ($en as $code => $m) $tabs[] = [$code, $m['native'], '/yonetim/eposta/kampanyalar/' . $k . '/?dil=' . $code];
    $h = '<h1 class="page">' . e(__($label)) . '</h1><p class="lead">' . e(__($desc)) . '</p>' . em_tabs('kamp') . '<div class="row" style="margin-bottom:12px"><a class="btn ghost sm" href="/yonetim/eposta/kampanyalar/">' . __e('← Kampanyalar') . '</a></div>';
    $h .= '<form method="post" action="/yonetim/eposta/kampanyalar/' . e($k) . '/" class="form wide">' . csrf_field() . '<input type="hidden" name="dil" value="' . e($lang) . '"><section class="card"><div class="card-h">' . __e('Kampanya ayarları') . '</div><div class="card-b">';
    $h .= '<label class="sw"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1"' . ((int)$c['on'] ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Bu kampanya etkin') . '</span></label>';
    $num = fn(string $n, string $l, string $help = '') => '<div><label>' . e($l) . '</label><input name="' . $n . '" type="number" value="' . (int)$c[$n] . '" style="max-width:140px">' . ($help !== '' ? '<div class="hint">' . e($help) . '</div>' : '') . '</div>';
    $h .= '<div class="grid3">' . match ($k) {
        'reengage' => $num('inactive_days', __('Kaç gün girmeyen'), __('Varsayılan 60')) . $num('gap_days', __('Aynı üyeye en az kaç gün arayla'), __('Ayda bir = 30')) . $num('threads', __('Listelenecek konu sayısı')),
        'digest' => $num('day', __('Ayın kaçıncı gününden itibaren'), '1-28') . $num('threads', __('Listelenecek konu sayısı')),
        'welcome1', 'welcome2' => $num('after_days', __('Kayıttan kaç gün sonra')) . $num('threads', __('Listelenecek konu sayısı')),
        'consent' => $num('daily', __('Günde en çok istek'), __('Gönderen itibarını korumak için düşük başlayın (varsayılan 100)')) . $num('after_days', __('En az kaç günlük üyelere'), __('Varsayılan 14')) . $num('bounce_stop', __('Geri dönme freni (%)'), __('Kalıcı hata bu orana ulaşırsa kampanya durur (varsayılan 8)')),
        default => '',
    } . '<div><label>' . __e('Düğme yazısı (boşsa varsayılan)') . '</label><input name="cta" value="' . e((string)$c['cta']) . '" maxlength="60" style="max-width:240px"></div></div>'
        . ($k === 'consent' ? '<label class="sw"><input type="hidden" name="mx" value="0"><input type="checkbox" name="mx" value="1"' . ((int)$c['mx'] ? ' checked' : '') . '><span class="tg"></span><span>' . __e('Alan adı bulunmayan (DNS kaydı olmayan) adreslere gönderme') . '</span></label><p class="hint">' . __e('Her üyeye yalnız bir kez sorulur. Şüpheli (sahte görünümlü) hesaplar, engel listesindeki adresler ve bülten konusunda daha önce karar vermiş üyeler atlanır. İletiler izinli saatlere yayılır ve saatlik gönderim sınırına dahildir.') . '</p>' : '') . '</div></section>';
    $h .= adm_tabs($tabs, $lang);
    $h .= '<section class="card"><div class="card-h"><span>' . __e('E-posta şablonu') . ' — ' . e($en[$lang]['native']) . ' ' . ($t['custom'] ? em_badge(__('özelleştirilmiş'), 'orange') : em_badge(__('varsayılan'), 'green')) . '</span></div><div class="card-b">'
        . '<label>' . __e('E-posta konusu') . '</label><input name="subject" value="' . e($t['subject']) . '" maxlength="190">'
        . '<label>' . __e('Düz metin') . '</label><textarea name="text" rows="12" style="font-family:monospace;font-size:13px">' . e($t['text']) . '</textarea>'
        . '<label>' . __e('HTML içerik (boş bırakılırsa düz metinden üretilir)') . '</label><textarea name="html" rows="8" style="font-family:monospace;font-size:13px" placeholder="' . __e('Boş = düz metinden otomatik') . '">' . ($t['custom'] && em_tpl_custom($k, $lang) && trim((string)(em_tpl_custom($k, $lang)['html'] ?? '')) !== '' ? e((string)em_tpl_custom($k, $lang)['html']) : '') . '</textarea>'
        . '<div class="hint">' . __e('Üst başlık (logo/forum adı) ve alt bilgi (neden aldığınız, firma adı/adresi, tercihler, çıkış bağlantısı) otomatik eklenir ve kaldırılamaz. Tek ana çağrı düğmesi için {dugme} kullanın.') . '</div></div></section>';
    $lint = em_lint($t['subject'], $t['text'], $t['html']); if ($lint) $h .= '<div class="flash warn"><b>' . __e('İçerik denetimi (spama düşme riski):') . '</b><ul style="margin:6px 0 0 18px">' . implode('', array_map(fn($w) => '<li>' . e($w) . '</li>', $lint)) . '</ul></div>';
    $h .= '<div class="savebar"><button class="btn">' . __e('Kaydet') . '</button><a class="btn ghost" href="/yonetim/eposta/kampanyalar/' . e($k) . '/onizle/?dil=' . e($lang) . '" target="_blank">' . __e('Önizle (yeni sekme)') . '</a></div></form>';
    $h .= '<div class="row" style="gap:8px;margin:10px 0">' . adm_btn('/yonetim/eposta/kampanyalar/' . $k . '/test/', __e('Bana test e-postası gönder'), ['dil' => $lang], 'ghost sm') . adm_btn('/yonetim/eposta/kampanyalar/' . $k . '/varsayilan/', __e('Bu dil için varsayılana dön'), ['dil' => $lang], 'ghost sm', __('Bu dildeki özelleştirmeniz silinecek. Devam edilsin mi?')) . '</div>';
    $h .= '<section class="card"><div class="card-h">' . __e('Yer tutucular') . '</div><div class="card-b"><table class="t">'; foreach (em_placeholders() as $p => $d) $h .= '<tr><td><code>' . e($p) . '</code></td><td>' . e($d) . '</td></tr>'; $h .= '</table></div></section>';
    admin_page($label, $h);                                  // $label em_camps()'te N_() ile işaretli; admin_page başlığı bir kez çevirir
}
function em_a_camp_save(string $k): void
{
    csrf_check(); require_admin(); em_camp_or_404($k); $c = em_camp_cfg($k); $new = ['on' => post('on') === '1' ? 1 : 0, 'cta' => mb_substr(post('cta'), 0, 60)];
    foreach (['inactive_days' => [7, 3000], 'gap_days' => [1, 365], 'threads' => [1, 10], 'day' => [1, 28], 'after_days' => [1, 60], 'daily' => [1, 5000], 'bounce_stop' => [1, 50]] as $n => [$lo, $hi]) if (array_key_exists($n, $c)) $new[$n] = em_pint($n, $lo, $hi, (int)$c[$n]);
    if (array_key_exists('mx', $c)) $new['mx'] = post('mx') === '1' ? 1 : 0;
    $all = json_decode((string)plugin_setting(EM_SLUG, 'camps', '{}'), true); $all = is_array($all) ? $all : []; $all[$k] = $new; plugin_set(EM_SLUG, 'camps', json_encode($all));
    $lang = post('dil'); $en = lang_enabled(); $lang = isset($en[$lang]) ? $lang : lang_of_user((int)me()['id']);
    $subj = mb_substr(trim(post('subject')), 0, 190); $text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 20000); $html = mb_substr(trim((string)($_POST['html'] ?? '')), 0, 60000);
    [$ds, $dt] = __in($lang, fn() => em_default_tpl($k)); $tpl = json_decode((string)plugin_setting(EM_SLUG, 'tpl', '{}'), true); $tpl = is_array($tpl) ? $tpl : [];
    if (($subj === '' || $subj === $ds) && ($text === '' || str_replace("\r\n", "\n", $text) === str_replace("\r\n", "\n", $dt)) && $html === '') unset($tpl[$k][$lang]);
    else $tpl[$k][$lang] = ['subject' => $subj, 'text' => str_replace("\r\n", "\n", $text), 'html' => $html];
    plugin_set(EM_SLUG, 'tpl', json_encode($tpl, JSON_UNESCAPED_UNICODE)); page_cache_bump(); mod_log('em_kampanya', 'plugin', 0, $k . ' ' . $lang);
    $lint = em_lint($subj !== '' ? $subj : $ds, $text !== '' ? $text : $dt, $html); foreach ($lint as $w) flash($w, 'err'); flash(__('Kampanya kaydedildi.')); redirect('/yonetim/eposta/kampanyalar/' . $k . '/?dil=' . $lang);
}
function em_a_reset(string $k): void
{
    csrf_check(); require_admin(); em_camp_or_404($k); $lang = post('dil'); $tpl = json_decode((string)plugin_setting(EM_SLUG, 'tpl', '{}'), true); $tpl = is_array($tpl) ? $tpl : [];
    if (isset(lang_enabled()[$lang])) { unset($tpl[$k][$lang]); plugin_set(EM_SLUG, 'tpl', json_encode($tpl, JSON_UNESCAPED_UNICODE)); mod_log('em_sablon_sifirla', 'plugin', 0, $k . ' ' . $lang); flash(__('Varsayılan şablona dönüldü.')); }
    redirect('/yonetim/eposta/kampanyalar/' . $k . '/?dil=' . $lang);
}
function em_a_preview(string $k): void
{
    require_admin(); em_camp_or_404($k); $me = me(); $uid = (int)get('uye'); $u = $uid ? (one('SELECT * FROM users WHERE id=?', [$uid]) ?: $me) : $me; $lang = em_lang_choice();
    $r = em_render($k, $u, null, $lang); header('Cache-Control: no-store');
    if ($r === null) { admin_page(N_('Önizleme'), '<h1 class="page">' . __e('Önizleme') . '</h1><div class="flash warn">' . __e('Bu üye için yeterli içerik yok (örn. yeni konu bulunamadı); başka bir üye ya da daha sonra deneyin.') . '</div>'); return; }
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src * data:; style-src 'unsafe-inline'");                // şablon HTML'i yönetici oturumunda betik çalıştıramasın
    $cat = em_camps()[$k][1]; $row = ['category' => $cat, 'campaign_id' => EM_CID[$k], 'id' => 0]; $unsub = mail_unsub_url((int)$u['id'], 'news', EM_CID[$k]);
    $doc = __in($lang, function () use ($r, $row, $u, $unsub) { $ft = mail_footer($row, $u, $unsub); return mail_html_shell($r[2], ['title' => $r[0], 'footer' => $ft['html'], 'pre' => '']); });
    $bar = '<div style="position:sticky;top:0;z-index:9;background:#fff8e1;border-bottom:1px solid #f0d58a;padding:8px 14px;font:13px Arial,sans-serif;color:#5b4a14"><b>' . e(__('ÖNİZLEME')) . '</b> · ' . e(__('E-posta konusu:')) . ' ' . e($r[0]) . ' · ' . e(__('Üye: {ad}', ['ad' => (string)$u['username']])) . '</div>';
    echo preg_replace_callback('~(<body[^>]*>)~', fn($m) => $m[1] . $bar, $doc, 1); exit;
}
function em_a_test(string $k): void
{
    csrf_check(); $me = require_admin(); em_camp_or_404($k); $lang = post('dil'); $lang = isset(lang_enabled()[$lang]) ? $lang : lang_of_user((int)$me['id']); $r = em_render($k, $me, null, $lang);
    if ($r === null) flash(__('Test için yeterli içerik yok (örn. yeni konu bulunamadı).'), 'err');
    else { queue_mail((string)$me['email'], (string)$me['username'], '[TEST] ' . $r[0], $r[1], ['category' => 'test', 'user_id' => (int)$me['id'], 'html' => $r[2]]); [$ok, $bad] = process_mail_queue(5);
        mod_log('em_test', 'plugin', 0, $k); flash(setting('mail_enabled') !== '1' ? __('E-posta gönderimi KAPALI olduğu için test iletisi yalnız günlüğe yazıldı (Ayarlar → E-posta).') : ($bad ? __('Test iletisi gönderilemedi; kuyruğa bakın.') : __('Test e-postası {adres} adresine gönderildi.', ['adres' => (string)$me['email']])), $bad ? 'err' : 'ok'); }
    redirect('/yonetim/eposta/kampanyalar/' . $k . '/?dil=' . $lang);
}
