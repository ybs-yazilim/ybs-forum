<?php
declare(strict_types=1);
/**
 * Özel profil alanları (XenForo "özel kullanıcı alanları"): kayıt formu, hesap sayfası, profil ve yönetim sayfalarında ortak işlevler.
 * Tablolar: user_fields (tanım), user_field_values (üye değerleri). Checkbox değeri JSON dizidir (["2","5"]).
 * Görünürlük (profilde kim görür): public = herkes · members = giriş yapmış üyeler · staff = yönetici/moderatör · private = üyenin kendisi + yönetim.
 */

/** Etkin alan tanımları (sıralı). $onlyRegister: yalnızca kayıt formunda sorulanlar. */
function user_fields(bool $onlyRegister = false): array
{
    static $all = null;
    if ($all === null) { try { $all = all('SELECT * FROM user_fields WHERE active=1 ORDER BY display_order,id'); } catch (Throwable) { $all = []; } }
    return $onlyRegister ? array_values(array_filter($all, fn($f) => (int)$f['on_register'] === 1)) : $all;
}
function field_choices(array $f): array { $c = json_decode((string)($f['choices'] ?? ''), true); return is_array($c) ? $c : []; }
/** Bir üyenin alan değerleri: [alan_no => ham değer]. */
function user_field_values(int $uid): array
{
    $o = []; foreach (all('SELECT field_id,value FROM user_field_values WHERE user_id=?', [$uid]) as $r) $o[(int)$r['field_id']] = (string)$r['value'];
    return $o;
}
/** Form girdisi (uf[ALAN_NO] / uf[ALAN_NO][]) → [alan_no => temiz değer]. Hatalar $err'e eklenir. $profile: hesap sayfası (üyenin değiştiremediği alanlar atlanır). */
function fields_collect(array $fields, array $in, array &$err, bool $profile = false): array
{
    $out = [];
    foreach ($fields as $f) {
        if ($profile && !(int)$f['editable']) continue;
        $id = (int)$f['id']; $label = (string)$f['title']; $raw = $in[$id] ?? ($f['type'] === 'checkbox' ? [] : ''); $val = '';
        switch ($f['type']) {
            case 'checkbox':
                $ch = field_choices($f); $sel = array_values(array_filter(array_map('strval', is_array($raw) ? $raw : []), fn($k) => isset($ch[$k])));
                $val = $sel ? (string)json_encode($sel, JSON_UNESCAPED_UNICODE) : '';
                break;
            case 'radio':
                $ch = field_choices($f); $val = is_string($raw) && isset($ch[$raw]) ? $raw : '';
                break;
            default:
                $val = is_string($raw) ? trim((string)preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', '', $raw)) : '';
                $max = (int)$f['max_length'] ?: 500;
                if (mb_strlen($val) > $max) { $err[] = __('«{ad}» en çok {n} karakter olabilir.', ['ad' => $label, 'n' => $max]); $val = ''; break; }
                if ($val !== '' && $f['type'] === 'number' && !preg_match('~^[0-9]+$~', $val)) { $err[] = __('«{ad}» yalnızca rakamlardan oluşmalı.', ['ad' => $label]); $val = ''; break; }
                if ($val !== '' && $f['type'] === 'url') {
                    $u = preg_match('~^https?://~i', $val) ? $val : 'https://' . $val;
                    if (!filter_var($u, FILTER_VALIDATE_URL) || !preg_match('~^https?://[^\s<>"\']+$~i', $u)) { $err[] = __('«{ad}» geçerli bir web adresi olmalı.', ['ad' => $label]); $val = ''; } else $val = $u;
                }
        }
        if ($val === '' && (int)$f['required']) $err[] = __('«{ad}» alanı zorunludur.', ['ad' => $label]);
        $out[$id] = $val;
    }
    return $out;
}
function user_fields_save(int $uid, array $vals): void
{
    foreach ($vals as $fid => $v) {
        if ((string)$v === '') q('DELETE FROM user_field_values WHERE user_id=? AND field_id=?', [$uid, (int)$fid]);
        else q('REPLACE INTO user_field_values (user_id,field_id,value) VALUES (?,?,?)', [$uid, (int)$fid, mb_substr((string)$v, 0, 2000)]);
    }
}
/** Form elemanı. $val: kayıtlı ham değer ya da hata sonrası formdan gelen girdi (dizi olabilir). */
function field_input_html(array $f, $val): string
{
    $id = (int)$f['id']; $n = 'uf[' . $id . ']'; $dom = 'uf' . $id; $req = (int)$f['required']; $type = (string)$f['type'];
    $o = '<label' . (in_array($type, ['text', 'number', 'url'], true) ? ' for="' . $dom . '"' : '') . '>' . e((string)$f['title']) . ($req ? ' <span style="color:#b3261e">*</span>' : '') . '</label>';
    if ($type === 'radio') {
        foreach (field_choices($f) as $k => $l) $o .= '<label class="chk-row"><input type="radio" name="' . $n . '" value="' . e((string)$k) . '"' . ((string)$val === (string)$k ? ' checked' : '') . '> ' . e((string)$l) . '</label>';
    } elseif ($type === 'checkbox') {
        $sel = is_array($val) ? array_map('strval', $val) : (is_array($j = json_decode((string)$val, true)) ? array_map('strval', $j) : []);
        foreach (field_choices($f) as $k => $l) $o .= '<label class="chk-row"><input type="checkbox" name="' . $n . '[]" value="' . e((string)$k) . '"' . (in_array((string)$k, $sel, true) ? ' checked' : '') . '> ' . e((string)$l) . '</label>';
    } else {
        $o .= '<input id="' . $dom . '" name="' . $n . '" type="text" value="' . e(is_string($val) ? $val : '') . '" maxlength="' . ((int)$f['max_length'] ?: 500) . '"' . ($req ? ' required' : '')
            . ($type === 'number' ? ' inputmode="numeric" pattern="[0-9]*"' : '') . ($type === 'url' ? ' placeholder="https://"' : '') . '>';
    }
    return $o . ((string)$f['description'] !== '' ? '<div class="hint">' . e((string)$f['description']) . '</div>' : '');
}
/** Değerin görünen (HTML'e güvenli) biçimi. */
function field_display(array $f, string $raw): string
{
    $ch = field_choices($f);
    if ($f['type'] === 'radio') return e((string)($ch[$raw] ?? $raw));
    if ($f['type'] === 'checkbox') { $sel = json_decode($raw, true); return e(implode(', ', array_map(fn($k) => (string)($ch[$k] ?? $k), is_array($sel) ? $sel : []))); }
    if ($f['type'] === 'url' && preg_match('~^https?://[^\s<>"\']+$~i', $raw)) return '<a href="' . e($raw) . '" rel="nofollow ugc noopener" target="_blank">' . e(mb_strimwidth(preg_replace('~^https?://~i', '', $raw), 0, 60, '…')) . '</a>';
    return e($raw);
}
/** Düz metin (CSV/yönetim özeti için). */
function field_text(array $f, string $raw): string { return html_entity_decode(strip_tags(field_display($f, $raw)), ENT_QUOTES, 'UTF-8'); }
/** Alan, bu izleyiciye (giriş yapmamışsa null) üyenin profilinde gösterilir mi? */
function field_can_view(array $f, ?array $viewer, int $ownerId): bool
{
    $staff = $viewer && (!empty($viewer['is_admin']) || !empty($viewer['is_mod']));
    return match ($f['visibility']) {
        'public' => true,
        'members' => $viewer !== null,
        'staff' => $staff,
        'private' => $staff || ($viewer && (int)$viewer['id'] === $ownerId),
        default => false,
    };
}
/** Profil sayfası için görünür alanlar: [[başlık, HTML değer], …]. */
function profile_field_rows(int $uid, ?array $viewer): array
{
    $vals = user_field_values($uid); $out = [];
    foreach (user_fields() as $f) { $v = $vals[(int)$f['id']] ?? ''; if ($v !== '' && field_can_view($f, $viewer, $uid)) $out[] = [(string)$f['title'], field_display($f, $v)]; }
    return $out;
}
