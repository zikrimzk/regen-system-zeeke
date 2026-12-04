<?php
declare(strict_types=1);

namespace ReGen;

use PDO;

/**
 * Settings, queue and delivery for the owner's Telegram group. Records are read by TelegramFeed and sent by the
 * notification worker, so no user request ever waits for Telegram.
 */
final class TelegramNotifier
{
    /** Switchable message types, in the order the settings page shows them. */
    public const EVENTS = ['registration', 'onboarding', 'payment', 'paymentFailed', 'refund', 'claim', 'ticket', 'ticketReply', 'error', 'report'];
    private const BATCH = 15; // Telegram allows about 20 messages a minute in one group; the worker runs every minute.
    private const MAX_ATTEMPTS = 6;
    private const LENGTH_LIMIT = 4000;

    /** @var callable(string,array):array{ok:bool,error:string,retryAfter:int} */
    private $transport;

    public function __construct(private readonly PDO $db, private readonly string $root, ?callable $transport = null)
    {
        $this->transport = $transport ?? self::send(...);
    }

    public function settings(): array
    {
        $value = $this->db->query("SELECT payload FROM operations_settings WHERE setting_key='telegram'")->fetchColumn();
        $saved = json_decode((string) ($value ?: '{}'), true) ?: [];
        $defaults = ['enabled' => false, 'chatId' => '', 'token' => '', 'events' => array_fill_keys(self::EVENTS, true), 'since' => [],
            'errorLevel' => 'all', 'reportTime' => '23:55', 'includeEmail' => false,
            'quietEnabled' => false, 'quietStart' => '23:00', 'quietEnd' => '07:00', 'version' => 0];
        $settings = array_replace($defaults, $saved);
        $settings['events'] = array_replace($defaults['events'], $settings['events']);
        return $settings;
    }

    /** What the settings page may see: never the token. */
    public function publicSettings(): array
    {
        $settings = $this->settings();
        $tokenSet = $settings['token'] !== '';
        unset($settings['token'], $settings['since']);
        return $settings + ['tokenSet' => $tokenSet];
    }

    public function configured(?array $settings = null): bool
    {
        $settings ??= $this->settings();
        return $settings['token'] !== '' && $settings['chatId'] !== '';
    }

    public function save(array $body, int $adminId, ?int $now = null): void
    {
        $now ??= time();
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/D';
        $events = $body['events'] ?? null;
        $token = is_string($body['token'] ?? null) ? trim($body['token']) : '';
        $chatId = is_string($body['chatId'] ?? null) ? trim($body['chatId']) : null;
        if (!is_bool($body['enabled'] ?? null) || !is_bool($body['includeEmail'] ?? null) || !is_bool($body['quietEnabled'] ?? null)
            || !is_array($events) || count(array_filter(self::EVENTS, static fn(string $key): bool => is_bool($events[$key] ?? null))) !== count(self::EVENTS)
            || !in_array($body['errorLevel'] ?? null, ['all', 'high'], true)) {
            throw new \DomainException('Choose valid Telegram settings.');
        }
        foreach (['reportTime', 'quietStart', 'quietEnd'] as $key) {
            if (!is_string($body[$key] ?? null) || !preg_match($time, $body[$key])) throw new \DomainException('Enter times as hours and minutes.');
        }
        if ($body['reportTime'] < '18:00') throw new \DomainException('Choose a daily report time between 6:00 PM and 11:59 PM.');
        if ($chatId === null || ($chatId !== '' && !preg_match('/^(-?\d{5,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/D', $chatId))) {
            throw new \DomainException('Enter the chat ID as a number, for example -1001234567890.');
        }
        if ($token !== '' && !preg_match('/^\d{5,20}:[A-Za-z0-9_-]{30,80}$/D', $token)) {
            throw new \DomainException('That does not look like a bot token. Copy the whole token from BotFather.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO operations_settings (setting_key,payload,updated_by) VALUES ('telegram','{}',?) ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key)")->execute([$adminId]);
            $this->db->query("SELECT setting_key FROM operations_settings WHERE setting_key='telegram' FOR UPDATE")->fetchColumn();
            $current = $this->settings();
            if ((int) $current['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('Telegram settings changed. Reload before saving.');
            $sealed = $token !== '' ? (new Admin\SecretBox($this->root))->seal($token) : $current['token'];
            if ($body['enabled'] && ($sealed === '' || $chatId === '')) throw new \DomainException('Add the bot token and chat ID before turning notifications on.');
            // Each type starts counting when it is switched on, so old records are never replayed into the group.
            $since = [];
            $stamp = gmdate('Y-m-d H:i:s', $now);
            foreach (self::EVENTS as $key) {
                if (!$body['enabled'] || !$events[$key]) continue;
                $wasOn = $current['enabled'] && $current['events'][$key] && isset($current['since'][$key]);
                $since[$key] = $wasOn ? $current['since'][$key] : $stamp;
                if (!$wasOn && $key === 'refund') {
                    // Refunds carry no date of their own: remember the existing ones as already handled.
                    $this->db->exec("INSERT IGNORE INTO telegram_outbox (event,dedupe_key,body,status)
                        SELECT 'refund',CONCAT('refund:',reference,':',refunded_minor),'','skipped' FROM payment_orders WHERE refunded_minor>0");
                }
            }
            $chosen = array_combine(self::EVENTS, array_map(static fn(string $key): bool => $events[$key], self::EVENTS));
            $data = ['enabled' => $body['enabled'], 'chatId' => $chatId, 'token' => $sealed, 'events' => $chosen, 'since' => $since,
                'errorLevel' => $body['errorLevel'], 'reportTime' => $body['reportTime'], 'includeEmail' => $body['includeEmail'],
                'quietEnabled' => $body['quietEnabled'], 'quietStart' => $body['quietStart'], 'quietEnd' => $body['quietEnd'],
                'version' => (int) $current['version'] + 1];
            // Messages left over from before a pause are dropped rather than sent late.
            if (!$current['enabled'] && $body['enabled']) $this->db->exec("UPDATE telegram_outbox SET status='skipped',body='' WHERE status IN ('pending','failed')");
            $this->db->prepare("UPDATE operations_settings SET payload=?,updated_by=?,updated_at=UTC_TIMESTAMP() WHERE setting_key='telegram'")
                ->execute([json_encode($data, JSON_THROW_ON_ERROR), $adminId]);
            $strip = static fn(array $s): array => array_diff_key($s, ['token' => 1, 'since' => 1]);
            (new AuditLogger($this->db))->log('admin.telegram_settings_updated', 'settings', 'telegram',
                ['before' => $strip($current), 'after' => $strip($data), 'botReplaced' => $token !== ''], 'admin', $adminId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** False when a message with this key was queued before. */
    public function queue(string $event, string $key, array $lines): bool
    {
        // Whole lines are dropped so formatting tags stay paired.
        while (count($lines) > 1 && mb_strlen(implode("\n", $lines)) > self::LENGTH_LIMIT) array_pop($lines);
        $insert = $this->db->prepare('INSERT IGNORE INTO telegram_outbox (event,dedupe_key,body) VALUES (?,?,?)');
        $insert->execute([$event, mb_substr($key, 0, 100), implode("\n", $lines)]);
        return $insert->rowCount() === 1;
    }

    /** Sends one message immediately, for the settings page test button. */
    public function test(): array
    {
        $settings = $this->settings();
        if (!$this->configured($settings)) throw new \DomainException('Save the bot token and chat ID first.');
        return $this->call($settings, "✅ <b>Test message</b>\nKerjayaku notifications can reach this group.\n"
            . TelegramFeed::localTime(gmdate('Y-m-d H:i:s')), false);
    }

    /** Sends waiting messages, oldest first. One sender runs at a time. */
    public function deliver(?int $now = null): array
    {
        $now ??= time();
        $result = ['sent' => 0, 'failed' => 0];
        $settings = $this->settings();
        if (!$settings['enabled'] || !$this->configured($settings)) return $result;
        $lock = 'regen-telegram:' . substr(hash('sha256', (string) $this->db->query('SELECT DATABASE()')->fetchColumn()), 0, 16);
        $take = $this->db->prepare('SELECT GET_LOCK(?,0)');
        $take->execute([$lock]);
        if ((int) $take->fetchColumn() !== 1) return $result;
        try {
            $stamp = gmdate('Y-m-d H:i:s', $now);
            // created_at is written by the database; available_at may be a moment behind it on the same run.
            $rows = $this->db->prepare("SELECT id,event,body,attempts FROM telegram_outbox WHERE status='pending' AND available_at<=? ORDER BY id LIMIT " . self::BATCH);
            $rows->execute([gmdate('Y-m-d H:i:s', $now + 2)]);
            foreach ($rows->fetchAll() as $row) {
                // System errors always ring; everything else can arrive silently during quiet hours.
                $reply = $this->call($settings, $row['body'], $row['event'] !== 'error' && self::quiet($settings, $now));
                if ($reply['ok']) {
                    // The text holds names and answers, so it is cleared once Telegram has it.
                    $this->db->prepare("UPDATE telegram_outbox SET status='sent',body='',error='',attempts=attempts+1,sent_at=? WHERE id=?")->execute([$stamp, $row['id']]);
                    $result['sent']++;
                    continue;
                }
                $waiting = $reply['retryAfter'] > 0;
                $attempts = (int) $row['attempts'] + ($waiting ? 0 : 1);
                $delay = $waiting ? $reply['retryAfter'] : min(3600, 60 * 2 ** $attempts);
                $this->db->prepare('UPDATE telegram_outbox SET status=?,attempts=?,error=?,available_at=? WHERE id=?')
                    ->execute([$attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', $attempts, mb_substr($reply['error'], 0, 200), gmdate('Y-m-d H:i:s', $now + $delay), $row['id']]);
                $result['failed']++;
                break; // A refused bot, chat or rate limit would refuse the rest too.
            }
            // Refund rows stay: they are the only record that a refund was already announced.
            $this->db->prepare("DELETE FROM telegram_outbox WHERE event<>'refund' AND status<>'pending' AND created_at<? LIMIT 500")
                ->execute([gmdate('Y-m-d H:i:s', $now - 60 * 86400)]);
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
        return $result;
    }

    public function status(): array
    {
        $counts = array_map('intval', $this->db->query('SELECT status,COUNT(*) FROM telegram_outbox GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR));
        $worker = $this->db->query("SELECT updated_at FROM operations_settings WHERE setting_key='telegram_worker'")->fetchColumn();
        return ['counts' => ['pending' => $counts['pending'] ?? 0, 'sent' => $counts['sent'] ?? 0, 'failed' => $counts['failed'] ?? 0],
            'workerAt' => $worker ?: null,
            'recent' => $this->db->query("SELECT id,event,status,attempts,error,created_at AS createdAt,sent_at AS sentAt FROM telegram_outbox
                WHERE status<>'skipped' ORDER BY id DESC LIMIT 25")->fetchAll()];
    }

    public function retryFailed(): int
    {
        return (int) $this->db->exec("UPDATE telegram_outbox SET status='pending',attempts=0,error='',available_at=UTC_TIMESTAMP() WHERE status='failed' AND body<>''");
    }

    /** The scheduled job: read new records, then send. The page buttons use it too, without counting as the job. */
    public function work(bool $scheduled = true, ?int $now = null): array
    {
        $queued = (new TelegramFeed($this->db, $this))->collect($now);
        if ($scheduled) {
            $this->db->exec("INSERT INTO operations_settings (setting_key,payload) VALUES ('telegram_worker','{}') ON DUPLICATE KEY UPDATE updated_at=UTC_TIMESTAMP()");
        }
        return ['queued' => $queued] + $this->deliver($now);
    }

    public static function quiet(array $settings, int $now): bool
    {
        if (!$settings['quietEnabled']) return false;
        $time = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(TelegramFeed::ZONE))->format('H:i');
        [$start, $end] = [$settings['quietStart'], $settings['quietEnd']];
        return $start <= $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);
    }

    private function call(array $settings, string $text, bool $silent): array
    {
        try {
            $token = (new Admin\SecretBox($this->root))->open($settings['token']);
        } catch (\RuntimeException) {
            return ['ok' => false, 'error' => 'The saved bot token cannot be read on this server. Enter it again.', 'retryAfter' => 0];
        }
        return ($this->transport)($token, ['chat_id' => $settings['chatId'], 'text' => $text, 'parse_mode' => 'HTML',
            'disable_notification' => $silent, 'link_preview_options' => ['is_disabled' => true]]);
    }

    /** The token is part of the address, so neither the address nor a raw cURL message is ever stored or logged. */
    private static function send(string $token, array $payload): array
    {
        $handle = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
        curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);
        $raw = curl_exec($handle);
        $errno = curl_errno($handle);
        unset($handle);
        if (!is_string($raw)) return ['ok' => false, 'error' => 'Telegram could not be reached (network error ' . $errno . ').', 'retryAfter' => 0];
        $reply = json_decode($raw, true);
        if (($reply['ok'] ?? false) === true) return ['ok' => true, 'error' => '', 'retryAfter' => 0];
        return ['ok' => false, 'error' => str_replace($token, '***', (string) ($reply['description'] ?? 'Telegram returned an unreadable reply.')),
            'retryAfter' => max(0, min(3600, (int) ($reply['parameters']['retry_after'] ?? 0)))];
    }
}
