<?php
declare(strict_types=1);

namespace ReGen;

/** Builds a bounded list of editable passages from the candidate's opted-in documents. */
final class MochiSavedContext
{
    public const WRITING_FIELDS = [
        'summary' => 'summary',
        'experience' => 'bullets',
        'projects' => 'bullets',
        'extracurricular' => 'bullets',
        'additional' => 'items',
        'achievements' => 'items',
        'certifications' => 'items',
        'letter' => 'body',
    ];
    public const SKILL_FIELDS = ['technical','software','interpersonal','language'];

    public static function records(array $targets): array
    {
        $resume = $targets['resume'] ?? null;
        if (!$resume) return [];
        $data = $resume['resume_data'];
        $private = array_filter(array_intersect_key($data['personal'] ?? [], array_fill_keys(
            ['fullName','email','phone','linkedin','portfolio','address'], true
        )), static fn($value): bool => is_string($value) && mb_strlen(trim($value)) >= 4);
        $records = [];
        foreach (['experience'=>['jobTitle','company'],'education'=>['degree','institution'],
            'projects'=>['title'],'extracurricular'=>['organization','role']] as $section=>$labels) {
            foreach (array_slice($data[$section] ?? [], 0, 12, true) as $index=>$entry) {
                if (!is_array($entry) || !is_int($index)) continue;
                $fields = array_filter(array_intersect_key($entry, array_flip(MochiCapabilities::FIELDS[$section])),
                    static fn($value): bool => is_string($value) && $value !== ''
                        && MochiCoach::redact(str_ireplace($private,'[private]',$value)) === $value);
                $label = implode(' · ', array_intersect_key($fields, array_flip($labels)));
                if ($label === '') continue;
                $id = $section . '.record.' . substr(hash('sha256',json_encode([
                    $resume['id'],$index,$entry,
                ],JSON_THROW_ON_ERROR)),0,24);
                $records[$id] = ['section'=>$section,'index'=>$index,'label'=>$label,'fields'=>$fields];
            }
        }
        return $records;
    }

    public static function passages(array $targets, array $input): array
    {
        $resume = $targets['resume']['resume_data'] ?? [];
        $letter = $targets['letter'] ?? null;
        $personal = is_array($resume['personal'] ?? null) ? $resume['personal'] : [];
        $private = array_filter(array_intersect_key($personal, array_fill_keys(
            ['fullName','email','phone','linkedin','portfolio','address'], true
        )), static fn($value): bool => is_string($value) && mb_strlen(trim($value)) >= 4);
        $clean = static fn(string $value): string => MochiCoach::redact(str_ireplace($private, '[private]', $value));
        $passages = [];
        $add = static function (string $section, string $field, array $path, string $label, mixed $value) use (&$passages, $clean, $targets): void {
            if (!is_string($value) || trim($value) === '' || $clean($value) !== $value) return;
            $limit = match ($section) { 'letter'=>4000, 'skills'=>300, default=>1200 };
            if (mb_strlen($value) > $limit) return;
            $document = $targets[$section === 'letter' ? 'letter' : 'resume'];
            $identity = json_encode([$document['id'],$path,$label,$value], JSON_THROW_ON_ERROR);
            $id = $section . '.' . substr(hash('sha256', $identity), 0, 24);
            $passages[$id] = ['section'=>$section,'field'=>$field,'path'=>$path,'label'=>$clean($label),'text'=>$value];
        };
        $add('summary','summary',[],'Summary',$resume['summary'] ?? '');
        foreach (['experience'=>['jobTitle','company'], 'projects'=>['title'], 'extracurricular'=>['role','organization'],
            'additional'=>['title']] as $section => $labels) {
            $field = self::WRITING_FIELDS[$section];
            $entries = is_array($resume[$section] ?? null) ? $resume[$section] : [];
            foreach ($entries as $index => $entry) {
                if (!is_array($entry) || !is_int($index) || !is_array($entry[$field] ?? null)) continue;
                $label = implode(' · ', array_filter(array_map(static fn($key) => $entry[$key] ?? '', $labels)));
                foreach ($entry[$field] as $line => $value) {
                    if (!is_int($line)) continue;
                    $add($section,$field,[$index,$field,$line],$label . ' · ' . ($line + 1),$value);
                }
            }
        }
        foreach (['achievements','certifications'] as $section) {
            $items = is_array($resume[$section] ?? null) ? $resume[$section] : [];
            foreach ($items as $index => $value) {
                if (!is_int($index)) continue;
                $add($section,'items',[$index],ucfirst($section) . ' · ' . ($index + 1),$value);
            }
        }
        foreach (self::SKILL_FIELDS as $field) {
            $add('skills',$field,[$field],ucfirst($field) . ' skills',$resume['skills'][$field] ?? '');
        }
        if ($letter !== null) {
            $label = implode(' · ', array_filter([$letter['role'],$letter['company']]));
            $add('letter','body',[],$label,$letter['body']);
        }

        $words = self::keywords($input['message']);
        $recent = self::keywords(implode(' ', array_column(array_slice($input['history'], -4), 'text')));
        $section = $input['section'] ?: ($input['screen'] === 'cover-letters' ? 'letter' : '');
        $prior = $input['agentPassage'] ?? '';
        $scores = [];
        foreach ($passages as $id => $passage) {
            $labelWords = self::keywords($passage['label'] . ' ' . $passage['section']);
            $bodyWords = self::keywords($passage['text']);
            $scores[$id] = count(array_intersect($words,$labelWords)) * 5 + count(array_intersect($words,$bodyWords)) * 3
                + min(3, count(array_intersect($recent,[...$labelWords,...$bodyWords])))
                + ($section === $passage['section'] ? 2 : 0) + ($prior === $id ? 4 : 0);
        }
        arsort($scores, SORT_NUMERIC);
        $selected = [];
        $bytes = 0;
        foreach (array_keys($scores) as $id) {
            $size = strlen($passages[$id]['label'] . $passages[$id]['text']);
            if ($bytes + $size > 6500) continue;
            $selected[$id] = $passages[$id];
            $bytes += $size;
            if (count($selected) === 20) break;
        }
        return $selected;
    }

    public static function current(mixed $section, array $path): mixed
    {
        foreach ($path as $key) {
            if (!is_array($section) || !array_key_exists($key, $section)) return null;
            $section = $section[$key];
        }
        return $section;
    }

    public static function replace(mixed $section, array $path, string $value): mixed
    {
        if (!is_string(self::current($section, $path))) return null;
        if (!$path) return $value;
        $target = &$section;
        foreach ($path as $key) $target = &$target[$key];
        $target = $value;
        return $section;
    }

    private static function keywords(string $text): array
    {
        preg_match_all('/[\p{L}][\p{L}\p{N}+#.-]{2,}/u', mb_strtolower($text), $matches);
        $translations = [
            'mengajar'=>'teaching', 'pengajaran'=>'teaching', 'pengalaman'=>'experience', 'pecahan'=>'fractions',
            'kemahiran'=>'skills', 'ringkasan'=>'summary', 'projek'=>'projects', 'aktiviti'=>'extracurricular',
            'pencapaian'=>'achievements', 'pensijilan'=>'certifications',
        ];
        $words = array_map(static function (string $word) use ($translations): string {
            $word = rtrim($word, '.');
            return $translations[$word] ?? $word;
        }, $matches[0]);
        return array_diff(array_unique($words), [
            'the','this','that','can','could','please','for','with','help','point','improve','rewrite','revise',
            'saya','awak','aku','boleh','tolong','untuk','ayat','butiran','kemaskan','betulkan',
        ]);
    }
}
