<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\RelatedToolsService;
use App\Services\ToolRegistryService;
use Tests\TestCase;

final class RelatedToolsTest extends TestCase
{
    private function service(): RelatedToolsService
    {
        return app(RelatedToolsService::class);
    }

    private function registry(): ToolRegistryService
    {
        return app(ToolRegistryService::class);
    }

    public function test_every_tool_gets_distinct_non_self_links(): void
    {
        foreach ($this->registry()->all() as $tool) {
            if (! $tool->isIndexable()) {
                continue;
            }

            $links = $this->service()->compute($tool);
            $slugs = array_merge(
                array_column($links['seeAlso'], 'slug'),
                array_column($links['relatedTools'], 'slug')
            );

            expect($links['seeAlso'])->toHaveCount(4, "{$tool->slug} should expose four See Also links.")
                ->and(count($links['relatedTools']))->toBeGreaterThanOrEqual(2, "{$tool->slug} should expose at least two related tools.")
                ->and(count($links['relatedTools']))->toBeLessThanOrEqual(6)
                ->and($slugs)->not->toContain($tool->slug)
                ->and(count($slugs))->toBe(count(array_unique($slugs)), "{$tool->slug} lists a tool twice.");
        }
    }

    public function test_see_also_stays_inside_the_category(): void
    {
        foreach ($this->registry()->getAllCategories() as $category) {
            $siblings = array_values(array_filter(
                $this->registry()->getByCategory($category->id),
                static fn ($tool) => $tool->isIndexable()
            ));

            // pdf has only four tools, so the fourth See Also slot must come
            // from a partner category.
            if (count($siblings) < 5) {
                continue;
            }

            foreach ($siblings as $tool) {
                foreach ($this->service()->compute($tool)['seeAlso'] as $link) {
                    $target = $this->registry()->findBySlug($link['slug']);
                    expect($target)->not->toBeNull()
                        ->and($target->category)->toBe(
                            $category->id,
                            "{$tool->slug} links to a cross-category See Also tool."
                        );
                }
            }
        }
    }

    public function test_similar_tools_are_ranked_first(): void
    {
        $cases = [
            'mortgage-calculator' => ['emi-calculator', 'mortgage-overpayment-calculator'],
            'bmi-calculator' => ['calorie-calculator', 'water-intake-calculator'],
            'pdf-merge' => ['image-to-pdf', 'pdf-to-jpg'],
            'word-counter' => ['text-diff'],
        ];

        foreach ($cases as $slug => $expected) {
            $tool = $this->registry()->findBySlug($slug);
            expect($tool)->not->toBeNull();

            $seeAlso = array_column($this->service()->compute($tool)['seeAlso'], 'slug');

            foreach ($expected as $neighbour) {
                expect($seeAlso)->toContain($neighbour);
            }
        }
    }

    public function test_related_mesh_only_links_to_same_or_partner_categories(): void
    {
        /** @var array<string, list<string>> $partners */
        $partners = (array) config('tool-partners', []);

        foreach ($this->registry()->all() as $tool) {
            if (! $tool->isIndexable()) {
                continue;
            }

            $allowed = array_merge([$tool->category], $partners[$tool->category] ?? []);

            foreach ($this->service()->compute($tool)['relatedTools'] as $link) {
                $target = $this->registry()->findBySlug($link['slug']);
                expect($target)->not->toBeNull()
                    ->and($target->category)->toBe(
                        $target->category,
                        "{$tool->slug} links to an unknown tool."
                    );
                expect($allowed)->toContain($target->category);
            }
        }
    }

    public function test_partner_map_only_references_real_categories(): void
    {
        $ids = array_map(
            static fn ($category): string => $category->id,
            $this->registry()->getAllCategories()
        );

        /** @var array<string, list<string>> $partners */
        $partners = (array) config('tool-partners', []);

        foreach ($partners as $from => $targets) {
            expect($ids)->toContain($from);

            foreach ($targets as $target) {
                expect($ids)->toContain($target)
                    ->and($target)->not->toBe($from);
            }
        }
    }

    public function test_selection_is_deterministic(): void
    {
        foreach (['mortgage-calculator', 'pdf-merge', 'json-formatter', 'qr-code-generator'] as $slug) {
            $tool = $this->registry()->findBySlug($slug);
            expect($tool)->not->toBeNull();

            $first = $this->service()->compute($tool);
            $second = $this->service()->compute($tool);

            expect($second)->toBe($first, "{$slug} produced a different link set on a second call.");
        }
    }

    public function test_tool_page_renders_the_chosen_links(): void
    {
        $tool = $this->registry()->findBySlug('mortgage-calculator');
        expect($tool)->not->toBeNull();

        $links = $this->service()->compute($tool);
        $response = $this->get('/mortgage-calculator');
        $response->assertStatus(200);

        foreach (array_merge($links['seeAlso'], $links['relatedTools']) as $link) {
            $response->assertSee('href="'.url('/'.$link['slug']).'"', false);
        }
    }
}
