<?php
declare(strict_types=1);
namespace ReGen;

use PDO;

/**
 * Per-feature package rules (admin v3, phase A5): a usage limit may reset each day, week or month
 * (Malaysia time), and a feature may stay valid for fewer days than the package itself.
 * Every query that decides whether a granted benefit is usable goes through these SQL fragments.
 */
final class EntitlementRules
{
    public const RESETS = ['day', 'week', 'month'];
    private const ZONE = 'Asia/Kuala_Lumpur';

    /**
     * @param array<string,int|null> $features validated package features (key => uses or null)
     * @return array<string,array{reset:?string,days:?int}>
     */
    public static function clean(mixed $input, array $features): array
    {
        if ($input === null) return [];
        if (!is_array($input)) throw new \DomainException('Choose valid feature rules.');
        $rules = [];
        foreach ($input as $key => $rule) {
            if (!array_key_exists($key, $features)) throw new \DomainException('Rules can only be set for features the package includes.');
            if (!is_array($rule)) throw new \DomainException('Choose valid feature rules.');
            $reset = $rule['reset'] ?? null;
            $days = $rule['days'] ?? null;
            if ($reset !== null) {
                if (!in_array($reset, self::RESETS, true)) throw new \DomainException('Choose a daily, weekly or monthly reset.');
                if ($key === 'templates' || $features[$key] === null) throw new \DomainException('Only features with a usage limit can reset. Set a limit for ' . (FeaturePricing::CATALOGUE[$key][0] ?? $key) . ' first.');
            }
            if ($days !== null && (!is_int($days) || $days < 1 || $days > 3650)) throw new \DomainException('Feature validity must be 1 to 3,650 days.');
            if ($reset !== null || $days !== null) $rules[$key] = ['reset' => $reset, 'days' => $days];
        }
        return $rules;
    }

    /** Start of the current reset period in UTC, for a period measured in Malaysia time. */
    public static function periodStart(string $reset, ?int $now = null): string
    {
        $local = (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone(new \DateTimeZone(self::ZONE));
        $start = match ($reset) {
            'day' => $local->setTime(0, 0),
            'week' => $local->modify('monday this week')->setTime(0, 0),
            'month' => $local->modify('first day of this month')->setTime(0, 0),
            default => throw new \InvalidArgumentException('Unknown reset period.'),
        };
        return $start->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** When the current period ends (UTC), for "resets on …" messages. */
    public static function periodEnd(string $reset, ?int $now = null): string
    {
        $start = new \DateTimeImmutable(self::periodStart($reset, $now) . ' UTC');
        $local = $start->setTimezone(new \DateTimeZone(self::ZONE));
        $next = match ($reset) { 'day' => $local->modify('+1 day'), 'week' => $local->modify('+1 week'), 'month' => $local->modify('+1 month') };
        return $next->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** A granted benefit is usable: grant not revoked or expired, benefit enabled and not expired. */
    public static function activeSql(string $e = 'e', string $g = 'g'): string
    {
        return "$g.revoked_at IS NULL AND $e.enabled=1 AND ($g.expires_at IS NULL OR $g.expires_at>UTC_TIMESTAMP())"
            . " AND ($e.expires_at IS NULL OR $e.expires_at>UTC_TIMESTAMP())";
    }

    /** Limits a reservation count to the current reset period of its benefit. */
    public static function windowSql(PDO $db, string $e = 'e', string $r = 'r', ?int $now = null): string
    {
        $case = [];
        foreach (self::RESETS as $reset) $case[] = "WHEN '$reset' THEN " . $db->quote(self::periodStart($reset, $now));
        return "($e.reset_period IS NULL OR $r.created_at>=CASE $e.reset_period " . implode(' ', $case) . ' END)';
    }

    /** Benefit expiry for a new grant: the earlier of the feature's own validity and the package expiry. */
    public static function expiry(?int $days, ?string $grantExpiry): ?string
    {
        if ($days === null) return null;
        $own = gmdate('Y-m-d H:i:s', time() + $days * 86400);
        return $grantExpiry !== null && $grantExpiry < $own ? $grantExpiry : $own;
    }
}
