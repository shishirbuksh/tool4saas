<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\BlogPostDTO;
use App\DTOs\CategoryDTO;
use App\DTOs\ToolDTO;

final class SeoService
{
    public const string BRAND_SUFFIX = ' | Tool4SaaS';

    public const int MIN_TITLE = 50;

    public const int MAX_TITLE = 60;

    /**
     * Hard ceiling for a headline that stands without the brand suffix.
     * Google truncates around 600px, which is roughly 70 average characters.
     */
    public const int MAX_HEADLINE = 70;

    /** @var list<string> */
    private const array BENEFIT_PADS = [
        ' - Fast, Free & Private Browser Tool',
        ' - Free Private Browser Utility',
        ' - Free Online Browser Tool',
        ' - Complete Guide & Tutorial',
        ' - Step-by-Step Guide & Tips',
        ' - Free Calculation Tool',
        ' - Free Online Generator',
        ' - Free Online Converter',
        ' - Free Online Utility',
        ' - Free Step-by-Step Guide',
        ' - Free Online Tool',
        ' - Complete Guide',
        ' - Free Tool Online',
        ' - Free Guide',
        ' - Online Tool',
        ' - Free Online',
        ' - Free Tool',
        ' - Free',
        ' Online',
    ];

    /** @var list<string> */
    private const array DESC_BENEFIT_PADS = [
        ' 100% free, private, and runs entirely in your browser.',
        ' Free, private, and runs locally on your device.',
        ' Fast, free, and runs securely in your browser.',
        ' Free, local-first, and requires no registration.',
        ' Fast, free, and runs privately on your device.',
        ' Free, private, and requires no account signup.',
        ' Free and runs securely in your browser.',
        ' Free and runs privately on your device.',
        ' Free, private, and requires no signup.',
        ' Free, private, and works offline.',
        ' Free, private, and no signup.',
        ' Free and runs in your browser.',
        ' Free, private, and offline.',
        ' Free and works offline.',
        ' Free, with no signup.',
        ' Free and private.',
        ' Free online.',
    ];

    public function stripBrandSuffix(string $title, string $suffix = self::BRAND_SUFFIX): string
    {
        $t = $this->normalize($title);
        $suffixes = [
            $suffix,
            trim($suffix),
            ' | Tool4SaaS',
            ' — Tool4SaaS',
            ' - Tool4SaaS',
            ' |Tool4SaaS',
            ' -Tool4SaaS',
            'Tool4SaaS',
        ];

        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($suffixes as $s) {
                if (str_ends_with($t, $s)) {
                    $t = trim(substr($t, 0, -strlen($s)));
                    $t = trim((string) preg_replace('/[\s|—–\-]+$/u', '', $t));
                    $changed = true;
                }
            }
        }

        return $t;
    }

    public function fitMetaTitle(string $primary, string $suffix = self::BRAND_SUFFIX): string
    {
        $stripped = $this->stripBrandSuffix($primary, $suffix);
        $title = $this->trimTrailingDangling($stripped);
        if ($title === '') {
            return trim($suffix);
        }

        $withSuffix = $title.$suffix;
        $len = mb_strlen($withSuffix);
        if ($len >= self::MIN_TITLE && $len <= self::MAX_TITLE) {
            return $withSuffix;
        }

        // If too short, append benefit pad
        if ($len < self::MIN_TITLE) {
            foreach (self::BENEFIT_PADS as $pad) {
                $candidate = $title.$pad.$suffix;
                $cLen = mb_strlen($candidate);
                if ($cLen >= self::MIN_TITLE && $cLen <= self::MAX_TITLE) {
                    return $candidate;
                }
            }
        }

        // If too long, cut words cleanly
        if ($len > self::MAX_TITLE) {
            $words = explode(' ', $title);
            while (count($words) > 1) {
                array_pop($words);
                $joined = $this->trimTrailingDangling(implode(' ', $words));
                $totalLen = mb_strlen($joined.$suffix);
                if ($totalLen >= self::MIN_TITLE && $totalLen <= self::MAX_TITLE) {
                    return $joined.$suffix;
                }
                if ($totalLen < self::MIN_TITLE) {
                    foreach (self::BENEFIT_PADS as $pad) {
                        $padded = $joined.$pad.$suffix;
                        $pLen = mb_strlen($padded);
                        if ($pLen >= self::MIN_TITLE && $pLen <= self::MAX_TITLE) {
                            return $padded;
                        }
                    }
                    break;
                }
            }
        }

        return $withSuffix;
    }

    public function fitMetaDescription(string $desc): string
    {
        $text = $this->normalize($desc);
        $len = mb_strlen($text);
        if ($len >= 60 && $len <= 160) {
            return $text;
        }

        if ($len > 160) {
            $candidate = mb_substr($text, 0, 160);
            $lastPunct = max(mb_strrpos($candidate, '. ') ?: -1, mb_strrpos($candidate, '; ') ?: -1);
            if ($lastPunct >= 135) {
                return trim(mb_substr($candidate, 0, $lastPunct + 1));
            }
            $lastSpace = mb_strrpos($candidate, ' ') ?: -1;
            if ($lastSpace >= 135) {
                return rtrim(mb_substr($candidate, 0, $lastSpace), " \t\n\r\0\x0B,;:—–-").'.';
            }

            return trim(mb_substr($candidate, 0, 157)).'...';
        }

        foreach (self::DESC_BENEFIT_PADS as $pad) {
            $candidate = str_ends_with($text, '.') ? mb_substr($text, 0, -1).'.'.$pad : $text.'.'.$pad;
            $cLen = mb_strlen($candidate);
            if ($cLen >= 60 && $cLen <= 160) {
                return $candidate;
            }
        }

        return $text;
    }

    public function toolMetaTitle(ToolDTO $tool): string
    {
        if (! empty($tool->seoTitle)) {
            return $this->fitMetaTitle($tool->seoTitle);
        }

        $preferred = $this->normalize($tool->title);
        $candidate = "{$preferred} - {$this->normalize($tool->short)}";
        $fitted = $this->fitMetaTitle($candidate);
        if (mb_strlen($fitted) >= self::MIN_TITLE && mb_strlen($fitted) <= self::MAX_TITLE) {
            return $fitted;
        }

        return $this->fitMetaTitle($preferred);
    }

    public function formatTitle(string $title, ?string $seoTitle = null, int $maxWithSuffix = 72): string
    {
        $preferred = $this->normalize($seoTitle ?? $title);
        $stripped = $this->stripBrandSuffix($preferred);
        if ($stripped === '') {
            return trim(self::BRAND_SUFFIX);
        }

        // Preserve complete editorial & category headlines without tool padding or mid-phrase truncation
        if (mb_strlen($stripped.self::BRAND_SUFFIX) <= $maxWithSuffix) {
            return $stripped.self::BRAND_SUFFIX;
        }

        // The brand suffix is the part Google drops first, so shed it before
        // touching the headline. Google renders the site name next to the result
        // anyway, and a complete headline beats a truncated one.
        if (mb_strlen($stripped) <= self::MAX_HEADLINE) {
            return $stripped;
        }

        $budget = self::MAX_HEADLINE;
        $sliced = mb_substr($stripped, 0, $budget);
        $lastSpace = mb_strrpos($sliced, ' ');
        if ($lastSpace !== false && $lastSpace >= 25) {
            $sliced = mb_substr($sliced, 0, $lastSpace);
        }
        $clean = $this->trimTrailingDangling($sliced);

        return $clean !== '' ? $clean : $stripped;
    }

    public function formatDescription(string $description): string
    {
        return $this->fitMetaDescription($this->normalize($description));
    }

    /**
     * Canonical organization entity used as publisher/provider across every page type.
     *
     * @return array<string, mixed>
     */
    private function organizationNode(string $base): array
    {
        return [
            '@type' => 'Organization',
            '@id' => "{$base}/#organization",
            'name' => 'Tool4SaaS',
            'url' => "{$base}/",
            'description' => 'Browser-based productivity utilities for PDFs, images, text, developer tasks, and everyday calculations.',
            'knowsAbout' => [
                'PDF tools',
                'Image compression and conversion',
                'Online calculators',
                'Developer utilities',
                'Text processing',
                'SEO tools',
            ],
            'logo' => [
                '@type' => 'ImageObject',
                'url' => "{$base}/icon-512.png",
                'width' => 512,
                'height' => 512,
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'url' => "{$base}/contact",
                'availableLanguage' => ['English'],
            ],
            'publishingPrinciples' => "{$base}/methodology",
            'subOrganization' => ['@id' => "{$base}/#editorial-team"],
        ];
    }

    /**
     * Editorial team that authors and reviews content. Modelled as a
     * sub-organization so we never invent a Person author.
     *
     * @return array<string, mixed>
     */
    private function editorialTeamNode(string $base): array
    {
        return [
            '@type' => 'Organization',
            '@id' => "{$base}/#editorial-team",
            'name' => 'Tool4SaaS Editorial & Engineering Team',
            'url' => "{$base}/author",
            'parentOrganization' => ['@id' => "{$base}/#organization"],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function websiteNode(string $base): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => "{$base}/#website",
            'url' => "{$base}/",
            'name' => 'Tool4SaaS',
            'inLanguage' => 'en',
            'publisher' => ['@id' => "{$base}/#organization"],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildToolJsonLd(ToolDTO $tool, string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        $url = "{$base}/{$tool->slug}";
        /** @var array<string, array{modified?: string, published?: string}> $toolDates */
        $toolDates = (array) config('dates.tool_dates', []);
        $sitePublished = (string) config('dates.site_published', '2026-09-14');
        $datePublished = (string) ($toolDates[$tool->slug]['published'] ?? $sitePublished);
        $dateModified = (string) ($toolDates[$tool->slug]['modified'] ?? $datePublished);

        $categoryMap = [
            'business' => 'BusinessApplication',
            'developer' => 'DeveloperApplication',
            'finance' => 'FinanceApplication',
            'health' => 'HealthApplication',
            'images-design' => 'DesignApplication',
            'calculators' => 'UtilitiesApplication',
            'converters' => 'UtilitiesApplication',
            'generators' => 'UtilitiesApplication',
            'pdf' => 'UtilitiesApplication',
            'seo' => 'UtilitiesApplication',
            'text-documents' => 'UtilitiesApplication',
            'time' => 'UtilitiesApplication',
        ];

        $appCategory = $categoryMap[$tool->category] ?? 'UtilitiesApplication';

        $editorialTeam = $this->editorialTeamNode($base);

        $organization = $this->organizationNode($base);

        $webAppEntity = [
            '@type' => 'WebApplication',
            '@id' => "{$url}#webapp",
            'url' => $url,
            'name' => $tool->title,
            'image' => "{$base}/og/{$tool->slug}.png",
            'applicationCategory' => $appCategory,
            'operatingSystem' => 'Any',
            'browserRequirements' => 'Requires JavaScript. Works in all modern browsers.',
            'description' => self::stripMarkdown($tool->description),
            'inLanguage' => 'en',
            'isAccessibleForFree' => true,
            'datePublished' => $datePublished,
            'dateModified' => $dateModified,
            'offers' => [
                '@type' => 'Offer',
                'price' => '0',
                'priceCurrency' => 'USD',
            ],
            'featureList' => array_slice($tool->keywords, 0, 5),
            'author' => ['@id' => "{$base}/#editorial-team"],
            'provider' => ['@id' => "{$base}/#organization"],
        ];

        $graph = [
            [
                '@type' => 'WebPage',
                '@id' => "{$url}#webpage",
                'url' => $url,
                'name' => $tool->title,
                'description' => self::stripMarkdown($tool->description),
                'inLanguage' => 'en',
                'datePublished' => $datePublished,
                'dateModified' => $dateModified,
                'lastReviewed' => $dateModified,
                'author' => ['@id' => "{$base}/#editorial-team"],
                'reviewedBy' => ['@id' => "{$base}/#editorial-team"],
                'isPartOf' => ['@id' => "{$base}/#website"],
                'mainEntity' => ['@id' => "{$url}#webapp"],
                'breadcrumb' => ['@id' => "{$url}#breadcrumb"],
            ],
            $webAppEntity,
            [
                '@type' => 'BreadcrumbList',
                '@id' => "{$url}#breadcrumb",
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Home',
                        'item' => "{$base}/",
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $tool->categoryEnum()->label(),
                        'item' => "{$base}/category/{$tool->category}",
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 3,
                        'name' => $tool->title,
                        'item' => $url,
                    ],
                ],
            ],
            $organization,
            $editorialTeam,
            $this->websiteNode($base),
        ];

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /**
     * @return array<string, mixed>
     */
    public function generateBlogPostJsonLd(BlogPostDTO $post, string $baseUrl, ?string $pillarTitle = null): array
    {
        $base = rtrim($baseUrl, '/');
        $canonical = $post->kind === 'pillar'
            ? "{$base}/blog/{$post->pillar}"
            : "{$base}/blog/{$post->pillar}/{$post->slug}";

        $ogImage = $post->kind === 'pillar'
            ? "{$base}/og/blog/{$post->pillar}.png"
            : "{$base}/og/blog/{$post->pillar}/{$post->slug}.png";

        $crumbs = $post->kind === 'pillar'
            ? [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => "{$base}/"],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => "{$base}/blog"],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $canonical],
            ]
            : [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => "{$base}/"],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => "{$base}/blog"],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $pillarTitle ?? $post->pillar, 'item' => "{$base}/blog/{$post->pillar}"],
                ['@type' => 'ListItem', 'position' => 4, 'name' => $post->title, 'item' => $canonical],
            ];

        $authorOrg = $this->editorialTeamNode($base);

        $publisherOrg = $this->organizationNode($base);

        $graph = [
            [
                '@type' => 'WebPage',
                '@id' => "{$canonical}#webpage",
                'url' => $canonical,
                'name' => $post->title,
                'description' => $post->description,
                'inLanguage' => 'en',
                'datePublished' => $post->published,
                'dateModified' => $post->updated,
                'lastReviewed' => $post->updated,
                'author' => ['@id' => "{$base}/#editorial-team"],
                'reviewedBy' => ['@id' => "{$base}/#editorial-team"],
                'isPartOf' => ['@id' => "{$base}/#website"],
                'mainEntity' => ['@id' => "{$canonical}#article"],
                'breadcrumb' => ['@id' => "{$canonical}#breadcrumb"],
            ],
            [
                '@type' => 'BlogPosting',
                '@id' => "{$canonical}#article",
                'headline' => $post->title,
                'description' => $post->description,
                'url' => $canonical,
                'image' => $ogImage,
                'inLanguage' => 'en',
                'articleSection' => $pillarTitle ?? $post->pillar,
                'keywords' => array_slice($post->keywords, 0, 8),
                'wordCount' => $post->wordCount(),
                'datePublished' => $post->published,
                'dateModified' => $post->updated,
                'author' => ['@id' => "{$base}/#editorial-team"],
                'publisher' => ['@id' => "{$base}/#organization"],
                'isPartOf' => ['@id' => "{$base}/#website"],
                'mainEntityOfPage' => ['@id' => "{$canonical}#webpage"],
            ],
            [
                '@type' => 'BreadcrumbList',
                '@id' => "{$canonical}#breadcrumb",
                'itemListElement' => $crumbs,
            ],
            $publisherOrg,
            $authorOrg,
            $this->websiteNode($base),
        ];

        if (! empty($post->faqs)) {
            $faqEntities = [];

            foreach ($post->faqs as $faq) {
                $question = trim(strip_tags($faq['question']));
                $answerHtml = self::renderInlineMarkdown($faq['answer']);
                $answer = trim(strip_tags($answerHtml));

                if ($question !== '' && $answer !== '') {
                    $faqEntities[] = [
                        '@type' => 'Question',
                        'name' => $question,
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => $answer,
                        ],
                    ];
                }
            }

            if (! empty($faqEntities)) {
                $graph[] = [
                    '@type' => 'FAQPage',
                    '@id' => $canonical.'#faq',
                    'mainEntity' => $faqEntities,
                ];
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
    }

    /**
     * @param  list<CategoryDTO>|null  $categories
     * @return array<string, mixed>
     */
    public function buildHomeJsonLd(string $baseUrl, ?array $categories = null): array
    {
        $base = rtrim($baseUrl, '/');
        $homeDescription = 'Free, private online tools for PDFs, images, text, and calculators. Zero cloud data transmission.';

        $pageNode = [
            '@type' => 'CollectionPage',
            '@id' => "{$base}/#webpage",
            'url' => "{$base}/",
            'name' => 'Tool4SaaS — Free Private Online Utilities',
            'description' => $homeDescription,
            'inLanguage' => 'en',
            'isPartOf' => ['@id' => "{$base}/#website"],
            'about' => ['@id' => "{$base}/#organization"],
        ];

        $graph = [
            $pageNode,
            [
                '@type' => 'WebSite',
                '@id' => "{$base}/#website",
                'url' => "{$base}/",
                'name' => 'Tool4SaaS',
                'description' => $homeDescription,
                'inLanguage' => 'en',
                'publisher' => ['@id' => "{$base}/#organization"],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => "{$base}/?q={search_term_string}",
                    'query-input' => 'required name=search_term_string',
                ],
            ],
            $this->organizationNode($base),
            $this->editorialTeamNode($base),
        ];

        if (! empty($categories)) {
            $categoryItems = [];
            foreach ($categories as $cat) {
                if (! $cat->isIndexable()) {
                    continue;
                }
                $categoryItems[] = [
                    '@type' => 'ListItem',
                    'position' => count($categoryItems) + 1,
                    'name' => $cat->label,
                    'url' => "{$base}/category/{$cat->id}",
                ];
            }

            if (! empty($categoryItems)) {
                $graph[0]['mainEntity'] = ['@id' => "{$base}/#categories"];
                $graph[] = [
                    '@type' => 'ItemList',
                    '@id' => "{$base}/#categories",
                    'numberOfItems' => count($categoryItems),
                    'itemListElement' => $categoryItems,
                ];
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
    }

    /**
     * Build clean WebPage / AboutPage / ContactPage JSON-LD with BreadcrumbList for static trust pages.
     *
     * @return array<string, mixed>
     */
    public function buildStaticPageJsonLd(
        string $pageType,
        string $name,
        string $description,
        string $canonical,
        string $crumbLabel,
        ?string $mainEntityId = null,
    ): array {
        $base = rtrim((string) config('app.url', 'https://tool4saas.com'), '/');

        $pageNode = [
            '@type' => $pageType,
            '@id' => "{$canonical}#webpage",
            'url' => $canonical,
            'name' => $name,
            'description' => $description,
            'inLanguage' => 'en',
            'isPartOf' => ['@id' => "{$base}/#website"],
            'publisher' => ['@id' => "{$base}/#organization"],
            'breadcrumb' => ['@id' => "{$canonical}#breadcrumb"],
        ];

        if ($mainEntityId !== null && $mainEntityId !== '') {
            $pageNode['mainEntity'] = ['@id' => $mainEntityId];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $pageNode,
                [
                    '@type' => 'BreadcrumbList',
                    '@id' => "{$canonical}#breadcrumb",
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Home',
                            'item' => "{$base}/",
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => $crumbLabel,
                            'item' => $canonical,
                        ],
                    ],
                ],
                $this->organizationNode($base),
                $this->editorialTeamNode($base),
                $this->websiteNode($base),
            ],
        ];
    }

    /**
     * Curated hub JSON-LD (CollectionPage + ItemList + BreadcrumbList + shared entities).
     *
     * @param  list<array{slug: string, name: string}>  $items
     * @return array<string, mixed>
     */
    public function buildCuratedHubJsonLd(
        string $path,
        string $name,
        string $description,
        string $crumbLabel,
        array $items,
        string $baseUrl,
    ): array {
        $base = rtrim($baseUrl, '/');
        $canonical = $base.'/'.ltrim($path, '/');

        $itemList = [];
        foreach ($items as $idx => $item) {
            $itemList[] = [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'name' => $item['name'],
                'url' => $base.'/'.ltrim($item['slug'], '/'),
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'CollectionPage',
                    '@id' => "{$canonical}#collection",
                    'url' => $canonical,
                    'name' => $name,
                    'description' => $description,
                    'inLanguage' => 'en',
                    'isPartOf' => ['@id' => "{$base}/#website"],
                    'publisher' => ['@id' => "{$base}/#organization"],
                    'breadcrumb' => ['@id' => "{$canonical}#breadcrumb"],
                    'mainEntity' => ['@id' => "{$canonical}#itemlist"],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => "{$canonical}#itemlist",
                    'numberOfItems' => count($itemList),
                    'itemListElement' => $itemList,
                ],
                [
                    '@type' => 'BreadcrumbList',
                    '@id' => "{$canonical}#breadcrumb",
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Home',
                            'item' => "{$base}/",
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => $crumbLabel,
                            'item' => $canonical,
                        ],
                    ],
                ],
                $this->organizationNode($base),
                $this->editorialTeamNode($base),
                $this->websiteNode($base),
            ],
        ];
    }

    /**
     * @param  list<ToolDTO>  $tools
     * @return array<string, mixed>
     */
    public function buildCategoryJsonLd(CategoryDTO $category, array $tools, string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        $canonical = "{$base}/category/{$category->id}";

        $itemList = [];
        foreach ($tools as $idx => $tool) {
            $itemList[] = [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'name' => $tool->title,
                'url' => "{$base}/{$tool->slug}",
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'CollectionPage',
                    '@id' => "{$canonical}#collection",
                    'url' => $canonical,
                    'name' => in_array($category->id, ['calculators', 'converters', 'generators'], true) || str_ends_with($category->label, 'Tools') ? $category->label : "{$category->label} Tools",
                    'description' => $category->description,
                    'inLanguage' => 'en',
                    'isPartOf' => ['@id' => "{$base}/#website"],
                    'publisher' => ['@id' => "{$base}/#organization"],
                    'breadcrumb' => ['@id' => "{$canonical}#breadcrumb"],
                    'mainEntity' => ['@id' => "{$canonical}#itemlist"],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => "{$canonical}#itemlist",
                    'numberOfItems' => count($itemList),
                    'itemListElement' => $itemList,
                ],
                [
                    '@type' => 'BreadcrumbList',
                    '@id' => "{$canonical}#breadcrumb",
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Home',
                            'item' => "{$base}/",
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => $category->label,
                            'item' => $canonical,
                        ],
                    ],
                ],
                $this->organizationNode($base),
                $this->editorialTeamNode($base),
                $this->websiteNode($base),
            ],
        ];
    }

    /**
     * Blog index: CollectionPage + ItemList + BreadcrumbList with the shared entity graph.
     *
     * @param  list<array{title: string, pillar: string}>  $pillars
     * @return array<string, mixed>
     */
    public function buildBlogIndexJsonLd(string $baseUrl, string $name, string $description, array $pillars = []): array
    {
        $base = rtrim($baseUrl, '/');
        $canonical = "{$base}/blog";

        $collectionNode = [
            '@type' => 'CollectionPage',
            '@id' => "{$canonical}#collection",
            'url' => $canonical,
            'name' => $name,
            'description' => $description,
            'inLanguage' => 'en',
            'isPartOf' => ['@id' => "{$base}/#website"],
            'publisher' => ['@id' => "{$base}/#organization"],
            'breadcrumb' => ['@id' => "{$canonical}#breadcrumb"],
        ];

        $graph = [
            $collectionNode,
            [
                '@type' => 'BreadcrumbList',
                '@id' => "{$canonical}#breadcrumb",
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Home',
                        'item' => "{$base}/",
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => 'Blog',
                        'item' => $canonical,
                    ],
                ],
            ],
            $this->organizationNode($base),
            $this->editorialTeamNode($base),
            $this->websiteNode($base),
        ];

        if (! empty($pillars)) {
            $itemList = [];
            foreach ($pillars as $idx => $pillar) {
                $itemList[] = [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'name' => $pillar['title'],
                    'url' => "{$base}/blog/{$pillar['pillar']}",
                ];
            }

            $graph[0]['mainEntity'] = ['@id' => "{$canonical}#itemlist"];
            $graph[] = [
                '@type' => 'ItemList',
                '@id' => "{$canonical}#itemlist",
                'numberOfItems' => count($itemList),
                'itemListElement' => $itemList,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
    }

    /**
     * Parse inline markdown (links, bold, code) into crawlable, accessible HTML.
     */
    public static function renderInlineMarkdown(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        // Escape raw HTML upfront so literal code tags (e.g. <h1>, <script>, &amp;) never break DOM or inject HTML
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // 1. Protect backtick code spans first so brackets/asterisks inside code are left verbatim
        $codeBlocks = [];
        $rendered = (string) preg_replace_callback(
            '/`([^`]+)`/',
            function (array $matches) use (&$codeBlocks): string {
                $token = '__INLINE_CODE_'.count($codeBlocks).'__';
                $codeBlocks[$token] = '<code class="px-1.5 py-0.5 rounded-md bg-base-200 text-xs font-mono">'.$matches[1].'</code>';

                return $token;
            },
            $escaped
        );

        // 2. Convert markdown links: [label](url) with safe scheme enforcement and AAA light-mode contrast
        $rendered = (string) preg_replace_callback(
            '/\[([^\]]+)\]\(([^)]+)\)/',
            function (array $matches): string {
                $label = $matches[1];
                $rawUrl = trim(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (! preg_match('#^(?:/(?!\/)|\#|https?://)#i', $rawUrl)) {
                    return $label;
                }

                $isExternal = preg_match('#^https?://#i', $rawUrl) && ! str_contains($rawUrl, 'tool4saas.com');
                $escapedUrl = htmlspecialchars($rawUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $attr = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';

                return "<a href=\"{$escapedUrl}\" class=\"font-semibold text-[#163300] dark:text-[#9fe870] hover:underline\"{$attr}>{$label}</a>";
            },
            $rendered
        );

        // 3. Convert bold: **text**
        $rendered = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $rendered);

        // 4. Restore protected inline code spans
        if (! empty($codeBlocks)) {
            $rendered = strtr($rendered, $codeBlocks);
        }

        return $rendered;
    }

    /**
     * Strip all markdown syntax and HTML tags into clean, human-readable plain text.
     */
    public static function stripMarkdown(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        // 1. Replace [label](url) with label
        $clean = (string) preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text);

        // 2. Strip bold and italic
        $clean = (string) preg_replace('/[*_]{1,3}([^*_]+)[*_]{1,3}/', '$1', $clean);

        // 3. Strip inline code
        $clean = (string) preg_replace('/`([^`]+)`/', '$1', $clean);

        // 4. Strip any residual HTML tags
        $clean = strip_tags($clean);

        // 5. Normalize whitespace
        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    private function trimTrailingPunctuation(string $text): string
    {
        return trim((string) preg_replace('/[\s,;:|—–\-&+]+$/u', '', $text));
    }

    private function trimTrailingDangling(string $text): string
    {
        $cleaned = $this->trimTrailingPunctuation($text);
        $words = explode(' ', $cleaned);
        $stopWords = ['and', 'or', 'to', 'for', 'with', 'in', 'of', 'from', 'the', 'a', 'an', 'by', 'on', 'at', 'reading', 'export'];
        while (count($words) > 1 && in_array(strtolower(end($words)), $stopWords, true)) {
            array_pop($words);
            $cleaned = $this->trimTrailingPunctuation(implode(' ', $words));
            $words = explode(' ', $cleaned);
        }

        return $cleaned;
    }
}
