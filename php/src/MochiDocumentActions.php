<?php
declare(strict_types=1);

namespace ReGen;

use PDO;

final class MochiDocumentActions
{
    private const TTL = 900;
    private const INTENT = 'kerjayaku.mochi.document.v1';

    public function __construct(private readonly PDO $db, private readonly ResumeRepository $resumes) {}

    public static function sessionKey(): string
    {
        return hex2bin($_SESSION['mochiProposalKey'] ??= bin2hex(random_bytes(32)));
    }

    public static function chatScope(int $userId): string
    {
        return hash_hmac('sha256', 'mochi-chat:' . $userId, self::sessionKey());
    }

    public function targets(int $userId, array $input): array
    {
        $resumeId = $input['agentResumeId'] ?? null;
        $resume = $resumeId !== null ? $this->resumes->getById($resumeId, $userId) : $this->resumes->getPrimaryByUser($userId);
        $letter = null;
        if ($resume && $this->letterAccess($userId)) {
            $letters = new CoverLetterRepository($this->db);
            $id = $input['agentLetterId'];
            if ($id === null && $input['screen'] !== 'cover-letters') {
                $recent = $letters->recentForResume($userId, (int)$resume['id']);
                if (count($recent) === 1) $id = (int)$recent[0]['id'];
            }
            if ($id > 0) $letter = $letters->get($id, $userId);
            if ((int)($letter['resume_id'] ?? 0) !== (int)$resume['id']) $letter = null;
        }
        return ['resume'=>$resume, 'letter'=>$letter, 'generation'=>DocumentWriteGuard::generation($this->db, $userId)];
    }

    public function navigation(string $section, array $targets, int $userId): ?array
    {
        if (!in_array($section, MochiWorkspaceIntent::SECTIONS, true)) return null;
        if ($section === 'letter') {
            if (!$this->letterAccess($userId)) return null;
            $id = (int)($targets['letter']['id'] ?? 0);
            return ['section'=>$section,'href'=>'/cover-letters' . ($id ? '?id=' . $id : '')];
        }
        $id = (int)($targets['resume']['id'] ?? 0);
        if (!$id || !$this->resumeAccess()) return null;
        return ['section'=>$section,'href'=>'/builder?id=' . $id . ($section === 'review' ? '&review=1' : '&section=' . $section)];
    }

    public function destinations(array $targets, int $userId): array
    {
        $destinations = $targets['resume'] && $this->resumeAccess()
            ? array_values(array_diff(MochiWorkspaceIntent::SECTIONS,['letter'])) : [];
        if ($this->letterAccess($userId)) $destinations[] = 'letter';
        return $destinations;
    }

    public function review(array $draft, array $targets, string $key, int $userId, ?array $taskScope = null): array
    {
        $section = $draft['section'];
        $letter = $section === 'letter';
        $newLetter = $letter && ($draft['newLetter'] ?? false) && $this->letterAccess($userId) && $targets['resume'];
        $document = $newLetter ? null : $targets[$letter ? 'letter' : 'resume'];
        $current = self::current($document, $section);
        $url = $letter ? '/cover-letters' : ($document ? '/builder?id=' . (int)$document['id'] . '&section=' . $section : '/templates');
        if ($letter && $document) $url .= '?id=' . (int)$document['id'];

        $revision = $draft['revision'] ?? null;
        $recordRevision = $draft['recordRevision'] ?? null;
        $educationEntries = $draft['entries'] ?? null;
        $updateEducationDates = ($draft['updateEducationDates'] ?? false) === true;
        $confirmation = $revision || ($recordRevision && !isset($draft['fields']['company'])) ? ''
            : match ($section) { 'experience'=>'company', 'references'=>'reference', default=>'' };
        $previous = $revision ? MochiSavedContext::current($current, $revision['path']) : $current;
        $alreadyPresent = [];
        if ($section === 'skills' && !$revision && !$recordRevision && is_array($current)) {
            [$newSkills, $alreadyPresent] = self::newSkills($current, $draft['fields']);
            // Keep the full list on the card when nothing is new, so the duplicate notice has context.
            if ($newSkills) $draft['fields'] = $newSkills;
        }
        unset($draft['revision'],$draft['recordRevision'],$draft['updateEducationDates'],$draft['newLetter']);
        $review = $draft + [
            'documentId'=>(int)($document['id'] ?? 0),
            'documentTitle'=>$letter ? implode(' · ', array_filter([$document['role'] ?? '', $document['company'] ?? ''])) : ($document['title'] ?? ''),
            'previous'=>$revision || in_array($section, ['summary','letter'], true) ? $previous : '',
            'entryLabel'=>$revision['label'] ?? $recordRevision['label'] ?? '',
            'passageId'=>$revision['id'] ?? $recordRevision['id'] ?? null,
            'url'=>$url, 'confirmation'=>$confirmation,
            'mode'=>$updateEducationDates ? 'updateEducationDates' : (($revision || $recordRevision) ? 'replace'
                : (in_array($section, ['summary','letter'], true) ? ($current === '' ? 'fill' : 'replace') : 'add')),
        ];
        if ($alreadyPresent) $review['alreadyPresent'] = $alreadyPresent;
        if ($newLetter) return array_replace($review,['mode'=>'newLetter','url'=>'/cover-letters?new=1','expiresAt'=>time()+self::TTL]);
        if (!$document) return $review + ['reason'=>$letter ? 'choose_letter' : 'no_resume'];
        if (!$letter && !$this->resumeAccess()) return $review + ['reason'=>'access'];
        $entryFields = $educationEntries === null ? null : array_column($educationEntries,'fields');
        $next = $recordRevision ? self::mergeRecord($section,$current,$recordRevision['index'],$draft['fields']) : ($entryFields === null
            ? self::applyFields($section,$current,$draft['fields'],$revision['path'] ?? null)
            : self::mergeEducation($current,$entryFields,$updateEducationDates));
        if ($recordRevision && is_array($current[$recordRevision['index']] ?? null)) {
            $review['previousFields'] = array_intersect_key($current[$recordRevision['index']], $draft['fields']);
        }
        if ($next === null) return $review + ['reason'=>$updateEducationDates ? 'ambiguous_education' : 'section_limit'];
        $letterFields = $letter ? array_diff_key($draft['fields'], ['body'=>true]) : [];
        if ($letterFields) $review['previousFields'] = array_intersect_key($document, $letterFields);
        if (self::hash($current) === self::hash($next)
            && (!$letterFields || $review['previousFields'] === $letterFields)) return $review + ['reason'=>'duplicate'];

        $expires = time() + self::TTL;
        $payload = [
            'user'=>$userId, 'exp'=>$expires, 'generation'=>$targets['generation'], 'id'=>(int)$document['id'],
            'section'=>$section, 'fields'=>$draft['fields'], 'before'=>self::revision($document,$section), 'confirmation'=>$confirmation,
        ];
        if (!empty($draft['suggestions']) && $section === 'experience' && !$recordRevision && !$revision) $payload['suggestions'] = $draft['suggestions'];
        if ($taskScope !== null) $payload['taskScope'] = $taskScope;
        if ($revision) {
            $payload['path'] = $revision['path'];
            $payload['after'] = self::hash($next);
        }
        if ($recordRevision) {
            $payload['recordIndex'] = $recordRevision['index'];
            $payload['after'] = self::hash($next);
        }
        if ($entryFields !== null) {
            $payload['educationEntries'] = $entryFields;
            $payload['updateEducationDates'] = $updateEducationDates;
            $payload['after'] = self::hash($next);
        }
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($payload, JSON_THROW_ON_ERROR), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::INTENT);
        if ($cipher === false) return $review + ['reason'=>'unavailable'];
        return $review + ['token'=>base64_encode($iv . $tag . $cipher), 'expiresAt'=>$expires];
    }

    public function apply(int $userId, array $body, string $key): array
    {
        $encoded = $body['proposal'] ?? null;
        $raw = is_string($encoded) && strlen($encoded) <= 24000 ? base64_decode($encoded, true) : false;
        if ($raw === false || strlen($raw) <= 28) return ['reason'=>'invalid'];
        $decoded = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), self::INTENT);
        $proposal = $decoded === false ? null : json_decode($decoded, true);
        if (!is_array($proposal) || $proposal['user'] !== $userId) return ['reason'=>'invalid'];
        if ($proposal['exp'] <= time()) return ['reason'=>'expired'];
        if ($proposal['confirmation'] !== '' && ($body['confirmed'] ?? false) !== true) return ['reason'=>'confirm'];
        $selected = $body['includeSuggestions'] ?? [];
        if (!is_array($selected) || !array_is_list($selected) || count($selected) > 3) return ['reason'=>'invalid'];
        $bullets = [];
        foreach ($selected as $index) {
            if (!is_int($index) || !isset($proposal['suggestions'][$index])) return ['reason'=>'invalid'];
            $bullets[$index] = $proposal['suggestions'][$index];
        }
        if ($bullets) $proposal['fields']['bullets'] = implode("\n", $bullets);
        $conversation = null;
        if (isset($proposal['taskScope'])) {
            $scope = $proposal['taskScope'];
            $conversation = (new MochiConversation($this->db))->find($userId);
            $task = $conversation['state']['task'] ?? [];
            if (($conversation['id'] ?? null) !== $scope['conversation'] || ($task['id'] ?? null) !== $scope['task']
                || ($task['version'] ?? null) !== $scope['version']
                || !in_array($task['status'] ?? null, ['awaiting_review','completed'], true)) {
                return ['reason'=>'stale'];
            }
        }

        $result = DocumentWriteGuard::run($this->db, $userId, function () use ($proposal, $userId): array {
            if ($proposal['generation'] !== DocumentWriteGuard::generation($this->db, $userId)) return ['reason'=>'stale'];
            $section = $proposal['section'];
            $id = $proposal['id'];
            $letter = $section === 'letter';
            $repo = new CoverLetterRepository($this->db);
            $resume = $letter ? $this->resumes->getPrimaryByUser($userId) : null;
            if ($letter ? !$this->letterAccess($userId) : !$this->resumeAccess()) return ['reason'=>'access'];
            $document = $letter ? $repo->get($id, $userId) : $this->resumes->getById($id, $userId);
            if (!$document || ($letter && (int)$document['resume_id'] !== (int)($resume['id'] ?? 0))) return ['reason'=>'stale'];
            $current = self::current($document, $section);
            $currentHash = self::hash($current);
            $letterFields = $letter ? array_diff_key($proposal['fields'], ['body'=>true]) : [];
            $equalMetadata = !$letterFields || self::hash(array_intersect_key($document,$letterFields)) === self::hash($letterFields);
            if (isset($proposal['after']) && hash_equals($proposal['after'], $currentHash)) {
                return ['section'=>$section,'documentId'=>$id,'data'=>$current];
            }
            $next = isset($proposal['recordIndex']) ? self::mergeRecord($section,$current,$proposal['recordIndex'],$proposal['fields'])
                : (isset($proposal['educationEntries'])
                ? self::mergeEducation($current,$proposal['educationEntries'],$proposal['updateEducationDates'])
                : self::applyFields($section,$current,$proposal['fields'],$proposal['path'] ?? null));
            if ($next === null) return ['reason'=>'stale'];
            if (!isset($proposal['after']) && self::hash($next) === $currentHash && $equalMetadata) {
                return ['section'=>$section,'documentId'=>$id,'data'=>$current,'letterFields'=>$letterFields];
            }
            if (!hash_equals($proposal['before'], self::revision($document, $section))) return ['reason'=>'stale'];
            if ($letterFields) {
                $values = array_replace($document, $letterFields, ['body'=>$next]);
                if ($values['company'] === '' || $values['role'] === '') return ['reason'=>'invalid'];
                $saved = $repo->save($id,$userId,(int)$document['resume_id'],$values) === $id;
            } else {
                $saved = $letter ? $repo->saveBody($id, $userId, $next)
                    : $this->resumes->saveSection($id, $userId, $section, $next);
            }
            if (!$saved) return ['reason'=>'stale'];
            return ['section'=>$section,'documentId'=>$id,'data'=>$next,'letterFields'=>$letterFields];
        }, publish: false);
        if ($conversation !== null && !isset($result['reason'])) {
            $store = new MochiConversation($this->db);
            $store->applied($userId, $conversation, $result);
            $result['conversation'] = MochiConversation::view($store->find($userId));
        }
        return $result;
    }

    private function letterAccess(int $userId): bool
    {
        $features = (new FeaturePolicy($this->db))->all();
        if (!$features['cover_letters']['available']) return false;
        $price = (new FeaturePricing($this->db))->all($userId)['cover_letters'];
        return $price['mode'] === 'free' || $price['unlocked'] || $price['packageUnlocked'];
    }

    private function resumeAccess(): bool
    {
        return (new FeaturePolicy($this->db))->all()['resume_editor']['available'];
    }

    /**
     * Splits proposed skills into new ones and ones the resume already lists under any group.
     * Names compare by their standard form, so "problem solving" matches a saved "Problem-Solving".
     * @return array{array<string,string>, list<string>}
     */
    private static function newSkills(array $current, array $fields): array
    {
        $standard = static fn(string $skill): string => mb_strtolower(MochiResumeIntake::skill($skill)[0]);
        $saved = [];
        foreach ($current as $value) {
            if (!is_string($value)) continue;
            foreach (MochiDraftTerms::list(str_replace(',', "\n", $value)) as $skill) $saved[$standard($skill)] = true;
        }
        $fresh = [];
        $present = [];
        foreach ($fields as $group => $value) {
            $keep = [];
            foreach (MochiDraftTerms::list((string) $value) as $skill) {
                if (isset($saved[$standard($skill)])) $present[$skill] = $skill;
                else $keep[] = $skill;
            }
            if ($keep) $fresh[$group] = implode("\n", $keep);
        }
        return [$fresh, array_values($present)];
    }

    /** Tells the candidate which proposed skills are already on the resume, in the reply language. */
    public static function skillsReply(array $proposal, string $language): ?string
    {
        $present = $proposal['alreadyPresent'] ?? [];
        if (!$present) return null;
        $list = static function (array $items, string $and): string {
            return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)) . ' ' . $and . ' ' . end($items) : (string) reset($items);
        };
        $added = ($proposal['reason'] ?? '') === 'duplicate' ? [] : array_values(array_unique(array_merge(
            ...array_map(static fn($value): array => MochiDraftTerms::list((string) $value), array_values($proposal['fields']))
        )));
        if ($language === 'en') {
            $known = $list($present, 'and') . (count($present) > 1 ? ' are' : ' is') . ' already in your Skills';
            return $added ? 'I can see ' . $known . ', so I only prepared ' . $list($added, 'and') . ' for you to review.'
                : $known . '. There is nothing new to add.';
        }
        $known = $list($present, 'dan') . ' sudah ada dalam Kemahiran anda';
        return $added ? 'Saya nampak ' . $known . ', jadi saya hanya sediakan ' . $list($added, 'dan') . ' untuk anda semak.'
            : ucfirst($known) . '. Tiada yang baharu untuk ditambah.';
    }

    private static function current(?array $document, string $section): mixed
    {
        return match ($section) {
            'letter' => (string)($document['body'] ?? ''),
            'summary' => (string)($document['resume_data']['summary'] ?? ''),
            default => $document['resume_data'][$section] ?? [],
        };
    }

    private static function revision(array $document, string $section): string
    {
        $current = self::current($document, $section);
        if ($section === 'letter') $current = [$current, $document['company'], $document['role'], $document['job_description'], $document['company_details']];
        return self::hash($current);
    }

    private static function hash(mixed $data): string
    {
        $sort = static function (mixed $value) use (&$sort): mixed {
            if (!is_array($value)) return $value;
            if (!array_is_list($value)) ksort($value);
            return array_map($sort, $value);
        };
        return hash('sha256', json_encode($sort($data), JSON_THROW_ON_ERROR));
    }

    private static function applyFields(string $section, mixed $current, array $fields, ?array $path): mixed
    {
        if ($path === null) return self::merge($section, $current, $fields);
        $value = (string)reset($fields);
        if ($section === 'skills') $value = implode(', ', MochiDraftTerms::list($value));
        if ($section === 'letter') $value = CoverLetterRepository::cleanBody($value);
        return MochiSavedContext::replace($current, $path, $value);
    }

    private static function mergeEducation(mixed $current, array $entries, bool $updateDates): ?array
    {
        $next = is_array($current) ? $current : [];
        foreach ($entries as $fields) {
            if (!$updateDates) {
                $next = self::merge('education',$next,$fields);
                if ($next === null) return null;
                continue;
            }
            $identity = MochiEducationIntake::identity($fields);
            $matches = array_filter($next,static fn($entry): bool =>
                is_array($entry) && MochiEducationIntake::identity($entry) === $identity
            );
            if (count($matches) !== 1) return null;
            $index = array_key_first($matches);
            $next[$index] = array_replace($next[$index],array_intersect_key($fields,['startDate'=>true,'endDate'=>true]));
        }
        return $next;
    }

    private static function mergeRecord(string $section, mixed $current, int $index, array $fields): ?array
    {
        if (!is_array($current) || !is_array($current[$index] ?? null)
            || !in_array($section, ['experience','education','projects','extracurricular'], true)) return null;
        $entry = array_replace($current[$index], $fields);
        if (!empty($entry['startDate']) && !empty($entry['endDate'])
            && $entry['endDate'] !== 'Present' && $entry['startDate'] > $entry['endDate']) return null;
        $sanitized = Sanitizer::sanitizeSection($section, [$entry])[0] ?? null;
        if (!$sanitized || array_diff_key($fields, $sanitized)) return null;
        $current[$index] = array_replace($current[$index],array_intersect_key($sanitized,$fields));
        return $current;
    }

    private static function merge(string $section, mixed $current, array $fields): mixed
    {
        if ($section === 'summary') return $fields['summary'];
        if ($section === 'letter') return $fields['body'] ?? $current;
        $current = is_array($current) ? $current : [];
        if ($section === 'skills') {
            foreach ($fields as $group => $value) {
                $all = [(string)($current[$group] ?? ''), $value];
                $items = preg_split('/[,;\r\n]+/u', implode("\n", $all), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $unique = self::unique($items);
                $current[$group] = implode(', ', $unique);
                if (mb_strlen($current[$group]) > 5000) return null;
            }
            return $current;
        }
        if (isset($fields['bullets'])) $fields['bullets'] = explode("\n", $fields['bullets']);
        if (isset($fields['items'])) $fields['items'] = explode("\n", $fields['items']);
        if (in_array($section, ['achievements','certifications'], true)) {
            $items = self::unique([...$current, ...$fields['items']]);
            return count($items) <= 50 ? $items : null;
        }
        if (in_array($section, ['education','experience'], true)) {
            $country = $fields[$section === 'education' ? 'institutionCountry' : 'locationCountry'] ?? '';
            $location = $fields['location'] ?? '';
            if ($country !== '' && strcasecmp($location, 'Remote') !== 0 && !in_array(mb_strtolower($country), array_map('trim', explode(',', mb_strtolower($location))), true)) {
                $fields['location'] = implode(', ', array_filter([$location, $country]));
            }
        }
        if ($section === 'education' && isset($fields['cgpa'])) {
            $fields['academicResultType'] = preg_match('/^\d+(?:\.\d+)?(?:\s*\/\s*\d+(?:\.\d+)?)?$/D', $fields['cgpa']) ? 'cgpa' : 'grade';
        }
        $entry = Sanitizer::sanitizeSection($section, [$fields])[0] ?? null;
        if (!$entry) return null;
        $identity = match ($section) {
            'experience' => ['company','jobTitle','startDate'],
            'education' => ['institution','degree','startDate'],
            'projects' => ['title'],
            'extracurricular' => ['organization','role'],
            'references' => ['name'],
            'additional' => ['kind','title','items'],
        };
        foreach ($current as $existing) {
            if (!is_array($existing)) continue;
            $keys = array_fill_keys($identity, true);
            $legacy = Sanitizer::sanitizeSection($section, [$existing])[0] ?? [];
            if (self::identity($legacy, $keys) === self::identity($entry, $keys)) return $current;
        }
        return count($current) < ($section === 'additional' ? 8 : 50) ? [...$current, $entry] : null;
    }

    private static function identity(array $entry, array $keys): string
    {
        return mb_strtolower(json_encode(array_intersect_key($entry, $keys), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function unique(array $items): array
    {
        $unique = [];
        foreach ($items as $value) {
            if (!is_string($value) || trim($value) === '') continue;
            $unique[mb_strtolower(trim($value))] ??= trim($value);
        }
        return array_values($unique);
    }
}
