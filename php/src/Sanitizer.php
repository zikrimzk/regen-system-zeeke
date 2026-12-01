<?php
declare(strict_types=1);

namespace ReGen;

final class Sanitizer
{
    private const ALLOWED_SECTIONS = [
        'templateId', 'sectionOrder', 'appearance', 'documentSettings', 'personal', 'summary', 'education', 'experience', 'projects',
        'extracurricular', 'skills', 'achievements', 'certifications', 'references', 'writing', 'additional',
    ];

    public static function sectionOrder(mixed $value): array
    {
        $defaults = ['summary','experience','education','projects','skills','certifications','achievements','extracurricular','additional','references'];
        $ordered = is_array($value) ? array_values(array_unique(array_filter($value, static fn ($id) => is_string($id) && in_array($id, $defaults, true)))) : [];
        return array_merge($ordered, array_values(array_diff($defaults, $ordered)));
    }

    public static function isAllowedSection(string $section): bool
    {
        return in_array($section, self::ALLOWED_SECTIONS, true);
    }

    /** A numeric setting on an exact step inside an allowed range, as a canonical string; null otherwise. */
    private static function step(mixed $value, float $min, float $max, float $step): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
        $value = trim((string) $value);
        if (!preg_match('/^\d{1,2}(?:\.\d{1,2})?$/', $value)) return null;
        $number = (float) $value;
        $steps = ($number - $min) / $step;
        if ($number < $min || $number > $max || abs($steps - round($steps)) > 1e-6) return null;
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    /** A custom document colour must keep at least 4.5:1 contrast on white paper. */
    public static function readableColor(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^#([0-9a-f]{6})$/i', $value, $match)) return '';
        $channel = static function (string $hex): float { $c = hexdec($hex) / 255; return $c <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4; };
        [$r, $g, $b] = array_map($channel, str_split($match[1], 2));
        $luminance = .2126 * $r + .7152 * $g + .0722 * $b;
        return 1.05 / ($luminance + .05) >= 4.5 ? strtolower($value) : '';
    }

    public static function appearance(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $font = match ($value['font'] ?? 'template') {
            'arial','calibri','sans' => 'sans',
            'times','georgia','serif' => 'serif',
            'source','lato','garamond','baskerville' => $value['font'],
            default => 'template',
        };
        $color = in_array($value['color'] ?? 'accent', ['accent','black','crimson','navy','jade','teal','plum','slate','forest','custom'], true) ? ($value['color'] ?? 'accent') : 'accent';
        $custom = self::readableColor($value['customColor'] ?? '');
        if ($color === 'custom' && $custom === '') $color = 'accent';
        return [
            'font' => $font,
            'size' => self::step($value['size'] ?? '', 10, 12.5, .5) ?? '11',
            'spacing' => in_array($value['spacing'] ?? '', ['compact','balanced','comfortable'], true) ? $value['spacing'] : 'balanced',
            'color' => $color,
            'customColor' => $custom,
            'headerAlign' => in_array($value['headerAlign'] ?? '', ['left','center'], true) ? $value['headerAlign'] : 'template',
            'headingRule' => in_array($value['headingRule'] ?? '', ['line','none'], true) ? $value['headingRule'] : 'template',
            'letterSubject' => ($value['letterSubject'] ?? '') === 'hide' ? 'hide' : 'show',
            'letterSignoff' => ($value['letterSignoff'] ?? '') === 'regards' ? 'regards' : 'formal',
            // Legacy presets remain valid; Page setup now saves exact millimetres.
            'margins' => in_array($value['margins'] ?? '', ['compact','balanced','generous'], true) ? $value['margins'] : (self::step($value['margins'] ?? '', 10, 25, 1) ?? 'balanced'),
            'lineHeight' => ($value['lineHeight'] ?? '') === 'template' ? 'template' : (self::step($value['lineHeight'] ?? '', 1.15, 1.6, .05) ?? 'template'),
            'sectionGap' => self::step($value['sectionGap'] ?? '', 4, 20, 1) ?? 'template',
            'headingSize' => self::step($value['headingSize'] ?? '', 9, 14, .5) ?? 'template',
            'nameSize' => self::step($value['nameSize'] ?? '', 18, 36, 1) ?? 'template',
            'headingStyle' => in_array($value['headingStyle'] ?? '', ['template','title','uppercase'], true) ? $value['headingStyle'] : 'template',
            'bullets' => in_array($value['bullets'] ?? '', ['disc','square','dash'], true) ? $value['bullets'] : 'template',
            'skillsLayout' => in_array($value['skillsLayout'] ?? '', ['rows','inline'], true) ? $value['skillsLayout'] : 'template',
            'dates' => ($value['dates'] ?? '') === 'inline' ? 'inline' : 'right',
            'photoShape' => ($value['photoShape'] ?? '') === 'square' ? 'square' : 'portrait',
            'photoPosition' => ($value['photoPosition'] ?? '') === 'left' ? 'left' : 'right',
            'photoFocus' => in_array($value['photoFocus'] ?? '', ['top','center','bottom'], true) ? $value['photoFocus'] : 'top',
        ];
    }

    public static function cleanText(mixed $value, bool $multiline = false, int $max = 5000): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
            if (is_string($normalized)) {
                $text = $normalized;
            }
        }
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200D}\x{FEFF}]/u', '', $text) ?? '';
        $text = str_replace(["\u{00A0}", "\r\n", "\r", "\t"], [' ', "\n", "\n", ' '], $text);
        $lines = preg_split('/\n/u', $text) ?: [];
        $cleaned = [];
        foreach ($lines as $line) {
            $line = preg_replace(
                '/^[\s>]*(?:[•●○◦▪▫■□‣⁃*]|[-\x{2013}\x{2014}]{1,2}|\d{1,3}[.)]|[a-zA-Z][.)])\s+/u',
                '',
                $line
            ) ?? '';
            $line = trim(preg_replace('/[ ]{2,}/u', ' ', $line) ?? '');
            if ($line !== '') {
                $cleaned[] = $line;
            }
        }
        $result = $multiline
            ? implode("\n", $cleaned)
            : trim(preg_replace('/[ ]{2,}/u', ' ', implode(' ', $cleaned)) ?? '');
        return mb_substr($result, 0, $max);
    }

    /** @return list<string> */
    public static function cleanBullets(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach (array_slice($value, 0, 50) as $item) {
            $lines = explode("\n", self::cleanText($item, true));
            foreach ($lines as $line) {
                $clean = self::cleanText($line);
                if ($clean !== '') {
                    $result[] = $clean;
                }
            }
        }
        return $result;
    }

    public static function sanitizeSection(string $section, mixed $data): mixed
    {
        return match ($section) {
            'templateId' => TemplateCatalog::get($data)['id'],
            'sectionOrder' => self::sectionOrder($data),
            'appearance' => self::appearance($data),
            'writing' => ResumeWriting::settings($data),
            'additional' => ResumeWriting::additional($data),
            'documentSettings' => [
                'sectionOrder' => self::sectionOrder(is_array($data) ? ($data['sectionOrder'] ?? []) : []),
                'appearance' => self::appearance(is_array($data) ? ($data['appearance'] ?? []) : []),
                'writing' => ResumeWriting::settings(is_array($data) ? ($data['writing'] ?? []) : []),
            ],
            'personal' => self::sanitizePersonal($data),
            'summary' => self::cleanText($data, true),
            'education' => self::cleanEntries($data, static fn (array $item): array => [
                'degree' => self::cleanText($item['degree'] ?? ''),
                'institution' => self::cleanText($item['institution'] ?? ''),
                'institutionCountry' => self::cleanText($item['institutionCountry'] ?? ''),
                'location' => self::cleanText($item['location'] ?? ''),
                'cgpa' => self::cleanText($item['cgpa'] ?? ''),
                'academicResultType' => self::cleanText($item['academicResultType'] ?? ''),
                'startDate' => self::cleanText($item['startDate'] ?? ''),
                'endDate' => self::cleanText($item['endDate'] ?? ''),
            ]),
            'experience' => self::cleanEntries($data, static fn (array $item): array => [
                'jobTitle' => self::cleanText($item['jobTitle'] ?? ''),
                'company' => self::cleanText($item['company'] ?? ''),
                'employmentType' => self::cleanText($item['employmentType'] ?? ''),
                'locationCountry' => self::cleanText($item['locationCountry'] ?? ''),
                'location' => self::cleanText($item['location'] ?? ''),
                'startDate' => self::cleanText($item['startDate'] ?? ''),
                'endDate' => self::cleanText($item['endDate'] ?? ''),
                'bullets' => self::cleanBullets($item['bullets'] ?? []),
            ]),
            'projects' => self::cleanEntries($data, static fn (array $item): array => [
                'title' => self::cleanText($item['title'] ?? ''),
                'type' => self::cleanText($item['type'] ?? ''),
                // Fold legacy descriptions into the bullets without repeating exact matches.
                'bullets' => array_values(array_unique([
                    ...self::cleanBullets($item['bullets'] ?? []),
                    ...self::cleanBullets([$item['description'] ?? '']),
                ])),
            ]),
            'extracurricular' => self::cleanEntries($data, static fn (array $item): array => [
                'organization' => self::cleanText($item['organization'] ?? ''),
                'role' => self::cleanText($item['role'] ?? ''),
                'bullets' => self::cleanBullets($item['bullets'] ?? []),
            ]),
            'skills' => self::sanitizeSkills($data),
            'achievements', 'certifications' => self::cleanBullets($data),
            'references' => self::sanitizeReferences($data),
            default => $data,
        };
    }

    /** @return array<string, mixed> */
    public static function sanitizeResume(mixed $resume): array
    {
        $source = is_array($resume) ? $resume : [];
        $references = $source['references'] ?? [];
        if ((!is_array($references) || $references === []) && isset($source['reference'])) {
            $references = $source['reference'];
        }
        if ((!is_array($references) || $references === []) && isset($source['referees'])) {
            $references = $source['referees'];
        }

        return [
            'templateId' => TemplateCatalog::get($source['templateId'] ?? 'classic')['id'],
            'showPhoto' => TemplateCatalog::get($source['templateId'] ?? 'classic')['photo'],
            'sectionOrder' => self::sectionOrder($source['sectionOrder'] ?? []),
            'appearance' => self::appearance($source['appearance'] ?? []),
            'writing' => ResumeWriting::settings($source['writing'] ?? []),
            'additional' => ResumeWriting::additional($source['additional'] ?? []),
            'personal' => self::sanitizePersonal($source['personal'] ?? []),
            'summary' => self::sanitizeSection('summary', $source['summary'] ?? ''),
            'education' => self::sanitizeSection('education', $source['education'] ?? []),
            'experience' => self::sanitizeSection('experience', $source['experience'] ?? []),
            'projects' => self::sanitizeSection('projects', $source['projects'] ?? []),
            'extracurricular' => self::sanitizeSection('extracurricular', $source['extracurricular'] ?? []),
            'skills' => self::sanitizeSkills($source['skills'] ?? []),
            'achievements' => self::sanitizeSection('achievements', $source['achievements'] ?? []),
            'certifications' => self::sanitizeSection('certifications', $source['certifications'] ?? []),
            'references' => self::sanitizeReferences($references),
        ];
    }

    /** @return array<string, mixed> */
    private static function sanitizePersonal(mixed $data): array
    {
        $data = is_array($data) ? $data : [];
        $country = self::cleanText($data['locationCountry'] ?? '');
        $state = self::cleanText($data['locationState'] ?? '');
        $postcode = self::cleanText($data['postcode'] ?? '');
        $structured = $country === 'Malaysia'
            ? implode(', ', array_values(array_filter([$postcode, $state, $country])))
            : $country;

        return [
            'fullName' => self::cleanText($data['fullName'] ?? ''),
            'jobTitle' => self::cleanText($data['jobTitle'] ?? ''),
            'email' => mb_strtolower(self::cleanText($data['email'] ?? '')),
            'phone' => self::cleanText($data['phone'] ?? ''),
            'linkedin' => self::cleanText($data['linkedin'] ?? ''),
            'portfolio' => self::cleanText($data['portfolio'] ?? '',false,300),
            'address' => $structured !== '' ? $structured : self::cleanText($data['address'] ?? ''),
            'streetAddress' => '',
            'locationCountry' => $country,
            'locationState' => $state,
            'locationCity' => '',
            'postcode' => $postcode,
            'photoPath' => is_string($data['photoPath'] ?? null) ? $data['photoPath'] : '',
            'photoBase64' => is_string($data['photoBase64'] ?? null) ? $data['photoBase64'] : '',
        ];
    }

    /** @return array<string, mixed> */
    private static function sanitizeSkills(mixed $data): array
    {
        $data = is_array($data) ? $data : [];
        $custom = [];
        foreach (array_slice(is_array($data['custom'] ?? null) ? $data['custom'] : [], 0, 20) as $item) {
            $item = is_array($item) ? $item : [];
            $row = [
                'label' => self::cleanText($item['label'] ?? ''),
                'value' => self::cleanText($item['value'] ?? ''),
            ];
            if ($row['label'] !== '' || $row['value'] !== '') {
                $custom[] = $row;
            }
        }
        return [
            'interpersonal' => self::cleanText($data['interpersonal'] ?? ''),
            'software' => self::cleanText($data['software'] ?? ''),
            'technical' => self::cleanText($data['technical'] ?? ''),
            'language' => self::cleanText($data['language'] ?? ''),
            'custom' => $custom,
        ];
    }

    /** @return list<array<string, string>> */
    private static function sanitizeReferences(mixed $data): array
    {
        return self::cleanEntries($data, static fn (array $item): array => [
            'name' => self::cleanText(
                $item['name'] ?? $item['fullName'] ?? $item['referenceName'] ?? ''
            ),
            'position' => self::cleanText(
                $item['position'] ?? $item['jobTitle'] ?? $item['title'] ?? $item['company'] ?? ''
            ),
            'email' => self::cleanText($item['email'] ?? ''),
            'phone' => self::cleanText($item['phone'] ?? $item['contact'] ?? ''),
            'phoneCountry' => self::cleanText($item['phoneCountry'] ?? ''),
        ]);
    }

    /**
     * @template T of array<string, mixed>
     * @param mixed $data
     * @param callable(array<string, mixed>):T $mapper
     * @return list<T>
     */
    private static function cleanEntries(mixed $data, callable $mapper): array
    {
        if (!is_array($data)) {
            return [];
        }
        $result = [];
        foreach (array_slice($data, 0, 50) as $entry) {
            $mapped = $mapper(is_array($entry) ? $entry : []);
            $hasValue = false;
            array_walk_recursive($mapped, static function (mixed $value) use (&$hasValue): void {
                if ($value !== '' && $value !== null && $value !== []) {
                    $hasValue = true;
                }
            });
            if ($hasValue) {
                $result[] = $mapped;
            }
        }
        return $result;
    }
}
