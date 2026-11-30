<?php
declare(strict_types=1);

namespace ReGen;

/** Matches month ranges to the candidate's opted-in education records. */
final class MochiEducationIntake
{
    public static function respond(array $input, array $userTurns, ?string $recentTask, string $language): ?array
    {
        $task = $input['requestedSection'] ?? $recentTask ?? $input['section'];
        $education = $input['savedResume']['education'] ?? [];
        if ($task !== 'education' || !$education) return null;

        $message = $input['message'];
        $hasDates = MochiCareerDates::periods($message) !== [];
        $proceed = !preg_match('/\b(?:jangan|don.t|not)\b/iu',$message) && (
            preg_match('/^(?:ya|ye|yes|yap+s?|betul|correct|setuju)(?:\h+weyh)?[.!\h]*$/iuD',$message)
            || preg_match('/\b(?:teruskan|masukkan (?:je|sahaja|kedua-dua)|go ahead|proceed|add (?:them|both))\b/iu',$message)
        );
        if (!$hasDates && !$proceed) return null;

        $updates = [];
        $matchedCurrent = 0;
        foreach ([$message,...array_reverse($userTurns)] as $index=>$turn) {
            $otherTask = MochiWorkspaceIntent::requested($turn);
            if ($otherTask !== null && $otherTask !== 'education') break;
            // A later correction without a complete range needs a fresh match.
            if (MochiCareerDates::periods($turn) === [] && preg_match('/\b(?:wrong|salah|bukan|actually|sebenarnya|jangan masukkan)\b/iu',$turn)) break;
            $clauses = preg_split('/[,;\n]+|\h+(?=(?:untuk|for|bagi)\h+)/iu',$turn,-1,PREG_SPLIT_NO_EMPTY);
            foreach ($clauses ?: [] as $clause) {
                $periods = MochiCareerDates::periods($clause);
                if (count($periods) !== 1) continue;
                $matches = array_filter($education,static fn(array $entry): bool => self::names($entry,$clause));
                if (!$matches && preg_match('/\bdiploma\b/iu',$clause)) {
                    $matches = array_filter($education,static fn(array $entry): bool =>
                        !empty($entry['institution']) && str_starts_with(self::words((string)($entry['degree'] ?? '')),'diploma ')
                    );
                }
                if (count($matches) > 1) {
                    return ['kind'=>'question','mood'=>'curious','reply'=>$language === 'en'
                        ? 'More than one saved qualification matches that period. Which institution and qualification should I use?'
                        : 'Lebih daripada satu kelayakan tersimpan sepadan. Institusi dan kelayakan mana yang patut guna tempoh itu?'];
                }
                if (count($matches) !== 1) continue;
                if ($index === 0) $matchedCurrent++;
                $entry = reset($matches);
                $key = self::identity($entry);
                if (isset($updates[$key])) continue;
                $period = $periods[0];
                $malay = $language !== 'en';
                if ($period['endDate'] !== 'Present' && $period['startDate'] > $period['endDate']) {
                    return ['kind'=>'question','mood'=>'curious','reply'=>$malay
                        ? 'Tarikh tamat ' . $entry['degree'] . ' lebih awal daripada tarikh mula. Tarikh mana yang perlu dibetulkan?'
                        : 'The end date for ' . $entry['degree'] . ' is before the start date. Which date should I correct?'];
                }
                $updates[$key] = [
                    'fields'=>array_intersect_key($entry,['degree'=>true,'institution'=>true])
                        + array_intersect_key($period,['startDate'=>true,'endDate'=>true]),
                    'evidence'=>['startDate'=>$period['startQuote'],'endDate'=>$period['endQuote']],
                ];
            }
        }
        if (!$updates) return null;
        // Do not offer a partial edit for a message that supplied additional unmatched ranges.
        if ($hasDates && count(MochiCareerDates::periods($message)) !== $matchedCurrent) return null;
        return ['kind'=>'proposal','mood'=>'bright','reply'=>$language === 'en'
            ? 'I matched the study dates to your saved education. Review them before saving.'
            : 'Dah padankan tempoh pengajian dengan kelayakan anda. Semak tarikh sebelum simpan.',
            'agentDraft'=>['section'=>'education','fields'=>[],'evidence'=>[],'entries'=>array_values($updates),'updateEducationDates'=>true]];
    }

    public static function identity(array $entry): string
    {
        $degree = self::words((string)($entry['degree'] ?? ''));
        if ($degree === 'spm') $degree = 'sijil pelajaran malaysia';
        $institution = (string)($entry['institution'] ?? '');
        return $degree . '|' . self::words(InstitutionDirectory::canonicalName($institution) ?? $institution);
    }

    private static function names(array $entry, string $clause): bool
    {
        $degree = self::words((string)($entry['degree'] ?? ''));
        $institution = self::words((string)($entry['institution'] ?? ''));
        if ($degree === '' || $institution === '') return false;
        $clause = ' ' . self::words($clause) . ' ';
        if (str_contains($clause,' ' . $degree . ' ') || str_contains($clause,' ' . $institution . ' ')) return true;
        if (preg_match('/\b(?:spm|sijil pelajaran malaysia)\b/u',$degree)) {
            return str_contains($clause,' spm ') || str_contains($clause,' sijil pelajaran malaysia ');
        }
        return false;
    }

    private static function words(string $value): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',mb_strtolower($value)) ?? '');
    }
}
