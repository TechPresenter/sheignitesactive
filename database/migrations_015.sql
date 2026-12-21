-- Website traffic (first-party). No raw IP address and no full user agent is ever stored here, see includes/Traffic.php.
CREATE TABLE IF NOT EXISTS traffic_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  skey CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  vkey CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  consent TINYINT(1) NOT NULL DEFAULT 0,
  nocookie TINYINT(1) NOT NULL DEFAULT 0,
  is_returning TINYINT(1) NULL,
  started_at DATETIME NOT NULL,
  last_at DATETIME NOT NULL,
  left_at DATETIME NULL,
  channel VARCHAR(12) NOT NULL DEFAULT 'direct',
  source VARCHAR(80) NOT NULL DEFAULT '',
  ref_host VARCHAR(120) NULL,
  utm_source VARCHAR(80) NULL,
  utm_medium VARCHAR(80) NULL,
  utm_campaign VARCHAR(120) NULL,
  utm_content VARCHAR(120) NULL,
  utm_term VARCHAR(120) NULL,
  click_id VARCHAR(10) NULL,
  entry_path VARCHAR(190) NOT NULL DEFAULT '/',
  exit_path VARCHAR(190) NOT NULL DEFAULT '/',
  device VARCHAR(10) NOT NULL DEFAULT 'desktop',
  browser VARCHAR(24) NOT NULL DEFAULT 'Other',
  os VARCHAR(24) NOT NULL DEFAULT 'Other',
  screen VARCHAR(11) NULL,
  lang VARCHAR(12) NULL,
  site_lang CHAR(2) NULL,
  theme VARCHAR(5) NULL,
  country CHAR(2) NULL,
  views SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  engaged INT UNSIGNED NOT NULL DEFAULT 0,
  actions SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  did_product TINYINT(1) NOT NULL DEFAULT 0,
  did_add TINYINT(1) NOT NULL DEFAULT 0,
  did_checkout TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY skey (skey),
  KEY started_at (started_at),
  KEY last_at (last_at),
  KEY visitor (vkey, last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS traffic_views (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  vid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  at DATETIME NOT NULL,
  path VARCHAR(190) NOT NULL,
  missing TINYINT(1) NOT NULL DEFAULT 0,
  engaged SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  scroll TINYINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY session_view (session_id, vid),
  KEY at (at),
  CONSTRAINT fk_traffic_views FOREIGN KEY (session_id) REFERENCES traffic_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS traffic_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  at DATETIME NOT NULL,
  type VARCHAR(16) NOT NULL,
  product_id INT UNSIGNED NULL,
  qty SMALLINT UNSIGNED NULL,
  value DECIMAL(10,2) NULL,
  term VARCHAR(80) NULL,
  results INT UNSIGNED NULL,
  KEY session_type (session_id, type),
  KEY at (at),
  CONSTRAINT fk_traffic_events FOREIGN KEY (session_id) REFERENCES traffic_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS traffic_orders (
  order_id INT UNSIGNED NOT NULL PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  at DATETIME NOT NULL,
  KEY session_id (session_id),
  CONSTRAINT fk_traffic_orders FOREIGN KEY (session_id) REFERENCES traffic_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS traffic_bots (
  day DATE NOT NULL,
  name VARCHAR(40) NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (day, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS traffic_salts (
  day DATE NOT NULL PRIMARY KEY,
  salt CHAR(64) CHARACTER SET ascii NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
