<?php /** Düzenleme geçmişi (yalnız moderatör). $p · $versions [id,text,by,uid,at,reason,cur,diff,html] · $back */ ?>
<h2 class="modal-title"><?= __e('Düzenleme geçmişi') ?></h2>
<div class="mdl-b mdl-hist">
  <?php foreach ($versions as $i => $v): ?>
  <section class="mh-v<?= $v['cur'] ? ' cur' : '' ?>">
    <header class="mh-h">
      <span><b><?= e($v['by'] ?: __('Silinmiş üye')) ?></b> · <?= e(fdatetime((int)$v['at'])) ?><?= $v['reason'] !== '' ? ' · ' . __e('Sebep: {r}', ['r' => $v['reason']]) : '' ?></span>
      <span class="mh-t"><?php if ($v['cur']): ?><i class="mh-tag"><?= __e('Güncel sürüm') ?></i><?php elseif ($i === count($versions) - 1): ?><i class="mh-tag o"><?= __e('İlk sürüm') ?></i><?php endif; ?>
        <?php if (!$v['cur']): ?><form method="post" action="/posts/<?= (int)$p['id'] ?>/surume-don/" data-ajax data-confirm="<?= __e('Mesaj bu sürüme döndürülsün mü?') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="eh" value="<?= (int)$v['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn sm ghost"><?= __e('Bu sürüme dön') ?></button></form><?php endif; ?></span>
    </header>
    <?php if ($v['diff'] !== ''): ?><div class="mh-diff" title="<?= __e('Bir önceki sürüme göre değişiklikler') ?>"><?= $v['diff'] ?></div><?php endif; ?>
    <details class="mh-r"<?= $v['diff'] === '' ? ' open' : '' ?>><summary><?= __e('Biçimli görünüm') ?></summary><div class="msg-body"><?= $v['html'] ?></div></details>
  </section>
  <?php endforeach; ?>
</div>
<div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Kapat') ?></a></div>
