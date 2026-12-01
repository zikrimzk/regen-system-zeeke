<?php
declare(strict_types=1);

namespace ReGen;

use DateTimeImmutable;
use DateTimeZone;

final class MochiCareerDates
{
    private const MONTH_NAMES = [
        'january|jan|januari','february|feb|februari','march|mar|mac','april|apr','may|mei','june|jun',
        'july|jul|julai','august|aug|ogos','september|sep|sept','october|oct|okt|oktober',
        'november|nov','december|dec|dis|disember',
    ];
    private const NUMERIC = '(?:\d{4}[-/](?:0?[1-9]|1[0-2])|(?:0?[1-9]|1[0-2])[-/]\d{4})';
    private const PRESENT = 'present|current(?:ly)?|ongoing|sekarang|masih(?: bekerja| di sini)?|kini|now|hari ini';
    private const START = 'start(?:ed)?|mula|bermula|commenced|join(?:ed)?|masuk';
    private const END = 'finish(?:ed)?|end(?:ed)?|stop(?:ped)?|tamat|habis|berakhir|resign(?:ed)?|berhenti|quit|left|keluar';
    private const JOIN = 'to|until|through|sampai|hingga|ke|habis|tamat';
    private const RELATIVE = '(?:last|this|next) month|bulan (?:lepas|lalu|ini|ni|depan|hadapan)';
    private const RELATIVE_YEAR = '(?:last|this|next) year|tahun (?:lepas|lalu|ini|ni|depan|hadapan)';

    public static function month(string $value): ?string
    {
        if (preg_match('~^(\d{4})[-/](0?[1-9]|1[0-2])$~D', $value, $parts)) {
            return sprintf('%s-%02d', $parts[1], (int)$parts[2]);
        }
        if (preg_match('~^(0?[1-9]|1[0-2])[-/](\d{4})$~D', $value, $parts)) {
            return sprintf('%s-%02d', $parts[2], (int)$parts[1]);
        }
        if (preg_match('/^(?:bulan|month)\h+(0?[1-9]|1[0-2])\h+(?:(?:tahun|year)\h+)?(\d{4})$/Diu', $value, $parts)
            || preg_match('/^(0?[1-9]|1[0-2])\h+(?:tahun|year)\h+(\d{4})$/Diu', $value, $parts)) {
            return sprintf('%s-%02d', $parts[2], (int)$parts[1]);
        }
        foreach (self::MONTH_NAMES as $index => $names) {
            if (preg_match('/^(?:' . $names . ')\h+(?:(?:tahun|year)\h+)?(\d{4})$/Diu', $value, $parts)) {
                return sprintf('%s-%02d', $parts[1], $index + 1);
            }
        }
        return null;
    }

    public static function supports(string $field, string $value, string $quote): bool
    {
        $periods = self::periods($quote);
        if ($periods) return in_array($value, array_column($periods, $field), true);
        $resolved = self::single($quote);
        return $resolved !== null && $resolved === $value && ($value !== 'Present' || $field === 'endDate');
    }

    public static function periods(string $text, ?DateTimeImmutable $now = null): array
    {
        if (self::ambiguousYear($text)) return [];
        $now = self::malaysiaTime($now);
        $month = self::monthPattern();
        preg_match_all('~(?<![\p{L}\d/])(' . $month . ')\h*(?:(?:' . self::JOIN . ')\h+|[–—-]\h*)'
            . '(' . $month . '|' . self::PRESENT . ')(?![\p{L}\d/])~iu', $text, $matches, PREG_SET_ORDER);
        if ($matches) return array_map(static fn(array $match): array => [
            'startDate'=>self::resolve($match[1], $now), 'endDate'=>self::resolve($match[2], $now),
            'startQuote'=>$match[1], 'endQuote'=>$match[2],
        ], $matches);

        $named = implode('|', self::MONTH_NAMES);
        $partial = '(?:bulan|month)\h+(?:0?[1-9]|1[0-2])(?!\d)|' . $named
            . '|(?<=(?:sampai|hingga)\h)(?:0?[1-9]|1[0-2])';
        $tokens = self::matches($text, $month . '|' . $partial . '|' . self::PRESENT);
        if (count($tokens) !== 2) return [];
        [[$a,$offsetA],[$b,$offsetB]] = $tokens;
        $between = substr($text, $offsetA + strlen($a), $offsetB - $offsetA - strlen($a));
        $left = substr($text, 0, $offsetA);
        $right = substr($text, $offsetB + strlen($b));
        $roleA = self::boundaryRole($left, $between);
        $roleB = self::boundaryRole($between, $right);
        $ordered = preg_match('/^\s*(?:(?:' . self::JOIN . ')\s+|[-–—]\s*)$/iu', $between) === 1;
        if (!$ordered && ($roleA === null || $roleB === null || $roleA === $roleB)) return [];

        $year = self::explicitYear($text);
        $first = self::resolve($a, $now, $year);
        $second = self::resolve($b, $now, $year);
        if ($roleA === 'endDate' && !$ordered) [$first,$second] = [$second,$first];
        if ($first === null || $first === 'Present' || $second === null) return [];
        $evidence = trim($text);
        return [['startDate'=>$first, 'endDate'=>$second,
            'startQuote'=>$evidence, 'endQuote'=>$evidence]];
    }

    public static function single(string $text, ?DateTimeImmutable $now = null, ?int $knownYear = null): ?string
    {
        if (self::ambiguousYear($text)) return null;
        $months = self::matches($text, self::monthPattern() . '|(?:bulan|month)\h+(?:0?[1-9]|1[0-2])|'
            . implode('|', self::MONTH_NAMES) . '|' . self::PRESENT);
        $year = self::explicitYear($text);
        if ($year === null && !preg_match('/\b(?:19|20)\d{2}\b/', $text)) $year = $knownYear;
        $clock = self::malaysiaTime($now);
        $values = array_unique(array_filter(array_map(
            static fn(array $match): ?string => self::resolve($match[0], $clock, $year), $months
        )));
        return count($months) === 1 && count($values) === 1 ? reset($values) : null;
    }

    public static function fieldRole(string $text): ?string
    {
        $start = preg_match('/\b(?:' . self::START . ')\b/iu', $text);
        $end = preg_match('/\b(?:' . self::END . ')\b/iu', $text);
        return $start === $end ? null : ($start ? 'startDate' : 'endDate');
    }

    private static function boundaryRole(string $before, string $after): ?string
    {
        if (preg_match('/\b(' . self::START . '|' . self::END . ')(?:\h+(?:in|pada))?\h*$/iu', $before, $label)
            || preg_match('/^\h*(' . self::START . '|' . self::END . ')\b/iu', $after, $label)) {
            return self::fieldRole($label[1]);
        }
        return null;
    }

    private static function matches(string $text, string $patterns): array
    {
        preg_match_all('~(?<![\p{L}\p{N}/])(?:' . $patterns . ')(?![\p{L}\p{N}/])~iu', $text, $matches, PREG_OFFSET_CAPTURE);
        return $matches[0];
    }

    private static function explicitYear(string $text): ?int
    {
        preg_match_all('/(?<!\d)(?:19|20)\d{2}(?!\d)/', $text, $years);
        $unique = array_unique($years[0]);
        return count($unique) === 1 ? (int) reset($unique) : null;
    }

    private static function ambiguousYear(string $text): bool
    {
        return (bool) preg_match('/\b(?:19|20)\d{2}\h+(?:or|atau)\h+(?:19|20)\d{2}\b/iu', $text);
    }

    private static function malaysiaTime(?DateTimeImmutable $now): DateTimeImmutable
    {
        $zone = new DateTimeZone(MochiPolicy::TIMEZONE);
        return $now ? $now->setTimezone($zone) : new DateTimeImmutable('now', $zone);
    }

    private static function resolve(string $token, DateTimeImmutable $now, ?int $year = null): ?string
    {
        $absolute = self::month($token);
        if ($absolute !== null) return $absolute;
        if (preg_match('/^(?:' . self::PRESENT . ')$/Diu', $token)) return 'Present';
        if (preg_match('/^(?:' . self::RELATIVE . ')$/Diu', $token)) {
            $offset = preg_match('/last|lepas|lalu/i', $token) ? '-1 month'
                : (preg_match('/next|depan|hadapan/i', $token) ? '+1 month' : '+0 month');
            return $now->modify('first day of this month')->modify($offset)->format('Y-m');
        }
        if (preg_match('/^(.*?)\h+(' . self::RELATIVE_YEAR . ')$/Diu', $token, $relative)) {
            $offset = preg_match('/last|lepas|lalu/i', $relative[2]) ? -1
                : (preg_match('/next|depan|hadapan/i', $relative[2]) ? 1 : 0);
            return self::month($relative[1] . ' ' . ((int) $now->format('Y') + $offset));
        }
        if ($year === null) return null;
        if (preg_match('/^(?:(?:bulan|month)\h+)?(0?[1-9]|1[0-2])$/Diu', $token, $parts)) {
            return sprintf('%04d-%02d', $year, (int)$parts[1]);
        }
        return self::month($token . ' ' . $year);
    }

    public static function numericRange(string $text): bool
    {
        return (bool)preg_match('~^' . self::NUMERIC . '\h*[-–—]\h*' . self::NUMERIC . '$~D', $text);
    }

    public static function context(array $newestFirst, ?DateTimeImmutable $now = null): array
    {
        $today = self::malaysiaTime($now);
        $month = $today->format('Y-m');
        $context = ['today_in_malaysia'=>$today->format('Y-m-d'), 'current_month_in_malaysia'=>$month];
        foreach ($newestFirst as $text) {
            $periods = self::periods($text, $today);
            if (!$periods) continue;
            $context['candidate_periods'] = array_map(static function (array $period) use ($month): array {
                $start = $period['startDate'];
                $end = $period['endDate'];
                return ['startDate'=>$start,'endDate'=>$end,'status'=>match (true) {
                    $end !== 'Present' && $start > $end => 'reversed',
                    $start > $month => 'future_start',
                    $end === 'Present' => 'ongoing',
                    $end > $month => 'future_end',
                    $end === $month => 'ends_this_month',
                    default => 'ended',
                }];
            }, array_slice($periods, 0, 6));
            break;
        }
        return $context;
    }

    public static function contradicts(string $reply, array $context): bool
    {
        $periods = $context['candidate_periods'] ?? [];
        if (count($periods) !== 1) return false;
        if (!preg_match('/\b(?:\d{4}|dates?|period|timeframe|start(?:ed)?|end(?:ed)?|months?|years?|tarikh|tempoh|bermula|tamat|bulan|tahun)\b/iu', $reply)) return false;
        return match ($periods[0]['status']) {
            'ended', 'ongoing' => (bool)preg_match('/\b(?:in the future|future dates?|has not started|hasn.t started|masih akan datang|belum (?:bermula|berlaku)|masa (?:depan|hadapan)|(?:did|do) you mean (?:19|20)\d{2}|maksud.{0,18}(?:19|20)\d{2}|tahun yang betul)\b/iu', $reply),
            'future_start', 'future_end' => (bool)preg_match('/\b(?:already (?:ended|finished|completed|passed)|already in the past|dah (?:habis|tamat|lepas)|sudah (?:habis|tamat|lepas))\b/iu', $reply),
            default => false,
        };
    }

    private static function monthPattern(): string
    {
        return '(?:' . self::NUMERIC . '|(?:(?:bulan|month)\h+)?(?:0?[1-9]|1[0-2])\h+(?:tahun|year)\h+\d{4}'
            . '|(?:bulan|month)\h+(?:0?[1-9]|1[0-2])\h+\d{4}'
            . '|(?:(?:' . implode('|', self::MONTH_NAMES) . ')|(?:bulan|month)\h+(?:0?[1-9]|1[0-2]))\h+(?:'
            . self::RELATIVE_YEAR . '|(?:(?:tahun|year)\h+)?\d{4})|' . self::RELATIVE . ')';
    }
}
