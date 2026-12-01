<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\AuditLogger;
use ReGen\Brand;

/** Mandatory authenticator-app sign-in for administrators, with one-time recovery codes. */
final class TwoFactorService
{
    public const RECOVERY_CODES = 10;
    public const MAX_FAILURES = 5;
    public const LOCK_MINUTES = 15;

    public function __construct(private readonly PDO $db, private readonly SecretBox $box) {}

    public function enabled(array $admin): bool
    {
        return !empty($admin['totp_enabled_at']) && !empty($admin['totp_secret']);
    }

    /** A fresh key for the setup screen. It is not stored until a valid code confirms it. */
    public function setupDetails(array $admin, string $secret): array
    {
        $account = (string) $admin['email'];
        return ['secret' => Totp::readable($secret), 'uri' => Totp::uri(Brand::PRODUCT . ' Admin', $account, $secret), 'account' => $account];
    }

    /** @return list<string> plain recovery codes, shown once */
    public function enable(int $adminId, string $secret, string $code): array
    {
        $step = Totp::verify($secret, $code, null);
        if ($step === null) throw new \DomainException('That code does not match. Check the time on your phone and enter the newest 6-digit code.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT totp_enabled_at FROM admins WHERE id = ? FOR UPDATE');
            $query->execute([$adminId]);
            if ($query->fetchColumn()) throw new \DomainException('Two-factor sign-in is already on for this account.');
            $this->db->prepare('UPDATE admins SET totp_secret = ?, totp_enabled_at = UTC_TIMESTAMP(), totp_last_step = ? WHERE id = ?')
                ->execute([$this->box->seal($secret), $step, $adminId]);
            $codes = $this->replaceRecoveryCodes($adminId);
            (new AuditLogger($this->db))->log('admin.two_factor_enabled', 'admin', $adminId, [], 'admin', $adminId);
            $this->db->commit();
            return $codes;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Checks an authenticator or recovery code. Records failures and locks the account after repeated misses. */
    public function verify(int $adminId, string $code): bool
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id, totp_secret, totp_last_step, failed_logins, locked_until FROM admins WHERE id = ? FOR UPDATE');
            $query->execute([$adminId]);
            $admin = $query->fetch();
            if (!$admin || empty($admin['totp_secret']) || self::locked($admin)) { $this->db->commit(); return false; }
            $code = trim($code);
            $method = 'authenticator';
            $step = Totp::verify($this->box->open((string) $admin['totp_secret']), $code, $admin['totp_last_step'] === null ? null : (int) $admin['totp_last_step']);
            $passed = $step !== null;
            if ($passed) {
                $this->db->prepare('UPDATE admins SET totp_last_step = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$step, $adminId]);
            } elseif (preg_match('/^[A-Za-z0-9]{5}-?[A-Za-z0-9]{5}$/D', $code)) {
                $method = 'recovery_code';
                $use = $this->db->prepare('UPDATE admin_recovery_codes SET used_at = UTC_TIMESTAMP() WHERE admin_id = ? AND code_hash = ? AND used_at IS NULL');
                $use->execute([$adminId, self::hashCode($code)]);
                $passed = $use->rowCount() === 1;
                if ($passed) $this->db->prepare('UPDATE admins SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$adminId]);
            }
            if (!$passed) $this->recordFailure($adminId, (int) $admin['failed_logins']);
            (new AuditLogger($this->db))->log($passed ? 'admin.two_factor_passed' : 'admin.two_factor_failed', 'admin', $adminId,
                ['method' => $method, 'recoveryCodesLeft' => $passed && $method === 'recovery_code' ? $this->recoveryCodesLeft($adminId) : null], 'admin', $adminId);
            $this->db->commit();
            return $passed;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(int $adminId): array
    {
        $this->db->beginTransaction();
        try {
            $codes = $this->replaceRecoveryCodes($adminId);
            (new AuditLogger($this->db))->log('admin.recovery_codes_regenerated', 'admin', $adminId, [], 'admin', $adminId);
            $this->db->commit();
            return $codes;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** A super admin clears another admin's authenticator; that admin must set it up again at next sign-in. */
    public function reset(int $adminId, int $actorId, string $reason): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE admins SET totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$adminId]);
            $this->db->prepare('DELETE FROM admin_recovery_codes WHERE admin_id = ?')->execute([$adminId]);
            (new AdminSessions($this->db))->revokeAll($adminId, 'two_factor_reset');
            (new AuditLogger($this->db))->log('admin.two_factor_reset', 'admin', $adminId, ['reason' => $reason], 'admin', $actorId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    public function recoveryCodesLeft(int $adminId): int
    {
        $query = $this->db->prepare('SELECT COUNT(*) FROM admin_recovery_codes WHERE admin_id = ? AND used_at IS NULL');
        $query->execute([$adminId]);
        return (int) $query->fetchColumn();
    }

    public static function locked(array $admin): bool
    {
        return !empty($admin['locked_until']) && strtotime($admin['locked_until'] . ' UTC') > time();
    }

    /** Shared by password and code failures so guessing either one counts toward the same lock. */
    public function recordFailure(int $adminId, int $previousFailures): void
    {
        $failures = $previousFailures + 1;
        if ($failures >= self::MAX_FAILURES) {
            $this->db->prepare('UPDATE admins SET failed_logins = 0, locked_until = UTC_TIMESTAMP() + INTERVAL ' . self::LOCK_MINUTES . ' MINUTE WHERE id = ?')->execute([$adminId]);
            (new AuditLogger($this->db))->log('admin.account_locked', 'admin', $adminId, ['minutes' => self::LOCK_MINUTES], 'system', null);
        } else {
            $this->db->prepare('UPDATE admins SET failed_logins = ? WHERE id = ?')->execute([$failures, $adminId]);
        }
    }

    /** @return list<string> */
    private function replaceRecoveryCodes(int $adminId): array
    {
        $this->db->prepare('DELETE FROM admin_recovery_codes WHERE admin_id = ?')->execute([$adminId]);
        $insert = $this->db->prepare('INSERT INTO admin_recovery_codes (admin_id, code_hash) VALUES (?, ?)');
        $codes = [];
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        while (count($codes) < self::RECOVERY_CODES) {
            $code = '';
            for ($i = 0; $i < 10; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            $code = substr($code, 0, 5) . '-' . substr($code, 5);
            if (isset($codes[$code])) continue;
            $codes[$code] = true;
            $insert->execute([$adminId, self::hashCode($code)]);
        }
        return array_keys($codes);
    }

    private static function hashCode(string $code): string
    {
        return hash('sha256', strtolower(str_replace('-', '', trim($code))));
    }
}
