-- Where landing page visits come from, counted per day. Only a source name, a medium and an optional campaign name are stored:
-- no addresses, no full referrer URLs, no personal identifiers. Additive; nothing is dropped.
CREATE TABLE IF NOT EXISTS landing_source_daily (
  day DATE NOT NULL,
  source VARCHAR(80) NOT NULL,
  medium VARCHAR(24) NOT NULL,
  campaign VARCHAR(80) NOT NULL DEFAULT '',
  page_views INT UNSIGNED NOT NULL DEFAULT 0,
  visitors INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (day, source, medium, campaign),
  INDEX idx_landing_source_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
