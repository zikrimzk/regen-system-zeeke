<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{ConcurrentUpdate, ErrorReporter, Http, RateLimiter, Session, TelegramFeed, TelegramNotifier};

/** Administration controls for the Telegram group notifications. */
trait AdminTelegramActions
{
    private function adminTelegramRoutes(string $path, string $method): void
    {
        if (!preg_match('#^/api/admin/telegram(?:/|$)#', $path)) return;
        $actor = (int) Session::adminId();
        try {
            $telegram = new TelegramNotifier($this->db, $this->projectRoot);
            if ($path === '/api/admin/telegram' && $method === 'GET') {
                Http::json(['success' => true, 'settings' => $telegram->publicSettings(), 'status' => $telegram->status()]);
            }
            if ($path === '/api/admin/telegram/settings' && $method === 'PUT') {
                $telegram->save(Http::jsonBody(), $actor);
                Http::json(['success' => true]);
            }
            if ($method !== 'POST' || !preg_match('#^/api/admin/telegram/(test|report|run|retry)$#D', $path, $match)) return;
            RateLimiter::enforce('admin-telegram', (string) $actor, 20, 600);
            if ($match[1] === 'test') {
                $reply = $telegram->test();
                $this->audit->log('admin.telegram_tested', 'settings', 'telegram', ['accepted' => $reply['ok']], 'admin', $actor);
                Http::json($reply['ok'] ? ['success' => true] : ['success' => false, 'message' => 'Telegram refused the message: ' . $reply['error']], $reply['ok'] ? 200 : 502);
            }
            if (!$telegram->settings()['enabled']) throw new \DomainException('Turn Telegram notifications on first.');
            if ($match[1] === 'report') {
                $today = (new \DateTimeImmutable('now', new \DateTimeZone(TelegramFeed::ZONE)))->format('Y-m-d');
                // Its own key, so a report asked for now does not replace tonight's.
                $telegram->queue('report', 'report-now:' . bin2hex(random_bytes(6)), (new TelegramFeed($this->db, $telegram))->report($today));
            }
            if ($match[1] === 'retry') $telegram->retryFailed();
            $result = $telegram->work(false);
            $this->audit->log('admin.telegram_sent', 'settings', 'telegram', ['action' => $match[1]] + $result, 'admin', $actor);
            Http::json(['success' => true, ...$result]);
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        } catch (\PDOException $error) {
            ErrorReporter::report($error, 'telegram', recordIncident: false);
            Http::json(['success' => false, 'message' => 'Telegram notifications are unavailable. Check that database migration 045 has been applied.'], 503);
        }
    }
}
