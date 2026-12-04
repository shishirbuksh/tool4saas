<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\BlogPillarDTO;
use App\DTOs\BlogPostDTO;

final class BlogService
{
    /** @var list<BlogPillarDTO>|null */
    private ?array $pillars = null;

    /** @var list<BlogPostDTO>|null */
    private ?array $posts = null;

    /** @var list<BlogPostDTO>|null */
    private ?array $linkingPosts = null;

    /**
     * @return list<BlogPillarDTO>
     */
    public function getAllPillars(): array
    {
        if ($this->pillars !== null) {
            return $this->pillars;
        }

        $path = storage_path('app/blog/pillars.json');
        if (! file_exists($path)) {
            return [];
        }

        /** @var list<array<string, mixed>> $raw */
        $raw = json_decode((string) file_get_contents($path), true) ?: [];

        $this->pillars = array_map(
            fn (array $p): BlogPillarDTO => BlogPillarDTO::fromArray($p),
            $raw
        );

        return $this->pillars;
    }

    public function getPillar(string $pillar): ?BlogPillarDTO
    {
        foreach ($this->getAllPillars() as $p) {
            if ($p->pillar === $pillar) {
                return $p;
            }
        }

        return null;
    }

    public function getPillarByToolSlug(string $toolSlug): ?BlogPillarDTO
    {
        foreach ($this->getAllPillars() as $p) {
            if ($p->toolSlug === $toolSlug) {
                return $p;
            }
        }

        return null;
    }

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     url: string,
     *     badge: string,
     *     readingMinutes: int,
     *     pillarSlug: string,
     *     relatedPosts: list<array{title: string, url: string}>
     * }|null
     */
    public function getGuideRecommendationForTool(string $toolSlug, string $categoryId): ?array
    {
        $linkPosts = $this->getLinkingPosts();

        /** @var array<string, BlogPostDTO> $pillarPosts */
        $pillarPosts = [];
        /** @var array<string, list<BlogPostDTO>> $clustersByPillar */
        $clustersByPillar = [];

        foreach ($linkPosts as $linkPost) {
            if ($linkPost->kind === 'pillar') {
                $pillarPosts[$linkPost->pillar] = $linkPost;

                continue;
            }

            if (! $linkPost->isNoindex) {
                $clustersByPillar[$linkPost->pillar][] = $linkPost;
            }
        }

        // 1. Direct pillar match
        $pillar = $this->getPillarByToolSlug($toolSlug);
        if ($pillar !== null) {
            return $this->buildRecommendation(
                $pillar->title,
                $pillar->description,
                '/blog/'.$pillar->pillar,
                'Comprehensive Guide & Tutorial Hub',
                isset($pillarPosts[$pillar->pillar]) ? $pillarPosts[$pillar->pillar]->readingMinutes : 10,
                $pillar->pillar,
                $clustersByPillar[$pillar->pillar] ?? [],
            );
        }

        // 2. Direct post match in toolSlugs
        foreach ($linkPosts as $post) {
            if ($post->isNoindex || ! in_array($toolSlug, $post->toolSlugs, true)) {
                continue;
            }

            return $this->buildRecommendation(
                $post->title,
                $post->description,
                $this->postUrl($post),
                'Step-by-Step Technical Tutorial',
                $post->readingMinutes,
                $post->pillar,
                $this->orderedRelated($post, $pillarPosts, $clustersByPillar, 3),
            );
        }

        // 3. Category & Tool Override Mapping for Deep Topical Reverse-Silo
        $toolOverrides = [
            'cagr-calculator' => 'sip-calculator-guide',
            'compound-interest-calculator' => 'sip-calculator-guide',
            'auto-loan-calculator' => 'mortgage-calculator-guide',
            'simple-interest-calculator' => 'percentage-calculator-guide',
            'percentage-change' => 'percentage-calculator-guide',
            'discount-calculator' => 'percentage-calculator-guide',
            'gst-calculator' => 'invoice-generator-guide',
            'json-to-yaml' => 'json-formatter-guide',
            'yaml-to-json' => 'json-formatter-guide',
            'uuid-generator' => 'password-generator-guide',
            'case-converter' => 'word-counter-guide',
            'text-diff' => 'word-counter-guide',
            'text-tools' => 'word-counter-guide',
            'markdown-editor' => 'word-counter-guide',
            'base64-tool' => 'json-formatter-guide',
            'hash-generator' => 'password-generator-guide',
            'regex-tester' => 'json-formatter-guide',
            'svg-optimizer' => 'image-compressor-guide',
            'color-contrast' => 'image-compressor-guide',
            'color-converter' => 'image-compressor-guide',
        ];

        $catMap = [
            'text-documents' => 'word-counter-guide',
            'business' => 'invoice-generator-guide',
            'developer' => 'json-formatter-guide',
            'converters' => 'json-formatter-guide',
            'generators' => 'password-generator-guide',
            'images-design' => 'image-compressor-guide',
            'pdf' => 'pdf-merge-guide',
            'calculators' => 'percentage-calculator-guide',
            'finance' => 'mortgage-calculator-guide',
            'health' => 'bmi-calculator-guide',
            'seo' => 'seo-analyzer-guide',
            'time' => 'age-calculator-guide',
        ];

        $targetPillarSlug = $toolOverrides[$toolSlug] ?? ($catMap[$categoryId] ?? 'invoice-generator-guide');
        $fallbackPillar = $this->getPillar($targetPillarSlug);

        if ($fallbackPillar !== null) {
            return $this->buildRecommendation(
                $fallbackPillar->title,
                $fallbackPillar->description,
                '/blog/'.$fallbackPillar->pillar,
                'Recommended Reference Guide',
                isset($pillarPosts[$fallbackPillar->pillar]) ? $pillarPosts[$fallbackPillar->pillar]->readingMinutes : 10,
                $fallbackPillar->pillar,
                $clustersByPillar[$fallbackPillar->pillar] ?? [],
            );
        }

        return null;
    }

    /**
     * Cross-linking index: the compiled PHP array when it is fresh, otherwise
     * the full posts list (so local development never depends on a build step).
     *
     * @return list<BlogPostDTO>
     */
    public function getLinkingPosts(): array
    {
        if ($this->linkingPosts !== null) {
            return $this->linkingPosts;
        }

        $compiled = storage_path('app/blog/compiled-index.php');
        $source = storage_path('app/blog/posts.json');

        if (is_file($compiled) && (! is_file($source) || filemtime($compiled) >= filemtime($source))) {
            /** @var mixed $data */
            $data = require $compiled;
            $rawPosts = is_array($data) && isset($data['posts']) && is_array($data['posts']) ? $data['posts'] : [];

            /** @var list<array<string, mixed>> $rawPosts */
            $rawPosts = array_values(array_filter($rawPosts, 'is_array'));

            return $this->linkingPosts = array_map(
                static fn (array $post): BlogPostDTO => BlogPostDTO::fromArray($post),
                $rawPosts
            );
        }

        return $this->linkingPosts = $this->getAllPosts();
    }

    /**
     * @param  list<BlogPostDTO>  $related
     * @return array{
     *     title: string,
     *     description: string,
     *     url: string,
     *     badge: string,
     *     readingMinutes: int,
     *     pillarSlug: string,
     *     relatedPosts: list<array{title: string, url: string}>
     * }
     */
    private function buildRecommendation(
        string $title,
        string $description,
        string $path,
        string $badge,
        int $readingMinutes,
        string $pillarSlug,
        array $related,
    ): array {
        /** @var list<array{title: string, url: string}> $relPosts */
        $relPosts = array_map(fn (BlogPostDTO $post): array => [
            'title' => $post->title,
            'url' => $this->postUrl($post),
        ], array_slice($related, 0, 5));

        return [
            'title' => $title,
            'description' => $description,
            'url' => url($path),
            'badge' => $badge,
            'readingMinutes' => $readingMinutes,
            'pillarSlug' => $pillarSlug,
            'relatedPosts' => $relPosts,
        ];
    }

    private function postUrl(BlogPostDTO $post): string
    {
        return $post->kind === 'pillar'
            ? url('/blog/'.$post->pillar)
            : url('/blog/'.$post->pillar.'/'.$post->slug);
    }

    /**
     * @param  array<string, BlogPostDTO>  $pillarPosts
     * @param  array<string, list<BlogPostDTO>>  $clustersByPillar
     * @return list<BlogPostDTO>
     */
    private function orderedRelated(
        BlogPostDTO $post,
        array $pillarPosts,
        array $clustersByPillar,
        int $limit,
    ): array {
        $related = [];

        if ($post->kind !== 'pillar' && isset($pillarPosts[$post->pillar])) {
            $related[] = $pillarPosts[$post->pillar];
        }

        $explicit = [];
        $rest = [];

        foreach ($clustersByPillar[$post->pillar] ?? [] as $candidate) {
            if ($candidate->slug === $post->slug) {
                continue;
            }

            if (in_array($candidate->slug, $post->relatedSlugs, true)) {
                $explicit[] = $candidate;
            } else {
                $rest[] = $candidate;
            }
        }

        return array_slice(array_merge($related, $explicit, $rest), 0, $limit);
    }

    /**
     * @return list<BlogPostDTO>
     */
    public function getAllPosts(): array
    {
        if ($this->posts !== null) {
            return $this->posts;
        }

        $compiled = storage_path('app/blog/compiled-posts.php');
        $source = storage_path('app/blog/posts.json');

        if (is_file($compiled) && (! is_file($source) || filemtime($compiled) >= filemtime($source))) {
            /** @var mixed $data */
            $data = require $compiled;
            $rawPosts = is_array($data) && isset($data['posts']) && is_array($data['posts']) ? $data['posts'] : [];

            /** @var list<array<string, mixed>> $rawPosts */
            $rawPosts = array_values(array_filter($rawPosts, 'is_array'));

            return $this->posts = array_map(
                static fn (array $post): BlogPostDTO => BlogPostDTO::fromArray($post),
                $rawPosts
            );
        }

        $path = storage_path('app/blog/posts.json');
        if (! file_exists($path)) {
            return [];
        }

        /** @var list<array<string, mixed>> $raw */
        $raw = json_decode((string) file_get_contents($path), true) ?: [];

        $this->posts = array_map(
            fn (array $p): BlogPostDTO => BlogPostDTO::fromArray($p),
            $raw
        );

        return $this->posts;
    }

    public function getPillarPost(string $pillar): ?BlogPostDTO
    {
        foreach ($this->getAllPosts() as $post) {
            if ($post->pillar === $pillar && $post->kind === 'pillar') {
                return $post;
            }
        }

        return null;
    }

    public function getClusterPost(string $pillar, string $cluster): ?BlogPostDTO
    {
        foreach ($this->getAllPosts() as $post) {
            if ($post->pillar === $pillar && $post->slug === $cluster && $post->kind === 'cluster') {
                return $post;
            }
        }

        return null;
    }

    /**
     * @return list<BlogPostDTO>
     */
    public function getClustersForPillar(string $pillar): array
    {
        $clusters = [];
        foreach ($this->getAllPosts() as $post) {
            if ($post->pillar === $pillar && $post->kind === 'cluster') {
                $clusters[] = $post;
            }
        }

        return $clusters;
    }

    /**
     * @return list<BlogPostDTO>
     */
    public function getRelatedPosts(BlogPostDTO $post, int $limit = 4): array
    {
        $allClusters = array_values(array_filter(
            $this->getClustersForPillar($post->pillar),
            fn (BlogPostDTO $c): bool => ! $c->isNoindex
        ));

        $siblings = array_values(array_filter(
            $allClusters,
            fn (BlogPostDTO $c): bool => $c->slug !== $post->slug
        ));

        if ($post->kind === 'pillar') {
            $explicit = [];
            foreach ($post->relatedSlugs as $slug) {
                foreach ($siblings as $sibling) {
                    if ($sibling->slug === $slug) {
                        $explicit[] = $sibling;
                        break;
                    }
                }
            }

            $explicitSlugs = array_fill_keys(array_map(fn (BlogPostDTO $e): string => $e->slug, $explicit), true);
            $rest = array_values(array_filter(
                $siblings,
                fn (BlogPostDTO $s): bool => ! isset($explicitSlugs[$s->slug])
            ));

            return array_slice(array_merge($explicit, $rest), 0, $limit);
        }

        // Ring mesh topology for cluster posts
        $currentIndex = -1;
        foreach ($allClusters as $idx => $candidate) {
            if ($candidate->slug === $post->slug) {
                $currentIndex = $idx;
                break;
            }
        }

        $rotatedSiblings = [];
        $count = count($allClusters);
        if ($currentIndex >= 0 && $count > 1) {
            for ($i = 1; $i < $count; $i++) {
                $candidate = $allClusters[($currentIndex + $i) % $count];
                if ($candidate->slug !== $post->slug) {
                    $rotatedSiblings[] = $candidate;
                }
            }
        } else {
            $rotatedSiblings = $siblings;
        }

        $ringAnchor = $rotatedSiblings[0] ?? null;

        $explicit = [];
        foreach ($post->relatedSlugs as $slug) {
            if ($ringAnchor !== null && $slug === $ringAnchor->slug) {
                continue;
            }
            foreach ($allClusters as $c) {
                if ($c->slug === $slug && $c->slug !== $post->slug) {
                    $explicit[] = $c;
                    break;
                }
            }
        }

        $seeded = array_merge($ringAnchor !== null ? [$ringAnchor] : [], $explicit);
        $seededSlugs = array_fill_keys(array_map(fn (BlogPostDTO $e): string => $e->slug, $seeded), true);
        $remaining = array_values(array_filter(
            $rotatedSiblings,
            fn (BlogPostDTO $s): bool => ! isset($seededSlugs[$s->slug])
        ));

        $ordered = array_merge($seeded, $remaining);
        $pillar = $this->getPillarPost($post->pillar);
        $pillarOffset = $pillar !== null ? 1 : 0;
        $rest = array_slice($ordered, 0, max(0, $limit - $pillarOffset));

        return array_slice(array_merge($pillar !== null ? [$pillar] : [], $rest), 0, $limit);
    }

    /**
     * @return list<array{meta: BlogPillarDTO, words: int, clusters: list<BlogPostDTO>}>
     */
    public function getBlogIndexSections(): array
    {
        /** @var array<string, BlogPostDTO> $pillarPosts */
        $pillarPosts = [];
        /** @var array<string, list<BlogPostDTO>> $clustersByPillar */
        $clustersByPillar = [];

        foreach ($this->getAllPosts() as $post) {
            if ($post->kind === 'pillar') {
                $pillarPosts[$post->pillar] = $post;
            } elseif ($post->kind === 'cluster' && ! $post->isNoindex) {
                $clustersByPillar[$post->pillar][] = $post;
            }
        }

        $sections = [];
        foreach ($this->getAllPillars() as $pillar) {
            $pillarPost = $pillarPosts[$pillar->pillar] ?? null;
            $clusters = $clustersByPillar[$pillar->pillar] ?? [];
            $words = $pillarPost !== null ? $pillarPost->wordCount() : 0;

            $sections[] = [
                'meta' => $pillar,
                'words' => $words,
                'clusters' => $clusters,
            ];
        }

        return $sections;
    }
}
