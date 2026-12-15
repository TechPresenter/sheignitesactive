-- Phase 3: production hardening

CREATE TABLE IF NOT EXISTS rate_hits (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bucket     VARCHAR(40) NOT NULL,
  ip         VARCHAR(45) NOT NULL,
  created_at DATETIME    NOT NULL,
  INDEX (bucket, ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
