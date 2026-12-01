-- Admin v3 phase A8: several downtime windows per feature with history, and Malay wording for feature and
-- maintenance messages. Additive; the single legacy downtime window per feature is moved into the new table.

ALTER TABLE feature_controls ADD COLUMN message_ms VARCHAR(300) NOT NULL DEFAULT '';

-- One row per downtime window. Ending a window early sets ends_at; cancelling an upcoming one sets cancelled_at.
CREATE TABLE IF NOT EXISTS feature_downtimes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  feature_key VARCHAR(50) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NULL,
  message VARCHAR(300) NOT NULL DEFAULT '',
  message_ms VARCHAR(300) NOT NULL DEFAULT '',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelled_at DATETIME NULL,
  cancelled_by INT NULL,
  INDEX idx_feature_downtime (feature_key, starts_at),
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
  FOREIGN KEY (cancelled_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Move each current or future legacy window into the new table, then clear the legacy columns so there is one source.
INSERT INTO feature_downtimes (feature_key, starts_at, ends_at, created_by)
  SELECT feature_key, downtime_start, downtime_end, updated_by FROM feature_controls
  WHERE downtime_start IS NOT NULL AND (downtime_end IS NULL OR downtime_end > UTC_TIMESTAMP());
UPDATE feature_controls SET downtime_start = NULL, downtime_end = NULL WHERE downtime_start IS NOT NULL;

-- The maintenance page in Malay. Empty means the English wording is shown.
ALTER TABLE maintenance_controls
  ADD COLUMN title_ms VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN message_ms VARCHAR(2000) NOT NULL DEFAULT '';
