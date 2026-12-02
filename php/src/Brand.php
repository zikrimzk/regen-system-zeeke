<?php
declare(strict_types=1);

namespace ReGen;

final class Brand
{
    public const NAME = 'Kerjayaku.';
    public const PRODUCT = 'Kerjayaku';
    public const REGISTRATION = 'AS0482253-X';
    public const COMPANY = 'Zeeke Software Solution';
    /** The owner has approved the Terms of Use (December 2026). Set back to false to show the draft notice again. */
    public const LEGAL_REVIEWED = true;
    public const SUPPORT_EMAIL = 'support@kerjayaku.my';
    public const INSTAGRAM = 'https://www.instagram.com/kerjayaku.my';
    public const THREADS = 'https://www.threads.com/@kerjayaku.my';

    public static function wordmark(): string
    {
        return '<span class="product-wordmark" aria-hidden="true"><svg class="kerjayaku-lockup" viewBox="0 0 1180 264" width="1180" height="264" focusable="false">'
            . '<use href="/img/kerjayaku-brand.svg#lockup"></use></svg></span>';
    }

    public static function compactMark(): string
    {
        return '<span class="admin-brand-compact" aria-hidden="true"><svg viewBox="0 0 280 264" width="32" height="30" focusable="false">'
            . '<use href="/img/kerjayaku-brand.svg#mark"></use></svg></span>';
    }

    public static function display(string $value, string $fallback = self::PRODUCT): string
    {
        return $value === '' || strcasecmp($value, 'ReGen') === 0 ? $fallback : $value;
    }
}
