<?php
declare(strict_types=1);

namespace ReGen;

/** Works out where a landing page visit came from: a tagged link, a search engine, a social app, another site, or direct. */
final class TrafficSource
{
    private const SEARCH = ['google' => 'google', 'bing' => 'bing', 'duckduckgo' => 'duckduckgo', 'yahoo' => 'yahoo', 'baidu' => 'baidu', 'ecosia' => 'ecosia'];
    private const SOCIAL = [
        'instagram' => 'instagram', 'threads' => 'threads', 'facebook' => 'facebook', 'fb' => 'facebook', 'tiktok' => 'tiktok', 'twitter' => 'x', 't.co' => 'x',
        'linkedin' => 'linkedin', 'lnkd' => 'linkedin', 'whatsapp' => 'whatsapp', 'wa.me' => 'whatsapp', 'telegram' => 'telegram', 't.me' => 'telegram',
        'youtube' => 'youtube', 'youtu.be' => 'youtube', 'reddit' => 'reddit', 'pinterest' => 'pinterest',
    ];

    /** @return array{source:string,medium:string,campaign:string} */
    public static function classify(array $query, string $referrer, string $ownHost): array
    {
        $tagged = self::clean((string) ($query['utm_source'] ?? $query['ref'] ?? ''));
        $campaign = self::clean((string) ($query['utm_campaign'] ?? ''), 80);
        if ($tagged !== '') {
            $medium = self::clean((string) ($query['utm_medium'] ?? ''), 24);
            return ['source' => $tagged, 'medium' => $medium !== '' ? $medium : 'campaign', 'campaign' => $campaign];
        }
        $host = $referrer === '' ? '' : strtolower((string) parse_url($referrer, PHP_URL_HOST));
        $host = preg_replace('/^(www|m|l|lm|mobile)\./', '', $host) ?? $host;
        if ($host === '') return ['source' => 'direct', 'medium' => 'direct', 'campaign' => $campaign];
        if ($ownHost !== '' && ($host === $ownHost || str_ends_with($host, '.' . $ownHost))) return ['source' => 'internal', 'medium' => 'internal', 'campaign' => $campaign];
        foreach (self::SEARCH as $needle => $name) if (str_contains($host, $needle)) return ['source' => $name, 'medium' => 'organic', 'campaign' => $campaign];
        foreach (self::SOCIAL as $needle => $name) if (str_contains($host, $needle)) return ['source' => $name, 'medium' => 'social', 'campaign' => $campaign];
        return ['source' => self::clean($host) ?: 'other', 'medium' => 'referral', 'campaign' => $campaign];
    }

    /** Lower-case letters, digits and . _ - only; nothing a visitor types can carry markup or personal details far. */
    private static function clean(string $value, int $limit = 80): string
    {
        return mb_substr(trim((string) preg_replace('/[^a-z0-9._-]+/', '-', strtolower($value)), '-'), 0, $limit);
    }
}
