<?php
declare(strict_types=1);

namespace ReGen;

use PDO;
use PDOException;

/**
 * The welcome flow: terms, admin-managed questions, then the free package claim while one is available.
 * Stages are worked out from stored records and the live catalogue on every request, never assumed.
 */
final class Onboarding
{
    public const DESTINATIONS = ['resume' => '/builder', 'cover_letter' => '/cover-letters', 'templates' => '/templates', 'overview' => '/dashboard'];
    public const DETAIL_MAX = 160;
    private const LABEL_MAX = 200;
    private const OPTIONS_MAX = 30;
    private const QUESTIONS_MAX = 12;
    /** Candidate pages that stay open while the flow is unfinished: account control, help and payment results. */
    private const OPEN_PAGES = ['/welcome', '/profile', '/support', '/store/payments', '/payments/result'];
    private const CLAIM_PAGES = ['/store', '/store/checkout', '/store/activity'];
    /** Product APIs that wait for the flow to finish. Account, store, support and notification APIs stay open. */
    private const HELD_API = '#^/api/(?:(?:dashboard|resume|cover-letters|pdf|templates|ai)(?:/|$)|mochi/(?!status$))#';

    public function __construct(private readonly PDO $db) {}

    public static function holdsPage(string $stage, string $path): bool
    {
        if (in_array($path, self::OPEN_PAGES, true)) return false;
        return !($stage === 'claim' && in_array($path, self::CLAIM_PAGES, true));
    }

    public static function holdsApi(string $path): bool
    {
        return preg_match(self::HELD_API, $path) === 1;
    }

    /** The stage that still holds this account, or null. Fails open if migration 044 is missing. */
    public function gate(int $userId): ?string
    {
        try {
            $stage = $this->stage($userId);
        } catch (PDOException $error) {
            error_log('[Onboarding] Stage lookup failed; apply migration 044. ' . $error->getCode());
            return null;
        }
        return in_array($stage, ['off', 'done'], true) ? null : $stage;
    }

    /** off | terms | questions | claim | done. Finishes the record when nothing is left to ask. */
    public function stage(int $userId): string
    {
        $record = $this->record($userId);
        if (!empty($record['completed_at'])) return 'done';
        if (!$this->applies($userId, $this->settings())) return 'off';
        if (!(new TermsConsent($this->db))->accepted($userId)) return 'terms';
        $answers = $this->answers($userId);
        foreach ($this->questions(true) as $question) {
            if (!isset($answers[$question['id']])) return 'questions';
        }
        $this->touch($userId, 'answered_at=COALESCE(answered_at,UTC_TIMESTAMP())');
        if ($this->hasClaimed($userId)) return $this->complete($userId, 'claimed');
        $offer = $this->claimableOffer($userId);
        if ($offer === null) return $this->complete($userId, 'no_offer');
        $this->db->prepare('UPDATE user_onboarding SET offered_at=COALESCE(offered_at,UTC_TIMESTAMP()),offered_package_id=? WHERE user_id=?')
            ->execute([$offer['id'], $userId]);
        return 'claim';
    }

    /** Everything the candidate screens need. */
    public function view(int $userId, string $language): array
    {
        $stage = $this->stage($userId);
        $record = $this->record($userId);
        $settings = $this->settings();
        $answers = $this->answers($userId);
        $questions = $this->questions(true);
        $goal = $this->goal($questions, $answers, $language);
        $offer = null;
        $claimed = $this->hasClaimed($userId);
        // The offer also feeds the Overview reminder after the flow ends without a claim.
        if (!$claimed && $stage !== 'off' && $settings['enabled']) $offer = $this->claimableOffer($userId);
        $suggestion = null;
        if ($stage === 'done' && $goal && $goal['destination'] !== 'overview' && empty($record['suggestion_dismissed_at'])
            && in_array($record['outcome'] ?? '', ['claimed', 'declined'], true)) {
            $suggestion = ['label' => $goal['label'], 'url' => self::DESTINATIONS[$goal['destination']]];
        }
        // Someone who saw the claim step finishes on Overview; everyone else goes straight to what they chose.
        $redirect = $stage !== 'done' ? null
            : (!empty($record['offered_at']) ? '/dashboard' : self::DESTINATIONS[$goal['destination'] ?? 'overview']);
        return [
            'stage' => $stage,
            'termsAccepted' => (new TermsConsent($this->db))->accepted($userId),
            'questions' => array_map(static fn(array $question): array => [
                'id' => $question['id'],
                'title' => $question[$language === 'ms' ? 'titleMs' : 'titleEn'],
                'options' => array_values(array_map(static fn(array $option): array => [
                    'key' => $option['key'], 'label' => $option[$language === 'ms' ? 'ms' : 'en'], 'detail' => $option['detail'],
                ], array_filter($question['options'], static fn(array $option): bool => $option['active']))),
            ], $questions),
            'answers' => (object) array_map(static fn(array $answer): array => ['option' => $answer['option_key'], 'detail' => $answer['detail']], $answers),
            'offer' => $offer === null ? null : $this->presentOffer($offer),
            'claimRequired' => $settings['requireClaim'],
            'outcome' => $record['outcome'] ?? null,
            'redirect' => $redirect,
            'suggestion' => $suggestion,
        ];
    }

    public function answer(int $userId, int $questionId, string $optionKey, string $detail): void
    {
        $stage = $this->stage($userId);
        if ($stage === 'terms') throw new \DomainException('Accept the Terms of Use and Privacy Notice first.');
        if (!in_array($stage, ['questions', 'claim'], true)) throw new ConcurrentUpdate('Your welcome steps are already finished.');
        $question = null;
        foreach ($this->questions(true) as $candidate) {
            if ($candidate['id'] === $questionId) $question = $candidate;
        }
        if ($question === null) throw new ConcurrentUpdate('This question changed. Reload the page.');
        $option = null;
        foreach ($question['options'] as $candidate) {
            if ($candidate['active'] && $candidate['key'] === $optionKey) $option = $candidate;
        }
        if ($option === null) throw new \DomainException('Choose one of the listed answers.');
        $detail = $option['detail'] ? Sanitizer::cleanText($detail, false, self::DETAIL_MAX) : '';
        $this->start($userId);
        $this->db->prepare('INSERT INTO user_onboarding_answers (user_id,question_id,option_key,option_label,detail) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE option_key=VALUES(option_key),option_label=VALUES(option_label),detail=VALUES(detail),answered_at=UTC_TIMESTAMP()')
            ->execute([$userId, $questionId, $optionKey, $option['en'], $detail]);
    }

    /** "Not now": only when an administrator has made the claim optional. */
    public function decline(int $userId): void
    {
        if ($this->settings()['requireClaim']) throw new \DomainException('Claim the free package to finish setting up your account.');
        if ($this->stage($userId) === 'claim') $this->complete($userId, 'declined');
    }

    /** Called after a successful claim so the record finishes at the moment it happens. */
    public function claimCompleted(int $userId): void
    {
        try {
            $record = $this->record($userId);
            if ($record && empty($record['completed_at']) && !empty($record['answered_at'])) $this->complete($userId, 'claimed');
        } catch (PDOException $error) {
            error_log('[Onboarding] Could not record the claim. ' . $error->getCode());
        }
    }

    public function dismissSuggestion(int $userId): void
    {
        $this->db->prepare('UPDATE user_onboarding SET suggestion_dismissed_at=UTC_TIMESTAMP() WHERE user_id=?')->execute([$userId]);
    }

    /** The first free package this account can claim right now, from the live catalogue. */
    public function claimableOffer(int $userId): ?array
    {
        if (!(new TokenStore($this->db))->policy()['enabled'] || $this->hasClaimed($userId)) return null;
        $rows = $this->db->query('SELECT p.*,(SELECT COUNT(*) FROM package_claims c WHERE c.package_id=p.id) AS claim_count
            FROM token_packages p WHERE p.claim_enabled=1 AND p.active=1 ORDER BY p.highlighted DESC,(p.card_layout=\'hero\') DESC,p.sort_order,p.id')->fetchAll();
        foreach ($rows as $row) {
            if (PackageClaims::state($row, (int) $row['claim_count'])['state'] === 'available') return $row;
        }
        return null;
    }

    public function hasClaimed(int $userId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM package_claims WHERE user_id=? LIMIT 1');
        $statement->execute([$userId]);
        return $statement->fetchColumn() !== false;
    }

    /** K-Store pages offers per layout, 12 at a time, so the link names the page holding this package. */
    private function presentOffer(array $package): array
    {
        $layout = $package['card_layout'] === 'row' ? 'row' : 'hero';
        $statement = $this->db->prepare('SELECT COUNT(*) FROM token_packages WHERE active=1 AND card_layout=? AND (sort_order<? OR (sort_order=? AND id<?))');
        $statement->execute([$layout, $package['sort_order'], $package['sort_order'], $package['id']]);
        $page = intdiv((int) $statement->fetchColumn(), 12) + 1;
        return ['id' => (int) $package['id'], 'name' => (string) $package['name'], 'description' => (string) $package['description'],
            'url' => '/store?claim=' . (int) $package['id'] . '&layout=' . $layout . '&page=' . $page . '#package-offer-' . (int) $package['id']];
    }

    /** @return array{enabled:bool,audience:string,since:?string,requireClaim:bool,version:int} */
    public function settings(): array
    {
        $value = $this->db->query("SELECT payload FROM operations_settings WHERE setting_key='onboarding'")->fetchColumn();
        return array_replace(['enabled' => true, 'audience' => 'all', 'since' => null, 'requireClaim' => true, 'version' => 0],
            json_decode((string) ($value ?: '{}'), true) ?: []);
    }

    public function saveSettings(array $body, int $adminId): void
    {
        if (!is_bool($body['enabled'] ?? null) || !is_bool($body['requireClaim'] ?? null) || !in_array($body['audience'] ?? null, ['all', 'new'], true)) {
            throw new \DomainException('Choose valid onboarding settings.');
        }
        $this->transaction(function () use ($body, $adminId): void {
            $this->db->prepare("INSERT INTO operations_settings (setting_key,payload,updated_by) VALUES ('onboarding','{}',?) ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key)")->execute([$adminId]);
            $this->db->query("SELECT setting_key FROM operations_settings WHERE setting_key='onboarding' FOR UPDATE")->fetchColumn();
            $current = $this->settings();
            if ((int) $current['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('Onboarding settings changed. Reload before saving.');
            $data = ['enabled' => $body['enabled'], 'requireClaim' => $body['requireClaim'], 'audience' => $body['audience'],
                // "New accounts" starts counting when it is first chosen, and keeps that date.
                'since' => $body['audience'] === 'new' ? ($current['audience'] === 'new' && $current['since'] ? $current['since'] : gmdate('Y-m-d H:i:s')) : null,
                'version' => (int) $current['version'] + 1];
            $this->db->prepare("UPDATE operations_settings SET payload=?,updated_by=?,updated_at=UTC_TIMESTAMP() WHERE setting_key='onboarding'")
                ->execute([json_encode($data, JSON_THROW_ON_ERROR), $adminId]);
            (new AuditLogger($this->db))->log('admin.onboarding_settings_updated', 'settings', 'onboarding', ['before' => $current, 'after' => $data], 'admin', $adminId);
        });
    }

    /** @return list<array> in display order */
    public function questions(bool $activeOnly = false): array
    {
        $rows = $this->db->query('SELECT * FROM onboarding_questions' . ($activeOnly ? ' WHERE active=1' : '') . ' ORDER BY sort_order,id')->fetchAll();
        $questions = array_map(static fn(array $row): array => [
            'id' => (int) $row['id'], 'key' => $row['question_key'], 'kind' => $row['kind'],
            'titleEn' => $row['title_en'], 'titleMs' => $row['title_ms'],
            'options' => json_decode((string) $row['options'], true) ?: [],
            'active' => (bool) $row['active'], 'sortOrder' => (int) $row['sort_order'], 'version' => (int) $row['version'],
        ], $rows);
        // A question with every answer hidden cannot be asked.
        return $activeOnly ? array_values(array_filter($questions, static fn(array $q): bool => in_array(true, array_column($q['options'], 'active'), true))) : $questions;
    }

    /** Creates or updates a question. Existing answer keys can be hidden but never removed, so past answers keep their meaning. */
    public function saveQuestion(?int $id, array $body, int $adminId): int
    {
        $titleEn = Sanitizer::cleanText($body['titleEn'] ?? '', false, self::LABEL_MAX);
        $titleMs = Sanitizer::cleanText($body['titleMs'] ?? '', false, self::LABEL_MAX);
        $options = $body['options'] ?? null;
        if ($titleEn === '' || $titleMs === '') throw new \DomainException('Write the question in English and Bahasa Melayu.');
        if (!is_bool($body['active'] ?? null)) throw new \DomainException('Choose whether the question is shown.');
        if (!is_array($options) || !array_is_list($options) || count($options) < 2 || count($options) > self::OPTIONS_MAX) {
            throw new \DomainException('Add between 2 and ' . self::OPTIONS_MAX . ' answers.');
        }
        return $this->transaction(function () use ($id, $body, $adminId, $titleEn, $titleMs, $options): int {
            $current = null;
            if ($id !== null) {
                $read = $this->db->prepare('SELECT * FROM onboarding_questions WHERE id=? FOR UPDATE');
                $read->execute([$id]);
                $current = $read->fetch() ?: throw new \OutOfBoundsException('Question not found.');
                if ((int) $current['version'] !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('This question changed. Reopen it before saving.');
            } elseif ((int) $this->db->query('SELECT COUNT(*) FROM onboarding_questions')->fetchColumn() >= self::QUESTIONS_MAX) {
                throw new \DomainException('Hide or edit an existing question; the limit is ' . self::QUESTIONS_MAX . '.');
            }
            $kind = $current['kind'] ?? 'choice';
            $known = array_column(json_decode((string) ($current['options'] ?? '[]'), true) ?: [], 'key');
            $clean = [];
            foreach ($options as $option) {
                if (!is_array($option)) throw new \DomainException('Check each answer.');
                $en = Sanitizer::cleanText($option['en'] ?? '', false, self::LABEL_MAX);
                $ms = Sanitizer::cleanText($option['ms'] ?? '', false, self::LABEL_MAX);
                if ($en === '' || $ms === '') throw new \DomainException('Write every answer in English and Bahasa Melayu.');
                $key = is_string($option['key'] ?? null) && $option['key'] !== '' ? $option['key'] : 'a_' . bin2hex(random_bytes(5));
                if (!in_array($key, $known, true) && !str_starts_with($key, 'a_')) $key = 'a_' . bin2hex(random_bytes(5));
                if (!preg_match('/^[a-z0-9_]{1,40}$/D', $key) || isset($clean[$key])) throw new \DomainException('Answers must be unique.');
                $destination = null;
                if ($kind === 'goal') {
                    $destination = $option['destination'] ?? null;
                    if (!is_string($destination) || !isset(self::DESTINATIONS[$destination])) throw new \DomainException('Choose where each answer leads.');
                }
                $clean[$key] = ['key' => $key, 'en' => $en, 'ms' => $ms, 'active' => ($option['active'] ?? true) === true,
                    'detail' => ($option['detail'] ?? false) === true, 'destination' => $destination];
            }
            if (array_diff($known, array_keys($clean))) throw new \DomainException('Hide an existing answer instead of removing it.');
            if (count(array_filter(array_column($clean, 'active'))) < 2) throw new \DomainException('Keep at least 2 answers visible.');
            $json = json_encode(array_values($clean), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if ($id === null) {
                $order = (int) $this->db->query('SELECT COALESCE(MAX(sort_order),0)+10 FROM onboarding_questions')->fetchColumn();
                $this->db->prepare('INSERT INTO onboarding_questions (question_key,title_en,title_ms,options,sort_order,active,updated_by) VALUES (?,?,?,?,?,?,?)')
                    ->execute(['q_' . bin2hex(random_bytes(8)), $titleEn, $titleMs, $json, $order, (int) $body['active'], $adminId]);
                $id = (int) $this->db->lastInsertId();
            } else {
                $this->db->prepare('UPDATE onboarding_questions SET title_en=?,title_ms=?,options=?,active=?,updated_by=?,updated_at=UTC_TIMESTAMP(),version=version+1 WHERE id=?')
                    ->execute([$titleEn, $titleMs, $json, (int) $body['active'], $adminId, $id]);
            }
            (new AuditLogger($this->db))->log('admin.onboarding_question_saved', 'onboarding_question', $id,
                ['title' => $titleEn, 'shown' => $body['active'], 'created' => $current === null,
                    'answers' => implode('; ', array_map(static fn(array $o): string => $o['en'] . ($o['active'] ? '' : ' (hidden)'), $clean))], 'admin', $adminId);
            return $id;
        });
    }

    /** @param list<int> $ids every question id, in the new order */
    public function reorder(mixed $ids, int $adminId): void
    {
        $this->transaction(function () use ($ids, $adminId): void {
            $existing = array_map('intval', $this->db->query('SELECT id FROM onboarding_questions FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
            if (!is_array($ids) || count(array_filter($ids, 'is_int')) !== count($ids) || count($ids) !== count($existing)
                || array_diff($existing, $ids)) throw new ConcurrentUpdate('The questions changed. Reload before reordering.');
            $update = $this->db->prepare('UPDATE onboarding_questions SET sort_order=? WHERE id=?');
            foreach (array_values($ids) as $index => $id) $update->execute([($index + 1) * 10, $id]);
            (new AuditLogger($this->db))->log('admin.onboarding_reordered', 'settings', 'onboarding', ['order' => $ids], 'admin', $adminId);
        });
    }

    /** Totals for accounts that started the flow in the last $days days (0 = all time). */
    public function totals(int $days): array
    {
        $since = $days > 0 ? ' AND o.started_at>=UTC_TIMESTAMP()-INTERVAL ' . $days . ' DAY' : '';
        $funnel = $this->db->query("SELECT COUNT(*) AS started,COUNT(o.answered_at) AS answered,COUNT(o.offered_at) AS offered,
            COALESCE(SUM(o.outcome='claimed'),0) AS claimed,COALESCE(SUM(o.outcome='no_offer'),0) AS noOffer,COALESCE(SUM(o.outcome='declined'),0) AS declined,
            COALESCE(SUM(o.completed_at IS NULL AND o.answered_at IS NULL),0) AS answering,
            COALESCE(SUM(o.completed_at IS NULL AND o.answered_at IS NOT NULL),0) AS waiting
            FROM user_onboarding o WHERE 1=1" . $since)->fetch();
        $counts = [];
        $rows = $this->db->query('SELECT a.question_id,a.option_key,COUNT(*) AS people,
            SUM(EXISTS(SELECT 1 FROM package_claims c WHERE c.user_id=a.user_id)) AS claimed
            FROM user_onboarding_answers a JOIN user_onboarding o ON o.user_id=a.user_id WHERE 1=1' . $since . ' GROUP BY a.question_id,a.option_key')->fetchAll();
        foreach ($rows as $row) $counts[(int) $row['question_id']][$row['option_key']] = [(int) $row['people'], (int) $row['claimed']];
        $questions = [];
        foreach ($this->questions() as $question) {
            $answers = [];
            foreach ($question['options'] as $option) {
                [$people, $claimed] = $counts[$question['id']][$option['key']] ?? [0, 0];
                if ($people || $option['active']) $answers[] = ['en' => $option['en'], 'ms' => $option['ms'], 'people' => $people, 'claimed' => $claimed];
            }
            usort($answers, static fn(array $a, array $b): int => $b['people'] <=> $a['people']);
            $questions[] = ['id' => $question['id'], 'titleEn' => $question['titleEn'], 'titleMs' => $question['titleMs'], 'active' => $question['active'], 'answers' => $answers];
        }
        $details = $this->db->query("SELECT a.user_id,a.detail,a.answered_at,q.title_en,q.title_ms FROM user_onboarding_answers a
            JOIN onboarding_questions q ON q.id=a.question_id JOIN user_onboarding o ON o.user_id=a.user_id
            WHERE a.detail<>''" . $since . ' ORDER BY a.answered_at DESC LIMIT 20')->fetchAll();
        $neverClaimed = (int) $this->db->query("SELECT COUNT(*) FROM users u WHERE u.email_verified_at IS NOT NULL AND u.account_status='active'
            AND NOT EXISTS(SELECT 1 FROM package_claims c WHERE c.user_id=u.id)")->fetchColumn();
        return ['funnel' => array_map('intval', $funnel), 'questions' => $questions, 'details' => $details, 'neverClaimed' => $neverClaimed];
    }

    /** Accounts that opened the flow, newest first. */
    public function responses(int $page, string $status, string $search): array
    {
        $page = max(1, min(10000, $page));
        $where = ' WHERE 1=1' . match ($status) {
            'answering' => ' AND o.completed_at IS NULL AND o.answered_at IS NULL',
            'waiting' => ' AND o.completed_at IS NULL AND o.answered_at IS NOT NULL',
            'claimed', 'no_offer', 'declined' => " AND o.outcome='" . $status . "'",
            default => '',
        };
        $values = [];
        if ($search !== '') {
            $where .= " AND (u.email LIKE ? OR CONCAT(u.first_name,' ',u.last_name) LIKE ?)";
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $values = [$like, $like];
        }
        $count = $this->db->prepare('SELECT COUNT(*) FROM user_onboarding o JOIN users u ON u.id=o.user_id' . $where);
        $count->execute($values);
        $query = $this->db->prepare('SELECT o.user_id,u.first_name,u.last_name,u.email,o.started_at,o.answered_at,o.completed_at,o.outcome
            FROM user_onboarding o JOIN users u ON u.id=o.user_id' . $where . ' ORDER BY o.started_at DESC,o.user_id DESC LIMIT 20 OFFSET ' . (($page - 1) * 20));
        $query->execute($values);
        $items = $query->fetchAll();
        $answers = [];
        if ($items) {
            $ids = implode(',', array_map(static fn(array $row): int => (int) $row['user_id'], $items));
            foreach ($this->db->query('SELECT a.user_id,a.option_label,a.detail,q.question_key FROM user_onboarding_answers a
                JOIN onboarding_questions q ON q.id=a.question_id WHERE a.user_id IN (' . $ids . ') ORDER BY q.sort_order,q.id')->fetchAll() as $row) {
                $answers[(int) $row['user_id']][] = $row['option_label'] . ($row['detail'] !== '' ? ': ' . $row['detail'] : '');
            }
        }
        return ['items' => array_map(static fn(array $row): array => [
            'userId' => (int) $row['user_id'], 'name' => trim($row['first_name'] . ' ' . $row['last_name']), 'email' => $row['email'],
            'startedAt' => $row['started_at'], 'status' => self::status($row), 'answers' => $answers[(int) $row['user_id']] ?? [],
        ], $items), 'total' => (int) $count->fetchColumn(), 'page' => $page, 'pageSize' => 20];
    }

    /** One account's progress and answers, for its admin profile and data export. */
    public function forUser(int $userId): array
    {
        $record = $this->record($userId);
        $query = $this->db->prepare('SELECT q.title_en AS titleEn,q.title_ms AS titleMs,a.option_label AS answer,a.detail,a.answered_at AS answeredAt
            FROM user_onboarding_answers a JOIN onboarding_questions q ON q.id=a.question_id WHERE a.user_id=? ORDER BY q.sort_order,q.id');
        $query->execute([$userId]);
        return ['status' => $record ? self::status($record) : 'not_started', 'startedAt' => $record['started_at'] ?? null,
            'completedAt' => $record['completed_at'] ?? null, 'claimed' => $this->hasClaimed($userId), 'answers' => $query->fetchAll()];
    }

    private static function status(array $record): string
    {
        return $record['outcome'] ?? (empty($record['answered_at']) ? 'answering' : 'waiting');
    }

    /** Creates the progress row the first time an account opens the welcome page. */
    public function start(int $userId): void
    {
        $this->db->prepare('INSERT IGNORE INTO user_onboarding (user_id) VALUES (?)')->execute([$userId]);
    }

    private function applies(int $userId, array $settings): bool
    {
        if (!$settings['enabled']) return false;
        if ($settings['audience'] !== 'new' || !$settings['since']) return true;
        $statement = $this->db->prepare('SELECT 1 FROM users WHERE id=? AND created_at>=?');
        $statement->execute([$userId, $settings['since']]);
        return $statement->fetchColumn() !== false;
    }

    private function record(int $userId): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM user_onboarding WHERE user_id=?');
        $statement->execute([$userId]);
        return $statement->fetch() ?: null;
    }

    private function touch(int $userId, string $assignment): void
    {
        $this->start($userId);
        $this->db->prepare('UPDATE user_onboarding SET ' . $assignment . ' WHERE user_id=?')->execute([$userId]);
    }

    private function complete(int $userId, string $outcome): string
    {
        $this->db->prepare('UPDATE user_onboarding SET completed_at=UTC_TIMESTAMP(),outcome=? WHERE user_id=? AND completed_at IS NULL')->execute([$outcome, $userId]);
        return 'done';
    }

    /** @return array<int,array> keyed by question id */
    private function answers(int $userId): array
    {
        $statement = $this->db->prepare('SELECT question_id,option_key,detail FROM user_onboarding_answers WHERE user_id=?');
        $statement->execute([$userId]);
        $answers = [];
        foreach ($statement->fetchAll() as $row) $answers[(int) $row['question_id']] = $row;
        return $answers;
    }

    /** What the account chose on the goal question, if it is asked. */
    private function goal(array $questions, array $answers, string $language): ?array
    {
        foreach ($questions as $question) {
            if ($question['kind'] !== 'goal' || !isset($answers[$question['id']])) continue;
            foreach ($question['options'] as $option) {
                if ($option['key'] === $answers[$question['id']]['option_key']) {
                    return ['label' => $option[$language === 'ms' ? 'ms' : 'en'], 'destination' => $option['destination'] ?: 'overview'];
                }
            }
        }
        return null;
    }

    private function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
}
