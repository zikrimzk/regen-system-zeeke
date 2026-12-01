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

    public function html(): string
    {
        $title = self::escape($this->title);
        $brand = self::escape(Brand::PRODUCT);
        $company = self::escape(Brand::COMPANY);
        $registration = self::escape(Brand::REGISTRATION);
        $lang = $this->lang === 'ms' ? 'ms' : 'en';
        $operatedBy = self::escape($this->operatedBy());
        $button = $this->button();
        $section = $this->section();
        $content = $this->intro === ''
            ? $section . $button
            : self::paragraphs($this->intro) . $button . $section;
        $footer = '';
        foreach ($this->footer as $label => $url) {
            $footer .= '<a href="' . self::escape($url) . '" style="display:inline-block;margin:0 20px 4px 0;padding:2px 0;'
                . 'color:#63172a;font-weight:700;text-decoration:underline">' . self::escape($label) . '</a> ';
        }
        if ($footer !== '') $footer = '<p style="margin:0 0 8px;overflow-wrap:anywhere">' . $footer . '</p>';
        return <<<HTML
            <!doctype html>
            <html lang="{$lang}">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>{$title}</title>
            </head>
            <body style="margin:0;background-color:#f1f3f5">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f3f5">
                    <tr>
                        <td align="center" style="padding:24px 12px 32px">
                            <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                bgcolor="#ffffff" style="max-width:600px;border:1px solid #dce0e5">
                                <tr>
                                    <td align="left" bgcolor="#222329" style="padding:16px 24px;border-bottom:3px solid #a31e36;
                                        font:700 22px/28px Arial,Helvetica,sans-serif;letter-spacing:-.6px;color:#ffffff;overflow-wrap:anywhere">
                                        {$brand}<span style="color:#ff8598">.</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="padding:28px 24px;font:16px/25px Arial,Helvetica,sans-serif;color:#353943;overflow-wrap:anywhere">
                                        <h1 style="margin:0 0 16px;font:700 30px/36px Arial,Helvetica,sans-serif;letter-spacing:-.6px;color:#202228;overflow-wrap:anywhere">{$title}</h1>
                                        {$content}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" bgcolor="#f7f8fa" style="padding:16px 24px;border-top:1px solid #dce0e5;
                                        font:14px/22px Arial,Helvetica,sans-serif;color:#555a65;overflow-wrap:anywhere">
                                        {$footer}
                                        <p style="margin:0">{$operatedBy} <strong style="color:#353943">{$company}</strong><br>{$registration}</p>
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
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f7f8fa"'
            . ' style="border:1px solid #dce0e5;border-collapse:separate"><tr><td align="left"'
            . ' style="padding:14px 16px;font:15px/23px Arial,Helvetica,sans-serif;color:#353943;overflow-wrap:anywhere">'
            . '<h2 id="email-details" style="margin:0 0 6px;font:700 17px/23px Arial,Helvetica,sans-serif;color:#202228">'
            . self::escape($this->heading) . '</h2>' . self::paragraphs($this->detail);
        $close = '</td></tr></table>';
        if ($this->rows === []) return $html . $close;

        $rows = $this->rows;
        if (isset($rows['Order reference'])) {
            $html .= '<p style="margin:0 0 12px;font-size:13px;line-height:20px;color:#555a65;overflow-wrap:anywhere">'
                . 'Order reference<br>' . self::escape($rows['Order reference']) . '</p>';
            unset($rows['Order reference']);
        }
        $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" aria-labelledby="email-details"'
            . ' style="table-layout:fixed;border-collapse:collapse;font:15px/22px Arial,Helvetica,sans-serif">';
        foreach ($rows as $label => $value) {
            $total = $label === 'Total paid';
            $html .= '<tr><th scope="row" width="40%" align="left" valign="top" style="border-top:1px solid #dce0e5;'
                . 'padding:10px 12px 10px 0;overflow-wrap:anywhere;font-weight:' . ($total ? '700' : '400') . '">'
                . self::escape($label) . '</th>'
                . '<td width="60%" align="right" valign="top" style="border-top:1px solid #dce0e5;padding:10px 0;'
                . 'overflow-wrap:anywhere;font-weight:' . ($total ? '700' : '400') . '">' . self::escape($value) . "</td></tr>\n";
        }
        return $html . '</table>' . $close;
    }

    private function button(): string
    {
        if ($this->url === '') return '';
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0 24px"><tr>'
            . '<td bgcolor="#8f1f36" style="border-radius:5px;mso-padding-alt:12px 18px">'
            . '<a href="' . self::escape($this->url) . '" style="display:inline-block;padding:12px 18px;'
            . 'mso-padding-alt:0;font:700 15px/22px Arial,Helvetica,sans-serif;color:#ffffff;'
            . 'text-decoration:none;overflow-wrap:anywhere">' . self::escape($this->action) . '</a></td></tr></table>';
    }

    private static function paragraphs(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') return '';
        $html = '';
        foreach (preg_split('/\n(?:[\t ]*\n)+/', $text) as $paragraph) {
            $html .= '<p style="margin:0 0 12px;overflow-wrap:anywhere">'
                . nl2br(self::escape($paragraph), false) . "</p>\n";
        }
        return $html;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
