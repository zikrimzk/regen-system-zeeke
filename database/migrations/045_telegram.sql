-- Telegram notifications for the owner's group. Additive: one new table. Settings live in operations_settings
-- under 'telegram'; with no row the feature is off. dedupe_key stops the same record being announced twice.
CREATE TABLE IF NOT EXISTS telegram_outbox (
  id           BIGINT AUTO_INCREMENT PRIMARY KEY,
  event        VARCHAR(20)  NOT NULL,
  dedupe_key   VARCHAR(100) NOT NULL UNIQUE,
  body         TEXT         NOT NULL,
  status       VARCHAR(10)  NOT NULL DEFAULT 'pending',
  attempts     INT          NOT NULL DEFAULT 0,
  error        VARCHAR(200) NOT NULL DEFAULT '',
  available_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at      DATETIME     NULL,
  INDEX idx_telegram_queue (status, available_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
