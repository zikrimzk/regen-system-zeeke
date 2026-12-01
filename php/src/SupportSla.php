<?php
declare(strict_types=1);
namespace ReGen;

/**
 * Response targets for support requests (admin v3, phase A9). Targets are calendar hours from when the request
 * was opened, per priority: the first reply the requester can see, and resolution.
 */
final class SupportSla
{
    public const OPEN = ['open', 'in_progress', 'waiting_user'];

    /**
     * @param array<string,mixed> $ticket created_at, priority, status, first_response_at, resolved_at
     * @param array<string,array{first:int,resolve:int}> $sla
     */
    public static function state(array $ticket, array $sla, ?int $now = null): array
    {
        $now ??= time();
        $target = $sla[$ticket['priority']] ?? $sla['normal'];
        $created = strtotime($ticket['created_at'] . ' UTC');
        $firstDue = $created + $target['first'] * 3600;
        $resolveDue = $created + $target['resolve'] * 3600;
        $done = !in_array($ticket['status'], self::OPEN, true);
        $step = static function (?string $at, int $due, int $window) use ($now): string {
            if ($at !== null) return strtotime($at . ' UTC') <= $due ? 'met' : 'late';
            if ($now > $due) return 'breached';
            return $due - $now <= max(3600, (int) ($window * 0.25)) ? 'due_soon' : 'on_track';
        };
        $first = $step($ticket['first_response_at'] ?? null, $firstDue, $target['first'] * 3600);
        $resolve = $done ? $step($ticket['resolved_at'] ?? gmdate('Y-m-d H:i:s', $now), $resolveDue, $target['resolve'] * 3600) : $step(null, $resolveDue, $target['resolve'] * 3600);
        if ($done && $first !== 'met' && $first !== 'late') $first = 'late'; // Closed without any visible reply.
        $overall = $done ? $resolve : (in_array('breached', [$first, $resolve], true) ? 'breached' : (in_array('due_soon', [$first, $resolve], true) ? 'due_soon' : 'on_track'));
        // While nothing has been sent, the first-reply time is what the team works towards.
        $next = !$done ? ($ticket['first_response_at'] === null ? $firstDue : $resolveDue) : null;
        return ['state' => $overall, 'first' => $first, 'resolve' => $resolve, 'firstDue' => gmdate('Y-m-d H:i:s', $firstDue),
            'resolveDue' => gmdate('Y-m-d H:i:s', $resolveDue), 'nextDue' => $next === null ? null : gmdate('Y-m-d H:i:s', $next)];
    }

    /** SQL (alias t) for a ticket's first-reply and resolution due times. Hours are validated integers. */
    public static function dueSql(array $sla, string $kind): string
    {
        $hours = static fn(string $p): int => (int) $sla[$p][$kind];
        return "DATE_ADD(t.created_at, INTERVAL (CASE t.priority WHEN 'urgent' THEN {$hours('urgent')} WHEN 'high' THEN {$hours('high')} WHEN 'low' THEN {$hours('low')} ELSE {$hours('normal')} END) HOUR)";
    }

    /** Open requests that have missed a target. */
    public static function breachedSql(array $sla): string
    {
        return "(t.status IN ('open','in_progress','waiting_user') AND ((t.first_response_at IS NULL AND UTC_TIMESTAMP() > " . self::dueSql($sla, 'first') . ') OR UTC_TIMESTAMP() > ' . self::dueSql($sla, 'resolve') . '))';
    }
}
