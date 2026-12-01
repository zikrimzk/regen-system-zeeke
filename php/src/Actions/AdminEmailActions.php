<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\{Config, ConcurrentUpdate, EmailBroadcasts, EmailDeliveryRepository, EmailTemplates, Http, NotificationService, RateLimiter, Session};
use ReGen\Admin\UserDirectory;

/** Admin v3 phase A7: email templates, broadcasts and the delivery log. */
trait AdminEmailActions
{
    private function adminEmailRoutes(string $path, string $method): void
    {
        if (!preg_match('#^/api/admin/email/(?:templates|broadcasts|deliveries)(?:/|$)#', $path)) return;
        $actor = Session::adminId();
        try {
            if ($path === '/api/admin/email/templates' && $method === 'GET') {
                $address = $this->db->prepare('SELECT email FROM admins WHERE id=?');
                $address->execute([$actor]);
                Http::json(['success' => true, 'items' => (new EmailTemplates($this->db))->listing(), 'samples' => EmailTemplates::SAMPLES,
                    'testAddress' => EmailDeliveryRepository::masked((string) $address->fetchColumn()), 'mailConfigured' => $this->emailVerification->configured()]);
            }
            if (preg_match('#^/api/admin/email/templates/([a-z_]{3,40})/(en|ms)(?:/(preview|test))?$#D', $path, $m)) {
                [$key, $locale, $action] = [$m[1], $m[2], $m[3] ?? ''];
                $templates = new EmailTemplates($this->db);
                if (!EmailTemplates::exists($key)) Http::json(['success' => false, 'message' => 'This email does not exist.'], 404);
                if ($action === 'preview' && $method === 'POST') {
                    $body = Http::jsonBody();
                    $fields = isset($body['fields']) && is_array($body['fields']) ? $templates->validate($key, $body['fields']) : null;
                    $preview = $this->emailVerification->useTemplates($templates)->preview($key, $locale, $fields);
                    // The sandboxed preview frame cannot load remote images, so it shows this server's copy of the same logo inline.
                    $root = dirname(__DIR__, 3);
                    $logo = @file_get_contents(is_file($root . '/public/img/brand-wordmark.png') ? $root . '/public/img/brand-wordmark.png' : $root . '/img/brand-wordmark.png');
                    if ($logo !== false) $preview['html'] = preg_replace('#src="https?://[^"/]+/img/brand-wordmark\.png"#', 'src="data:image/png;base64,' . base64_encode($logo) . '"', $preview['html']) ?? $preview['html'];
                    Http::json(['success' => true, ...$preview]);
                }
                if ($action === 'test' && $method === 'POST') {
                    RateLimiter::enforce('admin-email-template-test', (string) $actor, 5, 600);
                    if (!$this->emailVerification->configured()) Http::json(['success' => false, 'message' => 'Set up email delivery in Mail settings first.'], 503);
                    $body = Http::jsonBody();
                    $fields = isset($body['fields']) && is_array($body['fields']) ? $templates->validate($key, $body['fields']) : null;
                    // Tests go only to the signed-in administrator's own address, never to an address typed in.
                    $address = $this->db->prepare('SELECT email FROM admins WHERE id=?');
                    $address->execute([$actor]);
                    $email = (string) $address->fetchColumn();
                    $ok = $this->emailVerification->useTemplates($templates)->sendTemplateTest($email, $key, $locale, $fields);
                    (new EmailDeliveryRepository($this->db))->record('template_test', $email, (string) Config::get('mail.transport', 'smtp'), $ok);
                    $this->audit->log('admin.email_template_tested', 'email_template', $key . ' (' . $locale . ')', ['accepted' => $ok], 'admin', $actor);
                    Http::json($ok ? ['success' => true, 'sentTo' => EmailDeliveryRepository::masked($email)] : ['success' => false, 'message' => 'The mail server did not accept the test. Check Mail settings and the delivery log.'], $ok ? 200 : 502);
                }
                if ($action === '' && $method === 'PUT') { $templates->save($key, $locale, Http::jsonBody(), $actor); Http::json(['success' => true]); }
                if ($action === '' && $method === 'DELETE') { $templates->reset($key, $locale, $actor); Http::json(['success' => true]); }
            }
            if ($path === '/api/admin/email/broadcasts') {
                $broadcasts = new EmailBroadcasts($this->db);
                if ($method === 'GET') Http::json(['success' => true, ...$broadcasts->listing((int) ($_GET['page'] ?? 1)),
                    'segments' => array_map(static fn(array $s): array => ['id' => $s['id'], 'name' => $s['name']], (new UserDirectory($this->db))->segments(false)),
                    'policy' => (new NotificationService($this->db))->policy()]);
                if ($method === 'POST') {
                    RateLimiter::enforce('admin-broadcast', (string) $actor, 10, 3600);
                    Http::json(['success' => true, 'id' => $broadcasts->create(Http::jsonBody(), $actor)], 201);
                }
            }
            if ($path === '/api/admin/email/broadcasts/estimate' && $method === 'POST') {
                $body = Http::jsonBody();
                $segment = $body['segmentId'] ?? null;
                Http::json(['success' => true, ...(new EmailBroadcasts($this->db))->estimate((string) ($body['audience'] ?? ''), is_int($segment) ? $segment : null)]);
            }
            if (preg_match('#^/api/admin/email/broadcasts/(\d+)/cancel$#D', $path, $m) && $method === 'POST') {
                (new EmailBroadcasts($this->db))->cancel((int) $m[1], $actor);
                Http::json(['success' => true]);
            }
            if ($path === '/api/admin/email/deliveries' && $method === 'GET') {
                Http::json(['success' => true, ...(new EmailDeliveryRepository($this->db))->search($_GET, (int) ($_GET['page'] ?? 1)),
                    'queue' => (new NotificationService($this->db))->queueSummary(), 'policy' => (new NotificationService($this->db))->policy(),
                    'mailConfigured' => $this->emailVerification->configured()]);
            }
        } catch (ConcurrentUpdate $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 409);
        } catch (\DomainException $error) {
            Http::json(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }
}
