-- Phase 8: location lookup cache
CREATE TABLE IF NOT EXISTS geo_cache (
  cache_key  VARCHAR(60) NOT NULL PRIMARY KEY,
  data       TEXT        NOT NULL,
  created_at DATETIME    NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
