-- Kerjayaku combined upgrade: migrations 030 to 043, in order.
-- Use this on a database that already has migrations up to 029 and has NOT yet applied any of 030-043.
-- Back up the database first. Run it once; it is not meant to be repeated (the ADD COLUMN statements stop with an error if a column already exists).
-- A fresh, empty database should use schema.sql instead.

-- ============================================================
-- 030_payment_order_cancellation.sql
-- ============================================================
-- Preserve cancelled checkouts for provider reconciliation and payment history audits.
ALTER TABLE payment_orders
  MODIFY COLUMN state ENUM('creating','pending','unavailable','failed','paid','cancelled') NOT NULL DEFAULT 'creating';

-- ============================================================
-- 031_mochi_conversations.sql
-- ============================================================
CREATE TABLE IF NOT EXISTS mochi_conversations (
    user_id INT NOT NULL PRIMARY KEY,
    conversation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    state JSON NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX idx_mochi_conversation_expiry (expires_at),
    CONSTRAINT fk_mochi_conversation_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 032_admin_access_security.sql
-- ============================================================
-- Admin v3 phase A2: two-factor sign-in, lockout, network allowlist, roles and admin sessions.
-- Additive only. Existing admins keep their current capabilities (stored as grants) until a role is assigned.

CREATE TABLE IF NOT EXISTS admin_roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(300) NOT NULL DEFAULT '',
  built_in TINYINT(1) NOT NULL DEFAULT 0,
  capabilities JSON NOT NULL,
  version INT NOT NULL DEFAULT 1,
  updated_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE admins
  ADD COLUMN role_id INT NULL AFTER role,
  ADD COLUMN totp_secret VARCHAR(255) NULL,
  ADD COLUMN totp_enabled_at DATETIME NULL,
  ADD COLUMN totp_last_step BIGINT NULL,
  ADD COLUMN failed_logins SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN locked_until DATETIME NULL,
  ADD COLUMN allowed_networks VARCHAR(1000) NULL,
  ADD CONSTRAINT fk_admin_role FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE SET NULL;

-- 'grant' adds a capability on top of the role; 'deny' removes one the role would give.
ALTER TABLE admin_permissions
  ADD COLUMN effect VARCHAR(5) NOT NULL DEFAULT 'grant';

CREATE TABLE IF NOT EXISTS admin_recovery_codes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY idx_admin_recovery_code (admin_id, code_hash),
  FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_sessions (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  key_hash CHAR(64) NOT NULL UNIQUE,
  ip_hash CHAR(64) NOT NULL,
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at DATETIME NULL,
  revoked_reason VARCHAR(60) NULL,
  INDEX idx_admin_sessions_owner (admin_id, revoked_at, last_seen_at),
  FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 033_activity_log.sql
-- ============================================================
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

-- ============================================================
-- 034_user_management.sql
-- ============================================================
-- Admin v3 phase A4: internal notes, tags and saved user segments. Additive only.

CREATE TABLE IF NOT EXISTS user_notes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  admin_id INT NULL,
  body VARCHAR(2000) NOT NULL,
  pinned TINYINT(1) NOT NULL DEFAULT 0,
  version INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_user_notes_user (user_id, deleted_at, pinned, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_tags (
  user_id INT NOT NULL,
  tag VARCHAR(30) NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, tag),
  INDEX idx_user_tags_tag (tag),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_segments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(300) NOT NULL DEFAULT '',
  filters JSON NOT NULL,
  version INT NOT NULL DEFAULT 1,
  created_by INT NULL,
  updated_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
  FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 035_pricing_engine.sql
-- ============================================================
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

-- ============================================================
-- 036_promotions.sql
-- ============================================================
-- Admin v3 phase A6: coupons and automatic offers, segment-targeted campaigns, scheduled price changes.
-- Additive only. Existing orders, campaigns and prices keep their current behaviour.

-- A promotion is a coupon when it has a code, or an automatic offer when code is NULL.
-- Benefits can combine: a discount (percent or fixed sen off), bonus Coin and extra validity days.
CREATE TABLE IF NOT EXISTS promotions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  code VARCHAR(32) CHARACTER SET ascii COLLATE ascii_general_ci NULL UNIQUE,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  discount_type VARCHAR(8) NOT NULL DEFAULT 'none',
  discount_value INT UNSIGNED NOT NULL DEFAULT 0,
  bonus_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  extra_days INT UNSIGNED NOT NULL DEFAULT 0,
  package_ids JSON NULL,
  segment_id INT NULL,
  first_purchase_only TINYINT(1) NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  total_limit INT UNSIGNED NULL,
  per_user_limit INT UNSIGNED NOT NULL DEFAULT 1,
  version INT NOT NULL DEFAULT 1,
  created_by INT NULL,
  updated_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_promotion_live (status, starts_at, ends_at),
  FOREIGN KEY (segment_id) REFERENCES user_segments(id) ON DELETE RESTRICT,
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
  FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per checkout that used a promotion. Whether it counts toward limits follows the order state.
CREATE TABLE IF NOT EXISTS promotion_redemptions (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  promotion_id INT NOT NULL,
  user_id INT NULL,
  order_id BIGINT NOT NULL UNIQUE,
  discount_minor INT UNSIGNED NOT NULL DEFAULT 0,
  bonus_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  extra_days INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_redemption_user (promotion_id, user_id),
  FOREIGN KEY (promotion_id) REFERENCES promotions(id) ON DELETE RESTRICT,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (order_id) REFERENCES payment_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Orders remember the price before the promotion and what it took off.
ALTER TABLE payment_orders
  ADD COLUMN promotion_id INT NULL,
  ADD COLUMN list_price_minor INT UNSIGNED NULL,
  ADD COLUMN discount_minor INT UNSIGNED NOT NULL DEFAULT 0;

-- Campaigns can target a saved segment and promote an offer.
ALTER TABLE campaigns
  ADD COLUMN segment_id INT NULL,
  ADD COLUMN promotion_id INT NULL;

-- Price changes that apply at a set time: a package price, a feature price rule or a template price rule.
CREATE TABLE IF NOT EXISTS price_schedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  target_type VARCHAR(10) NOT NULL,
  target_key VARCHAR(60) NOT NULL,
  changes JSON NOT NULL,
  run_at DATETIME NOT NULL,
  state VARCHAR(10) NOT NULL DEFAULT 'scheduled',
  note VARCHAR(300) NOT NULL DEFAULT '',
  result VARCHAR(300) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  applied_at DATETIME NULL,
  INDEX idx_schedule_due (state, run_at),
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Built-in roles: finance manages promotions; content and marketing can see them to link offers in campaigns.
UPDATE admin_roles SET capabilities = JSON_ARRAY_APPEND(JSON_ARRAY_APPEND(capabilities, '$', 'promotions.view'), '$', 'promotions.manage'), version = version + 1
  WHERE slug = 'finance' AND built_in = 1 AND NOT JSON_CONTAINS(capabilities, '"promotions.view"');
UPDATE admin_roles SET capabilities = JSON_ARRAY_APPEND(capabilities, '$', 'promotions.view'), version = version + 1
  WHERE slug = 'content_marketing' AND built_in = 1 AND NOT JSON_CONTAINS(capabilities, '"promotions.view"');
UPDATE admin_roles SET capabilities = JSON_ARRAY_APPEND(capabilities, '$', 'promotions.view'), version = version + 1
  WHERE slug = 'auditor' AND built_in = 1 AND NOT JSON_CONTAINS(capabilities, '"promotions.view"');

-- ============================================================
-- 037_email.sql
-- ============================================================
-- Admin v3 phase A7: editable email templates (English and Malay), broadcasts with segments and scheduling.
-- Additive only. Without template rows every email uses the built-in wording, as before.

-- The language an account reads email in. NULL until the account chooses a language or signs in.
ALTER TABLE users ADD COLUMN language CHAR(2) NULL;

-- Administrator wording for one email in one language. Missing rows fall back to the built-in wording.
-- Text only: every field is escaped when the email is built, so no HTML can be injected.
CREATE TABLE IF NOT EXISTS email_templates (
  template_key VARCHAR(40) NOT NULL,
  locale CHAR(2) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  intro TEXT NOT NULL,
  heading VARCHAR(120) NOT NULL,
  detail TEXT NOT NULL,
  action VARCHAR(60) NOT NULL DEFAULT '',
  version INT NOT NULL DEFAULT 1,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (template_key, locale),
  FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Broadcasts: an optional Malay version, a segment, a send time and cancellation.
ALTER TABLE notification_campaigns
  ADD COLUMN title_ms VARCHAR(180) NULL,
  ADD COLUMN body_ms TEXT NULL,
  ADD COLUMN segment_id INT NULL,
  ADD COLUMN scheduled_at DATETIME NULL,
  ADD COLUMN cancelled_at DATETIME NULL,
  ADD COLUMN cancelled_by INT NULL;

-- ============================================================
-- 038_product_controls.sql
-- ============================================================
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

-- ============================================================
-- 039_care.sql
-- ============================================================
-- Admin v3 phase A9: support response targets. Additive.
-- first_response_at: the first staff reply the requester could see. resolved_at: when the request was last resolved or closed.

ALTER TABLE support_tickets
  ADD COLUMN first_response_at DATETIME NULL,
  ADD COLUMN resolved_at DATETIME NULL,
  ADD INDEX idx_support_assignee (assigned_admin_id, status);

-- Existing requests: the first visible staff reply, and the last update for requests already resolved or closed.
UPDATE support_tickets t SET first_response_at = (
  SELECT MIN(m.created_at) FROM support_messages m WHERE m.ticket_id = t.id AND m.author_type = 'admin' AND m.internal_note = 0
) WHERE t.first_response_at IS NULL;
UPDATE support_tickets SET resolved_at = updated_at WHERE status IN ('resolved', 'closed') AND resolved_at IS NULL;

-- ============================================================
-- 040_admin_queue_indexes.sql
-- ============================================================
-- Admin redesign: indexes for the navigation badge counts, which run on every live update. Additive.
-- Feedback "new" and open security issues were counted with full table scans.
-- Roll back: ALTER TABLE user_feedback DROP INDEX idx_feedback_status; ALTER TABLE security_incidents DROP INDEX idx_security_incident_status;

ALTER TABLE user_feedback
  ADD INDEX idx_feedback_status (status);

ALTER TABLE security_incidents
  ADD INDEX idx_security_incident_status (status);

-- ============================================================
-- 041_kerjayaku_maintenance_message.sql
-- ============================================================
-- The original seed named the old working title. Replace only the untouched default so admin-edited messages are kept.
UPDATE app_settings
SET setting_value = 'Kerjayaku is undergoing scheduled maintenance. Please try again shortly.'
WHERE setting_key = 'maintenance_message'
  AND setting_value = 'ReGen is undergoing scheduled maintenance. Please try again shortly.';

-- ============================================================
-- 042_terms_acceptance.sql
-- ============================================================
-- Records which version of the Terms of Use and Privacy Notice each account accepted, and where (email sign-up or after Google sign-in).
-- Additive: nothing is dropped. Accounts created before this migration have no row and are asked once after their next sign-in.
CREATE TABLE IF NOT EXISTS user_terms_acceptances (
  id            BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id       INT          NOT NULL,
  terms_version VARCHAR(20)  NOT NULL,
  source        VARCHAR(20)  NOT NULL,
  accepted_at   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_user_terms_version (user_id, terms_version),
  CONSTRAINT fk_user_terms_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 043_landing_sources.sql
-- ============================================================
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

