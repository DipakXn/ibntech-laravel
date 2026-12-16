<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Lead;
use App\Models\Page;
use App\Models\SeoMeta;
use App\Repositories\BlogRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_factories_create_valid_editorial_records(): void
    {
        $page = Page::factory()->published()->create();
        $category = Category::factory()->create();
        $blog = Blog::factory()->published()->withCategory($category)->create();
        $lead = Lead::factory()->create();
        $seo = SeoMeta::factory()->for($blog, 'metable')->create();

        $this->assertModelExists($page);
        $this->assertModelExists($category);
        $this->assertModelExists($blog);
        $this->assertModelExists($lead);
        $this->assertModelExists($seo);
        $this->assertSame($blog->id, $seo->metable_id);
    }

    public function test_paginate_published_search_matches_plain_text_from_blocks(): void
    {
        $needle = 'unique-alpha-marker-'.uniqid();

        Blog::factory()->published()->create([
            'title' => 'Unrelated title',
            'content' => [
                [
                    'type' => 'paragraph',
                    'data' => ['content' => '<p>Body mentions '.$needle.' here.</p>'],
                ],
            ],
        ]);

        Blog::factory()->published()->create([
            'title' => 'Another post',
            'content' => [
                [
                    'type' => 'paragraph',
                    'data' => ['content' => '<p>No match in this article.</p>'],
                ],
            ],
        ]);

        $results = app(BlogRepository::class)->paginatePublished(search: $needle);

        $this->assertSame(1, $results->total());
        $this->assertStringContainsString($needle, (string) $results->first()->search_plain);
    }
}