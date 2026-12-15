-- Phase 2: reviews, carts, chat, automations, WhatsApp, shipping, SEO
CREATE TABLE IF NOT EXISTS reviews (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  order_id    INT UNSIGNED NULL,
  name        VARCHAR(120) NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  title       VARCHAR(160) NULL,
  body        TEXT         NULL,
  verified    TINYINT(1)   NOT NULL DEFAULT 0,
  status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reply       TEXT         NULL,
  replied_at  DATETIME     NULL,
  created_at  DATETIME     NOT NULL,
  INDEX (product_id, status), INDEX (customer_id), INDEX (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS carts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token        CHAR(32)     NOT NULL UNIQUE,
  session_id   VARCHAR(128) NULL,
  customer_id  INT UNSIGNED NULL,
  email        VARCHAR(190) NULL,
  phone        VARCHAR(20)  NULL,
  name         VARCHAR(120) NULL,
  items        MEDIUMTEXT   NOT NULL,
  item_count   INT          NOT NULL DEFAULT 0,
  subtotal     DECIMAL(10,2) NOT NULL DEFAULT 0,
  status       ENUM('active','abandoned','recovered','converted') NOT NULL DEFAULT 'active',
  abandoned_at DATETIME     NULL,
  recovered_at DATETIME     NULL,
  order_no     VARCHAR(20)  NULL,
  created_at   DATETIME     NOT NULL,
  updated_at   DATETIME     NOT NULL,
  INDEX (session_id), INDEX (customer_id), INDEX (status, updated_at), INDEX (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_sessions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token       CHAR(32)     NOT NULL UNIQUE,
  customer_id INT UNSIGNED NULL,
  ip          VARCHAR(45)  NULL,
  messages    INT          NOT NULL DEFAULT 0,
  tokens_used INT          NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL,
  last_at     DATETIME     NOT NULL,
  INDEX (last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NOT NULL,
  role       ENUM('user','assistant') NOT NULL,
  content    TEXT         NOT NULL,
  products   TEXT         NULL,
  created_at DATETIME     NOT NULL,
  INDEX (session_id),
  CONSTRAINT fk_chat_session FOREIGN KEY (session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS automations (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `key`         VARCHAR(60)  NOT NULL UNIQUE,
  name          VARCHAR(120) NOT NULL,
  description   VARCHAR(255) NULL,
  trigger_event VARCHAR(40)  NOT NULL,
  channel       ENUM('email','whatsapp') NOT NULL DEFAULT 'email',
  enabled       TINYINT(1)   NOT NULL DEFAULT 1,
  delay_minutes INT          NOT NULL DEFAULT 0,
  subject       VARCHAR(255) NULL,
  body_html     MEDIUMTEXT   NULL,
  wa_template   VARCHAR(120) NULL,
  wa_language   VARCHAR(10)  NULL,
  wa_params     VARCHAR(500) NULL,
  sent_count    INT          NOT NULL DEFAULT 0,
  sort          INT          NOT NULL DEFAULT 0,
  updated_at    DATETIME     NULL,
  INDEX (trigger_event, enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS automation_jobs (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  automation_id INT UNSIGNED NOT NULL,
  order_id      INT UNSIGNED NULL,
  customer_id   INT UNSIGNED NULL,
  cart_id       INT UNSIGNED NULL,
  to_email      VARCHAR(190) NULL,
  to_phone      VARCHAR(20)  NULL,
  context       MEDIUMTEXT   NULL,
  run_at        DATETIME     NOT NULL,
  status        ENUM('pending','done','skipped','failed') NOT NULL DEFAULT 'pending',
  result        VARCHAR(500) NULL,
  created_at    DATETIME     NOT NULL,
  done_at       DATETIME     NULL,
  INDEX (status, run_at), INDEX (automation_id), INDEX (order_id), INDEX (cart_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_log (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  to_phone    VARCHAR(20)  NOT NULL,
  template    VARCHAR(120) NULL,
  params      TEXT         NULL,
  source      VARCHAR(60)  NULL COMMENT 'automation key or campaign id',
  status      ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  provider_id VARCHAR(80)  NULL,
  error       VARCHAR(500) NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  scheduled_at DATETIME    NOT NULL,
  sent_at     DATETIME     NULL,
  created_at  DATETIME     NOT NULL,
  INDEX (status, scheduled_at), INDEX (source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pincode_cache (
  pincode    CHAR(6)     NOT NULL PRIMARY KEY,
  serviceable TINYINT(1) NOT NULL,
  cod        TINYINT(1)  NOT NULL DEFAULT 0,
  eta_days   VARCHAR(20) NULL,
  courier    VARCHAR(80) NULL,
  checked_at DATETIME    NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE products   ADD COLUMN IF NOT EXISTS meta_title VARCHAR(190) NULL, ADD COLUMN IF NOT EXISTS meta_description VARCHAR(320) NULL, ADD COLUMN IF NOT EXISTS cost_price DECIMAL(10,2) NULL, ADD COLUMN IF NOT EXISTS low_stock_at INT NOT NULL DEFAULT 5;
ALTER TABLE categories ADD COLUMN IF NOT EXISTS meta_title VARCHAR(190) NULL, ADD COLUMN IF NOT EXISTS meta_description VARCHAR(320) NULL;
ALTER TABLE customers  ADD COLUMN IF NOT EXISTS whatsapp_optin TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS notes TEXT NULL, ADD COLUMN IF NOT EXISTS tags VARCHAR(255) NULL;
ALTER TABLE orders     ADD COLUMN IF NOT EXISTS whatsapp_optin TINYINT(1) NOT NULL DEFAULT 1, ADD COLUMN IF NOT EXISTS sr_order_id VARCHAR(40) NULL, ADD COLUMN IF NOT EXISTS sr_shipment_id VARCHAR(40) NULL, ADD COLUMN IF NOT EXISTS label_url VARCHAR(500) NULL, ADD COLUMN IF NOT EXISTS shipping_status VARCHAR(80) NULL, ADD COLUMN IF NOT EXISTS refund_amount DECIMAL(10,2) NULL, ADD COLUMN IF NOT EXISTS refunded_at DATETIME NULL, ADD COLUMN IF NOT EXISTS cart_token CHAR(32) NULL;
ALTER TABLE campaigns  ADD COLUMN IF NOT EXISTS channel VARCHAR(20) NOT NULL DEFAULT 'email', ADD COLUMN IF NOT EXISTS wa_template VARCHAR(120) NULL;
