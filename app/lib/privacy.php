<?php
declare(strict_types=1);
/**
 * Gizlilik tercihleri (Hesap → Gizlilik): profil / profil mesajı / haber akışı / özel konuşma / kimlik görünürlüğü. Değerler `user_prefs` tablosunda (anahtar priv_*).
 * Düzeyler: everyone (tüm ziyaretçiler) · members (yalnız üyeler) · followed (sahibinin takip ettiği kullanıcılar) · none (hiç kimse).
 * Yönetici/moderatör her zaman erişir; üye kendi verisine her zaman erişir. Çevrimiçi durum / doğum günü gösterimi: show_online_status, show_current_activity, show_birthday, show_birth_year ('1'/'0').
 */
// Etiketler N_() ile «çevrilecek» işaretlidir (const içinde işlev çağrılamadığı için define()); EKRANA BASARKEN __() ile çevrilir → privacy_label($anahtar) · privacy_levels().
define('PRIVACY_KEYS', [                                 // anahtar => [form etiketi (Türkçe kaynak), varsayılan düzey]
    'priv_view_profile'       => [N_('Profil sayfanızdaki bilgileri kimler görebilir?'), 'everyone'],
    'priv_post_profile'       => [N_('Profil sayfanıza kimler mesaj yazabilir?'), 'members'],
    'priv_view_news_feed'     => [N_('Haber akışınızı kimler alabilir?'), 'everyone'],
    'priv_start_conversation' => [N_('Size kimler özel konuşma başlatabilir?'), 'members'],
    'priv_view_identities'    => [N_('İletişim bilgilerinizi (kimliğinizi) kimler görüntüleyebilir?'), 'members'],
]);
define('PRIVACY_LEVELS', ['everyone' => N_('Tüm ziyaretçiler'), 'members' => N_('Yalnız üyeler'), 'followed' => N_('Takip ettiğim kullanıcılar'), 'none' => N_('Hiç kimse')]);

/** Gizlilik anahtarının form etiketi, geçerli dilde. */
function privacy_label(string $key): string { return __(PRIVACY_KEYS[$key][0] ?? $key); }
/** Düzey seçenekleri, geçerli dilde: [kod => etiket] (açılır listeler için). */
function privacy_levels(): array { return array_map(fn($l) => __($l), PRIVACY_LEVELS); }

/** Üyenin bu gizlilik anahtarı için seçili düzeyi (geçersiz/yoksa varsayılan). */
function privacy_value(int $uid, string $key): string
{
    $d = PRIVACY_KEYS[$key][1] ?? 'members'; $v = user_pref($uid, $key, $d);
    return isset(PRIVACY_LEVELS[$v]) ? $v : $d;
}
/** $viewer (oturum açmış üye ya da null=ziyaretçi), $owner üyesinin $key ile korunan verisini görebilir / ona yazabilir mi? */
function privacy_allows(?array $viewer, array $owner, string $key): bool
{
    if ($viewer && ((int)$viewer['id'] === (int)$owner['id'] || !empty($viewer['is_admin']) || !empty($viewer['is_mod']))) return true;
    switch (privacy_value((int)$owner['id'], $key)) {
        case 'everyone': return true;
        case 'members': return (bool)$viewer;
        case 'followed': return $viewer && (bool)val('SELECT 1 FROM follows WHERE user_id=? AND follow_user_id=?', [$owner['id'], $viewer['id']]);
        default: return false;
    }
}
