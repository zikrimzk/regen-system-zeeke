<?php
declare(strict_types=1);

namespace ReGen;

final class PageRenderer
{
    public static function render(string $root, string $file, array $replacements = [], int $status = 200): never
    {
        foreach ([$root . '/php/views/', $root . '/_app/views/'] as $directory) {
            $path = $directory . $file;
            if (is_file($path)) {
                $html = (string) file_get_contents($path);
                $html = preg_replace('/<link\b[^>]*\brel="icon"[^>]*>/i', '', $html) ?? $html;
                $favicon = '<link rel="icon" type="image/x-icon" sizes="16x16 32x32 48x48 64x64" href="/favicon.ico">';
                $html = str_replace('</head>', $favicon . '</head>', $html);
                $html = str_replace('href="/img/apple-touch-icon.png"', 'href="/img/apple-touch-icon.png?v=kerjayaku-k1"', $html);
                $publicLocale = in_array($file, ['landing.html', 'resume-guide.html'], true);
                $language = $publicLocale ? PublicSite::landingLanguage() : InterfaceText::language();
                $readingPath = match ($file) {
                    'privacy.html' => '/privacy',
                    'terms.html' => '/terms',
                    'resume-guide.html' => '/resume-guide',
                    'templates-gallery.html' => '/resume-templates',
                    default => null,
                };
                if ($readingPath !== null) {
                    $html = str_replace('{{PUBLIC_READING_HEADER}}', (string) file_get_contents($directory . 'public-reading-header.html'), $html);
                    $replacements += [
                        '{{READING_HOME}}' => $language === 'ms' ? '/?lang=ms' : '/',
                        '{{READING_EN_URL}}' => $readingPath . ($file === 'resume-guide.html' ? '' : '?lang=en'),
                        '{{READING_MS_URL}}' => $readingPath . '?lang=ms',
                        '{{READING_EN_CURRENT}}' => $language === 'en' ? ' aria-current="page"' : '',
                        '{{READING_MS_CURRENT}}' => $language === 'ms' ? ' aria-current="page"' : '',
                    ];
                }
                if (str_contains($html, '{{AUTH_CAROUSEL}}')) {
                    $html = str_replace('{{AUTH_CAROUSEL}}', (string) file_get_contents($directory . 'auth-carousel.html'), $html);
                }
                if (str_contains($html, '{{PUBLIC_HEADER}}')) {
                    $header = (string) file_get_contents($directory . 'public-header.html');
                    $isLanding = $file === 'landing.html';
                    $header = strtr($header, [
                        '{{MOCHI_NAV}}' => PublicSite::mochiVisible() ? '' : ' hidden',
                        '{{HEADER_HOME}}' => $isLanding ? '{{LANDING_HOME}}' : ($readingPath !== null ? '{{READING_HOME}}' : ($language === 'ms' ? '/?lang=ms' : '/')),
                        '{{HEADER_LANG}}' => $isLanding ? '{{LANDING_LANGUAGE_LINK}}' : ($readingPath !== null
                            ? '<nav class="policy-languages" aria-label="{{i18n.privacyNotice.languages}}"><a href="{{READING_EN_URL}}" hreflang="en-MY" lang="en" data-language-switch{{READING_EN_CURRENT}}>EN</a><a href="{{READING_MS_URL}}" hreflang="ms-MY" lang="ms" data-language-switch{{READING_MS_CURRENT}}>BM</a></nav>'
                            : '{{LANGUAGE_LINK}}'),
                    ]);
                    if ($language === 'ms') {
                        $header = str_replace(['href="/#', 'href="/resume-templates"', 'href="/resume-guide"'],
                            ['href="/?lang=ms#', 'href="/resume-templates?lang=ms"', 'href="/resume-guide?lang=ms"'], $header);
                    }
                    $html = str_replace('{{PUBLIC_HEADER}}', $header, $html);
                }
                if (str_contains($html, '{{PUBLIC_FOOTER}}')) {
                    $footer = (string) file_get_contents($directory . 'public-footer.html');
                    if ($publicLocale && $language === 'ms') {
                        $footer = str_replace('href="/#', 'href="/?lang=ms#', $footer);
                        $footer = str_replace('href="/"', 'href="/?lang=ms"', $footer);
                    }
                    $html = str_replace('{{PUBLIC_FOOTER}}', $footer, $html);
                    $replacements['{{PUBLIC_REGISTRATION}}'] = Brand::REGISTRATION;
                    $replacements['{{PUBLIC_YEAR}}'] = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y');
                    if (!str_contains($html, '/css/site.css')) {
                        $html = str_replace('</head>', '<link rel="stylesheet" href="/css/public-footer.css"></head>', $html);
                    }
                }
                $replacements += PublicProduct::screenshots($root, $file, $language);
                if ($file === 'login.html') $replacements['{{COMMERCIAL_SUPPORT}}'] = PublicProduct::supportContact();
                if ($file === 'privacy.html') {
                    $replacements += [
                        '{{PRIVACY_CONTACT}}' => PublicProduct::supportContact('privacyNotice.emailAction')
                            ?: '<a href="/support">' . InterfaceText::html('privacyNotice.supportAction', $language) . '</a>',
                    ];
                }
                $replacements += ['{{LANGUAGE}}'=>$publicLocale ? $language . '-MY' : $language, '{{LANGUAGE_LINK}}'=>InterfaceText::languageLink(),
                    '{{BRAND_NAME}}'=>Brand::NAME, '{{PRODUCT_WORDMARK}}'=>Brand::wordmark(), '{{PUBLIC_COMPANY}}'=>Brand::COMPANY];
                if ($file === 'admin.html') {
                    $replacements['{{ADMIN_NAVIGATION}}'] = Navigation::adminMarkup();
                    $replacements['{{PRODUCT_COMPACT_MARK}}'] = Brand::compactMark();
                }
                if ($file === 'admin-login.html') {
                    $replacements['{{CANDIDATE_ORIGIN}}'] = DeploymentSurface::candidatePath('');
                }
                if (!in_array($file,['offline.html','not-found.html','privacy.html','terms.html','resume-guide.html'],true)) $html=str_replace('</head>','<script src="/js/realtime.js" defer></script></head>',$html);
                if (str_contains($html,'/js/pdf-pages.js'))$html=str_replace('</head>','<link rel="stylesheet" href="/css/pdf-pages.css"></head>',$html);
                if (str_contains($html,'{{WORKSPACE_HEADER}}')) {
                    $destination = Navigation::workspaceActive($file);
                    $studio = in_array($file, ['builder.html', 'cover-letters.html'], true);
                    $replacements += [
                        '{{PROFILE_H1}}'=>InterfaceText::html('nav.profile'),
                    ];
                    if (in_array($destination, Navigation::UPCOMING, true)) {
                        $replacements['{{UPCOMING_TITLE}}'] = InterfaceText::html(Navigation::WORKSPACE[$destination][1]);
                        $replacements['{{UPCOMING_DESCRIPTION}}'] = InterfaceText::html('upcoming.' . $destination);
                    }
                    $replacements += [
                        '{{WORKSPACE_HEADER}}' => $studio ? '' : WorkspaceShell::header($file),
                        '{{STUDIO_BACK}}' => $studio ? WorkspaceShell::studioBack() : '',
                        '{{STUDIO_MOCHI_CONTROLS}}' => $studio ? WorkspaceShell::mochiHeaderControls(true) : '',
                        '{{STORE_NAVIGATION}}' => str_contains($html, '{{STORE_NAVIGATION}}') ? WorkspaceShell::storeNavigation() : '',
                    ];
                    $mobile = $studio ? '' : WorkspaceShell::mobileNavigation($file);
                    if ($mobile !== '') $html=preg_replace('/(<body\b[^>]*\bclass=")([^"]*)/i','$1has-mobile-nav $2',$html,1) ?? $html;
                    $html=preg_replace_callback('/(<meta name="viewport" content=")([^"]+)(")/i',static fn(array $m):string =>
                        $m[1].$m[2].(str_contains($m[2],'viewport-fit=')?'':',viewport-fit=cover').$m[3],$html,1) ?? $html;
                    $html=str_replace('</body>',$mobile.WorkspaceShell::mochiPanel().'</body>',$html);
                    $assets = ['css/workspace.css','css/privacy.css','css/token-store.css','css/mochi.css','js/api.js','js/ui.js','js/privacy.js','js/pwa.js','js/mobile-viewport.js','js/commerce-ui.js','js/feature-access.js','js/live-notifications.js','js/mochi-activities.js','js/mochi-play.js','js/mochi-assist.js','js/mochi.js'];
                    if ($file === 'support.html') array_push($assets, 'css/support-attachments.css', 'js/support-attachments.js');
                    if ($file === 'mochi.html') $assets[] = 'js/mochi-avatar.js';
                    foreach ($assets as $asset) {
                        if(str_contains($html,'/'.$asset))continue;
                        $url='/'.$asset.'?v='.self::assetVersion($root,$asset);
                        $tag=str_ends_with($asset,'.css')?'<link rel="stylesheet" href="'.$url.'">':'<script src="'.$url.'" defer></script>';
                        $html=str_replace('</head>',$tag.'</head>',$html);
                    }
                    $html=str_replace('</head>','<link rel="stylesheet" href="/css/workspace-shell.css?v='.self::assetVersion($root,'css/workspace-shell.css').'">'.'</head>',$html);
                    if(in_array($file,['builder.html','templates.html'],true))$html=str_replace('</head>','<link rel="stylesheet" href="/css/template-picker.css?v='.self::assetVersion($root,'css/template-picker.css').'">'.'</head>',$html);
                    if(!str_contains($html,'rel="manifest"'))$html=str_replace('</head>','<link rel="manifest" href="/manifest.webmanifest"><meta name="apple-mobile-web-app-capable" content="yes"><link rel="apple-touch-icon" href="/img/apple-touch-icon.png?v=kerjayaku-k1"></head>',$html);
                }
                if(in_array($file,['dashboard.html','notifications.html'],true)) {
                    $html=str_replace('</head>','<link rel="stylesheet" href="/css/campaigns.css"><script src="/js/campaigns.js" defer></script></head>',$html);
                }
                if (!str_starts_with($file, 'admin') && !in_array($file, ['design-system.html','offline.html','not-found.html','unavailable.html','maintenance.html','privacy.html','terms.html','resume-guide.html'], true)) {
                    $html = str_replace('</head>', '<link rel="stylesheet" href="/css/service-centre.css?v=' . self::assetVersion($root,'css/service-centre.css') . '"><link rel="stylesheet" href="/css/feedback.css?v='.self::assetVersion($root,'css/feedback.css').'"><script src="/js/feedback.js?v='.self::assetVersion($root,'js/feedback.js').'" defer></script><script src="/js/service-centre.js?v=' . self::assetVersion($root,'js/service-centre.js') . '" defer></script></head>', $html);
                }
                if (str_contains($html, '{{PREVIEW_VERSION}}')) {
                    $fingerprint = '';
                    foreach (['DocumentFonts.php', 'TemplateCatalog.php', 'DocumentStyle.php', 'Sanitizer.php', 'ResumeWriting.php', 'PdfService.php', 'ResumeTemplate.php', 'CoverLetterTemplate.php', 'PublicSite.php'] as $source) $fingerprint .= $source.':'.filemtime(__DIR__.'/'.$source).':'.filesize(__DIR__.'/'.$source);
                    foreach (glob($root . '/public/img/templates/*.webp') ?: glob($root . '/img/templates/*.webp') ?: [] as $image) $fingerprint .= basename($image).':'.filemtime($image).':'.filesize($image);
                    $replacements['{{PREVIEW_VERSION}}'] = substr(hash('sha256', $fingerprint), 0, 12);
                }
                if (str_contains($html, '{{LANGUAGE}}')) {
                    InterfaceText::applyPreference();
                    if (!str_contains($html, '/css/site.css')) {
                        $html = str_replace('</head>', '<link rel="stylesheet" href="/css/tokens.css"><link rel="stylesheet" href="/css/interface.css"></head>', $html);
                    }
                    $html = str_replace('</head>', '<script type="application/json" id="regen-interface-text">'
                        . InterfaceText::dictionary($publicLocale || in_array($file, ['login.html', 'register.html', 'verify-email.html', 'privacy.html', 'terms.html'], true), $language, str_starts_with($file, 'admin')) . '</script><script src="/js/interface.js" defer></script></head>', $html);
                }
                if (isset($destination)) {
                    $html = str_replace('</head>', '<link rel="stylesheet" href="/css/candidate-workspace.css"><script src="/js/candidate-navigation.js" defer></script></head>', $html);
                }
                $html = preg_replace_callback('/\{\{icon\.([a-z]+)\}\}/', static fn(array $match): string => WorkspaceShell::icon($match[1]), $html) ?? $html;
                $html = preg_replace_callback('/\{\{i18n\.([A-Za-z0-9.]+)\}\}/', static fn(array $match): string => InterfaceText::html($match[1], $language), $html) ?? $html;
                if (!empty($studio)) $html = str_replace('</head>', '<link rel="stylesheet" href="/css/editor-workbench.css"><script src="/js/studio-focus.js" defer></script><script src="/js/studio-overflow.js" defer></script>'
                    . ($file === 'builder.html' ? '<script src="/js/studio-progress.js" defer></script>' : '') . '</head>', $html);
                if ($file === 'dashboard.html') $html = str_replace('</head>', '<link rel="stylesheet" href="/css/workspace-overview.css"></head>', $html);
                if (in_array($file, ['store.html', 'token-activity.html', 'payments.html'], true)) $html = str_replace('</head>', '<link rel="stylesheet" href="/css/k-store.css"></head>', $html);
                if (isset($destination)) $html = str_replace('</head>', '<link rel="stylesheet" href="/css/workspace-material.css"></head>', $html);
                if (isset($destination) || in_array($file, ['login.html', 'register.html', 'verify-email.html', 'reset-password.html'], true)) {
                    $html = str_replace('<body class="', '<body class="candidate-ui ', $html);
                    $html = str_replace('</head>', '<link rel="stylesheet" href="/css/candidate-ui.css"><link rel="stylesheet" href="/css/experience.css"></head>', $html);
                    if ($file === 'dashboard.html') $html = str_replace('</head>', '<link rel="stylesheet" href="/css/k-progress.css"></head>', $html);
                }
                if (in_array($file, ['dashboard.html', 'store.html'], true)) $html = str_replace('</head>', '<link rel="stylesheet" href="/css/onboarding.css"><script src="/js/onboarding-cards.js" defer></script></head>', $html);
                // Candidate workspace pages share the Kerjayaku system tokens; k-workspace.css maps the candidate layer
                // onto them and loads last. Sign-in pages already opt in and use k-auth.css instead.
                if (isset($destination) && !str_contains($html, 'data-k-system')) {
                    $html = preg_replace('/<html\b([^>]*)>/', '<html$1 data-k-system>', $html, 1) ?? $html;
                    $html = str_replace('</head>', '<link rel="stylesheet" href="/css/k-tokens.css"><link rel="stylesheet" href="/css/k-workspace.css"></head>', $html);
                }
                Http::html(self::versionAssets($root, strtr($html, $replacements)), $status);
            }
        }
        Http::html('<h1>Service unavailable</h1><p>Please try again later.</p>', 500);
    }

    private static function assetVersion(string $root,string $asset): string
    {
        static $versions = [];
        $key = $root.'/'.$asset;
        if (isset($versions[$key])) return $versions[$key];
        foreach ([$root.'/public/',$root.'/'] as $base) {
            if (is_file($base.$asset)) return $versions[$key] = substr(hash_file('sha256',$base.$asset),0,12);
        }
        return $versions[$key] = 'missing';
    }

    private static function versionAssets(string $root,string $html): string
    {
        $versions=[];
        return preg_replace_callback('~\b(src|href)="(/(?:(?:css|js|admin-ui)/[^"?#]+|img/kerjayaku-brand\.svg))(?:\?[^"# ]*)?(#[^"]*)?"~',static function(array $match)use($root,&$versions):string{
            $asset=ltrim($match[2],'/');
            $versions[$asset]??=self::assetVersion($root,$asset);
            return $match[1].'="'.$match[2].'?v='.$versions[$asset].($match[3] ?? '').'"';
        },$html)??$html;
    }
}
