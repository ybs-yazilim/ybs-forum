<?php
/**
 * Profil mesajları listesi — sayfada ve yazma/silme sonrası yerinde yenilemede (data-region="pf-posts") AYNI görünüm.
 * @var array $u profil sahibi @var ?array $me @var array $posts @var array $cm (mesaj no → yorumlar) @var bool $more @var int $page @var bool $items (true: yalnız yeni öğeler + altlık; uye.js «daha fazla göster»)
 */
$base = url_user($u); $items = !empty($items);
?>
<?php if (!$items): ?><div class="pf-posts" data-region="pf-posts"><?php endif; ?>
<?php foreach ($posts as $pp) echo x_view('uye_pp', ['pp' => $pp, 'comments' => $cm[(int)$pp['id']] ?? [], 'u' => $u, 'me' => $me]); ?>
<?php if (!$posts && !$items): ?><p class="pf-empty"><?= __e('{ad} adlı kullanıcının profili hakkında henüz mesaj yok.', ['ad' => $u['username']]) ?></p><?php endif; ?>
<?php if ($more || ($page > 1 && !$items)): ?><div class="pf-more">
  <?php if ($page > 1 && !$items): ?><a class="btn ghost sm" rel="prev" href="<?= e($base . '?sekme=profil-mesajlari' . ($page > 2 ? '&sayfa=' . ($page - 1) : '')) ?>"><?= __e('‹ Önceki') ?></a><?php endif; ?>
  <?php if ($more): ?><a class="btn sm" rel="next" data-pf-more href="<?= e($base . '?sekme=profil-mesajlari&sayfa=' . ($page + 1)) ?>"><?= __e('Daha fazla göster') ?></a><?php endif; ?>
</div><?php endif; ?>
<?php if (!$items): ?></div><?php endif; ?>
