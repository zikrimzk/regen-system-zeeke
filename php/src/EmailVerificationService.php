<?php
declare(strict_types=1);

namespace ReGen;

final class EmailVerificationService
{
    private const TOKEN_BYTES = 32;
    private const MIN_TTL_SECONDS = 900;
    private const MAX_TTL_SECONDS = 86400;

    private readonly ?\Closure $transport;
    /** A7: administrator wording. Without it every email uses the built-in wording. */
    private ?EmailTemplates $templates = null;

    public function __construct(
        private readonly string $appUrl,
        private readonly string $environment,
        private readonly string $fromEmail,
        private readonly string $fromName = Brand::PRODUCT,
        private readonly string $replyTo = '',
        private readonly int $ttlSeconds = 3600,
        ?callable $transport = null,
        private readonly ?SmtpMailer $smtp = null,
        private readonly string $mailTransport = 'smtp',
    ) {
        $this->transport = $transport === null
            ? null
            : \Closure::fromCallable($transport);
    }

    public function configured(): bool
    {
        $url = $this->validatedAppUrl();
        $transportReady = $this->transport !== null
            || ($this->mailTransport === 'smtp' && $this->smtp?->configured())
            || $this->mailTransport === 'mail';
        return $url !== ''
            && self::configuredEmail($this->fromEmail)
            && self::safeHeaderText($this->fromName, 100)
            && ($this->replyTo === ''
                || self::configuredEmail($this->replyTo))
            && $transportReady;
    }

    public function useTemplates(EmailTemplates $templates): self
    {
        $this->templates = $templates;
        return $this;
    }

    private function templates(): EmailTemplates
    {
        return $this->templates ??= new EmailTemplates(Database::existingConnection());
    }

    /** The recipient's saved language; otherwise the language of this request (registration), or English for the worker. */
    private function localeFor(string $email): string
    {
        return $this->templates()->languageFor($email) ?? (PHP_SAPI === 'cli' ? 'en' : InterfaceText::language());
    }

    /** Email wording for preview and test sends: subject, HTML and plain text with example values. */
    public function preview(string $key, string $locale, ?array $fields = null): array
    {
        $text = $this->templates()->render($key, $locale, EmailTemplates::SAMPLES, $fields);
        $rows = $key === 'payment_receipt' ? EmailTemplate::receiptDetails("Your package is ready.\n\nPackage: Interview sprint\nPayment: MYR 23.20\nOrder reference: RG-0000000000000000000000000000example") : [];
        $mail = $this->compose($text, $rows, EmailTemplates::audience($key), $locale, $this->sampleUrl($key));
        return ['subject' => $text['subject'], 'html' => $mail->html(), 'plain' => $mail->plain()];
    }

    /** Send one template, with example values, to an administrator's own address. */
    public function sendTemplateTest(string $email, string $key, string $locale, ?array $fields = null): bool
    {
        if (!$this->configured() || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return false;
        $text = $this->templates()->render($key, $locale, EmailTemplates::SAMPLES, $fields);
        $text['subject'] = ($locale === 'ms' ? '[Ujian] ' : '[Test] ') . $text['subject'];
        $rows = $key === 'payment_receipt' ? EmailTemplate::receiptDetails("Your package is ready.\n\nPackage: Interview sprint\nPayment: MYR 23.20\nOrder reference: RG-0000000000000000000000000000example") : [];
        try {
            return $this->deliverText(trim($email), $text, $rows, EmailTemplates::audience($key), $locale, $this->sampleUrl($key));
        } catch (\Throwable $error) {
            error_log('[Email Template Test] Delivery failed: ' . $error::class);
            return false;
        }
    }

    private function sampleUrl(string $key): string
    {
        $base = $this->validatedAppUrl() ?: 'https://kerjayaku.example';
        return match ($key) {
            'email_test' => '',
            'verify_email' => $base . '/verify-email',
            'password_reset' => $base . '/reset-password',
            'welcome' => $base . '/builder',
            'payment_receipt' => $base . '/store/payments',
            'support_update' => $base . '/support',
            default => $base . '/notifications',
        };
    }

    public static function fromConfig(): self
    {
        return new self((string)Config::get('app.url',''),(string)Config::get('app.env','production'),(string)Config::get('mail.from_email',''),Brand::display((string)Config::get('mail.from_name',Brand::PRODUCT)),(string)Config::get('mail.reply_to',''),(int)Config::get('email_verification.ttl',3600),null,new SmtpMailer((string)Config::get('mail.smtp_host',''),(int)Config::get('mail.smtp_port',587),(string)Config::get('mail.smtp_username',''),(string)Config::get('mail.smtp_password',''),(string)Config::get('mail.smtp_encryption','tls'),(int)Config::get('mail.smtp_timeout',15)),(string)Config::get('mail.transport','smtp'));
    }

    public function sendPasswordReset(string $email,string $token): bool
    {
        if (!$this->configured() || !self::validToken($token)) return false;
        $url = $this->validatedAppUrl() . '/reset-password#token=' . rawurlencode($token);
        try {
            $locale = $this->localeFor($email);
            return $this->deliverText($email, $this->templates()->render('password_reset', $locale, ['minutes' => 30]), [], 'transactional', $locale, $url);
        } catch (\Throwable $error) {
            error_log('[Password Reset Mail] ' . $error::class);
            return false;
        }
    }

    public static function createToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
    }

    public static function validToken(string $token): bool
    {
        return strlen($token) === 43
            && preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token, true);
    }

    public function expiresAt(): string
    {
        $ttl = max(self::MIN_TTL_SECONDS, min(self::MAX_TTL_SECONDS, $this->ttlSeconds));
        return gmdate('Y-m-d H:i:s', time() + $ttl);
    }

    public function send(string $email, string $firstName, string $token): bool
    {
        $email = trim($email);
        if (
            !$this->configured()
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || !self::validToken($token)
        ) {
            return false;
        }

        $verifyUrl = $this->validatedAppUrl()
            . '/verify-email#token=' . rawurlencode($token);
        $name = trim($firstName) !== '' ? trim($firstName) : 'there';
        $minutes = (int) ceil(
            max(self::MIN_TTL_SECONDS, min(self::MAX_TTL_SECONDS, $this->ttlSeconds)) / 60
        );
        try {
            $locale = $this->localeFor($email);
            $text = $this->templates()->render('verify_email', $locale, ['firstName' => $name === 'there' && $locale === 'ms' ? 'anda' : $name, 'minutes' => $minutes]);
            return $this->deliverText($email, $text, [], 'transactional', $locale, $verifyUrl);
        } catch (\Throwable $error) {
            // NEVER LOG THE RECIPIENT, RAW TOKEN, OR VERIFICATION URL.
            error_log('[Email Verification] Delivery failed: ' . $error::class);
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        return [
            'configured' => $this->configured(),
            'transport' => $this->mailTransport,
            'smtpConfigured' => $this->smtp?->configured() ?? false,
            'smtpConfigurationHint' => $this->smtp?->configurationHint(),
            'fromConfigured' => self::configuredEmail($this->fromEmail),
            'appUrlConfigured' => $this->validatedAppUrl() !== '',
            'fromEmailMasked' => self::maskEmail($this->fromEmail),
        ];
    }

    public function sendTest(string $email): bool
    {
        if (!$this->configured() || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        try {
            $locale = InterfaceText::language();
            return $this->deliverText(trim($email), $this->templates()->render('email_test', $locale, []), [], 'admin', $locale, '');
        } catch (\Throwable $error) {
            error_log('[Email Test] Delivery failed: ' . $error::class);
            return false;
        }
    }

    public function sendNotification(string $email, string $subject, string $body, string $link, bool $receipt = false, bool $welcome = false, string $category = ''): bool
    {
        if (!$this->configured() || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $subject)) return false;
        $audience = match (true) {
            $link === '/admin' => 'admin',
            $receipt || $welcome => 'transactional',
            default => 'optional',
        };
        $details = $receipt ? EmailTemplate::receiptDetails($body) : [];
        try {
            if ($audience === 'admin') {
                // Administrator alerts stay in English and are not editable.
                return $this->deliver($email, $subject, '', 'Open administration', $this->validatedAppUrl() . $link, heading: 'Alert details', detail: $body, audience: 'admin');
            }
            $key = match (true) {
                $receipt => 'payment_receipt',
                $welcome => 'welcome',
                $category === 'support' || str_starts_with($link, '/support') => 'support_update',
                $category === 'security' => 'security_alert',
                $category === 'announcement' => 'announcement',
                default => 'account_update',
            };
            $locale = $this->localeFor($email);
            $first = $welcome ? $this->templates()->firstNameFor($email) : '';
            $text = $this->templates()->render($key, $locale, ['title' => $subject, 'message' => $body, 'package' => $details['Package'] ?? '',
                'firstName' => $first !== '' ? $first : ($locale === 'ms' ? 'anda' : 'there')]);
            if ($receipt && $details === []) $text['detail'] = $body; // An older receipt format: show it as written.
            return $this->deliverText($email, $text, $details, $audience, $locale, $this->validatedAppUrl() . $link);
        } catch (MailDeliveryUncertain | MailDeliveryRejected $error) { throw $error; }
        catch (\Throwable $error) { error_log('[Notification Mail] ' . $error::class); return false; }
    }

    /** Footer links for an audience, in the email's language. */
    private function footer(string $audience, string $locale): array
    {
        $support = $locale === 'ms' ? 'Hubungi bantuan' : 'Contact support';
        return match ($audience) {
            'admin' => [],
            'optional' => [$support => $this->validatedAppUrl() . '/support', ($locale === 'ms' ? 'Urus pilihan e-mel' : 'Manage email preferences') => $this->validatedAppUrl() . '/notifications'],
            default => [$support => $this->validatedAppUrl() . '/support'],
        };
    }

    /** @param array<string, string> $text @param array<string, string> $rows */
    private function compose(array $text, array $rows, string $audience, string $locale, string $url): EmailTemplate
    {
        return new EmailTemplate($text['subject'], $text['intro'], $text['heading'], $text['detail'], $rows, $text['action'], $url, $this->footer($audience, $locale), $locale);
    }

    /** @param array<string, string> $text @param array<string, string> $rows */
    private function deliverText(string $email, array $text, array $rows, string $audience, string $locale, string $url): bool
    {
        if ($text['subject'] === '' || preg_match('/[\r\n]/', $text['subject'])) return false;
        return $this->transmit($email, $text['subject'], $this->compose($text, $rows, $audience, $locale, $url));
    }

    /** @param array<string, string> $rows */
    private function deliver(
        string $email,
        string $subject,
        string $intro,
        string $action = '',
        string $url = '',
        string $heading = '',
        string $detail = '',
        array $rows = [],
        string $audience = 'transactional',
    ): bool
    {
        return $this->transmit($email, $subject, new EmailTemplate($subject, $intro, $heading, $detail, $rows, $action, $url, $this->footer($audience, 'en')));
    }

    private function transmit(string $email, string $subject, EmailTemplate $mail): bool
    {
        $plain = str_replace(["\r\n", "\r"], "\n", $mail->plain());
        $html = str_replace(["\r\n", "\r"], "\n", $mail->html());
        $boundary = 'regen_' . bin2hex(random_bytes(16));
        $headers = [
            'From: ' . self::mailbox($this->fromName, $this->fromEmail),
            'Reply-To: ' . trim($this->replyTo !== '' ? $this->replyTo : $this->fromEmail),
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Auto-Response-Suppress: All',
        ];
        $message = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode(str_replace("\n", "\r\n", $plain)) . "\r\n--" . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode(str_replace("\n", "\r\n", $html)) . "\r\n--" . $boundary . "--\r\n";
        if ($this->transport !== null) {
            return (bool) ($this->transport)($email, $subject, $message, $headers);
        }
        if ($this->mailTransport === 'smtp' && $this->smtp !== null) {
            return $this->smtp->send(
                $this->fromEmail, $this->fromName, $email, $subject, $message, $headers
            );
        }
        return $this->mailTransport === 'mail'
            && mail($email, $subject, $message, implode("\r\n", $headers));
    }

    private function validatedAppUrl(): string
    {
        $url = rtrim(trim($this->appUrl), '/');
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return '';
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (
            $host === ''
            || !in_array($scheme, ['http', 'https'], true)
            || parse_url($url, PHP_URL_USER) !== null
            || parse_url($url, PHP_URL_PASS) !== null
        ) {
            return '';
        }
        if (
            !in_array(strtolower(trim($this->environment)), ['development', 'test', 'testing'], true)
            && ($scheme !== 'https' || self::reservedHostname($host))
        ) {
            return '';
        }
        return $url;
    }

    private static function safeHeaderText(string $value, int $maxLength): bool
    {
        $value = trim($value);
        return $value !== ''
            && mb_strlen($value) <= $maxLength
            && !str_contains($value, "\r")
            && !str_contains($value, "\n");
    }

    private static function configuredEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        if (
            filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || str_contains($email, 'replace-with-')
        ) {
            return false;
        }
        $domain = (string) strrchr($email, '@');
        return !in_array($domain, [
            '@example.com',
            '@example.net',
            '@example.org',
            '@example.test',
            '@example.invalid',
        ], true)
            && !str_ends_with($domain, '.invalid')
            && !str_ends_with($domain, '.example')
            && !str_ends_with($domain, '.test')
            && !str_ends_with($domain, '.localhost');
    }

    private static function mailbox(string $name, string $email): string
    {
        if (preg_match('/[^\x20-\x7E]/', $name)) return mb_encode_mimeheader(trim($name),'UTF-8','B',"\r\n") . ' <' . trim($email) . '>';
        $escapedName = addcslashes(trim($name), "\\\"");
        return '"' . $escapedName . '" <' . trim($email) . '>';
    }

    private static function maskEmail(string $email): string
    {
        $email = trim($email);
        if (!str_contains($email, '@')) return '';
        [$local, $domain] = explode('@', $email, 2);
        return mb_substr($local, 0, 1) . '***@' . $domain;
    }

    private static function reservedHostname(string $hostname): bool
    {
        $hostname = strtolower(rtrim(trim($hostname), '.'));
        return in_array($hostname, ['example.com', 'example.net', 'example.org', 'localhost'], true)
            || str_ends_with($hostname, '.example')
            || str_ends_with($hostname, '.test')
            || str_ends_with($hostname, '.invalid')
            || str_ends_with($hostname, '.localhost');
    }
}
