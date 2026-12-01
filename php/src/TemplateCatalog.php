<?php

declare(strict_types=1);

namespace ReGen;



final class TemplateCatalog

{

    public static function all(): array

    {

        $all = [
            ['id'=>'classic','name'=>'Classic','tier'=>'basic','fontKey'=>'garamond','description'=>'A centred book-style masthead, spaced capitals and fine rules in the tradition of a printed CV.','recommendedFor'=>'General and corporate applications','accent'=>'#283342','font'=>'EB Garamond','style'=>'classic','photo'=>false,'layout'=>'stack','dates'=>'right'],
            ['id'=>'modern','name'=>'Modern','tier'=>'basic','fontKey'=>'sans','description'=>'Name on the left and contact details on the right, with short colour bars under each heading.','recommendedFor'=>'Business and technology','accent'=>'#1f5a7a','font'=>'Inter','style'=>'modern','photo'=>false,'layout'=>'split','dates'=>'right'],
            ['id'=>'minimal','name'=>'Minimal','tier'=>'basic','fontKey'=>'lato','description'=>'Section names sit in a quiet left column, leaving one clean column for your experience.','recommendedFor'=>'Concise, focused applications','accent'=>'#3d3d3d','font'=>'Lato','style'=>'minimal','photo'=>false,'layout'=>'side','dates'=>'right'],
            ['id'=>'heritage','name'=>'Heritage','tier'=>'basic','fontKey'=>'serif','description'=>'A formal serif masthead with centred headings framed by fine rules.','recommendedFor'=>'Established professions','accent'=>'#2f4a3d','font'=>'DejaVu Serif','style'=>'heritage','photo'=>false,'layout'=>'stack','dates'=>'right'],
            ['id'=>'essential','name'=>'Essential','tier'=>'basic','fontKey'=>'source','description'=>'A portrait introduction with soft tinted heading bands that keep each section easy to find.','recommendedFor'=>'Applications that request a photo','accent'=>'#2b4a6b','font'=>'Source Sans 3','style'=>'essential','photo'=>true,'layout'=>'stack','dates'=>'right'],
            ['id'=>'graduate','name'=>'Graduate','tier'=>'basic','fontKey'=>'sans','description'=>'A centred academic masthead that puts education and projects first, with skills on compact lines.','recommendedFor'=>'Students and early careers','accent'=>'#1d6b63','font'=>'Inter','style'=>'graduate','photo'=>false,'layout'=>'stack','dates'=>'right'],
            ['id'=>'clarity','name'=>'Clarity','tier'=>'basic','fontKey'=>'source','description'=>'A coloured name, crisp ruled headings and dates on their own line for fast scanning on a phone or screen.','recommendedFor'=>'Internships and first jobs','accent'=>'#7a2e3a','font'=>'Source Sans 3','style'=>'clarity','photo'=>false,'layout'=>'stack','dates'=>'below'],
            ['id'=>'executive','name'=>'Executive','tier'=>'premium','fontKey'=>'baskerville','description'=>'A heavy top rule, split masthead and spaced small capitals for an assured, senior presence.','recommendedFor'=>'Leadership and management','accent'=>'#1f3550','font'=>'Libre Baskerville','style'=>'executive','photo'=>false,'layout'=>'split','dates'=>'right'],
            ['id'=>'editorial','name'=>'Editorial','tier'=>'premium','fontKey'=>'garamond','description'=>'A large literary nameplate with serif section names set in a margin column.','recommendedFor'=>'Writing and communications','accent'=>'#6b3a2e','font'=>'EB Garamond','style'=>'editorial','photo'=>false,'layout'=>'side','dates'=>'right'],
            ['id'=>'precision','name'=>'Precision','tier'=>'premium','fontKey'=>'source','description'=>'Spaced capital headings in a narrow margin column, square bullets and a dense technical rhythm.','recommendedFor'=>'Technical and analytical roles','accent'=>'#2c3e50','font'=>'Source Sans 3','style'=>'precision','photo'=>false,'layout'=>'side','dates'=>'right'],
            ['id'=>'horizon','name'=>'Horizon','tier'=>'premium','fontKey'=>'source','description'=>'A softly tinted header band with your portrait, open headings and generous spacing.','recommendedFor'=>'Client-facing photo applications','accent'=>'#1e6468','font'=>'Source Sans 3','style'=>'horizon','photo'=>true,'layout'=>'banner-tint','dates'=>'right'],
            ['id'=>'signature','name'=>'Signature','tier'=>'premium','fontKey'=>'garamond','description'=>'A centred serif nameplate, double rule, spaced small-capital headings and dash bullets.','recommendedFor'=>'Senior individual contributors','accent'=>'#5c2e45','font'=>'EB Garamond','style'=>'signature','photo'=>false,'layout'=>'stack','dates'=>'right'],
            ['id'=>'atlas','name'=>'Atlas','tier'=>'premium','fontKey'=>'lato','description'=>'A strong top rule, portrait masthead and colour bars that mark each section.','recommendedFor'=>'Operations photo applications','accent'=>'#1f5670','font'=>'Lato','style'=>'atlas','photo'=>true,'layout'=>'stack','dates'=>'right'],
            ['id'=>'meridian','name'=>'Meridian','tier'=>'premium','fontKey'=>'baskerville','description'=>'Dates set in a left timeline column beside each role, with centred book typography.','recommendedFor'=>'Finance and advisory','accent'=>'#4a4033','font'=>'Libre Baskerville','style'=>'meridian','photo'=>false,'layout'=>'gutter','dates'=>'gutter'],
            ['id'=>'keystone','name'=>'Keystone','tier'=>'premium','fontKey'=>'source','description'=>'A solid colour header band with white type, strong role titles and room for technical detail.','recommendedFor'=>'Engineering and specialist roles','accent'=>'#24524a','font'=>'Source Sans 3','style'=>'keystone','photo'=>false,'layout'=>'banner','dates'=>'right'],
            ['id'=>'counsel','name'=>'Counsel','tier'=>'premium','fontKey'=>'serif','description'=>'A formal centred masthead with section names framed between double fine rules.','recommendedFor'=>'Legal and public-sector applications','accent'=>'#2f3547','font'=>'DejaVu Serif','style'=>'counsel','photo'=>false,'layout'=>'stack','dates'=>'right'],
            ['id'=>'impact','name'=>'Impact','tier'=>'premium','fontKey'=>'sans','description'=>'A dark header band with your portrait, bold rules and a confident role hierarchy.','recommendedFor'=>'Commercial photo applications','accent'=>'#2a2530','font'=>'Inter','style'=>'impact','photo'=>true,'layout'=>'banner','dates'=>'right'],
            ['id'=>'cascade','name'=>'Cascade','tier'=>'premium','fontKey'=>'lato','description'=>'Section names in a margin column, divided from your content by a fine colour rule.','recommendedFor'=>'Product, marketing and design','accent'=>'#2e5d8a','font'=>'Lato','style'=>'cascade','photo'=>false,'layout'=>'side-rule','dates'=>'right'],
            ['id'=>'pinnacle','name'=>'Pinnacle','tier'=>'premium','fontKey'=>'baskerville','description'=>'A deep navy header band with serif type and spaced capital headings for senior applications.','recommendedFor'=>'Directors and senior specialists','accent'=>'#1d2b45','font'=>'Libre Baskerville','style'=>'pinnacle','photo'=>false,'layout'=>'banner','dates'=>'right'],
            ['id'=>'vertex','name'=>'Vertex','tier'=>'premium','fontKey'=>'sans','description'=>'A modern timeline: dates in a left column, a coloured name and clean ruled headings.','recommendedFor'=>'Consulting, research and project roles','accent'=>'#5a3d8a','font'=>'Inter','style'=>'vertex','photo'=>false,'layout'=>'gutter','dates'=>'gutter'],
        ];

        foreach ($all as &$template) $template['recommendedOrder'] = Sanitizer::sectionOrder(self::recommendedOrder($template['id']));

        unset($template);

        return $all;

    }

    private static function recommendedOrder(string $id): array

    {

        return match ($id) {

            'graduate','clarity' => ['summary','education','projects','experience','skills'],

            'heritage' => ['summary','education','experience','skills'],

            'precision','keystone' => ['summary','skills','experience','projects','education'],

            'executive','impact','pinnacle' => ['summary','achievements','experience','skills','education'],

            'editorial' => ['summary','projects','experience','education','skills'],

            default => ['summary','experience','education','skills','certifications'],

        };

    }

    public static function sample(string $id): array

    {

        return [

            'templateId'=>$id,

            'sectionOrder'=>self::get($id)['recommendedOrder'],

            'personal'=>['fullName'=>'Zamir Zaini', 'jobTitle'=>'Operations Specialist', 'email'=>'zamir@example.com', 'phone'=>'+60 12 345 6789', 'address'=>'Melaka, Malaysia', 'photoBase64'=>self::get($id)['photo'] ? self::samplePortrait() : ''],

            'summary'=>'Operations specialist with experience coordinating projects, improving team processes and turning business data into practical decisions. Brings clear communication and a structured approach to every project.',

            'experience'=>[

                ['jobTitle'=>'Operations Specialist', 'company'=>'Syarikat Contoh', 'startDate'=>'2022-06', 'endDate'=>'Present', 'bullets'=>['Coordinated cross-functional projects and maintained delivery schedules for a team of 12.', 'Created weekly reporting dashboards to help managers identify process bottlenecks.', 'Documented operating procedures and supported onboarding for new colleagues.']],

                ['jobTitle'=>'Project Coordinator', 'company'=>'Fieldwork Studio', 'startDate'=>'2020-07', 'endDate'=>'2022-05', 'bullets'=>['Managed project documentation and communicated progress to internal stakeholders.', 'Organized client meetings and tracked actions through to completion.']],

            ],

            'education'=>[['degree'=>'Bachelor of Business Administration', 'institution'=>'Universiti Malaya', 'startDate'=>'2016-09', 'endDate'=>'2020-06']],

            'skills'=>['technical'=>'Data analysis, project coordination, process documentation', 'software'=>'Microsoft Excel, Power BI, Asana', 'interpersonal'=>'Communication, problem solving, teamwork'],

            'certifications'=>['Project Management Fundamentals, 2023'],

        ];

    }



    private static function samplePortrait(): string
    {
        $root = dirname(__DIR__, 2);
        $file = is_file($root.'/public/img/sample-portrait.png') ? $root.'/public/img/sample-portrait.png' : $root.'/img/sample-portrait.png';
        return is_file($file) ? 'data:image/png;base64,'.base64_encode((string)file_get_contents($file)) : '';
    }

    public static function valid(mixed $id): bool

    {

        return is_string($id) && in_array($id, array_column(self::all(), 'id'), true);

    }

    public static function sampleLetter(): array

    {

        return [

            'recipient' => 'Hiring Manager', 'company' => 'Syarikat Contoh', 'role' => 'Operations Specialist',

            'body' => "I am applying for the Operations Specialist opportunity at Syarikat Contoh.\n\nMy experience coordinating projects, preparing reports and documenting team processes has given me a practical understanding of reliable operations. I would bring a structured and collaborative approach to your team.\n\nI would welcome the opportunity to discuss how my experience could contribute to your organisation. Thank you for considering my application.",

        ];

    }

    public static function get(mixed $id): array

    {

        foreach (self::all() as $template) if ($template['id'] === $id) return $template;

        return self::all()[0];

    }

    public static function css(mixed $id, mixed $preferences = []): string

    {

        return DocumentStyle::base($id, $preferences);

    }



    public static function fontStack(string $font): string

    {

        return DocumentFonts::stack($font);

    }



    /** Losslessly compressed browser faces preserve the original PDF typography. */

    public static function browserHtml(string $html): string

    {

        foreach (array_merge(array_column(DocumentFonts::all(), 'regular'), array_column(DocumentFonts::all(), 'bold')) as $face) {

            $html = str_replace('/fonts/' . $face . '.ttf") format("truetype")', '/fonts/' . $face . '.woff2") format("woff2")', $html);

        }

        return (string) preg_replace_callback('~@font-face\{[^}]+\}~', static fn(array $match): string => rtrim($match[0], '}') . ';font-display:swap}', $html);

    }



    /** Only validated, finite options are interpolated into document CSS. */

    public static function appearanceCss(mixed $id, mixed $preferences): string

    {

        return DocumentStyle::appearance($id, $preferences);

    }

}

