-- Phase 5: full-width image banners
ALTER TABLE banners ADD COLUMN IF NOT EXISTS image_mobile VARCHAR(255) NULL AFTER image, ADD COLUMN IF NOT EXISTS show_text TINYINT(1) NOT NULL DEFAULT 1 AFTER bg_color;
