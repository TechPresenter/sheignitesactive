-- Phase 10: richer customer profile (phone country, WhatsApp number, photo, preferences) and email OTP sign-in
ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS phone_country    CHAR(2)      NOT NULL DEFAULT 'IN' AFTER phone,
  ADD COLUMN IF NOT EXISTS whatsapp         VARCHAR(20)  NULL AFTER phone_country,
  ADD COLUMN IF NOT EXISTS whatsapp_country CHAR(2)      NULL AFTER whatsapp,
  ADD COLUMN IF NOT EXISTS avatar           VARCHAR(255) NULL AFTER whatsapp_country,
  ADD COLUMN IF NOT EXISTS gender           VARCHAR(10)  NULL AFTER avatar,
  ADD COLUMN IF NOT EXISTS dob              DATE         NULL AFTER gender,
  ADD COLUMN IF NOT EXISTS preferences      TEXT         NULL AFTER dob;

ALTER TABLE orders ADD COLUMN IF NOT EXISTS whatsapp VARCHAR(20) NULL AFTER phone;

CREATE TABLE IF NOT EXISTS login_otps (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  code_hash   VARCHAR(255) NOT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  ip          VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL,
  KEY idx_login_otps_customer (customer_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
