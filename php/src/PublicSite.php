<?php
declare(strict_types=1);

namespace ReGen;

final class PublicSite
{
    private const INDEXABLE = ['/', '/resume-templates', '/resume-guide', '/privacy', '/terms'];

    /** Whether the admin has switched the Mochi preview on for visitors; the landing section and its menu link follow it. */
    public static function mochiVisible(): bool
    {
        static $visible = null;
        if ($visible !== null) return $visible;
        try {
            $mochi = (new MochiPolicy(Database::connection()))->settings();
            return $visible = (bool) ($mochi['enabled'] && $mochi['preview']);
        } catch (\Throwable) {
            return $visible = true;
        }
    }

    public static function isIndexable(string $path): bool
    {
        return in_array($path, self::INDEXABLE, true) && ($path !== '/terms' || Brand::LEGAL_REVIEWED);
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
            $schema = $base === '' ? '' : '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org']
                + self::breadcrumbs($base, [[InterfaceText::text('common.home', $language), $malay ? '/?lang=ms' : '/'], [InterfaceText::text('guide.title', $language), $path . ($malay ? '?lang=ms' : '')]]),
                JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . '</script>';
            PageRenderer::render($root, 'resume-guide.html', [
                '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($canonical) . '">',
                '{{LANDING_ALTERNATES}}' => self::alternateLinks($base, $path, $escape),
                '{{SOCIAL_TAGS}}' => self::socialTags($base, $canonical, $language, 'guide.title', 'guide.metaDescription', $escape),
                '{{PAGE_SCHEMA}}' => $schema,
            ] + $metadata);
        }

        if (in_array($path, ['/pricing', '/packages', '/pricing.html', '/packages.html'], true)) {
            $language = $_GET['lang'] ?? null;
            Http::redirect('/' . (in_array($language, ['en', 'ms'], true) ? '?lang=' . $language : '') . '#premium', 301);
        }
        if ($path === '/resume-templates') {
            $language = InterfaceText::language();
            header('Content-Language: ' . $language . '-MY');
            try { $templates = (new TemplateManagement(Database::connection()))->catalogue(); }
            catch (\Throwable) { $templates = []; }
            $cards = '';
            $listed = [];
            foreach ($templates as $template) {
                $id = $escape($template['id']);
                $name = $escape($template['name']);
                $premium = $template['tier'] === 'premium';
                $tierLabel = InterfaceText::html($premium ? 'kx.templates.premium' : 'kx.templates.basic', $language);
                $fit = ($language === 'en' && !empty($template['recommendedFor']))
                    ? '<p class="pub-gfit"><span>' . InterfaceText::html('kx.gallery.best', $language) . '</span> ' . $escape((string) $template['recommendedFor']) . '</p>' : '';
                $search = $escape(strtolower($template['name'] . ' ' . ($language === 'en' ? ($template['recommendedFor'] ?? '') : '')));
                $listed[] = $template['name'];
                $cards .= '<li class="pub-gitem" data-tier="' . ($premium ? 'premium' : 'basic') . '" data-search="' . $search . '">'
                    . '<a class="pub-gpreview" href="/demo/templates/' . $id . '" aria-label="' . InterfaceText::html('common.preview', $language) . ' ' . $name . '">'
                    . '<img src="/img/templates/' . $id . '-640.webp" srcset="/img/templates/' . $id . '-320.webp 320w, /img/templates/' . $id . '-640.webp 640w, /img/templates/' . $id . '-1280.webp 1280w" sizes="(min-width: 1100px) 280px, (min-width: 700px) 30vw, 46vw" width="640" height="905" alt="" loading="lazy" decoding="async"></a>'
                    . '<div class="pub-ginfo"><div class="pub-gtitle"><h2>' . $name . '</h2><span class="pub-tier" data-tier="' . ($premium ? 'premium' : 'basic') . '">' . $tierLabel . '</span></div>'
                    . $fit
                    . '<p class="pub-gactions"><a class="pub-textlink" href="/demo/templates/' . $id . '">' . InterfaceText::html('common.preview', $language) . '<span class="sr-only"> ' . $name . '</span></a>'
                    . '<a class="pub-textlink" href="/samples/' . $id . '.pdf">' . InterfaceText::html('kx.gallery.pdf', $language) . '<span class="sr-only"> ' . $name . '</span></a></p></div></li>';
            }
            $malay = $language === 'ms';
            $pageUrl = $base . $path . ($malay ? '?lang=ms' : '');
            $schema = $base === '' ? '' : '<script type="application/ld+json">' . json_encode([
                '@context' => 'https://schema.org',
                '@graph' => array_values(array_filter([
                    self::breadcrumbs($base, [[InterfaceText::text('common.home', $language), $malay ? '/?lang=ms' : '/'], [InterfaceText::text('kx.gallery.title', $language), $path . ($malay ? '?lang=ms' : '')]]),
                    $listed === [] ? null : ['@type' => 'ItemList', 'name' => InterfaceText::text('kx.gallery.meta', $language), 'url' => $pageUrl,
                        'numberOfItems' => count($listed), 'itemListElement' => array_map(static fn(string $name, int $i): array => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name], $listed, array_keys($listed))],
                ])),
            ], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . '</script>';
            PageRenderer::render($root, 'templates-gallery.html', [
                '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($pageUrl) . '">',
                '{{PAGE_ALTERNATES}}' => self::alternateLinks($base, $path, $escape),
                '{{PAGE_SCHEMA}}' => $schema,
                '{{PUBLIC_TEMPLATE_CARDS}}' => $cards ?: '<li class="pub-gnone" role="status">' . InterfaceText::html('public.heroUnavailable', $language) . '</li>',
                '{{PUBLIC_TEMPLATE_FILTER_STATE}}' => $cards === '' ? ' hidden' : '',
                '{{PUBLIC_TEMPLATE_COUNT}}' => (string) count($listed),
                '{{SOCIAL_TAGS}}' => self::socialTags($base, $pageUrl, $language, 'kx.gallery.meta', 'kx.gallery.metaDescription', $escape),
                '{{LANGUAGE}}' => $language . '-MY',
            ] + $metadata);
        }
        if ($path === '/') {
            $settings = [];
            $showMochi = true;
            $templateCount = count(TemplateCatalog::all());
            $catalogue = [];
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
                try { $catalogue = (new TemplateManagement($database))->catalogue(); $templateCount = count($catalogue); }
                catch (\Throwable) { /* Use the bundled catalogue when visibility settings are unavailable. */ }
            }
            $brand = Brand::display(trim((string) ($settings['appName'] ?? '')), Brand::NAME);
            $language = self::landingLanguage();
            $malay = $language === 'ms';
            $englishUrl = $base . '/';
            $malayUrl = $englishUrl . '?lang=ms';
            $landingUrl = $malay ? $malayUrl : $englishUrl;
            $locale = $language . '-MY';
            $socialImage = $base . ($malay ? '/img/social-preview-ms.png' : '/img/social-preview.png') . self::SOCIAL_IMAGE_VERSION;
            $siteId = $englishUrl . '#website';
            $siteSchema = $base === '' ? '' : self::landingSchema($base, $englishUrl, $landingUrl, $siteId, $socialImage, $language, $locale);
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
                '{{LANDING_TEMPLATE_SHOWCASE}}' => self::templateShowcase($catalogue, $escape, $language),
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
            $language = InterfaceText::language();
            $url = $base . $path . ($language === 'ms' ? '?lang=ms' : '');
            header('Content-Language: ' . $language . '-MY');
            PageRenderer::render($root, 'privacy.html', [
                '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($url) . '">',
                '{{PAGE_ALTERNATES}}' => self::alternateLinks($base, '/privacy', $escape),
                '{{SOCIAL_TAGS}}' => self::socialTags($base, $url, $language, 'privacyNotice.title', 'privacyNotice.intro', $escape),
                '{{LANGUAGE}}' => $language . '-MY',
            ] + $metadata);
        }
        if ($path === '/terms') {
            header('Cache-Control: private, no-store');
            $notice = Brand::LEGAL_REVIEWED ? '' : '<aside class="pub-notice" role="note"><strong>' . InterfaceText::html('terms.draftTitle') . '</strong><p>' . InterfaceText::html('terms.draft') . '</p></aside>';
            $language = InterfaceText::language();
            $url = $base . $path . ($language === 'ms' ? '?lang=ms' : '');
            header('Content-Language: ' . $language . '-MY');
            PageRenderer::render($root, 'terms.html', [
                '{{CANONICAL}}' => $base === '' ? '' : '<link rel="canonical" href="' . $escape($url) . '">',
                '{{SOCIAL_TAGS}}' => self::socialTags($base, $url, $language, 'terms.title', 'terms.metaDescription', $escape),
                '{{LANGUAGE}}' => $language . '-MY',
                '{{ROBOTS}}' => Brand::LEGAL_REVIEWED ? $metadata['{{ROBOTS}}'] : 'noindex,nofollow',
                '{{TERMS_DRAFT_NOTICE}}' => $notice,
            ] + $metadata + [
                '{{TERMS_CONTACT}}' => '<a href="mailto:' . Brand::SUPPORT_EMAIL . '">' . Brand::SUPPORT_EMAIL . '</a>',
                '{{TERMS_ALTERNATES}}' => self::alternateLinks($base, '/terms', $escape),
            ]);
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
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">';
            if ($base !== '' && Config::get('app.env') === 'production') {
                $xml = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                foreach (self::INDEXABLE as $publicPath) {
                    if (!self::isIndexable($publicPath)) continue;
                    $english = $base . $publicPath;
                    $malay = $english . '?lang=ms';
                    $alternates = '<xhtml:link rel="alternate" hreflang="en-MY" href="' . $xml($english) . '"/>'
                        . '<xhtml:link rel="alternate" hreflang="ms-MY" href="' . $xml($malay) . '"/>'
                        . '<xhtml:link rel="alternate" hreflang="x-default" href="' . $xml($english) . '"/>';
                    foreach ([$english, $malay] as $location) {
                        echo '<url><loc>' . $xml($location) . '</loc>' . $alternates . '</url>';
                    }
                }
            }
            echo '</urlset>';
            exit;
        }
    }

    /** Change when the sharing images change: social apps cache a preview by its address. */
    private const SOCIAL_IMAGE_VERSION = '?v=20261204';

    private static function landingSchema(string $base, string $englishUrl, string $landingUrl, string $siteId, string $socialImage, string $language, string $locale): string
    {
        $offers = [];
        try {
            $data = self::pricing();
            if (($data['success'] ?? false) && ($data['policy']['enabled'] ?? false) && ($data['policy']['showOnLanding'] ?? false)) {
                foreach (array_merge($data['sections']['hero']['items'] ?? [], $data['sections']['row']['items'] ?? []) as $item) {
                    $minor = (int) ($item['display_price_minor'] ?? $item['price_minor'] ?? 0);
                    if (empty($item['name'])) continue;
                    $offers[] = ['@type' => 'Offer', 'name' => (string) $item['name'], 'price' => number_format($minor / 100, 2, '.', ''),
                        'priceCurrency' => (string) ($item['currency'] ?? 'MYR'), 'availability' => 'https://schema.org/InStock',
                        'url' => $englishUrl . '#premium'];
                }
            }
        } catch (\Throwable) { /* Offers are optional. */ }
        $application = [
            '@type' => 'WebApplication',
            '@id' => $englishUrl . '#application',
            'name' => Brand::PRODUCT,
            'url' => $englishUrl,
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Any',
            'browserRequirements' => 'Requires a modern web browser',
            'description' => InterfaceText::text('kx.metaDescription', $language),
            'inLanguage' => ['en-MY', 'ms-MY'],
            'publisher' => ['@id' => $englishUrl . '#organization'],
            'audience' => ['@type' => 'Audience', 'audienceType' => 'Interns, fresh graduates and working professionals in Malaysia', 'geographicArea' => ['@type' => 'Country', 'name' => 'Malaysia']],
            'featureList' => ['Resume Studio', 'Cover Letter Studio', 'Assist Me and Refine Me AI writing help', 'K-Progress resume checklist', 'Resume templates with colour and typeface options', 'Mochi career companion', 'Resume and cover letter preview and PDF export'],
        ];
        if ($offers !== []) $application['offers'] = $offers;
        $faq = [];
        foreach (['Who', 'Price', 'Ai', 'Mochi', 'Phone', 'Pdf', 'Payment', 'Privacy', 'Delete'] as $topic) {
            $faq[] = ['@type' => 'Question', 'name' => InterfaceText::text('landing.faq' . $topic . 'Q', $language),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => InterfaceText::text('landing.faq' . $topic . 'A', $language)]];
        }
        return '<script type="application/ld+json">' . json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $englishUrl . '#organization',
                    'name' => Brand::PRODUCT,
                    'legalName' => Brand::COMPANY,
                    'url' => $englishUrl,
                    'logo' => $base . '/img/app-icon-512.png',
                    'email' => Brand::SUPPORT_EMAIL,
                    'sameAs' => [Brand::INSTAGRAM, Brand::THREADS],
                    'contactPoint' => [['@type' => 'ContactPoint', 'contactType' => 'customer support', 'email' => Brand::SUPPORT_EMAIL,
                        'availableLanguage' => ['en', 'ms']]],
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
                $application,
                ['@type' => 'FAQPage', '@id' => $landingUrl . '#faq', 'inLanguage' => $locale, 'mainEntity' => $faq],
                [
                    '@type' => 'WebPage',
                    '@id' => $landingUrl . '#webpage',
                    'url' => $landingUrl,
                    'name' => InterfaceText::text('kx.meta', $language),
                    'description' => InterfaceText::text('kx.metaDescription', $language),
                    'inLanguage' => $locale,
                    'isPartOf' => ['@id' => $siteId],
                    'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $socialImage, 'width' => 1200, 'height' => 630],
                ],
            ],
        ], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . '</script>';
    }

    /** Server-rendered template shelf so the designs are readable without JavaScript. */
    private static function templateShowcase(array $catalogue, callable $escape, string $language): string
    {
        if ($catalogue === []) return '';
        $byId = [];
        foreach ($catalogue as $template) $byId[$template['id']] = $template;
        $preferred = ['graduate', 'clarity', 'classic', 'executive', 'editorial', 'keystone'];
        $chosen = [];
        foreach ($preferred as $id) if (isset($byId[$id])) $chosen[] = $byId[$id];
        foreach ($catalogue as $template) {
            if (count($chosen) >= 6) break;
            if (!in_array($template, $chosen, true)) $chosen[] = $template;
        }
        $html = '';
        foreach (array_slice($chosen, 0, 6) as $template) {
            $id = $escape((string) $template['id']);
            $name = $escape((string) $template['name']);
            $premium = ($template['tier'] ?? '') === 'premium';
            $tier = InterfaceText::html($premium ? 'kx.templates.premium' : 'kx.templates.basic', $language);
            $html .= '<li class="kx-tpl" data-tier="' . ($premium ? 'premium' : 'basic') . '">'
                . '<a href="/demo/templates/' . $id . '" aria-label="' . InterfaceText::html('common.preview', $language) . ' ' . $name . '">'
                . '<img src="/img/templates/' . $id . '-320.webp" srcset="/img/templates/' . $id . '-320.webp 320w, /img/templates/' . $id . '-640.webp 640w" sizes="(min-width: 1100px) 150px, 42vw" width="320" height="453" alt="" loading="lazy" decoding="async">'
                . '<span class="kx-tpl-name">' . $name . '</span><span class="kx-tpl-tier">' . $tier . '</span></a></li>';
        }
        return $html;
    }

    /** Open Graph and X tags for a public reading page, in the language the page is written in. */
    private static function socialTags(string $base, string $url, string $language, string $titleKey, string $descriptionKey, callable $escape): string
    {
        $malay = $language === 'ms';
        $title = InterfaceText::text($titleKey, $language) . ' | ' . Brand::NAME;
        $description = InterfaceText::text($descriptionKey, $language);
        $tags = [
            ['property', 'og:type', 'website'], ['property', 'og:site_name', Brand::NAME],
            ['property', 'og:title', $title], ['property', 'og:description', $description],
            ['property', 'og:locale', $malay ? 'ms_MY' : 'en_MY'], ['property', 'og:locale:alternate', $malay ? 'en_MY' : 'ms_MY'],
            ['name', 'twitter:card', 'summary_large_image'], ['name', 'twitter:title', $title], ['name', 'twitter:description', $description],
        ];
        if ($base !== '') {
            $image = $base . ($malay ? '/img/social-preview-ms.png' : '/img/social-preview.png') . self::SOCIAL_IMAGE_VERSION;
            array_push($tags, ['property', 'og:url', $url], ['property', 'og:image', $image], ['property', 'og:image:width', '1200'],
                ['property', 'og:image:height', '630'], ['property', 'og:image:alt', InterfaceText::text('landing.socialAlt', $language)],
                ['name', 'twitter:image', $image]);
        }
        return implode("\n  ", array_map(static fn(array $tag): string => '<meta ' . $tag[0] . '="' . $tag[1] . '" content="' . $escape($tag[2]) . '">', $tags));
    }

    private static function breadcrumbs(string $base, array $trail): array
    {
        $items = [];
        foreach ($trail as $index => [$name, $path]) {
            $items[] = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $name, 'item' => $base . $path];
        }
        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    private static function alternateLinks(string $base, string $path, callable $escape): string
    {
        if ($base === '') return '';
        $url = $base . $path;
        $links = '';
        foreach (['en'=>$url, 'en-MY'=>$url, 'ms-MY'=>$url . '?lang=ms', 'x-default'=>$url] as $locale => $alternate) {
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
