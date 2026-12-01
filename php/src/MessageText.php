<?php
declare(strict_types=1);
namespace ReGen;

/**
 * Conversation text: support messages, saved replies and review notes (admin v3, phase A9).
 * Unlike Sanitizer::cleanText(), which tidies resume bullets, it keeps blank lines between paragraphs and list
 * markers such as "1." or "-", which matter in instructions and replies. Output is plain text, escaped when shown.
 */
final class MessageText
{
    public static function clean(mixed $value, int $max = 10000): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($normalized)) $text = $normalized;
        }
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200D}\x{FEFF}]/u', '', $text) ?? '';
        $text = str_replace(["\r\n", "\r", "\t", "\u{00A0}"], ["\n", "\n", ' ', ' '], $text);
        $text = preg_replace('/[ ]+\n/u', "\n", $text) ?? '';
        $text = trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? '');
        return mb_substr($text, 0, $max);
    }
}
