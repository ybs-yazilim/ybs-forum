<?php
declare(strict_types=1);
/**
 * DIŞ ENTEGRASYON API'Sİ v1 — uç noktalar (yönlendirme + kimlik doğrulama: bootstrap.php). Belge: docs/API.md
 *   GET  /api/v1/ping                      anahtarı doğrular (sürüm, zaman, kapsamlar)
 *   GET  /api/v1/members                   members:read      sayfalı üye listesi (e-posta members:email, özel alanlar members:profile ile)
 *   GET  /api/v1/members/{id}              members:read      tek üye
 *   GET  /api/v1/marketing/contacts        marketing:read    YALNIZ doğru adresler (rızalı, engelsiz, doğrulanmış)
 *   GET  /api/v1/changes                   members:read      artımlı eşitleme akışı (since_id'den devam)
 *   GET  /api/v1/suppressions              suppressions:read engel listesi (since + imleç)
 *   POST /api/v1/suppressions              suppressions:write engel listesine EKLE (kaldırma YOK)
 * Sayfalama imleç tabanlıdır (limit ≤ 500, next_cursor). Makine tarihleri ISO 8601 UTC («2026-11-25T14:03:00Z»).
 */

function api_ep_ping(array $k, array $sc, array $a): never
{
    $d = ['api' => 'ybs-forum', 'version' => API_VERSION, 'time' => api_iso(time()), 'forum' => ['title' => (string)setting('board_title'), 'url' => site_url()],
        'key' => ['id' => (int)$k['id'], 'name' => (string)$k['ad'], 'scopes' => $sc, 'expires_at' => api_iso((int)$k['bitis']), 'rate_limit_per_minute' => (int)$k['dakika_limiti']]];
    if (in_array('members:read', $sc, true)) $d['changes'] = ['latest_id' => api_changes_latest()];
    api_ok($d);
}

function api_ep_members(array $k, array $sc, array $a): never
{
    $limit = api_limit(); $after = api_cursor_id(api_qs('cursor')); $where = ['u.id>?']; $p = [$after];
    if (($st = api_qs('state')) !== null) {
        $in = []; $banned = false;
        foreach (array_unique(array_filter(array_map('trim', explode(',', $st)))) as $s) {
            if ($s === 'banned') $banned = true;
            elseif (in_array($s, ['valid', 'email_confirm', 'moderated', 'rejected', 'disabled'], true)) $in[] = $s;
            else api_err(400, 'invalid_parameter', __('«state» şunlardan biri (virgülle birden çok) olmalı: valid, email_confirm, moderated, rejected, disabled, banned.'), ['parameter' => 'state']);
        }
        $c = []; if ($in) $c[] = 'u.state IN (' . implode(',', array_fill(0, count($in), '?')) . ')'; if ($banned) $c[] = 'u.is_banned=1';
        if ($c) { $where[] = '(' . implode(' OR ', $c) . ')'; array_push($p, ...$in); }
    }
    if (($since = api_time_param('updated_since')) !== null) { api_scan_if_stale(); $where[] = 'st.changed_at>=?'; $p[] = $since; }
    $rows = all(api_user_select() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY u.id LIMIT ' . ($limit + 1), $p);
    $more = count($rows) > $limit; if ($more) array_pop($rows);
    api_ok(api_members_json($rows, $sc), ['next_cursor' => $more ? api_cursor_enc((string)$rows[count($rows) - 1]['id']) : null, 'has_more' => $more, 'count' => count($rows)]);
}

function api_ep_member(array $k, array $sc, array $a): never
{
    $r = one(api_user_select() . ' WHERE u.id=?', [(int)$a[0]]);
    if ($r === null) api_err(404, 'not_found', __('Üye bulunamadı.'));
    api_ok(api_members_json([$r], $sc)[0]);
}

function api_ep_contacts(array $k, array $sc, array $a): never
{
    $limit = api_limit(); $after = api_cursor_id(api_qs('cursor'));
    [$items, $last, $more] = api_contacts_fetch($after, $limit);
    api_ok($items, ['next_cursor' => $more ? api_cursor_enc((string)$last) : null, 'has_more' => $more, 'count' => count($items)]);
}

function api_ep_changes(array $k, array $sc, array $a): never
{
    $since = api_int_param('since_id', 0); $limit = api_limit();
    api_scan_if_stale();                                                                              // akış bayatsa tembel tarama (cron çalışmıyorsa da taze kalır)
    $floor = (int)api_cfg('api_changes_floor'); $latest = api_changes_latest();
    if ($since > 0 && $since < $floor) api_err(410, 'cursor_expired', __('Bu değişiklik numarası artık saklanmıyor; üye listesini baştan çekip yeniden başlayın.'), ['oldest_available_id' => $floor + 1, 'latest_id' => $latest]);
    if ($since > $latest) api_err(409, 'cursor_ahead', __('«since_id» sunucudaki son değişiklik numarasından büyük; üye listesini baştan çekip yeniden başlayın.'), ['latest_id' => $latest]);
    $rows = all('SELECT id,type,user_id,created_at FROM api_changes WHERE id>? ORDER BY id LIMIT ' . ($limit + 1), [$since]);
    $more = count($rows) > $limit; if ($more) array_pop($rows);
    $items = array_map(fn(array $r) => ['id' => (int)$r['id'], 'type' => (string)$r['type'], 'member_id' => (int)$r['user_id'], 'at' => api_iso((int)$r['created_at'])], $rows);
    api_ok($items, ['next_since_id' => $rows ? (int)$rows[count($rows) - 1]['id'] : $since, 'latest_id' => $latest, 'has_more' => $more, 'count' => count($items)]);
}

function api_ep_suppressions_get(array $k, array $sc, array $a): never
{
    $limit = api_limit(); $since = api_time_param('since'); $cur = api_cursor_dec(api_qs('cursor')); $w = []; $p = [];
    if ($since !== null) { $w[] = 'updated_at>=?'; $p[] = $since; }
    if ($cur !== null) {
        [$ts, $em] = array_pad(explode('|', $cur, 2), 2, '');
        if (!ctype_digit($ts) || strlen($ts) > 11 || $em === '') api_err(400, 'invalid_parameter', __('«cursor» geçersiz; yanıttaki next_cursor değerini olduğu gibi kullanın.'), ['parameter' => 'cursor']);
        $w[] = '(updated_at>? OR (updated_at=? AND email>?))'; array_push($p, (int)$ts, (int)$ts, $em);
    }
    $rows = all('SELECT email,reason,source,user_id,created_at,updated_at FROM mail_suppressions' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY updated_at, email LIMIT ' . ($limit + 1), $p);
    $more = count($rows) > $limit; if ($more) array_pop($rows);
    $withM = in_array('members:email', $sc, true);                                                    // üye numarası (adres↔üye eşleşmesi) yalnız members:email kapsamıyla
    $items = array_map(fn(array $r) => ['email' => (string)$r['email'], 'reason' => (string)$r['reason'], 'source' => (string)$r['source']] + ($withM ? ['member_id' => (int)$r['user_id'] > 0 ? (int)$r['user_id'] : null] : [])
        + ['created_at' => api_iso((int)$r['created_at']), 'updated_at' => api_iso((int)$r['updated_at'])], $rows);
    $last = $rows ? $rows[count($rows) - 1] : null;
    api_ok($items, ['next_cursor' => $more && $last ? api_cursor_enc((int)$last['updated_at'] . '|' . $last['email']) : null, 'has_more' => $more, 'count' => count($items)]);
}

function api_ep_suppressions_post(array $k, array $sc, array $a): never
{
    @set_time_limit(180); $b = api_body_json(); $items = $b['items'] ?? null;
    if (!is_array($items) || !array_is_list($items)) api_err(422, 'validation_failed', __('«items» bir dizi olmalı.'), ['parameter' => 'items']);
    if (count($items) > 500) api_err(422, 'too_many_items', __('Tek istekte en çok 500 kayıt gönderilebilir.'), ['parameter' => 'items', 'max' => 500]);
    $r = api_suppress_apply($items);
    mod_log('api_suppress', 'email', 0, 'key=' . (int)$k['id'] . ' added=' . $r['added'] . ' strengthened=' . $r['strengthened'] . ' unchanged=' . $r['unchanged'] . ' invalid=' . $r['invalid']);      // kişisel veri YOK
    api_ok($r);
}
