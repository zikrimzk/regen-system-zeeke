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
