-- SHE IGNITES ACTIVE & CO — database schema
-- MariaDB 10.4+ / MySQL 8, InnoDB, utf8mb4_unicode_ci, Asia/Kolkata

CREATE DATABASE IF NOT EXISTS `sheignites` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `sheignites`;

SET time_zone = '+05:30';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS campaigns, stock_journal, audit_log, email_log, email_queue, payment_transactions, order_items, orders,
  customer_addresses, password_resets, customers, coupons, banners, pages, product_variants, product_images,
  products, categories, pincode_rules, newsletter_subscribers, contact_messages, admin_users, settings;

CREATE TABLE settings (
  `key`      VARCHAR(80)  NOT NULL PRIMARY KEY,
  `value`    TEXT         NULL,
  updated_at DATETIME     NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('owner','manager','staff') NOT NULL DEFAULT 'manager',
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at DATETIME     NULL,
  created_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  parent_id  INT UNSIGNED NULL,
  name       VARCHAR(120) NOT NULL,
  slug       VARCHAR(140) NOT NULL UNIQUE,
  icon       VARCHAR(40)  NULL COMMENT 'inline SVG icon key used by the storefront',
  image      VARCHAR(255) NULL,
  description VARCHAR(500) NULL,
  sort       INT          NOT NULL DEFAULT 0,
  show_home  TINYINT(1)   NOT NULL DEFAULT 1,
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  INDEX (parent_id), INDEX (sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_id  INT UNSIGNED NOT NULL,
  name         VARCHAR(190) NOT NULL,
  slug         VARCHAR(200) NOT NULL UNIQUE,
  sku          VARCHAR(60)  NOT NULL,
  short_desc   VARCHAR(500) NULL,
  description  MEDIUMTEXT   NULL,
  fabric       VARCHAR(255) NULL,
  care         VARCHAR(500) NULL,
  fit_notes    VARCHAR(500) NULL,
  price        DECIMAL(10,2) NOT NULL,
  mrp          DECIMAL(10,2) NOT NULL,
  gst_rate     DECIMAL(5,2)  NOT NULL DEFAULT 5.00,
  hsn          VARCHAR(12)   NULL,
  stock        INT           NOT NULL DEFAULT 0,
  weight_grams INT           NOT NULL DEFAULT 300,
  featured     TINYINT(1)    NOT NULL DEFAULT 0,
  new_arrival  TINYINT(1)    NOT NULL DEFAULT 0,
  best_seller  TINYINT(1)    NOT NULL DEFAULT 0,
  series       VARCHAR(60)   NULL COMMENT 'home page series grouping e.g. Dress, Jumpsuit, Set',
  tags         VARCHAR(255)  NULL,
  active       TINYINT(1)    NOT NULL DEFAULT 1,
  views        INT UNSIGNED  NOT NULL DEFAULT 0,
  sold         INT UNSIGNED  NOT NULL DEFAULT 0,
  created_at   DATETIME      NOT NULL,
  updated_at   DATETIME      NULL,
  INDEX (category_id), INDEX (active), INDEX (featured), INDEX (new_arrival), INDEX (best_seller), INDEX (series),
  FULLTEXT KEY ft_search (name, short_desc, tags),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_images (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  path       VARCHAR(255) NOT NULL,
  alt        VARCHAR(190) NULL,
  sort       INT          NOT NULL DEFAULT 0,
  INDEX (product_id),
  CONSTRAINT fk_images_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_variants (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  size        VARCHAR(20)  NULL,
  color       VARCHAR(40)  NULL,
  color_hex   VARCHAR(9)   NULL,
  sku         VARCHAR(60)  NULL,
  price_delta DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock       INT          NOT NULL DEFAULT 0,
  sort        INT          NOT NULL DEFAULT 0,
  INDEX (product_id),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE banners (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  position  VARCHAR(40)  NOT NULL COMMENT 'hero | strip | collection | sale',
  title     VARCHAR(190) NULL,
  subtitle  VARCHAR(255) NULL,
  eyebrow   VARCHAR(120) NULL,
  cta_text  VARCHAR(60)  NULL,
  link      VARCHAR(255) NULL,
  image     VARCHAR(255) NULL,
  bg_color  VARCHAR(20)  NULL,
  sort      INT          NOT NULL DEFAULT 0,
  active    TINYINT(1)   NOT NULL DEFAULT 1,
  starts_at DATETIME     NULL,
  ends_at   DATETIME     NULL,
  INDEX (position, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupons (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(40)  NOT NULL UNIQUE,
  title         VARCHAR(120) NULL,
  description   VARCHAR(255) NULL,
  type          ENUM('percent','fixed','free_shipping') NOT NULL DEFAULT 'percent',
  value         DECIMAL(10,2) NOT NULL DEFAULT 0,
  min_order     DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_discount  DECIMAL(10,2) NOT NULL DEFAULT 0,
  usage_limit   INT          NOT NULL DEFAULT 0,
  used_count    INT          NOT NULL DEFAULT 0,
  per_user_limit INT         NOT NULL DEFAULT 0,
  category_ids  VARCHAR(255) NULL,
  show_on_site  TINYINT(1)   NOT NULL DEFAULT 1,
  starts_at     DATETIME     NULL,
  ends_at       DATETIME     NULL,
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  phone         VARCHAR(20)  NULL,
  password_hash VARCHAR(255) NOT NULL,
  newsletter    TINYINT(1)   NOT NULL DEFAULT 0,
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at DATETIME     NULL,
  created_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  token_hash  CHAR(64)     NOT NULL,
  expires_at  DATETIME     NOT NULL,
  used_at     DATETIME     NULL,
  INDEX (token_hash),
  CONSTRAINT fk_reset_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_addresses (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  label       VARCHAR(40)  NULL,
  name        VARCHAR(120) NOT NULL,
  phone       VARCHAR(20)  NOT NULL,
  address1    VARCHAR(190) NOT NULL,
  address2    VARCHAR(190) NULL,
  landmark    VARCHAR(120) NULL,
  city        VARCHAR(80)  NOT NULL,
  state       VARCHAR(80)  NOT NULL,
  pincode     CHAR(6)      NOT NULL,
  is_default  TINYINT(1)   NOT NULL DEFAULT 0,
  INDEX (customer_id),
  CONSTRAINT fk_address_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_no         VARCHAR(20)  NOT NULL UNIQUE,
  customer_id      INT UNSIGNED NULL,
  name             VARCHAR(120) NOT NULL,
  email            VARCHAR(190) NOT NULL,
  phone            VARCHAR(20)  NOT NULL,
  address1         VARCHAR(190) NOT NULL,
  address2         VARCHAR(190) NULL,
  landmark         VARCHAR(120) NULL,
  city             VARCHAR(80)  NOT NULL,
  state            VARCHAR(80)  NOT NULL,
  pincode          CHAR(6)      NOT NULL,
  country          CHAR(2)      NOT NULL DEFAULT 'IN',
  subtotal         DECIMAL(10,2) NOT NULL,
  discount         DECIMAL(10,2) NOT NULL DEFAULT 0,
  coupon_code      VARCHAR(40)  NULL,
  shipping_fee     DECIMAL(10,2) NOT NULL DEFAULT 0,
  cod_fee          DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax              DECIMAL(10,2) NOT NULL DEFAULT 0,
  total            DECIMAL(10,2) NOT NULL,
  payment_method   ENUM('online','cod') NOT NULL DEFAULT 'online',
  payment_gateway  VARCHAR(20)  NULL,
  payment_status   ENUM('pending','paid','failed','refunded','cod') NOT NULL DEFAULT 'pending',
  gateway_order_id VARCHAR(80)  NULL,
  gateway_payment_id VARCHAR(80) NULL,
  paid_at          DATETIME     NULL,
  status           ENUM('placed','confirmed','packed','shipped','delivered','cancelled','returned') NOT NULL DEFAULT 'placed',
  courier          VARCHAR(80)  NULL,
  tracking_no      VARCHAR(80)  NULL,
  tracking_url     VARCHAR(255) NULL,
  shipped_at       DATETIME     NULL,
  delivered_at     DATETIME     NULL,
  cancelled_at     DATETIME     NULL,
  cancel_reason    VARCHAR(255) NULL,
  customer_note    VARCHAR(500) NULL,
  admin_note       TEXT         NULL,
  invoice_no       VARCHAR(30)  NULL,
  place_of_supply  VARCHAR(80)  NULL,
  ip               VARCHAR(45)  NULL,
  created_at       DATETIME     NOT NULL,
  updated_at       DATETIME     NULL,
  INDEX (customer_id), INDEX (status), INDEX (payment_status), INDEX (created_at), INDEX (email),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  variant_id INT UNSIGNED NULL,
  name       VARCHAR(190) NOT NULL,
  sku        VARCHAR(60)  NULL,
  size       VARCHAR(20)  NULL,
  color      VARCHAR(40)  NULL,
  image      VARCHAR(255) NULL,
  qty        INT          NOT NULL,
  price      DECIMAL(10,2) NOT NULL,
  gst_rate   DECIMAL(5,2)  NOT NULL DEFAULT 0,
  hsn        VARCHAR(12)   NULL,
  tax        DECIMAL(10,2) NOT NULL DEFAULT 0,
  total      DECIMAL(10,2) NOT NULL,
  INDEX (order_id), INDEX (product_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_transactions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED NOT NULL,
  gateway     VARCHAR(20)  NOT NULL,
  event       VARCHAR(40)  NOT NULL,
  status      VARCHAR(30)  NOT NULL,
  gateway_ref VARCHAR(120) NULL,
  amount      DECIMAL(10,2) NULL,
  raw         MEDIUMTEXT   NULL,
  created_at  DATETIME     NOT NULL,
  INDEX (order_id), INDEX (gateway_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pincode_rules (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  label       VARCHAR(80)  NOT NULL,
  pin_from    INT UNSIGNED NOT NULL,
  pin_to      INT UNSIGNED NOT NULL,
  serviceable TINYINT(1)   NOT NULL DEFAULT 1,
  cod         TINYINT(1)   NOT NULL DEFAULT 1,
  eta_days    VARCHAR(20)  NULL,
  INDEX (pin_from, pin_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pages (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug       VARCHAR(80)  NOT NULL UNIQUE,
  title      VARCHAR(190) NOT NULL,
  body       MEDIUMTEXT   NULL COMMENT 'HTML',
  show_footer TINYINT(1)  NOT NULL DEFAULT 1,
  sort       INT          NOT NULL DEFAULT 0,
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at DATETIME     NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_subscribers (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email      VARCHAR(190) NOT NULL UNIQUE,
  source     VARCHAR(40)  NULL,
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(120) NOT NULL,
  email      VARCHAR(190) NOT NULL,
  phone      VARCHAR(20)  NULL,
  subject    VARCHAR(190) NULL,
  message    TEXT         NOT NULL,
  order_no   VARCHAR(20)  NULL,
  status     ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  ip         VARCHAR(45)  NULL,
  created_at DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_queue (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  to_email     VARCHAR(190) NOT NULL,
  to_name      VARCHAR(120) NULL,
  subject      VARCHAR(255) NOT NULL,
  body_html    MEDIUMTEXT   NOT NULL,
  type         VARCHAR(40)  NOT NULL DEFAULT 'general',
  meta         TEXT         NULL,
  status       ENUM('pending','sending','retry','sent','failed') NOT NULL DEFAULT 'pending',
  attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error   TEXT         NULL,
  scheduled_at DATETIME     NOT NULL,
  sent_at      DATETIME     NULL,
  created_at   DATETIME     NOT NULL,
  INDEX (status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_log (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  queue_id   INT UNSIGNED NULL,
  to_email   VARCHAR(190) NOT NULL,
  subject    VARCHAR(255) NOT NULL,
  attempt    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status     ENUM('sent','failed') NOT NULL,
  error      TEXT         NULL,
  created_at DATETIME     NOT NULL,
  INDEX (queue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id   INT UNSIGNED NULL,
  action     VARCHAR(80)  NOT NULL,
  entity     VARCHAR(40)  NULL,
  entity_id  VARCHAR(40)  NULL,
  meta       TEXT         NULL,
  ip         VARCHAR(45)  NULL,
  created_at DATETIME     NOT NULL,
  INDEX (admin_id), INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE IF NOT EXISTS stock_journal (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NULL,
  delta      INT          NOT NULL,
  stock_after INT         NOT NULL,
  reason     VARCHAR(120) NULL,
  admin_id   INT UNSIGNED NULL,
  created_at DATETIME     NOT NULL,
  INDEX (product_id), INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaigns (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subject    VARCHAR(255) NOT NULL,
  body_html  MEDIUMTEXT   NOT NULL,
  audience   VARCHAR(40)  NOT NULL DEFAULT 'subscribers',
  recipients INT          NOT NULL DEFAULT 0,
  admin_id   INT UNSIGNED NULL,
  created_at DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
