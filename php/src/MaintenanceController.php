<?php
declare(strict_types=1);

namespace ReGen;

final class MaintenanceController
{
    public function __construct(private readonly MaintenanceService $maintenance) {}

    public function enforce(string $root, string $path, string $method): void
    {
        if (!Routes::maintenanceBlocks($path, $method)) return;
        $state = $this->maintenance->status();
        if (!$state['active']) return;
        if (str_starts_with($path, '/api/')) self::unavailable($state);
        header('Retry-After: 30');
        $this->render($root, (string) ($_SERVER['REQUEST_URI'] ?? $path), 503, state: $state);
    }

    public static function unavailable(array $state): never
    {
        header('Retry-After: 30');
        Http::json(['success'=>false,'code'=>'MAINTENANCE_MODE','message'=>self::localised($state)['message'],'maintenance'=>$state],503);
    }

    /** A8: the Malay wording for people using Kerjayaku in Malay, when it has been written. */
    public static function localised(array $state, ?string $language = null): array
    {
        $language ??= InterfaceText::language();
        $malay = $language === 'ms' && ($state['titleMs'] ?? '') !== '' && ($state['messageMs'] ?? '') !== '';
        return ['title' => $malay ? $state['titleMs'] : $state['title'], 'message' => $malay ? $state['messageMs'] : $state['message'], 'language' => $malay ? 'ms' : 'en'];
    }

    public function render(string $root, string $returnTo='/dashboard', int $code=200, bool $preview=false, ?array $state=null): never
    {
        $state ??= $this->maintenance->status();
        header('Cache-Control: no-store');
        $returnTo = Routes::returnTarget($returnTo, includeAuth: true) ?? '/dashboard';
        $safe = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $estimate = '';
        $date = $state['estimatedAt'] ?? $state['endsAt'];
        if ($date) {
            $time = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
            $local = $time->setTimezone(new \DateTimeZone('Asia/Kuala_Lumpur'));
            $label = InterfaceText::text($state['estimatedAt'] ? 'maint.estimated' : 'maint.scheduled');
            $estimate = InterfaceText::language() === 'ms'
                ? $label . ' ' . $local->format('j/n/Y, g:i a') . ' waktu Malaysia'
                : $label . ' ' . $local->format('j M Y, g:i a') . ' MYT';
        }
        PageRenderer::render($root, 'maintenance.html', [
            '<html lang="en" data-k-system>' => '<html lang="' . self::localised($state)['language'] . '" data-k-system>',
            '{{MAINTENANCE_TITLE}}' => $safe(self::localised($state)['title']),
            '{{MAINTENANCE_MESSAGE}}' => $safe(self::localised($state)['message']),
            '{{MAINTENANCE_RETURN}}' => $safe($returnTo),
            '{{MAINTENANCE_PREVIEW}}' => $preview ? 'true' : 'false',
            '{{MAINTENANCE_ESTIMATE}}' => $safe($estimate),
            '{{MAINTENANCE_ESTIMATE_STATE}}' => $estimate === '' ? ' hidden' : '',
        ], $code);
    }
}
