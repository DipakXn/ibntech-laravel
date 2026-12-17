<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Industry;
use App\Models\Page;
use App\Models\WhitePaper;
use App\Support\EditorialPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_search_returns_json_for_published_content_and_skips_hidden_records(): void
    {
        $blog = Blog::factory()->published()->create([
            'title' => 'Visible managed SOC blog',
            'slug' => 'visible-managed-soc-blog',
        ]);
        Blog::factory()->create([
            'title' => 'Draft managed SOC blog',
            'slug' => 'draft-managed-soc-blog',
        ]);
        Blog::factory()->create([
            'title' => 'Future managed SOC blog',
            'slug' => 'future-managed-soc-blog',
            'status' => EditorialPublication::PUBLISHED,
            'published_at' => now()->addDay(),
        ]);
        $hidden = Blog::factory()->published()->create([
            'title' => 'Hidden managed SOC blog',
            'slug' => 'hidden-managed-soc-blog',
        ]);
        $hidden->seoMeta()->create([
            'robots_index' => 'noindex',
        ]);

        $article = Article::query()->create([
            'title' => 'Ledger operations note',
            'slug' => 'ledger-operations-note',
            'excerpt' => 'Cloud ledger controls for finance teams',
            'content' => [],
            'status' => EditorialPublication::PUBLISHED,
            'published_at' => now()->subHour(),
        ]);
        $caseStudy = CaseStudy::query()->create([
            'title' => 'Healthcare response case',
            'slug' => 'healthcare-response-case',
            'excerpt' => 'A published healthcare case study',
            'content' => [],
            'status' => EditorialPublication::PUBLISHED,
            'published_at' => now()->subHours(2),
        ]);
        $whitePaper = WhitePaper::query()->create([
            'title' => 'Ransomware resilience paper',
            'slug' => 'ransomware-resilience-paper',
            'excerpt' => 'A published white paper',
            'content' => [],
            'status' => EditorialPublication::PUBLISHED,
            'published_at' => now()->subHours(3),
        ]);
        $industry = Industry::query()->create([
            'title' => 'Banking industry solutions',
            'slug' => 'banking-industry-solutions',
            'template' => 'bfsi',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
        $page = Page::factory()->published()->create([
            'title' => 'Company overview page',
            'slug' => 'company-overview-page',
        ]);
        $page->seoMeta()->create([
            'meta_description' => 'Overview of the company page',
            'focus_keyword' => 'company overview',
        ]);

        $this->get('/search/')
            ->assertOk()
            ->assertHeader('content-type', 'application/json');

        $empty = $this->getJson('/search/')->assertOk()->json('results');
        $emptyTitles = collect($empty)->pluck('title');

        $this->assertTrue($emptyTitles->contains($blog->title));
        $this->assertFalse($emptyTitles->contains('Draft managed SOC blog'));
        $this->assertFalse($emptyTitles->contains('Future managed SOC blog'));
        $this->assertFalse($emptyTitles->contains('Hidden managed SOC blog'));

        $blogUrl = route('blog.show', ['slug' => $blog->slug]);
        $blogHit = $this->getJson('/search/?q=Visible%20managed%20SOC')
            ->assertOk()
            ->assertJsonPath('results.0.category', 'Blogs')
            ->assertJsonPath('results.0.url', $blogUrl)
            ->json('results');

        $this->assertCount(1, $blogHit);
        $this->assertSame(parse_url($blogUrl, PHP_URL_PATH), $blogHit[0]['path']);

        $this->getJson('/search/?q=cloud%20ledger')
            ->assertOk()
            ->assertJsonPath('results.0.category', 'Articles')
            ->assertJsonPath('results.0.url', route('articles.show', ['slug' => $article->slug]));

        $this->getJson('/search/?q=healthcare%20response')
            ->assertJsonPath('results.0.category', 'Case Studies')
            ->assertJsonPath('results.0.url', route('case-studies.show', ['slug' => $caseStudy->slug]));

        $this->getJson('/search/?q=ransomware%20resilience')
            ->assertJsonPath('results.0.category', 'White Papers')
            ->assertJsonPath('results.0.url', route('white-papers.show', ['slug' => $whitePaper->slug]));

        $this->getJson('/search/?q=banking%20industry')
            ->assertJsonPath('results.0.category', 'Industries')
            ->assertJsonPath('results.0.url', route('industries.show', ['slug' => $industry->slug]));

        $this->getJson('/search/?q=company%20overview')
            ->assertJsonPath('results.0.category', 'Pages')
            ->assertJsonPath('results.0.url', route('page.show', ['slug' => $page->slug]));

        $this->getJson('/search/?q='.str_repeat('a', 121))->assertStatus(422);
    }

    public function test_header_includes_search_without_a_results_page(): void
    {
        $html = $this->get('/whitepapers/')->assertOk()->getContent();

        $this->assertStringContainsString('data-site-search-open', $html);
        $this->assertStringContainsString('id="drawer-site-search"', $html);
        $this->assertStringContainsString('id="site-search-modal"', $html);
        $this->assertStringContainsString('data-search-url="'.route('site-search').'"', $html);
        $this->assertStringNotContainsString('action="'.route('site-search').'"', $html);
    }
}
