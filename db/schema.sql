-- YBS Forum — veritabanı şeması (MySQL 5.7+, utf8mb4)
-- Not: tablolarda eski XenForo numaraları KORUNUR (adres uyumu / SEO için).
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS groups_ (
  id INT UNSIGNED PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  user_title VARCHAR(100) NOT NULL DEFAULT '',
  css_class VARCHAR(60) NOT NULL DEFAULT '',
  priority INT NOT NULL DEFAULT 0,
  perms TEXT NULL,                      -- JSON: izinler
  banner_text VARCHAR(60) NOT NULL DEFAULT '',   -- mesaj yanındaki renkli etiket
  banner_style VARCHAR(20) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(60) NOT NULL,
  username_lc VARCHAR(60) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  pass_hash VARCHAR(255) NOT NULL DEFAULT '',   -- bcrypt ($2y$) veya eski phpass ($P$); boş = parolasız
  group_id INT UNSIGNED NOT NULL DEFAULT 2,
  secondary_groups VARCHAR(255) NOT NULL DEFAULT '',
  title VARCHAR(100) NOT NULL DEFAULT '',
  signature TEXT NULL,
  about TEXT NULL,
  location VARCHAR(100) NOT NULL DEFAULT '',
  website VARCHAR(255) NOT NULL DEFAULT '',
  dob DATE NULL,                                -- doğum tarihi (kayıtta istenirse; profilde Hesap → Gizlilik'teki show_birthday / show_birth_year tercihlerine göre gösterilir)
  state ENUM('valid','email_confirm','moderated','rejected','disabled') NOT NULL DEFAULT 'valid',
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  is_mod TINYINT(1) NOT NULL DEFAULT 0,
  is_banned TINYINT(1) NOT NULL DEFAULT 0,
  message_count INT UNSIGNED NOT NULL DEFAULT 0,
  reaction_score INT NOT NULL DEFAULT 0,
  warning_points INT NOT NULL DEFAULT 0,
  trophy_points INT NOT NULL DEFAULT 0,
  avatar_ver INT UNSIGNED NOT NULL DEFAULT 0,   -- 0 = avatar yok
  joined_at INT UNSIGNED NOT NULL DEFAULT 0,
  last_seen INT UNSIGNED NOT NULL DEFAULT 0,
  alerts_unread INT UNSIGNED NOT NULL DEFAULT 0,
  convs_unread INT UNSIGNED NOT NULL DEFAULT 0,
  read_marker INT UNSIGNED NOT NULL DEFAULT 0,  -- “tümünü okundu say” zamanı
  session_epoch INT UNSIGNED NOT NULL DEFAULT 0,  -- oturum iptali sayacı: parola değişince/sıfırlanınca artar, eski oturumlar düşer
  discouraged TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- yıldırma (discourage): 0 = yok, 1-3 = şiddet (app/lib/user_cleanup_policy.php)
  UNIQUE KEY uq_username (username_lc),
  KEY ix_email (email),
  KEY ix_group (group_id),
  KEY ix_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Forum ağacı: kategori / forum / bağlantı / sayfa
CREATE TABLE IF NOT EXISTS nodes (
  id INT UNSIGNED PRIMARY KEY,
  parent_id INT UNSIGNED NOT NULL DEFAULT 0,
  type ENUM('category','forum','link','page') NOT NULL DEFAULT 'forum',
  slug VARCHAR(160) NOT NULL DEFAULT '',
  node_name VARCHAR(100) NOT NULL DEFAULT '',          -- XenForo "adres adı": doluysa forum numarasız açılır (/iso-kategori/ad/)
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  display_order INT NOT NULL DEFAULT 0,
  thread_count INT UNSIGNED NOT NULL DEFAULT 0,
  post_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_post_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_thread_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_thread_title VARCHAR(255) NOT NULL DEFAULT '',
  last_post_at INT UNSIGNED NOT NULL DEFAULT 0,
  last_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_username VARCHAR(60) NOT NULL DEFAULT '',
  allow_posting TINYINT(1) NOT NULL DEFAULT 1,
  moderate_threads TINYINT(1) NOT NULL DEFAULT 0,
  moderate_replies TINYINT(1) NOT NULL DEFAULT 0,
  require_prefix TINYINT(1) NOT NULL DEFAULT 0,
  link_url VARCHAR(500) NOT NULL DEFAULT '',
  KEY ix_parent (parent_id, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS prefixes (
  id INT UNSIGNED PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  css_class VARCHAR(60) NOT NULL DEFAULT 'default',
  display_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS threads (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  node_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  username VARCHAR(60) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  reply_count INT UNSIGNED NOT NULL DEFAULT 0,
  view_count INT UNSIGNED NOT NULL DEFAULT 0,
  sticky TINYINT(1) NOT NULL DEFAULT 0,
  is_open TINYINT(1) NOT NULL DEFAULT 1,
  state ENUM('visible','moderated','deleted') NOT NULL DEFAULT 'visible',
  prefix_id INT UNSIGNED NOT NULL DEFAULT 0,
  first_post_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_post_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_post_at INT UNSIGNED NOT NULL DEFAULT 0,
  last_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_username VARCHAR(60) NOT NULL DEFAULT '',
  reaction_score INT NOT NULL DEFAULT 0,
  deleted_by INT UNSIGNED NOT NULL DEFAULT 0,       -- yumuşak silme: silen üye / zaman / sebep (geri yüklenince sıfırlanır)
  deleted_at INT UNSIGNED NOT NULL DEFAULT 0,
  delete_reason VARCHAR(255) NOT NULL DEFAULT '',
  KEY ix_node_last (node_id, state, sticky, last_post_at),
  KEY ix_user (user_id),
  KEY ix_last (last_post_at),
  KEY ix_last_user (last_user_id),
  FULLTEXT KEY ft_title (title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS posts (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  thread_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  username VARCHAR(60) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  message MEDIUMTEXT NOT NULL,                  -- BBCode kaynak
  position INT UNSIGNED NOT NULL DEFAULT 0,
  state ENUM('visible','moderated','deleted') NOT NULL DEFAULT 'visible',
  attach_count INT UNSIGNED NOT NULL DEFAULT 0,
  reaction_score INT NOT NULL DEFAULT 0,
  edited_at INT UNSIGNED NOT NULL DEFAULT 0,
  edit_count INT UNSIGNED NOT NULL DEFAULT 0,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  warning_message VARCHAR(255) NOT NULL DEFAULT '',
  edit_reason VARCHAR(255) NOT NULL DEFAULT '',     -- son düzenlemenin nedeni (isteğe bağlı)
  deleted_by INT UNSIGNED NOT NULL DEFAULT 0,       -- yumuşak silme: silen üye / zaman / sebep (geri yüklenince sıfırlanır)
  deleted_at INT UNSIGNED NOT NULL DEFAULT 0,
  delete_reason VARCHAR(255) NOT NULL DEFAULT '',
  warning_id INT UNSIGNED NOT NULL DEFAULT 0,       -- herkese açık uyarıyı yayınlayan uyarı kaydı (uyarı silinirse metin de kalkar)
  KEY ix_thread (thread_id, state, position),
  KEY ix_user (user_id, created_at),
  KEY ix_created (created_at),
  FULLTEXT KEY ft_message (message)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attachments (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL DEFAULT 0,        -- 0: konuşma mesajı veya henüz bağlanmamış
  conv_message_id INT UNSIGNED NOT NULL DEFAULT 0,
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  filename VARCHAR(255) NOT NULL,
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  mime VARCHAR(100) NOT NULL DEFAULT '',
  stored_path VARCHAR(500) NOT NULL,              -- storage/ altında göreli yol
  width INT UNSIGNED NOT NULL DEFAULT 0,
  height INT UNSIGNED NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  created_at INT UNSIGNED NOT NULL DEFAULT 0,
  temp_token VARCHAR(40) NOT NULL DEFAULT '',
  KEY ix_post (post_id),
  KEY ix_conv (conv_message_id),
  KEY ix_token (temp_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reaction_types (
  id INT UNSIGNED PRIMARY KEY,
  title VARCHAR(60) NOT NULL,
  emoji VARCHAR(16) NOT NULL,
  score INT NOT NULL DEFAULT 1,
  display_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reactions (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  reaction_id INT UNSIGNED NOT NULL,
  content_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  created_at INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_user_post (post_id, user_id),
  KEY ix_post (post_id),
  KEY ix_content_user (content_user_id),
  KEY ix_created (created_at)                          -- son aktivite akışı (en yeni tepkiler)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS polls (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  thread_id INT UNSIGNED NOT NULL,
  question VARCHAR(255) NOT NULL,
  max_votes INT UNSIGNED NOT NULL DEFAULT 1,       -- 0 = sınırsız
  public_votes TINYINT(1) NOT NULL DEFAULT 0,
  change_vote TINYINT(1) NOT NULL DEFAULT 0,
  close_at INT UNSIGNED NOT NULL DEFAULT 0,
  voter_count INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_thread (thread_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS poll_options (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  poll_id INT UNSIGNED NOT NULL,
  text VARCHAR(255) NOT NULL,
  votes INT UNSIGNED NOT NULL DEFAULT 0,
  display_order INT NOT NULL DEFAULT 0,
  KEY ix_poll (poll_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS poll_votes (
  poll_id INT UNSIGNED NOT NULL,
  option_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  voted_at INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (poll_id, option_id, user_id),
  KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Özel mesajlaşma (konuşmalar)
CREATE TABLE IF NOT EXISTS conversations (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(255) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  open_invite TINYINT(1) NOT NULL DEFAULT 0,
  is_open TINYINT(1) NOT NULL DEFAULT 1,
  reply_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_message_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_message_at INT UNSIGNED NOT NULL DEFAULT 0,
  last_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_username VARCHAR(60) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS conversation_users (
  conversation_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  state ENUM('active','deleted','deleted_ignored') NOT NULL DEFAULT 'active',
  last_read_at INT UNSIGNED NOT NULL DEFAULT 0,
  starred TINYINT(1) NOT NULL DEFAULT 0,
  notified_at INT UNSIGNED NOT NULL DEFAULT 0,        -- bu üyeye son e-posta bildiriminin zamanı (okumadan önce arka arkaya e-posta gitmesin)
  PRIMARY KEY (conversation_id, user_id),
  KEY ix_user (user_id, state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS conversation_messages (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  message MEDIUMTEXT NOT NULL,
  KEY ix_conv (conversation_id, created_at),
  KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bildirimler
CREATE TABLE IF NOT EXISTS alerts (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,                  -- bildirimi alan
  from_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  from_username VARCHAR(60) NOT NULL DEFAULT '',
  type VARCHAR(30) NOT NULL,                      -- reply, quote, reaction, follow, pm, warning, mention
  content_type VARCHAR(20) NOT NULL DEFAULT '',
  content_id INT UNSIGNED NOT NULL DEFAULT 0,
  extra VARCHAR(255) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  read_at INT UNSIGNED NOT NULL DEFAULT 0,
  KEY ix_user (user_id, read_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS thread_watch (
  user_id INT UNSIGNED NOT NULL,
  thread_id INT UNSIGNED NOT NULL,
  email_notify TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, thread_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS node_watch (
  user_id INT UNSIGNED NOT NULL,
  node_id INT UNSIGNED NOT NULL,
  email_notify TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, node_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS thread_read (
  user_id INT UNSIGNED NOT NULL,
  thread_id INT UNSIGNED NOT NULL,
  read_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, thread_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bookmarks (
  user_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS follows (
  user_id INT UNSIGNED NOT NULL,
  follow_user_id INT UNSIGNED NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, follow_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ignores (
  user_id INT UNSIGNED NOT NULL,
  ignored_user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, ignored_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS profile_posts (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  profile_user_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  KEY ix_profile (profile_user_id, created_at),
  KEY ix_created (created_at)                          -- yeni profil mesajları / son aktivite akışı
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS profile_post_comments (    -- profil mesajına yazılan yorumlar (Üye profili → Profil mesajları; app/routes_x_uyeler.php)
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  profile_post_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  username VARCHAR(60) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  KEY ix_post (profile_post_id, id),
  KEY ix_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Moderasyon
CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  reason TEXT NOT NULL,
  state ENUM('open','assigned','resolved','rejected') NOT NULL DEFAULT 'open',
  created_at INT UNSIGNED NOT NULL,
  resolved_by INT UNSIGNED NOT NULL DEFAULT 0,
  resolved_at INT UNSIGNED NOT NULL DEFAULT 0,
  KEY ix_state (state, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS warnings (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,                 -- uyarılan
  post_id INT UNSIGNED NOT NULL DEFAULT 0,
  by_user_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  notes TEXT NULL,
  points INT NOT NULL DEFAULT 1,
  expires_at INT UNSIGNED NOT NULL DEFAULT 0,
  created_at INT UNSIGNED NOT NULL,
  definition_id INT UNSIGNED NOT NULL DEFAULT 0,        -- seçilen hazır uyarı türü (0 = özel uyarı)
  content_title VARCHAR(255) NOT NULL DEFAULT '',       -- uyarıya konu mesajın ait olduğu konunun başlığı (mesaj silinse de kalır)
  KEY ix_user (user_id),
  KEY ix_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bans (
  user_id INT UNSIGNED PRIMARY KEY,
  by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL DEFAULT 0,
  ends_at INT UNSIGNED NOT NULL DEFAULT 0       -- 0 = süresiz
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS mod_log (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  action VARCHAR(60) NOT NULL,
  content_type VARCHAR(20) NOT NULL DEFAULT '',
  content_id INT UNSIGNED NOT NULL DEFAULT 0,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS edit_history (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  old_message MEDIUMTEXT NOT NULL,
  edited_at INT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',          -- bu düzenlemenin (eski metni yenisiyle değiştiren) nedeni
  KEY ix_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Yönetim: ayarlar, sayfalar, menüler
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(80) PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pages (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  slug VARCHAR(120) NOT NULL UNIQUE,
  title VARCHAR(255) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  published TINYINT(1) NOT NULL DEFAULT 1,
  updated_at INT UNSIGNED NOT NULL DEFAULT 0,
  in_help TINYINT(1) NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS nav_items (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  label VARCHAR(100) NOT NULL,
  url VARCHAR(255) NOT NULL,
  display_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS smilies (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(100) NOT NULL,
  code VARCHAR(40) NOT NULL,
  emoji VARCHAR(16) NOT NULL,
  UNIQUE KEY uq_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS trophies (               -- ödüller (kupalar): ölçütler VE ile birleşir; ikisi de 0 ise otomatik verilmez
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  points INT NOT NULL DEFAULT 0,
  min_messages INT UNSIGNED NOT NULL DEFAULT 0,
  min_reactions INT UNSIGNED NOT NULL DEFAULT 0,    -- alınan tepki puanı (users.reaction_score)
  display_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS user_trophies (
  user_id INT UNSIGNED NOT NULL,
  trophy_id INT UNSIGNED NOT NULL,
  awarded_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, trophy_id),
  KEY ix_awarded (awarded_at)                          -- son aktivite akışı (kazanılan ödüller)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS group_promotions (       -- otomatik grup terfisi: ölçütler sağlanınca üyeye EK grup eklenir (XenForo "kullanıcı grubu terfileri")
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(120) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  add_group_id INT UNSIGNED NOT NULL,
  min_messages INT UNSIGNED NOT NULL DEFAULT 0,
  min_points INT UNSIGNED NOT NULL DEFAULT 0,       -- ödül puanı
  need_valid TINYINT(1) NOT NULL DEFAULT 1,         -- yalnızca durumu "geçerli" olan üyeler
  need_groups VARCHAR(60) NOT NULL DEFAULT ''       -- boş değilse üye bu gruplardan (virgüllü numaralar) birinde olmalı
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS user_fields (            -- özel profil alanları (kayıt formunda / profilde)
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  field_key VARCHAR(40) NOT NULL,
  title VARCHAR(120) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  type ENUM('text','number','url','radio','checkbox') NOT NULL DEFAULT 'text',
  choices TEXT NULL,                                -- radio/checkbox için JSON {"anahtar":"Etiket"}
  max_length SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  required TINYINT(1) NOT NULL DEFAULT 0,
  on_register TINYINT(1) NOT NULL DEFAULT 0,        -- kayıt formunda sorulsun
  editable TINYINT(1) NOT NULL DEFAULT 1,           -- üye kendisi değiştirebilsin
  visibility ENUM('public','members','staff','private') NOT NULL DEFAULT 'members',   -- profilde kim görür
  display_order INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_key (field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS user_field_values (
  user_id INT UNSIGNED NOT NULL,
  field_id INT UNSIGNED NOT NULL,
  value TEXT NOT NULL,                              -- checkbox: JSON dizi ["2","5"]
  PRIMARY KEY (user_id, field_id),
  KEY ix_field (field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS warning_types (          -- uyarı türleri (XenForo "uyarı tanımları")
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(120) NOT NULL,
  points INT NOT NULL DEFAULT 1,
  expiry_days INT UNSIGNED NOT NULL DEFAULT 30,     -- 0 = süresiz
  message TEXT NULL,                                -- uyarılan üyeye gönderilecek özel mesaj şablonu ({name} {url} {title})
  display_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ip VARCHAR(45) NOT NULL,
  login VARCHAR(100) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  KEY ix_ip (ip, created_at),
  KEY ix_login (login, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS social_accounts (      -- Google / Facebook ile bağlanan hesaplar (kimlik = sağlayıcının kullanıcı numarası)
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  provider VARCHAR(20) NOT NULL,
  provider_uid VARCHAR(64) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  name VARCHAR(190) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  last_login_at INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_prov (provider, provider_uid),
  KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS password_resets (
  token_hash CHAR(64) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  expires_at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS redirects (            -- eski adres → yeni adres (SEO)
  old_path VARCHAR(255) PRIMARY KEY,
  new_path VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: okundu izi, duyurular, iletişim, çerez kayıtları, ünvan merdiveni
CREATE TABLE IF NOT EXISTS `consent_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `ip_hash` char(16) NOT NULL,
  `choice` varchar(20) NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_c` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
;
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `email` varchar(190) NOT NULL,
  `subject` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `ip` varchar(45) NOT NULL DEFAULT '',
  `created_at` int(10) unsigned NOT NULL,
  `handled` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
;
CREATE TABLE IF NOT EXISTS `node_read` (
  `user_id` int(10) unsigned NOT NULL,
  `node_id` int(10) unsigned NOT NULL,
  `read_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`user_id`,`node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
;
CREATE TABLE IF NOT EXISTS `notices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `dismissible` tinyint(1) NOT NULL DEFAULT '1',
  `style` varchar(20) NOT NULL DEFAULT 'primary',
  `only_search` tinyint(1) NOT NULL DEFAULT '0',
  `display_order` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
;
CREATE TABLE IF NOT EXISTS `user_titles` (
  `min_points` int(11) NOT NULL,
  `title` varchar(80) NOT NULL,
  PRIMARY KEY (`min_points`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
;

SET FOREIGN_KEY_CHECKS = 1;

-- Eklentiler ve hız sınırı (v2)
CREATE TABLE IF NOT EXISTS plugins (
  slug VARCHAR(60) PRIMARY KEY,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  installed_at INT UNSIGNED NOT NULL DEFAULT 0,
  settings MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rate_limits (
  k VARCHAR(120) NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  KEY ix_k (k, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v3: e-posta kuyruğu, kullanıcı tercihleri, çerez onay günlüğü
CREATE TABLE IF NOT EXISTS mail_queue (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  to_email VARCHAR(190) NOT NULL,
  to_name VARCHAR(80) NOT NULL DEFAULT '',
  subject VARCHAR(200) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  sent_at INT UNSIGNED NOT NULL DEFAULT 0,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  error VARCHAR(255) NOT NULL DEFAULT '',
  category VARCHAR(16) NOT NULL DEFAULT 'alert',       -- verification|reset|pm|reply|alert|welcome|birthday|digest|reengage|news|anniversary|test (app/lib/mail.php: mail_categories())
  priority TINYINT UNSIGNED NOT NULL DEFAULT 20,       -- küçük = önce gider (kategoriden türer)
  not_before INT UNSIGNED NOT NULL DEFAULT 0,          -- bu andan önce gönderilmez (toplulaştırma gecikmesi, yeniden deneme beklemesi, zamanlama)
  message_id VARCHAR(120) NOT NULL DEFAULT '',         -- gönderilen İMZALI Message-ID (geri dönen postayı bu kayda bağlar)
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  campaign_id INT UNSIGNED NOT NULL DEFAULT 0,
  html MEDIUMTEXT NULL,                                -- HTML içerik (boşsa düz metinden üretilir)
  KEY ix_pending (sent_at, tries, id),
  KEY ix_due (sent_at, tries, not_before, priority),
  KEY ix_sent (sent_at, category),
  KEY ix_user (user_id),
  KEY ix_camp (campaign_id, sent_at),
  KEY ix_to (to_email, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS user_prefs (
  user_id INT UNSIGNED NOT NULL,
  k VARCHAR(40) NOT NULL,
  v VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (user_id, k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS online_activity (          -- «Şu anki ziyaretçiler» (/online/): üye başına tek satır, en çok 60 sn'de bir UPSERT (app/arama/online.php)
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  last_seen INT UNSIGNED NOT NULL DEFAULT 0,
  kind VARCHAR(12) NOT NULL DEFAULT '',               -- thread | node | member | home | members | search | new | online | help | other
  ref_id INT UNSIGNED NOT NULL DEFAULT 0,             -- konu / forum / üye numarası (başlık görüntülenirken güncel okunur)
  url VARCHAR(255) NOT NULL DEFAULT '',
  label VARCHAR(255) NOT NULL DEFAULT '',
  KEY ix_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- E-POSTA ENGEL LİSTESİ (suppression list): «bültenden çıkan / adresi geçersiz / şikâyet eden adrese tekrar posta GİTMEZ» kuralının tek kaynağı (app/lib/suppress.php).
-- Satırlar KENDİLİĞİNDEN SİLİNMEZ (içe aktarma, eşitleme, kampanya hiçbir şeyi geri açamaz); yalnız adresin sahibi (çift onaylı yeniden abonelik) ya da yönetici (onaylı) kaldırır.
CREATE TABLE IF NOT EXISTS mail_suppressions (
  email VARCHAR(190) NOT NULL PRIMARY KEY,                 -- normalleştirilmiş: kırpılmış + küçük harf
  reason VARCHAR(24) NOT NULL,                             -- unsubscribed | bounce_hard | bounce_soft | complaint | admin
  source VARCHAR(40) NOT NULL DEFAULT '',                  -- link (e-postadaki bağlantı) | hesap | bounce_reader | ybs_api | admin | import …
  user_id INT UNSIGNED NOT NULL DEFAULT 0,                 -- adres bir üyeye aitse üye numarası (adres değişse de kayıt adres bazlıdır)
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  updated_at INT UNSIGNED NOT NULL,
  KEY ix_reason (reason, updated_at),
  KEY ix_user (user_id),
  KEY ix_upd (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- E-POSTA ALTYAPISI: geri dönenler (bounce) günlüğü + geçici hata sayacı + abonelik olay günlüğü + yanıt bildirimi toplulaştırma (app/lib/bounce.php, app/lib/mail.php)
CREATE TABLE IF NOT EXISTS bounce_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at INT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  kind VARCHAR(12) NOT NULL,                          -- hard | soft | policy | complaint | auto | ignored
  code VARCHAR(16) NOT NULL DEFAULT '',               -- gelişmiş durum kodu (5.1.1, 4.2.2 ...)
  diag VARCHAR(255) NOT NULL DEFAULT '',              -- kısa tanı metni (yönetim ekranında kaçışlanarak gösterilir)
  queue_id INT UNSIGNED NOT NULL DEFAULT 0,           -- imzalı Message-ID'den bulunan kuyruk kaydı
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  verified TINYINT(1) NOT NULL DEFAULT 0,             -- 1 = imzalı kimlikle bizim gönderdiğimiz iletiye bağlandı
  action VARCHAR(24) NOT NULL DEFAULT '',             -- suppressed | counted | logged | rejected
  src VARCHAR(8) NOT NULL DEFAULT '',                 -- dsn | smtp | arf | text
  KEY ix_created (created_at),
  KEY ix_email (email, created_at),
  KEY ix_kind (kind, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bounce_counter (
  email VARCHAR(190) NOT NULL PRIMARY KEY,
  soft_count INT UNSIGNED NOT NULL DEFAULT 0,
  first_at INT UNSIGNED NOT NULL DEFAULT 0,
  last_at INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS mail_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at INT UNSIGNED NOT NULL,
  type VARCHAR(16) NOT NULL,                          -- unsub | resub | mute
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  campaign_id INT UNSIGNED NOT NULL DEFAULT 0,
  scope VARCHAR(16) NOT NULL DEFAULT '',
  KEY ix_type (type, created_at),
  KEY ix_camp (campaign_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS reply_notice (
  user_id INT UNSIGNED NOT NULL,
  thread_id INT UNSIGNED NOT NULL,
  first_at INT UNSIGNED NOT NULL DEFAULT 0,           -- toplulaştırmayı başlatan ilk yanıtın zamanı
  first_post_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_post_id INT UNSIGNED NOT NULL DEFAULT 0,
  cnt INT UNSIGNED NOT NULL DEFAULT 0,                -- bu bildirimde sayılan yeni yanıt
  queue_id INT UNSIGNED NOT NULL DEFAULT 0,           -- bekleyen/gönderilen e-posta
  notified_at INT UNSIGNED NOT NULL DEFAULT 0,        -- e-postanın gönderildiği an (0 = henüz gitmedi)
  PRIMARY KEY (user_id, thread_id),
  KEY ix_queue (queue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DIŞ ENTEGRASYON API'si (app/api/*, docs/API.md): anahtarlar, istek günlüğü, değişiklik akışı, eşitleme (itme) teslimat kaydı. Tablolar ilk kullanımda da kendiliğinden kurulur (api_schema_ensure).
CREATE TABLE IF NOT EXISTS api_keys (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ad VARCHAR(80) NOT NULL,
  key_hash CHAR(64) NOT NULL,                         -- SHA-256 (hex): anahtarın kendisi ASLA saklanmaz
  key_prefix VARCHAR(12) NOT NULL,                    -- yalnız ayırt etmek için ilk 8 karakter
  scopes VARCHAR(255) NOT NULL DEFAULT '',            -- virgüllü kapsamlar: members:read, members:email, members:profile, marketing:read, suppressions:read, suppressions:write
  ip_izin TEXT NULL,                                  -- satır başına IP ya da CIDR, boş = her adres
  bitis INT UNSIGNED NOT NULL DEFAULT 0,              -- son geçerlilik anı, 0 = süresiz
  olusturan INT UNSIGNED NOT NULL DEFAULT 0,
  olusturma INT UNSIGNED NOT NULL DEFAULT 0,
  son_kullanim INT UNSIGNED NOT NULL DEFAULT 0,
  son_ip VARCHAR(45) NOT NULL DEFAULT '',
  iptal INT UNSIGNED NOT NULL DEFAULT 0,              -- 0 = geçerli, değilse iptal anı
  dakika_limiti INT UNSIGNED NOT NULL DEFAULT 120,    -- dakikada en çok istek
  UNIQUE KEY uq_hash (key_hash),
  KEY ix_prefix (key_prefix)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS api_log (                  -- son istekler (KİŞİSEL VERİ YOK: yol, kod, süre, anahtar, IP)
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  key_id INT UNSIGNED NOT NULL DEFAULT 0,
  method VARCHAR(8) NOT NULL DEFAULT '',
  path VARCHAR(120) NOT NULL DEFAULT '',
  code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ms INT UNSIGNED NOT NULL DEFAULT 0,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  KEY ix_created (created_at),
  KEY ix_key (key_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS api_member_state (         -- üye başına dışa verilen alanların + rıza/engel durumunun parmak izi (api_scan(): fark = değişiklik akışı)
  user_id INT UNSIGNED PRIMARY KEY,
  fp CHAR(32) NOT NULL,                               -- tüm bileşenlerin özeti
  h_email CHAR(10) NOT NULL,
  h_state CHAR(10) NOT NULL,
  h_prof CHAR(10) NOT NULL,
  mk TINYINT UNSIGNED NOT NULL DEFAULT 0,             -- pazarlama durum kodu (API_MK)
  mk_at INT UNSIGNED NOT NULL DEFAULT 0,              -- pazarlama durumunun son değişim anı
  ver INT UNSIGNED NOT NULL DEFAULT 1,                -- parmak izi her değiştiğinde artar
  changed_at INT UNSIGNED NOT NULL DEFAULT 0,         -- üyenin dışa verilen verisinin son değişim anı (updated_at)
  KEY ix_changed (changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS api_changes (              -- artımlı eşitleme akışı (GET /api/v1/changes): yalnız tür + üye numarası + an
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  type VARCHAR(20) NOT NULL,                          -- created | updated | email_changed | status_changed | consent_changed | suppressed | deleted
  user_id INT UNSIGNED NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  KEY ix_created (created_at),
  KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS api_push (                 -- eşitleme (itme) paketleri: teslimat günlüğü + yeniden deneme kuyruğu (KİŞİSEL VERİ YOK: paket içeriği saklanmaz, aralıklardan yeniden üretilir)
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  batch CHAR(16) NOT NULL,
  from_id BIGINT UNSIGNED NOT NULL DEFAULT 0,         -- değişiklik akışı aralığı (from_id, to_id]
  to_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sup_from VARCHAR(220) NOT NULL DEFAULT '',          -- engel listesi aralığı: «güncelleme_anı|adres» imleci
  sup_to VARCHAR(220) NOT NULL DEFAULT '',
  n_changes INT UNSIGNED NOT NULL DEFAULT 0,
  n_sup INT UNSIGNED NOT NULL DEFAULT 0,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  state ENUM('pending','sent','dead','skipped') NOT NULL DEFAULT 'pending',
  code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ms INT UNSIGNED NOT NULL DEFAULT 0,
  error VARCHAR(200) NOT NULL DEFAULT '',
  created_at INT UNSIGNED NOT NULL,
  next_try INT UNSIGNED NOT NULL DEFAULT 0,
  done_at INT UNSIGNED NOT NULL DEFAULT 0,
  KEY ix_state (state, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TEMALAR (Yönetim → Görünüm → Temalar; app/lib/theme.php): yerleşik 3 tema ilk kullanımda kendiliğinden eklenir.
CREATE TABLE IF NOT EXISTS themes (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  slug VARCHAR(40) NOT NULL,                          -- <html data-theme="slug"> ve /tema/sec/<slug>/ (yerleşik koyu temanın slug'ı bilerek «dark»)
  baslik VARCHAR(80) NOT NULL,
  yerlesik TINYINT(1) NOT NULL DEFAULT 0,             -- 1 = yerleşik: silinemez, «Varsayılana dön» ile ilk hâline gelir
  etkin TINYINT(1) NOT NULL DEFAULT 1,
  sira INT NOT NULL DEFAULT 0,
  `mod` VARCHAR(5) NOT NULL DEFAULT 'light',          -- light | dark → CSS color-scheme (MySQL'de MOD ayrılmış sözcüktür: hep ters tırnakla)
  vars MEDIUMTEXT NOT NULL,                           -- JSON: {"--card":"#ffffff", …} (izinli değişken adları)
  olusturma INT UNSIGNED NOT NULL DEFAULT 0,
  guncelleme INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_slug (slug),
  KEY ix_etkin (etkin, sira)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ÜYE TEMİZLİĞİ (app/lib/user_cleanup*.php, app/routes_adm_temizlik.php): IP kayıtları, süreli IP yasakları, yanlış-alarm (beyaz) listesi, bekleme sayacı, işlem günlüğü.
-- (Tablolar ve users.discouraged sütunu ucl_ensure_schema() ile de kendiliğinden kurulur.)
CREATE TABLE IF NOT EXISTS user_ips (                       -- üyenin IP'leri: kayıt/giriş/mesajda en çok günde bir güncellenir; saklama süresi ayarlıdır (cleanup_ip_retention_days)
  user_id INT UNSIGNED NOT NULL,
  ip VARCHAR(45) NOT NULL,
  first_at INT UNSIGNED NOT NULL,
  last_at INT UNSIGNED NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 1,
  source VARCHAR(12) NOT NULL DEFAULT '',                   -- register | login | post | import
  PRIMARY KEY (user_id, ip),
  KEY ix_ip (ip, last_at),
  KEY ix_last (last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ip_bans (                        -- yönetimden verilen IP yasağı / yıldırması (aktif «ban» satırları banned_ips ayarındaki işaretli bloğa yansır)
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ip VARCHAR(64) NOT NULL,                                  -- tek adres ya da CIDR (IPv4 ≥ /24, IPv6 ≥ /48)
  kind VARCHAR(10) NOT NULL DEFAULT 'ban',                  -- ban | discourage
  reason VARCHAR(255) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  created_at INT UNSIGNED NOT NULL,
  expires_at INT UNSIGNED NOT NULL DEFAULT 0,               -- 0 = kalıcı; süresi dolan kayıt kendiliğinden düşer
  UNIQUE KEY uq_ip (ip, kind),
  KEY ix_exp (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS cleanup_whitelist (              -- «yanlış alarm»: raporlarda kalıcı listelenmez, otomatik silinmez
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  by_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  created_at INT UNSIGNED NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS cleanup_pending (                -- e-postası geri dönen üyeler: ilk fark edilme zamanı (bekleme süresi sayacı)
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  email VARCHAR(190) NOT NULL DEFAULT '',
  kind VARCHAR(12) NOT NULL DEFAULT 'bounce',
  since INT UNSIGNED NOT NULL,
  KEY ix_since (since)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS cleanup_log (                    -- toplu işlem günlüğü (kim, ne, kaç, ne zaman); üye başına ayrıca mod_log
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL DEFAULT 0,                  -- 0 = zamanlanmış görev
  action VARCHAR(30) NOT NULL,
  affected INT UNSIGNED NOT NULL DEFAULT 0,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  source VARCHAR(12) NOT NULL DEFAULT '',                   -- panel | cron
  created_at INT UNSIGNED NOT NULL,
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
