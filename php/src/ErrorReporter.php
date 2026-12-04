<?php
declare(strict_types=1);

namespace ReGen;

use Throwable;

final class ErrorReporter
{
    public static function report(Throwable $error, string $context = 'request', bool $recordIncident = true): string
    {
        $id = (string) ($_SERVER['REGEN_REQUEST_ID'] ?? bin2hex(random_bytes(8)));
        $_SERVER['REGEN_REQUEST_ID'] = $id;
        $diagnostics = IncidentGuide::diagnostics($error, $context);
        $details = ['requestId' => $id] + $diagnostics;
        // LOG DIAGNOSTIC CODES WITHOUT SQL, CREDENTIALS OR PERSONAL DATA.
        error_log('[ReGen PHP Error] ' . json_encode($details, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        $db = Database::existingConnection();
        if ($recordIncident && $db !== null && !$db->inTransaction()) {
            try {
                $key = 'runtime:' . substr(hash('sha256', $details['type'] . $details['source']), 0, 32) . ':' . gmdate('Y-m-d-H');
                $title = IncidentGuide::title($diagnostics);
                (new AdminAlertService($db))->incident($key, 'high', $title, IncidentGuide::record($diagnostics, $id), 'operations',
                    'Open Security monitor to see what failed and what to do. Reference ' . $id . '.');
            } catch (Throwable) {
                // Reporting must preserve the original failure even when the database is unavailable.
            }
        }
        return $id;
    }
}
