<?php
declare(strict_types=1);

namespace ReGen;

final class MochiResumeIntake
{
    private const SKILLS = [
        'technical' => [
            'HTML'=>['html'], 'CSS'=>['css'], 'JavaScript'=>['javascript','java script','javascrpt','javscript','javascipt'],
            'TypeScript'=>['typescript','type script','typescrpt'],
            'Visual Basic 6'=>['visual basic 6','visual basic 6.0','vb6','vb 6'], 'PHP'=>['php'], 'Python'=>['python'],
            'Java'=>['java'], 'C++'=>['c++'], 'C#'=>['c#'], 'SQL'=>['sql'], 'React'=>['react','react.js','reactjs'],
            'Node.js'=>['node.js','nodejs','node js'], 'Next.js'=>['next.js','nextjs','next js'],
            'MySQL'=>['mysql','my sql'], 'PostgreSQL'=>['postgresql','postgres'],
            'REST APIs'=>['rest apis','rest api','restful api','restful apis'],
            'Tailwind CSS'=>['tailwind css','tailwindcss','tailwind'],
        ],
        'software' => [
            'VS Code'=>['vs code','vscode','visual studio code','visual studio cod','vs cod'],
            'Microsoft Excel'=>['excel','microsoft excel','microsoft exel','ms excel'],
            'Microsoft Word'=>['microsoft word'], 'Git'=>['git'], 'Figma'=>['figma'], 'Canva'=>['canva'], 'Power BI'=>['power bi','powerbi'],
        ],
    ];
    public static function skills(string $message, array $userTurns): ?array
    {
        $statement = $message;
        if (preg_match('/^(?:yes|ya|yup|boleh|belajar(?: sendiri)?|self.taught|saya belajar|aku belajar|add (?:them|those skills)|masukkan semua)[.!\s]*$/iu', $message)) {
            foreach (array_reverse($userTurns) as $turn) {
                if (preg_match('/^(?:yes|ya|boleh|belajar(?: sendiri)?|self.taught|saya belajar|aku belajar)[.!\s]*$/iu', $turn)) continue;
                $statement = $turn;
                break;
            }
        }
        if (!preg_match('/^(?:(?:aku|saya)\s+(?:ada|ade|tahu|pandai|belajar|boleh guna|boleh pakai)\s+|i\s+(?:know|have|learned|learnt|can use)\s+|(?:my\s+)?(?:skills?|kemahiran)(?:\s+aku|\s+saya)?\s*:\s*)(?<list>[^?\n]+)$/iu', $statement, $match)) return null;
        $list = trim(preg_replace('/\s+(?:skills?|skiils?|kemahiran)[,.!\s]*$/iu', '', $match['list']) ?? $match['list'], " ,.!\t");
        $parts = preg_split('/\s*[,;]\s*|\s+(?:and|dan|serta|&)\s+/iu', $list, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$parts || count($parts) > 12) return null;
        $groups = [];
        foreach ($parts as $part) {
            $part = preg_replace('/^(?:and|dan|serta)\s+/iu', '', trim($part)) ?? $part;
            [$name,$group] = self::skill($part);
            if ($group === null) return null; // Let the model classify skills outside the supported names.
            $groups[$group][$name] = $part;
        }
        return [
            'section'=>'skills',
            'fields'=>array_map(static fn(array $items): string => implode("\n", array_keys($items)), $groups),
            'evidence'=>array_map(static fn(array $items): string => implode(' · ', $items), $groups),
        ];
    }

    /** @return array{string,?string} */
    public static function skill(string $value): array
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? $value));
        foreach (self::SKILLS as $group => $options) {
            foreach ($options as $name => $aliases) {
                if (in_array($key, $aliases, true)) return [$name,$group];
            }
        }
        return [trim($value),null];
    }

    public static function mentionsSkill(string $source, string $skill): bool
    {
        [$name,$group] = self::skill($skill);
        $aliases = $group ? self::SKILLS[$group][$name] : [$skill];
        foreach ($aliases as $alias) {
            $pattern = '/(?<![\p{L}\p{N}_+#])' . preg_quote($alias, '/') . '(?![\p{L}\p{N}_+#])/iu';
            if (preg_match($pattern, $source)) return true;
        }
        return false;
    }

    public static function refineSkills(string $value, string $evidence): ?string
    {
        $names = [];
        foreach (MochiDraftTerms::list($value) as $item) {
            [$name,$group] = self::skill($item);
            if ($group !== null) {
                if (!self::mentionsSkill($evidence, $item)) return null;
            } elseif (!MochiDraftTerms::supportsLabel('title', $name, $evidence)) return null;
            $names[mb_strtolower($name)] ??= $name;
        }
        return $names ? implode("\n", $names) : null;
    }

    public static function employmentType(string $source): ?string
    {
        foreach ([
            'Part-time'=>'part[\h-]*time|sambilan',
            'Full-time'=>'full[\h-]*time|sepenuh masa',
            'Internship'=>'intern(?:ship)?|praktikal|latihan industri',
            'Contract'=>'contract|kontrak',
            'Temporary'=>'temporary|sementara',
            'Freelance'=>'freelance|bebas',
            'Apprenticeship'=>'apprentice(?:ship)?|perantis',
            'Volunteer'=>'volunteer|sukarelawan',
        ] as $type => $words) {
            if (preg_match('/\b(?:' . $words . ')\b/iu', $source)) return $type;
        }
        return null;
    }

    public static function experience(string $message, array $userTurns): ?array
    {
        $statement = $message;
        $dateReply = MochiCareerDates::periods($message);
        if (count($dateReply) === 1 && preg_match('/^(?:(?:betul|correct|yes|ya|sebenarnya|actually)[,.\h]+)?(?:(?:from|dari|since|sejak)\h+)?'
            . preg_quote($dateReply[0]['startQuote'], '/') . '\h*(?:to|until|through|sampai|hingga|ke|[-–—])\h*'
            . preg_quote($dateReply[0]['endQuote'], '/') . '[.!\s]*$/iu', $message)) {
            $statement = end($userTurns) ?: $message;
        } else {
            $dateReply = [];
        }
        if (preg_match('/^(?:help me with (?:my |an? )?(?:experience|expereince)(?: entry)?|(?:tolong|bantu|nak) (?:isi|tulis|buatkan) (?:pengalaman|experience))[.!\s]*$/iu', $message)) {
            $statement = end($userTurns) ?: $message;
        }
        $periods = $dateReply ?: MochiCareerDates::periods($statement);
        if (count($periods) !== 1 || !preg_match(
            '/^(?:i(?:\h+have\h+been)?|aku|saya)\h+(?:(?:pernah|dulu)\h+)?(?:worked|working|work|kerja|bekerja)\h+(?:at|dekat|kat|di)\h+(?<company>[^,;\n]{2,180}?),?\h+(?<connector>as|sebagai|for(?:\h+the)?)\h+(?:an?\h+)?(?<role>[^,;\n]{2,140}?)(?=[,;.(\n]|\h+(?:(?:from|dari|sejak)\b|\d{1,4}[-\/])|$)/iu',
            $statement, $work
        )) return null;
        $role = trim($work['role']);
        $title = preg_replace('/^(?:part[\h-]*time|full[\h-]*time)\h+/iu', '', $role) ?? $role;
        if (str_starts_with(mb_strtolower($work['connector']), 'for')) {
            $title = preg_replace('/\h+(?:role|position)$/iu', '', $title) ?? $title;
        }
        if (preg_match('/[<>\[\]]|(?:don.t know|tak tahu|bukan|never worked)/iu', $work[0]) || $title === '') return null;
        $period = $periods[0];
        $start = $period['startDate'];
        $end = $period['endDate'];
        if ($end !== 'Present' && $start > $end) return null;
        $fields = [
            'jobTitle'=>MochiDraftTerms::label('jobTitle', $title),
            'company'=>MochiDraftTerms::label('company', trim($work['company'])), 'startDate'=>$start, 'endDate'=>$end,
        ];
        $quotes = ['jobTitle'=>$role,'company'=>trim($work['company']),'startDate'=>$period['startQuote'],'endDate'=>$period['endQuote']];
        $type = self::employmentType($role);
        if ($type !== null) {
            $fields['employmentType'] = $type;
            $quotes['employmentType'] = $role;
        }
        return ['section'=>'experience','fields'=>$fields,'evidence'=>$quotes];
    }
}
