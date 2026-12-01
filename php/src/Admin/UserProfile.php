<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{AuditLogger, ConcurrentUpdate, Sanitizer};

/** One candidate account as administrators see it: summary, related records and internal notes. */
final class UserProfile
{
    public const NOTE_MAX = 2000;

    public function __construct(private readonly PDO $db) {}

    public function overview(int $userId): ?array
    {
        $query = $this->db->prepare("SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.account_status, u.email_verified_at, u.created_at,
            (SELECT MAX(s.last_seen_at) FROM account_sessions s WHERE s.user_id = u.id) AS last_active,
            (SELECT GROUP_CONCAT(DISTINCT g.package_name ORDER BY g.package_name SEPARATOR '\\n') FROM package_grants g
                WHERE g.user_id = u.id AND g.revoked_at IS NULL AND (g.expires_at IS NULL OR g.expires_at > UTC_TIMESTAMP())) AS packages,
            (SELECT GROUP_CONCAT(t.tag ORDER BY t.tag SEPARATOR '\\n') FROM user_tags t WHERE t.user_id = u.id) AS tags,
            EXISTS(SELECT 1 FROM user_identities i WHERE i.user_id = u.id AND i.provider = 'google') AS google_linked
            FROM users u WHERE u.id = ?");
        $query->execute([$userId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $count = function (string $sql) use ($userId): int {
            try { $q = $this->db->prepare($sql); $q->execute([$userId]); return (int) $q->fetchColumn(); }
            catch (\PDOException) { return 0; }
        };
        $tickets = $this->db->prepare('SELECT id, subject, status, updated_at FROM support_tickets WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 5');
        $tickets->execute([$userId]);
        $payments = [];
        try {
            $orders = $this->db->prepare('SELECT reference, package_name, amount_minor, currency, state, gateway_mode, created_at, paid_at, refunded_minor FROM payment_orders WHERE user_id = ? ORDER BY id DESC LIMIT 5');
            $orders->execute([$userId]);
            $payments = $orders->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            // Payments are optional until migration 026 is applied.
        }
        return [
            'user' => UserDirectory::present($row),
            'counts' => [
                'resumes' => $count('SELECT COUNT(*) FROM resumes WHERE user_id = ?'),
                'coverLetters' => $count('SELECT COUNT(*) FROM cover_letters WHERE user_id = ?'),
                'tickets' => $count('SELECT COUNT(*) FROM support_tickets WHERE user_id = ?'),
                'openTickets' => $count("SELECT COUNT(*) FROM support_tickets WHERE user_id = ? AND status IN ('open','in_progress')"),
                'payments' => $count("SELECT COUNT(*) FROM payment_orders WHERE user_id = ? AND state = 'paid'"),
                'devices' => $count('SELECT COUNT(*) FROM account_sessions WHERE user_id = ? AND revoked_at IS NULL'),
            ],
            'tickets' => $tickets->fetchAll(PDO::FETCH_ASSOC),
            'payments' => $payments,
            'notes' => $this->notes($userId),
        ];
    }

    /** @return list<array> newest first, pinned on top */
    public function notes(int $userId): array
    {
        $query = $this->db->prepare("SELECT n.id, n.body, n.pinned, n.version, n.created_at, n.updated_at, n.admin_id,
            CONCAT(a.first_name, ' ', a.last_name) AS author FROM user_notes n LEFT JOIN admins a ON a.id = n.admin_id
            WHERE n.user_id = ? AND n.deleted_at IS NULL ORDER BY n.pinned DESC, n.created_at DESC, n.id DESC LIMIT 50");
        $query->execute([$userId]);
        return array_map(static fn(array $n): array => ['id' => (int) $n['id'], 'body' => $n['body'], 'pinned' => (bool) $n['pinned'], 'version' => (int) $n['version'],
            'createdAt' => $n['created_at'], 'updatedAt' => $n['updated_at'], 'edited' => $n['updated_at'] !== $n['created_at'],
            'author' => $n['author'] ?? null, 'authorId' => $n['admin_id'] === null ? null : (int) $n['admin_id']], $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Note text is never copied into the activity log; only the note id and the kind of change. */
    public function addNote(int $userId, array $body, int $actorId): int
    {
        $text = self::noteText($body['body'] ?? null);
        $exists = $this->db->prepare('SELECT id FROM users WHERE id = ?');
        $exists->execute([$userId]);
        if (!$exists->fetchColumn()) throw new \OutOfBoundsException('User not found.');
        $this->db->prepare('INSERT INTO user_notes (user_id, admin_id, body, pinned) VALUES (?, ?, ?, ?)')->execute([$userId, $actorId, $text, !empty($body['pinned']) ? 1 : 0]);
        $id = (int) $this->db->lastInsertId();
        (new AuditLogger($this->db))->log('admin.user_note_added', 'user', $userId, ['noteId' => $id, 'pinned' => !empty($body['pinned'])], 'admin', $actorId);
        return $id;
    }

    public function updateNote(int $userId, int $noteId, array $body, int $actorId): void
    {
        $this->db->beginTransaction();
        try {
            $read = $this->db->prepare('SELECT body, pinned, version FROM user_notes WHERE id = ? AND user_id = ? AND deleted_at IS NULL FOR UPDATE');
            $read->execute([$noteId, $userId]);
            $note = $read->fetch(PDO::FETCH_ASSOC);
            if (!$note) throw new \DomainException('This note no longer exists.');
            if ((int) $note['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('Another administrator changed this note. Reload the account to see the latest version.');
            $text = array_key_exists('body', $body) ? self::noteText($body['body']) : $note['body'];
            $pinned = array_key_exists('pinned', $body) ? (!empty($body['pinned']) ? 1 : 0) : (int) $note['pinned'];
            $this->db->prepare('UPDATE user_notes SET body = ?, pinned = ?, version = version + 1 WHERE id = ?')->execute([$text, $pinned, $noteId]);
            (new AuditLogger($this->db))->log('admin.user_note_updated', 'user', $userId, ['noteId' => $noteId,
                'before' => ['pinned' => (bool) $note['pinned'], 'text changed' => false], 'after' => ['pinned' => (bool) $pinned, 'text changed' => $text !== $note['body']]], 'admin', $actorId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Soft delete: the note leaves the profile; the row stays in the database for review. */
    public function deleteNote(int $userId, int $noteId, int $actorId): void
    {
        $update = $this->db->prepare('UPDATE user_notes SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
        $update->execute([$noteId, $userId]);
        if ($update->rowCount() !== 1) throw new \DomainException('This note no longer exists.');
        (new AuditLogger($this->db))->log('admin.user_note_deleted', 'user', $userId, ['noteId' => $noteId], 'admin', $actorId);
    }

    private static function noteText(mixed $value): string
    {
        $text = Sanitizer::cleanText(is_string($value) ? $value : '', true, self::NOTE_MAX);
        if (mb_strlen(trim($text)) < 2) throw new \DomainException('Write a note before saving.');
        return $text;
    }
}
