<?php
declare(strict_types=1);

namespace ReGen\Admin;

/** RFC 6238 time-based one-time codes (SHA-1, 6 digits, 30-second steps), as used by authenticator apps. */
final class Totp
{
    public const PERIOD = 30;
    private const DIGITS = 6;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /**
     * Returns the matched time step, or null. Allows one step of clock drift either way and
     * rejects any step at or before $lastUsedStep so a code cannot be replayed.
     */
    public static function verify(string $secret, string $code, ?int $lastUsedStep, ?int $now = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/D', $code)) return null;
        $key = self::base32Decode($secret);
        if ($key === '') return null;
        $current = intdiv($now ?? time(), self::PERIOD);
        foreach ([0, -1, 1] as $offset) {
            $step = $current + $offset;
            if ($lastUsedStep !== null && $step <= $lastUsedStep) continue;
            if (hash_equals(self::codeAt($key, $step), $code)) return $step;
        }
        return null;
    }

    public static function codeAt(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function uri(string $issuer, string $account, string $secret): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /** Groups the key in fours so it is easier to type into an authenticator app. */
    public static function readable(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[\s=]+/', '', $text) ?? '');
        if ($text === '' || strspn($text, self::ALPHABET) !== strlen($text)) return '';
        $bits = '';
        foreach (str_split($text) as $char) $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }
}
