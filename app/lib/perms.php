<?php
declare(strict_types=1);
/**
 * İzin sistemi: kullanıcı grubuna göre yetkiler. Yönetici her şeye yetkilidir.
 * groups_.perms alanında JSON {"izin": 1|0} saklanır; tanımsız izin için varsayılan kullanılır.
 */
/**
 * Moderasyon araçları: yönetim paneline/üye bilgilerine (e-posta, telefon…) erişim VERMEDEN tek tek verilen yetkiler.
 * Varsayılan olarak yönetici grubunda ve «Moderatör» grubunda açıktır (eski forumdaki «Moderatör» grubunun sabitleme / onay / uyarı yetkisi);
 * moderatör işaretli (users.is_mod) üyeler zaten tüm araçlara sahiptir. Tam moderasyon (silme, kilitleme, taşıma, yasaklama, üye yönetimi) yalnızca is_mod/is_admin.
 */
const MOD_PERMS = ['mod_stick', 'mod_approve', 'mod_warn'];
function perm_defs(): array
{
    // Etiketler çalışma anında çevrilir: yönetimdeki izin tablosu doğrudan çevrilmiş metni alır. can() → perm_default() bu işlevi sık çağırdığı için dil başına BİR kez kurulur
    // (kanca süzgeçleri yine her çağrıda uygulanır: eklentiler sonradan izin ekleyebilir).
    static $memo = []; $lc = lang_code();
    $p = $memo[$lc] ??= [
        __('Görüntüleme') => [
            'view_forums' => __('Forumları ve konuları görüntüle'), 'view_members' => __('Üye listesi ve profilleri görüntüle'),
            'view_attachments' => __('Ekleri indir'), 'search' => __('Arama yap'),
        ],
        __('Yazma') => [
            'post_thread' => __('Yeni konu aç'), 'reply' => __('Konulara yanıt yaz'), 'create_poll' => __('Anket oluştur'), 'vote_poll' => __('Anketlere oy ver'),
            'upload' => __('Dosya yükle'), 'edit_own' => __('Kendi mesajını düzenle'), 'delete_own' => __('Kendi mesajını sil'), 'use_signature' => __('İmza kullan'),
            'no_flood' => __('Mesaj hız sınırından (flood) muaf'), 'post_links' => __('Mesajlarda bağlantı paylaş'), 'no_moderation' => __('Mesajları onaysız yayınla'),
        ],
        __('Etkileşim') => [
            'react' => __('Tepki ver'), 'send_pm' => __('Özel mesaj gönder'), 'report' => __('Mesaj bildir'), 'bookmark' => __('Yer imi ekle'), 'follow' => __('Üyeleri takip et'),
            'profile_post' => __('Profil duvarına yaz'),
        ],
        __('Moderasyon araçları (yönetim paneline erişim vermez)') => [
            'mod_stick' => __('Konuları sabitle / sabitlemeyi kaldır'), 'mod_approve' => __('Onay bekleyen konu ve mesajları gör, onayla / sil'), 'mod_warn' => __('Üyeleri uyar ve verilmiş uyarıları gör'),
        ],
    ];
    return apply_filters('perm_defs', $p);
}
/** Gruba göre varsayılan: 1=Misafir, 2=Üye, 3=Yönetici, 4=Moderatör, 5=Özel üye */
function perm_default(int $gid, string $perm): bool
{
    if (in_array($perm, MOD_PERMS, true)) return $gid === 3 || $gid === 4;       // yönetici + «Moderatör» grubu; «Özel üye» ve «Üye» DEĞİL
    $guest = ['view_forums', 'view_members', 'view_attachments', 'search'];
    if ($gid === 1) return in_array($perm, $guest, true);
    if ($gid === 3) return true;
    $all = [];
    foreach (perm_defs() as $g) foreach (array_keys($g) as $k) $all[] = $k;
    $member = array_values(array_diff($all, ['no_flood', 'no_moderation']));
    if ($gid === 4) return true;
    if ($gid === 5) return true;
    return in_array($perm, $member, true);
}
function group_perms(int $gid): array
{
    static $cache = [];
    if (!isset($cache[$gid])) { $r = one('SELECT perms FROM groups_ WHERE id=?', [$gid]); $cache[$gid] = $r && $r['perms'] ? (json_decode($r['perms'], true) ?: []) : []; }
    return $cache[$gid];
}
function can(string $perm, ?array $user = null): bool
{
    $u = $user ?? me();
    if ($u && ($u['is_admin'])) return true;
    $gids = $u ? array_merge([(int)$u['group_id']], array_filter(array_map('intval', explode(',', (string)$u['secondary_groups'])))) : [1];
    foreach ($gids as $gid) {
        $ov = group_perms($gid);
        if (array_key_exists($perm, $ov)) { if ((int)$ov[$perm] === 1) return true; continue; }
        if (perm_default($gid, $perm)) return true;
    }
    return false;
}
function require_perm(string $perm): void
{
    if (can($perm)) return;
    if (!me()) { flash(__('Bu işlem için giriş yapmalısınız.'), 'err'); redirect('/giris/?git=' . urlencode($_SERVER['REQUEST_URI'] ?? '/')); }
    http_response_code(403); render('error', ['code' => 403, 'msg' => __('Hesabınızın bu işlem için izni yok.')]); exit;
}

/** Moderasyon aracı yetkisi: moderatör/yönetici işaretliyse ya da grubuna bu izin verilmişse. */
function mod_can(string $cap): bool { return is_mod() || can($cap); }
function require_mod_cap(string $cap): array { $u = require_login(); if (!mod_can($cap)) forbid(); return $u; }
