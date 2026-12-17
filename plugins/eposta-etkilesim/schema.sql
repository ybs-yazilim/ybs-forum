CREATE TABLE IF NOT EXISTS em_sends (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  camp VARCHAR(16) NOT NULL,
  ref VARCHAR(16) NOT NULL DEFAULT '',
  queue_id INT UNSIGNED NOT NULL DEFAULT 0,
  created_at INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_send (user_id, camp, ref),
  KEY ix_camp (camp, created_at),
  KEY ix_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
