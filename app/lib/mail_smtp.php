<?php
declare(strict_types=1);
/**
 * E-POSTA TAŞIMA KATMANI (bağımlılıksız; app/lib/mail.php yükler):
 *   · başlık/MIME üretimi: tek satır güvenliği (CR/LF enjeksiyonu yok), RFC 2047 (UTF-8, base64, ≤75 karakterlik kelimeler), multipart/alternative (text/plain + text/html, quoted-printable)
 *   · DKIM imzası (RSA-SHA256, relaxed/relaxed; openssl) + yerel doğrulayıcı (anahtar çiftinin tutarlılığını sınamak için)
 *   · SMTP oturumu (MailSmtp): TLS DOĞRULAMALI (STARTTLS yalnız TLS 1.2/1.3), AUTH PLAIN/LOGIN, bağlantı bir parti boyunca YENİDEN KULLANILIR,
 *     yanıt kodu + gelişmiş durum kodu (5.1.1 …) ayrıştırılır. Parola/AUTH verisi hiçbir yere yazılmaz.
 */

// ================================================================ başlık yardımcıları
/** Denetim karakterleri (CR/LF dahil) atılır: başlık enjeksiyonuna karşı her başlık değeri bundan geçer. */
function mail_hdr_clean(string $s): string { return trim((string)preg_replace('~[\x00-\x1f\x7f]+~', ' ', $s)); }
/** Boşluklardan katlar (RFC 5322 tavsiye ≤76 karakter). */
function mail_hdr_fold(string $s, int $prefixLen = 0, int $max = 76): string
{
    $out = ''; $len = $prefixLen;
    foreach (explode(' ', $s) as $i => $w) {
        if ($i > 0) { if ($len + 1 + strlen($w) > $max) { $out .= "\r\n "; $len = 1; } else { $out .= ' '; $len++; } }
        $out .= $w; $len += strlen($w);
    }
    return $out;
}
/** Yapısız başlık değeri (Subject vb.): tek satır; ASCII dışı → RFC 2047 UTF-8/B ("\r\n " ile katlı); uzun ASCII boşluklardan katlanır. */
function mail_hdr_value(string $s, int $prefixLen = 9): string
{
    $s = mail_hdr_clean($s); if ($s === '') return '';
    if (preg_match('~[^\x20-\x7e]~', $s)) return (string)mb_encode_mimeheader($s, 'UTF-8', 'B', "\r\n", $prefixLen);
    return mail_hdr_fold($s, $prefixLen);
}
/** «Ad» <adres> başlığı (ad ASCII dışıysa RFC 2047, özel karakter varsa tırnaklı). Adreste denetim karakteri/boşluk/<>",; atılır. */
function mail_addr(string $name, string $addr): string
{
    $addr = (string)preg_replace('~[\x00-\x20<>",;\\\\\x7f]+~', '', $addr); $name = mail_hdr_clean($name);
    if ($name === '') return '<' . $addr . '>';
    if (preg_match('~[^\x20-\x7e]~', $name)) return mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n", 6) . ' <' . $addr . '>';
    if (preg_match("~^[A-Za-z0-9 !#$%&'*+/=?^_`{|}\\~-]+$~", $name)) return $name . ' <' . $addr . '>';
    return '"' . addcslashes($name, '"\\') . '" <' . $addr . '>';
}
/** Metin → quoted-printable (CRLF satır sonları; sondaki boşluklar kodlanır). */
function mail_qp(string $s): string
{
    $s = rtrim(str_replace(["\r\n", "\r"], "\n", $s), "\n") . "\n";
    return rtrim(quoted_printable_encode(str_replace("\n", "\r\n", $s)), "\r\n");
}

/**
 * İletiyi kurar (RFC 5322, CRLF). $m: from, from_name, to, to_name, reply_to, subject, text, html, message_id, date(unix), extra[başlık=>değer] (tek satır, temizlenir), dkim[domain,selector,key]|null.
 * Dönen dizge SMTP DATA'ya hazırdır (noktalı satır kaçışı SMTP katmanında yapılır).
 */
function mail_compose(array $m): string
{
    $mid = (string)preg_replace('~[^\x21-\x7e]+~', '', (string)($m['message_id'] ?? ''));
    $b = '=_ybs_' . bin2hex(random_bytes(10));
    $h = ['Date: ' . date('r', (int)($m['date'] ?? time())),
          'From: ' . mail_addr((string)($m['from_name'] ?? ''), (string)$m['from']),
          'To: ' . mail_addr((string)($m['to_name'] ?? ''), (string)$m['to'])];
    if (($m['reply_to'] ?? '') !== '') $h[] = 'Reply-To: ' . mail_addr((string)($m['from_name'] ?? ''), (string)$m['reply_to']);
    $h[] = 'Subject: ' . mail_hdr_value((string)$m['subject'], 9);
    if ($mid !== '') $h[] = 'Message-ID: ' . $mid;
    $h[] = 'MIME-Version: 1.0';
    foreach ((array)($m['extra'] ?? []) as $k => $v) { $k = (string)preg_replace('~[^A-Za-z0-9-]+~', '', (string)$k); $v = mail_hdr_clean((string)$v); if ($k !== '' && $v !== '') $h[] = $k . ': ' . $v; }
    $text = (string)($m['text'] ?? ''); $html = (string)($m['html'] ?? '');
    if ($html !== '') {
        $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        $body = '--' . $b . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . mail_qp($text)
              . "\r\n--" . $b . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . mail_qp($html)
              . "\r\n--" . $b . "--\r\n";
    } else {
        $h[] = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable";
        $body = mail_qp($text) . "\r\n";
    }
    $hdr = implode("\r\n", $h);
    if (!empty($m['dkim']) && is_array($m['dkim'])) { $sig = mail_dkim_header($hdr, $body, $m['dkim']); if ($sig !== '') $hdr = $sig . "\r\n" . $hdr; }
    return $hdr . "\r\n\r\n" . $body;
}

// ================================================================ DKIM (RFC 6376, rsa-sha256, relaxed/relaxed)
function mail_dkim_canon_body(string $body): string
{
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $body));
    foreach ($lines as &$l) $l = rtrim((string)preg_replace('~[ \t]+~', ' ', $l), ' ');
    unset($l);
    $out = rtrim(implode("\r\n", $lines), "\r\n");
    return $out === '' ? '' : $out . "\r\n";
}
function mail_dkim_canon_header(string $name, string $value): string
{
    $v = trim((string)preg_replace('~[ \t]+~', ' ', (string)preg_replace('~\r\n(?=[ \t])~', '', $value)));
    return strtolower($name) . ':' . $v . "\r\n";
}
/** Başlık bloğunu (CRLF'li, katlı satırlar korunur) [[ad, değer], …] listesine ayırır. */
function mail_headers_list(string $block): array
{
    $out = [];
    foreach (preg_split('~\r\n(?![ \t])~', rtrim($block, "\r\n")) ?: [] as $line) {
        $p = strpos($line, ':'); if ($p === false || $p === 0) continue;
        $out[] = [substr($line, 0, $p), ltrim(substr($line, $p + 1), " \t")];
    }
    return $out;
}
/** «DKIM-Signature: …» satırı (katlı); anahtar okunamazsa ''. $k: domain, selector, key (özel anahtar PEM). */
function mail_dkim_header(string $headerBlock, string $body, array $k): string
{
    $pkey = @openssl_pkey_get_private((string)($k['key'] ?? '')); if (!$pkey || ($k['domain'] ?? '') === '' || ($k['selector'] ?? '') === '') return '';
    $bh = base64_encode(hash('sha256', mail_dkim_canon_body($body), true));
    $hdrs = mail_headers_list($headerBlock); $signed = []; $canon = '';
    foreach (['from', 'to', 'subject', 'date', 'message-id', 'mime-version', 'content-type', 'reply-to', 'list-unsubscribe', 'list-unsubscribe-post'] as $want)
        foreach ($hdrs as [$hn, $hv]) if (strtolower($hn) === $want) { $signed[] = $want; $canon .= mail_dkim_canon_header($hn, $hv); break; }
    $val = 'v=1; a=rsa-sha256; c=relaxed/relaxed; d=' . $k['domain'] . '; s=' . $k['selector'] . '; t=' . time() . '; h=' . implode(':', $signed) . '; bh=' . $bh . '; b=';
    $sig = ''; if (!openssl_sign($canon . rtrim(mail_dkim_canon_header('DKIM-Signature', $val), "\r\n"), $sig, $pkey, OPENSSL_ALGO_SHA256)) return '';
    $b64 = chunk_split(base64_encode($sig), 64, "\r\n\t");
    $line = 'DKIM-Signature: ' . str_replace('; ', ";\r\n\t", $val) . rtrim($b64, "\r\n\t");
    return $line;
}
/** Yerel doğrulama: ham ileti + genel anahtar (PEM) → imza ve gövde özeti tutuyor mu? (yönetimdeki «DKIM sına» ve sınamalar kullanır) */
function mail_dkim_verify(string $raw, string $publicPem): bool
{
    $pos = strpos($raw, "\r\n\r\n"); if ($pos === false) return false;
    $block = substr($raw, 0, $pos); $body = substr($raw, $pos + 4);
    $hdrs = mail_headers_list($block); $sigRaw = null; $others = [];
    foreach ($hdrs as $i => [$hn, $hv]) { if (strtolower($hn) === 'dkim-signature' && $sigRaw === null) $sigRaw = [$hn, $hv]; else $others[] = [$hn, $hv]; }
    if ($sigRaw === null) return false;
    $tags = []; foreach (explode(';', (string)preg_replace('~\r\n[ \t]~', '', $sigRaw[1])) as $t) { $p = strpos($t, '='); if ($p !== false) $tags[trim(substr($t, 0, $p))] = trim(substr($t, $p + 1)); }
    if (($tags['a'] ?? '') !== 'rsa-sha256' || ($tags['c'] ?? '') !== 'relaxed/relaxed' || !isset($tags['bh'], $tags['b'], $tags['h'])) return false;
    if (base64_encode(hash('sha256', mail_dkim_canon_body($body), true)) !== (string)preg_replace('~\s+~', '', $tags['bh'])) return false;
    $canon = '';
    foreach (explode(':', $tags['h']) as $want) foreach ($others as [$hn, $hv]) if (strtolower($hn) === strtolower(trim($want))) { $canon .= mail_dkim_canon_header($hn, $hv); break; }
    $valNoB = (string)preg_replace('~b=[^;]*$~', 'b=', (string)preg_replace('~\r\n[ \t]~', ' ', $sigRaw[1]));
    $canon .= rtrim(mail_dkim_canon_header('DKIM-Signature', $valNoB), "\r\n");
    $pub = @openssl_pkey_get_public($publicPem); if (!$pub) return false;
    return openssl_verify($canon, (string)base64_decode((string)preg_replace('~\s+~', '', $tags['b']), true), $pub, OPENSSL_ALGO_SHA256) === 1;
}
/** Yeni DKIM anahtar çifti (RSA 2048). Döner: [özel PEM, genel PEM] ya da null. */
function mail_dkim_generate(): ?array
{
    $conf = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $k = @openssl_pkey_new($conf); if (!$k) return null;
    $priv = ''; if (!openssl_pkey_export($k, $priv)) return null;
    $d = openssl_pkey_get_details($k); if (!$d || empty($d['key'])) return null;
    return [$priv, (string)$d['key']];
}
/** Genel anahtar PEM → DNS TXT değeri (v=DKIM1; k=rsa; p=…). */
function mail_dkim_dns_value(string $publicPem): string
{
    $p = (string)preg_replace('~-----(?:BEGIN|END) PUBLIC KEY-----|\s+~', '', $publicPem);
    return 'v=DKIM1; k=rsa; p=' . $p;
}

// ================================================================ SMTP oturumu
/** Bir SMTP bağlantısı; parti boyunca birden çok ileti aynı bağlantıdan gider. TLS doğrulaması her zaman AÇIK. */
final class MailSmtp
{
    private $fp = null;
    public array $caps = [];
    public int $count = 0;

    public function __construct(private string $host, private int $port, private string $secure, private string $user, private string $pass, private string $ehlo = 'localhost') {}

    public function isOpen(): bool { return is_resource($this->fp) && !feof($this->fp); }
    /** [kod, metin]; kod 0 = G/Ç hatası ya da zaman aşımı. */
    private function reply(): array
    {
        $text = '';
        while (true) {
            $l = fgets($this->fp, 1024);
            if ($l === false) { $meta = is_resource($this->fp) ? stream_get_meta_data($this->fp) : []; return [0, !empty($meta['timed_out']) ? 'timeout' : 'connection lost']; }
            $text .= $l;
            if (strlen($l) >= 4 && $l[3] === '-') { if (strlen($text) > 20000) break; continue; }
            break;
        }
        return [(int)substr($text, 0, 3), trim($text)];
    }
    /** Komut gönderir, yanıtı okur. $secret=true: komut hiçbir yere yazılmaz (zaten yazılmaz; yalnız bilgi). */
    private function cmd(string $c): array { if (@fwrite($this->fp, $c . "\r\n") === false) return [0, 'connection lost']; return $this->reply(); }
    public static function enh(string $text): string { return preg_match('~^\d{3}[ -](\d\.\d{1,3}\.\d{1,3})\b~', $text, $m) ? $m[1] : ''; }

    /** Bağlanır + EHLO + (STARTTLS) + AUTH. Döner: null = tamam, aksi halde hata metni (parola içermez). */
    public function connect(): ?string
    {
        $this->close(); $errno = 0; $errstr = '';
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false, 'peer_name' => $this->host, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client(($this->secure === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) return __('Bağlanılamadı: {hata}', ['hata' => trim($errstr) . ' (' . $errno . ')']);
        $this->fp = $fp; stream_set_timeout($fp, 30);
        [$c, $t] = $this->reply(); if ($c !== 220) return $this->fail(__('Karşılama hatası: {hata}', ['hata' => $t]));
        if ($e = $this->ehlo()) return $this->fail($e);
        if ($this->secure === 'tls') {
            [$c, $t] = $this->cmd('STARTTLS'); if ($c !== 220) return $this->fail('STARTTLS: ' . $t);
            $method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);      // TLS 1.0/1.1 kullanılmaz
            if (!@stream_socket_enable_crypto($this->fp, true, $method)) return $this->fail(__('TLS başlatılamadı (sertifika doğrulanamadı olabilir).'));
            if ($e = $this->ehlo()) return $this->fail($e);
        }
        if ($this->user !== '') {
            $auth = (string)($this->caps['AUTH'] ?? '');
            if ($auth === '' || stripos($auth, 'PLAIN') !== false) {
                [$c, $t] = $this->cmd('AUTH PLAIN ' . base64_encode("\0" . $this->user . "\0" . $this->pass));
                if ($c === 235) return null;
                if ($auth !== '' || $c !== 504 && $c !== 502 && $c !== 500) return $this->fail(__('Kimlik doğrulanamadı: {hata}', ['hata' => $t]));
            }
            [$c, $t] = $this->cmd('AUTH LOGIN'); if ($c !== 334) return $this->fail('AUTH: ' . $t);
            [$c, $t] = $this->cmd(base64_encode($this->user)); if ($c !== 334) return $this->fail('AUTH: ' . $t);
            [$c, $t] = $this->cmd(base64_encode($this->pass)); if ($c !== 235) return $this->fail(__('Kimlik doğrulanamadı: {hata}', ['hata' => $t]));
        }
        return null;
    }
    private function ehlo(): ?string
    {
        [$c, $t] = $this->cmd('EHLO ' . $this->ehlo); if ($c !== 250) return 'EHLO: ' . $t;
        $this->caps = [];
        foreach (preg_split('~\r?\n~', $t) ?: [] as $i => $l) { if ($i === 0) continue; $l = preg_replace('~^250[ -]~', '', $l); $p = explode(' ', (string)$l, 2); $this->caps[strtoupper($p[0])] = $p[1] ?? ''; }
        return null;
    }
    private function fail(string $e): string { $this->close(); return $e; }

    /**
     * Bir iletiyi gönderir. Döner: ['ok'=>bool, 'phase'=>'conn|mail|rcpt|data|end', 'code'=>int, 'enh'=>'5.1.1', 'msg'=>string, 'conn'=>bool (bağlantı kullanılamaz)].
     * $raw: mail_compose() çıktısı (CRLF); nokta ile başlayan satırlar burada kaçışlanır.
     */
    public function send(string $from, string $to, string $raw): array
    {
        $res = ['ok' => false, 'phase' => 'conn', 'code' => 0, 'enh' => '', 'msg' => 'connection closed', 'conn' => true];
        if (!$this->isOpen()) return $res;
        $set = function (string $phase, int $c, string $t) use (&$res): array { $res = ['ok' => false, 'phase' => $phase, 'code' => $c, 'enh' => self::enh($t), 'msg' => mb_substr($t, 0, 400), 'conn' => $c === 0 || $c === 421]; return $res; };
        [$c, $t] = $this->cmd('MAIL FROM:<' . $from . '>');  if ($c !== 250) { $set('mail', $c, $t); return $this->after($res); }
        [$c, $t] = $this->cmd('RCPT TO:<' . $to . '>');      if ($c !== 250 && $c !== 251) { $set('rcpt', $c, $t); return $this->after($res); }
        [$c, $t] = $this->cmd('DATA');                        if ($c !== 354) { $set('data', $c, $t); return $this->after($res); }
        $data = (string)preg_replace('/^\./m', '..', rtrim($raw, "\r\n") . "\r\n");
        if (@fwrite($this->fp, $data . ".\r\n") === false) { $set('end', 0, 'connection lost'); return $this->after($res); }
        [$c, $t] = $this->reply();
        if ($c !== 250) { $set('end', $c, $t); return $this->after($res); }
        $this->count++;
        return ['ok' => true, 'phase' => 'end', 'code' => 250, 'enh' => self::enh($t), 'msg' => mb_substr($t, 0, 200), 'conn' => false];
    }
    /** Hata sonrası: bağlantı yaşıyorsa RSET ile temizler, değilse kapatır. */
    private function after(array $res): array
    {
        if ($res['conn']) { $this->close(); return $res; }
        [$c] = $this->cmd('RSET'); if ($c !== 250) { $this->close(); $res['conn'] = true; }
        return $res;
    }
    public function close(): void
    {
        if (is_resource($this->fp)) { @fwrite($this->fp, "QUIT\r\n"); @fclose($this->fp); }
        $this->fp = null;
    }
    public function __destruct() { $this->close(); }
}

// ================================================================ durum sınıflandırma (SMTP yanıtları ve DSN/bounce iletileri için ORTAK)
/** Eşleştirme için: küçük harf + Türkçe harfler ASCII'ye (kullanıcı/kullanici fark etmez). */
function mail_fold_text(string $s): string
{
    $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g', 'Ö' => 'o', 'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u']);
    return (string)preg_replace('~\s+~', ' ', mb_strtolower($s, 'UTF-8'));
}
/**
 * Bir teslim hatasının türü:
 *   hard   = adres/posta kutusu YOK ya da kapalı (kalıcı: 5.1.1 5.1.2 5.1.3 5.1.6 5.1.10 5.2.1 5.4.x, «user unknown», «posta kutusu bulunamadı» …) → engel listesine
 *   soft   = geçici (4.x.x, posta kutusu dolu 5.2.2/4.2.2, gri liste, kota …) → sayaç
 *   policy = gönderen/içerik/yönlendirme sorunu (5.7.x spam/itibar/röle, 5.3.x, 5.6.x …) — ADRES hatası DEĞİL; asla engel listesine yazılmaz
 *   unknown= sınıflanamadı (günlüğe yazılır)
 *   ok     = 2.x.x
 * $enh gelişmiş durum kodu ('' olabilir), $text sunucu/DSN tanı metni, $smtp temel SMTP kodu (0 = bilinmiyor).
 */
function mail_status_kind(string $enh, string $text, int $smtp = 0): string
{
    $t = mail_fold_text($text);
    static $hardRe = '~user unknown|unknown user|no such (?:user|recipient|mailbox|address|person)|no mailbox here|mailbox (?:unavailable|not found|does not exist|doesn.?t exist|is disabled|disabled|is inactive)|recipient (?:not found|unknown|does not exist|doesn.?t exist)|(?:invalid|unknown|nonexistent|non-existent|unrouteable|undeliverable) (?:recipient|mailbox|address)|address (?:not found|does not exist|doesn.?t exist|unknown)|(?:email )?account (?:does not exist|doesn.?t exist|has been (?:disabled|deleted|suspended)|is (?:disabled|inactive|suspended)|not found)|(?:user|account) not found|not our customer|bad destination mailbox|the email account that you tried to reach does not exist|this user doesn.?t have a|kullanici bilinmiyor|kullanici bulunamadi|boyle bir kullanici yok|posta kutusu (?:bulunamadi|yok|mevcut degil|kapali)|(?:alici|adres|hesap) (?:bulunamadi|mevcut degil|yok)~';
    static $softRe = '~mailbox (?:is )?full|(?:over|exceed\w*) (?:the )?(?:disk )?quota|quota (?:exceeded|full)|storage (?:limit|full)|insufficient (?:system )?storage|(?:user|mailbox) is over|temporar(?:y|ily)|try again (?:later|in)|please retry|greylist|graylist|deferred|too many (?:connections|recipients|messages)|rate limit|posta kutusu dolu|kota (?:asildi|doldu)|gecici~';
    static $policyRe = '~spam|blocked|block ?list|black ?list|dnsbl|\brbl\b|reputation|not authori[sz]ed|not permitted|relay(?:ing)? (?:access )?denied|relaying not|authentication (?:required|failed)|sender (?:address )?rejected|sender verify|helo|rejected due to|message content|poor reputation|listed (?:at|in|by)|dmarc|\bspf\b|\bdkim\b|policy|prohibited|mail loops? |hop count|too big|message size|exceeds .*limit|virus|malware|phishing~';
    if (preg_match('~^([245])\.(\d{1,3})\.(\d{1,3})$~', trim($enh), $m) && !($m[1] === '5' && $m[2] === '0')) {          // 5.0.x (tanımsız durum: Yahoo/Exim) metne bakılarak sınıflanır
        $cls = (int)$m[1]; $subj = (int)$m[2]; $det = (int)$m[3];
        if ($cls === 2) return 'ok';
        if ($cls === 4) return 'soft';
        $byCode = match (true) {
            $subj === 1 && in_array($det, [7, 8], true) => 'policy',                                    // gönderen adresi sorunu
            $subj === 1 && $det === 4 => 'soft',                                                         // belirsiz adres
            $subj === 1 => 'hard',                                                                       // 5.1.0 .1 .2 .3 .6 .10 …
            $subj === 2 && $det === 1 => 'hard',                                                         // posta kutusu devre dışı
            $subj === 2 && $det === 2 => 'soft',                                                         // posta kutusu dolu
            $subj === 2 => null,                                                                       // 5.2.0 5.2.3 5.2.4: metne bak
            $subj === 4 && in_array($det, [6, 14], true) => 'policy',                                    // yönlendirme döngüsü
            $subj === 4 => 'hard',                                                                       // 5.4.1 5.4.4 … (Outlook: alıcı reddedildi)
            default => 'policy',                                                                         // 5.3 5.5 5.6 5.7
        };
        if ($byCode === null) return preg_match($hardRe, $t) ? 'hard' : (preg_match($softRe, $t) ? 'soft' : (preg_match($policyRe, $t) ? 'policy' : 'unknown'));
        if ($byCode === 'hard' && preg_match($policyRe, $t) && !preg_match($hardRe, $t) && preg_match('~relay|spam|block|dnsbl|reputation|black ?list~', $t)) return 'policy';    // kod yanıltıcı kullanılmış (röle reddi vb.)
        if ($byCode === 'policy' && $subj === 7 && preg_match($hardRe, $t)) return 'hard';              // 5.7.x ile «user unknown» diyen sunucular
        return $byCode;
    }
    if ($smtp >= 200 && $smtp < 300) return 'ok';
    if ($smtp >= 400 && $smtp < 500) return 'soft';                                                      // 4xx her zaman geçici (kodsuz «450 mailbox busy» vb.)
    if (preg_match($hardRe, $t)) return 'hard';
    if (preg_match($softRe, $t)) return 'soft';
    if (preg_match($policyRe, $t)) return 'policy';
    return 'unknown';
}
