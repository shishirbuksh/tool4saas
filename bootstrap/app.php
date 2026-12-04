<?php

declare(strict_types=1);

use App\Http\Middleware\HandleLegacyRedirects;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetEtag;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\UrlGenerator;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->prepend(HandleLegacyRedirects::class);
        $middleware->prepend(SecurityHeaders::class);
        $middleware->prepend(SetEtag::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->booting(function (): void {
        $appUrl = (string) config('app.url', 'https://tool4saas.com');
        if (! str_starts_with($appUrl, 'http')) {
            $appUrl = 'https://tool4saas.com';
        }

        $urlGenerator = app(UrlGenerator::class);
        $urlGenerator->forceRootUrl(rtrim($appUrl, '/'));
        if (str_starts_with($appUrl, 'https://')) {
            $urlGenerator->forceScheme('https');
        }
    })
    ->create();
