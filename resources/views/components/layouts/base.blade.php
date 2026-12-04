@props([
    'hideAds' => false,
])
<!DOCTYPE html>
<html lang="en" data-theme="wise-light" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9fe870">

    {{-- Favicons & PWA Manifest --}}
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">

    {{-- Anti-FOUC theme initializer --}}
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function() {
            try {
                var stored = localStorage.getItem('theme');
                var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                var theme = stored || (prefersDark ? 'wise-dark' : 'wise-light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {}
        })();
    </script>

    {{-- Critical Inline CSS for Instant First Contentful Paint & Zero Layout Shift --}}
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        html { font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { margin: 0; min-height: 100vh; background-color: #e8ebe6; color: #0e0f0c; }
        [data-theme="wise-dark"] body { background-color: #161a14; color: #f2f5f0; }
        .skip-link { position: absolute; top: -100px; left: 1rem; z-index: 100; padding: 0.5rem 1rem; background: #9fe870; color: #0e0f0c; font-weight: 700; border-radius: 9999px; text-decoration: none; }
        .skip-link:focus { top: 1rem; }
        [x-cloak] { display: none !important; }
    </style>

    @php
        $adsenseClient = trim((string) config('site.adsense_client', ''));
        $gaId = trim((string) config('site.ga_id', ''));
        $fundingChoicesId = trim((string) config('site.funding_choices_id', ''));
        $cspNonce = request()->attributes->get('csp_nonce');
        $googleVerification = trim((string) config('site.google_verification', ''));
        $bingVerification = trim((string) config('site.bing_verification', ''));
    @endphp

    {{-- Search engine ownership verification (rendered only when configured) --}}
    @if($googleVerification !== '')
        <meta name="google-site-verification" content="{{ $googleVerification }}">
    @endif
    @if($bingVerification !== '')
        <meta name="msvalidate.01" content="{{ $bingVerification }}">
    @endif

    {{-- Google AdSense verification meta & loader (excluded on error views) --}}
    @if($adsenseClient !== '')
        <meta name="google-adsense-account" content="{{ $adsenseClient }}">
        @unless($hideAds)
            <script defer src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $adsenseClient }}" crossorigin="anonymous" nonce="{{ $cspNonce }}"></script>
        @endunless
    @endif

    {{-- Google Funding Choices CMP: certified consent for EEA/UK ad serving --}}
    @if($fundingChoicesId !== '')
        <script async src="https://fundingchoicesmessages.google.com/i/{{ $fundingChoicesId }}?ers=1" nonce="{{ $cspNonce }}"></script>
        <script nonce="{{ $cspNonce }}">
            (function() {
                function signalGooglefcPresent() {
                    if (window.frames['googlefcPresent']) return;
                    if (document.body) {
                        var iframe = document.createElement('iframe');
                        iframe.style = 'width:0;height:0;border:none;z-index:-1000;left:-1000px;top:-1000px;';
                        iframe.style.display = 'none';
                        iframe.name = 'googlefcPresent';
                        document.body.appendChild(iframe);
                    } else {
                        setTimeout(signalGooglefcPresent, 0);
                    }
                }
                signalGooglefcPresent();
            })();
        </script>
    @endif

    {{-- Google Analytics 4 under Consent Mode v2 (denied until the visitor chooses) --}}
    @if($gaId !== '')
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}" nonce="{{ $cspNonce }}"></script>
        <script nonce="{{ $cspNonce }}">
            window.dataLayer = window.dataLayer || [];
            function gtag() { dataLayer.push(arguments); }
            gtag('consent', 'default', {
                ad_storage: 'denied',
                ad_user_data: 'denied',
                ad_personalization: 'denied',
                analytics_storage: 'denied',
                functionality_storage: 'granted',
                security_storage: 'granted',
                wait_for_update: 500
            });
            try {
                var savedConsent = JSON.parse(localStorage.getItem('t4s-consent') || 'null');
                if (savedConsent) { gtag('consent', 'update', savedConsent); }
            } catch (e) {}
            gtag('js', new Date());
            gtag('config', '{{ $gaId }}', { anonymize_ip: true });
        </script>
    @endif

    {{-- Agentic Browsing & LLM Discovery --}}
    <link rel="alternate" type="text/plain" href="{{ url('/llms.txt') }}" title="LLM Context">
    <link rel="alternate" type="application/rss+xml" href="{{ url('/rss.xml') }}" title="Tool4SaaS Blog RSS">

    {{-- Self-hosted variable fonts: preload the two faces used above the fold --}}
    <link rel="preload" href="{{ asset('fonts/inter-latin-var.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/manrope-latin-var.woff2') }}" as="font" type="font/woff2" crossorigin>

    {{-- AdSense is the only remaining third-party connection at parse time --}}
    <link rel="dns-prefetch" href="https://pagead2.googlesyndication.com">

    @stack('seo')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-full flex flex-col bg-base-200 text-base-content font-sans antialiased selection:bg-primary selection:text-primary-content" x-data="themeManager">
    <a href="#main-content" class="skip-link">Skip to main content</a>
    {{ $slot }}
    @if($adsenseClient !== '' || $gaId !== '')
        <x-consent-banner />
    @endif
    @stack('scripts')
</body>
</html>