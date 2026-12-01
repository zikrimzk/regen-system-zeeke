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
        // Resume-standard names for strengths candidates describe in Malay, English or a mix of both.
        'interpersonal' => [
            'Problem-Solving'=>['problem solving','problem-solving','problem solve','problem solver','penyelesaian masalah','selesaikan masalah','menyelesaikan masalah'],
            'Communication'=>['communication','communication skills','komunikasi','berkomunikasi'],
            'Teamwork'=>['teamwork','team work','team player','kerja berpasukan','bekerja dalam pasukan','kerjasama berpasukan'],
            'Leadership'=>['leadership','kepimpinan'],
            'Time Management'=>['time management','pengurusan masa','urus masa'],
            'Customer Service'=>['customer service','khidmat pelanggan','layan customer','layan pelanggan'],
            'Critical Thinking'=>['critical thinking','pemikiran kritis'],
            'Attention to Detail'=>['attention to detail','detail oriented','detail-oriented','teliti'],
            'Adaptability'=>['adaptability','adaptable','mudah menyesuaikan diri'],
            'Interpersonal Skills'=>['interpersonal','interpersonal skills','interpersonal skill'],
            'Public Speaking'=>['public speaking','pengucapan awam'],
            'Creativity'=>['creativity','kreativiti'],
        ],
        'language' => [
            'Bahasa Melayu'=>['bahasa melayu','malay','bm'], 'English'=>['english','bahasa inggeris','bahasa english'],
            'Mandarin'=>['mandarin','bahasa cina'], 'Tamil'=>['tamil','bahasa tamil'], 'Arabic'=>['arabic','bahasa arab'],
            'Japanese'=>['japanese','bahasa jepun'], 'Korean'=>['korean','bahasa korea'],
        ],
    ];
    /** Words that carry no skill once recognised skills are removed from a skills sentence. */
    private const SKILL_FILLER = 'i|have|has|got|know|knew|can|use|used|using|also|some|few|a|an|the|my|in|with|of|and|or|skills?|skiils?|kemahiran|'
        . 'saya|aku|ada|ade|pernah|kerja|buat|guna|pakai|tahu|tau|pandai|mahir|reti|boleh|juga|dan|dengan|sikit|sedikit|dalam|yang|experience|'
        . 'pengalaman|good|strong|basic|asas|one|two|three|four|five|satu|dua|tiga|empat|lima|familiar|proficient|fluent|fasih|cakap|speak|speaking|'
        . 'like|such|as|including|termasuk|macam|seperti|then|lepas|tu|plus|bit|little|very|quite|agak|sangat|well|on|at|for';
    /** Common candidate duty wording mapped to a resume-standard bullet. Specific patterns come first. */
    private const DUTIES = [
        '/\b(?:stock\h*take|stock\h*count(?:ing)?|kira\h+sto(?:k|ck)|semak\h+sto(?:k|ck))\b/u'=>'Conducted stock counts',
        '/\b(?:terima\h+(?:barang|sto(?:k|ck))|receiv\w*\h+(?:stock|goods|deliver\w*)|unload\w*|punggah)\b/u'=>'Received and checked incoming stock deliveries',
        '/\b(?:restock\w*|isi\h+semula|refill\w*|top\h*up\h+(?:stock|barang))\b/u'=>'Restocked shelves to keep products available',
        '/\b(?:susun|arrang\w*|organi[sz]\w*|shelv\w*|rak|display)\b/u'=>'Arranged and organised stock on shelves',
        '/\b(?:inventor\w*|sto(?:k|ck)s?)\b/u'=>'Monitored and tracked inventory levels',
        '/\b(?:kira\h+duit|cash(?:\h+handling)?|duit|tunai|wang)\b/u'=>'Handled cash payments',
        '/\b(?:sales?|jual\w*|juruwang|cashier\w*|kaunter|counter|checkout|payments?|bayaran|pos)\b/u'=>'Handled customer sales transactions and payments',
        '/\b(?:ambil\h+order|take\h+orders?|order\w*|pesanan)\b/u'=>'Took and processed customer orders',
        '/\b(?:layan|serv(?:e|ed|ing)|customer\h+service|khidmat\h+pelanggan|pelanggan|customers?|enquir\w*|pertanyaan)\b/u'=>'Served customers and assisted with their enquiries',
        '/\b(?:barista|kopi|coffee|minuman|drinks?)\b/u'=>'Prepared drinks for customers',
        '/\b(?:masak|cook\w*|sediakan\h+makanan|prepar\w*\h+food|food\h+prep\w*)\b/u'=>'Prepared food items',
        '/\b(?:cuci|bersih\w*|clean\w*)\b/u'=>'Maintained a clean and organised work area',
        '/\b(?:buka\h+(?:dan|&|and)\h+tutup|open\w*\h+(?:and|&)\h+clos\w*)\b/u'=>'Opened and closed the store',
        '/\b(?:data\h+entry|key\h*in|masukkan\h+data|rekod|records?)\b/u'=>'Entered and updated records',
        '/\b(?:packing|pack|bungkus\w*)\b/u'=>'Packed customer orders',
        '/\b(?:hantar|deliver(?:y|ed|ing)?|penghantaran|rider)\b/u'=>'Delivered orders to customers',
        '/\b(?:promo\w*|marketing|pemasaran)\b/u'=>'Promoted products to customers',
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
        if (!preg_match('/^(?:(?:aku|saya)\s+(?:ada|ade|tahu|pandai|belajar|boleh guna|boleh pakai)\s+|i\s+(?:know|have|learned|learnt|can use)\s+|(?:my\s+)?(?:skills?|kemahiran)(?:\s+aku|\s+saya)?\s*:\s*)(?<list>[^?\n]+)$/iu', $statement, $match)) return self::sentenceSkills($statement);
        $list = trim(preg_replace('/\s+(?:skills?|skiils?|kemahiran)[,.!\s]*$/iu', '', $match['list']) ?? $match['list'], " ,.!\t");
        $parts = preg_split('/\s*[,;]\s*|\s+(?:and|dan|serta|&)\s+/iu', $list, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$parts || count($parts) > 12) return null;
        $groups = [];
        foreach ($parts as $part) {
            $part = preg_replace('/^(?:and|dan|serta)\s+/iu', '', trim($part)) ?? $part;
            [$name,$group] = self::skill($part);
            // "two skills, pernah kerja buat VB6" is a sentence, not a list; otherwise the model classifies unknown names.
            if ($group === null) return self::sentenceSkills($statement);
            $groups[$group][$name] = $part;
        }
        return [
            'section'=>'skills',
            'fields'=>array_map(static fn(array $items): string => implode("\n", array_keys($items)), $groups),
            'evidence'=>array_map(static fn(array $items): string => implode(' · ', $items), $groups),
        ];
    }

    /** A deterministic draft only when every skill-like word in the sentence was recognised. */
    private static function sentenceSkills(string $statement): ?array
    {
        $found = self::mentionedSkills($statement);
        return $found && $found['complete'] ? array_diff_key($found, ['complete'=>true]) : null;
    }

    /**
     * Recognises named skills anywhere in a skills sentence, e.g. "pernah kerja buat VB6 and ade problem solving skills".
     * Returns null unless the sentence is about skills. `complete` is false when other wording may name a skill
     * this lexicon does not know, so the model can still add it.
     */
    public static function mentionedSkills(string $message): ?array
    {
        if (!preg_match('/\b(?:skills?|skiils?|kemahiran|pandai|mahir|reti|tahu\h+guna|boleh\h+guna|familiar\h+with|proficient\h+in|fasih)\b/iu', $message)) return null;
        $aliases = [];
        foreach (self::SKILLS as $group => $options) {
            foreach ($options as $name => $list) {
                foreach ($list as $alias) $aliases[] = [$alias, $name, $group];
            }
        }
        usort($aliases, static fn(array $a, array $b): int => mb_strlen($b[0]) <=> mb_strlen($a[0]));
        $rest = ' ' . mb_strtolower($message) . ' ';
        $groups = [];
        $evidence = [];
        foreach ($aliases as [$alias, $name, $group]) {
            // Short language words are only skills when the sentence is about languages.
            if (in_array($alias, ['bm','malay','english'], true) && !preg_match('/\b(?:bahasa|languages?|speak|cakap|fasih|fluent)\b/iu', $message)) continue;
            $pattern = '/(?<![\p{L}\p{N}_+#])' . preg_quote($alias, '/') . '(?![\p{L}\p{N}_+#])/iu';
            if (!preg_match($pattern, $rest, $match)) continue;
            $rest = preg_replace($pattern, ' ', $rest) ?? $rest;
            $groups[$group][$name] = $name;
            $evidence[$group][$name] = $match[0];
        }
        if (!$groups) return null;
        $leftover = preg_replace('/\b(?:' . self::SKILL_FILLER . ')\b|[^\p{L}]+/iu', ' ', $rest) ?? $rest;
        return [
            'section'=>'skills',
            'fields'=>array_map(static fn(array $items): string => implode("\n", array_values($items)), $groups),
            'evidence'=>array_map(static fn(array $items): string => implode(' · ', $items), $evidence),
            'complete'=>trim($leftover) === '',
        ];
    }

    /** Maps candidate duty wording to resume bullets; null when any duty needs the writing model. */
    public static function dutyBullets(string $duties): ?array
    {
        $parts = preg_split('/\h*(?:[,;\/&]|\band\b|\bdan\b|\bserta\b|\balso\b|\bjuga\b)\h*/iu', mb_strtolower($duties), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $bullets = [];
        foreach ($parts as $part) {
            $part = trim($part, " .!\t");
            if ($part === '' || preg_match('/^(?:jaga|buat|handle|urus|manage|do|did|the|lain-lain|etc|others?)$/iu', $part)) continue;
            $match = null;
            foreach (self::DUTIES as $pattern => $bullet) {
                if (preg_match($pattern, $part)) { $match = $bullet; break; }
            }
            if ($match === null) return null;
            $bullets[$match] = $match;
        }
        return $bullets ? array_values($bullets) : null;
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
        $strict = '/^(?:i(?:\h+have\h+been)?|aku|saya)\h+(?:(?:pernah|dulu)\h+)?(?:worked|working|work|kerja|bekerja)\h+(?:at|dekat|kat|di)\h+[^,;\n]{2,180}?,?\h+(?:as|sebagai|for)\b/iu';
        if (count($periods) === 1 && !$dateReply && !preg_match($strict, $statement)) return self::looseExperience($statement, $periods[0]);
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
        return self::withDuties($statement, ['section'=>'experience','fields'=>$fields,'evidence'=>$quotes]);
    }

    /**
     * Experience told in any order, as candidates actually type it:
     * "Saya pernah kerja dekat 99 speedmart, start bulan 3 resign bulan 6, 2026, as cashier, aku kerja jaga sales..."
     */
    private static function looseExperience(string $statement, array $period): ?array
    {
        if (preg_match('/[<>\[\]]|(?:don.t know|tak tahu|never worked|tak pernah kerja)/iu', $statement)) return null;
        $stop = '(?=\h*(?:[,;.\n(]|\h(?:as|sebagai|jadi|start\w*|mula\w*|from|dari|sejak|since|bulan|in|pada|until|sampai|and|dan|aku|saya|i)\b|$))';
        if (!preg_match('/\b(?:kerja|bekerja|work(?:ed|ing)?|intern(?:ed)?|praktikal)\h+(?:(?:part[\h-]*time|full[\h-]*time|sambilan)\h+)?(?:at|dekat|kat|di|with)\h+(?<company>[\p{L}\p{N}][^,;.\n]{1,80}?)' . $stop . '/iu', $statement, $work)) return null;
        // Only explicit role markers; looser phrasing ("aku jadi ... je") is left to the model, which keeps location apart.
        if (!preg_match('/\b(?:as|sebagai|position|jawatan)\h+(?:an?\h+|seorang\h+)?(?<role>[\p{L}][^,;.\n]{1,60}?)' . $stop . '/iu', $statement, $job)) return null;
        $particles = '/(?:\h+(?:je|ja|jer|saja|sahaja|ni|tu|lah|kot|pun))+$/iu';
        $company = trim(preg_replace($particles, '', $work['company']) ?? $work['company']);
        $role = trim(preg_replace($particles, '', $job['role']) ?? $job['role']);
        // A company followed by a place ("99 speedmart batu berendam") needs the model to separate the two.
        if (MochiDraftTerms::label('company', $company) === $company && str_word_count($company) > 3) return null;
        $title = preg_replace('/^(?:part[\h-]*time|full[\h-]*time)\h+/iu', '', $role) ?? $role;
        if ($title === '' || $company === '' || mb_strtolower($company) === mb_strtolower($title)) return null;
        $start = $period['startDate'];
        $end = $period['endDate'];
        if ($end !== 'Present' && $start > $end) return null;
        $fields = ['jobTitle'=>MochiDraftTerms::label('jobTitle', $title), 'company'=>MochiDraftTerms::label('company', $company),
            'startDate'=>$start, 'endDate'=>$end];
        $quotes = ['jobTitle'=>$role, 'company'=>$company, 'startDate'=>$period['startQuote'], 'endDate'=>$period['endQuote']];
        $type = self::employmentType($statement);
        if ($type !== null) {
            $fields['employmentType'] = $type;
            $quotes['employmentType'] = $statement;
        }
        return self::withDuties($statement, ['section'=>'experience','fields'=>$fields,'evidence'=>$quotes]);
    }

    private static function withDuties(string $statement, array $draft): array
    {
        $duties = self::duties($statement);
        $bullets = $duties === null ? null : self::dutyBullets($duties);
        if ($bullets !== null) {
            $draft['fields']['bullets'] = implode("\n", $bullets);
            $draft['evidence']['bullets'] = $duties;
        }
        return $draft;
    }

    /** The candidate's own description of what they did, e.g. "aku kerja jaga sales, inventory and susun stock". */
    public static function duties(string $statement): ?string
    {
        if (!preg_match('/(?:\b(?:aku|saya|i)\h+(?:(?:kerja|bekerja|work(?:ed)?)\h+)?(?<verb>jaga|handled?|buat|urus|did|was\h+(?:responsible\h+for|in\h+charge\h+of)|responsible\h+for)|\b(?:tugas(?:\h+(?:aku|saya))?|duties|responsibilities|job\h+scope|skop\h+kerja)\h*(?:is|are|:|termasuk|include[sd]?|ialah|adalah)?)\h*(?<duties>[^.\n]{3,300})/iu', $statement, $match)) return null;
        $duties = trim($match['duties'], " ,.!\t");
        // "jaga sales" keeps its verb so the mapping sees the original action.
        if (in_array(mb_strtolower($match['verb'] ?? ''), ['jaga','urus','buat','handle','handled'], true)) $duties = $match['verb'] . ' ' . $duties;
        return mb_strlen($duties) >= 3 ? $duties : null;
    }
}
