<?php
declare(strict_types=1);

namespace ReGen;

/** One of a fixed number of file locks. The operating system frees it even if the PHP process dies. */
final class RenderSlot
{
    private function __construct(private mixed $handle) {}

    /**
     * Rendering is the most CPU and memory hungry work here, so web requests share a fixed number of slots
     * and the rest wait briefly. Without a ceiling a burst of previews can occupy every PHP worker.
     */
    public static function run(callable $render): mixed
    {
        $slot = self::acquire(Storage::directory('cache/render-slots'), (int) Config::get('pdf.concurrency', 4));
        try { return $render(); }
        finally { $slot->release(); }
    }

    public static function acquire(string $directory, int $slots, float $waitSeconds = 8.0): self
    {
        $until = microtime(true) + $waitSeconds;
        do {
            for ($slot = 0; $slot < max(1, $slots); $slot++) {
                $handle = fopen($directory . '/slot-' . $slot . '.lock', 'c');
                if ($handle === false) throw new \RuntimeException('Application storage is not writable.');
                if (flock($handle, LOCK_EX | LOCK_NB)) return new self($handle);
                fclose($handle);
            }
            usleep(100_000);
        } while (microtime(true) < $until);
        throw new RenderBusy('All document render slots are busy.');
    }

    public function release(): void
    {
        if (!is_resource($this->handle)) return;
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
    }
}
