<?php
declare(strict_types=1);

namespace ReGen;

use PDO;
use PDOException;

/** Which version of the Terms of Use and Privacy Notice an account has accepted. */
final class TermsConsent
{
    /** Bump when the Terms or Privacy Notice change in a way people must accept again. */
    public const VERSION = '2026-12';
    private const SOURCES = ['register', 'post_login'];

    public function __construct(private readonly PDO $db)
    {
    }

    public function accepted(int $userId): bool
    {
        try {
            $statement = $this->db->prepare('SELECT 1 FROM user_terms_acceptances WHERE user_id = ? AND terms_version = ? LIMIT 1');
            $statement->execute([$userId, self::VERSION]);
            return $statement->fetchColumn() !== false;
        } catch (PDOException $error) {
            // Migration 042 not applied yet: do not lock everyone out, but make the gap visible.
            error_log('[Terms] Acceptance lookup failed; apply migration 042. ' . $error->getCode());
            return true;
        }
    }

    public function record(int $userId, string $source): void
    {
        if (!in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Unknown consent source.');
        }
        $statement = $this->db->prepare(
            'INSERT INTO user_terms_acceptances (user_id, terms_version, source) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = user_id'
        );
        $statement->execute([$userId, self::VERSION, $source]);
    }
}
