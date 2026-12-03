<?php
declare(strict_types=1);

// Candidate pages receive a dictionary without the administration key groups. Fail if one of their scripts asks for such a key.
require dirname(__DIR__) . '/php/src/InterfaceText.php';

$root = dirname(__DIR__) . '/public/js';
$groups = implode('|', ReGen\InterfaceText::ADMIN_ONLY_GROUPS);
$failures = [];
$files = array_filter(array_merge(glob($root . '/*.js'), glob($root . '/sections/*.js')), static fn(string $f): bool => !str_starts_with(basename($f), 'admin'));
foreach ($files as $file) {
    if (preg_match_all('/[\'"`]((?:' . $groups . ')\.[A-Za-z0-9_]+)/', (string) file_get_contents($file), $found)) {
        foreach ($found[1] as $key) $failures[] = basename($file) . ' reads ' . $key;
    }
}
if ($failures) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}
echo 'Interface scope check passed (' . count($files) . " candidate scripts).\n";
