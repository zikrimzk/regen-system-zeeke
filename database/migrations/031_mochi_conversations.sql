CREATE TABLE IF NOT EXISTS mochi_conversations (
    user_id INT NOT NULL PRIMARY KEY,
    conversation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    state JSON NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX idx_mochi_conversation_expiry (expires_at),
    CONSTRAINT fk_mochi_conversation_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
