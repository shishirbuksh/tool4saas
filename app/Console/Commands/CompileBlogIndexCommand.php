<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Pre-compiles the blog JSON into OPcache-friendly PHP arrays.
 *
 * Every tool and category page asks BlogService for a guide recommendation.
 * Reading storage/app/blog/posts.json costs ~28 ms and ~10 MB of memory per
 * request because the whole 2.4 MB document has to be decoded. The compiled
 * index keeps only the fields cross-linking needs (no article HTML), so the
 * hot path loads a ~1 MB array instead of the full document.
 */
final class CompileBlogIndexCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'blog:compile';

    /**
     * @var string
     */
    protected $description = 'Compile blog JSON into OPcache-friendly PHP arrays for fast cross-linking';

    public function handle(): int
    {
        $dir = storage_path('app/blog');
        $postsPath = $dir.'/posts.json';
        $pillarsPath = $dir.'/pillars.json';

        if (! is_file($postsPath)) {
            $this->components->error("Blog source not found: {$postsPath}");

            return self::FAILURE;
        }

        $posts = $this->decodeList($postsPath);
        $pillars = is_file($pillarsPath) ? $this->decodeList($pillarsPath) : [];
        $sourceMtime = (int) filemtime($postsPath);

        $slimPosts = array_map(static function (array $post): array {
            return [
                'pillar' => (string) ($post['pillar'] ?? ''),
                'slug' => (string) ($post['slug'] ?? ''),
                'kind' => (string) ($post['kind'] ?? 'cluster'),
                'title' => (string) ($post['title'] ?? ''),
                'description' => (string) ($post['description'] ?? ''),
                'toolSlugs' => array_values((array) ($post['toolSlugs'] ?? [])),
                'relatedSlugs' => array_values((array) ($post['relatedSlugs'] ?? [])),
                'published' => (string) ($post['published'] ?? ''),
                'updated' => (string) ($post['updated'] ?? ''),
                'readingMinutes' => (int) ($post['readingMinutes'] ?? 5),
                'isNoindex' => (bool) ($post['isNoindex'] ?? false),
            ];
        }, $posts);

        $this->writeArray($dir.'/compiled-index.php', [
            'source_mtime' => $sourceMtime,
            'posts' => $slimPosts,
            'pillars' => $pillars,
        ]);

        $this->writeArray($dir.'/compiled-posts.php', [
            'source_mtime' => $sourceMtime,
            'posts' => $posts,
        ]);

        $this->components->info(sprintf(
            'Compiled %d posts and %d pillars (index %d KB, full %d KB).',
            count($slimPosts),
            count($pillars),
            (int) round((int) filesize($dir.'/compiled-index.php') / 1024),
            (int) round((int) filesize($dir.'/compiled-posts.php') / 1024),
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function decodeList(string $path): array
    {
        $raw = json_decode((string) file_get_contents($path), true);

        if (! is_array($raw)) {
            return [];
        }

        /** @var list<array<string, mixed>> $list */
        $list = array_values(array_filter($raw, 'is_array'));

        return $list;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeArray(string $path, array $payload): void
    {
        $temporary = $path.'.tmp';
        $php = "<?php\n\ndeclare(strict_types=1);\n\nreturn ".var_export($payload, true).";\n";

        if (file_put_contents($temporary, $php) === false) {
            return;
        }

        rename($temporary, $path);
    }
}
