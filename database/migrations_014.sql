-- Returns and exchanges, refunds, GST credit notes, policy versions, express and handling fees.
-- Safe to run more than once. includes/Upgrade.php applies the same file on a live site that has no shell.
CREATE TABLE IF NOT EXISTS return_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  return_no VARCHAR(20) NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  type ENUM('return','exchange') NOT NULL DEFAULT 'return',
  reason VARCHAR(30) NOT NULL,
  store_fault TINYINT(1) NOT NULL DEFAULT 0,
  details VARCHAR(1000) NULL,
  photos TEXT NULL,
  status ENUM('requested','approved','rejected','picked_up','received','inspected','completed','cancelled') NOT NULL DEFAULT 'requested',
  return_shipping DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  refund_goods DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  refund_charges DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  customer_message VARCHAR(500) NULL,
  admin_note TEXT NULL,
  restocked TINYINT(1) NOT NULL DEFAULT 0,
  stock_reserved TINYINT(1) NOT NULL DEFAULT 0,
  sr_order_id VARCHAR(40) NULL,
  sr_shipment_id VARCHAR(40) NULL,
  courier VARCHAR(80) NULL,
  awb VARCHAR(80) NULL,
  tracking_url VARCHAR(255) NULL,
  pickup_status VARCHAR(80) NULL,
  exchange_courier VARCHAR(80) NULL,
  exchange_tracking_no VARCHAR(80) NULL,
  exchange_tracking_url VARCHAR(255) NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  approved_at DATETIME NULL,
  rejected_at DATETIME NULL,
  picked_up_at DATETIME NULL,
  received_at DATETIME NULL,
  inspected_at DATETIME NULL,
  completed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY return_no (return_no),
  KEY order_id (order_id),
  KEY status (status),
  KEY awb (awb),
  CONSTRAINT fk_returns_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS return_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  return_id INT UNSIGNED NOT NULL,
  order_item_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  accepted_qty INT UNSIGNED NULL,
  exchange_variant_id INT UNSIGNED NULL,
  exchange_size VARCHAR(20) NULL,
  exchange_color VARCHAR(40) NULL,
  refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  KEY return_id (return_id),
  KEY order_item_id (order_item_id),
  CONSTRAINT fk_return_items_return FOREIGN KEY (return_id) REFERENCES return_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS refunds (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  refund_no VARCHAR(20) NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  return_id INT UNSIGNED NULL,
  kind ENUM('cancellation','return','other') NOT NULL DEFAULT 'other',
  amount DECIMAL(10,2) NOT NULL,
  method ENUM('original','upi','bank') NOT NULL DEFAULT 'original',
  gateway VARCHAR(20) NULL,
  gateway_ref VARCHAR(120) NULL,
  attempt INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','processing','done','failed') NOT NULL DEFAULT 'pending',
  note VARCHAR(500) NULL,
  last_error VARCHAR(255) NULL,
  admin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  initiated_at DATETIME NULL,
  done_at DATETIME NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY refund_no (refund_no),
  KEY order_id (order_id),
  KEY return_id (return_id),
  KEY status (status),
  CONSTRAINT fk_refunds_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A credit note is a tax record: it keeps its own copy of every figure and is not deleted with the order.
CREATE TABLE IF NOT EXISTS credit_notes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  note_no VARCHAR(30) NOT NULL,
  seq INT UNSIGNED NOT NULL,
  order_id INT UNSIGNED NOT NULL,
  order_no VARCHAR(20) NOT NULL,
  refund_id INT UNSIGNED NULL,
  return_id INT UNSIGNED NULL,
  invoice_no VARCHAR(30) NOT NULL,
  invoice_date DATETIME NULL,
  customer VARCHAR(120) NOT NULL,
  place_of_supply VARCHAR(80) NOT NULL,
  inter_state TINYINT(1) NOT NULL DEFAULT 1,
  taxable DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  cgst DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  sgst DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  igst DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  charges DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL,
  reason VARCHAR(190) NULL,
  snapshot MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY note_no (note_no),
  KEY seq (seq),
  UNIQUE KEY refund_id (refund_id),
  KEY order_id (order_id),
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Superseded policy texts: what a page said before it was changed, who changed it and when.
CREATE TABLE IF NOT EXISTS page_versions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  page_id INT UNSIGNED NOT NULL,
  slug VARCHAR(80) NOT NULL,
  version INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  body MEDIUMTEXT NULL,
  effective_from DATE NULL,
  replaced_by VARCHAR(120) NULL,
  replaced_at DATETIME NOT NULL,
  KEY page_id (page_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pages ADD COLUMN IF NOT EXISTS effective_from DATE NULL AFTER active;
ALTER TABLE pages ADD COLUMN IF NOT EXISTS version INT UNSIGNED NOT NULL DEFAULT 1 AFTER effective_from;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS express_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER cod_fee;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS handling_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER express_fee;
