<x-layouts.app>
    @push('seo')
        @php
            $seoTitle = 'Privacy Policy & Local-First Data Guarantee | Tool4SaaS';
            $seoDesc = 'Read the Tool4SaaS Privacy Policy covering local-first browser processing, zero file uploads, server diagnostics, and Google AdSense cookie opt-out controls.';
        @endphp
        <x-seo
            :title="$seoTitle"
            :description="$seoDesc"
            canonical="{{ route('privacy') }}"
            :jsonLd="app(\App\Services\SeoService::class)->buildStaticPageJsonLd('WebPage', $seoTitle, $seoDesc, route('privacy'), 'Privacy Policy')"
        />
    @endpush

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-16">
        <nav aria-label="Breadcrumb" class="breadcrumbs text-xs text-base-content/60 mb-6">
            <ul>
                <li><a href="{{ route('home') }}" class="hover:text-primary">Home</a></li>
                <li class="text-base-content font-medium">Privacy</li>
            </ul>
        </nav>

        <h1 class="text-3xl sm:text-4xl font-black text-base-content tracking-tight mb-4">
            Privacy Policy
        </h1>
        <p class="text-xs text-base-content/60 mb-8">
            Last modified: November 2026
        </p>

        <div class="prose max-w-none text-base-content/80 leading-relaxed space-y-6">
            <p>
                At <strong>Tool4SaaS</strong>, protecting user privacy is our core architectural priority. Unlike typical utility sites, our application is engineered so that your inputs, files, calculations, passwords, and documents are processed locally inside your web browser.
            </p>

            <h2 class="text-2xl font-bold text-base-content pt-6 border-t border-base-200">1. Information We Do Not Collect</h2>
            <p>
                Because our utilities run on client-side WebAssembly, HTML5 Canvas, Web Workers, and JavaScript:
            </p>
            <ul class="list-disc pl-6 space-y-2">
                <li>We do not upload or store your PDF files, images, text snippets, or code snippets on our servers.</li>
                <li>We do not record your salary, tax, loan, or mortgage numbers.</li>
                <li>We do not log passwords or passphrases generated via our security tools.</li>
                <li>We do not require user accounts, passwords, or identity verification.</li>
            </ul>

            <h2 class="text-2xl font-bold text-base-content pt-6 border-t border-base-200">2. Cookies and Google AdSense Advertising</h2>
            <p>
                We partner with Google AdSense to display advertisements across our website. Google and its certified third-party vendor partners use cookies to serve personalized and non-personalized ads based on a user's prior visits to Tool4SaaS or other websites on the internet.
            </p>
            <p>
                Google's use of advertising cookies enables it and its partners to serve ads based on your visit to our sites and/or other sites on the Internet. Users may opt out of personalized advertising at any time by visiting <a href="https://www.google.com/settings/ads" target="_blank" rel="noopener noreferrer" class="text-[#163300] dark:text-[#9fe870] hover:underline font-semibold">Google Ads Settings</a> or through the Network Advertising Initiative opt-out portal at <a href="https://www.aboutads.info" target="_blank" rel="noopener noreferrer" class="text-[#163300] dark:text-[#9fe870] hover:underline font-semibold">www.aboutads.info</a>. For more information on how Google uses data when you use our partners' sites or apps, please review <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener noreferrer" class="text-[#163300] dark:text-[#9fe870] hover:underline font-semibold">Google's Partner Data Policy</a>.
            </p>

            <h2 class="text-2xl font-bold text-base-content pt-6 border-t border-base-200">3. Diagnostics &amp; Server Logs</h2>
            <p>
                Tool4SaaS operates on a local-first architecture without intrusive behavioral tracking scripts inside our tools. Standard web server error logs and aggregated search console metrics may be reviewed strictly to monitor uptime, resolve broken links, and maintain service reliability. We never sell or transmit personally identifiable information (PII).
            </p>

            <h2 class="text-2xl font-bold text-base-content pt-6 border-t border-base-200">4. Third-Party Processors</h2>
            <p>
                Three providers process limited technical data so the site can load and stay free:
            </p>
            <ul class="list-disc pl-6 space-y-2">
                <li><strong>Google Analytics 4</strong> — aggregated traffic statistics, with IP anonymisation enabled and Consent Mode v2 active.</li>
                <li><strong>Google AdSense</strong> — advertising delivery and frequency capping. Visitors in the EEA, the UK and Switzerland must consent before personalized advertising cookies are used.</li>
                <li><strong>Cloudflare</strong> — DNS, CDN and bot protection, which necessarily sees the IP address of every request.</li>
            </ul>
            <p>
                Each provider processes data under its own privacy policy and its own safeguards for international transfers. We do not receive the content you type or upload into any tool.
            </p>

            <h2 id="your-rights" class="text-2xl font-bold text-base-content pt-6 border-t border-base-200">5. Your Rights (EEA, UK and California)</h2>
            <p>
                Depending on where you live, you may have the right to access, correct, delete, restrict or object to the processing of your personal data, to receive it in a portable format, and to withdraw consent at any time. You may also lodge a complaint with your local data protection authority in the EEA or the UK, or with the California Attorney General.
            </p>
            <p>
                Our legal bases are <strong>consent</strong> for analytics and advertising cookies, and <strong>legitimate interests</strong> for security, abuse prevention and aggregate traffic measurement. We do not sell or share personal information as defined by the CCPA/CPRA, we do not build advertising profiles from tool inputs, and we do not process the content you enter into our tools at all.
            </p>
            <p>
                To exercise any of these rights, use our <a href="{{ route('contact') }}" class="text-[#163300] dark:text-[#9fe870] hover:underline font-semibold">contact form</a>. We respond within 30 days. You can withdraw advertising consent at any time through the cookie banner or by clearing site data in your browser.
            </p>
        </div>
    </div>
</x-layouts.app>
