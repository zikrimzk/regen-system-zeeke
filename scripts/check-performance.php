<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/vendor/autoload.php';

$count = 0;
$check = static function (bool $ok, string $message) use (&$count): void {
    if (!$ok) { fwrite(STDERR, $message . "\n"); exit(1); }
    $count++;
};

$directory = sys_get_temp_dir() . '/kerjayaku-slots-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
try {
    $first = ReGen\RenderSlot::acquire($directory, 2, 0);
    $second = ReGen\RenderSlot::acquire($directory, 2, 0);
    $busy = false;
    try { ReGen\RenderSlot::acquire($directory, 2, 0.2); } catch (ReGen\RenderBusy) { $busy = true; }
    $check($busy, 'A render beyond the ceiling must be refused.');
    $first->release();
    $third = ReGen\RenderSlot::acquire($directory, 2, 0);
    $check(true, 'A released slot is reusable.');
    $third->release(); $second->release(); $second->release();
} finally {
    array_map('unlink', glob($directory . '/*'));
    rmdir($directory);
}

$root = dirname(__DIR__) . '/public';
$viewer = (string) file_get_contents($root . '/js/pdf-pages.js');
$check(str_contains($viewer, '/lib/pdfjs/compat.mjs') && str_contains($viewer, '/lib/pdfjs/worker.mjs'), 'The viewer loads the browser compatibility layer in the page and the worker.');
preg_match('/pdfjsVersion = ([0-9.]+)/', (string) file_get_contents($root . '/lib/pdfjs/pdf.min.mjs'), $version);
$check(str_contains((string) file_get_contents($root . '/lib/pdfjs/worker.mjs'), 'pdf.worker.min.mjs?v=' . ($version[1] ?? 'unknown')), 'Update the worker version stamp when PDF.js is upgraded.');

echo "Render ceiling and PDF viewer compatibility passed ($count assertions).\n";
