<?php
/**
 * Hesabınız → Tercihler: dil (yalnız birden çok etkin dil varken), saat dilimi, e-posta seçenekleri, içerik seçenekleri (otomatik takip, imza görme), gizlilik seçenekleri ve bildirim türleri.
 * Kayıt: POST /hesap/tercihler/ (routes_x_hesap.php), yerinde. Eski «Bildirim tercihleri» e-posta kutuları (notify_email_*) buraya taşındı.
 * @var array $u
 */
$uid = (int)$u['id']; $tz = hs_pref_fresh($uid, 'timezone'); $on = hs_flag($uid, 'show_online_status');
$srv = (string)($GLOBALS['HS_TZ_DEFAULT'] ?? date_default_timezone_get());
$zones = ['' => __('Sunucu varsayılanı ({saat})', ['saat' => str_replace('_', ' ', $srv)])] + hs_timezones();
$ac = hs_flag($uid, 'autowatch_create'); $ar = hs_flag($uid, 'autowatch_reply');
$alerts = [['alert_reply', N_('İzlediğim bir konuya yanıt yazdığında')], ['alert_quote', N_('Mesajımı alıntıladığında')], ['alert_reaction', N_('Mesajıma tepki verdiğinde')],
           ['alert_follow', N_('Beni takip etmeye başladığında')], ['alert_profile_post', N_('Profilime mesaj yazdığında')], ['alert_pm', N_('Bana özel mesaj gönderdiğinde')]];
?>
<form method="post" action="/hesap/tercihler/" class="hs-card hs-form" data-ajax>
  <?= csrf_field() ?>
  <?php if (hs_lang_choice()): ?>
  <?= hs_row(__e('Dil:'), hs_select('lang', hs_lang_options(), hs_lang_current($uid), ['id' => 'hs-lang']) . '<div class="hs-hint">' . __e('Arayüz dili. Tarayıcı dilinden önceliklidir.') . '</div>', ['for' => 'hs-lang']) ?>
  <?php endif; ?>
  <?= hs_row(__e('Saat dilimi:'), hs_select('timezone', $zones, in_array($tz, array_keys($zones), true) ? $tz : '', ['id' => 'hs-timezone']) . '<div class="hs-hint">' . __e('Forumdaki tarih ve saatler bu saat diliminde gösterilir.') . '</div>', ['for' => 'hs-timezone']) ?>
  <?= hs_row(__e('E-posta seçenekleri:'),
        hs_mail_news_block($u, false)
      . hs_check('notify_email_reply', __e('İzlediğim konuya yanıt yazılınca e-posta gönder'), hs_flag($uid, 'notify_email_reply', (string)setting('notify_email_reply')))
      . hs_check('notify_email_quote', __e('Mesajım alıntılanınca e-posta gönder'), hs_flag($uid, 'notify_email_quote', (string)setting('notify_email_quote')))
      . hs_check('notify_email_pm', __e('Yeni bir özel mesaj aldığımda bana e-posta ile bildir'), hs_flag($uid, 'notify_email_pm', (string)setting('notify_email_pm')), ['hint' => __e('Site içi bildirimler (üstteki zil simgesi) ayrıca aşağıdan yönetilir.')])) ?>
  <?= hs_row(__e('İçerik seçenekleri:'),
        hs_check('autowatch_create', __e('Oluşturduğum konuları otomatik olarak takip et'), $ac, ['toggles' => 'hs-sub-awc',
            'sub' => hs_check('autowatch_create_email', __e('ve e-posta bildirimleri al'), $ac && hs_flag($uid, 'autowatch_create_email'), ['disabled' => !$ac])])
      . hs_check('autowatch_reply', __e('Yanıt yazdığım konuları otomatik olarak takip et'), $ar, ['toggles' => 'hs-sub-awr',
            'sub' => hs_check('autowatch_reply_email', __e('ve e-posta bildirimleri al'), $ar && hs_flag($uid, 'autowatch_reply_email'), ['disabled' => !$ar])])
      . hs_check('show_signatures', __e('Mesajlarda üyelerin imzalarını göster'), hs_flag($uid, 'show_signatures'), ['hint' => __e('Kapatırsanız konularda başkalarının imzaları size gösterilmez.')])) ?>
  <?= hs_row(__e('Gizlilik seçenekleri:'),
        hs_check('show_online_status', __e('Çevrimiçi durumumu göster'), $on, ['hint' => __h('Seçim yapılır ise, başkalarının çevrimiçi olup olmadığınızı görmesini sağlarsınız. Daha fazla seçenek için {baglanti} sayfasına bakın.', ['baglanti' => '<a href="/hesap/gizlilik/">' . __e('Gizlilik') . '</a>']), 'toggles' => 'hs-sub-on2',
            'sub' => hs_check('show_current_activity', __e('Mevcut etkinliğimi göster'), $on && hs_flag($uid, 'show_current_activity'), ['id' => 'hs-show_current_activity2', 'disabled' => !$on, 'hint' => __e('Seçim yapılır ise, başkalarının hangi sayfayı görüntülediğinizi görmesini sağlarsınız.')])])) ?>
  <div class="hs-h"><?= __e('Biri … yaptığında bildirim al') ?></div>
  <div class="hs-row"><div class="hs-l"></div><div class="hs-c">
    <table class="hs-mx"><thead><tr><th scope="col"><span class="vh"><?= __e('Olay') ?></span></th><th scope="col"><?= __e('Bildirim') ?></th></tr></thead><tbody>
      <?php foreach ($alerts as [$k, $label]): ?>
      <tr><th scope="row"><?= __e($label) ?></th><td><label class="hs-mxc"><input type="hidden" name="<?= e($k) ?>" value="0"><input type="checkbox" name="<?= e($k) ?>" value="1"<?= hs_flag($uid, $k) ? ' checked' : '' ?> aria-label="<?= __e('{olay}: bildirim al', ['olay' => __($label)]) ?>"></label></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <div class="hs-hint"><?= __e('Moderatör işlemleri ve uyarılar her zaman bildirilir. İşaretini kaldırdığınız türlerde yalnızca site içi bildirim kapanır; e-posta tercihleri yukarıdadır.') ?></div>
  </div></div>
  <div class="hs-foot"><button type="submit" class="btn hs-save"><svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zm-5 16a3 3 0 1 1 0-6 3 3 0 0 1 0 6zm3-10H6V5h9v4z"/></svg> <?= __e('Kaydet') ?></button></div>
</form>
