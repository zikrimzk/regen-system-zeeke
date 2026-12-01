<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\AuditLogger;
use ReGen\ConcurrentUpdate;
use ReGen\Sanitizer;

/** Named sets of capabilities assigned to delegated administrators. Super administrators need no role. */
final class RoleService
{
    /** Built-in roles are seeded once; their permissions can be edited but they cannot be deleted. */
    private const BUILT_IN = [
        'operations' => ['Operations', 'Keeps the service running: features, maintenance, health and sessions.', [
            'overview.view', 'analytics.view', 'reports.view', 'features.view', 'features.manage', 'system.view', 'system.manage',
            'operations.view', 'operations.manage', 'security.view', 'recovery.view', 'email.view', 'notifications.view', 'audit.view']],
        'support_agent' => ['Support agent', 'Answers tickets and reviews feedback. Read-only access to user accounts.', [
            'overview.view', 'users.view', 'support.view', 'support.manage', 'feedback.view', 'feedback.manage']],
        'finance' => ['Finance', 'Manages packages, prices and payments, and grants packages to users.', [
            'overview.view', 'reports.view', 'reports.export', 'analytics.view', 'pricing.view', 'pricing.manage', 'promotions.view', 'promotions.manage', 'users.view', 'users.packages']],
        'content_marketing' => ['Content and marketing', 'Runs announcements, broadcasts and the template collection.', [
            'overview.view', 'analytics.view', 'campaigns.view', 'campaigns.manage', 'promotions.view', 'notifications.view', 'notifications.manage',
            'templates.view', 'templates.manage', 'feedback.view', 'email.view']],
        'auditor' => ['Read-only auditor', 'Can see every module and export the activity log. Cannot change anything.', null],
    ];

    public function __construct(private readonly PDO $db) {}

    public function ensureBuiltIns(): void
    {
        $insert = $this->db->prepare('INSERT IGNORE INTO admin_roles (slug, name, description, built_in, capabilities) VALUES (?, ?, ?, 1, ?)');
        foreach (self::BUILT_IN as $slug => [$name, $description, $capabilities]) {
            $capabilities ??= [...array_values(array_filter(\ReGen\AdminAccess::catalogue(), static fn(string $c): bool => str_ends_with($c, '.view'))), 'audit.export'];
            $insert->execute([$slug, $name, $description, json_encode(PermissionRegistry::validate($capabilities), JSON_THROW_ON_ERROR)]);
        }
    }

    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        $this->ensureBuiltIns();
        $rows = $this->db->query('SELECT r.id, r.slug, r.name, r.description, r.built_in, r.capabilities, r.version, r.updated_at,
            (SELECT COUNT(*) FROM admins a WHERE a.role_id = r.id AND a.role = \'admin\') AS admin_count
            FROM admin_roles r ORDER BY r.built_in DESC, r.name')->fetchAll();
        return array_map(static fn(array $row): array => self::present($row), $rows);
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare('SELECT * FROM admin_roles WHERE id = ?');
        $query->execute([$id]);
        $row = $query->fetch();
        return $row ? self::present($row) : null;
    }

    /** @return list<string> */
    public function capabilities(int $roleId): array
    {
        $query = $this->db->prepare('SELECT capabilities FROM admin_roles WHERE id = ?');
        $query->execute([$roleId]);
        $raw = $query->fetchColumn();
        return $raw === false ? [] : array_values(array_intersect(json_decode((string) $raw, true) ?: [], \ReGen\AdminAccess::catalogue()));
    }

    public function create(array $data, int $actorId): int
    {
        [$name, $description, $capabilities] = $this->validate($data);
        $slug = 'custom_' . bin2hex(random_bytes(4));
        try {
            $this->db->prepare('INSERT INTO admin_roles (slug, name, description, capabilities, updated_by) VALUES (?, ?, ?, ?, ?)')
                ->execute([$slug, $name, $description, json_encode($capabilities, JSON_THROW_ON_ERROR), $actorId]);
        } catch (\PDOException $error) {
            throw new \DomainException('A role with that name could not be created. Try a different name.');
        }
        $id = (int) $this->db->lastInsertId();
        (new AuditLogger($this->db))->log('admin.role_created', 'admin_role', $id, ['name' => $name, 'capabilities' => $capabilities], 'admin', $actorId);
        return $id;
    }

    public function update(int $id, array $data, int $actorId): void
    {
        [$name, $description, $capabilities] = $this->validate($data);
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT * FROM admin_roles WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $before = $query->fetch();
            if (!$before) throw new \DomainException('This role no longer exists.');
            if ((int) $before['version'] !== (int) ($data['version'] ?? -1)) throw new ConcurrentUpdate('Another administrator changed this role. Reopen it to see the latest permissions.');
            $this->db->prepare('UPDATE admin_roles SET name = ?, description = ?, capabilities = ?, version = version + 1, updated_by = ? WHERE id = ?')
                ->execute([$name, $description, json_encode($capabilities, JSON_THROW_ON_ERROR), $actorId, $id]);
            $old = json_decode((string) $before['capabilities'], true) ?: [];
            (new AuditLogger($this->db))->log('admin.role_updated', 'admin_role', $id, [
                'name' => $name, 'added' => array_values(array_diff($capabilities, $old)), 'removed' => array_values(array_diff($old, $capabilities)),
            ], 'admin', $actorId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    public function delete(int $id, int $actorId): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT name, built_in FROM admin_roles WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $role = $query->fetch();
            if (!$role) throw new \DomainException('This role no longer exists.');
            if ((int) $role['built_in'] === 1) throw new \DomainException('Built-in roles cannot be deleted. Edit their permissions instead.');
            $count = $this->db->prepare('SELECT COUNT(*) FROM admins WHERE role_id = ?');
            $count->execute([$id]);
            if ((int) $count->fetchColumn() > 0) throw new \DomainException('Move administrators to another role before deleting this one.');
            $this->db->prepare('DELETE FROM admin_roles WHERE id = ?')->execute([$id]);
            (new AuditLogger($this->db))->log('admin.role_deleted', 'admin_role', $id, ['name' => $role['name']], 'admin', $actorId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Sets a delegated admin's role and their extra grants and removals. Super admins are rejected. */
    public function assign(int $adminId, array $data, int $actorId): void
    {
        $roleId = isset($data['roleId']) && $data['roleId'] !== null ? (int) $data['roleId'] : null;
        $grants = PermissionRegistry::validateList($data['grants'] ?? []);
        $denies = PermissionRegistry::validateList($data['denies'] ?? []);
        if (array_intersect($grants, $denies) !== []) throw new \DomainException('A permission cannot be both added and removed.');
        $purpose = Sanitizer::cleanText((string) ($data['purpose'] ?? ''), false, 300);
        if (mb_strlen($purpose) < 10) throw new \DomainException('Describe this administrator’s responsibility in at least 10 characters.');
        $expiry = null;
        if (!empty($data['expiresAt'])) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', (string) $data['expiresAt'], new \DateTimeZone('UTC'));
            if (!$date || $date->getTimestamp() <= time()) throw new \DomainException('Choose a future end date for this access.');
            $expiry = $date->format('Y-m-d H:i:s');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT id, role_id FROM admins WHERE id = ? AND role = 'admin' FOR UPDATE");
            $query->execute([$adminId]);
            $admin = $query->fetch();
            if (!$admin) throw new \DomainException('Roles apply to delegated administrators only.');
            if ($roleId !== null && $this->find($roleId) === null) throw new \DomainException('Choose an existing role.');
            $assignment = (new \ReGen\AdminAccess($this->db))->assignment($adminId);
            if ((int) $assignment['version'] !== (int) ($data['version'] ?? -1)) throw new ConcurrentUpdate('Access was changed in another session. Reopen this administrator before saving.');
            $previous = $this->db->prepare('SELECT module, effect FROM admin_permissions WHERE admin_id = ?');
            $previous->execute([$adminId]);
            $before = $previous->fetchAll();
            $this->db->prepare('UPDATE admins SET role_id = ? WHERE id = ?')->execute([$roleId, $adminId]);
            $this->db->prepare('DELETE FROM admin_permissions WHERE admin_id = ?')->execute([$adminId]);
            $insert = $this->db->prepare('INSERT INTO admin_permissions (admin_id, module, effect) VALUES (?, ?, ?)');
            foreach ($grants as $capability) $insert->execute([$adminId, $capability, 'grant']);
            foreach ($denies as $capability) $insert->execute([$adminId, $capability, 'deny']);
            $this->db->prepare('INSERT INTO admin_access_assignments (admin_id, purpose, expires_at, version, assigned_by) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE purpose = VALUES(purpose), expires_at = VALUES(expires_at), version = VALUES(version), assigned_by = VALUES(assigned_by), updated_at = UTC_TIMESTAMP()')
                ->execute([$adminId, $purpose, $expiry, (int) $assignment['version'] + 1, $actorId]);
            (new AuditLogger($this->db))->log('admin.access_assigned', 'admin', $adminId, [
                'roleBefore' => $admin['role_id'] === null ? null : (int) $admin['role_id'], 'roleAfter' => $roleId,
                'overridesBefore' => $before, 'grants' => $grants, 'denies' => $denies, 'purpose' => $purpose, 'expiresAt' => $expiry,
            ], 'admin', $actorId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** @return array{0:string,1:string,2:list<string>} */
    private function validate(array $data): array
    {
        $name = Sanitizer::cleanText((string) ($data['name'] ?? ''), false, 80);
        $description = Sanitizer::cleanText((string) ($data['description'] ?? ''), false, 300);
        if (mb_strlen($name) < 3) throw new \DomainException('Give the role a name of at least 3 characters.');
        $capabilities = PermissionRegistry::validate($data['capabilities'] ?? null);
        if ($capabilities === []) throw new \DomainException('Choose at least one permission for this role.');
        return [$name, $description, $capabilities];
    }

    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'], 'slug' => $row['slug'], 'name' => $row['name'], 'description' => $row['description'],
            'builtIn' => (bool) $row['built_in'], 'capabilities' => json_decode((string) $row['capabilities'], true) ?: [],
            'version' => (int) $row['version'], 'updatedAt' => $row['updated_at'], 'adminCount' => (int) ($row['admin_count'] ?? 0),
        ];
    }
}
