-- Live "people viewing this product" counter: one row per visitor per product, refreshed by a heartbeat.
CREATE TABLE IF NOT EXISTS product_viewers (
  product_id INT UNSIGNED NOT NULL,
  visitor CHAR(40) NOT NULL,
  seen_at DATETIME NOT NULL,
  PRIMARY KEY (product_id, visitor),
  KEY idx_viewers_seen (seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
