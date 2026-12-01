-- Admin v3 phase A5: per-feature reset periods and validity, template prices, per-user feature blocks.
-- Additive only. Existing packages and grants keep their current behaviour (no reset, package-level expiry).

-- Per-feature rules on a package: {"ai_review": {"reset": "day", "days": 30}, ...}
ALTER TABLE token_packages ADD COLUMN feature_rules JSON NULL;

-- Snapshotted onto each granted benefit, so later package edits never change what was bought.
ALTER TABLE package_entitlements
  ADD COLUMN reset_period VARCHAR(5) NULL,
  ADD COLUMN expires_at DATETIME NULL;

-- How a design was added to the account's library: 'legacy' (earlier unlocks) or 'coin' (bought individually).
ALTER TABLE user_template_library ADD COLUMN source VARCHAR(12) NOT NULL DEFAULT 'legacy';

CREATE TABLE IF NOT EXISTS template_prices (
  template_id VARCHAR(40) NOT NULL PRIMARY KEY,
  mode VARCHAR(12) NOT NULL DEFAULT 'standard',
  coin_cost INT UNSIGNED NOT NULL DEFAULT 0,
  version INT NOT NULL DEFAULT 0,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_feature_blocks (
  user_id INT NOT NULL,
  feature_key VARCHAR(50) NOT NULL,
  reason VARCHAR(300) NOT NULL,
  expires_at DATETIME NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, feature_key),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
