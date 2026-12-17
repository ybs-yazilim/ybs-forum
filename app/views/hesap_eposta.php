<?php
/**
 * E-posta adresini değiştir (pencere: <a data-modal> → X-Overlay; JavaScript yoksa x_page içinde tam sayfa). İşlem: POST /hesap/eposta/ (routes_account.php).
 * @var array $u @var string $pend doğrulama bekleyen yeni adres @var string $back
 */
?>
<h2 class="modal-title"><?= __e('E-posta adresini değiştir') ?></h2>
<form method="post" action="/hesap/eposta/" class="mdl-form" data-ajax>
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="mdl-b">
    <div class="mdl-err" role="alert" hidden></div>
    <p class="mdl-lead"><?= __h('Şu anki adres: {adres}', ['adres' => '<b>' . e($u['email'] !== '' ? $u['email'] : __('(yok)')) . '</b>']) ?></p>
    <?php if ($pend !== ''): ?><div class="mdl-note"><?= __h('Doğrulama bekleyen yeni adres: {adres} — adresinize gelen bağlantıya tıklayın. Yeni bir adres girerseniz bu istek iptal olur.', ['adres' => '<b>' . e($pend) . '</b>']) ?></div><?php endif; ?>
    <label class="mdl-lbl" for="em-new"><?= __e('Yeni e-posta') ?></label>
    <input type="email" id="em-new" name="email" required autocomplete="email" maxlength="190">
    <label class="mdl-lbl" for="em-pw"><?= __e('Parolanız') ?> <span class="hint"><?= __e('(doğrulama için)') ?></span></label>
    <input type="password" id="em-pw" name="current" required autocomplete="current-password">
    <?php if (setting('email_confirmation') === '1' && setting('mail_enabled') === '1'): ?><p class="mdl-hint"><?= __e('Yeni adresinize bir doğrulama bağlantısı gönderilir; bağlantıya tıklayana kadar şu anki adresiniz geçerli kalır.') ?></p><?php endif; ?>
  </div>
  <div class="mdl-foot"><a class="mdl-cancel" href="<?= e($back) ?>" data-modal-close><?= __e('Vazgeç') ?></a><button type="submit" class="btn"><?= __e('Adresi değiştir') ?></button></div>
</form>
