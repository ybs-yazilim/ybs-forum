<?php
/**
 * Uyarı listesi (üyenin uyarıları; kendisi «Uyarılarınız» olarak görür) ve uyarı ayrıntısı (sayfa ya da açılır pencere parçası).
 * @var string $mode 'list'|'detail'  @var array $u  @var bool $staff @var bool $self  list: @var array $rows  detail: @var array $w @var bool $overlay
 */
$now = time();
$st = function (array $w) use ($now): array {          // [etiket, sınıf, açıklama]
    $e = (int)$w['expires_at'];
    if ($e === 0) return [__('Süresiz'), 'wb-on', __('Süresiz geçerli')];
    return $e > $now ? [__('Geçerli'), 'wb-on', __('Bitiş: {d}', ['d' => fdate($e)])] : [__('Süresi doldu'), 'wb-off', __('{d} tarihinde doldu', ['d' => fdate($e)])];
};
$contentLink = fn(array $w) => (int)$w['post_id'] ? '<a href="' . e(url_post((int)$w['post_id'])) . '">' . e($w['content_title'] !== '' ? $w['content_title'] : __('Mesaj')) . '</a>' : '<span class="hint">—</span>';
if ($mode === 'list'): ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="<?= e(url_user($u)) ?>"><?= e($u["username"]) ?></a></div>
<h1 class="page"><?= $self ? __e('Uyarılarınız') : __e('Uyarılar: {u}', ['u' => $u['username']]) ?></h1>
<?php if (!$rows): ?>
  <div class="card"><div class="card-b"><?= $self ? __e('Hiç uyarı almadınız.') : __e('Bu üye uyarılmadı.') ?></div></div>
<?php else: ?>
  <div class="hint" style="margin-bottom:10px"><?= __h('Geçerli uyarı puanı: {n}', ['n' => '<b>' . (int)$u['warning_points'] . '</b>']) ?></div>
  <div class="card"><div class="wl-wrap"><table class="wl">
    <thead><tr><th><?= __e('Uyarı') ?></th><th><?= __e('İçerik') ?></th><th><?= __e('Tarih') ?></th><th class="c"><?= __e('Puan') ?></th><th><?= __e('Geçerlilik') ?></th><?php if ($staff): ?><th><?= __e('Veren') ?></th><?php endif; ?><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $w): [$sl, $sc, $sd] = $st($w); ?>
      <tr>
        <td data-l="<?= __e('Uyarı') ?>"><b><?= e($w['title']) ?></b></td>
        <td data-l="<?= __e('İçerik') ?>"><?= $contentLink($w) ?></td>
        <td data-l="<?= __e('Tarih') ?>"><?= e(fdatetime((int)$w['created_at'])) ?></td>
        <td data-l="<?= __e('Puan') ?>" class="c"><?= (int)$w['points'] ?></td>
        <td data-l="<?= __e('Geçerlilik') ?>"><span class="wb <?= $sc ?>" title="<?= e($sd) ?>"><?= e($sl) ?></span></td>
        <?php if ($staff): ?><td data-l="<?= __e('Veren') ?>"><?= e($w['by_name'] ?? '—') ?></td><?php endif; ?>
        <td class="r"><a href="/warnings/<?= (int)$w['id'] ?>/" data-modal><?= __e('Ayrıntı') ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
<?php endif; ?>

<?php else: [$sl, $sc, $sd] = $st($w); $ov = !empty($overlay); ?>
<?php if ($ov): ?><h2 class="modal-title"><?= __e('Uyarı: {t}', ['t' => $w['title']]) ?></h2>
<?php else: ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><a href="<?= e(url_user($u)) ?>"><?= e($u["username"]) ?></a><span class="sep">›</span><a href="/members/<?= (int)$u["id"] ?>/warnings/"><?= __e('Uyarılar') ?></a></div>
<h1 class="page"><?= __e('Uyarı: {t}', ['t' => $w['title']]) ?></h1>
<?php endif; ?>
<div class="wf<?= $ov ? ' wf-ov' : '' ?> wf-detail">
  <div class="wf-body">
    <div class="wf-row"><div class="wf-l"><?= __e('Üye') ?></div><div class="wf-c"><a href="<?= e(url_user($u)) ?>"><?= e($u['username']) ?></a></div></div>
    <div class="wf-row"><div class="wf-l"><?= __e('Uyarı') ?></div><div class="wf-c"><b><?= e($w['title']) ?></b></div></div>
    <div class="wf-row"><div class="wf-l"><?= __e('İçerik') ?></div><div class="wf-c"><?= $contentLink($w) ?></div></div>
    <div class="wf-row"><div class="wf-l"><?= __e('Tarih') ?></div><div class="wf-c"><?= e(fdatetime((int)$w['created_at'])) ?></div></div>
    <?php if ($staff): ?><div class="wf-row"><div class="wf-l"><?= __e('Uyaran') ?></div><div class="wf-c"><?= e($w['by_name'] ?? '—') ?></div></div><?php endif; ?>
    <div class="wf-row"><div class="wf-l"><?= __e('Puan') ?></div><div class="wf-c"><?= (int)$w['points'] ?></div></div>
    <div class="wf-row"><div class="wf-l"><?= __e('Geçerlilik') ?></div><div class="wf-c"><span class="wb <?= $sc ?>"><?= e($sl) ?></span> <span class="hint"><?= e($sd) ?></span></div></div>
    <?php if ($staff && trim((string)$w['notes']) !== ''): ?><div class="wf-row"><div class="wf-l"><?= __e('Notlar') ?></div><div class="wf-c"><?= nl2br(e($w['notes'])) ?></div></div><?php endif; ?>
  </div>
  <?php if (is_mod()): ?>
  <div class="wf-foot">
    <?php if ((int)$w['expires_at'] === 0 || (int)$w['expires_at'] > $now): ?>
    <form method="post" action="/warnings/<?= (int)$w['id'] ?>/bitir/" data-ajax><?= csrf_field() ?><button class="btn ghost sm"><?= __e('Süresini hemen bitir') ?></button></form>
    <?php endif; ?>
    <form method="post" action="/warnings/<?= (int)$w['id'] ?>/sil/" data-ajax data-confirm="<?= __e('Bu uyarı silinsin mi? Puanı geri alınır ve herkese açık uyarı metni kalkar.') ?>"><?= csrf_field() ?><button class="btn danger sm"><?= __e('Uyarıyı sil') ?></button></form>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
