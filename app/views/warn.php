<?php
/**
 * Uyarı formu (XenForo'daki «Üye uyar» ekranı): tam sayfa ya da açılır pencere parçası. Davranış: public/assets/warn.js (olay delegasyonu — pencereye sonradan eklense de çalışır).
 * @var array $u @var ?array $p @var ?array $t @var array $defs @var array $v @var array $errors @var string $action @var bool $overlay @var bool $canDelete
 */
$ov = !empty($overlay); $name = e($u['username']); $sel = (int)$v['def'];
$units = ['days' => __e('Gün'), 'weeks' => __e('Hafta'), 'months' => __e('Ay'), 'years' => __e('Yıl')];       // seçenek metni HTML'e kaçışsız basılır: çeviri paketi güvenilmez veridir (GS-64)
$num = function (string $nm, int $val, int $min, int $max, bool $dis) {
    return '<span class="wf-num"><input type="number" class="wf-in" name="' . $nm . '" min="' . $min . '" max="' . $max . '" value="' . $val . '"' . ($dis ? ' disabled' : '') . ' inputmode="numeric">'
         . '<button type="button" class="wf-step" data-dir="up" aria-label="' . __e('Artır') . '"' . ($dis ? ' disabled' : '') . '>+</button><button type="button" class="wf-step" data-dir="down" aria-label="' . __e('Azalt') . '"' . ($dis ? ' disabled' : '') . '>−</button></span>';
};
$pOn = (bool)$v['points_enable']; $eOn = (bool)$v['expiry_enable']; $cOn = (bool)$v['start_conversation']; $act = (string)$v['content_action'];
if ($ov): ?><h2 class="modal-title"><?= __e('Üyeyi uyar: {ad}', ['ad' => $u['username']]) ?></h2>
<?php else: ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="/forums/"><?= __e('Forum') ?></a>
<?php if ($p): $nd = node_get((int)$t['node_id']); foreach ($nd ? array_merge(node_crumbs($nd), [$nd]) : [] as $c): ?><span class="sep">›</span><a href="<?= e(url_node($c)) ?>"><?= e($c['title']) ?></a><?php endforeach; ?>
<span class="sep">›</span><a href="<?= e(url_thread($t)) ?>"><?= e($t['title']) ?></a>
<?php else: ?><span class="sep">›</span><a href="<?= e(url_user($u)) ?>"><?= $name ?></a><?php endif; ?></div>
<h1 class="page"><?= __e('Üyeyi uyar: {ad}', ['ad' => $u['username']]) ?></h1>
<?php endif; ?>
<form method="post" action="<?= e($action) ?>" class="wf<?= $ov ? ' wf-ov' : '' ?>" data-warn data-ajax novalidate>
  <?= csrf_field() ?><?php if ($ov): ?><input type="hidden" name="_ov" value="1"><?php endif; ?>
  <div class="wf-err" role="alert" aria-live="assertive"<?= $errors ? '' : ' hidden' ?>><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div>
  <div class="wf-body">
    <div class="wf-row"><div class="wf-l"><?= __e('Üye') ?></div><div class="wf-c"><a href="<?= e(url_user($u)) ?>"><?= $name ?></a></div></div>
    <?php if ($p): ?><div class="wf-row"><div class="wf-l"><?= __e('İçerik') ?></div><div class="wf-c"><a href="<?= e(url_post((int)$p['id'])) ?>"><?= __e('Konu içindeki mesaj ‘{t}’', ['t' => $t['title']]) ?></a></div></div><?php endif; ?>

    <div class="wf-row"><div class="wf-l" id="wf-tl"><?= __e('Uyarı türü') ?></div><div class="wf-c" role="radiogroup" aria-labelledby="wf-tl">
      <?php foreach ($defs as $d): ?>
        <label class="wf-opt"><input type="radio" name="warning_definition_id" value="<?= (int)$d['id'] ?>" data-title="<?= e($d['title']) ?>" data-points="<?= (int)$d['points'] ?>" data-days="<?= (int)$d['expiry_days'] ?>" data-msg="<?= e($d['msg']) ?>"<?= $sel === (int)$d['id'] ? ' checked' : '' ?>><span><?= e($d['title']) ?></span></label>
      <?php endforeach; ?>
      <label class="wf-opt"><input type="radio" name="warning_definition_id" value="0"<?= $sel === 0 ? ' checked' : '' ?>><span><?= __e('Özel uyarı:') ?></span></label>
      <input type="text" class="wf-in wf-wide" name="custom_title" maxlength="200" value="<?= e($v['custom_title']) ?>" aria-label="<?= __e('Özel uyarı başlığı') ?>"<?= $sel === 0 ? '' : ' disabled' ?>>
    </div></div>

    <div class="wf-row"><div class="wf-l"><?= __e('Uyarı puanı') ?></div><div class="wf-c">
      <label class="wf-opt"><input type="checkbox" name="points_enable" value="1"<?= $pOn ? ' checked' : '' ?>><span><?= __e('Uyarı noktalarını uygula:') ?></span></label>
      <?= $num('points', max(0, (int)$v['points']), 0, 1000, !$pOn) ?>
    </div></div>

    <div class="wf-row"><div class="wf-l"><?= __e('Puan zaman aşımı') ?></div><div class="wf-c">
      <label class="wf-opt"><input type="checkbox" name="expiry_enable" value="1"<?= $eOn ? ' checked' : '' ?>><span><?= __e('Puan geçerlilik süresi:') ?></span></label>
      <div class="wf-inl"><?= $num('expiry_value', max(0, (int)$v['expiry_value']), 0, 9999, !$eOn) ?>
        <select name="expiry_unit" class="wf-in wf-sel" aria-label="<?= __e('Süre birimi') ?>"<?= $eOn ? '' : ' disabled' ?>><?php foreach ($units as $k => $l): ?><option value="<?= $k ?>"<?= $v['expiry_unit'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    </div></div>

    <div class="wf-row"><div class="wf-l"><label for="wf-notes"><?= __e('Notlar') ?></label></div><div class="wf-c">
      <textarea id="wf-notes" name="notes" class="wf-in wf-wide" rows="3"><?= e($v['notes']) ?></textarea>
      <div class="wf-hint"><?= __e('Bu notu yalnızca yöneticiler ve moderatörler görebilir.') ?></div>
    </div></div>

    <div class="wf-h"><?= __e('Üye bildirimi') ?></div>
    <div class="wf-row"><div class="wf-l"></div><div class="wf-c">
      <label class="wf-opt"><input type="checkbox" name="start_conversation" value="1"<?= $cOn ? ' checked' : '' ?>><span><?= __e('{ad} ile bir özel konuşma başlat', ['ad' => $u['username']]) ?></span></label>
      <div class="wf-conv" data-wf-conv<?= $cOn ? '' : ' hidden' ?>>
        <label class="wf-sub" for="wf-ct"><?= __e('Başlık') ?></label><input type="text" id="wf-ct" name="conversation_title" class="wf-in wf-wide" maxlength="150" value="<?= e($v['conv_title']) ?>"<?= $cOn ? '' : ' disabled' ?>>
        <label class="wf-sub" for="wf-cm"><?= __e('Mesaj') ?></label><textarea id="wf-cm" name="conversation_message" class="wf-in wf-wide" rows="9"<?= $cOn ? '' : ' disabled' ?>><?= e($v['conv_message']) ?></textarea>
        <label class="wf-opt"><input type="checkbox" name="open_invite" value="1"<?= $v['open_invite'] ? ' checked' : '' ?><?= $cOn ? '' : ' disabled' ?>><span><?= __e('{ad} kullanıcısının bu konuşmaya başkalarını davet etmesine izin ver', ['ad' => $u['username']]) ?></span></label>
        <label class="wf-opt"><input type="checkbox" name="conversation_locked" value="1"<?= $v['conv_locked'] ? ' checked' : '' ?><?= $cOn ? '' : ' disabled' ?>><span><?= __e('Konuşmayı kilitle (artık yanıt verilemez)') ?></span></label>
      </div>
    </div></div>

    <?php if ($p): ?>
    <div class="wf-h"><?= __e('İçerik eylemi') ?></div>
    <div class="wf-row"><div class="wf-l" id="wf-al"><?= __e('İçerik eylemi') ?></div><div class="wf-c" role="radiogroup" aria-labelledby="wf-al">
      <label class="wf-opt"><input type="radio" name="content_action" value=""<?= $act === '' ? ' checked' : '' ?>><span><?= __e('Hiçbir şey yapma') ?></span></label>
      <?php if ($canDelete): ?>
      <label class="wf-opt"><input type="radio" name="content_action" value="delete"<?= $act === 'delete' ? ' checked' : '' ?>><span><?= __e('İçeriği sil') ?></span></label>
      <div class="wf-hint wf-ind"><?= __e('Öğe moderatörlerce görüntülenebilir kalır ve daha sonra geri yüklenebilir.') ?></div>
      <input type="text" class="wf-in wf-wide wf-ind" name="delete_reason" maxlength="255" placeholder="<?= __e('Silme nedeni…') ?>" value="<?= e($v['delete_reason']) ?>" aria-label="<?= __e('Silme nedeni') ?>"<?= $act === 'delete' ? '' : ' disabled' ?>>
      <?php endif; ?>
      <label class="wf-opt"><input type="radio" name="content_action" value="public"<?= $act === 'public' ? ' checked' : '' ?>><span><?= __e('Herkese açık bir uyarı yayınla') ?></span></label>
      <div class="wf-hint wf-ind"><?= __e('Bu metin, uyarının uygulandığı içeriği görebilen herkese görünür.') ?></div>
      <input type="text" class="wf-in wf-wide wf-ind" name="public_warning" maxlength="255" placeholder="<?= __e('Genel hata metni…') ?>" value="<?= e($v['public_warning']) ?>" aria-label="<?= __e('Herkese açık uyarı metni') ?>"<?= $act === 'public' ? '' : ' disabled' ?>>
    </div></div>
    <?php endif; ?>
  </div>
  <div class="wf-foot"><button type="submit" class="btn wf-go"><?= __e('Uyar') ?></button><?php if (!$ov): ?><a class="wf-cancel" href="<?= e($p ? url_post((int)$p['id']) : url_user($u)) ?>"><?= __e('Vazgeç') ?></a><?php endif; ?></div>
</form>
