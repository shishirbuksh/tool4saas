<?php

declare(strict_types=1);

use App\Services\BlogService;
use Illuminate\Support\Facades\Artisan;

test('cacheable html carries a stable nonce and a strong etag', function (): void {
    $first = $this->get('/mortgage-calculator');
    $first->assertOk();

    $etag = (string) $first->headers->get('ETag');
    expect($etag)->toMatch('/^"[a-f0-9]{32}"$/');

    $cacheControl = (string) $first->headers->get('Cache-Control');
    expect($cacheControl)->toContain('public')->toContain('s-maxage=3600');

    $firstCsp = (string) $first->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $firstCsp, $match);
    expect($match[1] ?? '')->not->toBe('');

    // A second request must reuse the same per-deploy nonce so the HTML — and
    // therefore the ETag — stays byte-identical.
    $second = $this->get('/mortgage-calculator');
    expect((string) $second->headers->get('ETag'))->toBe($etag);

    $secondCsp = (string) $second->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $secondCsp, $secondMatch);
    expect($secondMatch[1] ?? '')->toBe($match[1] ?? '');
});

test('a matching if-none-match request returns a bodyless 304', function (): void {
    $first = $this->get('/');
    $first->assertOk();
    $etag = (string) $first->headers->get('ETag');
    expect($etag)->not->toBe('');

    $notModified = $this->withHeaders(['If-None-Match' => $etag])->get('/');

    $notModified->assertStatus(304);
    expect($notModified->getContent())->toBe('');
    expect((string) $notModified->headers->get('ETag'))->toBe($etag);
    expect((string) $notModified->headers->get('Cache-Control'))->toContain('public');
    expect((string) $notModified->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");

    // An unrelated validator must still receive a full response.
    $stale = $this->withHeaders(['If-None-Match' => '"deadbeef"'])->get('/');
    $stale->assertOk();
});

test('non-cacheable routes never advertise an etag', function (): void {
    $contact = $this->get('/contact');
    $contact->assertOk();

    expect($contact->headers->get('ETag'))->toBeNull();
    expect((string) $contact->headers->get('Cache-Control'))->toContain('no-store');
});

test('blog compile produces a compact index that matches the json source', function (): void {
    Artisan::call('blog:compile');

    expect(storage_path('app/blog/compiled-index.php'))->toBeReadableFile()
        ->and(storage_path('app/blog/compiled-posts.php'))->toBeReadableFile();

    /** @var array{posts: list<array<string, mixed>>, pillars: list<array<string, mixed>>} $index */
    $index = require storage_path('app/blog/compiled-index.php');

    expect($index['posts'])->not->toBeEmpty()
        ->and($index['pillars'])->not->toBeEmpty();

    // The hot-path index must not carry article HTML.
    foreach ($index['posts'] as $post) {
        expect($post)->not->toHaveKey('html');
    }

    $service = app(BlogService::class);
    $recommendation = $service->getGuideRecommendationForTool('mortgage-calculator', 'calculators');

    expect($recommendation)->not->toBeNull()
        ->and($recommendation['title'] ?? '')->not->toBe('')
        ->and($recommendation['url'] ?? '')->toStartWith('https://tool4saas.com/blog');
});
