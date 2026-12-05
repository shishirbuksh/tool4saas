<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\ToolDTO;

/**
 * Chooses the "See Also" and "Related Tools" links shown on a tool page.
 *
 * Links used to be positional across the whole catalogue: the next four tools
 * in registry order, then whatever came first in other categories. The result
 * was the same arbitrary developer tools on every finance page.
 *
 * This service instead:
 *  1. ranks tools inside the same category with a TF-IDF cosine similarity
 *     over slug, title, short description, keywords and description, so a
 *     mortgage calculator is followed by EMI, overpayment and refinance;
 *  2. keeps "See Also" inside the category (category is strong evidence of
 *     relevance, and users expect siblings there);
 *  3. fills the related mesh with the remaining siblings first. Only categories
 *     too small to fill the block borrow from explicitly partnered categories
 *     (config/tool-partners.php) instead of padding it with unrelated tools.
 *
 * Output is deterministic (ties break on slug) because it is baked into
 * cached HTML and must not change between requests.
 */
final class RelatedToolsService
{
    /**
     * @var list<string>
     */
    private const STOPWORDS = [
        'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'for', 'from',
        'free', 'how', 'in', 'into', 'is', 'it', 'its', 'no', 'not', 'of', 'on',
        'online', 'or', 'our', 'that', 'the', 'their', 'this', 'to', 'tool',
        'tools', 'tool4saas', 'use', 'using', 'vs', 'what', 'when', 'with',
        'without', 'you', 'your',
    ];

    /**
     * Baseline weights per field. Keywords carry the strongest signal because
     * they are curated search vocabulary; the description is the noisiest.
     */
    private const WEIGHT_SLUG = 2.0;

    private const WEIGHT_TITLE = 2.0;

    private const WEIGHT_SHORT = 1.5;

    private const WEIGHT_KEYWORDS = 3.0;

    private const WEIGHT_DESCRIPTION = 1.0;

    private const SEE_ALSO_COUNT = 4;

    private const RELATED_COUNT = 6;

    /**
     * How many of the six related slots may be siblings before the partner
     * categories take over.
     */
    private const RELATED_SAME_CATEGORY = 4;

    /**
     * Cross-category links are useful for discovery but weaker evidence of
     * relevance than a sibling, so at most two are shown. A shorter, more
     * accurate list beats padding the block with filler.
     */
    private const RELATED_PARTNERS = 2;

    /**
     * A category with this many siblings already fills "See Also" plus four
     * related slots without leaving the category.
     */
    private const PARTNER_THRESHOLD = 8;

    /** @var array<string, array<string, float>>|null */
    private static ?array $vectors = null;

    /** @var array<string, float> */
    private static array $norms = [];

    /** @var array<string, list<string>> */
    private static array $postings = [];

    /** @var array<string, ToolDTO> */
    private static array $toolsBySlug = [];

    public function __construct(
        private readonly ToolRegistryService $registry,
    ) {}

    /**
     * @return array{
     *     seeAlso: list<array{slug: string, title: string, short: string}>,
     *     relatedTools: list<array{slug: string, title: string, short: string}>,
     *     heading: string
     * }
     */
    public function compute(ToolDTO $tool): array
    {
        $this->boot();

        $ranked = $this->rank($tool);

        $sameCategory = $this->sameCategoryOrder($tool, $ranked);

        // Categories with plenty of siblings can fill both blocks internally;
        // partner categories are only needed by the smaller ones, where a
        // cross-category link is better than a short list.
        $partners = count($sameCategory) >= self::PARTNER_THRESHOLD
            ? []
            : $this->partnerOrder($tool, $ranked);

        $seeAlsoTools = array_slice($sameCategory, 0, self::SEE_ALSO_COUNT);

        foreach ($partners as $candidate) {
            if (count($seeAlsoTools) >= self::SEE_ALSO_COUNT) {
                break;
            }
            if (! in_array($candidate, $seeAlsoTools, true)) {
                $seeAlsoTools[] = $candidate;
            }
        }

        $relatedTools = [];

        foreach ($sameCategory as $candidate) {
            if (count($relatedTools) >= self::RELATED_SAME_CATEGORY) {
                break;
            }
            if (! in_array($candidate, $seeAlsoTools, true)) {
                $relatedTools[] = $candidate;
            }
        }

        $partnerPicks = 0;

        foreach ($partners as $candidate) {
            if (count($relatedTools) >= self::RELATED_COUNT || $partnerPicks >= self::RELATED_PARTNERS) {
                break;
            }
            if (in_array($candidate, $seeAlsoTools, true) || in_array($candidate, $relatedTools, true)) {
                continue;
            }
            $relatedTools[] = $candidate;
            $partnerPicks++;
        }

        $cat = $this->registry->findCategory($tool->category);

        return [
            'seeAlso' => array_map($this->toLink(...), array_slice($seeAlsoTools, 0, self::SEE_ALSO_COUNT)),
            'relatedTools' => array_map($this->toLink(...), array_slice($relatedTools, 0, self::RELATED_COUNT)),
            'heading' => 'More '.($cat !== null ? $cat->label : 'Related').' Tools',
        ];
    }

    /**
     * @return array{slug: string, title: string, short: string}
     */
    private function toLink(ToolDTO $tool): array
    {
        return ['slug' => $tool->slug, 'title' => $tool->title, 'short' => $tool->short];
    }

    /**
     * Siblings in similarity order, topped up with any remaining siblings in
     * curated registry order. Guarantees that a category with enough tools
     * fills the whole "See Also" row without leaving the category.
     *
     * @param  list<ToolDTO>  $ranked
     * @return list<ToolDTO>
     */
    private function sameCategoryOrder(ToolDTO $tool, array $ranked): array
    {
        $ordered = [];

        foreach ($ranked as $candidate) {
            if ($candidate->category === $tool->category) {
                $ordered[] = $candidate;
            }
        }

        foreach ($this->registry->all() as $candidate) {
            if ($candidate->category !== $tool->category || $candidate->slug === $tool->slug || ! $candidate->isIndexable()) {
                continue;
            }
            if (! in_array($candidate, $ordered, true)) {
                $ordered[] = $candidate;
            }
        }

        return $ordered;
    }

    /**
     * One tool per partnered category, best similarity first and curated
     * registry order as a fallback. Taking a single tool per partner keeps the
     * cross-category half varied instead of filling every slot from the first
     * partner category.
     *
     * @param  list<ToolDTO>  $ranked
     * @return list<ToolDTO>
     */
    private function partnerOrder(ToolDTO $tool, array $ranked): array
    {
        /** @var array<string, list<string>> $partners */
        $partners = (array) config('tool-partners', []);
        /** @var list<string> $categories */
        $categories = (array) ($partners[$tool->category] ?? []);

        $picked = [];

        foreach ($categories as $categoryId) {
            $candidate = null;

            foreach ($ranked as $rankedTool) {
                if ($rankedTool->category === $categoryId) {
                    $candidate = $rankedTool;
                    break;
                }
            }

            if ($candidate === null) {
                foreach ($this->registry->all() as $registered) {
                    if ($registered->category === $categoryId && $registered->slug !== $tool->slug && $registered->isIndexable()) {
                        $candidate = $registered;
                        break;
                    }
                }
            }

            if ($candidate !== null) {
                $picked[] = $candidate;
            }
        }

        return $picked;
    }

    /**
     * All other indexable tools, most similar first. Ties resolve on slug so
     * the order never drifts between requests.
     *
     * @return list<ToolDTO>
     */
    private function rank(ToolDTO $tool): array
    {
        $slug = $tool->slug;
        $vector = self::$vectors[$slug] ?? [];
        $norm = self::$norms[$slug] ?? 0.0;

        if ($norm <= 0.0) {
            return [];
        }

        /** @var array<string, float> $dot */
        $dot = [];
        foreach ($vector as $token => $weight) {
            foreach (self::$postings[$token] ?? [] as $candidate) {
                if ($candidate === $slug) {
                    continue;
                }
                $dot[$candidate] = ($dot[$candidate] ?? 0.0) + $weight * (self::$vectors[$candidate][$token] ?? 0.0);
            }
        }

        $scored = [];
        foreach ($dot as $candidate => $value) {
            $other = self::$toolsBySlug[$candidate] ?? null;
            if ($other === null || ! $other->isIndexable()) {
                continue;
            }
            $otherNorm = self::$norms[$candidate] ?? 0.0;
            if ($otherNorm <= 0.0) {
                continue;
            }
            $score = $value / ($norm * $otherNorm);
            if ($other->category === $tool->category) {
                $score *= 1.2;
            }
            $scored[] = ['tool' => $other, 'score' => $score];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] === $b['score']) {
                return strcmp($a['tool']->slug, $b['tool']->slug);
            }

            return $b['score'] <=> $a['score'];
        });

        return array_map(static fn (array $row): ToolDTO => $row['tool'], $scored);
    }

    private function boot(): void
    {
        if (self::$vectors !== null) {
            return;
        }

        $tools = $this->registry->all();
        $raw = [];
        $documentFrequency = [];

        foreach ($tools as $tool) {
            $weights = [];
            $this->addTokens($weights, $tool->slug, self::WEIGHT_SLUG);
            $this->addTokens($weights, $tool->title, self::WEIGHT_TITLE);
            $this->addTokens($weights, $tool->short, self::WEIGHT_SHORT);
            $this->addTokens($weights, $tool->description, self::WEIGHT_DESCRIPTION);
            foreach ($tool->keywords as $keyword) {
                $this->addTokens($weights, $keyword, self::WEIGHT_KEYWORDS);
            }

            $raw[$tool->slug] = $weights;
            self::$toolsBySlug[$tool->slug] = $tool;

            foreach (array_keys($weights) as $token) {
                $documentFrequency[$token] = ($documentFrequency[$token] ?? 0) + 1;
            }
        }

        $total = max(1, count($raw));

        self::$vectors = [];
        self::$norms = [];
        self::$postings = [];

        foreach ($raw as $slug => $weights) {
            $vector = [];
            $sumSquares = 0.0;
            foreach ($weights as $token => $weight) {
                $idf = log(($total + 1) / (($documentFrequency[$token] ?? 1) + 1)) + 1.0;
                $value = $weight * $idf;
                $vector[$token] = $value;
                $sumSquares += $value * $value;
                self::$postings[$token][] = $slug;
            }

            self::$vectors[$slug] = $vector;
            self::$norms[$slug] = sqrt($sumSquares);
        }
    }

    /**
     * @param  array<string, float>  $weights
     */
    private function addTokens(array &$weights, string $text, float $weight): void
    {
        preg_match_all('/[a-z0-9]+/', strtolower($text), $matches);

        foreach ($matches[0] as $token) {
            if (mb_strlen($token) < 3 || in_array($token, self::STOPWORDS, true)) {
                continue;
            }
            $weights[$token] = max($weights[$token] ?? 0.0, $weight);
        }
    }
}
