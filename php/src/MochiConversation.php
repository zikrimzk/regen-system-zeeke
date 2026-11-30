<?php
declare(strict_types=1);

namespace ReGen;

use PDO;
use PDOException;

/** Account-scoped, separately opted-in chat with fixed expiry and compare-and-swap writes. */
final class MochiConversation
{
    private const HISTORY = 24;
    private const RECEIPTS = 4;

    public function __construct(private readonly PDO $db) {}

    public function available(): bool
    {
        return (bool) $this->db->query("SELECT 1 FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='mochi_conversations'")->fetchColumn();
    }

    public function enable(int $userId): array
    {
        $this->clearExpired($userId);
        $insert = $this->db->prepare("INSERT IGNORE INTO mochi_conversations
            (user_id,conversation_id,state,expires_at) VALUES (?,?,'{}',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 23 HOUR))");
        $insert->execute([$userId, bin2hex(random_bytes(16))]);
        return $this->find($userId) ?? throw new \RuntimeException('Mochi conversation could not be enabled.');
    }

    public function find(int $userId): ?array
    {
        $query = $this->db->prepare('SELECT conversation_id,revision,state,expires_at
            FROM mochi_conversations WHERE user_id=? AND expires_at>UTC_TIMESTAMP()');
        $query->execute([$userId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        return [
            'id'=>$row['conversation_id'],
            'revision'=>(int) $row['revision'],
            'expiresAt'=>gmdate(DATE_ATOM, (int) strtotime($row['expires_at'] . ' UTC')),
            'state'=>json_decode($row['state'], true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    public function clear(int $userId): void
    {
        $this->db->prepare('DELETE FROM mochi_conversations WHERE user_id=?')->execute([$userId]);
    }

    private function clearExpired(int $userId): void
    {
        $this->db->prepare('DELETE FROM mochi_conversations WHERE user_id=? AND expires_at<=UTC_TIMESTAMP()')->execute([$userId]);
    }

    public function prune(): void
    {
        try {
            $this->db->exec('DELETE FROM mochi_conversations WHERE expires_at<=UTC_TIMESTAMP() LIMIT 1000');
        } catch (PDOException $error) {
            // An older rollback-compatible installation may not have migration 031.
            if (($error->errorInfo[1] ?? null) !== 1146) throw $error;
        }
    }

    public static function view(?array $conversation): ?array
    {
        if ($conversation === null) return null;
        $state = $conversation['state'];
        return [
            'id'=>$conversation['id'],
            'revision'=>$conversation['revision'],
            'expiresAt'=>$conversation['expiresAt'],
            'turns'=>$state['turns'] ?? [],
            'lastReply'=>$state['lastReply'] ?? null,
            'pending'=>isset($state['pending']) ? array_intersect_key($state['pending'], ['id'=>true,'message'=>true]) : null,
            'task'=>isset($state['task']) ? array_intersect_key($state['task'], ['id'=>true,'section'=>true,'status'=>true]) : null,
        ];
    }

    public function begin(int $userId, array $current, string $requestId, string $fingerprint, string $message): ?array
    {
        $state = $current['state'];
        $state['pending'] = ['id'=>$requestId,'fingerprint'=>$fingerprint,'message'=>$message,'started'=>time()];
        return $this->write($userId, $current, $state) ? array_replace($current, [
            'revision'=>$current['revision'] + 1, 'state'=>$state,
        ]) : null;
    }

    public function finish(int $userId, array $current, array $response, ?array $task): bool
    {
        $state = $current['state'];
        $pending = $state['pending'];
        unset($state['pending']);
        $state['turns'] = [...($state['turns'] ?? []), ['role'=>'user','text'=>$pending['message']]];
        if (isset($response['reply'])) {
            $state['turns'][] = ['role'=>'assistant','text'=>$response['reply']];
            $state['lastReply'] = array_intersect_key($response, ['reply'=>true,'kind'=>true,'proposal'=>true,'navigation'=>true,'sources'=>true,'supportDraft'=>true]);
        } else {
            $state['lastReply'] = null;
        }
        $state['turns'] = array_slice($state['turns'], -self::HISTORY);
        if ($task !== null) {
            $prior = $state['task'] ?? null;
            $suspended = $state['suspended'] ?? [];
            unset($suspended[$task['id']]);
            if ($prior && $prior['id'] !== $task['id'] && in_array($prior['status'], ['collecting','awaiting_review'], true)) {
                $suspended[$prior['id']] = $prior;
            }
            $state['suspended'] = array_slice($suspended, -4, preserve_keys: true);
            $state['task'] = $task;
        }
        $state['receipts'][$pending['id']] = ['fingerprint'=>$pending['fingerprint'],'response'=>$response];
        $state['receipts'] = array_slice($state['receipts'], -self::RECEIPTS, preserve_keys: true);
        return $this->write($userId, $current, $state);
    }

    public function applied(int $userId, array $conversation, array $result): void
    {
        $state = $conversation['state'];
        if ($state['task']['status'] === 'completed') return;
        $state['task']['status'] = 'completed';
        $state['task']['applied'] = [
            'documentId'=>$result['documentId'], 'section'=>$result['section'], 'at'=>gmdate(DATE_ATOM),
        ];
        unset($state['lastReply']['proposal']);
        $this->write($userId, $conversation, $state);
    }

    private function write(int $userId, array $current, array $state): bool
    {
        $query = $this->db->prepare('UPDATE mochi_conversations SET state=?,revision=revision+1
            WHERE user_id=? AND conversation_id=? AND revision=? AND expires_at>UTC_TIMESTAMP()');
        $query->execute([json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $userId, $current['id'], $current['revision']]);
        return $query->rowCount() === 1;
    }
}
