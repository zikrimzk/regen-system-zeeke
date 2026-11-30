<?php
declare(strict_types=1);

namespace ReGen;

/** Validated facts for one document task. Generated wording stays in the proposal. */
final class MochiTaskState
{
    private const SEAL_CONTEXT = 'kerjayaku.mochi.session-task.v1';

    public static function seal(array $task, string $key): ?string
    {
        $iv = random_bytes(12);
        $payload = json_encode(['task'=>$task,'exp'=>time()+82800], JSON_THROW_ON_ERROR);
        $cipher = openssl_encrypt($payload, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::SEAL_CONTEXT);
        return $cipher === false ? null : base64_encode($iv.$tag.$cipher);
    }

    public static function unseal(mixed $token, string $key): array
    {
        $raw = is_string($token) && strlen($token) <= 20000 ? base64_decode($token, true) : false;
        if ($raw === false || strlen($raw) <= 28) return [];
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16), self::SEAL_CONTEXT);
        $value = $plain === false ? null : json_decode($plain, true);
        return is_array($value) && ($value['exp'] ?? 0) > time() && is_array($value['task'] ?? null) ? $value['task'] : [];
    }

    public static function isTarget(array $task, ?string $section, ?int $resumeId, ?int $letterId): bool
    {
        if (!in_array($task['status'] ?? null, ['collecting','awaiting_review'], true)) return false;
        if ($section !== null && $section !== $task['section']) return false;
        if ($task['section'] === 'letter') return $letterId === null || $task['letterId'] === $letterId;
        return $resumeId === null || $task['resumeId'] === $resumeId;
    }

    public static function dates(array $current, string $message): array
    {
        $ranges = MochiCareerDates::periods($message);
        if (count($ranges) === 1) {
            $range = $ranges[0];
            return [
                'startDate'=>['value'=>$range['startDate'],'quote'=>$range['startQuote']],
                'endDate'=>['value'=>$range['endDate'],'quote'=>$range['endQuote']],
            ];
        }
        if ($ranges) return [];
        $field = MochiCareerDates::fieldRole($message);
        if ($field === null && count($current['pending'] ?? []) === 1
            && in_array($current['pending'][0], ['startDate','endDate'], true)) {
            $field = $current['pending'][0];
        }
        if ($field === null) return [];
        $old = $current['facts'][$field]['value'] ?? '';
        $correction = preg_match('/\b(?:correction|actually|instead|silap|sebenarnya|betul(?:kan)?|salah)\b/iu', $message);
        $year = $correction && preg_match('/^\d{4}-\d{2}$/D', $old) ? (int) substr($old, 0, 4) : null;
        $value = MochiCareerDates::single($message, knownYear: $year);
        if ($value === null || ($value === 'Present' && $field !== 'endDate')) return [];
        return [$field=>['value'=>$value,'quote'=>$message]];
    }

    public static function next(
        array $current,
        string $section,
        array $facts,
        array $pending,
        bool $ready,
        array $input,
    ): array {
        $attempts = $current['attempts'] ?? [];
        if (!$ready && $pending) {
            $identity = implode(',', $pending);
            $attempts[$identity] = min(5, ($attempts[$identity] ?? 0) + 1);
        }
        return [
            'id'=>$current['id'] ?? bin2hex(random_bytes(12)),
            'version'=>($current['version'] ?? 0) + 1,
            'section'=>$section,
            'objective'=>$current['objective'] ?? mb_substr($input['message'], 0, 500),
            'status'=>$ready ? 'awaiting_review' : 'collecting',
            'facts'=>$facts,
            'pending'=>$ready ? [] : $pending,
            'attempts'=>array_slice($attempts, -8, preserve_keys: true),
            'resumeId'=>$input['agentResumeId'] ?? $current['resumeId'] ?? null,
            'letterId'=>$input['agentLetterId'] ?? $current['letterId'] ?? null,
        ];
    }

    public static function fromDraft(array $draft): array
    {
        $facts = [];
        foreach ($draft['fields'] ?? [] as $field => $value) {
            if (in_array($field, ['summary','bullets','items','body'], true)) continue;
            $facts[$field] = ['value'=>$value,'quote'=>$draft['evidence'][$field]];
        }
        return $facts;
    }
}
