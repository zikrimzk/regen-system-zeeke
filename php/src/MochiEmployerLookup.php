<?php
declare(strict_types=1);

namespace ReGen;

final class MochiEmployerLookup
{
    private const TI = '\btexas\h+(?:instruments?|intruments?)\b';
    private const WORK = '/\b(?:i(?:\h+have\h+been)?|aku|saya)\h+(?:(?:pernah|dulu)\h+)?(?:worked|work|working|bekerja|kerja|interned|intern)\b/iu';
    private const MELAKA = '\b(?:batu\h+berendam|melaka|malacca)\b';
    private const KL = '\b(?:kuala\h+lumpur|kl)\b';
    private const SOURCE = 'https://www.ti.com/en-us/about-ti/newsroom/media-resources/press-kits/melaka-kuala-lumpur-malaysia-assembly-and-test-sites';

    public static function resolve(string $message, array $turns, bool $experienceSection = false): ?array
    {
        $statement = null;
        $locationReply = self::siteReply($message);
        if (!$locationReply && self::workAnchor($message, end($turns) ?: '', $experienceSection)) {
            $statement = $message;
        } elseif ($locationReply) {
            for ($index = count($turns) - 1; $index >= 0; $index--) {
                $turn = $turns[$index];
                if (self::siteReply($turn)) continue;
                if (self::workAnchor($turn, $turns[$index - 1] ?? '', $experienceSection)) $statement = $turn;
                break;
            }
        }
        if ($statement === null) return null;

        $legal = '/\bTexas\h+Instruments\h+(?:Electronics\h+Malaysia|Melaka|Malaysia)\h+Sdn\.?\h+Bhd\.?/iu';
        preg_match($legal, $statement, $name);
        $locationText = $locationReply ? $message
            : preg_split('/\h+(?:as|sebagai|for|from|dari|sejak)\h+|[;\n]|,\h+(?:i|aku|saya)\h+/iu', $statement, 2)[0];
        if (!$locationReply && isset($name[0]) && !str_contains(mb_strtolower($name[0]), 'melaka')) {
            $locationText = str_replace($name[0], '', $locationText);
        }
        $melaka = preg_match('/' . self::MELAKA . '/iu', $locationText, $melakaQuote);
        $kl = preg_match('/' . self::KL . '/iu', $locationText, $klQuote);
        if ($melaka === $kl) return ['statement'=>$statement,'site'=>null];

        return ['statement'=>$statement,'site'=>[
            'company'=>$name[0] ?? 'Texas Instruments',
            'location'=>$melaka ? 'Batu Berendam, Melaka' : 'Kuala Lumpur',
            'locationQuote'=>($melaka ? $melakaQuote : $klQuote)[0],
            'source'=>self::SOURCE,
            'usesPublicName'=>!isset($name[0]),
        ]];
    }

    public static function recentSite(array $turns, bool $experienceSection = false): ?array
    {
        for ($index = count($turns) - 1; $index >= max(0, count($turns) - 4); $index--) {
            $turn = $turns[$index];
            if (!self::siteReply($turn) && !preg_match(self::WORK, $turn)) continue;
            return self::resolve($turn, array_slice($turns, 0, $index), $experienceSection)['site'] ?? null;
        }
        return null;
    }

    public static function mentionsEmployer(string $text): bool
    {
        return (bool)preg_match('/' . self::TI . '/iu', $text);
    }

    private static function workAnchor(string $text, string $previous, bool $experienceSection): bool
    {
        return self::mentionsEmployer($text) && (
            preg_match(self::WORK, $text)
            || (preg_match('/^' . self::TI . '[.!\s]*$/iu', $text) && ($experienceSection || preg_match(self::WORK, $previous)))
        );
    }

    private static function siteReply(string $text): bool
    {
        return (bool)preg_match('/^(?:(?:yang|the|dekat|kat|di|at|texas|instruments?)\h+)*'
            . '(?:' . self::MELAKA . '|' . self::KL . ')(?:[\h,]+(?:(?:in|kat|dekat|di)\h+)?(?:melaka|malaysia|site|branch|one|plant|punya|tu|ye|ya))?[,!.\s]*$/iu', trim($text));
    }
}
