<?php
declare(strict_types=1);
/**
 * Ödüller (kupalar), ödül puanı, ünvan ve otomatik grup terfileri — XenForo'daki “kupalar” + “kullanıcı grubu terfileri” karşılığı.
 *  - Kupa ölçütleri VE ile birleşir: en az N mesaj ve/veya en az M tepki puanı. İkisi de 0 ise kupa otomatik verilmez.
 *  - Üyenin ödül puanı = kazandığı kupaların puanları toplamıdır; ünvan merdiveni (user_titles) bu puana bakar (core.php user_title_for).
 *  - Terfi kuralı sağlanınca üyeye EK grup eklenir (sonradan kaldırılmaz). Yönetici grubuna terfi içe aktarmada kapalı gelir.
 * Tetikleyiciler: mesaj sayısı değişince (recount_user) ve tepki alınca/geri alınınca (tepki rotası); toplu eşitleme Yönetim → Ödüller → «Yeniden hesapla».
 */

/** Tek üye: eksik kupaları verir, ödül puanını yeniden hesaplar, terfileri işletir. Döner: yeni kazanılan kupa sayısı. */
function rewards_check(int $uid): int
{
    try {
        $u = one('SELECT id,state,message_count,reaction_score,group_id,secondary_groups FROM users WHERE id=?', [$uid]);
        if (!$u || $u['state'] !== 'valid') return 0;
        $new = 0; $now = time();
        foreach (all('SELECT id FROM trophies WHERE (min_messages>0 OR min_reactions>0) AND min_messages<=? AND min_reactions<=? AND id NOT IN (SELECT trophy_id FROM user_trophies WHERE user_id=?)',
                     [$u['message_count'], $u['reaction_score'], $uid]) as $t) {
            q('INSERT IGNORE INTO user_trophies (user_id,trophy_id,awarded_at) VALUES (?,?,?)', [$uid, $t['id'], $now]); $new++;
        }
        $pts = (int)val('SELECT COALESCE(SUM(t.points),0) FROM user_trophies ut JOIN trophies t ON t.id=ut.trophy_id WHERE ut.user_id=?', [$uid]);
        q('UPDATE users SET trophy_points=? WHERE id=?', [$pts, $uid]);
        $have = array_values(array_filter(array_map('intval', explode(',', (string)$u['secondary_groups']))));
        $all = array_merge([(int)$u['group_id']], $have); $add = [];
        foreach (all('SELECT * FROM group_promotions WHERE active=1 ORDER BY id') as $p) {
            $gid = (int)$p['add_group_id'];
            if ($gid <= 0 || in_array($gid, $all, true) || (int)$u['message_count'] < (int)$p['min_messages'] || $pts < (int)$p['min_points']) continue;
            $need = array_filter(array_map('intval', explode(',', (string)$p['need_groups'])));
            if ($need && !array_intersect($need, $all)) continue;
            $add[] = $gid; $all[] = $gid;
        }
        if ($add) q('UPDATE users SET secondary_groups=? WHERE id=?', [implode(',', array_merge($have, $add)), $uid]);
        return $new;
    } catch (Throwable $e) { error_log('[forum] rewards_check: ' . $e->getMessage()); return 0; }
}

/** Tüm üyeler (toplu, SQL ile): eksik kupalar → ödül puanları → terfiler. Döner: [verilen kupa, puanı değişen üye, terfi alan üye]. */
function rewards_recalc_all(): array
{
    $now = time();
    $a = q("INSERT IGNORE INTO user_trophies (user_id,trophy_id,awarded_at)
            SELECT u.id, t.id, ? FROM users u JOIN trophies t ON (t.min_messages>0 OR t.min_reactions>0) AND u.message_count>=t.min_messages AND u.reaction_score>=t.min_reactions
            WHERE u.state='valid'", [$now])->rowCount();
    $b = q('UPDATE users u LEFT JOIN (SELECT ut.user_id, SUM(t.points) p FROM user_trophies ut JOIN trophies t ON t.id=ut.trophy_id GROUP BY ut.user_id) x ON x.user_id=u.id
            SET u.trophy_points=COALESCE(x.p,0) WHERE u.trophy_points<>COALESCE(x.p,0)')->rowCount();
    $c = 0;
    foreach (all('SELECT * FROM group_promotions WHERE active=1 ORDER BY id') as $p) {
        $gid = (int)$p['add_group_id']; if ($gid <= 0) continue;
        $w = ['group_id<>' . $gid, "NOT FIND_IN_SET($gid, secondary_groups)", 'message_count>=' . (int)$p['min_messages'], 'trophy_points>=' . (int)$p['min_points']];
        if ($p['need_valid']) $w[] = "state='valid'";
        $need = array_filter(array_map('intval', explode(',', (string)$p['need_groups'])));
        if ($need) { $any = []; foreach ($need as $n) $any[] = "group_id=$n OR FIND_IN_SET($n, secondary_groups)"; $w[] = '(' . implode(' OR ', $any) . ')'; }
        $c += q("UPDATE users SET secondary_groups=IF(secondary_groups='', '$gid', CONCAT(secondary_groups, ',$gid')) WHERE " . implode(' AND ', $w))->rowCount();
    }
    return [$a, $b, $c];
}

// Yönetim → Tepkiler'de bir tepkinin puanı değişince ya da bir tepki türü silinince üyelerin tepki puanı yeniden hesaplanır (routes_adm_icerik.php);
// ödül/ünvan/terfi o zaman güncellenir. Çok üye etkilendiyse toplu yol kullanılır. (Düşen puanda kazanılmış ödül geri alınmaz.)
if (function_exists('add_action')) add_action('reaction_scores_changed', function ($postIds, $userIds) {
    $u = array_values(array_unique(array_map('intval', (array)$userIds)));
    if (count($u) > 100) rewards_recalc_all(); else foreach ($u as $id) rewards_check($id);
});
