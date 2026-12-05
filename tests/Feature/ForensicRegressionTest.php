<?php

declare(strict_types=1);

use App\DTOs\BlogPostDTO;
use App\Http\Middleware\HandleLegacyRedirects;
use App\Http\Middleware\SecurityHeaders;
use App\Services\BlogService;
use App\Services\SeoService;
use Illuminate\Http\Request;

test('handle legacy redirects preserves utm builder presets while stripping tracking params elsewhere', function (): void {
    $middleware = new HandleLegacyRedirects;

    $utmBuilderReq = Request::create('/utm-builder?source=newsletter&medium=email&campaign=spring_launch', 'GET');
    $utmBuilderResp = $middleware->handle($utmBuilderReq, fn () => response('ok'));
    expect($utmBuilderResp->getStatusCode())->toBe(200);

    $utmTrackingReq = Request::create('/utm-builder?utm_source=facebook&source=newsletter', 'GET');
    $utmTrackingResp = $middleware->handle($utmTrackingReq, fn () => response('ok'));
    expect($utmTrackingResp->getStatusCode())->toBe(301)
        ->and($utmTrackingResp->headers->get('Location'))->toBe(url('/utm-builder?source=newsletter'));

    $otherToolReq = Request::create('/percentage-calculator?source=google&campaign=ads', 'GET');
    $otherToolResp = $middleware->handle($otherToolReq, fn () => response('ok'));
    expect($otherToolResp->getStatusCode())->toBe(301)
        ->and($otherToolResp->headers->get('Location'))->toBe(url('/percentage-calculator'));

    $base64Req = Request::create('/base64-tool?urlSafe=1&nopadding=1&noPadding=1', 'GET');
    expect($middleware->handle($base64Req, fn () => response('ok'))->getStatusCode())->toBe(200);

    $cronReq = Request::create('/cron-parser?expression=0+0+*+*+*', 'GET');
    expect($middleware->handle($cronReq, fn () => response('ok'))->getStatusCode())->toBe(200);
});

test('renderInlineMarkdown escapes raw HTML tags, blocks unsafe schemes, and emits AAA link contrast', function (): void {
    $html = SeoService::renderInlineMarkdown(
        'Test `<h1>Code</h1>` and <b>raw</b> with [Safe](/slug), [Bad](javascript:alert(1)), and **bold**.'
    );

    expect($html)
        ->toContain('<code class="px-1.5 py-0.5 rounded-md bg-base-200 text-xs font-mono">&lt;h1&gt;Code&lt;/h1&gt;</code>')
        ->toContain('&lt;b&gt;raw&lt;/b&gt;')
        ->toContain('<a href="/slug" class="font-semibold text-[#163300] dark:text-[#9fe870] hover:underline">Safe</a>')
        ->toContain('<strong>bold</strong>')
        ->not->toContain('javascript:')
        ->not->toContain('<b>raw</b>');
});

test('all 139 tool views enforce labeled inputs, guarded clipboard helpers, and light-mode contrast', function (): void {
    $toolFiles = glob(resource_path('views/tools/*.blade.php')) ?: [];
    expect(count($toolFiles))->toBeGreaterThanOrEqual(139);

    $darkBgRegex = '/bg-(?:\[#0e0f0c\]|\[#161a14\]|\[#163300\]|\[#242a20\]|neutral|black|slate-9\d\d|zinc-9\d\d|gray-9\d\d)/i';
    $voidTags = array_flip(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr', 'path', 'circle', 'rect', 'line', 'polygon', 'polyline']);

    $unlabeled = [];
    $rawClipboard = [];
    $lowContrast = [];

    foreach ($toolFiles as $file) {
        $bn = basename($file);
        $content = (string) file_get_contents($file);

        if (str_contains($content, 'navigator.clipboard.writeText(')) {
            $rawClipboard[] = $bn;
        }

        // 1. Form label check
        preg_match_all('/<label\b[^>]*\bfor\s*=\s*["\']([^"\']+)["\']/i', $content, $labelForMatches);
        $forIds = array_flip($labelForMatches[1] ?? []);

        preg_match_all('/<(input|select|textarea)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)(\/?)>/is', $content, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $idx => [$fullTag, $offset]) {
            $attrs = $matches[2][$idx][0];
            if (preg_match('/\btype\s*=\s*["\']hidden["\']/i', $attrs)) {
                continue;
            }
            if (preg_match('/\b(?:aria-label|aria-labelledby|:aria-label)\s*=/i', $attrs)) {
                continue;
            }
            $before = substr($content, max(0, $offset - 300), min(300, $offset));
            $lastOpen = strripos($before, '<label');
            $lastClose = strripos($before, '</label>');
            if ($lastOpen !== false && ($lastClose === false || $lastClose < $lastOpen)) {
                continue;
            }
            if (preg_match('/\bid\s*=\s*["\']([^"\']+)["\']/i', $attrs, $idm) && isset($forIds[$idm[1]])) {
                continue;
            }
            $lineNum = substr_count(substr($content, 0, $offset), "\n") + 1;
            $unlabeled[] = "{$bn}:{$lineNum}";
        }

        // 2. Contrast check (bare text-primary on light surface)
        $stack = [];
        $pos = 0;
        while (preg_match('/<(\/?)([a-zA-Z][a-zA-Z0-9-]*)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)(\/?)>/s', $content, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $fullTag = $m[0][0];
            $tagOffset = $m[0][1];
            $isClosing = $m[1][0] === '/';
            $tagName = strtolower($m[2][0]);
            $attrs = $m[3][0];
            $selfClosing = $m[4][0] === '/' || isset($voidTags[$tagName]);
            $pos = $tagOffset + strlen($fullTag);

            if ($isClosing) {
                for ($k = count($stack) - 1; $k >= 0; $k--) {
                    if ($stack[$k]['tag'] === $tagName) {
                        array_splice($stack, $k);
                        break;
                    }
                }

                continue;
            }

            $ancestorDark = false;
            foreach ($stack as $s) {
                if ($s['isDark']) {
                    $ancestorDark = true;
                    break;
                }
            }

            $classStrings = '';
            if (preg_match_all('/(?<![a-zA-Z0-9-])(?::?class)\s*=\s*(["\'])(.*?)\1/s', $attrs, $cm)) {
                $classStrings = implode(' ', $cm[2]);
            }

            $selfDark = $classStrings !== '' && (bool) preg_match($darkBgRegex, $classStrings);
            if (! $ancestorDark && ! $selfDark && preg_match('/(?<![a-zA-Z0-9:-])text-primary(?![a-zA-Z0-9_-])/', $attrs) && ! preg_match('/dark:text-/', $attrs)) {
                $lineNum = substr_count(substr($content, 0, $tagOffset), "\n") + 1;
                $lowContrast[] = "{$bn}:{$lineNum}";
            }

            if (! $selfClosing) {
                $stack[] = ['tag' => $tagName, 'isDark' => $selfDark];
            }
        }
    }

    expect($unlabeled)->toBe([])
        ->and($rawClipboard)->toBe([])
        ->and($lowContrast)->toBe([]);
});

test('sitemap root canonical matches homepage and text feeds include cache headers and hubs', function (): void {
    $sitemapResp = $this->get('/sitemap.xml');
    $sitemapResp->assertStatus(200);
    expect((string) $sitemapResp->getContent())->toContain('<loc>https://tool4saas.com/</loc>');

    $robotsResp = $this->get('/robots.txt');
    $robotsResp->assertStatus(200);
    expect((string) $robotsResp->headers->get('Cache-Control'))->toContain('public');

    $llmsResp = $this->get('/llms.txt');
    $llmsResp->assertStatus(200);
    expect((string) $llmsResp->headers->get('Cache-Control'))->toContain('public')
        ->and((string) $llmsResp->getContent())->toContain('/student-tools')
        ->toContain('/developer-tools');

    $llmsFullResp = $this->get('/llms-full.txt');
    $llmsFullResp->assertStatus(200);
    expect((string) $llmsFullResp->headers->get('Cache-Control'))->toContain('public');
});

test('csp allows data URIs in connect-src, robots omits ?target=* block, and feed query params strip', function (): void {
    $imgToPdf = $this->get('/image-to-pdf');
    $imgToPdf->assertStatus(200);
    $csp = (string) $imgToPdf->headers->get('Content-Security-Policy');
    expect($csp)->toContain('connect-src')
        ->toContain('data:');

    $robotsTxt = (string) $this->get('/robots.txt')->getContent();
    expect($robotsTxt)->not->toContain('Disallow: /*?target=*');

    $middleware = new HandleLegacyRedirects;
    $feedResp = $middleware->handle(Request::create('/sitemap.xml?rate=1', 'GET'), fn () => response('ok'));
    expect($feedResp->getStatusCode())->toBe(301)
        ->and($feedResp->headers->get('Location'))->toBe(url('/sitemap.xml'));
});

test('runtime tool fixes and editorial category titles remain clean', function (): void {
    $pwdContent = (string) file_get_contents(resource_path('views/tools/password-generator.blade.php'));
    expect(substr_count($pwdContent, 'init()'))->toBe(1);

    $jwtRaw = (string) file_get_contents(resource_path('views/tools/jwt-decoder.blade.php'));
    expect(substr_count($jwtRaw, '<div'))->toBe(substr_count($jwtRaw, '</div>'))
        ->and($jwtRaw)->not->toMatch('/<\/template>\s*><\/textarea>/');

    $jwtResp = (string) $this->get('/jwt-decoder')->getContent();
    expect($jwtResp)->not->toMatch('/<\/template>\s*><\/textarea>/');

    $pdfCompress = (string) file_get_contents(resource_path('views/tools/pdf-compress.blade.php'));
    expect(substr_count($pdfCompress, '<div'))->toBe(substr_count($pdfCompress, '</div>'));

    $colorExtractor = (string) file_get_contents(resource_path('views/tools/image-color-extractor.blade.php'));
    expect($colorExtractor)->toContain('Math.min(255,');

    $seoAnalyzer = (string) file_get_contents(resource_path('views/tools/seo-analyzer.blade.php'));
    expect($seoAnalyzer)->not->toContain('127 Free Online');

    $blogCluster = (string) $this->get('/blog/mortgage-calculator-guide/15-vs-30-year-mortgage')->getContent();
    expect($blogCluster)->not->toContain('- Free Tool')
        ->not->toContain('&amp; When | Tool4SaaS');

    $catPdf = (string) $this->get('/category/pdf')->getContent();
    expect($catPdf)->not->toContain('- Free Tool');

    $catCalc = (string) $this->get('/category/calculators')->getContent();
    expect($catCalc)->not->toContain('Calculators Tools');
});

test('json-ld omits deprecated HowTo/FAQPage on tools, emits blog FAQPage with clean text & Organization author, and static pages include schema', function (): void {
    $toolHtml = (string) $this->get('/percentage-calculator')->getContent();
    expect($toolHtml)
        ->toContain('"@type":"WebApplication"')
        ->toContain('"datePublished"')
        ->toContain('"dateModified"')
        ->not->toContain('"@type":"FAQPage"')
        ->not->toContain('"@type":"HowTo"');

    $blogHtml = (string) $this->get('/blog/age-calculator-guide/how-to-calculate-age')->getContent();
    expect($blogHtml)
        ->toContain('"@type":"BlogPosting"')
        ->toContain('"author":{"@id":"https://tool4saas.com/#editorial-team"}')
        ->toContain('"@id":"https://tool4saas.com/#editorial-team","name":"Tool4SaaS Editorial & Engineering Team"')
        ->not->toContain('"@type":"Person"')
        ->toContain('"mainEntityOfPage":{"@id":"https://tool4saas.com/blog/age-calculator-guide/how-to-calculate-age#webpage"}')
        ->toContain('"@id":"https://tool4saas.com/blog/age-calculator-guide/how-to-calculate-age#webpage"')
        ->toContain('"@type":"FAQPage"')
        ->toContain('"@id":"https://tool4saas.com/blog/age-calculator-guide/how-to-calculate-age#faq"')
        ->toContain('"@type":"Question"')
        ->toContain('"@type":"Answer"');

    $blogService = app(BlogService::class);
    $seoService = app(SeoService::class);
    $pillarPost = $blogService->getPillarPost('age-calculator-guide');
    expect($pillarPost)->not->toBeNull();
    $pillarJsonLd = $seoService->generateBlogPostJsonLd($pillarPost, 'https://tool4saas.com', 'Age Calculator Guide');
    $faqNodes = array_values(array_filter(
        $pillarJsonLd['@graph'],
        fn (array $node): bool => ($node['@type'] ?? '') === 'FAQPage'
    ));
    expect($faqNodes)->toHaveCount(1)
        ->and($faqNodes[0]['@id'])->toBe('https://tool4saas.com/blog/age-calculator-guide#faq')
        ->and($faqNodes[0]['mainEntity'])->not->toBeEmpty();

    $encodedFaq = (string) json_encode($faqNodes[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    expect($encodedFaq)
        ->not->toMatch('/\[[^\]]+\]\([^)]+\)/')
        ->not->toContain('**');

    foreach (['/about', '/author', '/contact', '/methodology', '/privacy', '/terms', '/student-tools', '/developer-tools', '/blog'] as $path) {
        $resp = $this->get($path);
        $resp->assertStatus(200);
        $body = (string) $resp->getContent();
        preg_match('/<title>(.*?)<\/title>/', $body, $m);
        expect($m[1] ?? '')
            ->toContain('| Tool4SaaS')
            ->and(mb_strlen($m[1] ?? ''))->toBeLessThanOrEqual(72)
            ->and($body)->toContain('application/ld+json');
    }

    $middleware = new SecurityHeaders;
    $embedResp = $middleware->handle(Request::create('/embed/percentage-calculator', 'GET'), fn () => response('ok'));
    expect($embedResp->headers->get('X-Frame-Options'))->toBeNull()
        ->and((string) $embedResp->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self' *");

    $aiDetector = (string) file_get_contents(resource_path('views/tools/ai-detector.blade.php'));
    expect($aiDetector)->not->toContain('human: true')
        ->toContain("burstiness: '0.0'");

    $grammarChecker = (string) file_get_contents(resource_path('views/tools/grammar-checker.blade.php'));
    expect($grammarChecker)->toContain('copyTextSafe');

    $plagChecker = (string) file_get_contents(resource_path('views/tools/plagiarism-checker.blade.php'));
    expect($plagChecker)->toContain('shingles(');

    $sitemapXml = (string) $this->get('/sitemap.xml')->getContent();
    expect($sitemapXml)
        ->not->toContain('xmlns:xhtml')
        ->toContain('<lastmod>2026-12-01</lastmod>');

    // Verify ring-mesh guarantees every indexable cluster is linked from a sibling cluster (no isolated tail nodes)
    $allIndexableClusters = array_values(array_filter(
        $blogService->getAllPosts(),
        fn (BlogPostDTO $p): bool => $p->kind === 'cluster' && ! $p->isNoindex
    ));
    $inboundCounts = [];
    foreach ($allIndexableClusters as $clusterPost) {
        foreach ($blogService->getRelatedPosts($clusterPost, 4) as $rel) {
            if ($rel->kind === 'cluster') {
                $inboundCounts["{$rel->pillar}/{$rel->slug}"] = ($inboundCounts["{$rel->pillar}/{$rel->slug}"] ?? 0) + 1;
            }
        }
    }
    foreach ($allIndexableClusters as $clusterPost) {
        expect($inboundCounts["{$clusterPost->pillar}/{$clusterPost->slug}"] ?? 0)
            ->toBeGreaterThanOrEqual(1, "Cluster {$clusterPost->pillar}/{$clusterPost->slug} missing sibling ring link");
    }
});
