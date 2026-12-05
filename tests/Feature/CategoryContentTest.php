<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ToolRegistryService;
use Tests\TestCase;

final class CategoryContentTest extends TestCase
{
    /**
     * @return array<string, array{intro?: list<string>, tasks?: list<array{title: string, body: string, tool?: string}>, faqs?: list<array{question: string, answer: string}>, ymyl?: string}>
     */
    private function contentMap(): array
    {
        /** @var array<string, array{intro?: list<string>, tasks?: list<array{title: string, body: string, tool?: string}>, faqs?: list<array{question: string, answer: string}>, ymyl?: string}> $map */
        $map = (array) config('category-content', []);

        return $map;
    }

    public function test_editorial_content_covers_every_category_and_nothing_else(): void
    {
        $registry = app(ToolRegistryService::class);
        $ids = array_map(static fn ($category) => $category->id, $registry->getAllCategories());

        expect(array_keys($this->contentMap()))->toBe($ids);
    }

    public function test_every_category_has_enough_unique_editorial_copy(): void
    {
        $seen = [];

        foreach ($this->contentMap() as $id => $content) {
            $intro = $content['intro'] ?? [];
            $tasks = $content['tasks'] ?? [];
            $faqs = $content['faqs'] ?? [];

            expect($intro)->toHaveCount(2)
                ->and($tasks)->toHaveCount(4)
                ->and($faqs)->toHaveCount(3);

            $words = str_word_count(implode(' ', $intro));
            foreach ($tasks as $task) {
                $words += str_word_count($task['title'].' '.$task['body']);
            }
            foreach ($faqs as $faq) {
                $words += str_word_count($faq['question'].' '.$faq['answer']);
            }

            // A hub needs enough body copy to be more than a list of links.
            expect($words)->toBeGreaterThanOrEqual(300, "Category [{$id}] has only {$words} words of editorial copy.");

            foreach ($intro as $paragraph) {
                $hash = sha1($paragraph);
                if (isset($seen[$hash])) {
                    $this->fail("Category [{$id}] repeats an intro paragraph from [{$seen[$hash]}].");
                }
                $seen[$hash] = $id;
            }
        }
    }

    public function test_category_hubs_render_their_editorial_copy(): void
    {
        foreach ($this->contentMap() as $id => $content) {
            $response = $this->get('/category/'.$id);
            $response->assertStatus(200);

            $html = (string) $response->getContent();

            expect($html)
                ->toContain('id="category-overview"')
                ->toContain('id="category-tasks"')
                ->toContain('id="category-faq"');

            foreach ($content['intro'] ?? [] as $paragraph) {
                $response->assertSee($paragraph);
            }

            foreach ($content['tasks'] ?? [] as $task) {
                $response->assertSee($task['title'])->assertSee($task['body']);
            }

            foreach ($content['faqs'] ?? [] as $faq) {
                $response->assertSee($faq['question'])->assertSee($faq['answer']);
            }
        }
    }

    public function test_every_task_card_links_to_a_tool_in_its_own_category(): void
    {
        $registry = app(ToolRegistryService::class);

        foreach ($this->contentMap() as $id => $content) {
            $response = $this->get('/category/'.$id);
            $response->assertStatus(200);

            foreach ($content['tasks'] ?? [] as $task) {
                $slug = $task['tool'] ?? null;
                expect($slug)->not->toBeNull("Category [{$id}] task [{$task['title']}] has no tool link.");

                $tool = $registry->findBySlug((string) $slug);
                expect($tool)->not->toBeNull("Category [{$id}] links to unknown tool [{$slug}].")
                    ->and($tool->category)->toBe($id, "Category [{$id}] task [{$task['title']}] links outside its hub.")
                    ->and($tool->isIndexable())->toBeTrue();

                $response->assertSee('href="'.url('/'.$tool->slug).'"', false)
                    ->assertSee('Open '.$tool->title);
            }
        }
    }

    public function test_only_finance_and_health_hubs_show_an_ymyl_notice(): void
    {
        $finance = (string) $this->get('/category/finance')->getContent();
        expect($finance)->toContain('Financial Information Notice');

        $health = (string) $this->get('/category/health')->getContent();
        expect($health)->toContain('Health &amp; Medical Information Notice');

        foreach (['text-documents', 'business', 'developer', 'converters', 'generators', 'images-design', 'pdf', 'calculators', 'seo', 'time'] as $id) {
            $html = (string) $this->get('/category/'.$id)->getContent();
            expect($html)->not->toContain('Information Notice', "Category [{$id}] must not claim a YMYL notice.");
        }
    }

    public function test_category_descriptions_fit_meta_limits_without_hardcoded_counts(): void
    {
        $registry = app(ToolRegistryService::class);

        foreach ($registry->getAllCategories() as $category) {
            $length = mb_strlen($category->description);

            expect($length)
                ->toBeGreaterThanOrEqual(110, "Category [{$category->id}] description is too short: {$length} chars.")
                ->toBeLessThanOrEqual(160, "Category [{$category->id}] description is too long: {$length} chars.");
        }
    }
}
