<?php
declare(strict_types=1);
/**
 * GERİ DÖNEN POSTA (BOUNCE) İŞLEME — bağımsız IMAP/POP3 istemcisi (PHP imap uzantısı GEREKMEZ), MIME/DSN/ARF ayrıştırıcı, sınıflandırma, engel listesine yazma.
 * Çalıştıran: tools/bounce_worker.php (cron 10 dk) ve yönetim → E-posta → Geri dönenler («Şimdi çalıştır», «Bağlantıyı sına»).
 *
 * SAHTE BOUNCE KORUMASI (kimse sahte geri dönen posta göndererek bir üyeyi engelletemez):
 *   · Gönderdiğimiz her iletinin Message-ID'si imzalıdır: <q{kuyrukNo}.{HMAC12}@alan> (app_secret türevi). Geri dönen iletide bu kimlik İMZASI DOĞRUYSA ve bildirilen adres o kuyruk kaydının
 *     alıcısıyla AYNIYSA bounce «doğrulanmış»tır (VERP açıksa zarf adresindeki imzalı kimlik de aynı işi görür). Başkasının adresini bildiren bir bounce, kendi imzalı kimliğimizi taşısa bile sayılmaz.
 *   · İmzasız bounce yalnız (a) gerçek DSN yapısındaysa (multipart/report; message/delivery-status) VE (b) adres son 30 günde bizim gönderdiğimiz bir adresse VE (c) «imzasız geri dönenler» ayarı
 *     «DSN yapısındaysa kabul et» ise kabul edilir (not: «imzasız»); aksi halde yalnız günlüğe «reddedildi» yazılır. Şikâyet (ARF) yalnız doğrulanmışsa işlenir.
 *   · Otomatik yanıt / tatil iletileri bounce DEĞİLDİR. Üye ASLA silinmez/devre dışı bırakılmaz: yalnız engel listesine yazılır (suppress.php sözleşmesi); silme işini «Üye temizliği» yapar.
 * Sınıflandırma: mail_status_kind() (mail_smtp.php): kalıcı (5.1.x, 5.2.1, 5.4.x, «user unknown»…) → bounce_hard ANINDA; geçici (4.x.x, dolu kutu 5.2.2) → sayaç (7 günde 5 ⇒ bounce_soft);
 * gönderen/itibar/içerik (5.7.x …) → yalnız günlük (adres hatası değildir); ARF şikâyet → complaint.
 * GÜVENLİK: TLS doğrulamalı (düz bağlantı yalnız yöneticinin açık seçimiyle); her çalışmada ileti sayısı/boyutu sınırlı; yalnız başlık/metin ayrıştırma (eval/unserialize yok); bounce metni ekranda kaçışlanır.
 */

// ================================================================ ayarlar
function bounce_cfg(): array
{
    return ['proto' => mail_cfg('bounce_protocol') === 'pop3' ? 'pop3' : 'imap', 'host' => trim(mail_cfg('bounce_host')), 'port' => max(1, min(65535, (int)mail_cfg('bounce_port'))),
        'secure' => in_array(mail_cfg('bounce_secure'), ['ssl', 'tls', 'none'], true) ? mail_cfg('bounce_secure') : 'ssl', 'user' => mail_cfg('bounce_user'), 'pass' => (string)setting('bounce_pass', ''),
        'folder' => mail_cfg('bounce_folder') !== '' ? mail_cfg('bounce_folder') : 'INBOX', 'after' => in_array(mail_cfg('bounce_after'), ['move', 'delete', 'seen'], true) ? mail_cfg('bounce_after') : 'move',
        'done' => mail_cfg('bounce_done_folder') !== '' ? mail_cfg('bounce_done_folder') : 'İşlendi'];   // i18n-ok: IMAP klasör adı (veri)
}

// ================================================================ posta kutusu istemcisi (IMAP / POP3)
final class MailBox
{
    private $fp = null; private int $tag = 0; private array $caps = []; private bool $expunge = false; private bool $folderOk = false;
    public function __construct(private array $c) {}

    private function line(): ?string { $l = is_resource($this->fp) ? fgets($this->fp, 8192) : false; return $l === false ? null : $l; }
    private function w(string $s): bool { return is_resource($this->fp) && @fwrite($this->fp, $s . "\r\n") !== false; }
    private function q(string $s): string { return '"' . addcslashes($s, "\"\\") . '"'; }
    private function mbx(string $s): string { return $this->q((string)mb_convert_encoding($s, 'UTF7-IMAP', 'UTF-8')); }          // IMAP posta kutusu adı (değiştirilmiş UTF-7)

    /** Bağlanır + (STARTTLS) + oturum açar + klasörü seçer. null = tamam, aksi halde hata metni (parola içermez). */
    public function open(): ?string
    {
        $c = $this->c; if ($c['host'] === '') return __('Sunucu adı boş.');
        if (preg_match('~[\r\n\0]~', $c['user'] . $c['pass'] . $c['folder'])) return __('Kullanıcı adı, parola ya da klasör adı geçersiz karakter içeriyor.');
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false, 'peer_name' => $c['host'], 'SNI_enabled' => true]]);
        $fp = @stream_socket_client(($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'], $en, $es, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) return __('Bağlanılamadı: {hata}', ['hata' => trim((string)$es) . ' (' . $en . ')']);
        $this->fp = $fp; stream_set_timeout($fp, 20);
        $g = $this->line(); if ($g === null || !preg_match($c['proto'] === 'pop3' ? '~^\+OK~' : '~^\* (?:OK|PREAUTH)~', $g)) return $this->bad(__('Karşılama hatası: {hata}', ['hata' => trim((string)$g)]));
        return $c['proto'] === 'pop3' ? $this->openPop() : $this->openImap();
    }
    private function bad(string $e): string { $this->close(false); return $e; }
    private function crypto(): bool
    {
        $m = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);
        return (bool)@stream_socket_enable_crypto($this->fp, true, $m);
    }
    // ---- IMAP
    /** Etiketli komut. Döner: ['ok'=>bool,'text'=>durum satırı,'lines'=>[bilinmeyen satırlar],'lit'=>[sabit dizgiler]]. Sabit dizgiler ({n}) tam okunur. */
    private function icmd(string $cmd): array
    {
        $tag = 'A' . (++$this->tag); $r = ['ok' => false, 'text' => '', 'lines' => [], 'lit' => []];
        if (!$this->w($tag . ' ' . $cmd)) return $r;
        while (($l = $this->line()) !== null) {
            while (preg_match('~\{(\d{1,9})\}\r?\n$~', $l, $m)) {                         // sabit dizgi: tam n bayt oku, satırın devamını al
                $n = (int)$m[1]; $buf = '';
                if ($n > 4 * 1048576) { $this->close(false); return $r; }
                while (strlen($buf) < $n) { $chunk = fread($this->fp, min(65536, $n - strlen($buf))); if ($chunk === false || $chunk === '') { $this->close(false); return $r; } $buf .= $chunk; }
                $r['lit'][] = $buf; $rest = $this->line(); if ($rest === null) return $r; $l = preg_replace('~\{\d+\}\r?\n$~', '{lit}', $l) . $rest;
            }
            if (str_starts_with($l, $tag . ' ')) { $r['ok'] = (bool)preg_match('~^' . $tag . ' OK~i', $l); $r['text'] = trim($l); return $r; }
            $r['lines'][] = rtrim($l, "\r\n");
        }
        return $r;
    }
    private function openImap(): ?string
    {
        $c = $this->c; $r = $this->icmd('CAPABILITY'); foreach ($r['lines'] as $l) if (preg_match('~^\* CAPABILITY (.+)$~i', $l, $m)) $this->caps = array_flip(explode(' ', strtoupper($m[1])));
        if ($c['secure'] === 'tls') {
            $r = $this->icmd('STARTTLS'); if (!$r['ok']) return $this->bad('STARTTLS: ' . $r['text']);
            if (!$this->crypto()) return $this->bad(__('TLS başlatılamadı (sertifika doğrulanamadı olabilir).'));
            $r = $this->icmd('CAPABILITY'); foreach ($r['lines'] as $l) if (preg_match('~^\* CAPABILITY (.+)$~i', $l, $m)) $this->caps = array_flip(explode(' ', strtoupper($m[1])));
        }
        $r = $this->icmd('LOGIN ' . $this->q($c['user']) . ' ' . $this->q($c['pass'])); if (!$r['ok']) return $this->bad(__('Kimlik doğrulanamadı: {hata}', ['hata' => preg_replace('~^A\d+ ~', '', $r['text'])]));
        $r = $this->icmd('SELECT ' . $this->mbx($c['folder'])); if (!$r['ok']) return $this->bad(__('Klasör açılamadı ({klasor}): {hata}', ['klasor' => $c['folder'], 'hata' => preg_replace('~^A\d+ ~', '', $r['text'])]));
        return null;
    }
    // ---- POP3
    /** Tek satırlık POP3 komutu. Döner: [ok, ilk satır]. */
    private function pcmd(string $cmd): array { if (!$this->w($cmd)) return [false, '']; $l = $this->line(); return [$l !== null && str_starts_with($l, '+OK'), trim((string)$l)]; }
    /** Çok satırlı POP3 yanıtı (noktayla biter; nokta kaçışı geri alınır, en çok $max bayt). */
    private function pmulti(int $max): string
    {
        $o = ''; while (($l = $this->line()) !== null) { if ($l === ".\r\n" || $l === ".\n") break; if (strlen($o) < $max) $o .= ($l[0] === '.' ? substr($l, 1) : $l); }
        return $o;
    }
    private function openPop(): ?string
    {
        $c = $this->c;
        if ($c['secure'] === 'tls') { [$ok, $t] = $this->pcmd('STLS'); if (!$ok) return $this->bad('STLS: ' . $t); if (!$this->crypto()) return $this->bad(__('TLS başlatılamadı (sertifika doğrulanamadı olabilir).')); }
        [$ok, $t] = $this->pcmd('USER ' . $c['user']); if (!$ok) return $this->bad(__('Kimlik doğrulanamadı: {hata}', ['hata' => $t]));
        [$ok, $t] = $this->pcmd('PASS ' . $c['pass']); if (!$ok) return $this->bad(__('Kimlik doğrulanamadı: {hata}', ['hata' => $t]));
        return null;
    }

    /** İşlenecek iletiler: [kimlik => bayt]. IMAP: okunmamışlar (UNSEEN); POP3: kutudaki tümü (işlenenler silindiği için hepsi yenidir). En çok $max. */
    public function pending(int $max): array
    {
        $out = [];
        if ($this->c['proto'] === 'pop3') {
            if (!$this->w('LIST')) return [];
            $l = $this->line(); if ($l === null || !str_starts_with($l, '+OK')) return [];
            foreach (explode("\n", $this->pmulti(2000000)) as $x) if (preg_match('~^(\d+)\s+(\d+)~', trim($x), $m)) { $out[(int)$m[1]] = (int)$m[2]; if (count($out) >= $max) break; }
            return $out;
        }
        $r = $this->icmd('UID SEARCH UNSEEN'); if (!$r['ok']) return [];
        foreach ($r['lines'] as $l) if (preg_match('~^\* SEARCH ?(.*)$~i', $l, $m)) foreach (preg_split('~\s+~', trim($m[1])) ?: [] as $id) if (ctype_digit($id)) { $out[(int)$id] = 0; if (count($out) >= $max) break 2; }
        return $out;
    }
    /** Bir iletinin ilk $maxBytes baytı (büyük iletilerin yalnız başı okunur: DSN'nin gerekli kısmı baştadır). */
    public function fetch(int $id, int $maxBytes, int $size = 0): ?string
    {
        if ($this->c['proto'] === 'pop3') {
            [$ok] = $this->pcmd($size > $maxBytes ? "TOP $id 300" : "RETR $id"); if (!$ok) return null;
            return $this->pmulti($maxBytes);
        }
        $r = $this->icmd("UID FETCH $id (BODY.PEEK[]<0.$maxBytes>)");
        if (!$r['ok'] || !$r['lit']) { $r = $this->icmd("UID FETCH $id (BODY.PEEK[])"); if (!$r['ok'] || !$r['lit']) return null; }
        return substr($r['lit'][0], 0, $maxBytes);
    }
    /** İşlenen iletiyi kapat: 'seen' (okundu işaretle) · 'move' (işlendi klasörüne taşı; POP3'te silinir) · 'delete'. */
    public function finish(int $id, string $how): void
    {
        if ($this->c['proto'] === 'pop3') { $this->pcmd("DELE $id"); return; }
        $this->icmd("UID STORE $id +FLAGS.SILENT (\\Seen)");
        if ($how === 'move') {
            if (!$this->folderOk) { $this->icmd('CREATE ' . $this->mbx($this->c['done'])); $this->folderOk = true; }
            if (isset($this->caps['MOVE'])) { $r = $this->icmd("UID MOVE $id " . $this->mbx($this->c['done'])); if ($r['ok']) return; }
            $r = $this->icmd("UID COPY $id " . $this->mbx($this->c['done']));
            if ($r['ok']) { $this->icmd("UID STORE $id +FLAGS.SILENT (\\Deleted)"); $this->expunge = true; }
        } elseif ($how === 'delete') { $this->icmd("UID STORE $id +FLAGS.SILENT (\\Deleted)"); $this->expunge = true; }
    }
    public function close(bool $polite = true): void
    {
        if ($polite && is_resource($this->fp)) {
            if ($this->c['proto'] === 'pop3') $this->pcmd('QUIT'); else { if ($this->expunge) $this->icmd('EXPUNGE'); $this->icmd('LOGOUT'); }
        }
        if (is_resource($this->fp)) @fclose($this->fp);
        $this->fp = null;
    }
    public function __destruct() { if (is_resource($this->fp)) @fclose($this->fp); }
}

// ================================================================ MIME / DSN ayrıştırma
/** Gelişmiş durum kodu (5.1.1): önünde/ardında rakam ya da nokta olmayan — IP adreslerinin (192.0.2.20) parçaları kod sayılmaz. */
const BOUNCE_ENH_RE = '~(?<![\d.])([245]\.\d{1,3}\.\d{1,3})(?![\d.])~';
function bounce_split(string $raw): array
{
    $raw = str_replace(["\r\n", "\r"], "\n", $raw); $p = strpos($raw, "\n\n");
    return $p === false ? [$raw, ''] : [substr($raw, 0, $p), substr($raw, $p + 2)];
}
/** Başlık bloğu → [küçük harf ad => [değerler]] (katlı satırlar açılır). */
function bounce_headers(string $block): array
{
    $h = []; foreach (explode("\n", (string)preg_replace('~\n[ \t]+~', ' ', $block)) as $l) { $p = strpos($l, ':'); if ($p > 0) $h[strtolower(trim(substr($l, 0, $p)))][] = trim(substr($l, $p + 1)); }
    return $h;
}
function bounce_h(array $h, string $k): string { return (string)($h[$k][0] ?? ''); }
function bounce_param(string $v, string $name): string
{
    return preg_match('~;\s*' . preg_quote($name, '~') . '\s*=\s*(?:"([^"]*)"|([^\s;]+))~i', $v, $m) ? ($m[1] !== '' ? $m[1] : ($m[2] ?? '')) : '';
}
function bounce_decode(string $body, string $cte): string
{
    $cte = strtolower(trim($cte));
    if ($cte === 'base64') return (string)base64_decode((string)preg_replace('~[^A-Za-z0-9+/=]~', '', $body), false);
    if ($cte === 'quoted-printable') return quoted_printable_decode($body);
    return $body;
}
function bounce_hdr_decode(string $v): string
{
    $d = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8'); return $d !== false ? trim($d) : $v;
}
/** İletiyi yaprak parçalara ayırır: [['ctype','h'(başlıklar),'body'(çözülmüş)], …]. Derinlik ≤6, parça sayısı ≤40. */
function bounce_parts(string $raw, int $depth = 0, int &$n = 0): array
{
    [$hb, $body] = bounce_split($raw); $h = bounce_headers($hb); $ct = bounce_h($h, 'content-type'); $ctype = strtolower(trim(explode(';', $ct)[0])) ?: 'text/plain';
    if (str_starts_with($ctype, 'multipart/') && $depth < 6 && ($b = bounce_param($ct, 'boundary')) !== '') {
        $bq = preg_quote($b, '~'); $out = [];
        $chunks = preg_split('~^--' . $bq . '(?:--)?[ \t]*$\n?~m', $body) ?: []; array_shift($chunks);                      // sınır tam SATIR olarak eşleşir (önek çakışması yok); ilk parça = başlangıç metni
        if (preg_match('~^--' . $bq . '--[ \t]*$~m', $body)) array_pop($chunks);                                              // kapanış sınırından sonrası (epilog) atılır
        foreach ($chunks as $ch) { if ($n++ > 40) break; $out = array_merge($out, bounce_parts($ch, $depth + 1, $n)); }
        return $out;
    }
    return [['ctype' => $ctype, 'h' => $h, 'body' => bounce_decode($body, bounce_h($h, 'content-transfer-encoding'))]];
}
/** message/delivery-status gövdesi → alıcı kayıtları [['email','orig','action','status','diag','smtp','mta'], …]. */
function bounce_dsn_items(string $ds): array
{
    $out = []; $groups = preg_split('~\n{2,}~', str_replace(["\r\n", "\r"], "\n", trim($ds))) ?: [];
    foreach ($groups as $i => $g) {
        if ($i === 0 && !preg_match('~^(?:final|original)-recipient:~im', $g)) continue;                      // ilk grup ileti düzeyindedir
        $f = bounce_headers($g); $fr = bounce_h($f, 'final-recipient'); $or = bounce_h($f, 'original-recipient');
        $addr = fn(string $v) => preg_match('~(?:^|;)\s*<?([^\s<>;]+@[^\s<>;]+)>?\s*$~', $v, $m) ? mail_norm($m[1]) : '';
        $email = $addr($fr) ?: $addr($or); if ($email === '') continue;
        $diag = trim((string)preg_replace('~^\s*[a-z0-9-]+\s*;\s*~i', '', bounce_h($f, 'diagnostic-code')));
        $status = preg_match(BOUNCE_ENH_RE, bounce_h($f, 'status'), $m) ? $m[1] : (preg_match(BOUNCE_ENH_RE, $diag, $m2) ? $m2[1] : '');
        $smtp = preg_match('~\b([245]\d\d)\b~', $diag, $m3) ? (int)$m3[1] : 0;
        $out[] = ['email' => $email, 'orig' => $addr($or), 'action' => strtolower(trim(explode(';', bounce_h($f, 'action'))[0])), 'status' => $status, 'diag' => $diag, 'smtp' => $smtp, 'mta' => bounce_h($f, 'remote-mta')];
    }
    return $out;
}
/** Otomatik yanıt / tatil iletisi mi? (DSN yapısında değilse) */
function bounce_is_auto(array $h): bool
{
    $as = strtolower(bounce_h($h, 'auto-submitted')); if ($as !== '' && $as !== 'no') return true;
    foreach (['x-autoreply', 'x-autorespond', 'x-auto-response-suppress'] as $k) if (isset($h[$k])) return true;
    if (preg_match('~auto[_-]?reply|auto[_-]?response|junk|list~i', bounce_h($h, 'precedence'))) return true;
    return (bool)preg_match('~^\s*(?:auto:|automatic reply|automatische antwort|out of office|autoreply|auto-reply|vacation|otomatik yan[ıi]t|ofis d[ıi][şs][ıi]nda|tatilde)~iu', bounce_hdr_decode(bounce_h($h, 'subject')));
}
/** DSN yapısı olmayan ama bounce'a benzeyen ileti mi? (MAILER-DAEMON gönderen / tipik konu / gövde kalıbı) */
function bounce_looks_like_bounce(array $h, string $text): bool
{
    $from = strtolower(bounce_h($h, 'from') . ' ' . bounce_h($h, 'return-path')); $sub = mail_fold_text(bounce_hdr_decode(bounce_h($h, 'subject')));
    if (preg_match('~mailer-daemon|postmaster@|mail delivery|mailer daemon~', $from)) return true;
    if (preg_match('~undeliver|delivery status|delivery failure|delivery has failed|mail delivery failed|returned mail|failure notice|returned to sender|could not be delivered|not delivered|teslim edilemedi|teslim edilemeyen|iletilemedi|gonderilemedi|ulasilamadi|bounce~', $sub)) return true;
    return (bool)preg_match("~this is the mail system at host|delivery has failed to these recipients|i'm afraid i wasn't able to deliver|this is the qmail-send program|the following address(?:es)? failed|message could not be delivered|teslim edilemedi~", mail_fold_text(mb_substr($text, 0, 6000)));
}
/**
 * Ham iletiyi çözümler. Döner: ['type'=>'dsn'|'arf'|'text'|'auto'|'unsub'|'other', 'subject', 'items'=>[['email','kind','code','diag'], …], 'qids'=>[doğrulanmış kuyruk no], 'unsub'=>belirteç|null, 'structured'=>bool].
 * Tür: dsn = RFC 3464 yapısı · arf = RFC 5965 şikâyet raporu · text = yapısız (qmail vb.) bounce → adres yalnız imzalı kimlikten bulunur · auto = otomatik yanıt (yoksay).
 */
function bounce_analyze(string $raw): array
{
    [$hb] = bounce_split($raw); $H = bounce_headers($hb); $subject = bounce_hdr_decode(bounce_h($H, 'subject'));
    $res = ['type' => 'other', 'subject' => mb_substr($subject, 0, 150), 'items' => [], 'qids' => [], 'unsub' => null, 'structured' => false];
    if (preg_match('~^\s*(?:re:\s*)?unsubscribe\s+([A-Za-z0-9._-]{20,200})\s*$~i', $subject, $m) && ($t = mail_token_parse($m[1])) && in_array($t['scope'], ['news', 'all', 'reply'], true)) { $res['type'] = 'unsub'; $res['unsub'] = $t; return $res; }
    $parts = bounce_parts($raw); $hay = $hb; $text = '';
    foreach ($parts as $p) { $hay .= "\n" . $p['body']; if (str_starts_with($p['ctype'], 'text/') || $p['ctype'] === 'message/rfc822') $text .= "\n" . $p['body']; }
    $env = []; foreach (['to', 'delivered-to', 'x-original-to', 'envelope-to', 'x-envelope-to'] as $k) foreach ($H[$k] ?? [] as $v) $env[] = $v;
    $res['qids'] = mail_mid_find($hay . "\n" . implode("\n", $env));
    foreach ($parts as $p) {
        if ($p['ctype'] === 'message/delivery-status') {
            $res['type'] = 'dsn'; $res['structured'] = true;
            $human = ''; foreach ($parts as $hp) if ($hp['ctype'] === 'text/plain') { $human = mb_substr(trim($hp['body']), 0, 1500); break; }          // DSN'de tanı alanı yoksa (Exim 5.0.0) insan-okur metin kanıt olur
            foreach (bounce_dsn_items($p['body']) as $it) {
                if (in_array($it['action'], ['delivered', 'relayed', 'expanded'], true)) continue;
                $kind = $it['action'] === 'delayed' ? 'delayed' : mail_status_kind($it['status'], $it['diag'] !== '' ? $it['diag'] : $human, $it['smtp']);
                $res['items'][] = ['email' => $it['email'], 'orig' => $it['orig'], 'kind' => $kind === 'ok' ? 'unknown' : $kind, 'code' => $it['status'], 'diag' => $it['diag'] ?: $it['mta']];
            }
            if ($res['items']) return $res;
        }
        if ($p['ctype'] === 'message/feedback-report') {
            $f = bounce_headers(str_replace("\r\n", "\n", $p['body'])); $ft = strtolower(bounce_h($f, 'feedback-type'));
            $res['type'] = 'arf'; $res['structured'] = true;
            if (in_array($ft, ['abuse', 'fraud', 'other', 'virus'], true)) $res['items'][] = ['email' => mail_norm(trim(bounce_h($f, 'original-rcpt-to'), '<> ')), 'orig' => '', 'kind' => 'complaint', 'code' => '', 'diag' => 'feedback-type: ' . $ft];
            return $res;
        }
    }
    if ($res['type'] === 'dsn') return $res;                                                                // DSN yapısı var ama kullanılabilir kayıt yok
    if (bounce_is_auto($H)) { $res['type'] = 'auto'; return $res; }
    if (bounce_looks_like_bounce($H, $text)) {
        $res['type'] = 'text'; $enh = preg_match(BOUNCE_ENH_RE, $text, $m) ? $m[1] : ''; $smtp = preg_match('~\b([245]\d\d)[ -]~', $text, $m2) ? (int)$m2[1] : 0;
        $diag = trim((string)preg_replace('~\s+~', ' ', mb_substr($text, 0, 700)));
        $res['items'][] = ['email' => '', 'orig' => '', 'kind' => mail_status_kind($enh, $text, $smtp), 'code' => $enh, 'diag' => $diag];
    }
    return $res;
}

// ================================================================ uygulama (engel listesine yazma)
/**
 * Çözümlenmiş bir iletiyi işler. Döner: sayaçlar ['hard','soft','policy','complaint','auto','unsub','rejected','ignored','delayed'].
 * Doğrulanmış = imzalı kuyruk kimliği + bildirilen adres o kaydın alıcısı. Bkz. dosya başlığı.
 */
function bounce_apply(array $a): array
{
    $out = ['hard' => 0, 'soft' => 0, 'policy' => 0, 'complaint' => 0, 'auto' => 0, 'unsub' => 0, 'rejected' => 0, 'ignored' => 0, 'delayed' => 0];
    if ($a['type'] === 'unsub') { [$ok] = mail_apply_unsub((int)$a['unsub']['uid'], (string)$a['unsub']['scope'], (int)$a['unsub']['cid'], 'mailto'); $out['unsub'] += $ok ? 1 : 0; return $out; }
    if ($a['type'] === 'auto') { bounce_log_add(['kind' => 'auto', 'diag' => $a['subject'], 'action' => 'logged', 'src' => 'text']); $out['auto']++; return $out; }
    if (!$a['items']) { $out['ignored']++; return $out; }
    $rows = []; foreach ($a['qids'] as $qid) { $r = one('SELECT id,to_email,user_id,category FROM mail_queue WHERE id=?', [(int)$qid]); if ($r) $rows[mail_norm((string)$r['to_email'])] = $r; }
    $policy = mail_cfg('bounce_unsigned'); $src = ['dsn' => 'dsn', 'arf' => 'arf', 'text' => 'text'][$a['type']] ?? 'text';
    foreach ($a['items'] as $it) {
        $email = mail_norm((string)($it['email'] ?? '')); $kind = (string)$it['kind'];
        if ($email === '' && count($rows) === 1) $email = (string)array_key_first($rows);                   // yapısız bounce: adres imzalı kayıttan
        $row = $rows[$email] ?? ($rows[mail_norm((string)($it['orig'] ?? ''))] ?? null);                   // asıl alıcı (yönlendirmeli adreslerde) de eşleşir
        if ($row && $email !== mail_norm((string)$row['to_email'])) $email = mail_norm((string)$row['to_email']);
        $verified = $row !== null; $uid = (int)($row['user_id'] ?? 0); $qid = (int)($row['id'] ?? 0);
        $base = ['email' => $email, 'kind' => $kind, 'code' => (string)$it['code'], 'diag' => (string)$it['diag'], 'queue_id' => $qid, 'user_id' => $uid, 'verified' => $verified ? 1 : 0, 'src' => $src];
        if ($email === '' || !mail_valid_syntax($email)) { bounce_log_add($base + ['action' => 'rejected']); $out['rejected']++; continue; }
        if (!$verified) {
            $recent = $a['type'] === 'dsn' && $policy === 'dsn' && (bool)val('SELECT 1 FROM mail_queue WHERE to_email=? AND sent_at>? LIMIT 1', [$email, time() - 30 * 86400]);
            if (!$recent || $kind === 'complaint') { bounce_log_add($base + ['action' => 'rejected']); $out['rejected']++; continue; }       // imzasız şikâyet ASLA; imzasız bounce yalnız koşullu
        }
        $note = $verified ? 'imzalı' : 'imzasız DSN';       // i18n-ok: kayıt notu (veri)
        switch ($kind) {
            case 'hard': mail_suppress_add($email, 'bounce_hard', 'bounce_reader', $uid, $note . ($it['code'] !== '' ? ' ' . $it['code'] : '')); bounce_log_add($base + ['action' => 'suppressed']); $out['hard']++; break;
            case 'complaint': mail_suppress_add($email, 'complaint', 'bounce_reader', $uid, $note); bounce_log_add($base + ['action' => 'suppressed']); $out['complaint']++; break;
            case 'soft': $hit = bounce_soft_hit($email, $uid, $note . ' · 7 günde 5 geçici hata'); bounce_log_add($base + ['action' => $hit ? 'suppressed' : 'counted']); $out['soft']++; break;       // i18n-ok: kayıt notu (veri)
            case 'delayed': bounce_log_add($base + ['kind' => 'soft', 'action' => 'logged']); $out['delayed']++; break;
            case 'policy': bounce_log_add($base + ['action' => 'logged']); $out['policy']++; break;
            default: bounce_log_add($base + ['kind' => 'ignored', 'action' => 'logged']); $out['ignored']++;
        }
    }
    return $out;
}
/** «Başarılı teslimde sayaç sıfırlanır»: son geçici hatadan SONRA ve ≥1 gün önce gönderilen bir ileti bounce üretmediyse sayaç silinir. */
function bounce_housekeep(): void
{
    q('DELETE c FROM bounce_counter c WHERE EXISTS (SELECT 1 FROM mail_queue m WHERE m.to_email=c.email AND m.sent_at>c.last_at AND m.sent_at<?)', [time() - 86400]);
}

// ================================================================ çalıştırıcı
/** Posta kutusunu okur ve işler. $o: force (ayar kapalı olsa da çalış), max (ileti sayısı), seconds. Döner: durum dizisi (mail_state 'bounce_last' içine de yazılır). */
function bounce_run(array $o = []): array
{
    $t0 = time(); $st = ['ok' => false, 'at' => $t0, 'took' => 0, 'fetched' => 0, 'hard' => 0, 'soft' => 0, 'policy' => 0, 'complaint' => 0, 'auto' => 0, 'unsub' => 0, 'rejected' => 0, 'ignored' => 0, 'delayed' => 0, 'error' => '', 'skipped' => 0];
    if (mail_cfg('bounce_enabled') !== '1' && empty($o['force'])) { $st['error'] = 'disabled'; return $st; }
    $c = bounce_cfg(); $max = max(1, min(1000, (int)($o['max'] ?? mail_cfg('bounce_max_run')))); $maxBytes = max(32, min(4096, (int)mail_cfg('bounce_max_kb'))) * 1024; $deadline = $t0 + max(5, (int)($o['seconds'] ?? 100));
    $box = new MailBox($c); $e = $box->open();
    if ($e !== null) { $st['error'] = $e; $st['took'] = time() - $t0; mail_state_set(['bounce_last' => $st]); return $st; }
    try {
        foreach ($box->pending($max) as $id => $size) {
            if (time() >= $deadline) break;
            $raw = $box->fetch((int)$id, $maxBytes, (int)$size); if ($raw === null || $raw === '') { $st['skipped']++; continue; }
            $st['fetched']++;
            try { foreach (bounce_apply(bounce_analyze($raw)) as $k => $n) $st[$k] += $n; } catch (Throwable $ex) { error_log('[bounce] ' . $ex->getMessage()); $st['skipped']++; }
            $box->finish((int)$id, $c['after']);
        }
        bounce_housekeep(); $st['ok'] = true;
    } finally { $box->close(); }
    $st['took'] = time() - $t0; mail_state_set(['bounce_last' => $st]);
    return $st;
}
/** «Bağlantıyı sına»: bağlan, oturum aç, klasörü seç, bekleyen ileti sayısını say (hiçbir şeyi değiştirmez). Döner: ['ok'=>bool,'msg'=>string]. */
function bounce_test_connection(): array
{
    $c = bounce_cfg(); $box = new MailBox($c); $e = $box->open();
    if ($e !== null) return ['ok' => false, 'msg' => $e];
    $n = count($box->pending(5000)); $box->close();
    return ['ok' => true, 'msg' => $c['proto'] === 'pop3' ? __('Bağlantı başarılı. Posta kutusunda {n} ileti var.', ['n' => $n]) : __('Bağlantı başarılı. «{klasor}» klasöründe {n} okunmamış ileti var.', ['klasor' => $c['folder'], 'n' => $n])];
}
