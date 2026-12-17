<?php /** @var string $mode (thread|reply|edit) @var array|null $node @var array|null $t @var array|null $prefixes @var string $title_v @var string $message @var array|null $p */ ?>
<div class="crumbs"><a href="/"><?= __e('Forumlar') ?></a><?php if (!empty($node)): ?><span>›</span><a href="<?= e(url_node($node)) ?>"><?= e($node['title']) ?></a><?php endif; ?></div>
<h1 class="page"><?= $mode === 'thread' ? __e('Yeni konu') : ($mode === 'edit' ? __e('Mesajı düzenle') : __e('Yanıt yaz: {t}', ['t' => $t['title']])) ?></h1>
<form method="post" enctype="multipart/form-data" class="form wide"><?= csrf_field() ?>
  <?php if ($mode === 'thread' || ($mode === 'edit' && !empty($firstPost))): ?>
    <label for="title"><?= __e('Başlık') ?></label><input id="title" name="title" type="text" value="<?= e($title_v ?? '') ?>" required maxlength="150">
    <?php if (!empty($prefixes)): ?><label for="prefix"><?= !empty($mustPrefix) ? __e('Konu türü') : __e('Önek') ?></label>
      <select id="prefix" name="prefix_id" style="max-width:260px"<?= !empty($mustPrefix) && !is_mod() ? ' required' : '' ?>><option value="<?= !empty($mustPrefix) && !is_mod() ? '' : '0' ?>"><?= !empty($mustPrefix) ? __e('Seçin…') : '—' ?></option><?php foreach ($prefixes as $px): ?><option value="<?= (int)$px['id'] ?>" <?= ($prefix_id ?? 0) == $px['id'] ? 'selected' : '' ?>><?= e($px['title']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <?php endif; ?>
  <label><?= __e('Mesaj') ?></label>
  <?php require __DIR__ . '/_editor.php'; ?>
  <?php if ($mode === 'thread'): ?>
    <details style="margin-top:12px"><summary><b><?= __e('Anket ekle') ?></b> <?= __e('(isteğe bağlı)') ?></summary>
      <label><?= __e('Soru') ?></label><input name="poll_q" type="text" maxlength="200">
      <label><?= __e('Seçenekler (her satıra bir seçenek)') ?></label><textarea name="poll_opts" style="min-height:90px"></textarea>
      <label><input type="checkbox" name="poll_multi" value="1" style="width:auto"> <?= __e('Birden fazla seçime izin ver') ?></label>
    </details>
  <?php endif; ?>
  <?php if (can('upload') || is_mod()) require __DIR__ . '/_dropzone.php'; ?>
  <?php if ($mode === 'edit'): ?><label for="edit_reason"><?= __e('Düzenleme nedeni') ?> <span class="hint"><?= __e('(isteğe bağlı; mesajın altında görünür)') ?></span></label><input id="edit_reason" name="edit_reason" type="text" maxlength="255" autocomplete="off" placeholder="<?= __e('Örn. yazım hatası düzeltildi') ?>"><?php endif; ?>
  <div class="row" style="margin-top:12px"><button class="btn"><?= $mode === 'edit' ? __e('Kaydet') : __e('Gönder') ?></button></div>
</form>
