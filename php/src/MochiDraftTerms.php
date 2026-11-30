<?php
declare(strict_types=1);

namespace ReGen;

final class MochiDraftTerms
{
    private const LABELS = ['jobTitle','role','position','degree','title','type'];
    private const TERMS = [
        'fronend'=>'front-end', 'front end'=>'front-end', 'frontend'=>'front-end',
        'back end'=>'back-end', 'backend'=>'back-end', 'full stack'=>'full-stack',
        'web dev'=>'web developer', 'software dev'=>'software developer',
        'intership'=>'internship', 'dashbaord'=>'dashboard', 'managment'=>'management',
        'developement'=>'development', 'developper'=>'developer', 'assitant'=>'assistant',
        'part time'=>'part-time', 'full time'=>'full-time',
    ];
    private const EMPLOYERS = [
        '99 Speedmart'=>['99 speedmart','99 speed mart','99speedmart'],
        'ZUS Coffee'=>['zus coffee','zus coffe'],
        'Texas Instruments'=>['texas instrument','texas instruments','texas intrument','texas intruments'],
    ];

    public static function publicTerm(string $message): ?string
    {
        if (!preg_match('/^(?:mochi[,!\h]+)?(?:check (?:the )?public (?:spelling|name)(?: of)?|look up the public name of|semak ejaan awam)\h+([^!?]+)[!?]?$/iuD', trim($message), $match)) return null;
        $term = trim($match[1], " .\t");
        if (mb_strlen($term) < 2 || mb_strlen($term) > 90 || MochiCoach::redact($term) !== $term
            || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .&+()\x27-]*$/uD',$term)
            || preg_match('/\b(?:i|we|my|our|aku|saya|alamat|kerja\h+dekat|worked\h+at|resume|cv)\b/iu',$term)) return null;
        return $term;
    }

    public static function label(string $field, string $value): string
    {
        if ($field === 'institution') return InstitutionDirectory::canonicalName($value) ?? $value;
        if ($field === 'company') {
            foreach (self::EMPLOYERS as $name => $aliases) {
                if (in_array(self::key($value), $aliases, true)) return $name;
            }
            return $value;
        }
        if (!in_array($field, self::LABELS, true)) return $value;
        $clean = $value;
        foreach (self::TERMS as $typed => $polished) {
            $clean = preg_replace_callback('/\b' . preg_quote($typed, '/') . '\b/iu',
                static fn(array $match): string => ctype_upper($match[0][0]) ? ucfirst($polished) : $polished, $clean) ?? $clean;
        }
        if ($clean !== mb_strtolower($clean)) return $clean;
        $clean = mb_convert_case($clean, MB_CASE_TITLE);
        return preg_replace_callback('/(?<=\s)(In|Of|And|For|At|With)(?=\s)/u',
            static fn(array $match): string => strtolower($match[0]), $clean) ?? $clean;
    }

    public static function supportsLabel(string $field, string $value, string $quote): bool
    {
        if (self::contains($quote, $value)) return true;
        $polished = self::key(self::label($field, $value));
        if ($polished === self::key(self::label($field, $quote))) return true;
        if (!in_array($field, self::LABELS, true)) return false;
        // Restrict the comparison to wording within the supplied quote. Do not replace identities or add qualifiers.
        $source = self::label($field, $quote);
        return self::contains($source, $polished) || self::oneTypo(self::key($source), $polished);
    }

    public static function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/u', $value) ?: []), static fn(string $item): bool => $item !== ''));
    }

    private static function contains(string $source, string $value): bool
    {
        return (bool)preg_match('/(?<![\p{L}\p{N}])' . preg_quote(self::key($value), '/') . '(?![\p{L}\p{N}])/u', self::key($source));
    }

    private static function oneTypo(string $source, string $label): bool
    {
        $supplied = explode(' ', $source);
        $proposed = explode(' ', $label);
        if (count($supplied) !== count($proposed)) return false;
        $changes = 0;
        foreach ($supplied as $index => $word) {
            $corrected = $proposed[$index];
            if ($word === $corrected) continue;
            // Keep numbers, acronyms, and short terms exact. Permit a single dropped or repeated letter.
            if (++$changes > 1 || !preg_match('/^[a-z]{6,}$/D', $word) || !preg_match('/^[a-z]{6,}$/D', $corrected)
                || abs(strlen($word) - strlen($corrected)) !== 1 || levenshtein($word, $corrected) !== 1) return false;
        }
        return $changes === 1;
    }

    private static function key(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(['’','–','—'], ["'",'-','-'], $text)) ?? $text));
    }
}
