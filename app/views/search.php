<?php
/**
 * Gelişmiş arama (XenForo «Ara»): sekmeler + form + sonuç listesi. Veri/kurallar: app/arama/sorgu.php, rota: app/routes_x_arama.php, davranış: public/assets/arama.js.
 * @var array $c ölçütler  @var ?array $res sonuçlar (görünüm modelleri; null = form)  @var ?array $pg  @var int $total  @var bool $capped  @var int $ms  @var bool $timeout  @var bool $modify
 */
$tabs = ['post' => N_('Her şeyi ara'), 'thread' => N_('Konuları ara'), 'profile' => N_('Profil mesajlarında ara')];
$isRes = $res !== null && !$modify;
$t = $c['t']; $mod = is_mod();
$tabUrl = fn(string $k) => '/ara/?t=' . $k . ($c['q'] !== '' ? '&q=' . rawurlencode($c['q']) : '');
$form = function () use ($c, $tabs, $tabUrl, $t): string { ob_start(); ?>
<div class="ar-sbox">
  <nav class="ar-stabs" aria-label="<?= __e('Arama türü') ?>"><?php foreach ($tabs as $k => $l): ?><a class="ar-stab<?= $t === $k ? ' on' : '' ?>" data-ar-tab="<?= $k ?>"<?= $t === $k ? ' aria-current="true"' : '' ?> href="<?= e($tabUrl($k)) ?>"><?= __e($l) ?></a><?php endforeach; ?></nav>
  <form class="ar-sform" method="get" action="/ara/" data-ar-form novalidate>
    <input type="hidden" name="t" value="<?= e($t) ?>">
    <?php if ($c['errors']): ?><div class="ar-err" role="alert"><?php foreach ($c['errors'] as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
    <div class="ar-row"><div class="ar-l"><label for="ar-q"><?= __e('Anahtar kelimeler:') ?></label></div><div class="ar-c">
      <input type="search" id="ar-q" name="q" value="<?= e($c['q']) ?>" maxlength="200" autocomplete="off" autofocus aria-describedby="ar-qh">
      <div class="ar-hint" id="ar-qh"><?= __e('En az {n} harfli sözcükler aranır; sözcüğün başına göre eşleşir (kalite → kalitesi). Tam ifade için tırnak kullanın: “kalite el kitabı”. {isaretler} işaretleri yok sayılır.', ['n' => AR_MIN_TERM, 'isaretler' => '+ − * ( ) @ < >']) ?></div></div></div>
    <div class="ar-row" data-ar-for="post thread"<?= $t === 'profile' ? ' hidden' : '' ?>><div class="ar-l"></div><div class="ar-c"><label class="ar-chk"><input type="checkbox" name="title_only" value="1"<?= $c['title_only'] ? ' checked' : '' ?>> <?= __e('Sadece başlıkları ara') ?></label></div></div>
    <div class="ar-row" data-ar-for="thread"<?= $t === 'thread' ? '' : ' hidden' ?>><div class="ar-l"></div><div class="ar-c"><label class="ar-chk"><input type="checkbox" name="first_only" value="1"<?= $c['first_only'] ? ' checked' : '' ?>> <?= __e('Yalnızca konu başlangıcı mesajları') ?></label>
      <div class="ar-hint"><?= __e('İşaretli değilse konunun yanıtlarında geçen sözcükler de konuyu bulur.') ?></div></div></div>
    <div class="ar-row"><div class="ar-l"><label for="ar-u"><?= __e('Gönderici:') ?></label></div><div class="ar-c">
      <input type="text" id="ar-u" name="u" value="<?= e($c['u']) ?>" maxlength="300" autocomplete="off" aria-describedby="ar-uh">
      <div class="ar-hint" id="ar-uh"><?= __e('Eğer birden fazla kullanıcı aranacaksa virgül ile ayırın.') ?></div></div></div>
    <?php foreach (['newer' => ['ar-n', N_('Şu tarihten sonra:')], 'older' => ['ar-o', N_('Şu tarihten önce:')]] as $k => [$id, $lbl]): ?>
    <div class="ar-row"><div class="ar-l"><label for="<?= $id ?>"><?= __e($lbl) ?></label></div><div class="ar-c">
      <span class="ar-date"><input type="text" id="<?= $id ?>" name="<?= $k ?>" value="<?= e($c[$k . '_s']) ?>" inputmode="numeric" placeholder="<?= e(ar_date_pattern()) ?>" maxlength="10" autocomplete="off" aria-describedby="ar-dh">
        <button type="button" class="ar-cal" data-ar-cal="<?= $id ?>" aria-label="<?= __e('Takvimden tarih seç') ?>" title="<?= __e('Takvimden seç') ?>"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M7 2v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2zm-2 8h14v9H5z"/></svg></button>
        <input type="date" class="ar-native" tabindex="-1" aria-hidden="true" data-ar-native="<?= $id ?>"></span>
      <?php if ($k === 'older'): ?><div class="ar-hint" id="ar-dh"><?= __e('Tarih biçimi: {bicim} (örn. {ornek}). Her iki tarih de o günü kapsar.', ['bicim' => ar_date_pattern(), 'ornek' => ar_date_example()]) ?></div><?php endif; ?></div></div>
    <?php endforeach; ?>
    <div class="ar-row" data-ar-for="post thread"<?= $t === 'profile' ? ' hidden' : '' ?>><div class="ar-l"><label for="ar-f"><?= __e('Forumlarda ara:') ?></label></div><div class="ar-c">
      <select id="ar-f" name="forums[]" multiple size="7" aria-describedby="ar-fh"><?= ar_forum_options($c['forums']) ?></select>
      <div class="ar-hint" id="ar-fh"><?= __e('Birden fazla forum için Ctrl (⌘) tuşuyla tıklayın. Kategori seçmek içindeki tüm forumları kapsar. Boş bırakırsanız tüm forumlar aranır.') ?></div></div></div>
    <div class="ar-row"><div class="ar-l"><label for="ar-s"><?= __e('Sıralama:') ?></label></div><div class="ar-c">
      <select id="ar-s" name="o"><option value="relevance"<?= $c['o'] === 'relevance' ? ' selected' : '' ?>><?= __e('Alaka düzeyi') ?></option><option value="date"<?= $c['o'] === 'date' ? ' selected' : '' ?>><?= __e('En yeni') ?></option>
        <option value="replies" data-ar-for="post thread"<?= $c['o'] === 'replies' ? ' selected' : '' ?><?= $t === 'profile' ? ' hidden disabled' : '' ?>><?= __e('En çok yanıt') ?></option></select></div></div>
    <div class="ar-foot"><button class="btn ar-go" type="submit"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M10 3a7 7 0 1 0 4.2 12.6l5 5 1.4-1.4-5-5A7 7 0 0 0 10 3zm0 2a5 5 0 1 1 0 10 5 5 0 0 1 0-10z"/></svg> <?= __e('Ara') ?></button></div>
  </form>
</div>
<?php return (string)ob_get_clean(); };
?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><?php if ($isRes): ?><a href="/ara/"><?= __e('Ara') ?></a><span class="sep">›</span><?php endif; ?></div>
<div class="page-head ar-head">
  <h1 class="page"><?php if ($isRes): ?><?= __e('Sorgu için arama sonuçları:') ?> <em class="ar-q"><?= e($c['q'] !== '' ? $c['q'] : ($c['u'] !== '' ? __('Gönderici: {ad}', ['ad' => $c['u']]) : '')) ?></em><?php else: ?><?= __e('Ara') ?><?php endif; ?></h1>
  <?php if ($isRes): ?><div class="ar-head-r">
    <?php if ($mod): ?><details class="ar-dd ar-modmenu" data-ar-modmenu><summary class="btn ghost sm"><?= __e('Denetlemeyi etkinleştir') ?> <span aria-hidden="true">▾</span></summary>
      <div class="ar-dd-menu"><button type="button" class="ar-dd-i" data-ar-mod-toggle aria-pressed="false">☐ <?= __e('Denetleme için seç') ?></button><button type="button" class="ar-dd-i" data-ar-mod-all hidden><?= __e('Görünen yanıtların tümünü seç') ?></button></div></details><?php endif; ?>
    <a class="btn ghost sm" href="<?= e(ar_url($c) . (str_contains(ar_url($c), '?') ? '&' : '?') . 'degistir=1') ?>"><?= __e('Aramayı değiştir') ?></a></div><?php endif; ?>
</div>
<div class="layout"><div class="col-main">
<?php if ($timeout): ?>
  <div class="ar-err ar-err-box" role="alert"><?= __e('Bu arama çok uzun sürdü ve durduruldu. Daha özel sözcükler yazın ya da forum / tarih / gönderici süzgeçleriyle aramayı daraltın.') ?></div>
  <?= $form() ?>
<?php elseif (!$isRes): ?>
  <?= $form() ?>
<?php else: ?>
  <?php if ($c['notes']): ?><div class="ar-note"><?php foreach ($c['notes'] as $n): ?><div><?= e($n) ?></div><?php endforeach; ?></div><?php endif; ?>
  <div class="ar-sum"><?php
    $chips = [__($tabs[$t])];
    if ($c['title_only']) $chips[] = __('yalnızca başlıklar');
    if ($c['unames']) $chips[] = __('gönderici: {liste}', ['liste' => implode(', ', $c['unames'])]);
    if ($c['newer_s'] !== '') $chips[] = __('{tarih} sonrası', ['tarih' => $c['newer_s']]);
    if ($c['older_s'] !== '') $chips[] = __('{tarih} öncesi', ['tarih' => $c['older_s']]);
    if ($c['forums']) $chips[] = __n('{n} forum seçili', '{n} forum seçili', count($c['forums']));
    $chips[] = __(['relevance' => N_('alaka düzeyi'), 'date' => N_('en yeni'), 'replies' => N_('en çok yanıt')][$c['o']]);
    ?><span class="ar-count"><?= $total === 0 ? __e('Sonuç yok') : ($capped ? __e('{n}+ sonuç (ilk {n} gösteriliyor)', ['n' => num(AR_MAX_ROWS)]) : e(__n('{n} sonuç', '{n} sonuç', $total))) ?></span>
    <span class="ar-chips2"><?php foreach ($chips as $ch): ?><span class="ar-tag"><?= e($ch) ?></span><?php endforeach; ?></span></div>
  <?php if (!$res): ?>
    <div class="block"><div class="empty ar-empty"><b><?= __e('“{sorgu}” için sonuç bulunamadı.', ['sorgu' => $c['q'] !== '' ? $c['q'] : $c['u']]) ?></b><br><?= __e('Yazımı kontrol edin, daha kısa ya da daha genel sözcükler deneyin ya da süzgeçleri gevşetin.') ?></div></div>
    <?= $form() ?>
  <?php else: ?>
  <?= $pg['pages'] > 1 ? pager($pg, fn($p) => ar_url($c, ['sayfa' => $p])) : '' ?>
  <section class="block ar-block" aria-label="<?= __e('Arama sonuçları') ?>">
    <ol class="ar-res" data-ar-results>
    <?php foreach ($res as $r): $a = $r['author']; $st = $r['state']; ?>
      <li class="ar-r<?= $st === 'deleted' ? ' ar-del' : '' ?><?= $st === 'moderated' ? ' ar-modq' : '' ?>"<?= $r['pid'] > 0 ? ' id="post-' . (int)$r['pid'] . '"' : '' ?>>
        <?php if ($mod && $r['pid'] > 0): ?><label class="ar-sel"><input type="checkbox" value="<?= (int)$r['pid'] ?>" data-ar-sel aria-label="<?= __e('Denetim için seç') ?>" hidden></label><?php endif; ?>
        <a class="ar-r-av" href="<?= e($a['url'] ?: $r['url']) ?>" tabindex="-1" aria-hidden="true"><?= ui_avatar($a['id'], $a['av'], $a['name'], 'm', 's') ?></a>
        <div class="ar-r-b">
          <h2 class="ar-r-t"><?= $r['prefix_html'] ?><a href="<?= e($r['url']) ?>"><?= $r['title_html'] ?></a>
            <?php if ($st === 'moderated'): ?><span class="prefix orange"><?= __e('Onay bekliyor') ?></span><?php elseif ($st === 'deleted'): ?><span class="prefix red"><?= __e('Silindi') ?></span><?php endif; ?></h2>
          <?php if ($r['snippet_html'] !== ''): ?><div class="ar-r-s"><?= $r['snippet_html'] ?></div><?php endif; ?>
          <ul class="ar-r-m">
            <li><?php if ($a['url'] !== ''): ?><a href="<?= e($a['url']) ?>"><?= e($a['name']) ?></a><?php else: ?><?= e($a['name']) ?><?php endif; ?></li>
            <li><a href="<?= e($r['label_url']) ?>"><?= e($r['label']) ?></a></li>
            <li><?= ar_time($r['ts']) ?></li>
            <?php if ($r['replies'] !== null): ?><li><?= __e('Cevaplar: {n}', ['n' => num((int)$r['replies'])]) ?></li><?php endif; ?>
            <?php if ($r['node']): ?><li><?= __h('Forum: {baglanti}', ['baglanti' => '<a href="' . e($r['node']['url']) . '">' . e($r['node']['title']) . '</a>']) ?></li><?php endif; ?>
            <?php if ($r['owner']): ?><li><?= __h('Profil: {baglanti}', ['baglanti' => '<a href="' . e($r['owner']['url']) . '">' . e($r['owner']['name']) . '</a>']) ?></li><?php endif; ?>
          </ul>
        </div>
      </li>
    <?php endforeach; ?>
    </ol>
  </section>
  <?= $pg['pages'] > 1 ? pager($pg, fn($p) => ar_url($c, ['sayfa' => $p])) : '' ?>
  <?php endif; ?>
<?php endif; ?>
</div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/ara/'; $shareTitle = __('Ara'); require __DIR__ . '/_sidebar.php'; ?></aside>
</div>
<?php if ($isRes && $mod && $res): ?>
<div class="ar-ib" data-ar-ib hidden role="region" aria-label="<?= __e('Denetim') ?>"><div class="ar-ib-in"><span class="ar-ib-l"><b data-ar-ib-n>0</b> <?= __e('yanıt seçili') ?></span>
  <select data-ar-ib-act aria-label="<?= __e('Eylem') ?>"><option value=""><?= __e('Eylem seçin…') ?></option><option value="sil"><?= __e('Sil…') ?></option><option value="onayla"><?= __e('Onayla') ?></option></select>
  <button type="button" class="btn sm" data-ar-ib-go><?= __e('Uygula') ?></button><button type="button" class="ar-ib-x" data-ar-ib-close aria-label="<?= __e('Denetimi kapat') ?>">×</button></div></div>
<?php endif; ?>
