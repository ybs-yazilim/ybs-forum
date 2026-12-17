<?php
declare(strict_types=1);
/**
 * E-POSTA ENGEL LİSTESİ (suppression list) — «bültenden çıkanlar TEKRAR GİRMEMELİ» kuralının TEK kaynağı. Tablo: mail_suppressions (adres → neden).
 *
 * DEĞİŞMEZ KURALLAR (her kod bunlara uyar; sınamalar bunları denetler):
 *   1) mail_suppress_add() yalnızca EKLER ve bir adresin nedenini yalnızca DAHA GÜÇLÜYE yükseltir; hiçbir içe aktarma / eşitleme / kampanya / API çağrısı satırı silemez
 *      ya da zayıflatamaz. Sıra (güçlüden zayıfa): complaint > bounce_hard > unsubscribed > admin > bounce_soft.
 *   2) Kaldırma YALNIZ mail_suppress_remove() ile ve YALNIZ iki yoldan: (a) adresin sahibi hesabında bülteni açıp e-postadaki bağlantıyla ÇİFT ONAYLAR (abonelik yenileme),
 *      (b) yönetici panelinde açık onayla (günlüğe yazılır). Dış sistemden (YBS API) kaldırma uç noktası YOKTUR.
 *   3) Pazarlama/bülten türü posta (yeniden kazanım, doğum günü, özet, hoş geldin dizisi, kampanya, dış sisteme aktarılan «reklam» listesi) yalnız mail_marketing_ok() true ise gider.
 *      Bu işlev AÇIK RIZAYI (user_prefs.mail_news='1'), hesabın geçerliliğini ve engel listesinde OLMAMAYI ister. İşlemsel postalar (doğrulama, parola sıfırlama, özel mesaj,
 *      yanıt bildirimi, uyarı) bülten rızasına bağlı DEĞİLDİR; yalnız bounce_hard/complaint ile engellenmiş adrese gönderilmez (doğrulama postası hariç: adres düzeltilsin diye).
 *   4) Adres bir üyeye aitse engel eklenince üyenin mail_news tercihi '0' yapılır (rıza geri çekilmiş sayılır) — tersi (rıza açma) yalnız üyenin kendi eylemidir.
 */
function mail_norm(string $email): string { return mb_strtolower(trim($email), 'UTF-8'); }
function mail_valid_syntax(string $email): bool
{
    $e = trim($email);
    return $e !== '' && strlen($e) <= 190 && (bool)filter_var($e, FILTER_VALIDATE_EMAIL) && str_contains(substr($e, (int)strrpos($e, '@')), '.');
}
/** Engel nedenleri (etiket çeviriye açık). */
function mail_suppress_reasons(): array
{
    return ['unsubscribed' => __('Bültenden çıktı'), 'bounce_hard' => __('Adres geçersiz (kalıcı hata)'), 'bounce_soft' => __('Geçici teslim hataları'), 'complaint' => __('Şikâyet (spam)'), 'admin' => __('Yönetici engeli')];
}
function mail_suppress_rank(string $r): int { return ['complaint' => 5, 'bounce_hard' => 4, 'unsubscribed' => 3, 'admin' => 2, 'bounce_soft' => 1][$r] ?? 0; }
/** Engel kaydı (yoksa null). */
function mail_suppressed(string $email): ?array
{
    $n = mail_norm($email); if ($n === '') return null;
    return one('SELECT * FROM mail_suppressions WHERE email=?', [$n]);
}
/**
 * Adresi engel listesine ekler (idempotent; nedeni yalnız güçlendirir). Adres bir üyeye aitse üyenin bülten rızası kapatılır.
 * @return bool true = yeni satır eklendi / neden güçlendi
 */
function mail_suppress_add(string $email, string $reason, string $source = '', int $uid = 0, string $note = ''): bool
{
    $n = mail_norm($email); if ($n === '' || strlen($n) > 190 || !isset(mail_suppress_reasons()[$reason])) return false;
    $now = time(); $row = one('SELECT reason FROM mail_suppressions WHERE email=?', [$n]);
    if (!$uid) $uid = (int)val('SELECT id FROM users WHERE email=? LIMIT 1', [$n]);
    $changed = false;
    if (!$row) { q('INSERT IGNORE INTO mail_suppressions (email,reason,source,user_id,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?)', [$n, $reason, mb_substr($source, 0, 40), $uid, mb_substr($note, 0, 255), $now, $now]); $changed = true; }
    elseif (mail_suppress_rank($reason) > mail_suppress_rank((string)$row['reason'])) { q('UPDATE mail_suppressions SET reason=?, source=?, user_id=IF(?>0,?,user_id), note=?, updated_at=? WHERE email=?', [$reason, mb_substr($source, 0, 40), $uid, $uid, mb_substr($note, 0, 255), $now, $n]); $changed = true; }
    else q('UPDATE mail_suppressions SET updated_at=? WHERE email=?', [$now, $n]);                  // aynı/daha zayıf neden: satır korunur (updated_at eşitleme akışları için ilerler)
    if ($uid && $reason !== 'bounce_soft' && function_exists('user_pref_set')) user_pref_set($uid, 'mail_news', '0');
    return $changed;
}
/** Engeli kaldırır — YALNIZ kural 2'deki iki yoldan çağrılır (sahibi çift onayla / yönetici onaylı). İçe aktarma ve eşitleme ASLA çağırmaz. */
function mail_suppress_remove(string $email, string $by): bool
{
    $n = mail_norm($email); if ($n === '') return false;
    $ok = q('DELETE FROM mail_suppressions WHERE email=?', [$n])->rowCount() > 0;
    if ($ok && function_exists('mod_log') && PHP_SAPI !== 'cli') mod_log('mail_unsuppress', 'email', 0, mb_substr($by . ' · ' . $n, 0, 480));
    return $ok;
}
/** Bu üyeye PAZARLAMA/bülten türü e-posta gönderilebilir mi? (kural 3) */
function mail_marketing_ok(array $u): bool
{
    if (($u['state'] ?? '') !== 'valid' || !empty($u['is_banned']) || !mail_valid_syntax((string)($u['email'] ?? ''))) return false;
    if (user_pref((int)$u['id'], 'mail_news', '0') !== '1') return false;                  // açık rıza yoksa gönderilmez
    return mail_suppressed((string)$u['email']) === null;
}
/** İşlemsel posta (doğrulama, parola sıfırlama, özel mesaj, yanıt bildirimi) bu adrese gönderilebilir mi? Yalnız kalıcı hata/şikâyet engeller; $verification=true iken engel yok sayılır. */
function mail_transactional_ok(string $email, bool $verification = false): bool
{
    if (!mail_valid_syntax($email)) return false;
    if ($verification) return true;
    $s = mail_suppressed($email);
    return $s === null || !in_array($s['reason'], ['bounce_hard', 'complaint'], true) || (string)$s['source'] === 'ybs_api';       // dışarıdan (API) bildirilen geçersiz adres işlemsel postayı (parola sıfırlama) KESMEZ: çalınan anahtar hesap kurtarmayı susturamasın
}
