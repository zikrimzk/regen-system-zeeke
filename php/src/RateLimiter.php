<?php
declare(strict_types=1);

namespace ReGen;

use PDO;
use Throwable;

final class RateLimiter
{
    private static ?PDO $db = null;
    private static bool $databaseAvailable = true;

    public static function configure(PDO $db): void
    {
        self::$db = $db;
    }

    public static function enforce(string $bucket, string $identity, int $limit, int $windowSeconds): void
    {
        if (self::$db !== null && self::$databaseAvailable) {
            try {
                self::enforceDatabase($bucket, $identity, $limit, $windowSeconds);
                return;
            } catch (Throwable $error) {
                self::$databaseAvailable = false;
                error_log('[Rate Limiter] Database limiter unavailable: ' . $error->getMessage());
            }
        }
        self::enforceFilesystem($bucket, $identity, $limit, $windowSeconds);
    }

    private static function enforceDatabase(
        string $bucket,
        string $identity,
        int $limit,
        int $windowSeconds
    ): void {
        $db = self::$db;
        if (!$db instanceof PDO) {
            throw new \RuntimeException('Rate limiter database is not configured.');
        }

        $key = hash('sha256', $bucket . '|' . $identity);
        $now = time();
        $expires = $now + $windowSeconds + 60;
        $retryAfter = 0;
        // One atomic statement: no explicit transaction or row lock held across round trips, which matters
        // because live-update checks pass through here. LAST_INSERT_ID(expr) hands back this request's own
        // count. Assignment order matters: request_count must read the old window_started_at.
        $db->prepare(
            'INSERT INTO app_rate_limits (bucket_key, bucket_name, window_started_at, request_count, expires_at)
             VALUES (?, ?, ?, LAST_INSERT_ID(1), ?)
             ON DUPLICATE KEY UPDATE
                request_count = LAST_INSERT_ID(IF(window_started_at + ? <= ?, 1, LEAST(request_count + 1, ?))),
                expires_at = IF(window_started_at + ? <= ?, ?, expires_at),
                window_started_at = IF(window_started_at + ? <= ?, ?, window_started_at)'
        )->execute([$key, mb_substr($bucket, 0, 80), $now, $expires,
            $windowSeconds, $now, $limit + 1, $windowSeconds, $now, $expires, $windowSeconds, $now, $now]);
        if ((int) $db->lastInsertId() > $limit) {
            $window = $db->prepare('SELECT window_started_at FROM app_rate_limits WHERE bucket_key = ?');
            $window->execute([$key]);
            $retryAfter = max(1, (int) $window->fetchColumn() + $windowSeconds - $now);
        }

        if (random_int(1, 100) === 1) {
            try {
                $cleanup = $db->prepare('DELETE FROM app_rate_limits WHERE expires_at < ? LIMIT 500');
                $cleanup->execute([$now]);
            } catch (Throwable) {
            }
        }
        self::rejectIfLimited($retryAfter);
    }

    private static function enforceFilesystem(
        string $bucket,
        string $identity,
        int $limit,
        int $windowSeconds
    ): void {
        try {
            $directory = Storage::directory('cache/rate-limits');
        } catch (Throwable) {
            self::rejectUnavailable();
        }
        if (!is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }
        if (!is_dir($directory) || !is_writable($directory)) {
            self::rejectUnavailable();
        }

        $path = $directory . '/' . hash('sha256', $bucket . '|' . $identity) . '.json';
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            self::rejectUnavailable();
        }

        $retryAfter = 0;
        try {
            if (!flock($handle, LOCK_EX)) {
                self::rejectUnavailable();
            }
            $raw = stream_get_contents($handle);
            $state = is_string($raw) ? json_decode($raw, true) : null;
            $now = time();
            $startedAt = is_array($state) ? (int) ($state['startedAt'] ?? 0) : 0;
            $count = is_array($state) ? (int) ($state['count'] ?? 0) : 0;

            if ($startedAt <= 0 || $startedAt + $windowSeconds <= $now) {
                $startedAt = $now;
                $count = 0;
            }

            if ($count >= $limit) {
                $retryAfter = max(1, ($startedAt + $windowSeconds) - $now);
            } else {
                $count++;
                rewind($handle);
                ftruncate($handle, 0);
                fwrite($handle, json_encode(['startedAt' => $startedAt, 'count' => $count]));
                fflush($handle);
            }
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }

        self::rejectIfLimited($retryAfter);
    }

    private static function rejectIfLimited(int $retryAfter): void
    {
        if ($retryAfter > 0) {
            OperationsMonitor::event('security.rate_limit_exceeded');
            header('Retry-After: ' . $retryAfter);
            Http::json([
                'success' => false,
                'message' => 'Too many requests. Please try again shortly.',
            ], 429);
        }
    }

    private static function rejectUnavailable(): never
    {
        Http::json([
            'success' => false,
            'message' => 'Request protection is temporarily unavailable. Please try again shortly.',
        ], 503);
    }

    public static function clientIdentity(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}
