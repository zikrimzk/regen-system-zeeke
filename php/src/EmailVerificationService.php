<?php
declare(strict_types=1);

namespace ReGen;

final class EmailVerificationService
{
    private const TOKEN_BYTES = 32;
    private const MIN_TTL_SECONDS = 900;
    private const MAX_TTL_SECONDS = 86400;

    private readonly ?\Closure $transport;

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

    public static function fromConfig(): self
    {
        return new self((string)Config::get('app.url',''),(string)Config::get('app.env','production'),(string)Config::get('mail.from_email',''),Brand::display((string)Config::get('mail.from_name',Brand::PRODUCT)),(string)Config::get('mail.reply_to',''),(int)Config::get('email_verification.ttl',3600),null,new SmtpMailer((string)Config::get('mail.smtp_host',''),(int)Config::get('mail.smtp_port',587),(string)Config::get('mail.smtp_username',''),(string)Config::get('mail.smtp_password',''),(string)Config::get('mail.smtp_encryption','tls'),(int)Config::get('mail.smtp_timeout',15)),(string)Config::get('mail.transport','smtp'));
    }

    public function sendPasswordReset(string $email,string $token): bool
    {
        if (!$this->configured() || !self::validToken($token)) return false;
        $url = $this->validatedAppUrl() . '/reset-password#token=' . rawurlencode($token);
        try {
            return $this->deliver(
                $email,
                'Reset your Kerjayaku password',
                'An administrator requested a password reset for your Kerjayaku account.',
                'Choose a new password',
                $url,
                heading: 'About this reset link',
                detail: "The link expires in 30 minutes and works once.\n\nIf you weren’t expecting this email, you can ignore it. Your current password stays active until you choose a new one."
            );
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
            return $this->deliver(
                $email,
                'Verify your Kerjayaku account',
                "Hi " . $name . ",\n\nConfirm this email address to use it with your Kerjayaku account.",
                'Verify email',
                $verifyUrl,
                heading: 'About this verification link',
                detail: 'The link expires in ' . $minutes . ' minutes and works once. If you weren’t expecting this email, you can ignore it.'
            );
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
            return $this->deliver(
                trim($email),
                'Kerjayaku email delivery test',
                'Kerjayaku sent this test using the mail settings configured in Administration.',
                heading: 'What this confirms',
                detail: 'If you’re reading this in your inbox, the test reached this address. No action is required.',
                audience: 'admin'
            );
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
        [$action, $intro, $heading] = match (true) {
            $receipt => ['View payment', 'Your payment is confirmed and your Kerjayaku package is ready.', 'Order summary'],
            $welcome => ['Open Resume Studio', 'Your Kerjayaku workspace is ready. Start with a resume you can update as you go.', 'Start your first resume'],
            $audience === 'admin' => ['Open administration', '', 'Alert details'],
            $category === 'support' || str_starts_with($link, '/support') => ['View support ticket', '', 'Support update'],
            $category === 'security' => ['View notifications', '', 'Security details'],
            $category === 'announcement' => ['View announcement', '', 'Announcement details'],
            default => ['View notifications', '', 'Account update'],
        };
        if ($link === '/dashboard') $action = 'Open workspace';
        if ($link === '/builder') $action = 'Open Resume Studio';
        $details = $receipt ? EmailTemplate::receiptDetails($body) : [];
        try {
            return $this->deliver(
                $email, $subject, $intro, $action, $this->validatedAppUrl() . $link,
                heading: $heading,
                detail: $details === [] ? $body : '',
                rows: $details,
                audience: $audience
            );
        } catch (MailDeliveryUncertain | MailDeliveryRejected $error) { throw $error; }
        catch (\Throwable $error) { error_log('[Notification Mail] ' . $error::class); return false; }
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
        $footer = match ($audience) {
            'admin' => [],
            'optional' => [
                'Contact support' => $this->validatedAppUrl() . '/support',
                'Manage email preferences' => $this->validatedAppUrl() . '/notifications',
            ],
            default => ['Contact support' => $this->validatedAppUrl() . '/support'],
        };
        $mail = new EmailTemplate($subject, $intro, $heading, $detail, $rows, $action, $url, $footer);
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
