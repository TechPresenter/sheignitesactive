-- Phase 6: blog, public FAQs, Hindi category names
CREATE TABLE IF NOT EXISTS blog_posts (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title            VARCHAR(190) NOT NULL,
  slug             VARCHAR(200) NOT NULL UNIQUE,
  excerpt          VARCHAR(320) NULL,
  body             MEDIUMTEXT   NULL,
  cover            VARCHAR(255) NULL,
  author           VARCHAR(80)  NULL,
  tags             VARCHAR(190) NULL,
  status           ENUM('draft','published') NOT NULL DEFAULT 'draft',
  published_at     DATETIME     NULL,
  meta_title       VARCHAR(190) NULL,
  meta_description VARCHAR(320) NULL,
  views            INT UNSIGNED NOT NULL DEFAULT 0,
  created_at       DATETIME     NOT NULL,
  updated_at       DATETIME     NULL,
  INDEX (status, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE chat_faqs ADD COLUMN IF NOT EXISTS category VARCHAR(60) NULL AFTER question, ADD COLUMN IF NOT EXISTS show_public TINYINT(1) NOT NULL DEFAULT 1 AFTER active;
ALTER TABLE categories ADD COLUMN IF NOT EXISTS name_hi VARCHAR(120) NULL AFTER name;
