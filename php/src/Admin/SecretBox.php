<?php
declare(strict_types=1);

namespace ReGen\Admin;

use ReGen\Storage;

/**
 * AES-256-GCM for small admin secrets (two-factor keys). The key lives in the protected shared
 * storage directory, outside the database, so a database copy alone cannot reveal the secrets.
 */
final class SecretBox
{
    private const CONTEXT = 'kerjayaku-admin-secret-v1';

    public function __construct(private readonly string $root) {}

    public function seal(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, self::CONTEXT);
        if ($cipher === false) throw new \RuntimeException('Could not protect the administrator secret.');
        return 'v1.' . base64_encode($iv . $tag . $cipher);
    }

    public function open(string $sealed): string
    {
        $raw = str_starts_with($sealed, 'v1.') ? base64_decode(substr($sealed, 3), true) : false;
        if ($raw === false || strlen($raw) < 29) throw new \RuntimeException('Administrator secret is unreadable.');
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16), self::CONTEXT);
        if ($plain === false) throw new \RuntimeException('Administrator secret is unreadable.');
        return $plain;
    }

    private function key(): string
    {
        $directory = Storage::root($this->root) . '/configuration';
        $path = $directory . '/admin-secrets.key';
        if (!is_file($path)) {
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Administrator key storage is not writable.');
            }
            // 'x' mode fails if another request created the key first; that key is then used.
            $handle = @fopen($path, 'x');
            if ($handle) {
                fwrite($handle, random_bytes(32));
                fclose($handle);
                @chmod($path, 0600);
            }
        }
        $key = (string) file_get_contents($path);
        if (strlen($key) !== 32) throw new \RuntimeException('Administrator key is invalid.');
        return $key;
    }
}
