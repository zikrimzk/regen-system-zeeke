<?php
declare(strict_types=1);

namespace ReGen;

use PDO;

final class SupportConfiguration
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** A9: response targets in hours per priority: first visible reply, and resolution. */
    public const PRIORITIES = ['urgent', 'high', 'normal', 'low'];
    public const DEFAULT_SLA = ['urgent' => ['first' => 1, 'resolve' => 8], 'high' => ['first' => 4, 'resolve' => 24],
        'normal' => ['first' => 24, 'resolve' => 72], 'low' => ['first' => 48, 'resolve' => 120]];
    public const MAX_REPLIES = 50;

    public function get(): array
    {
        $query = $this->db->query("SELECT payload FROM operations_settings WHERE setting_key='support_configuration'");
        $saved = json_decode((string)($query->fetchColumn()?: '{}'), true)?: [];
        $data = array_replace(['responseHours' => 24, 'message' => 'Tell us what happened and include any error message. Our team will follow up here.', 'replies' => [], 'version' => 0], $saved);
        // Before A9 there was one first-response target for every request; it becomes the normal-priority target.
        $sla = self::DEFAULT_SLA;
        if (!isset($saved['sla'])) $sla['normal']['first'] = (int) $data['responseHours'];
        foreach (self::PRIORITIES as $priority) {
            $sla[$priority] = array_replace($sla[$priority], array_intersect_key((array) ($saved['sla'][$priority] ?? []), ['first' => 1, 'resolve' => 1]));
        }
        $data['sla'] = $sla;
        $data['replies'] = array_values(array_map(static fn(array $reply): array => ['title' => (string) ($reply['title'] ?? ''), 'body' => (string) ($reply['body'] ?? ''),
            'language' => in_array($reply['language'] ?? 'en', ['en', 'ms'], true) ? ($reply['language'] ?? 'en') : 'en'], array_filter((array) $data['replies'], 'is_array')));
        $data['version'] = (int) $data['version'];
        return $data;
    }

    public function save(array $body, int $adminId): void
    {
        $before = $this->get();
        // Older clients do not send a version; newer ones must match, so two administrators cannot overwrite each other.
        if (array_key_exists('version', $body) && (int) $body['version'] !== $before['version']) throw new ConcurrentUpdate('Support settings changed in another session. Reopen them before saving.');
        $message = MessageText::clean($body['message'] ?? '', 500);
        $sla = $before['sla'];
        if (isset($body['sla'])) {
            if (!is_array($body['sla'])) throw new \DomainException('Choose response targets for each priority.');
            foreach (self::PRIORITIES as $priority) {
                $first = filter_var($body['sla'][$priority]['first'] ?? null, FILTER_VALIDATE_INT);
                $resolve = filter_var($body['sla'][$priority]['resolve'] ?? null, FILTER_VALIDATE_INT);
                if ($first === false || $resolve === false || $first < 1 || $first > 720 || $resolve < 1 || $resolve > 2160 || $resolve < $first) {
                    throw new \DomainException('Set a first reply target of 1–720 hours and a resolution target of 1–2,160 hours, no shorter than the first reply, for each priority.');
                }
                $sla[$priority] = ['first' => $first, 'resolve' => $resolve];
            }
        } elseif (isset($body['responseHours'])) {
            // Older clients set a single first-response target.
            $hours = filter_var($body['responseHours'], FILTER_VALIDATE_INT);
            if ($hours === false || $hours < 1 || $hours > 720) throw new \DomainException('Choose a response target from 1 to 720 hours.');
            $sla['normal']['first'] = $hours;
            $sla['normal']['resolve'] = max($sla['normal']['resolve'], $hours);
        }
        if ($message === '' || !is_array($body['replies'] ?? null) || count($body['replies']) > self::MAX_REPLIES) throw new \DomainException('Write a welcome message and keep to ' . self::MAX_REPLIES . ' saved replies.');
        $replies = [];
        foreach ($body['replies'] as $reply) {
            $title = Sanitizer::cleanText($reply['title'] ?? '', false, 100);
            $text = MessageText::clean($reply['body'] ?? '', 3000);
            $language = $reply['language'] ?? 'en';
            if ($title === '' || $text === '' || !in_array($language, ['en', 'ms'], true)) throw new \DomainException('Each saved reply needs a title, a message and a language.');
            $replies[] = ['title' => $title, 'body' => $text, 'language' => $language];
        }
        $data = ['responseHours' => $sla['normal']['first'], 'sla' => $sla, 'message' => $message, 'replies' => $replies, 'version' => $before['version'] + 1];
        $this->db->prepare("INSERT INTO operations_settings (setting_key,payload,updated_by) VALUES ('support_configuration',?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_by=VALUES(updated_by),updated_at=UTC_TIMESTAMP()") ->execute([json_encode($data, JSON_THROW_ON_ERROR), $adminId]);
        $summary = static fn(array $c): array => ['targets' => implode(', ', array_map(static fn(string $p): string => $p . ' ' . $c['sla'][$p]['first'] . 'h/' . $c['sla'][$p]['resolve'] . 'h', self::PRIORITIES)),
            'saved replies' => implode(', ', array_column($c['replies'], 'title')) ?: 'none', 'welcome message' => mb_substr($c['message'], 0, 120)];
        $old = $summary($before); $new = $summary($data);
        $changed = array_keys(array_diff_assoc($new, $old));
        (new AuditLogger($this->db))->log('admin.support_configuration_updated', 'settings', 'support',
            ['before' => array_intersect_key($old, array_flip($changed)), 'after' => array_intersect_key($new, array_flip($changed))], 'admin', $adminId);
    }

    public function attachmentLimits(): array
    {
        $row = $this->db->query("SELECT payload FROM operations_settings WHERE setting_key='support_attachments'")->fetchColumn();
        $saved = json_decode((string)($row?: '{}'), true)?: [];
        $limits = array_replace(['maxFiles' => 4, 'maxFileBytes' => 5 * 1024 * 1024, 'maxTotalBytes' => 20 * 1024 * 1024], $saved);
        $bytes = static function(string $name): int {
            $value = trim((string)ini_get($name));
            if ((float) $value <= 0) return PHP_INT_MAX;
            return (int)((float) $value * (match (strtolower(substr($value, -1))) {
                'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1
            }));
        };
        $limits['configuredMaxFiles'] = $limits['maxFiles'];
        $limits['maxFiles'] = min($limits['maxFiles'], max(0, (int)ini_get('max_file_uploads')));
        $limits['effectiveMaxFileBytes'] = min($limits['maxFileBytes'], $bytes('upload_max_filesize'));
        $limits['effectiveMaxTotalBytes'] = max(0, min($limits['maxTotalBytes'], $bytes('post_max_size')-65536));
        return $limits;
    }

    public function saveAttachmentLimits(array $body, int $adminId): void
    {
        $count = filter_var($body['maxFiles'] ?? null, FILTER_VALIDATE_INT);
        $file = filter_var($body['maxFileBytes'] ?? null, FILTER_VALIDATE_INT);
        $total = filter_var($body['maxTotalBytes'] ?? null, FILTER_VALIDATE_INT);
        if ($count === false || $count < 0 || $count > 12 || $file === false || $file < 1048576 || $file > 8388608 || $total === false || $total < $file || $total > 31457280) throw new \DomainException('Choose 0–12 files, 1–8 MB per file, and a total limit up to 30 MB.');
        $data = ['maxFiles' => $count, 'maxFileBytes' => $file, 'maxTotalBytes' => $total];
        $this->db->prepare("INSERT INTO operations_settings (setting_key,payload,updated_by) VALUES ('support_attachments',?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_by=VALUES(updated_by),updated_at=UTC_TIMESTAMP()")->execute([json_encode($data, JSON_THROW_ON_ERROR), $adminId]);
        (new AuditLogger($this->db))->log('admin.support_upload_limits_updated', 'settings', 'support', $data, 'admin', $adminId);
    }
}
