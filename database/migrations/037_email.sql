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
