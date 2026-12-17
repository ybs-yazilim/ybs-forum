<?php
declare(strict_types=1);
/**
 * Temiz kurulum için varsayılan veriler (kurulum sihirbazı app/install/kurulum.php ve tools/kur_cli.php çağırır).
 * Hiçbir firmaya/siteye özgü içerik YOKTUR: gruplar, tepkiler, ifadeler, ünvan merdiveni + ödüller, uyarı türleri, konu önekleri, örnek forum yapısı.
 * Çağrıdan önce db/schema.sql uygulanmış ve veritabanı boş olmalıdır; yönetici hesabı kurulum tarafından ayrıca eklenir ($o['admin_id'] verilirse karşılama konusu onun adına yazılır).
 * ÇOK DİLLİ: $o['lang'] (tr|en, varsayılan tr) ile tohum metinleri o dilde üretilir — metinler __() ile yazılır ve __in($dil, …) içinde çözülür; İngilizce karşılıklar lang/en/tohum.json'dadır.
 */
if (!function_exists('__in')) require_once dirname(__DIR__) . '/app/lib/i18n.php';

function ybs_seed_defaults(PDO $db, array $o = []): void
{
    $lang = (string)($o['lang'] ?? LANG_BASE);
    __in($lang, function () use ($db, $o): void {
        $now = time(); $site = (string)($o['site_title'] ?? 'Forum');
        $ins = fn(string $sql, array $rows) => array_map(fn($r) => $db->prepare($sql)->execute($r), $rows);

        // ---- gruplar (izinler boş = varsayılan izinler; yönetim → Gruplar ve izinler'den değişir)
        $ins('REPLACE INTO groups_ (id,title,user_title,css_class,priority,perms,banner_text,banner_style) VALUES (?,?,?,?,?,NULL,?,?)', [
            [1, __('Kayıtlı Olmayan Kullanıcı'), __('Misafir'), '', 0, __('Misafir'), 'accent'],
            [2, __('Üye'), '', '', 1, __('Üye'), 'yellow'],
            [3, __('Yönetici'), '', 'grp-admin', 1000000, __('Yönetici'), 'red'],
            [4, __('Moderatör'), '', 'grp-mod', 90000, __('Moderatör'), 'olive'],
            [5, __('Özel Üye'), '', 'grp-vip', 0, 'VIP', 'blue'],
        ]);
        // ---- tepkiler
        $ins('REPLACE INTO reaction_types (id,title,emoji,score,display_order) VALUES (?,?,?,?,?)', [
            [1, __('Beğen'), '👍', 1, 1], [2, __('Sevdim'), '❤️', 1, 2], [3, __('Haha'), '😆', 1, 3], [4, __('Vay'), '😮', 0, 4], [5, __('Üzgün'), '😢', 0, 5], [6, __('Kızgın'), '😡', 0, 6],
        ]);
        // ---- ifadeler (kod → emoji)
        $ins('REPLACE INTO smilies (title,code,emoji) VALUES (?,?,?)', [
            [__('Gülümseme'), ':)', '🙂'], [__('Üzgün'), ':(', '🙁'], [__('Göz kırpma'), ';)', '😉'], [__('Dil çıkarma'), ':P', '😛'], [__('Şaşkın'), ':o', '😮'], [__('Kahkaha'), ':D', '😀'], [__('Kalp'), '<3', '❤️'],
            [__('Tamam'), ':ok:', '👌'], [__('Gülümseme'), ':-)', '🙂'], [__('Gülümseme'), '(:', '🙂'], [__('Kızgın'), ':mad:', '😠'], [__('Kızgın'), '>:(', '😠'], [__('Kızgın'), ':@', '😠'],
            [__('Kafası karışık'), ':confused:', '😕'], [__('Havalı'), ':cool:', '😎'], [__('Havalı'), '8-)', '😎'], [__('Dil çıkarma'), ':-p', '😛'], [__('Şaşkın'), ':eek:', '😮'], [__('Eyvah'), ':oops:', '😳'],
            [__('Gözlerini deviriyor'), ':rolleyes:', '🙄'], [__('Şaşkın bakış'), 'o_O', '🤨'], [__('Şaşkın bakış'), 'o.O', '🤨'],
        ]);
        // ---- konu önekleri
        $ins('REPLACE INTO prefixes (id,title,css_class,display_order) VALUES (?,?,?,?)', [[1, __('Duyuru'), 'accent', 1], [2, __('Önemli'), 'yellow', 2], [3, __('Soru'), 'blue', 3], [4, __('Çözüldü'), 'green', 4]]);
        // ---- ödüller (ölçütler VE ile birleşir) ve ünvan merdiveni: eşikler ödüllerin birikimli puanlarıdır (1, 6, 21, 41, 81, 161, 311)
        $msgs = fn(int $n): string => __n('En az {n} mesaj', 'En az {n} mesaj', $n);
        $both = fn(int $n, int $r): string => __n('En az {n} mesaj ve {r} tepki puanı', 'En az {n} mesaj ve {r} tepki puanı', $n, ['r' => $r]);
        $ins('INSERT INTO trophies (title,description,points,min_messages,min_reactions,display_order) VALUES (?,?,?,?,?,?)', [
            [__('İlk Adım'), $msgs(1), 1, 1, 0, 1], [__('Aktif Katılımcı'), $msgs(10), 5, 10, 0, 10], [__('Düzenli Üye'), $msgs(50), 15, 50, 0, 20],
            [__('Beğenilen Üye'), $both(20, 10), 20, 20, 10, 30], [__('Deneyimli Üye'), $both(100, 25), 40, 100, 25, 40],
            [__('Forum Uzmanı'), $both(250, 75), 80, 250, 75, 50], [__('Forum Efsanesi'), $both(500, 150), 150, 500, 150, 60],
        ]);
        $ins('REPLACE INTO user_titles (min_points,title) VALUES (?,?)', [[1, __('Yeni Üye')], [6, __('Aktif Üye')], [21, __('Düzenli Üye')], [41, __('Beğenilen Üye')], [81, __('Deneyimli Üye')], [161, __('Uzman')], [311, __('Efsane')]]);
        // ---- uyarı türleri (mesaj şablonlarında {name} {title} {url} üyeye/mesaja göre doldurulur: bunlar çeviride AYNEN kalır)
        $sig = "\n\n" . __('Anlayışınız için teşekkür ederiz.') . "\n" . __('{site} Yönetim Ekibi', ['site' => $site]);
        $ins('INSERT INTO warning_types (title,points,expiry_days,message,display_order) VALUES (?,?,?,?,?)', [
            [__('Uygunsuz içerik'), 1, 30, __("{name},\n\nMesajınız ([url={url}]{title}[/url]) forum kurallarına uygun değil. Lütfen paylaşım yaparken kurallarımızı göz önünde bulundurun.") . $sig, 1],
            [__('Spam / reklam'), 2, 60, __("{name},\n\nMesajınız ([url={url}]{title}[/url]) izinsiz reklam ya da spam içeriyor. Bu tür paylaşımlar kurallarımıza aykırıdır.") . $sig, 2],
            [__('Uygunsuz dil'), 1, 30, __("{name},\n\nMesajınız ([url={url}]{title}[/url]) uygunsuz dil içeriyor. Lütfen diğer üyelere saygılı bir dille yazın.") . $sig, 3],
            [__('Telif hakkı ihlali'), 3, 90, __("{name},\n\nMesajınız ([url={url}]{title}[/url]) telif hakkıyla korunan içeriği izinsiz paylaşıyor. Bu içerik kaldırılmış olabilir.") . $sig, 4],
        ]);
        // ---- örnek forum yapısı + karşılama konusu
        if (($o['sample'] ?? true) !== false) {
            $ins('INSERT INTO nodes (id,parent_id,type,title,description,display_order,allow_posting) VALUES (?,?,?,?,?,?,?)', [
                [1, 0, 'category', __('Genel'), __('Genel konular'), 1, 1],
                [2, 1, 'forum', __('Duyurular'), __('Site duyuruları ve haberler.'), 1, 1],
                [3, 1, 'forum', __('Genel Sohbet'), __('Her konuda sohbet edebileceğiniz bölüm.'), 2, 1],
                [4, 1, 'forum', __('Soru ve Yardım'), __('Sorularınızı sorun, birbirinize yardım edin.'), 3, 1],
            ]);
            $aid = (int)($o['admin_id'] ?? 0); $aname = (string)($o['admin_name'] ?? '');
            if ($aid > 0) {
                $title = __('Foruma hoş geldiniz!');
                $li = fn(string $t): string => '[*]' . $t . "\n";
                $msg = __('{site} forumuna hoş geldiniz!', ['site' => '[B]' . $site . '[/B]']) . "\n\n"
                    . __('Bu bir örnek konudur; yönetim panelinden ({baglanti}) forumları, izinleri, görünümü ve e-posta ayarlarını düzenleyebilir, bu konuyu silebilirsiniz.', ['baglanti' => '[URL=/yonetim/]' . __('Yönetim') . '[/URL]']) . "\n\n"
                    . '[HEADING=3]' . __('İlk adımlar') . "[/HEADING]\n[LIST]\n"
                    . $li(__('Yönetim → Ayarlar → E-posta bölümünden SMTP bilgilerinizi girin (bildirimler ve parola sıfırlama için).'))
                    . $li(__('Yönetim → Forumlar bölümünden kendi forum yapınızı oluşturun.'))
                    . $li(__('Yönetim → Sayfalar bölümünden şartlar ve gizlilik metinlerini kendi bilgilerinize göre düzenleyin.'))
                    . $li(__('Yönetim → Diller bölümünden forumun dilini seçin ya da yeni bir dil paketi yükleyin.'))
                    . $li(__('Sunucuda cron görevlerini tanımlayın (kurulum sonu ekranında yazar).'))
                    . "[/LIST]\n\n" . __('Keyifli kullanımlar!');
                $db->prepare("INSERT INTO threads (node_id,title,user_id,username,created_at,reply_count,state,last_post_at,last_user_id,last_username) VALUES (2,?,?,?,?,0,'visible',?,?,?)")->execute([$title, $aid, $aname, $now, $now, $aid, $aname]);
                $tid = (int)$db->lastInsertId();
                $db->prepare("INSERT INTO posts (thread_id,user_id,username,created_at,message,position,state) VALUES (?,?,?,?,?,0,'visible')")->execute([$tid, $aid, $aname, $now, $msg]);
                $pid = (int)$db->lastInsertId();
                $db->prepare('UPDATE threads SET first_post_id=?, last_post_id=? WHERE id=?')->execute([$pid, $pid, $tid]);
                $db->prepare('UPDATE nodes SET thread_count=1, post_count=1, last_post_id=?, last_thread_id=?, last_thread_title=?, last_post_at=?, last_user_id=?, last_username=? WHERE id=2')->execute([$pid, $tid, $title, $now, $aid, $aname]);
                $db->prepare('UPDATE users SET message_count=1 WHERE id=?')->execute([$aid]);
            }
        }
    });
}
