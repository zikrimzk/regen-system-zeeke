<?php
declare(strict_types=1);

namespace ReGen;

final class EmailTemplate
{
    /**
     * @param array<string, string> $rows
     * @param array<string, string> $footer
     */
    public function __construct(
        private readonly string $title,
        private readonly string $intro,
        private readonly string $heading,
        private readonly string $detail,
        private readonly array $rows,
        private readonly string $action,
        private readonly string $url,
        private readonly array $footer,
        private readonly string $lang = 'en',
    ) {}

    private function operatedBy(): string
    {
        return $this->lang === 'ms' ? 'Dikendalikan oleh' : 'Operated by';
    }

    /** @return array<string, string> */
    public static function receiptDetails(string $body): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        // Existing queued receipts store the summary as text. Keep a readable fallback for other formats.
        $amount = '[A-Z]{3} [0-9]+\.[0-9]{2}';
        if (!preg_match('/\AYour package is ready\.\n\nPackage: (.+)\nPayment: (' . $amount
            . ')(?:\nRefunded: (' . $amount . '))?\nOrder reference: ([^\n]+)\z/s', trim($body), $parts)) {
            return [];
        }
        [, $package, $paid, $refunded, $reference] = $parts;
        $currency = static fn(string $value): string => str_starts_with($value, 'MYR ') ? 'RM ' . substr($value, 4) : $value;
        $rows = ['Package' => $package, 'Order reference' => $reference, 'Total paid' => $currency($paid)];
        if ($refunded !== '') $rows['Refunded'] = $currency($refunded);
        return $rows;
    }

    public function plain(): string
    {
        $section = [$this->heading];
        if ($this->detail !== '') $section[] = $this->detail;
        foreach ($this->rows as $label => $value) $section[] = $label . ': ' . $value;
        $section = implode("\n", $section);
        $action = $this->url === '' ? '' : $this->action . "\n" . $this->url;
        $content = $this->intro === '' ? [$section, $action] : [$this->intro, $action, $section];
        $footer = [Brand::NAME, $this->operatedBy() . ' ' . Brand::COMPANY . ' (' . Brand::REGISTRATION . ')'];
        foreach ($this->footer as $label => $url) $footer[] = $label . "\n" . $url;
        return implode("\n\n", array_filter([$this->title, ...$content, implode("\n", $footer)], static fn(string $text): bool => $text !== ''));
    }

    /** Hosted logo for email clients (SVG is not supported in most of them). Empty when the site URL is not usable. */
    private static function logoUrl(): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        return preg_match('#^https?://[a-z0-9.-]+(?::[0-9]+)?$#iD', $base) ? $base . '/img/brand-wordmark.png' : '';
    }

    public function html(): string
    {
        $title = self::escape($this->title);
        $brand = self::escape(Brand::PRODUCT);
        $company = self::escape(Brand::COMPANY);
        $registration = self::escape(Brand::REGISTRATION);
        $lang = $this->lang === 'ms' ? 'ms' : 'en';
        $operatedBy = self::escape($this->operatedBy());
        $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Helvetica,Arial,sans-serif";
        $button = $this->button();
        $section = $this->section();
        $content = $this->intro === ''
            ? $section . $button
            : self::paragraphs($this->intro) . $button . $section;
        $logo = self::logoUrl();
        // The logo is an image with real alt text; without a usable site URL the wordmark is set in type instead.
        $mark = $logo !== ''
            ? '<img src="' . self::escape($logo) . '" width="124" height="28" alt="' . $brand . '" style="display:block;width:124px;max-width:124px;height:auto;border:0;outline:none;text-decoration:none">'
            : '<span style="font:700 22px/28px ' . $font . ';letter-spacing:-.6px;color:#1c1a1e">' . $brand . '<span style="color:#b42332">.</span></span>';
        $links = '';
        foreach ($this->footer as $label => $url) {
            $links .= '<a href="' . self::escape($url) . '" style="color:#67636b;text-decoration:underline;margin:0 8px">' . self::escape($label) . '</a>';
        }
        if ($links !== '') $links = '<p style="margin:0 0 10px;overflow-wrap:anywhere">' . $links . '</p>';
        return <<<HTML
            <!doctype html>
            <html lang="{$lang}">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <meta name="color-scheme" content="light only">
                <meta name="supported-color-schemes" content="light">
                <title>{$title}</title>
            </head>
            <body style="margin:0;padding:0;background-color:#f5f5f6;-webkit-text-size-adjust:100%">
                <div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{$title}</div>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f5f5f6">
                    <tr>
                        <td align="center" style="padding:32px 16px 40px">
                            <!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px">
                                <tr>
                                    <td align="left" style="padding:0 4px 20px">{$mark}</td>
                                </tr>
                                <tr>
                                    <td bgcolor="#ffffff" style="border:1px solid #e6e4e8;border-radius:16px;overflow:hidden">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                            <tr><td height="4" bgcolor="#b42332" style="height:4px;line-height:4px;font-size:0;border-radius:16px 16px 0 0">&nbsp;</td></tr>
                                            <tr>
                                                <td align="left" style="padding:32px 36px 36px;font:15px/24px {$font};color:#3d3a40;overflow-wrap:anywhere">
                                                    <h1 style="margin:0 0 16px;font:600 24px/31px {$font};letter-spacing:-.4px;color:#1c1a1e;overflow-wrap:anywhere">{$title}</h1>
                                                    {$content}
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding:24px 20px 0;font:12px/19px {$font};color:#807b84;overflow-wrap:anywhere">
                                        {$links}
                                        <p style="margin:0">{$brand} · {$operatedBy} {$company} ({$registration})</p>
                                    </td>
                                </tr>
                            </table>
                            <!--[if mso]></td></tr></table><![endif]-->
                        </td>
                    </tr>
                </table>
            </body>
            </html>
            HTML;
    }

    private function section(): string
    {
        $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Helvetica,Arial,sans-serif";
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#fafafb"'
            . ' style="margin:8px 0 0;border:1px solid #ece9ee;border-radius:12px;border-collapse:separate"><tr><td align="left"'
            . ' style="padding:18px 20px;font:14px/22px ' . $font . ';color:#3d3a40;overflow-wrap:anywhere">'
            . '<h2 id="email-details" style="margin:0 0 4px;font:600 15px/22px ' . $font . ';color:#1c1a1e">'
            . self::escape($this->heading) . '</h2>' . self::paragraphs($this->detail);
        $close = '</td></tr></table>';
        if ($this->rows === []) return $html . $close;

        $rows = $this->rows;
        if (isset($rows['Order reference'])) {
            $html .= '<p style="margin:0 0 12px;font-size:12px;line-height:18px;color:#67636b;overflow-wrap:anywhere">'
                . 'Order reference<br><span style="color:#3d3a40;font-family:ui-monospace,SFMono-Regular,Consolas,monospace">' . self::escape($rows['Order reference']) . '</span></p>';
            unset($rows['Order reference']);
        }
        $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" aria-labelledby="email-details"'
            . ' style="table-layout:fixed;border-collapse:collapse;font:14px/21px ' . $font . '">';
        foreach ($rows as $label => $value) {
            $total = $label === 'Total paid';
            $weight = $total ? '600' : '400';
            $colour = $total ? '#1c1a1e' : '#3d3a40';
            $html .= '<tr><th scope="row" width="45%" align="left" valign="top" style="border-top:1px solid #ece9ee;'
                . 'padding:10px 12px 10px 0;overflow-wrap:anywhere;color:' . ($total ? '#1c1a1e' : '#67636b') . ';font-weight:' . $weight . '">'
                . self::escape($label) . '</th>'
                . '<td width="55%" align="right" valign="top" style="border-top:1px solid #ece9ee;padding:10px 0;'
                . 'overflow-wrap:anywhere;color:' . $colour . ';font-weight:' . $weight . '">' . self::escape($value) . "</td></tr>\n";
        }
        return $html . '</table>' . $close;
    }

    private function button(): string
    {
        if ($this->url === '') return '';
        $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Helvetica,Arial,sans-serif";
        $url = self::escape($this->url);
        $fallback = $this->lang === 'ms' ? 'Jika butang tidak berfungsi, salin pautan ini ke pelayar anda:' : 'If the button does not work, copy this link into your browser:';
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 12px"><tr>'
            . '<td bgcolor="#b42332" style="border-radius:10px;mso-padding-alt:13px 22px">'
            . '<a href="' . $url . '" style="display:inline-block;padding:13px 22px;border-radius:10px;'
            . 'mso-padding-alt:0;font:600 15px/20px ' . $font . ';color:#ffffff;'
            . 'text-decoration:none;overflow-wrap:anywhere">' . self::escape($this->action) . '</a></td></tr></table>'
            . '<p style="margin:0 0 24px;font-size:12px;line-height:18px;color:#807b84;overflow-wrap:anywhere;word-break:break-all">'
            . self::escape($fallback) . '<br><a href="' . $url . '" style="color:#a31e36;text-decoration:underline">' . $url . '</a></p>';
    }

    private static function paragraphs(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') return '';
        $html = '';
        foreach (preg_split('/\n(?:[\t ]*\n)+/', $text) as $paragraph) {
            $html .= '<p style="margin:0 0 14px;overflow-wrap:anywhere">'
                . nl2br(self::escape($paragraph), false) . "</p>\n";
        }
        return $html;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
