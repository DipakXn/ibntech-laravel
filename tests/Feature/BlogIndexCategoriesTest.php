<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Services\BlogService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlogIndexCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_card_counts_include_posts_in_child_categories(): void
    {
        $this->withoutVite();

        $root = Category::query()->create([
            'name' => 'Cybersecurity',
            'slug' => 'cybersecurity',
            'module' => Category::MODULE_BLOG,
        ]);

        $child = Category::query()->create([
            'name' => 'Pen Testing',
            'slug' => 'pen-testing',
            'module' => Category::MODULE_BLOG,
            'parent_id' => $root->id,
        ]);

        $this->createPublishedBlog('Child post one', 'child-post-one', $child->id);
        $this->createPublishedBlog('Child post two', 'child-post-two', $child->id);

        $response = $this->get('/blog/');

        $response->assertOk();
        $response->assertSee('2 Blogs', false);
    }

    public function test_category_cover_uses_latest_published_post_in_subtree(): void
    {
        $this->withoutVite();

        $root = Category::query()->create([
            'name' => 'Cloud',
            'slug' => 'cloud',
            'module' => Category::MODULE_BLOG,
        ]);

        $this->createPublishedBlog('Older cloud post', 'older-cloud-post', $root->id, now()->subDays(5));
        $this->createPublishedBlog('Newest cloud headline', 'newest-cloud-headline', $root->id, now()->subDay());

        $response = $this->get('/blog/');

        $response->assertOk();
        $response->assertSee('Newest cloud headline', false);
        $response->assertSee(route('blog.show', 'newest-cloud-headline'), false);
    }

    public function test_unpublished_and_scheduled_posts_are_excluded_from_counts_and_covers(): void
    {
        $this->withoutVite();

        $root = Category::query()->create([
            'name' => 'Civil Engineering',
            'slug' => 'civil-engineering',
            'module' => Category::MODULE_BLOG,
        ]);

        $this->createPublishedBlog('Visible civil post', 'visible-civil-post', $root->id);

        Blog::query()->create([
            'title' => 'Draft civil post',
            'slug' => 'draft-civil-post',
            'template' => 'default',
            'content' => [],
            'category_id' => $root->id,
            'status' => 'draft',
        ]);

        Blog::query()->create([
            'title' => 'Future civil headline',
            'slug' => 'future-civil-headline',
            'template' => 'default',
            'content' => [],
            'category_id' => $root->id,
            'status' => 'published',
            'published_at' => now()->addWeek(),
        ]);

        $response = $this->get('/blog/');

        $response->assertOk();
        $response->assertSee('1 Blog', false);
        $response->assertSee('Visible civil post', false);
        $response->assertDontSee('Future civil headline', false);
        $response->assertDontSee('Draft civil post', false);
    }

    public function test_index_categories_are_sorted_by_index_slug_order_then_id(): void
    {
        $this->withoutVite();

        $cloud = Category::query()->create([
            'name' => 'Cloud',
            'slug' => 'cloud',
            'module' => Category::MODULE_BLOG,
        ]);
        $cyber = Category::query()->create([
            'name' => 'Cybersecurity',
            'slug' => 'cybersecurity',
            'module' => Category::MODULE_BLOG,
        ]);
        $extra = Category::query()->create([
            'name' => 'Extra Topics',
            'slug' => 'extra-topics',
            'module' => Category::MODULE_BLOG,
        ]);

        foreach ([$cloud, $cyber, $extra] as $category) {
            $this->createPublishedBlog("Post for {$category->slug}", "post-{$category->slug}", $category->id);
        }

        $response = $this->get('/blog/');

        $response->assertOk();

        $cyberPos = strpos($response->getContent(), '<h2>Cybersecurity</h2>');
        $cloudPos = strpos($response->getContent(), '<h2>Cloud</h2>');
        $extraPos = strpos($response->getContent(), '<h2>Extra Topics</h2>');

        $this->assertNotFalse($cyberPos);
        $this->assertNotFalse($cloudPos);
        $this->assertNotFalse($extraPos);
        $this->assertLessThan($cloudPos, $cyberPos);
        $this->assertLessThan($extraPos, $cloudPos);
    }

    public function test_search_still_paginates_matching_posts(): void
    {
        $this->withoutVite();

        $category = Category::query()->create([
            'name' => 'Cybersecurity',
            'slug' => 'cybersecurity',
            'module' => Category::MODULE_BLOG,
        ]);

        $this->createPublishedBlog('Unique Alpha Sentinel', 'unique-alpha-sentinel', $category->id);

        Blog::query()->create([
            'title' => 'Other topic',
            'slug' => 'other-topic',
            'template' => 'default',
            'content' => [],
            'category_id' => $category->id,
            'status' => 'draft',
        ]);

        $response = $this->get('/blog/?q=Alpha+Sentinel');

        $response->assertOk();
        $response->assertSee('Search results for', false);
        $response->assertSee('Unique Alpha Sentinel', false);
        $response->assertSee('blog-pagination', false);
        $response->assertDontSee('Other topic', false);
    }

    public function test_parent_categories_for_index_uses_batched_blog_queries(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $root = Category::query()->create([
                'name' => "Root {$i}",
                'slug' => "root-{$i}",
                'module' => Category::MODULE_BLOG,
            ]);
            $this->createPublishedBlog("Post {$i}", "post-{$i}", $root->id);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        app(BlogService::class)->parentCategoriesForIndex();

        $blogQueries = collect(DB::getQueryLog())->filter(
            fn (array $query): bool => str_contains(strtolower($query['query']), 'blogs')
        );

        $this->assertLessThanOrEqual(3, $blogQueries->count());
    }

    public function test_default_index_skips_main_listing_pagination_queries(): void
    {
        $this->withoutVite();

        $category = Category::query()->create([
            'name' => 'Cybersecurity',
            'slug' => 'cybersecurity',
            'module' => Category::MODULE_BLOG,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            $this->createPublishedBlog("Listing post {$i}", "listing-post-{$i}", $category->id, now()->subMinutes($i));
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get('/blog/');

        $response->assertOk();
        $response->assertSee('12 Blogs', false);
        $response->assertSee('Latest Blog Posts', false);

        $listingPaginationQueries = collect(DB::getQueryLog())->filter(function (array $query): bool {
            $sql = strtolower($query['query']);

            if (! str_contains($sql, 'blogs')) {
                return false;
            }

            return str_contains($sql, 'limit 9') || preg_match('/select count\(\*\) as aggregate from "blogs"/', $sql) === 1;
        });

        $this->assertCount(0, $listingPaginationQueries);
    }

    protected function createPublishedBlog(
        string $title,
        string $slug,
        int $categoryId,
        ?Carbon $publishedAt = null
    ): Blog {
        return Blog::query()->create([
            'title' => $title,
            'slug' => $slug,
            'template' => 'default',
            'content' => [],
            'category_id' => $categoryId,
            'status' => 'published',
            'published_at' => $publishedAt ?? now(),
        ]);
    }
}