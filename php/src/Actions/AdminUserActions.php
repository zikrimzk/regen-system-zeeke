<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{AdminReportRepository, ConcurrentUpdate, Http, Session};
use ReGen\Admin\{UserDirectory, UserProfile};

/** Admin v3 phase A4: user directory, profile, notes, tags and segments. */
trait AdminUserActions
{
    private function userDirectoryRoutes(string $path, string $method): void
    {
        if (!str_starts_with($path, '/api/admin/users/') && !str_starts_with($path, '/api/admin/segments')) return;
        $directory = new UserDirectory($this->db);
        $profile = new UserProfile($this->db);
        $actor = Session::adminId();
        try {
            if ($path === '/api/admin/users/directory' && $method === 'GET') {
                $filters = UserDirectory::filters($_GET);
                Http::json(['success' => true, ...$directory->search($filters, (int) ($_GET['page'] ?? 1)), 'filters' => $filters]);
            }
            if ($path === '/api/admin/users/directory/meta' && $method === 'GET') {
                Http::json(['success' => true, 'tags' => $directory->tags(), 'packages' => $directory->packages(), 'segments' => $directory->segments()]);
            }
            if ($path === '/api/admin/users/export' && $method === 'GET') {
                $filters = UserDirectory::filters($_GET);
                [$headers, $rows] = $directory->export($filters);
                $this->audit->log('admin.users_exported', 'report', 'users', ['filters' => array_filter($filters, static fn($v) => $v !== null && $v !== ''), 'rows' => count($rows)]);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="kerjayaku-users-' . gmdate('Ymd-His') . '.csv"');
                header('Cache-Control: no-store');
                echo AdminReportRepository::csv($headers, $rows);
                exit;
            }
            if (preg_match('#^/api/admin/users/(\d+)/profile$#D', $path, $m) && $method === 'GET') {
                $data = $profile->overview((int) $m[1]);
                if ($data === null) Http::json(['success' => false, 'message' => 'This account no longer exists.'], 404);
                Http::json(['success' => true, ...$data]);
            }
            if (preg_match('#^/api/admin/users/(\d+)/tags$#D', $path, $m) && $method === 'PUT') {
                Http::json(['success' => true, 'tags' => $directory->setTags((int) $m[1], Http::jsonBody()['tags'] ?? null, $actor)]);
            }
            if (preg_match('#^/api/admin/users/(\d+)/notes$#D', $path, $m) && $method === 'POST') {
                $id = $profile->addNote((int) $m[1], Http::jsonBody(), $actor);
                Http::json(['success' => true, 'id' => $id, 'notes' => $profile->notes((int) $m[1])], 201);
            }
            if (preg_match('#^/api/admin/users/(\d+)/notes/(\d+)$#D', $path, $m)) {
                if ($method === 'PUT') $profile->updateNote((int) $m[1], (int) $m[2], Http::jsonBody(), $actor);
                if ($method === 'DELETE') $profile->deleteNote((int) $m[1], (int) $m[2], $actor);
                if (in_array($method, ['PUT', 'DELETE'], true)) Http::json(['success' => true, 'notes' => $profile->notes((int) $m[1])]);
            }
            if ($path === '/api/admin/segments') {
                if ($method === 'GET') Http::json(['success' => true, 'segments' => $directory->segments()]);
                if ($method === 'POST') Http::json(['success' => true, 'id' => $directory->saveSegment(null, Http::jsonBody(), $actor)], 201);
            }
            if (preg_match('#^/api/admin/segments/(\d+)$#D', $path, $m)) {
                if ($method === 'PUT') { $directory->saveSegment((int) $m[1], Http::jsonBody(), $actor); Http::json(['success' => true]); }
                if ($method === 'DELETE') { $directory->deleteSegment((int) $m[1], $actor); Http::json(['success' => true]); }
            }
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\OutOfBoundsException) {
            Http::json(['success' => false, 'message' => 'This account no longer exists.'], 404);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
