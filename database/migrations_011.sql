-- Security: failed sign-ins (account lockout) and per-minute request counters (API throttle).
CREATE TABLE IF NOT EXISTS login_attempts (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind       VARCHAR(12)  NOT NULL,
  identifier VARCHAR(190) NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  created_at DATETIME     NOT NULL,
  KEY idx_attempt_who (kind, identifier, created_at),
  KEY idx_attempt_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_counters (
  bucket     VARCHAR(40)  NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  slot       INT UNSIGNED NOT NULL,
  hits       INT UNSIGNED NOT NULL DEFAULT 0,
  expires_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (bucket, ip, slot),
  KEY idx_counter_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
