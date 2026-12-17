<?php /** @var array $v @var array $errors @var bool $sent
 *  i18n: etiket anahtarı «Konu{ctx}» — buradaki «Konu» e-posta konusudur (forum konusu değil; o «Konu» anahtarıdır). {ctx} yalnızca bağlam ayrımı içindir, boş doldurulur; İngilizce karşılık «Subject». */ ?>
<div class="crumbs"><a href="/"><?= __e('Ana sayfa') ?></a><span class="sep">›</span><b><?= __e('Bize ulaşın') ?></b></div>
<h1 class="page"><?= __e('Bize ulaşın') ?></h1>
<div class="layout"><div class="col-main">
<section class="block"><div class="block-b">
<?php if ($sent): ?><div class="flash ok"><?= __e('Mesajınız bize ulaştı, en kısa sürede dönüş yapacağız. Teşekkürler.') ?></div>
<?php else: ?>
  <?php foreach ($errors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" class="form"><?= csrf_field() ?>
    <label for="n"><?= __e('Adınız') ?></label><input id="n" name="name" value="<?= e($v['name'] ?? '') ?>" required maxlength="80" autocomplete="name">
    <label for="e"><?= __e('E-posta adresiniz') ?></label><input id="e" name="email" type="email" value="<?= e($v['email'] ?? '') ?>" required autocomplete="email">
    <label for="s"><?= __e('Konu{ctx}', ['ctx' => '']) ?></label><input id="s" name="subject" value="<?= e($v['subject'] ?? '') ?>" required maxlength="150">
    <label for="m"><?= __e('Mesajınız') ?></label><textarea id="m" name="message" style="min-height:160px" required><?= e($v['message'] ?? '') ?></textarea>
    <?php if (!me()) echo captcha_widget('contact'); ?>
    <div style="display:none"><input name="website_url" tabindex="-1" autocomplete="off"></div>
    <div class="row" style="margin-top:14px"><button class="btn"><?= __e('Gönder') ?></button><span class="hint"><?= __e('Kişisel verileriniz yalnızca yanıtlamak için kullanılır.') ?> <a href="/yardim/gizlilik-politikasi/"><?= __e('Gizlilik politikası') ?></a></span></div>
  </form>
<?php endif; ?>
</div></section></div>
<aside class="col-side"><?php $sbKind = 'page'; $sharePath = '/bize-ulasin/'; $shareTitle = __('Bize ulaşın'); require __DIR__ . '/_sidebar.php'; ?></aside></div>
