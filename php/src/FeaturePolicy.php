<?php
declare(strict_types=1);
namespace ReGen;
use PDO;

/**
 * Feature availability. A feature is available when it is enabled, visible, not inside a downtime window and not
 * blocked by a global policy (AI off, registration off...). Admin v3 phase A8 adds several downtime windows per
 * feature with history, Malay messages and dependency information.
 */
final class FeaturePolicy
{
    public const FEATURES = [
        'registration'=>'User registration', 'google_login'=>'Google sign-in', 'resume_create'=>'Resume creation',
        'resume_editor'=>'Resume editing', 'templates'=>'Template gallery', 'cover_letters'=>'Cover letters',
        'ai_assist'=>'AI guided assistance', 'ai_refine'=>'AI writing refinement', 'ai_review'=>'AI resume review',
        'ai_cover_letter'=>'AI cover letter writing', 'pdf_download'=>'PDF downloads', 'document_preview'=>'Document previews',
        'photo_upload'=>'Portrait uploads', 'profile_edit'=>'Profile changes', 'profile_email'=>'Email changes',
        'self_delete'=>'Account deletion', 'support'=>'Support tickets',
        'profile_password'=>'Password changes', 'session_controls'=>'User device controls', 'resume_rename'=>'Resume renaming', 'document_settings'=>'Document appearance settings',
        'feedback'=>'User Feedback',
    ];
    /** Areas for grouping in administration. */
    public const AREAS = ['documents' => ['resume_create','resume_editor','templates','cover_letters','pdf_download','document_preview','photo_upload','resume_rename','document_settings'],
        'ai' => ['ai_assist','ai_refine','ai_review','ai_cover_letter'],
        'account' => ['registration','google_login','profile_edit','profile_email','profile_password','session_controls','self_delete','support','feedback']];
    /** Features that cannot work while another is off. key => features it needs. */
    public const NEEDS = ['resume_create'=>['resume_editor'], 'templates'=>['resume_editor'], 'pdf_download'=>['resume_editor'], 'document_preview'=>['resume_editor'],
        'photo_upload'=>['resume_editor'], 'resume_rename'=>['resume_editor'], 'document_settings'=>['resume_editor'],
        'ai_assist'=>['resume_editor'], 'ai_refine'=>['resume_editor'], 'ai_review'=>['resume_editor'], 'ai_cover_letter'=>['cover_letters'],
        'google_login'=>[], 'profile_email'=>['profile_edit']];

    private ?array $cache = null;
    public function __construct(private readonly PDO $db) {}

    public function all(): array
    {
        if ($this->cache !== null) return $this->cache;
        $rows = $this->db->query('SELECT * FROM feature_controls')->fetchAll(PDO::FETCH_UNIQUE);
        $windows = [];
        $legacy038 = false;
        try {
            foreach ($this->db->query('SELECT * FROM feature_downtimes WHERE cancelled_at IS NULL AND (ends_at IS NULL OR ends_at > UTC_TIMESTAMP()) ORDER BY starts_at, id')->fetchAll() as $window) {
                $windows[$window['feature_key']][] = $window;
            }
        } catch (\PDOException) {
            // Before migration 038 only: the single legacy window on feature_controls is used below.
            $legacy038 = true;
        }
        $legacy=(new AdminRepository($this->db))->settings();
        $now = time();
        $result = [];
        foreach (self::FEATURES as $key=>$name) {
            $row = $rows[$key] ?? [];
            if ($legacy038 && !empty($row['downtime_start'])) $windows[$key] = [['id'=>null,'starts_at'=>$row['downtime_start'],'ends_at'=>$row['downtime_end'] ?? null,'message'=>'','message_ms'=>'']];
            $active = null; $next = null;
            foreach ($windows[$key] ?? [] as $window) {
                if (strtotime($window['starts_at'].' UTC') <= $now) { $active ??= $window; }
                else { $next ??= $window; }
            }
            $shown = $active ?? $next;
            $result[$key] = ['key'=>$key, 'name'=>$name, 'enabled'=>(bool) ($row['enabled'] ?? true), 'visible'=>(bool) ($row['visible'] ?? true),
                'message'=>$row['message'] ?? '', 'messageMs'=>$row['message_ms'] ?? '',
                'downtimeStart'=>$shown['starts_at'] ?? null, 'downtimeEnd'=>$shown['ends_at'] ?? null, 'inDowntime'=>$active !== null,
                'downtime'=>$active === null ? null : self::window($active), 'nextDowntime'=>$next === null ? null : self::window($next),
                'scheduledCount'=>count(array_filter($windows[$key] ?? [], static fn(array $w): bool => strtotime($w['starts_at'].' UTC') > $now)),
                'needs'=>self::NEEDS[$key] ?? [], 'version'=>(int) ($row['version'] ?? 0)];
            $policyAllowed=match($key) { 'registration'=>$legacy['registrationEnabled'], 'google_login'=>$legacy['googleLoginEnabled'], 'profile_email'=>$legacy['profileEmailChangeEnabled'], 'self_delete'=>$legacy['userSelfDeleteEnabled'], 'feedback'=>(new FeedbackRepository($this->db))->policy()['enabled'], default=>!str_starts_with($key,'ai_') || $legacy['aiEnabled'] };
            $result[$key]['policyBlocked']=!$policyAllowed;
            $result[$key]['available'] = $result[$key]['enabled'] && $result[$key]['visible'] && $active === null && $policyAllowed;
        }
        return $this->cache = $result;
    }

    /** The message a person sees when a feature is unavailable, in their language. */
    public static function messageFor(array $feature, string $language): string
    {
        $window = $feature['downtime'] ?? null;
        $pick = static fn(string $en, string $ms): string => $language === 'ms' && $ms !== '' ? $ms : $en;
        $message = $window ? $pick($window['message'], $window['messageMs']) : '';
        if ($message === '') $message = $pick((string) $feature['message'], (string) ($feature['messageMs'] ?? ''));
        if ($message !== '') return $message;
        return $language === 'ms' ? $feature['name'] . ' tidak tersedia buat sementara waktu.' : $feature['name'] . ' is temporarily unavailable.';
    }

    /** Features that stop working when this one is off. */
    public static function dependents(string $key): array
    {
        return array_keys(array_filter(self::NEEDS, static fn(array $needs): bool => in_array($key, $needs, true)));
    }

    public function save(string $key, array $data, int $adminId): void
    {
        if (!isset(self::FEATURES[$key])) throw new \DomainException('Unknown feature.');
        foreach (['enabled','visible'] as $field) if (!is_bool($data[$field] ?? null)) throw new \DomainException('Choose enabled and visible states.');
        $message = Sanitizer::cleanText($data['message'] ?? '', false, 300);
        $messageMs = Sanitizer::cleanText($data['messageMs'] ?? '', false, 300);
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT IGNORE INTO feature_controls (feature_key, version) VALUES (?, 0)')->execute([$key]);
            $read = $this->db->prepare('SELECT enabled, visible, message, message_ms FROM feature_controls WHERE feature_key=? FOR UPDATE');
            $read->execute([$key]);
            $before = $read->fetch();
            $q = $this->db->prepare('UPDATE feature_controls SET enabled=?, visible=?, message=?, message_ms=?, version=version+1, updated_by=?, updated_at=UTC_TIMESTAMP() WHERE feature_key=? AND version=?');
            $q->execute([(int)$data['enabled'], (int)$data['visible'], $message, $messageMs, $adminId, $key, (int)($data['version'] ?? -1)]);
            if ($q->rowCount() !== 1) throw new ConcurrentUpdate('This feature changed in another session. Refresh before saving.');
            $after = ['enabled'=>$data['enabled'], 'visible'=>$data['visible'], 'message'=>$message, 'message (Malay)'=>$messageMs];
            $old = ['enabled'=>(bool) $before['enabled'], 'visible'=>(bool) $before['visible'], 'message'=>$before['message'], 'message (Malay)'=>$before['message_ms'] ?? ''];
            (new AuditLogger($this->db))->log('admin.feature_updated', 'feature', $key, ['before'=>array_diff_assoc($old, $after) ? $old : null, 'after'=>$after], 'admin', $adminId);
            $this->db->commit(); $this->cache = null;
        } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        (new RealtimeEvents($this->db))->publish('features', 'users');
    }

    /** Add a downtime window. It cannot overlap another window for the same feature. */
    public function scheduleDowntime(string $key, array $body, int $adminId): int
    {
        if (!isset(self::FEATURES[$key])) throw new \DomainException('Unknown feature.');
        $start = ($body['startsAt'] ?? null) === null ? gmdate('Y-m-d H:i:s') : Promotions::utc($body['startsAt']);
        $end = Promotions::utc($body['endsAt'] ?? null);
        if (strtotime($start.' UTC') < time() - 300) throw new \DomainException('Downtime cannot start in the past. Leave the start empty to begin now.');
        if (strtotime($start.' UTC') > time() + 366 * 86400) throw new \DomainException('Schedule downtime within the next year.');
        if ($end !== null && $end <= $start) throw new \DomainException('Downtime must end after it starts.');
        $message = Sanitizer::cleanText($body['message'] ?? '', false, 300);
        $messageMs = Sanitizer::cleanText($body['messageMs'] ?? '', false, 300);
        $this->db->beginTransaction();
        try {
            // Serialise windows per feature so two administrators cannot create overlapping ones.
            $this->db->prepare('INSERT IGNORE INTO feature_controls (feature_key, version) VALUES (?, 0)')->execute([$key]);
            $this->db->prepare('SELECT feature_key FROM feature_controls WHERE feature_key=? FOR UPDATE')->execute([$key]);
            $overlap = $this->db->prepare('SELECT COUNT(*) FROM feature_downtimes WHERE feature_key=? AND cancelled_at IS NULL
                AND (ends_at IS NULL OR ends_at > ?) AND (? IS NULL OR starts_at < ?)');
            $overlap->execute([$key, $start, $end, $end]);
            if ((int) $overlap->fetchColumn() > 0) throw new \DomainException('This overlaps another downtime for the same feature. Change or end that one first.');
            $this->db->prepare('INSERT INTO feature_downtimes (feature_key, starts_at, ends_at, message, message_ms, created_by) VALUES (?,?,?,?,?,?)')
                ->execute([$key, $start, $end, $message, $messageMs, $adminId]);
            $id = (int) $this->db->lastInsertId();
            (new AuditLogger($this->db))->log('admin.feature_downtime_scheduled', 'feature', $key, ['window'=>$id, 'starts'=>$start, 'ends'=>$end, 'message'=>$message ?: null, 'message (Malay)'=>$messageMs ?: null], 'admin', $adminId);
            $this->db->commit(); $this->cache = null;
        } catch (\Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        (new RealtimeEvents($this->db))->publish('features', 'users');
        return $id;
    }

    /** End a running window now, or cancel one that has not started. */
    public function endDowntime(int $id, int $adminId): string
    {
        $read = $this->db->prepare('SELECT * FROM feature_downtimes WHERE id=?');
        $read->execute([$id]);
        $window = $read->fetch();
        if (!$window || $window['cancelled_at'] !== null || ($window['ends_at'] !== null && strtotime($window['ends_at'].' UTC') <= time())) throw new ConcurrentUpdate('This downtime has already ended or was cancelled.');
        $started = strtotime($window['starts_at'].' UTC') <= time();
        $update = $started
            ? $this->db->prepare('UPDATE feature_downtimes SET ends_at=UTC_TIMESTAMP() WHERE id=? AND cancelled_at IS NULL AND (ends_at IS NULL OR ends_at > UTC_TIMESTAMP())')
            : $this->db->prepare('UPDATE feature_downtimes SET cancelled_at=UTC_TIMESTAMP(), cancelled_by='.(int) $adminId.' WHERE id=? AND cancelled_at IS NULL');
        $update->execute([$id]);
        if ($update->rowCount() !== 1) throw new ConcurrentUpdate('This downtime has already ended or was cancelled.');
        (new AuditLogger($this->db))->log($started ? 'admin.feature_downtime_ended' : 'admin.feature_downtime_cancelled', 'feature', $window['feature_key'], ['window'=>$id, 'starts'=>$window['starts_at'], 'ends'=>$window['ends_at']], 'admin', $adminId);
        $this->cache = null;
        (new RealtimeEvents($this->db))->publish('features', 'users');
        return $started ? 'ended' : 'cancelled';
    }

    /** Windows for one feature: running and upcoming first, then the 20 most recent past ones. */
    public function downtimes(string $key): array
    {
        if (!isset(self::FEATURES[$key])) throw new \DomainException('Unknown feature.');
        $select = "SELECT d.*, CONCAT(a.first_name,' ',a.last_name) AS created_by_name FROM feature_downtimes d LEFT JOIN admins a ON a.id=d.created_by WHERE d.feature_key=?";
        $current = $this->db->prepare("$select AND d.cancelled_at IS NULL AND (d.ends_at IS NULL OR d.ends_at > UTC_TIMESTAMP()) ORDER BY d.starts_at");
        $current->execute([$key]);
        $past = $this->db->prepare("$select AND (d.cancelled_at IS NOT NULL OR d.ends_at <= UTC_TIMESTAMP()) ORDER BY COALESCE(d.cancelled_at, d.ends_at) DESC LIMIT 20");
        $past->execute([$key]);
        $present = static function (array $row): array {
            $state = $row['cancelled_at'] !== null ? 'cancelled' : ($row['ends_at'] !== null && strtotime($row['ends_at'].' UTC') <= time() ? 'ended' : (strtotime($row['starts_at'].' UTC') <= time() ? 'active' : 'scheduled'));
            return [...self::window($row), 'state'=>$state, 'createdBy'=>$row['created_by_name'], 'cancelledAt'=>$row['cancelled_at']];
        };
        return ['current'=>array_map($present, $current->fetchAll()), 'past'=>array_map($present, $past->fetchAll())];
    }

    private static function window(array $row): array
    {
        return ['id'=>$row['id'] === null ? null : (int) $row['id'], 'startsAt'=>$row['starts_at'], 'endsAt'=>$row['ends_at'], 'message'=>$row['message'] ?? '', 'messageMs'=>$row['message_ms'] ?? ''];
    }

    public static function forRoute(string $path, string $method): array
    {
        if ($path==='/api/feedback' || $path==='/feedback') return ['feedback'];
        if ($path === '/api/auth/register' || $path === '/register') return ['registration'];
        if (in_array($path, ['/api/auth/google','/api/auth/google/config'], true)) return ['google_login'];
        if (str_starts_with($path, '/api/support') || $path === '/support') return ['support'];
        if (str_starts_with($path, '/api/cover-letters') || $path === '/cover-letters') {
            return ['cover_letters', ...(str_ends_with($path, '/ai-suggest') ? ['ai_cover_letter'] : []), ...(str_ends_with($path, '/pdf') ? ['pdf_download'] : []), ...(str_ends_with($path, '/preview')||str_ends_with($path, '/document') ? ['document_preview'] : [])];
        }
        if (str_ends_with($path, '/ai-assist')) return ['ai_assist'];
        if (str_ends_with($path, '/ai-suggest')) return ['ai_refine'];
        if (str_ends_with($path, '/ats-review') && $method === 'POST') return ['ai_review'];
        if (str_starts_with($path, '/api/templates') || $path === '/templates') return ['templates'];
        if (preg_match('#^/api/pdf/\d+/generate$#', $path)) return ['pdf_download'];
        if (str_starts_with($path, '/api/pdf/')) return ['document_preview'];
        if (preg_match('#^/api/resume/\d+/photo$#', $path) && $method === 'POST') return ['resume_editor','photo_upload'];
        if (preg_match('#^/api/resume/\d+/(section|photo)$#', $path) && $method !== 'GET') return ['resume_editor'];
        if ($path === '/api/dashboard' && $method === 'POST') return ['resume_create'];
        if (preg_match('#^/api/dashboard/\d+/title$#', $path) && $method === 'PATCH') return ['resume_rename'];
        if ($path === '/builder') return ['resume_editor'];
        if ($path === '/api/profile' && $method === 'PATCH') return ['profile_edit'];
        if ($path === '/api/profile/email' && $method === 'PUT') return ['profile_email'];
        if ($path === '/api/profile/password' && $method === 'PUT') return ['profile_password'];
        if (str_starts_with($path, '/api/profile/sessions') && $method !== 'GET') return ['session_controls'];
        if ($path === '/api/profile/account' && $method === 'DELETE') return ['self_delete'];
        return [];
    }
}
