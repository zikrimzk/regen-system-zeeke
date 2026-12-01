-- Admin v3 phase A3: readable activity log with request links and tamper evidence.
-- Additive only. Existing rows keep chain_hash NULL (recorded before the chain started).

ALTER TABLE audit_logs
  ADD COLUMN request_id VARCHAR(32) NULL,
  ADD COLUMN chain_prev CHAR(64) NULL,
  ADD COLUMN chain_hash CHAR(64) NULL,
  ADD INDEX idx_audit_request (request_id),
  ADD INDEX idx_audit_target (target_type, target_id, created_at);

-- One row: the newest chained entry. Locked briefly while each activity entry is written.
CREATE TABLE IF NOT EXISTS audit_chain (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  last_id BIGINT NULL,
  last_hash CHAR(64) NOT NULL,
  started_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO audit_chain (id, last_id, last_hash) VALUES (1, NULL, REPEAT('0', 64));
