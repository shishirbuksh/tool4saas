@php
    $toolCount = app(\App\Services\ToolRegistryService::class)->counts()['visible'];
@endphp
<x-card class="p-6 md:p-8" x-data="{
    title: 'Tool4SaaS — {{ $toolCount }} Free Online Developer & Productivity Tools',
    desc: 'Run {{ $toolCount }} free online tools directly in your browser with zero data storage. Calculate finances, format code, compress images, and generate assets securely.',
    h1: '{{ $toolCount }} Free Online Tools with Maximum Privacy',
    keyword: 'free online tools',
    slug: 'https://tool4saas.com/',
    get titleLen() { return this.title.trim().length; },
    get descLen() { return this.desc.trim().length; },
    get estTitlePx() { return Math.round(this.titleLen * 8.9); },
    get hasKeywordInTitle() {
        const kw = this.keyword.trim().toLowerCase();
        return !kw || this.title.toLowerCase().includes(kw);
    },
    get hasKeywordInH1() {
        const kw = this.keyword.trim().toLowerCase();
        return !kw || this.h1.toLowerCase().includes(kw);
    },
    get hasKeywordInDesc() {
        const kw = this.keyword.trim().toLowerCase();
        return !kw || this.desc.toLowerCase().includes(kw);
    },
    get checks() {
        return [
            { label: 'Title length (50–60 chars, <= 580px)', pass: this.titleLen >= 45 && this.titleLen <= 62 && this.estTitlePx <= 580 },
            { label: 'Meta description (135–160 chars)', pass: this.descLen >= 120 && this.descLen <= 165 },
            { label: 'Primary H1 heading present', pass: this.h1.trim().length >= 10 },
            { label: 'Target keyword appears in Title', pass: this.hasKeywordInTitle },
            { label: 'Target keyword appears in H1', pass: this.hasKeywordInH1 },
            { label: 'Target keyword appears in Meta Description', pass: this.hasKeywordInDesc }
        ];
    },
    get score() {
        const passed = this.checks.filter(c => c.pass).length;
        return Math.round((passed / this.checks.length) * 100);
    }
}">
    <div class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="seo-keyword" class="block text-xs font-bold uppercase tracking-wider mb-1 text-base-content/70">Target Focus Keyword</label>
                <input id="seo-keyword" aria-label="Target Focus Keyword" type="text" x-model="keyword" class="input input-bordered w-full rounded-[12px] text-sm" />
            </div>
            <div>
                <label for="seo-slug" class="block text-xs font-bold uppercase tracking-wider mb-1 text-base-content/70">Canonical URL</label>
                <input id="seo-slug" aria-label="Canonical URL" type="text" x-model="slug" class="input input-bordered w-full rounded-[12px] text-sm font-mono" />
            </div>
        </div>

        <div>
            <div class="flex justify-between items-center mb-1">
                <label for="seo-title" class="text-xs font-bold uppercase tracking-wider text-base-content/70">Page Meta Title</label>
                <span class="text-xs font-mono" :class="titleLen >= 50 && titleLen <= 60 ? 'text-success font-bold' : 'text-warning'" x-text="titleLen + ' chars (~' + estTitlePx + 'px)'"></span>
            </div>
            <input id="seo-title" aria-label="Page Meta Title" type="text" x-model="title" class="input input-bordered w-full rounded-[12px] text-sm" />
        </div>

        <div>
            <div class="flex justify-between items-center mb-1">
                <label for="seo-desc" class="text-xs font-bold uppercase tracking-wider text-base-content/70">Meta Description</label>
                <span class="text-xs font-mono" :class="descLen >= 135 && descLen <= 160 ? 'text-success font-bold' : 'text-warning'" x-text="descLen + ' / 160 chars'"></span>
            </div>
            <textarea id="seo-desc" aria-label="Meta Description" x-model="desc" rows="3" class="textarea textarea-bordered w-full rounded-[14px] text-sm leading-relaxed"></textarea>
        </div>

        <div>
            <label for="seo-h1" class="block text-xs font-bold uppercase tracking-wider mb-1 text-base-content/70">Primary H1 Heading</label>
            <input id="seo-h1" aria-label="Primary H1 Heading" type="text" x-model="h1" class="input input-bordered w-full rounded-[12px] text-sm" />
        </div>

        <div class="p-5 rounded-2xl bg-base-200/60 border border-base-300 space-y-1">
            <span class="text-[11px] uppercase tracking-wider font-mono text-base-content/60 block">Google Desktop SERP Preview</span>
            <p class="text-xs font-mono text-base-content/70 truncate" x-text="slug || 'https://tool4saas.com/'"></p>
            <p class="text-lg font-semibold text-[#1a0dab] dark:text-[#8ab4f8] leading-snug line-clamp-1" x-text="title || 'Page Title'"></p>
            <p class="text-xs text-base-content/80 leading-relaxed line-clamp-2" x-text="desc || 'Meta description snippet...'"></p>
        </div>

        <div class="p-6 rounded-[20px] bg-[#163300] text-white flex items-center justify-between">
            <div>
                <span class="text-xs uppercase tracking-widest text-[#9fe870] font-bold font-mono">On-Page SEO Health Score</span>
                <p class="font-mono text-4xl font-extrabold mt-1 text-[#9fe870]" x-text="score + ' / 100'"></p>
                <p class="text-xs text-white/70 mt-1">Evaluates SERP pixel budget, tag lengths &amp; keyword alignment.</p>
            </div>
            <div class="badge badge-lg font-bold" :class="score >= 80 ? 'badge-primary' : 'badge-warning'" x-text="score >= 80 ? 'Optimal' : 'Needs Work'"></div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <template x-for="(chk, idx) in checks" :key="idx">
                <div class="p-3 rounded-xl border text-xs flex items-center gap-2" :class="chk.pass ? 'bg-[#e2f6d5]/50 border-[#9fe870]/40 text-base-content' : 'bg-warning/10 border-warning/30 text-base-content'">
                    <span class="font-bold" :class="chk.pass ? 'text-[#054d28]' : 'text-warning'" x-text="chk.pass ? '✓' : '!'"></span>
                    <span x-text="chk.label"></span>
                </div>
            </template>
        </div>

        {{-- Technical Comparison: Google Core Web Vitals & Technical SEO Factors Matrix --}}
        <div class="mt-8 pt-6 border-t border-base-300">
            <h3 class="font-bold text-base sm:text-lg text-base-content font-display mb-4">
                Google Core Web Vitals (CWV) &amp; Technical SEO Performance Thresholds Matrix
            </h3>
            <div class="overflow-x-auto rounded-3xl border border-base-300">
                <table class="table table-zebra w-full text-xs sm:text-sm">
                    <thead class="bg-base-200 text-base-content/70 uppercase text-[11px] font-mono">
                        <tr>
                            <th>Ranking Metric</th>
                            <th>Full Name &amp; Description</th>
                            <th>Good (Pass) Threshold</th>
                            <th>Needs Work / Poor</th>
                            <th>Primary Optimization Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">LCP</td>
                            <td>Largest Contentful Paint (Main element load)</td>
                            <td class="font-bold text-success font-mono">≤ 2.5 seconds</td>
                            <td class="font-mono text-error">&gt; 4.0 seconds</td>
                            <td>Preload hero image, optimize TTFB, enable Edge CDN caching</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">INP</td>
                            <td>Interaction to Next Paint (Responsiveness)</td>
                            <td class="font-bold text-success font-mono">≤ 200 ms</td>
                            <td class="font-mono text-error">&gt; 500 ms</td>
                            <td>Break up long JS tasks (&gt;50ms), debounce input handlers</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">CLS</td>
                            <td>Cumulative Layout Shift (Visual stability)</td>
                            <td class="font-bold text-success font-mono">≤ 0.10</td>
                            <td class="font-mono text-error">&gt; 0.25</td>
                            <td>Explicit width/height on images &amp; ad slots, font-display: optional</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">TTFB</td>
                            <td>Time to First Byte (Server response speed)</td>
                            <td class="font-bold text-success font-mono">≤ 800 ms</td>
                            <td class="font-mono text-error">&gt; 1800 ms</td>
                            <td>Server OPcache, Redis query caching, HTTP/3 protocol</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">FCP</td>
                            <td>First Contentful Paint (First render)</td>
                            <td class="font-bold text-success font-mono">≤ 1.8 seconds</td>
                            <td class="font-mono text-error">&gt; 3.0 seconds</td>
                            <td>Inline critical CSS, eliminate render-blocking external scripts</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-card>
