<?php
declare(strict_types=1);

namespace ReGen;

final class PublicSite
{
    private const INDEXABLE = ['/', '/resume-templates', '/resume-guide', '/privacy'];

    public static function isIndexable(string $path): bool
    {
        return in_array($path, self::INDEXABLE, true);
    }

    public static function landingLanguage(): string
    {
        return ($_GET['lang'] ?? null) === 'ms' ? 'ms' : 'en';
    }

    public static function dispatch(string $root): void
    {
        $path = Http::path();
        if (!in_array(Http::method(), ['GET', 'HEAD'], true)) return;
        $base = rtrim((string) Config::get('app.url', ''), '/');
        $validBase = filter_var($base, FILTER_VALIDATE_URL)
            && in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true);
        $base = $validBase ? $base : '';
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $metadata = [
            '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($base . $path) . '">',
            '{{ROBOTS}}' => Config::get('app.env') === 'production' ? 'index,follow,max-image-preview:large' : 'noindex,nofollow',
        ];

        if ($path === '/favicon.ico') {
            foreach ([$root . '/public/favicon.ico', $root . '/favicon.ico'] as $icon) {
                if (!is_file($icon)) continue;
                header('Content-Type: image/x-icon');
                header('Content-Length: ' . filesize($icon));
                header('Cache-Control: public, max-age=86400');
                if (Http::method() === 'GET') readfile($icon);
                exit;
            }
            Http::html('Icon not found.', 404);
        }

        if ($path === '/resume-guide') {
            $language = self::landingLanguage();
            $malay = $language === 'ms';
            $canonical = $base . $path . ($malay ? '?lang=ms' : '');
            header('Content-Language: ' . $language . '-MY');
            PageRenderer::render($root, 'resume-guide.html', [
                '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($canonical) . '">',
                '{{LANDING_ALTERNATES}}' => self::alternateLinks($base, $path, $escape),
            ] + $metadata);
        }

        if (in_array($path, ['/pricing', '/packages', '/pricing.html', '/packages.html'], true)) {
            $language = $_GET['lang'] ?? null;
            Http::redirect('/' . (in_array($language, ['en', 'ms'], true) ? '?lang=' . $language : '') . '#premium', 301);
        }
        if ($path === '/resume-templates') {
            try { $templates = (new TemplateManagement(Database::connection()))->catalogue(); }
            catch (\Throwable) { $templates = []; }
            $cards = '';
            foreach ($templates as $template) {
                $id = $escape($template['id']);
                $name = $escape($template['name']);
                $premium = $template['tier'] === 'premium';
                $cards .= '<article class="public-template" data-tier="' . ($premium ? 'premium' : 'basic') . '">'
                    . '<img src="/img/templates/' . $id . '-320.webp" srcset="/img/templates/' . $id . '-320.webp 320w, /img/templates/' . $id . '-640.webp 640w" sizes="(min-width: 900px) 265px, (min-width: 600px) 42vw, 80vw" width="320" height="453" alt="" loading="lazy">'
                    . '<div><h2>' . $name . '</h2>' . ($premium ? '<p class="public-premium">' . InterfaceText::html('public.designPremium') . '</p>' : '')
                    . '<a class="text-link" href="/demo/templates/' . $id . '" aria-label="' . InterfaceText::html('common.preview') . ' ' . $name . '">' . InterfaceText::html('common.preview') . '</a>'
                    . ' <a class="text-link" href="/samples/' . $id . '.pdf" aria-label="PDF: ' . $name . '">PDF</a></div></article>';
            }
            PageRenderer::render($root, 'templates-gallery.html', $metadata + [
                '{{PUBLIC_TEMPLATE_CARDS}}' => $cards ?: '<p role="status">' . InterfaceText::html('public.heroUnavailable') . '</p>',
                '{{PUBLIC_TEMPLATE_FILTER_STATE}}' => $cards === '' ? ' hidden' : '',
            ]);
        }
        if ($path === '/') {
            $settings = [];
            $showMochi = true;
            $templateCount = count(TemplateCatalog::all());
            try { $database = Database::connection(); }
            catch (\Throwable) { $database = null; }
            if ($database !== null) {
                try { $settings = (new AdminRepository($database))->settings(); }
                catch (\Throwable) { /* Keep public information available if settings are unavailable. */ }
                try {
                    $mochi = (new MochiPolicy($database))->settings();
                    $showMochi = $mochi['enabled'] && $mochi['preview'];
                }
                catch (\Throwable) { /* The supplied product mockup works without live services. */ }
                try { $templateCount = count((new TemplateManagement($database))->catalogue()); }
                catch (\Throwable) { /* Use the bundled catalogue when visibility settings are unavailable. */ }
            }
            $brand = Brand::display(trim((string) ($settings['appName'] ?? '')), Brand::NAME);
            $language = self::landingLanguage();
            $malay = $language === 'ms';
            $englishUrl = $base . '/';
            $malayUrl = $englishUrl . '?lang=ms';
            $landingUrl = $malay ? $malayUrl : $englishUrl;
            $locale = $language . '-MY';
            $socialImage = $base . ($malay ? '/img/social-preview-ms.png' : '/img/social-preview.png');
            $siteId = $englishUrl . '#website';
            $siteSchema = $base === '' ? '' : '<script type="application/ld+json">' . json_encode([
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Organization',
                        '@id' => $englishUrl . '#organization',
                        'name' => Brand::PRODUCT,
                        'legalName' => Brand::COMPANY,
                        'url' => $englishUrl,
                        'logo' => $base . '/img/app-icon-512.png',
                    ],
                    [
                        '@type' => 'WebSite',
                        '@id' => $siteId,
                        'name' => Brand::PRODUCT,
                        'alternateName' => Brand::NAME,
                        'url' => $englishUrl,
                        'inLanguage' => ['en-MY', 'ms-MY'],
                        'publisher' => ['@id' => $englishUrl . '#organization'],
                    ],
                    [
                        '@type' => 'WebPage',
                        '@id' => $landingUrl . '#webpage',
                        'url' => $landingUrl,
                        'name' => InterfaceText::text('landing.meta', $language),
                        'description' => InterfaceText::text('landing.metaDescription', $language),
                        'inLanguage' => $locale,
                        'isPartOf' => ['@id' => $siteId],
                        'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $socialImage, 'width' => 1200, 'height' => 630],
                    ],
                ],
            ], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . '</script>';
            header('Content-Language: ' . $language . '-MY');
            header('Cache-Control: ' . (isset($_GET['lang']) ? 'private, no-store' : 'public, max-age=0, must-revalidate'));
            header_remove('Pragma');
            $switchLanguage = $malay ? 'en' : 'ms';
            $switchLabel = $malay ? 'EN' : 'BM';
            PageRenderer::render($root, 'landing.html', [
                '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($landingUrl) . '">',
                '{{LANDING_ALTERNATES}}' => self::alternateLinks($base, '/', $escape),
                '{{LANDING_SCHEMA}}' => $siteSchema,
                '{{LANDING_HOME}}' => $malay ? '/?lang=ms' : '/',
                '{{GUIDE_URL}}' => $malay ? '/resume-guide?lang=ms' : '/resume-guide',
                '{{LANDING_LANGUAGE_LINK}}' => '<a class="language-link" href="/?lang=' . $switchLanguage . '" hreflang="'
                    . $switchLanguage . '-MY" lang="' . $switchLanguage . '" data-language-switch aria-label="' . $switchLabel
                    . ' · ' . ($malay ? 'English' : 'Bahasa Melayu') . '">' . $switchLabel . '</a>',
                '{{BRAND_NAME}}' => $escape($brand),
                '{{MOCHI_SHOWCASE_VISIBILITY}}' => $showMochi ? '' : ' hidden',
                '{{LANDING_EXPLORE}}' => InterfaceText::html($showMochi ? 'landing.explore' : 'landing.exploreAi', $language),
                '{{LANDING_EXPLORE_LINK}}' => $showMochi ? '#mochi-tool' : '#ai-writing',
                '{{LANDING_INTRO}}' => InterfaceText::html($showMochi ? 'landing.intro' : 'landing.introAi', $language),
                '{{LANDING_TEMPLATE_TITLE}}' => InterfaceText::html($templateCount >= 15 ? 'landing.templateTitleCount' : 'landing.templateTitle', $language),
                '{{LANDING_TEMPLATES_LINK}}' => $malay ? '/resume-templates?lang=ms' : '/resume-templates',
                '{{SITE_URL}}' => $escape($landingUrl),
                '{{SOCIAL_IMAGE}}' => $escape($socialImage),
                '{{OG_LOCALE}}' => $malay ? 'ms_MY' : 'en_MY',
                '{{OG_ALTERNATE}}' => $malay ? 'en_MY' : 'ms_MY',
            ] + $metadata);
        }
        if ($path === '/design-system' && in_array(Config::get('app.env'), ['development','test','testing'], true)) {
            header('Cache-Control: no-store');
            PageRenderer::render($root, 'design-system.html');
        }
        if ($path === '/offline') {
            PageRenderer::render($root, 'offline.html');
        }
        if ($path === '/privacy') {
            header('Cache-Control: private, no-store');
            PageRenderer::render($root, 'privacy.html', $metadata);
        }
        if ($path === '/site/pricing.json') {
            header('Cache-Control: no-store');
            Http::json(self::pricing((int)($_GET['page'] ?? 1),(int)($_GET['heroPage']??1),(int)($_GET['rowPage']??1)));
        }
        if ($path === '/site/mochi.json') {
            header('Cache-Control: no-store');
            try {
                Http::json(self::mochiPreview());
            } catch (\Throwable) {
                Http::json(['available'=>false], 503);
            }
        }
        if ($path === '/site/templates.json') {
            header('Cache-Control: no-store');
            header('X-Robots-Tag: noindex');
            Http::json(['templates' => (new TemplateManagement(Database::connection()))->catalogue(), 'sample' => TemplateCatalog::sample('modern')]);
        }
        if (preg_match('#^/demo/(templates|letters)/([a-z]+)$#D', $path, $matches)) {
            header('X-Robots-Tag: noindex, nofollow');
            if (!TemplateCatalog::valid($matches[2]) || !(new TemplateManagement(Database::connection()))->selectable($matches[2])) Http::html('Template not found.', 404);
            $sample = TemplateCatalog::sample($matches[2]);
            header('Cache-Control: public, max-age=3600');
            $html = $matches[1] === 'letters'
                ? CoverLetterTemplate::buildHtml($sample, TemplateCatalog::sampleLetter())
                : ResumeTemplate::buildHtml($sample);
            Http::html(TemplateCatalog::browserHtml($html));
        }
        if ($path === '/robots.txt') {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            if (Config::get('app.env') !== 'production') {
                echo "User-agent: *\nDisallow: /\n";
            } else {
                echo "User-agent: *\nAllow: /\n";
                $private = array_merge(array_keys(Routes::PAGES), ['/api/', '/demo/', '/site/', '/offline', '/payments', '/token-activity']);
                foreach ($private as $route) echo 'Disallow: ' . $route . "\n";
                if ($base !== '') echo 'Sitemap: ' . $base . "/sitemap.xml\n";
            }
            exit;
        }
        if ($path === '/sitemap.xml') {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            if ($base !== '' && Config::get('app.env') === 'production') {
                foreach (self::INDEXABLE as $publicPath) {
                    echo '<url><loc>' . htmlspecialchars($base . $publicPath, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
                }
                echo '<url><loc>' . htmlspecialchars($base . '/?lang=ms', ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
                echo '<url><loc>' . htmlspecialchars($base . '/resume-guide?lang=ms', ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
            }
            echo '</urlset>';
            exit;
        }
    }

    private static function alternateLinks(string $base, string $path, callable $escape): string
    {
        if ($base === '') return '';
        $url = $base . $path;
        $links = '';
        foreach (['en-MY'=>$url, 'ms-MY'=>$url . '?lang=ms', 'x-default'=>$url] as $locale => $alternate) {
            $links .= '<link rel="alternate" hreflang="' . $locale . '" href="' . $escape($alternate) . '">' . "\n  ";
        }
        return $links;
    }

    private static function mochiPreview(): array
    {
        $settings = (new MochiPolicy(Database::connection()))->settings();
        return ['available'=>$settings['preview'] && MochiPolicy::available($settings),'health'=>$settings['health'],
            'autoplay'=>$settings['autoplay'],'sound'=>$settings['sound'],'pace'=>$settings['pace'],'naps'=>$settings['naps']];
    }

    private static function pricing(int $page=1,int $heroPage=1,int $rowPage=1): array
    {
        try {
            $db=Database::connection();$store=new TokenStore($db);$policy=$store->policy();
            $show=$policy['enabled']&&$policy['showOnLanding'];$empty=['items'=>[],'total'=>0,'page'=>1,'pageSize'=>12];
            return ['success'=>true,'policy'=>$policy,'prices'=>(new FeaturePricing($db))->all(),'sections'=>$show?$store->sections(true,null,$heroPage,$rowPage):['hero'=>$empty,'row'=>$empty],...($show?$store->packages(false,$page,true):$empty)];
        } catch (\Throwable) {
            return ['success'=>false,'policy'=>['enabled'=>false,'title'=>'Kerjayaku packages','description'=>'Plans for your next application.','notice'=>'Packages are currently unavailable.'],'items'=>[],'prices'=>[],'total'=>0,'page'=>1];
        }
    }
}
