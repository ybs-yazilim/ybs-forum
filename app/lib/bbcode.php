<?php
declare(strict_types=1);
/**
 * BBCode → güvenli HTML (sıfırdan yazıldı).
 * Desteklenen: B I U S, URL, EMAIL, IMG, QUOTE, CODE/ICODE/PHP/HTML, LIST/*, SIZE, COLOR, FONT,
 * LEFT/CENTER/RIGHT, INDENT, SPOILER, MEDIA, ATTACH, HEADING, TABLE/TR/TD/TH, HR, USER.
 * Çıktı her zaman HTML'e kaçırılmıştır (XSS güvenli).
 */
final class BBCode
{
    private static array $attachCache = [];
    private static array $openMedia = ['youtube', 'vimeo', 'dailymotion'];

    /** @param array<int,array> $attachments bu mesaja bağlı ekler (id => satır) */
    public static function render(string $text, array $attachments = []): string
    {
        self::$attachCache = $attachments;
        $tokens = self::tokenize(str_replace(["\r\n", "\r"], "\n", $text));
        $tree = self::build($tokens);
        $html = self::nodes($tree, ['smilies' => true]);
        // satır sonları: bloklardan önce/sonra gereksiz <br> temizliği
        $html = preg_replace('~(</(?:blockquote|div|ul|ol|table|tr|pre|h[2-4])>)\s*<br>~', '$1', $html);
        $html = preg_replace('~<br>\s*(<(?:blockquote|div|ul|ol|table|pre|h[2-4])[ >])~', '$1', $html);
        return $html;
    }

    /** Düz metin özeti (arama, açıklama, bildirim için). */
    public static function plain(string $text, int $len = 200): string
    {
        // GÜVENLİK: kapanışı olmayan çok sayıda [img]/[quote]… açılışı, tembel (.*?) kalıplarda ikinci dereceden süre harcatırdı (60 KB'lık tek mesaj ≈ 1,4 sn × her liste satırı).
        // Çözüm: her etiket türü için yalnızca SON kapanıştan öncesinde arama yapılır (her açılışın ileride bir kapanışı vardır → doğrusal), girdi 60 KB ile sınırlanır.
        $t = substr($text, 0, 60000);
        foreach (['attach', 'media', 'img', 'quote'] as $tag) {
            $last = strripos($t, "[/$tag]"); if ($last === false) continue;
            $cut = $last + strlen($tag) + 3;
            $t = (string)preg_replace('~\[' . $tag . '[^\]]{0,200}\].*?\[/' . $tag . '\]~is', ' ', substr($t, 0, $cut)) . substr($t, $cut);
        }
        $t = (string)preg_replace('~\[/?[a-z*]{1,12}(?:=[^\]]{0,300})?(?:\s[^\]]{0,300})?\]~i', '', $t);
        $t = trim((string)preg_replace('~\s+~u', ' ', $t));
        return mb_strlen($t) > $len ? mb_substr($t, 0, $len - 1) . '…' : $t;
    }

    /**
     * [quote]…[/quote] bloklarını (iç içe olanlar dahil) DOĞRUSAL sürede çıkarır — alıntı yaparken `~\[quote[^\]]*\].*?\[/quote\]~is` gibi tembel kalıplar yerine kullanın
     * (kapanışsız çok sayıda [quote] içeren 60 KB'lık bir mesajda o kalıp ≈1,4 sn harcar; alıntı uçları bir istekte 10 mesaj işler → 14 sn işlemci = hizmet engelleme).
     * Dengesiz açılış/kapanışlar düz metin olarak kalır.
     */
    public static function stripQuotes(string $t): string
    {
        $t = substr($t, 0, 60000);
        if (!preg_match_all('~\[(/?)quote(?:=[^\]\n]{0,200})?\]~i', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return $t;
        $stack = []; $cut = [];
        foreach ($m as $x) {
            if ($x[1][0] === '') { $stack[] = $x[0][1]; continue; }
            if (!$stack) continue;
            $s = array_pop($stack);
            if (!$stack) $cut[] = [$s, $x[0][1] + strlen($x[0][0])];           // en dıştaki dengeli blok
        }
        if (!$cut) return $t;
        $o = ''; $p = 0; foreach ($cut as [$a, $b]) { $o .= substr($t, $p, $a - $p); $p = $b; }
        return $o . substr($t, $p);
    }

    // ------------------------------------------------------------ ayrıştırma
    private static function tokenize(string $s): array
    {
        $out = [];
        $re = '~\[(/?)([a-zA-Z*]{1,12})(?:=("[^"\]]*"|[^\]]*?)|\s+([^\]]*?))?\]~';
        $pos = 0;
        if (preg_match_all($re, $s, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            if (count($m) > self::MAX_TOKENS) $m = array_slice($m, 0, self::MAX_TOKENS);          // GÜVENLİK: aşırı etiket → fazlası düz metin sayılır (bellek/süre sınırı)
            foreach ($m as $x) {
                $off = $x[0][1];
                if ($off > $pos) $out[] = ['t', substr($s, $pos, $off - $pos)];
                $name = strtolower($x[2][0]);
                $close = $x[1][0] === '/';
                $arg = isset($x[3]) && $x[3][1] >= 0 ? trim($x[3][0], '"') : (isset($x[4]) && $x[4][1] >= 0 ? $x[4][0] : '');
                $out[] = [$close ? 'c' : 'o', $name, $arg, $x[0][0]];
                $pos = $off + strlen($x[0][0]);
            }
        }
        if ($pos < strlen($s)) $out[] = ['t', substr($s, $pos)];
        return $out;
    }

    private const KNOWN = ['b','i','u','s','url','email','img','quote','code','icode','php','html','list','*','size','color',
        'font','left','center','right','indent','spoiler','media','attach','heading','table','tr','td','th','hr','user','plain','ispoiler'];
    private const RAW = ['code','icode','php','html','plain'];
    /** GÜVENLİK: iç içe etiket derinliği. Derinlik sınırsızken 60 KB'lık tek mesaj (~20.000 ardışık [b]) PHP'yi ÇÖKERTİYORDU (segmentation fault: derin dizi/özyineleme) ve
     *  her sayfa görüntülemesinde yeniden çöktürdüğü için kalıcı hizmet engelleme yaratıyordu. Gerçek içerikte iç içe derinlik <15'tir (alıntı içinde alıntı…). Aşan açılışlar düz metin olur. */
    private const MAX_DEPTH = 40;
    /** GÜVENLİK: tek mesajda işlenecek en çok etiket (fazlası düz metin). */
    private const MAX_TOKENS = 8000;

    private static function build(array $tokens): array
    {
        $root = ['name' => '', 'arg' => '', 'kids' => []];
        $stack = [&$root];
        $i = 0; $n = count($tokens);
        while ($i < $n) {
            $tk = $tokens[$i];
            if ($tk[0] === 't') { $top = &$stack[count($stack) - 1]; $top['kids'][] = $tk[1]; unset($top); $i++; continue; }
            [$kind, $name, $arg, $rawTag] = $tk;
            if (!in_array($name, self::KNOWN, true)) {
                $top = &$stack[count($stack) - 1]; $top['kids'][] = $rawTag; unset($top); $i++; continue;
            }
            if ($kind === 'o') {
                if (in_array($name, self::RAW, true)) {      // içerik ham: kapanışa kadar topla
                    $buf = ''; $j = $i + 1; $found = false;
                    for (; $j < $n; $j++) {
                        if ($tokens[$j][0] === 'c' && $tokens[$j][1] === $name) { $found = true; break; }
                        $buf .= $tokens[$j][0] === 't' ? $tokens[$j][1] : $tokens[$j][3];
                    }
                    $node = ['name' => $name, 'arg' => $arg, 'kids' => [$buf], 'raw' => true];
                    $top = &$stack[count($stack) - 1]; $top['kids'][] = $node; unset($top);
                    $i = $found ? $j + 1 : $n; continue;
                }
                if ($name === 'hr') { $top = &$stack[count($stack) - 1]; $top['kids'][] = ['name' => 'hr', 'arg' => '', 'kids' => []]; unset($top); $i++; continue; }
                if ($name === '*') {                          // liste öğesi: önceki * 'ı kapat
                    $d = count($stack) - 1;
                    if ($stack[$d]['name'] === '*') { self::pop($stack); }
                }
                if (count($stack) > self::MAX_DEPTH) { $top = &$stack[count($stack) - 1]; $top['kids'][] = $rawTag; unset($top); $i++; continue; }      // aşırı derin yuva: düz metin
                $node = ['name' => $name, 'arg' => $arg, 'kids' => []];
                $stack[] = &$node; unset($node);
                $i++; continue;
            }
            // kapanış etiketi
            $found = -1;
            for ($d = count($stack) - 1; $d > 0; $d--) { if ($stack[$d]['name'] === $name) { $found = $d; break; } }
            if ($found > 0) { while (count($stack) - 1 >= $found) self::pop($stack); }
            else { $top = &$stack[count($stack) - 1]; $top['kids'][] = $tk[3]; unset($top); }
            $i++;
        }
        while (count($stack) > 1) self::pop($stack);
        return $root['kids'];
    }

    private static function pop(array &$stack): void
    {
        $node = array_pop($stack);
        $top = &$stack[count($stack) - 1];
        $top['kids'][] = $node;
    }

    // ------------------------------------------------------------ üretim
    private static function nodes(array $kids, array $ctx): string
    {
        $o = '';
        foreach ($kids as $k) $o .= is_string($k) ? self::text($k, $ctx) : self::tag($k, $ctx);
        return $o;
    }

    private static function text(string $t, array $ctx): string
    {
        $t = e(filter_bad_words($t));
        // çıplak bağlantıları otomatik bağla
        $t = preg_replace_callback('~(?<![">=\w])(https?://[^\s<\]]+)~i', function ($m) {
            $u = html_entity_decode($m[1], ENT_QUOTES); $trail = '';
            while ($u !== '' && strpos('.,;:!?)', substr($u, -1)) !== false) { $trail = substr($u, -1) . $trail; $u = substr($u, 0, -1); }
            return '<a href="' . e($u) . '" rel="' . self::rel() . '" target="_blank">' . e(mb_strimwidth($u, 0, 70, '…')) . '</a>' . e($trail);
        }, $t);
        if (!empty($ctx['smilies']) && setting('smilies_enabled', '1') === '1') $t = self::smilies($t);
        return str_replace("\n", '<br>', $t);
    }

    private static function smilies(string $html): string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            try { foreach (all('SELECT code,emoji FROM smilies') as $r) $map[e($r['code'])] = e($r['emoji']); } catch (Throwable) {}      // GÜVENLİK: emoji de kaçırılır (yönetim formu < > & " ' reddeder; içe aktarılan/elle yazılan satır HTML taşıyamaz)
        }
        if (!$map) return $html;
        // yalnızca etiket dışı metinde değiştir
        $parts = preg_split('~(<[^>]+>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $p) {
            if ($i % 2 === 0) $parts[$i] = preg_replace_callback('~(?<=^|\s)(\S+)(?=$|\s)~u',
                fn($m) => $map[$m[1]] ?? $m[1], $p);
        }
        return implode('', $parts);
    }

    private static function rel(): string { return setting('link_nofollow', '1') === '1' ? 'nofollow ugc noopener' : 'ugc noopener'; }

    private static function safeUrl(string $u): string
    {
        // GÜVENLİK: önce kaçışlar çözülür, denetim karakterleri (sekme/satır sonu: tarayıcı bunları adresten atar) ve ters eğik çizgi atılır/reddedilir; SONRA şema beyaz listesiyle denetlenir.
        $u = str_replace(' ', '%20', (string)preg_replace('~[\x00-\x1f\x7f]+~', '', trim(html_entity_decode($u, ENT_QUOTES))));
        if ($u === '' || str_contains($u, '\\') || strlen($u) > 2000) return '';
        if (preg_match('~^(https?://|mailto:|/)~i', $u)) return $u;
        if (preg_match('~^[\w.-]+\.[a-z]{2,}(/|$)~i', $u)) return 'http://' . $u;
        return '';
    }

    private static function plainText(array $kids): string
    {
        $s = '';
        foreach ($kids as $k) $s .= is_string($k) ? $k : self::plainText($k['kids']);
        return $s;
    }

    private static function tag(array $n, array $ctx): string
    {
        $name = $n['name']; $arg = trim((string)$n['arg']); $kids = $n['kids'];
        $inner = fn() => self::nodes($kids, $ctx);
        switch ($name) {
            case 'b': return '<strong>' . $inner() . '</strong>';
            case 'i': return '<em>' . $inner() . '</em>';
            case 'u': return '<u>' . $inner() . '</u>';
            case 's': return '<s>' . $inner() . '</s>';
            case 'plain': return e(self::plainText($kids));
            case 'hr': return '<hr>';
            case 'left': case 'center': case 'right': return '<div class="al-' . $name . '">' . $inner() . '</div>';
            case 'indent': return '<div class="indent" style="margin-left:' . (24 * max(1, min(5, (int)$arg ?: 1))) . 'px">' . $inner() . '</div>';
            case 'heading': return '<h' . ($h = in_array($arg, ['1','2','3']) ? (int)$arg + 1 : 3) . '>' . $inner() . "</h$h>";
            case 'size':
                $s = (int)$arg; $px = [1 => 11, 2 => 13, 3 => 15, 4 => 18, 5 => 22, 6 => 26, 7 => 32];
                return '<span style="font-size:' . ($px[$s] ?? 15) . 'px">' . $inner() . '</span>';
            case 'color':
                if (preg_match('~^(#[0-9a-f]{3,8}|[a-z]{3,20}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*[\d.]+\s*)?\))$~i', $arg))
                    return '<span style="color:' . e($arg) . '">' . $inner() . '</span>';
                return $inner();
            case 'font':
                if (preg_match('~^[\w \-]{2,40}$~u', $arg)) return '<span style="font-family:' . e($arg) . ',sans-serif">' . $inner() . '</span>';
                return $inner();
            case 'url':
                $href = self::safeUrl($arg !== '' ? $arg : self::plainText($kids));
                $label = $inner() ?: e($href);
                if ($href === '') return $label;
                return '<a href="' . e($href) . '" rel="' . self::rel() . '" target="_blank">' . $label . '</a>';
            case 'email':
                $mail = $arg !== '' ? $arg : self::plainText($kids);
                if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) return $inner();
                return '<a href="mailto:' . e($mail) . '">' . $inner() . '</a>';
            case 'img':
                if (setting('allow_img_tags', '1') !== '1') return e(self::plainText($kids));
                $src = self::safeUrl(self::plainText($kids));
                // GÜVENLİK: dış resim yalnızca http(s); site içi yol YALNIZCA resim/dosya klasörlerinden olabilir (yoksa [img]/cikis/… gibi yan etkili GET adresleri her görüntüleyene istek attırırdı)
                if (!preg_match('~^(?:https?://|/(?:assets|attachments|avatar|eklenti-dosya)/)~i', $src)) return e(self::plainText($kids));
                return '<img class="bb-img" src="' . e($src) . '" alt="" loading="lazy" referrerpolicy="no-referrer">';
            case 'code': case 'php': case 'html':
                return '<pre class="bb-code"><code>' . e((string)($kids[0] ?? '')) . '</code></pre>';
            case 'icode': return '<code class="bb-icode">' . e((string)($kids[0] ?? '')) . '</code>';
            case 'list':
                $tag = ($arg !== '' && $arg !== '0') ? 'ol' : 'ul';
                $items = ''; $cur = null;
                foreach ($kids as $k) {
                    if (is_array($k) && $k['name'] === '*') { $items .= '<li>' . trim(self::nodes($k['kids'], $ctx)) . '</li>'; $cur = 1; }
                    elseif (is_string($k) && trim($k) === '') continue;
                    elseif ($cur === null) $items .= '<li>' . self::nodes([$k], $ctx) . '</li>';
                    else $items .= self::nodes([$k], $ctx);
                }
                return "<$tag class=\"bb-list\">$items</$tag>";
            case '*': return '<li>' . self::nodes($kids, $ctx) . '</li>';
            case 'quote': {
                $who = ''; $pid = 0;
                if ($arg !== '') {
                    $parts = array_map('trim', explode(',', $arg));
                    $who = $parts[0];
                    foreach ($parts as $p) if (preg_match('~^post:\s*(\d+)~i', $p, $mm)) $pid = (int)$mm[1];
                }
                $head = $who !== '' ? '<div class="bq-head">' . ($pid ? '<a href="' . url_post($pid) . '">' . __e('{uye} yazdı:', ['uye' => $who]) . '</a>' : __e('{uye} yazdı:', ['uye' => $who])) . '</div>' : '';
                return '<blockquote class="bb-quote">' . $head . '<div class="bq-body">' . self::nodes($kids, ['smilies' => true]) . '</div></blockquote>';
            }
            case 'spoiler': case 'ispoiler':
                $t = $arg !== '' ? e($arg) : __e('Gizli içerik');
                return '<details class="bb-spoiler"><summary>' . $t . '</summary><div>' . $inner() . '</div></details>';
            case 'media': {
                $site = strtolower($arg); $id = trim(self::plainText($kids));
                if ($site === 'youtube' && preg_match('~^[\w-]{6,20}$~', $id))
                    return '<div class="embed"><iframe src="https://www.youtube-nocookie.com/embed/' . e($id) . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
                if ($site === 'vimeo' && preg_match('~^\d{4,12}$~', $id))
                    return '<div class="embed"><iframe src="https://player.vimeo.com/video/' . e($id) . '" loading="lazy" allowfullscreen></iframe></div>';
                if ($site === 'dailymotion' && preg_match('~^[\w]{4,16}$~', $id))
                    return '<div class="embed"><iframe src="https://www.dailymotion.com/embed/video/' . e($id) . '" loading="lazy" allowfullscreen></iframe></div>';
                $href = self::safeUrl($id);
                return $href ? '<a href="' . e($href) . '" rel="' . self::rel() . '" target="_blank">' . e($href) . '</a>' : e($id);
            }
            case 'attach': {
                $aid = (int)self::plainText($kids);
                $a = self::$attachCache[$aid] ?? null;
                if (!$a) return '<span class="attach-missing">' . __e('[ek bulunamadı]') . '</span>';
                if (str_starts_with($a['mime'], 'image/')) return attach_image_link($aid, $a);          // resim: galeri penceresinde açılır
                return attach_file_link($aid, $a);                                                         // belge: üye indirir, misafire giriş/kayıt bağlantısı
            }
            case 'user': return '<a href="/members/' . (int)$arg . '/" class="mention">@' . $inner() . '</a>';
            case 'table': return '<div class="tbl-wrap"><table class="bb-table">' . $inner() . '</table></div>';
            case 'tr': return '<tr>' . $inner() . '</tr>';
            case 'td': return '<td>' . $inner() . '</td>';
            case 'th': return '<th>' . $inner() . '</th>';
        }
        return $inner();
    }
}
