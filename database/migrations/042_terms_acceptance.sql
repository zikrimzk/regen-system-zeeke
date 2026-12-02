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
