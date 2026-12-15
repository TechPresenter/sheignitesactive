-- Phase 4: chat designer, analytics and custom answers
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS intent VARCHAR(40) NULL, ADD COLUMN IF NOT EXISTS source VARCHAR(10) NULL, ADD COLUMN IF NOT EXISTS feedback TINYINT NULL;
ALTER TABLE chat_sessions ADD COLUMN IF NOT EXISTS page VARCHAR(190) NULL, ADD COLUMN IF NOT EXISTS opened TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS chat_events (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NULL,
  type       VARCHAR(30)  NOT NULL,
  ref        VARCHAR(190) NULL,
  created_at DATETIME     NOT NULL,
  INDEX (type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_faqs (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  question   VARCHAR(255) NOT NULL,
  keywords   VARCHAR(255) NOT NULL COMMENT 'comma separated words or phrases that trigger this answer',
  answer     TEXT         NOT NULL,
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  hits       INT          NOT NULL DEFAULT 0,
  sort       INT          NOT NULL DEFAULT 0,
  updated_at DATETIME     NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
