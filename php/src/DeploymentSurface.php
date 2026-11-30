<?php
declare(strict_types=1);

namespace ReGen;

final class DeploymentSurface
{
    public static function read(string $root): string
    {
        $marker = $root . '/_app/runtime-surface.php';
        if (!is_file($marker)) return 'combined';
        $surface = require $marker;
        if (!in_array($surface, ['candidate', 'admin'], true)) {
            throw new \RuntimeException('Invalid deployment surface.');
        }
        return $surface;
    }

    public static function enforce(): void
    {
        $surface = Config::get('app.surface', 'combined');
        if ($surface === 'combined') return;

        $path = Http::path();
        $method = Http::method();
        $pageRequest = in_array($method, ['GET', 'HEAD'], true);
        $destination = Routes::legacyPage($path, $method) ?? $path;
        $adminPage = in_array(Routes::PAGES[$destination][1] ?? null, ['admin', 'admin-auth'], true);
        if ($surface === 'candidate') {
            if ($adminPage && $pageRequest) {
                $portal = (string) Config::get('app.admin_url', '');
                if (preg_match('#^https://[a-z0-9.-]+(?::[0-9]+)?$#iD', $portal)) {
                    Http::redirect($portal . Routes::pageUrl($destination, (string) ($_SERVER['REQUEST_URI'] ?? '')));
                }
            }
            if (!$adminPage && !Routes::adminApi($path)) return;
        } else {
            header('X-Robots-Tag: noindex, nofollow');
            if ($pageRequest && $path === '/robots.txt') {
                header('Content-Type: text/plain; charset=utf-8');
                if ($method === 'GET') echo "User-agent: *\nDisallow: /\n";
                exit;
            }
            if ($pageRequest && $destination === '/') Http::redirect('/admin');
            if (($pageRequest && $adminPage) || Routes::adminApi($path) || Routes::realtime($path, $method)
                || ($method === 'GET' && $path === '/api/health')) return;
        }
        if (str_starts_with($path, '/api/')) Http::json(['success' => false, 'message' => 'Not found.'], 404);
        Http::html('Page not found.', 404);
    }

    public static function candidatePath(string $path): string
    {
        $origin = (string) Config::get('app.url', '');
        return Config::get('app.surface') === 'admin' && preg_match('#^https?://[a-z0-9.-]+(?::[0-9]+)?$#iD', $origin)
            ? $origin . $path : $path;
    }
}
