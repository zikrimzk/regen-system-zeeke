<?php
declare(strict_types=1);

namespace ReGen;

final class Storage
{
    public static function root(?string $fallbackRoot = null): string
    {
        $configured = (string) Config::get('app.storage_path', '');
        return $configured !== '' ? rtrim($configured, '/\\') : ($fallbackRoot ?? dirname(__DIR__, 2)) . '/storage';
    }

    public static function validateSharedPath(string $path, string $projectRoot): string
    {
        $directory = realpath($path);
        $application = realpath($projectRoot);
        if ($path === '' || $directory === false || $application === false
            || !preg_match('#^(?:/|[a-z]:[/\\\\])#i', $path) || !is_dir($directory)) {
            throw new \RuntimeException('Set APP_STORAGE_PATH to an existing absolute private directory.');
        }
        $normalise = static function (string $value): string {
            $value = rtrim(str_replace('\\', '/', $value), '/') . '/';
            return PHP_OS_FAMILY === 'Windows' ? strtolower($value) : $value;
        };
        if (str_starts_with($normalise($directory), $normalise($application))
            || str_starts_with($normalise($application), $normalise($directory))) {
            throw new \RuntimeException('APP_STORAGE_PATH must be outside the application web root.');
        }
        return $directory;
    }

    public static function directory(string $name): string
    {
        if (!preg_match('#^[a-z0-9_-]+(?:/[a-z0-9_-]+)*$#D', $name)) {
            throw new \InvalidArgumentException('Invalid storage directory.');
        }
        $directory = self::root() . '/' . $name;
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Application storage is not writable.');
        }
        if (!is_writable($directory)) {
            $probe = $directory . '/.probe_' . bin2hex(random_bytes(4));
            if (@file_put_contents($probe, '') === false) {
                throw new \RuntimeException('Application storage is not writable.');
            }
            @unlink($probe);
        }
        return $directory;
    }
}
