<?php

declare(strict_types=1);

use App\Services\ToolRegistryService;

/*
|--------------------------------------------------------------------------
| Production readiness regressions
|--------------------------------------------------------------------------
| Covers the defects that caused real production incidents:
|  - the /api <-> /api/ infinite redirect loop
|  - duplicate / conflicting security headers from edge + app
|  - inconsistent tool counts across SEO surfaces
|  - analytics loading without consent / missing AdSense configuration
*/

test('the bare api root returns a json 404 instead of redirecting', function (): void {
    foreach (['/api', '/api/'] as $path) {
        $response = $this->get($path);

        $response->assertStatus(404);
        $response->assertHeader('Content-Type', 'application/json');
        expect($response->headers->get('Location'))->toBeNull();
        expect($response->json('error'))->toBe('Not Found');
    }
});

test('unknown api paths return a json 404 and never a redirect', function (): void {
    $response = $this->get('/api/does-not-exist');

    $response->assertStatus(404);
    $response->assertHeader('Content-Type', 'application/json');
    expect($response->headers->get('Location'))->toBeNull();
});

test('the ssl check endpoint keeps working', function (): void {
    $response = $this->postJson('/api/ssl-check', ['domain' => 'not a valid domain!']);

    $response->assertStatus(422);
});

test('legacy pdf split url permanently redirects to pdf merge', function (): void {
    $response = $this->get('/pdf-split');

    $response->assertStatus(301);
    $response->assertRedirect('/pdf-merge');
});

test('dynamic responses emit each security header exactly once', function (): void {
    $response = $this->get('/');

    // Laravel's header bag stores one value per header name; duplicates can
    // only be introduced by the edge, which the deploy config now prevents.
    expect($response->headers->all('x-content-type-options'))->toHaveCount(1)
        ->and($response->headers->all('strict-transport-security'))->toHaveCount(1)
        ->and($response->headers->all('referrer-policy'))->toHaveCount(1)
        ->and($response->headers->all('x-frame-options'))->toHaveCount(1);
});

test('tool counts are aligned on the indexable total', function (): void {
    $registry = app(ToolRegistryService::class);
    $counts = $registry->counts();

    expect($counts['visible'])->toBeLessThan($counts['total']);

    $this->get('/')
        ->assertStatus(200)
        ->assertSee("{$counts['visible']} Free Online", false)
        ->assertDontSee("{$counts['total']} Free Online", false);

    $this->get('/llms.txt')
        ->assertStatus(200)
        ->assertSee("{$counts['visible']} free tools", false);

    $this->get('/about')
        ->assertStatus(200)
        ->assertSee("{$counts['visible']} free, privacy-first", false);
});

test('analytics is not loaded when no measurement id is configured', function (): void {
    config(['site.ga_id' => '']);

    $content = (string) $this->get('/')->getContent();

    expect($content)->not->toContain('googletagmanager.com/gtag/js')
        ->and($content)->not->toContain("gtag('config'");
});

test('analytics loads with consent mode defaults when a measurement id is configured', function (): void {
    config(['site.ga_id' => 'G-TEST123456']);

    $content = (string) $this->get('/')->getContent();

    expect($content)->toContain('googletagmanager.com/gtag/js?id=G-TEST123456')
        ->toContain("gtag('consent', 'default'")
        ->toContain("analytics_storage: 'denied'");
});

test('the consent banner and adsense verification meta are rendered', function (): void {
    $content = (string) $this->get('/')->getContent();

    expect($content)->toContain('x-data="consentBanner"')
        ->toContain('name="google-adsense-account"')
        ->toContain('pagead2.googlesyndication.com/pagead/js/adsbygoogle.js');
});

test('ads txt reflects the configured publisher id', function (): void {
    config(['site.adsense_client' => 'ca-pub-1234567890123456']);

    $this->get('/ads.txt')
        ->assertStatus(200)
        ->assertSee('google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0', false);
});
