<?php
declare(strict_types=1);
namespace ReGen;

use PDO;

/**
 * Editable email wording in English and Malay (admin v3, phase A7).
 *
 * Administrators change text only: subject, opening, section heading, details and button label. The layout,
 * links and footer stay in code, and every value is escaped when the email is built, so wording cannot inject HTML.
 * Variables are written as {name}; only the variables listed for a template are allowed.
 */
final class EmailTemplates
{
    public const LOCALES = ['en', 'ms'];
    public const FIELDS = ['subject', 'intro', 'heading', 'detail', 'action'];
    private const LIMITS = ['subject' => 200, 'intro' => 3000, 'heading' => 120, 'detail' => 3000, 'action' => 60];

    /**
     * key => [name, audience, variables, required variables per field, fields shown (others fixed), defaults [en, ms]].
     * Audience decides the footer: 'transactional' (support link) or 'optional' (support and email preferences).
     */
    private const CATALOGUE = [
        'verify_email' => ['Verify email address', 'transactional', ['firstName', 'minutes'], [], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['Verify your Kerjayaku account', "Hi {firstName},\n\nConfirm this email address to use it with your Kerjayaku account.", 'About this verification link', 'The link expires in {minutes} minutes and works once. If you weren’t expecting this email, you can ignore it.', 'Verify email'],
            'ms' => ['Sahkan akaun Kerjayaku anda', "Hai {firstName},\n\nSahkan alamat e-mel ini untuk menggunakannya dengan akaun Kerjayaku anda.", 'Tentang pautan pengesahan ini', 'Pautan ini tamat dalam {minutes} minit dan hanya boleh digunakan sekali. Jika anda tidak menjangkakan e-mel ini, abaikan sahaja.', 'Sahkan e-mel'],
        ]],
        'password_reset' => ['Password reset', 'transactional', ['minutes'], [], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['Reset your Kerjayaku password', 'A password reset was requested for your Kerjayaku account.', 'About this reset link', "The link expires in {minutes} minutes and works once.\n\nIf you weren’t expecting this email, you can ignore it. Your current password stays active until you choose a new one.", 'Choose a new password'],
            'ms' => ['Tetapkan semula kata laluan Kerjayaku anda', 'Permintaan untuk menetapkan semula kata laluan akaun Kerjayaku anda telah dibuat.', 'Tentang pautan ini', "Pautan ini tamat dalam {minutes} minit dan hanya boleh digunakan sekali.\n\nJika anda tidak menjangkakan e-mel ini, abaikan sahaja. Kata laluan semasa anda kekal aktif sehingga anda memilih yang baharu.", 'Pilih kata laluan baharu'],
        ]],
        'welcome' => ['Welcome', 'transactional', ['firstName'], [], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['Welcome to Kerjayaku', 'Your Kerjayaku workspace is ready. Start with a resume you can update as you go.', 'Start your first resume', "Ready for your next application? Start with one project, internship or role you’re proud of. Add it to your resume and choose a layout that fits.\n\nYou can start from your phone, come back to edit, or ask Mochi what to work on next.", 'Open Resume Studio'],
            'ms' => ['Selamat datang ke Kerjayaku', 'Ruang kerja Kerjayaku anda sudah sedia. Mulakan dengan resume yang boleh anda kemas kini dari semasa ke semasa.', 'Mulakan resume pertama anda', "Bersedia untuk permohonan seterusnya? Mulakan dengan satu projek, latihan industri atau jawatan yang anda banggakan. Tambahkannya pada resume anda dan pilih reka letak yang sesuai.\n\nAnda boleh bermula dari telefon, kembali untuk menyunting, atau tanya Mochi apa yang perlu dibuat seterusnya.", 'Buka Resume Studio'],
        ]],
        'payment_receipt' => ['Payment receipt', 'transactional', ['package'], [], ['subject', 'intro', 'action', 'heading'], [
            'en' => ['Your Kerjayaku payment receipt', 'Your payment is confirmed and your Kerjayaku package is ready.', 'Order summary', '', 'View payment'],
            'ms' => ['Resit pembayaran Kerjayaku anda', 'Pembayaran anda telah disahkan dan pakej Kerjayaku anda sudah sedia.', 'Ringkasan pesanan', '', 'Lihat pembayaran'],
        ]],
        'announcement' => ['Announcement', 'optional', ['title', 'message'], ['subject' => ['title'], 'detail' => ['message']], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['{title}', '', 'Announcement details', '{message}', 'View announcement'],
            'ms' => ['{title}', '', 'Butiran pengumuman', '{message}', 'Lihat pengumuman'],
        ]],
        'support_update' => ['Support update', 'optional', ['title', 'message'], ['subject' => ['title'], 'detail' => ['message']], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['{title}', '', 'Support update', '{message}', 'View support ticket'],
            'ms' => ['{title}', '', 'Kemas kini bantuan', '{message}', 'Lihat tiket bantuan'],
        ]],
        'security_alert' => ['Security notice', 'optional', ['title', 'message'], ['subject' => ['title'], 'detail' => ['message']], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['{title}', '', 'Security details', '{message}', 'View notifications'],
            'ms' => ['{title}', '', 'Butiran keselamatan', '{message}', 'Lihat pemberitahuan'],
        ]],
        'account_update' => ['Account update', 'optional', ['title', 'message'], ['subject' => ['title'], 'detail' => ['message']], ['subject', 'intro', 'action', 'heading', 'detail'], [
            'en' => ['{title}', '', 'Account update', '{message}', 'View notifications'],
            'ms' => ['{title}', '', 'Kemas kini akaun', '{message}', 'Lihat pemberitahuan'],
        ]],
        'email_test' => ['Delivery test', 'admin', [], [], ['subject', 'intro', 'heading', 'detail'], [
            'en' => ['Kerjayaku email delivery test', 'Kerjayaku sent this test using the mail settings configured in Administration.', 'What this confirms', 'If you’re reading this in your inbox, the test reached this address. No action is required.', ''],
            'ms' => ['Ujian penghantaran e-mel Kerjayaku', 'Kerjayaku menghantar ujian ini menggunakan tetapan e-mel dalam Pentadbiran.', 'Apa yang disahkan', 'Jika anda membaca ini dalam peti masuk, ujian telah sampai ke alamat ini. Tiada tindakan diperlukan.', ''],
        ]],
    ];

    /** Example values for previews and test sends. Never real account data. */
    public const SAMPLES = ['firstName' => 'Aina', 'minutes' => '60', 'package' => 'Interview sprint',
        'title' => 'Your weekly career tips', 'message' => "Three short ideas to make your resume stronger this week.\n\nOpen Kerjayaku to read them."];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $overrides = null;

    public function __construct(private readonly ?PDO $db = null) {}

    public static function exists(string $key): bool
    {
        return isset(self::CATALOGUE[$key]);
    }

    public static function audience(string $key): string
    {
        return self::CATALOGUE[$key][1];
    }

    /** The built-in wording for one template, as field => text. */
    public static function defaults(string $key, string $locale): array
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'en';
        return array_combine(['subject', 'intro', 'heading', 'detail', 'action'], self::CATALOGUE[$key][5][$locale]);
    }

    /** Saved wording, or the built-in wording when nothing is saved for that language. */
    public function fields(string $key, string $locale): array
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'en';
        $saved = $this->overrides()[$key . ':' . $locale] ?? null;
        return $saved === null ? self::defaults($key, $locale) : array_intersect_key($saved, array_flip(self::FIELDS));
    }

    /**
     * Wording with variables filled in. Unknown values are left empty; the subject never contains line breaks.
     * @param array<string, string|int> $values
     */
    public function render(string $key, string $locale, array $values, ?array $fields = null): array
    {
        if (!self::exists($key)) throw new \InvalidArgumentException('Unknown email template.');
        $fields ??= $this->fields($key, $locale);
        $replace = [];
        foreach (self::CATALOGUE[$key][2] as $name) $replace['{' . $name . '}'] = (string) ($values[$name] ?? '');
        $result = [];
        foreach (self::FIELDS as $field) $result[$field] = strtr((string) ($fields[$field] ?? ''), $replace);
        $result['subject'] = trim(preg_replace('/[\r\n\t]+/', ' ', $result['subject']) ?? '');
        return $result;
    }

    /** The language an account reads email in, or null when it has not chosen one. */
    public function languageFor(string $email): ?string
    {
        if ($this->db === null) return null;
        try {
            $query = $this->db->prepare('SELECT language FROM users WHERE email=? LIMIT 1');
            $query->execute([$email]);
            $language = $query->fetchColumn();
        } catch (\PDOException) {
            return null; // Before migration 037.
        }
        return in_array($language, self::LOCALES, true) ? $language : null;
    }

    /** The account's first name, for the {firstName} variable. Empty when unknown. */
    public function firstNameFor(string $email): string
    {
        if ($this->db === null) return '';
        $query = $this->db->prepare('SELECT first_name FROM users WHERE email=? LIMIT 1');
        $query->execute([$email]);
        return trim((string) $query->fetchColumn());
    }

    /** Every template with its variables and whether each language is customised. */
    public function listing(): array
    {
        $result = [];
        foreach (self::CATALOGUE as $key => [$name, $audience, $variables, $required, $shown]) {
            $languages = [];
            foreach (self::LOCALES as $locale) {
                $saved = $this->overrides()[$key . ':' . $locale] ?? null;
                $languages[$locale] = ['customised' => $saved !== null, 'updatedAt' => $saved['updated_at'] ?? null, 'updatedBy' => $saved['updated_by_name'] ?? null,
                    'version' => (int) ($saved['version'] ?? 0), 'fields' => $this->fields($key, $locale), 'defaults' => self::defaults($key, $locale)];
            }
            $result[] = ['key' => $key, 'name' => $name, 'audience' => $audience, 'variables' => $variables, 'required' => $required, 'fields' => $shown, 'languages' => $languages];
        }
        return $result;
    }

    /** Check wording before it is saved, previewed or sent. Returns the clean fields. */
    public function validate(string $key, array $body): array
    {
        if (!self::exists($key)) throw new \DomainException('Choose an email to change.');
        [, , $variables, $required, $shown] = self::CATALOGUE[$key];
        $fields = [];
        foreach (self::FIELDS as $field) {
            if (!in_array($field, $shown, true)) { $fields[$field] = ''; continue; } // Fixed by the email itself, such as receipt rows.
            $value = str_replace(["\r\n", "\r"], "\n", (string) ($body[$field] ?? ''));
            $value = $field === 'subject' || $field === 'heading' || $field === 'action' ? trim(preg_replace('/\s+/', ' ', $value) ?? '') : trim($value);
            $value = in_array($field, ['subject', 'heading', 'action'], true) ? Sanitizer::cleanText($value, false, self::LIMITS[$field]) : self::paragraphs($value);
            if (mb_strlen($value) > self::LIMITS[$field]) throw new \DomainException(ucfirst($field) . ' is too long.');
            preg_match_all('/\{([A-Za-z]+)\}/', $value, $found);
            foreach ($found[1] as $name) if (!in_array($name, $variables, true)) throw new \DomainException('{' . $name . '} isn’t available in this email.');
            foreach ($required[$field] ?? [] as $name) if (!str_contains($value, '{' . $name . '}')) throw new \DomainException('Keep {' . $name . '} in the ' . $field . ' so each email shows its own content.');
            $fields[$field] = $value;
        }
        if ($fields['subject'] === '') throw new \DomainException('Enter a subject.');
        if (in_array('heading', $shown, true) && $fields['heading'] === '') throw new \DomainException('Enter a section heading.');
        if (in_array('action', $shown, true) && $fields['action'] === '') throw new \DomainException('Enter the button label.');
        return $fields;
    }

    public function save(string $key, string $locale, array $body, int $actorId): void
    {
        if (!in_array($locale, self::LOCALES, true)) throw new \DomainException('Choose English or Malay.');
        $fields = $this->validate($key, $body);
        $this->requireDb()->beginTransaction();
        try {
            $read = $this->db->prepare('SELECT * FROM email_templates WHERE template_key=? AND locale=? FOR UPDATE');
            $read->execute([$key, $locale]);
            $before = $read->fetch() ?: null;
            if ((int) ($before['version'] ?? 0) !== (int) ($body['version'] ?? -1)) throw new ConcurrentUpdate('Another administrator changed this email. Reopen it to see the latest wording.');
            $this->db->prepare('INSERT INTO email_templates (template_key,locale,subject,intro,heading,detail,action,version,updated_by) VALUES (?,?,?,?,?,?,?,1,?)
                ON DUPLICATE KEY UPDATE subject=VALUES(subject),intro=VALUES(intro),heading=VALUES(heading),detail=VALUES(detail),action=VALUES(action),version=version+1,updated_by=VALUES(updated_by)')
                ->execute([$key, $locale, $fields['subject'], $fields['intro'], $fields['heading'], $fields['detail'], $fields['action'], $actorId]);
            $previous = $before === null ? self::defaults($key, $locale) : array_intersect_key($before, array_flip(self::FIELDS));
            (new AuditLogger($this->db))->log('admin.email_template_updated', 'email_template', $key . ' (' . $locale . ')',
                ['before' => self::changed($previous, $fields, true), 'after' => self::changed($previous, $fields, false)], 'admin', $actorId);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        $this->overrides = null;
    }

    /** Go back to the built-in wording for one language. */
    public function reset(string $key, string $locale, int $actorId): void
    {
        if (!self::exists($key) || !in_array($locale, self::LOCALES, true)) throw new \DomainException('Choose an email to reset.');
        $delete = $this->requireDb()->prepare('DELETE FROM email_templates WHERE template_key=? AND locale=?');
        $delete->execute([$key, $locale]);
        if ($delete->rowCount() === 0) throw new \DomainException('This email already uses the built-in wording.');
        (new AuditLogger($this->db))->log('admin.email_template_reset', 'email_template', $key . ' (' . $locale . ')', [], 'admin', $actorId);
        $this->overrides = null;
    }

    /** Multi-line text: control characters removed, paragraphs kept (at most one blank line between them). */
    private static function paragraphs(string $value): string
    {
        $value = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? '';
        $value = preg_replace('/[ \t\x{00A0}]+\n/u', "\n", str_replace(["\t", "\u{00A0}"], ' ', $value)) ?? '';
        return trim(preg_replace('/\n{3,}/', "\n\n", $value) ?? '');
    }

    /** Only the fields that changed, so the activity log stays readable. */
    private static function changed(array $before, array $after, bool $old): array
    {
        $result = [];
        foreach (self::FIELDS as $field) if ((string) ($before[$field] ?? '') !== (string) ($after[$field] ?? '')) $result[$field] = mb_substr((string) ($old ? $before[$field] ?? '' : $after[$field] ?? ''), 0, 300);
        return $result;
    }

    private function overrides(): array
    {
        if ($this->overrides !== null) return $this->overrides;
        $this->overrides = [];
        if ($this->db === null) return $this->overrides;
        try {
            foreach ($this->db->query("SELECT t.*, CONCAT(a.first_name, ' ', a.last_name) AS updated_by_name FROM email_templates t LEFT JOIN admins a ON a.id=t.updated_by")->fetchAll() as $row) {
                if (self::exists($row['template_key'])) $this->overrides[$row['template_key'] . ':' . $row['locale']] = $row;
            }
        } catch (\PDOException) {
            // Before migration 037 every email uses the built-in wording.
        }
        return $this->overrides;
    }

    private function requireDb(): PDO
    {
        return $this->db ?? throw new \LogicException('A database connection is required to change email wording.');
    }
}
