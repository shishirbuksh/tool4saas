<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BlogService;
use App\Services\SeoService;
use App\Services\ToolRegistryService;
use Illuminate\Contracts\View\View;

final class HomeController
{
    public function __construct(
        private readonly ToolRegistryService $registry,
        private readonly SeoService $seo,
        private readonly BlogService $blogService,
    ) {}

    public function __invoke(): View
    {
        $categories = $this->registry->categories();
        $allTools = $this->registry->all();
        $counts = $this->registry->counts();
        $featuredPillars = array_slice($this->blogService->getAllPillars(), 0, 6);

        $grouped = [];
        foreach ($categories as $cat) {
            $catTools = array_values(array_filter(
                $allTools,
                fn ($t) => $t->category === $cat->id && $t->isIndexable()
            ));
            if (! empty($catTools)) {
                $grouped[] = [
                    'category' => $cat,
                    'tools' => $catTools,
                ];
            }
        }

        $baseUrl = rtrim((string) config('app.url', 'https://tool4saas.com'), '/');
        $totalTools = $counts['visible'];
        $metaTitle = "Tool4SaaS — {$totalTools} Free Online Developer, PDF, Text & Utility Tools";
        $metaDescription = "Use {$totalTools} free online tools for developer tasks, PDFs, images, text, and calculations. Zero accounts, 100% private, and runs entirely in your browser.";
        $jsonLd = $this->seo->buildHomeJsonLd($baseUrl, $categories);

        return view('pages.home', [
            'metaTitle' => $metaTitle,
            'metaDescription' => $metaDescription,
            'counts' => $counts,
            'toolCount' => $totalTools,
            'grouped' => $grouped,
            'featuredPillars' => $featuredPillars,
            'canonical' => "{$baseUrl}/",
            'jsonLd' => $jsonLd,
        ]);
    }
}
