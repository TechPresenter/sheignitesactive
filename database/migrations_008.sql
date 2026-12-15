-- Phase 9: shoppable reels (vertical videos linked to products)
CREATE TABLE IF NOT EXISTS reels (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title      VARCHAR(160) NOT NULL,
  caption    VARCHAR(500) NULL,
  video      VARCHAR(255) NULL,
  video_url  VARCHAR(500) NULL,
  poster     VARCHAR(255) NULL,
  duration   SMALLINT UNSIGNED NULL,
  active     TINYINT(1) NOT NULL DEFAULT 1,
  is_demo    TINYINT(1) NOT NULL DEFAULT 0,
  sort       INT NOT NULL DEFAULT 0,
  views      INT UNSIGNED NOT NULL DEFAULT 0,
  likes      INT UNSIGNED NOT NULL DEFAULT 0,
  shares     INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_reels_active (active, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reel_products (
  reel_id    INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  sort       INT NOT NULL DEFAULT 0,
  PRIMARY KEY (reel_id, product_id),
  KEY idx_reel_products_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reel_likes (
  reel_id    INT UNSIGNED NOT NULL,
  visitor    CHAR(32) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (reel_id, visitor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reel_comments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reel_id     INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  name        VARCHAR(60) NOT NULL,
  body        VARCHAR(500) NOT NULL,
  status      ENUM('pending','approved','hidden') NOT NULL DEFAULT 'pending',
  visitor     CHAR(32) NULL,
  ip          VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL,
  KEY idx_reel_comments (reel_id, status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reel_events (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reel_id    INT UNSIGNED NOT NULL,
  type       ENUM('view','click','add_to_cart','purchase','share') NOT NULL,
  product_id INT UNSIGNED NULL,
  order_id   INT UNSIGNED NULL,
  amount     DECIMAL(10,2) NULL,
  visitor    CHAR(32) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_reel_events_reel (reel_id, type, created_at),
  KEY idx_reel_events_time (created_at, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
