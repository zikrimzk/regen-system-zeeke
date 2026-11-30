<?php
declare(strict_types=1);

namespace ReGen;

/** Device artwork supplied for the public entry pages. */
final class PublicProduct
{
    public const MEDIA = [
        'LAPTOP' => ['resume-studio-laptop', 2240, 1307, 'resumeDesktopAlt'],
        'PHONE' => ['resume-studio-mobile', 892, 1777, 'resumeMobileAlt'],
        'STUDIO_SECTIONS' => ['resume-studio-sections', 892, 975, 'resumeSectionsAlt'],
        'LETTER_PHONE' => ['cover-letter-closeup', 892, 1057, 'letterMobileAlt'],
        'AI' => ['resume-writing-closeup', 1140, 1110, 'aiSuggestionCropAlt'],
        'AUTH' => ['auth-resume-studio-original', 3702, 1884, 'resumeDesktopAlt', 'png'],
        'MOCHI' => ['mochi-chat-laptop', 1372, 1036, 'mochiChatAlt'],
        'MOCHI_PHONE' => ['mochi-chat-mobile', 706, 1033, 'mochiChatAlt'],
        'PROGRESS' => ['dashboard-progress-closeup', 706, 1013, 'progressAlt'],
        'TEMPLATE_LAPTOP' => ['resume-template-laptop', 2240, 1302, 'templateLaptopAlt'],
        'TEMPLATE_PHONE' => ['resume-template-mobile', 1046, 1288, 'templatePhoneAlt'],
    ];

    private const SIZES = [
        'LAPTOP' => 'min(51vw, 670px)',
        'PHONE' => '(max-width: 620px) min(75vw, 250px), 185px',
        'STUDIO_SECTIONS' => '(max-width: 620px) min(85vw, 270px), 235px',
        'LETTER_PHONE' => '(max-width: 620px) min(85vw, 270px), 235px',
        'AI' => '(max-width: 620px) 88vw, min(54vw, 680px)',
        'MOCHI' => 'min(56vw, 650px)',
        'MOCHI_PHONE' => 'min(85vw, 300px)',
        'PROGRESS' => 'min(78vw, 360px)',
        'TEMPLATE_LAPTOP' => 'min(42vw, 520px)',
        'TEMPLATE_PHONE' => '(max-width: 620px) min(82vw, 320px), min(33vw, 216px)',
    ];

    public static function screenshots(string $root, string $file, string $locale): array
    {
        return match ($file) {
            'landing.html' => [
                '{{MARKETING_LAPTOP}}' => self::mockup($root, 'LAPTOP', $locale, 620),
                '{{MARKETING_PHONE}}' => self::mockup($root, 'PHONE', $locale),
                '{{MARKETING_STUDIO_PHONE}}' => self::mockup($root, 'STUDIO_SECTIONS', $locale, lazy: true),
                '{{MARKETING_LETTER_PHONE}}' => self::mockup($root, 'LETTER_PHONE', $locale, lazy: true),
                '{{MARKETING_AI}}' => self::mockup($root, 'AI', $locale, lazy: true),
                '{{MARKETING_MOCHI}}' => self::mockup($root, 'MOCHI', $locale, 620, true, 'MOCHI_PHONE'),
                '{{MARKETING_PROGRESS}}' => self::mockup($root, 'PROGRESS', $locale, lazy: true),
                '{{MARKETING_TEMPLATE_LAPTOP}}' => self::mockup($root, 'TEMPLATE_LAPTOP', $locale, 620, true),
                '{{MARKETING_TEMPLATE_PHONE}}' => self::mockup($root, 'TEMPLATE_PHONE', $locale, lazy: true),
            ],
            'login.html', 'register.html' => [
                '{{MARKETING_AUTH}}' => self::mockup($root, 'AUTH', $locale, 820),
            ],
            default => [],
        };
    }

    private static function mediaSource(string $root, string $key, string $suffix = ''): string
    {
        [$name] = self::MEDIA[$key];
        $extension = self::MEDIA[$key][4] ?? 'webp';
        $source = "/img/marketing/mockups/$name$suffix.$extension";
        foreach ([$root . '/public', $root] as $directory) {
            if (is_file($directory . $source)) {
                return $source . '?v=' . substr(hash_file('sha256', $directory . $source), 0, 12);
            }
        }
        return $source;
    }

    private static function srcSet(string $root, string $key, string $source): string
    {
        [, $width] = self::MEDIA[$key];
        $compact = self::mediaSource($root, $key, '-compact');
        return $compact . ' ' . (int) round($width / 2) . 'w, ' . $source . ' ' . $width . 'w';
    }

    private static function mockup(string $root, string $key, string $locale, ?int $mobileBreakpoint = null, bool $lazy = false, ?string $mobileKey = null): string
    {
        [, $width, $height, $label] = self::MEDIA[$key];
        $source = self::mediaSource($root, $key);
        $alt = InterfaceText::html('commercial.' . $label, $locale);
        $loading = $lazy ? 'loading="lazy"' : ($key === 'PHONE' ? '' : 'fetchpriority="high"');
        $responsive = isset(self::SIZES[$key])
            ? ' srcset="' . self::srcSet($root, $key, $source) . '" sizes="' . self::SIZES[$key] . '"' : '';
        $image = "<img src=\"$source\"$responsive width=\"$width\" height=\"$height\" alt=\"$alt\" decoding=\"async\" $loading>";
        if ($mobileBreakpoint === null) return $image;

        $media = '<source media="(max-width:' . $mobileBreakpoint . 'px)"';
        if ($mobileKey === null) return '<picture>' . $media . ' srcset="/img/marketing/pixel.svg">' . $image . '</picture>';

        [, $mobileWidth, $mobileHeight] = self::MEDIA[$mobileKey];
        $mobileSources = self::srcSet($root, $mobileKey, self::mediaSource($root, $mobileKey));
        return '<picture>' . $media . ' srcset="' . $mobileSources . '" sizes="' . self::SIZES[$mobileKey]
            . '" width="' . $mobileWidth . '" height="' . $mobileHeight . '">' . $image . '</picture>';
    }

    public static function supportContact(string $labelKey = 'nav.support'): string
    {
        try {
            $email = (new AdminRepository(Database::connection()))->settings()['supportEmail'] ?? '';
        } catch (\Throwable) {
            return '';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return '';
        return '<a href="mailto:'.htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'
            .InterfaceText::html($labelKey).'</a>';
    }
}
