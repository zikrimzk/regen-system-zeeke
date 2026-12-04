<?php
declare(strict_types=1);

// Renders every design with a full fictional resume and reads it back the way screening software does.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
ReGen\Config::load($root);

$tool = getenv('PDFTOTEXT') ?: 'pdftotext';
exec(escapeshellarg($tool) . ' -v 2>&1', $ignored, $status);
if ($status === 127 || $status === 1) { fwrite(STDERR, "pdftotext is required (set PDFTOTEXT to its path).\n"); exit(2); }

$directory = sys_get_temp_dir() . '/kerjayaku-extraction-' . bin2hex(random_bytes(5));
mkdir($directory, 0700);
$full = static function (string $id): array {
    $resume = ReGen\TemplateCatalog::sample($id);
    $resume['personal']['linkedin'] = 'https://linkedin.com/in/zamir-example';
    $resume['experience'][0] += ['location' => 'Kuala Lumpur', 'employmentType' => 'Full-time'];
    $resume['education'][0] += ['cgpa' => '3.62', 'location' => 'Kuala Lumpur'];
    $resume['projects'] = [['title' => 'Warehouse Scheduling Tool', 'type' => 'Internal project', 'bullets' => ['Built a shared schedule that replaced three separate spreadsheets.']]];
    $resume['extracurricular'] = [['organization' => 'Student Business Club', 'role' => 'Treasurer', 'bullets' => ['Prepared the yearly budget and reported spending each month.']]];
    $resume['achievements'] = ['Received the team service award in 2023.'];
    $resume['references'] = [['name' => 'Aisha Hassan', 'position' => 'Operations Manager', 'company' => 'Syarikat Contoh', 'email' => 'aisha@example.com', 'phone' => '+60 12 000 1111']];
    $resume['sectionOrder'] = ReGen\Sanitizer::sectionOrder($resume['sectionOrder']);
    return $resume;
};
$headings = ['summary' => 'Summary', 'education' => 'Education', 'experience' => 'Work Experience', 'projects' => 'Projects', 'extracurricular' => 'Activities', 'skills' => 'Skills', 'achievements' => 'Achievements', 'certifications' => 'Certifications', 'references' => 'References'];
// Each list is the order a reader, and therefore a parser, must meet the text in.
$bodies = [
    'summary' => ['Operations specialist with experience'],
    'education' => ['Bachelor of Business Administration', 'Universiti Malaya', 'Sep 2016 - Jun 2020'],
    'experience' => ['Operations Specialist', 'Syarikat Contoh', 'Jun 2022 - Present', 'Coordinated cross-functional projects', 'Created weekly reporting', 'Documented operating procedures', 'Project Coordinator', 'Fieldwork Studio', 'Jul 2020 - May 2022', 'Managed project documentation', 'Organized client meetings'],
    'projects' => ['Warehouse Scheduling Tool', 'Internal project', 'Built a shared schedule'],
    'extracurricular' => ['Student Business Club', 'Treasurer', 'Prepared the yearly budget'],
    'skills' => ['Technical:', 'Software:', 'Interpersonal:'],
    'achievements' => ['Received the team service award'],
    'certifications' => ['Project Management Fundamentals'],
    'references' => ['Aisha Hassan', 'Operations Manager'],
];
$variants = ['default' => [], 'own-line-dates' => ['dates' => 'inline'], 'large-text' => ['size' => '12', 'spacing' => 'comfortable'], 'small-headings' => ['headingSize' => '9', 'headingStyle' => 'uppercase'], 'restyled' => ['bullets' => 'dash', 'skillsLayout' => 'rows', 'headerAlign' => 'center', 'font' => 'lato']];
$pdf = new ReGen\PdfService();
$failures = [];
$checked = 0;
try {
    foreach (ReGen\TemplateCatalog::all() as $template) {
        if (count($argv) > 1 && !in_array($template['id'], $argv, true)) continue;
        foreach ($variants as $variant => $appearance) {
            $resume = $full($template['id']);
            $resume['appearance'] = $appearance;
            $file = $directory . '/' . $template['id'] . '-' . $variant . '.pdf';
            file_put_contents($file, $pdf->generate($resume));
            // Physical layout catches anything set side by side, which simpler parsers merge into one line.
            foreach (['reading order' => '', 'raw' => '-raw', 'physical layout' => '-layout'] as $mode => $flag) {
                $output = [];
                exec(escapeshellarg($tool) . " -enc UTF-8 $flag " . escapeshellarg($file) . ' -', $output);
                $text = implode("\n", $output);
                $flat = mb_strtolower((string) preg_replace('/\s+/u', ' ', $text));
                $problems = [];
                if (!preg_match('/^\s*Zamir Zaini\s*$/miu', $text)) $problems[] = 'name is not on its own line';
                if (preg_match('/^(?:\p{Lu} ){3,}\p{Lu}/mu', $text)) $problems[] = 'letters are spaced apart';
                $position = 0;
                foreach ($resume['sectionOrder'] as $section) {
                    if (!isset($bodies[$section])) continue;
                    $heading = $headings[$section];
                    if (!preg_match('/^\s*' . preg_quote($heading, '/') . '\s*$/miu', $text)) $problems[] = "heading '$heading' is not on its own line";
                    foreach (array_merge([$heading], $bodies[$section]) as $expected) {
                        $found = mb_strpos($flat, mb_strtolower($expected), $position);
                        if ($found === false) { $problems[] = "'$expected' is missing or out of order"; break; }
                        $position = $found + mb_strlen($expected);
                    }
                }
                $checked++;
                if ($problems !== []) $failures[] = $template['id'] . " ($variant, $mode): " . implode('; ', array_slice($problems, 0, 3));
            }
        }
    }
} finally {
    if (getenv('KEEP_FIXTURES')) echo "Fixtures kept in $directory\n";
    else { array_map('unlink', glob($directory . '/*')); rmdir($directory); }
}
if ($failures !== []) { fwrite(STDERR, implode("\n", $failures) . "\n" . count($failures) . " of $checked extraction checks failed.\n"); exit(1); }
echo "Screening text extraction passed for every design ($checked checks).\n";
