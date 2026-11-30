<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$assertions = 0;
$check = static function (bool $passed, string $message) use (&$assertions): void {
    if (!$passed) throw new RuntimeException($message);
    $assertions++;
};
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$dom->loadHTML((string) file_get_contents($root . '/php/views/landing.html'));
libxml_clear_errors();
$xpath = new DOMXPath($dom);
$check($xpath->query('//link[@rel="stylesheet" and not(ancestor::template)]')->length === 1, 'Landing must use one blocking public stylesheet.');
$check($xpath->query('//*[@id="landing-package-styles"]/link[@href="/css/k-store.css"]')->length === 1,
    'Landing loads the shared K-store card style only when packages need rendering.');
$check(filesize($root . '/public/css/site.css') < 65000, 'Public stylesheet exceeded its 65 KB budget.');
$check($xpath->query('//link[@rel="preload"][@as="font"]')->length === 0, 'The landing uses the workspace system font without an extra font preload.');
foreach (['commercial', 'candidate-ui'] as $stylesheet) {
    $check(str_contains(file_get_contents("$root/public/css/$stylesheet.css"), '--font: var(--kerjayaku-font)'),
        'Public and candidate pages must share the same font stack.');
}
$check($xpath->query('//*[@id="career-tools"]//article')->length === 3
    && $xpath->query('//*[@id="career-tools"]//*[contains(@class,"feature-pair")]/article')->length === 2,
    'The application section has AI writing help and the two studios.');
$check($xpath->query('//*[@id="ai-writing"]//dl[contains(@class,"writing-tools")]/div[dt and dd]')->length === 2
    && $xpath->query('//*[@id="ai-writing"]//details | //*[@id="ai-writing"]//a')->length === 0,
    'The writing showcase describes both tools alongside the image without an example disclosure.');
$check($xpath->query('//main/section[@id="mochi-tool"]//a[@href="/mochi"]')->length === 1
    && $xpath->query('//*[@id="career-tools"]//*[@id="mochi-tool"]')->length === 0, 'Mochi has one full-width section with a link to the signed-in room.');
$check($xpath->query('//*[@id="kerjaya-progress"]//a[@href="/dashboard"]')->length === 1, 'Kerjaya Progress leads to Overview.');
$check($xpath->query('//*[@id="resume-designs"]//a[@href="{{LANDING_TEMPLATES_LINK}}"]')->length === 1
    && ReGen\PublicSite::isIndexable('/resume-templates')
    && ReGen\Routes::PAGES['/templates'][1] === 'candidate',
    'The landing links to the crawlable gallery and the signed-in template picker stays protected.');
$check($xpath->query('//*[@id="faq"]//details[summary and p]')->length === 9, 'The FAQ provides keyboard-operable answers.');
$check($xpath->query('//*[@id="landing-navigation"]//a[@href="#faq" or @href="/privacy"]')->length === 2, 'FAQ and privacy are reachable from the same navigation menu.');
$check($xpath->query('//*[@data-greeting-avatar]/canvas')->length === 1, 'The landing has a reusable Mochi animation surface.');
$check($xpath->query('//*[@id="studio"]//a[@href="/builder"]')->length === 1, 'Resume Studio opens the signed-in editor.');
$check($xpath->query('//*[@id="letters"]//a[@href="/cover-letters"]')->length === 1, 'Cover Letter Studio opens the signed-in workspace.');
$check($xpath->query('//*[@id="premium"]//*[@id="landing-pricing"]')->length === 1 && !is_file($root.'/php/views/pricing.html'),
    'The public package catalogue renders on the landing only.');
$check(str_contains(file_get_contents($root.'/php/views/public-footer.html'), 'href="/#premium"'), 'The footer links to the on-page packages.');
$check(str_contains(file_get_contents($root.'/php/views/landing.html'), '{{LANDING_LANGUAGE_LINK}}')
    && ReGen\InterfaceText::text('landing.aiTitle', 'en') !== ReGen\InterfaceText::text('landing.aiTitle', 'ms'),
    'The landing exposes the English and Bahasa Melayu versions.');
$check(ReGen\PublicSite::isIndexable('/resume-guide') && !ReGen\PublicSite::isIndexable('/dashboard'),
    'The bilingual guide is indexable and the private workspace stays excluded.');
$check(str_contains(file_get_contents($root . '/php/src/PageRenderer.php'), 'href="/favicon.ico"')
    && str_starts_with(file_get_contents($root . '/public/favicon.ico'), "\x00\x00\x01\x00"),
    'Public pages advertise a stable ICO with a valid image header.');
foreach (['social-preview.png', 'social-preview-ms.png'] as $name) {
    $size = getimagesize("$root/public/img/$name");
    $check($size && $size[0] === 1200 && $size[1] === 630 && $size['mime'] === 'image/png', 'Invalid social sharing image: ' . $name);
}
foreach (ReGen\PublicProduct::MEDIA as $key => [$name, $width, $height]) {
    if ($key === 'AUTH') {
        $file = "$root/public/img/marketing/mockups/$name.png";
        $size = getimagesize($file);
        $check($size && $size[0] === $width && $size[1] === $height
            && $size['mime'] === 'image/png',
            'The sign-in and sign-up mockup preserves the supplied dimensions and has a public sample resume.');
        continue;
    }
    $check(max($width, $height) >= 960, 'The detailed source is at least 960 pixels along its long edge: ' . $name);
    foreach (['' => 240000, '-compact' => 95000] as $suffix => $limit) {
        $file = "$root/public/img/marketing/mockups/$name$suffix.webp";
        $size = getimagesize($file);
        $image = imagecreatefromwebp($file);
        $expectedWidth = $suffix === '' ? $width : (int) round($width / 2);
        $check($size && $size[0] === $expectedWidth && ($suffix !== '' || $size[1] === $height)
            && $size['mime'] === 'image/webp' && filesize($file) < $limit
            && $image && (in_array($key, ['AI', 'MOCHI'], true) || ((imagecolorat($image, 0, 0) >> 24) & 127) === 127),
            'The artwork must stay within the image budget and retain the device silhouette where applicable: ' . basename($file));
    }
}
$check($xpath->query('//iframe')->length === 0, 'The landing must keep sample documents off its critical path.');
foreach ($xpath->query('//button[@aria-label]') as $button) {
    foreach ((new DOMXPath($dom))->query('.//*[@aria-hidden="true"]', $button) as $decorative) $decorative->parentNode->removeChild($decorative);
    $text = trim((string) preg_replace('/\s+/', ' ', $button->textContent));
    $check($text === '' || str_contains(mb_strtolower($button->getAttribute('aria-label')), mb_strtolower($text)), 'Visible button text must be part of its accessible name: ' . $text);
}
$bytes = [320 => 0, 640 => 0, 1280 => 0];
foreach (ReGen\TemplateCatalog::all() as $template) {
    foreach ([320 => 453, 640 => 905, 1280 => 1810] as $width => $height) {
        $file = $root . '/public/img/templates/' . $template['id'] . '-' . $width . '.webp';
        $size = getimagesize($file);
        $check($size !== false && $size[0] === $width && $size[1] === $height && $size['mime'] === 'image/webp', 'Invalid responsive preview: ' . basename($file));
        $bytes[$width] += filesize($file);
    }
}
$count = count(ReGen\TemplateCatalog::all());
$check($bytes[320] < $count * 25000 && $bytes[640] < $count * 70000 && $bytes[1280] < $count * 180000, 'Preview collection exceeded its per-design image budgets.');
$logo = imagecreatefromwebp($root . '/public/img/brand-wordmark-116.webp');
$check($logo !== false && imagesx($logo) === 116 && ((imagecolorat($logo,0,0) >> 24) & 127) === 127, 'Wordmark must preserve transparent corners.');
$raw = ReGen\ResumeTemplate::buildHtml(ReGen\TemplateCatalog::sample('modern'));
$browser = ReGen\TemplateCatalog::browserHtml($raw);
$check(str_contains($raw, '/fonts/Inter-Regular.ttf') && !str_contains($raw, '.woff2'), 'PDF font sources must remain unchanged.');
$check(str_contains($browser, '/fonts/Inter-Regular.woff2') && str_contains($browser, '/fonts/Inter-SemiBold.woff2') && !str_contains($browser, '.ttf'), 'Browser previews must use compressed copies of the document fonts.');
echo "Public asset, label, image and preview checks passed ($assertions assertions; no network requests).\n";
echo "Complete preview collection: {$bytes[320]} bytes at 320 px, {$bytes[640]} bytes at 640 px, {$bytes[1280]} bytes at 1280 px.\n";
