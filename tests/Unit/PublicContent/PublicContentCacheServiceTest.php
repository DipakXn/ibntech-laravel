<?php

namespace Tests\Unit\PublicContent;

use App\Models\Blog;
use App\Models\Page;
use App\Services\PublicContent\PublicContentCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicContentCacheServiceTest extends TestCase
{
    use RefreshDatabase;

    private PublicContentCacheService $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = app(PublicContentCacheService::class);
    }

    public function test_forget_for_clears_the_slug_cache_key(): void
    {
        $page = $this->createPage('about-us');

        $key = $this->cache->keyFor(Page::class, $page->slug);
        Cache::put($key, 'stale', 600);

        $this->cache->forgetFor($page);

        $this->assertFalse(Cache::has($key));
    }

    public function test_forget_for_clears_both_slugs_when_slug_changes(): void
    {
        $page = $this->createPage('old-slug');

        $oldKey = $this->cache->keyFor(Page::class, 'old-slug');
        $newKey = $this->cache->keyFor(Page::class, 'new-slug');
        Cache::put($oldKey, 'stale-old', 600);
        Cache::put($newKey, 'stale-new', 600);

        $page->slug = 'new-slug';
        $this->cache->forgetFor($page);

        $this->assertFalse(Cache::has($oldKey));
        $this->assertFalse(Cache::has($newKey));
    }

    public function test_forget_for_clears_page_home_key_when_home_page_changes(): void
    {
        $page = $this->createPage(PublicContentCacheService::PAGE_HOME_SLUG);

        $homeKey = $this->cache->pageHomeKey();
        Cache::put($homeKey, 'stale-home', 600);

        $page->title = 'Updated home title';
        $this->cache->forgetFor($page);

        $this->assertFalse(Cache::has($homeKey));
    }

    public function test_forget_for_clears_page_home_key_when_slug_changes_away_from_home(): void
    {
        $page = $this->createPage(PublicContentCacheService::PAGE_HOME_SLUG);

        $homeKey = $this->cache->pageHomeKey();
        $oldKey = $this->cache->keyFor(Page::class, PublicContentCacheService::PAGE_HOME_SLUG);
        Cache::put($homeKey, 'stale-home', 600);
        Cache::put($oldKey, 'stale-old', 600);

        $page->slug = 'new-home';
        $this->cache->forgetFor($page);

        $this->assertFalse(Cache::has($homeKey));
        $this->assertFalse(Cache::has($oldKey));
    }

    public function test_forget_on_delete_clears_slug_and_page_home_keys(): void
    {
        $page = $this->createPage(PublicContentCacheService::PAGE_HOME_SLUG);

        $homeKey = $this->cache->pageHomeKey();
        $slugKey = $this->cache->keyFor(Page::class, PublicContentCacheService::PAGE_HOME_SLUG);
        Cache::put($homeKey, 'stale-home', 600);
        Cache::put($slugKey, 'stale-slug', 600);

        $this->cache->forgetOnDelete($page);

        $this->assertFalse(Cache::has($homeKey));
        $this->assertFalse(Cache::has($slugKey));
    }

    public function test_unmapped_model_is_a_no_op(): void
    {
        $blog = Blog::query()->create([
            'title' => 'Blog post',
            'slug' => 'blog-post',
            'template' => 'default',
            'content' => [['type' => 'paragraph', 'data' => ['content' => '<p>Hi</p>']]],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->assertNull($this->cache->keyFor(Blog::class, $blog->slug));

        Cache::put('unrelated-key', 'keep', 600);

        $this->cache->forgetFor($blog);

        $this->assertTrue(Cache::has('unrelated-key'));
    }

    private function createPage(string $slug): Page
    {
        return Page::query()->create([
            'title' => 'Page '.$slug,
            'slug' => $slug,
            'template' => 'about',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
    }
}
