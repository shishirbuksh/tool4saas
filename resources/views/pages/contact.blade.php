<x-layouts.app>
    @push('seo')
        @php
            $seoTitle = 'Contact Tool4SaaS Support & Feedback | Tool4SaaS';
            $seoDesc = 'Have a question, tool suggestion, or bug report? Reach the Tool4SaaS editorial and engineering team directly for support and formula corrections.';
        @endphp
        <x-seo
            :title="$seoTitle"
            :description="$seoDesc"
            canonical="{{ route('contact') }}"
            :jsonLd="app(\App\Services\SeoService::class)->buildStaticPageJsonLd('ContactPage', $seoTitle, $seoDesc, route('contact'), 'Contact', rtrim((string) config('app.url', 'https://tool4saas.com'), '/').'/#organization')"
        />
    @endpush

    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-16">
        <nav aria-label="Breadcrumb" class="breadcrumbs text-xs text-base-content/60 mb-6">
            <ul>
                <li><a href="{{ route('home') }}" class="hover:text-primary">Home</a></li>
                <li class="text-base-content font-medium">Contact</li>
            </ul>
        </nav>

        <h1 class="text-3xl sm:text-4xl font-black text-base-content tracking-tight mb-4">
            Contact Us
        </h1>
        <p class="text-base text-base-content/75 mb-8">
            Have a question, feedback, or a tool suggestion? We typically respond within two business days.
        </p>

        @include('pages.partials.contact-form')
    </div>
</x-layouts.app>
