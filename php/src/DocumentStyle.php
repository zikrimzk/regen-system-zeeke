<?php
declare(strict_types=1);
namespace ReGen;

/** Print-first geometry: one reading column, flowing text and an intentional masthead. */
final class DocumentStyle
{
    public static function base(mixed $id, mixed $preferences = []): string
    {
        $template = TemplateCatalog::get($id);
        $settings = Sanitizer::appearance($preferences);
        $fontKey = $settings['font'] === 'template' ? $template['fontKey'] : $settings['font'];
        $font = DocumentFonts::stack($fontKey);
        $base = <<<CSS
@page{size:A4 portrait;margin:18mm}
*{box-sizing:border-box}html{background:#fff}body,h1,h2,h3,p,div,ul,li{margin:0;padding:0}
body{font-family:{$font};font-size:11pt;line-height:1.3;color:#1f1f1f;background:#fff;word-wrap:break-word;overflow-wrap:break-word}
strong,b{font-weight:700}a{color:inherit;text-decoration:none}p,li{orphans:2;widows:2}
.cv-header{margin:0 0 10pt;page-break-inside:avoid;page-break-after:avoid}
.cv-name{font-size:26pt;font-weight:700;line-height:1.1;letter-spacing:0;color:#141414}
.cv-name.name-long{font-size:22pt}.cv-name.name-extra-long{font-size:19pt}
.cv-title{font-size:11.5pt;line-height:1.25;margin-top:4pt;color:#3a3a3a}
.cv-contact-lines{font-size:10pt;line-height:1.35;margin-top:5pt;color:#404040}
.cv-contact-line+.cv-contact-line{margin-top:1.5pt}.cv-contact-divider{padding:0 4pt;color:#8a8a8a}
.cv-header-identity{width:100%}.cv-header.has-photo{text-align:left}
.cv-masthead{position:relative;min-height:80pt;padding-right:74pt}
.cv-photo{position:absolute;top:0;right:0;width:60pt;height:80pt;border:.4pt solid #d9d9d9;border-radius:3pt}
.photo-left .cv-masthead{padding:0 0 0 74pt}.photo-left .cv-photo{right:auto;left:0}
.cv-section,.cv-section-body{page-break-inside:auto}
.sec-hdr{font-size:11pt;font-weight:700;line-height:1.2;letter-spacing:.04em;text-transform:uppercase;margin:12pt 0 5pt;padding:0 0 3pt;border-bottom:.5pt solid #d0d0d0;color:#1f1f1f;page-break-inside:avoid;page-break-after:avoid}
.sec-hdr span{font:inherit}.sec-hdr hr{display:none}.cv-header+.cv-section .sec-hdr{margin-top:0}
.cv-summary{margin:0;color:#2b2b2b;orphans:2;widows:2;page-break-inside:auto}
.cv-entry{margin:0 0 6pt;page-break-inside:auto}.cv-entry:last-child{margin-bottom:0}
.cv-entry-top{page-break-inside:avoid;page-break-after:avoid}.cv-entry-heading{line-height:1.25;page-break-after:avoid}
.cv-entry-left{font-size:11pt;font-weight:700;line-height:1.25;color:#141414}
.cv-entry-date{white-space:nowrap;color:#4d4d4d}.cv-entry-sep{color:#8a8a8a}
.cv-entry-meta{font-size:10pt;line-height:1.3;color:#4d4d4d;margin-top:1pt;page-break-after:avoid}
.cv-entry-detail{font-size:10pt;line-height:1.35;margin-top:2pt;color:#4d4d4d;page-break-after:avoid}
.cv-project-type{font-weight:400;color:#5a5a5a}
.cv-entry-body{page-break-inside:auto}.bullets{margin:2.5pt 0 0 11pt;padding:0;list-style-type:disc;color:#262626;page-break-inside:auto}
.bullets li{padding-left:2.5pt;margin:0 0 1.5pt;page-break-inside:auto;orphans:2;widows:2}.bullets li:last-child{margin-bottom:0}
.cv-skill-row{margin:0 0 1.5pt;color:#2b2b2b;page-break-inside:auto;orphans:2;widows:2}.cv-skill-row strong{color:#141414}.cv-skill-row:last-child{margin-bottom:0}
.cv-extra-section{page-break-inside:auto}.cv-extra-item{margin:0 0 4pt;page-break-inside:auto;orphans:2;widows:2}.cv-extra-item:last-child{margin-bottom:0}
.cv-reference{margin-bottom:5pt;page-break-inside:avoid}.cv-ref-name{font-weight:700}.cv-ref-pos,.cv-ref-contact{font-size:10pt;color:#4d4d4d}
@media screen{body{width:794px;min-height:1123px;margin:0 auto;padding:18mm}}
CSS;
        $accent = $settings['color'] === 'black' ? '#1f1f1f' : self::accent($settings['color'], $template['accent'], $settings['customColor']);
        $design = self::layoutCss($template['layout']) . self::designCss($template['id']);
        $design = strtr($design, ['{A}' => $accent, '{T}' => self::tint($accent, .9), '{t}' => self::tint($accent, .78)]);
        return DocumentFonts::css($fontKey) . $base . $design;
    }

    /** Layout families. Every family keeps one reading order: each heading on its own line, then its content. */
    private static function layoutCss(string $layout): string
    {
        return match ($layout) {
            'indent' => '.cv-section-content{margin-left:18pt}',
            'indent-rule' => '.cv-section-content{margin-left:2pt;border-left:.8pt solid {A};padding-left:12pt}',
            'timeline' => '.cv-entry{border-left:1.6pt solid {t};padding-left:10pt}',
            'banner' => '.cv-header{background:{A};padding:17pt 19pt 15pt;margin-bottom:14pt;border:0}.cv-name{color:#fff}.cv-title{color:#eef2f4 !important}.cv-contact-lines{color:#e3e6e8}.cv-contact-divider{color:#b9bfc4}.cv-photo{border-color:#fff}',
            'banner-tint' => '.cv-header{background:{T};padding:16pt 18pt 14pt;margin-bottom:14pt;border:0}',
            default => '',
        };
    }

    /** Masthead, heading, bullet and detail treatment for each design. {A} is the accent, {T}/{t} are light tints of it. */
    private static function designCss(string $id): string
    {
        $dash = self::bulletCss('dash');
        $square = self::bulletCss('square');
        $datesBelow = '.cv-entry-date{display:block;margin-top:1pt}.cv-entry-sep{display:none}';
        // Standards shared by every design: dark text on white outside the photo designs, headings of 11pt or more,
        // names of 30pt or less, tracking of .05em or less and one skill category per line.
        return match ($id) {
            'classic' => '.cv-header{text-align:center;border-bottom:.8pt solid #2a2a2a;padding-bottom:9pt}.cv-name{font-size:28pt;font-weight:400}.cv-title{font-size:12.5pt}'
                . '.sec-hdr{font-size:11.5pt;letter-spacing:.05em;border-bottom:.6pt solid #7a7a7a;padding-bottom:2.5pt}',
            'modern' => '.cv-name{font-size:28pt;letter-spacing:-.2pt}.cv-title{font-size:12pt;margin-top:3pt}.cv-header{padding-bottom:10pt;border-bottom:1.6pt solid {A};margin-bottom:12pt}'
                . '.sec-hdr{border:0;padding:0 0 3pt;margin-bottom:6pt}.sec-hdr span{padding-bottom:3pt;border-bottom:1.8pt solid {A}}',
            'minimal' => '.cv-name{font-size:28pt;font-weight:400}.cv-header{margin-bottom:15pt}.cv-title{font-size:11.5pt}'
                . '.sec-hdr{text-transform:none;letter-spacing:0;font-size:13pt;color:#333333 !important}' . $dash . '.bullets li:before{color:#6b6b6b}',
            'heritage' => '.cv-header{text-align:center;padding-bottom:8pt}.cv-name{text-transform:uppercase;font-size:23pt;font-weight:400;letter-spacing:.04em}.cv-title{font-size:12pt;margin-top:5pt}'
                . '.sec-hdr{border-bottom:.5pt solid #7a7a7a;border-top:.5pt solid #7a7a7a;padding:3.5pt 0 3pt;letter-spacing:.05em;font-size:11pt}',
            'essential' => '.cv-header{border-bottom:0;padding-bottom:4pt}.cv-name{font-size:27pt}.cv-title{font-size:12pt}'
                . '.sec-hdr{background:{T};border:0;padding:4pt 7pt 3.5pt;margin-bottom:6pt}' . $square,
            'graduate' => '.cv-header{text-align:center;padding-bottom:10pt;border-bottom:0}.cv-name{font-size:27pt}.cv-title{font-size:12pt}'
                . '.sec-hdr{border-bottom:1pt solid {A};padding-bottom:3pt}',
            'clarity' => '.cv-name{font-size:28pt;color:{A}}.cv-title{color:#333333 !important;font-size:12pt}.cv-header{padding-bottom:9pt;border-bottom:1.2pt solid #1f1f1f}'
                . '.sec-hdr{border-bottom:.5pt solid #bdbdbd}' . $datesBelow . '.cv-entry-date{color:{A}}',
            'executive' => '.cv-header{border-top:5pt solid {A};padding-top:12pt;padding-bottom:10pt;border-bottom:.6pt solid #9a9a9a;margin-bottom:12pt}.cv-name{font-size:26pt}.cv-title{font-size:11.5pt}'
                . '.sec-hdr{letter-spacing:.05em;border-bottom:0;margin-bottom:6pt}.cv-entry-date{color:{A}}' . $square,
            'editorial' => '.cv-name{font-size:30pt;font-weight:400;line-height:1.05}.cv-title{font-size:13pt;margin-top:5pt}.cv-header{border-top:1.4pt solid #1f1f1f;border-bottom:.5pt solid #7a7a7a;padding:10pt 0 9pt;margin-bottom:14pt}'
                . '.sec-hdr{text-transform:none;letter-spacing:0;font-size:13.5pt;line-height:1.15}' . $dash,
            'precision' => '.cv-name{text-transform:uppercase;font-size:23pt;letter-spacing:.04em}.cv-header{padding-bottom:8pt;border-bottom:1.2pt solid {A};margin-bottom:12pt}.cv-title{font-size:11.5pt}'
                . '.sec-hdr{border-bottom:.6pt solid {A}}.cv-entry-left{font-size:11.5pt}' . $square,
            'horizon' => '.cv-name{font-size:28pt;font-weight:400}.cv-title{font-size:12pt}'
                . '.sec-hdr{border:0;border-bottom:.6pt solid {t};text-transform:none;letter-spacing:0;font-size:13pt;padding:0 0 3pt;margin-bottom:5pt}',
            'signature' => '.cv-header{text-align:center;border-bottom:2.6pt double #1f1f1f;padding-bottom:9pt}.cv-name{font-size:29pt;font-weight:400}.cv-title{font-size:12.5pt}'
                . '.sec-hdr{border:0;border-bottom:.6pt solid {t};padding:0 0 3pt;font-size:11.5pt;margin-bottom:6pt}' . $dash,
            'atlas' => '.cv-header{border-top:3pt solid {A};padding-top:12pt;padding-bottom:4pt}.cv-name{font-size:28pt}'
                . '.sec-hdr{border:0;border-left:2.8pt solid {A};padding:1.5pt 0 1.5pt 7pt;margin-bottom:9pt}',
            'meridian' => '.cv-header{text-align:center;padding-bottom:9pt;border-bottom:.6pt solid #7a7a7a;margin-bottom:12pt}.cv-name{font-size:26pt;font-weight:400}.cv-title{font-size:11.5pt}'
                . '.sec-hdr{border-bottom:0;margin-bottom:6pt}.cv-entry-date{color:{A}}',
            'keystone' => '.cv-header{border-left:6pt solid {A};padding:1pt 0 2pt 12pt;margin-bottom:13pt}.cv-name{font-size:28pt;color:{A}}.cv-title{font-size:12pt;color:#1f1f1f !important}.cv-entry-left{font-size:12pt}'
                . '.sec-hdr{border-bottom:1pt solid {A};padding-bottom:3pt}' . $square,
            'counsel' => '.cv-header{text-align:center;padding-bottom:6pt}.cv-name{text-transform:uppercase;font-size:20pt;font-weight:400;letter-spacing:.04em}.cv-title{font-size:11pt;margin-top:6pt}'
                . '.sec-hdr{border-top:.5pt solid #7a7a7a;border-bottom:1.8pt double #7a7a7a;padding:3pt 0;letter-spacing:.05em;margin-bottom:7.5pt}',
            'impact' => '.cv-name{font-size:28pt;letter-spacing:-.2pt}.cv-title{font-weight:700;font-size:12.5pt}'
                . '.sec-hdr{border-bottom:2pt solid {A};padding-bottom:3pt}' . $square,
            'cascade' => '.cv-name{font-size:28pt}.cv-header{padding-bottom:10pt;margin-bottom:12pt;border-bottom:0}.cv-title{font-size:12pt}',
            'pinnacle' => '.cv-header{text-align:center;border-top:2.4pt solid {A};border-bottom:.8pt solid {A};padding:12pt 0 11pt;margin-bottom:13pt}.cv-name{font-size:26pt;font-weight:400;color:{A}}.cv-title{font-size:12pt;color:#1f1f1f !important}'
                . '.sec-hdr{letter-spacing:.05em;border-bottom:.6pt solid #9a9a9a;padding-bottom:3pt}' . $dash,
            'vertex' => '.cv-name{font-size:28pt;letter-spacing:-.2pt;color:{A}}.cv-title{color:#333333 !important;font-size:12pt}.cv-header{padding-bottom:10pt;border-bottom:.6pt solid #bdbdbd;margin-bottom:12pt}'
                . '.sec-hdr{border-bottom:0;margin-bottom:6pt}' . $datesBelow . '.cv-entry-date{color:{A};font-weight:700}',
            default => '',
        };
    }

    /** Bullet marker styles. Inline markers keep each dash before its text in the PDF text stream. */
    private static function bulletCss(string $style): string
    {
        return match ($style) {
            'dash' => '.bullets{list-style-type:none;margin-left:0}.bullets li{padding-left:11pt;text-indent:-11pt}.bullets li:before{content:"\2013\00A0\00A0";color:{A}}',
            'square' => '.bullets{list-style-type:square;margin-left:11pt}.bullets li{padding-left:2.5pt;text-indent:0}.bullets li:before{content:none}',
            'disc' => '.bullets{list-style-type:disc;margin-left:11pt}.bullets li{padding-left:2.5pt;text-indent:0}.bullets li:before{content:none}',
            default => '',
        };
    }

    private static function skillsCss(string $style): string
    {
        return match ($style) {
            'inline' => '.cv-skill-row{display:inline}.cv-skill-row+.cv-skill-row:before{content:"   \00B7   ";color:#9a9a9a}',
            'rows' => '.cv-skill-row{display:block}.cv-skill-row+.cv-skill-row:before{content:none}',
            default => '',
        };
    }

    /** Point sizes are not optical sizes: EB Garamond is drawn small and Libre Baskerville large and wide. */
    public static function bodySize(string $fontKey, float $size): float
    {
        return match ($fontKey) { 'garamond' => $size + .5, 'baskerville' => max(10, $size - .5), default => $size };
    }

    /** Extra leading for faces whose tall lowercase makes the standard line spacing feel packed. */
    public static function extraLeading(string $fontKey): float
    {
        return $fontKey === 'baskerville' ? .08 : 0;
    }

    /** Application documents keep at least half an inch of margin, including older saved choices. */
    public static function margin(float $millimetres): float
    {
        return max(12.7, $millimetres);
    }

    /** Mix a hex colour toward white; used for tinted bands that keep dark text readable. */
    public static function tint(string $hex, float $amount): string
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) return '#f2f2f2';
        $out = '#';
        foreach (str_split($hex, 2) as $channel) $out .= sprintf('%02x', (int) round(hexdec($channel) + (255 - hexdec($channel)) * $amount));
        return $out;
    }

    public static function accent(string $choice, string $template, string $custom = ''): string
    {
        return match ($choice) {
            'accent' => $template,
            'custom' => Sanitizer::readableColor($custom) ?: $template,
            'crimson' => '#802822',
            'navy' => '#233b61',
            'jade' => '#254a3c',
            'teal' => '#155e63',
            'plum' => '#5b2a52',
            'slate' => '#3c4a5c',
            'forest' => '#2f5130',
            default => '#1f1f1f',
        };
    }

    public static function appearance(mixed $id, mixed $preferences, bool $resume = false): string
    {
        $s = Sanitizer::appearance($preferences);
        $template = TemplateCatalog::get($id);
        $size = (float)$s['size'];
        $fontKey = $s['font'] === 'template' ? $template['fontKey'] : $s['font'];
        $font = DocumentFonts::stack($fontKey);
        $size = self::bodySize($fontKey, $size);
        [$line, $section, $entry, $bullet] = match ($s['spacing']) {
            'compact' => [1.25, 8, 4.5, 1], 'comfortable' => [1.4, 12, 8, 2.5], default => [1.3, 10, 6, 1.5],
        };
        if ($resume) {
            [$line, $section, $entry, $bullet] = match ($s['spacing']) {
                'compact' => [1.22, 7, 3.5, .75],
                'comfortable' => [1.35, 10, 6, 1.75],
                default => [1.25, 8, 4.5, 1],
            };
        }
        $line = $s['lineHeight'] !== 'template' ? (float)$s['lineHeight'] : $line + self::extraLeading($fontKey);
        $detail = max(9.5, $size - 1);
        $meta = max(10, $size - .5);
        $role = max($size, match ($template['id']) { 'keystone'=>12, 'precision'=>11.5, default=>11 });
        $margin = is_numeric($s['margins']) ? (float) $s['margins'] : match ($s['margins']) { 'compact'=>12.7, 'generous'=>22, default=>$resume ? 16 : 18 };
        $margin = self::margin($margin);
        if ($s['sectionGap'] !== 'template') $section = (float) $s['sectionGap'];
        $color = self::accent($s['color'], $template['accent'], $s['customColor']);
        $label = $s['color'] === 'black' ? '#1f1f1f' : $color;
        $css = "@page{margin:{$margin}mm}body{font-family:{$font};font-size:{$size}pt;line-height:{$line}}"
            .".cv-summary,.bullets,.cv-skill-row,.cv-extra-item{font-size:{$size}pt;line-height:{$line}}"
            .".cv-entry-left{font-size:{$role}pt}"
            .".sec-hdr{margin-top:{$section}pt;color:{$label}}.cv-title{color:{$label}}.cv-contact-lines,.cv-ref-pos,.cv-ref-contact{font-size:{$detail}pt}"
            .".cv-entry-meta,.cv-entry-detail{font-size:{$meta}pt}.cv-entry{margin-bottom:{$entry}pt}.cv-entry:last-child{margin-bottom:0}.bullets li{margin-bottom:{$bullet}pt}.bullets li:last-child{margin-bottom:0}";
        if ($resume) {
            // Name sizes, masthead spacing and title widths belong to each design (see designCss).
            $css .= ".cv-entry-meta{margin-top:.5pt}"
                .".bullets{margin-top:1.5pt}.cv-project-type{font-weight:400;color:#5a5a5a}.cv-skill-row{margin-bottom:1pt}";
        }
        if ($s['headingSize'] !== 'template') $css .= '.sec-hdr{font-size:'.$s['headingSize'].'pt}';
        if ($s['bullets'] !== 'template') $css .= strtr(self::bulletCss($s['bullets']), ['{A}' => $label]);
        if ($s['skillsLayout'] !== 'template') $css .= self::skillsCss($s['skillsLayout']);
        if ($s['nameSize'] !== 'template') $css .= '.cv-name,.cv-name.name-long,.cv-name.name-extra-long{font-size:'.$s['nameSize'].'pt}';
        if ($s['headingStyle'] !== 'template') $css .= '.sec-hdr{text-transform:'.($s['headingStyle']==='title'?'none':'uppercase').'}';
        if ($s['dates'] === 'inline') $css .= '.cv-entry-date{display:block;margin-top:1pt}.cv-entry-sep{display:none}';
        if ($s['photoShape'] === 'square') $css .= '.cv-masthead{min-height:60pt}.cv-photo{height:60pt}';
        if ($s['headerAlign'] !== 'template') $css .= '.cv-header{text-align:'.$s['headerAlign'].'}';
        if ($s['headingRule'] !== 'template') {
            $css .= '.cv-header{border:0'.($s['headingRule'] === 'line' ? ';border-bottom:.65pt solid '.$color : '').'}';
        }
        return $css . "@media screen{body{padding:{$margin}mm}}";
    }
}
