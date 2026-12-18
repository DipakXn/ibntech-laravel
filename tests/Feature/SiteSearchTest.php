<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Industry;
use App\Models\Page;
use App\Models\WhitePaper;
use App\Services\SiteSearchService;
use App\Support\EditorialPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SiteSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();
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
        $this->assertStringContainsString('placeholder="Search..."', $html);
        $this->assertStringNotContainsString('Search Blogs, Articles, Case Studies, White Papers, Industries & Pages...', $html);
    }

    public function test_search_lists_the_current_popular_topics(): void
    {
        $this->getJson('/search/')
            ->assertOk()
            ->assertJsonPath('popular', [
                'VAPT',
                'SOC',
                'Cloud',
                'DevSecOps',
                'Microsoft 365',
                'AI',
                'SAP',
                'Bookkeeping',
                'CFO',
                'Payroll',
                'Tax',
                'Civil',
                'Fund',
            ])
            ->assertJsonPath('popular', SiteSearchService::POPULAR)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('has_more', false);
    }

    public function test_search_pages_past_the_first_twenty_matches(): void
    {
        foreach (range(1, 21) as $index) {
            Blog::factory()->published()->create([
                'title' => "Paginationtoken result {$index}",
                'slug' => "paginationtoken-result-{$index}",
                'published_at' => now()->subMinutes(22 - $index),
                'content' => [
                    [
                        'type' => 'paragraph',
                        'data' => ['content' => '<p>Paginationtoken body.</p>'],
                    ],
                ],
            ]);
        }

        $page1 = $this->getJson('/search/?q=Paginationtoken&page=1')
            ->assertOk()
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('total', 21)
            ->assertJsonPath('has_more', true)
            ->assertJsonCount(20, 'results')
            ->assertJsonPath('results.0.title', 'Paginationtoken result 21')
            ->assertJsonPath('results.19.title', 'Paginationtoken result 2');

        $page2 = $this->getJson('/search/?q=Paginationtoken&page=2')
            ->assertOk()
            ->assertJsonPath('page', 2)
            ->assertJsonPath('total', 21)
            ->assertJsonPath('has_more', false)
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.title', 'Paginationtoken result 1');

        $ids = collect($page1->json('results'))
            ->pluck('id')
            ->merge(collect($page2->json('results'))->pluck('id'));

        $this->assertCount(21, $ids->unique());

        $this->getJson('/search/?q=Paginationtoken&page=3')
            ->assertOk()
            ->assertJsonPath('total', 21)
            ->assertJsonPath('has_more', false)
            ->assertJsonCount(0, 'results');

        $this->getJson('/search/?page=0')->assertStatus(422);
    }

    public function test_short_tokens_match_whole_words_only(): void
    {
        $paragraph = [
            [
                'type' => 'paragraph',
                'data' => ['content' => '<p>Notes for the consulting team.</p>'],
            ],
        ];

        Blog::factory()->published()->create([
            'title' => 'AI consulting guide',
            'slug' => 'ai-consulting-guide',
            'content' => $paragraph,
        ]);
        Blog::factory()->published()->create([
            'title' => 'AI-powered security',
            'slug' => 'ai-powered-security',
            'content' => $paragraph,
        ]);
        Blog::factory()->published()->create([
            'title' => 'Email delivery notes',
            'slug' => 'email-delivery-notes',
            'content' => $paragraph,
        ]);
        Blog::factory()->published()->create([
            'title' => 'Available resources',
            'slug' => 'available-resources',
            'content' => $paragraph,
        ]);

        $titles = collect($this->getJson('/search/?q=AI')->assertOk()->json('results'))->pluck('title');

        $this->assertTrue($titles->contains('AI consulting guide'));
        $this->assertTrue($titles->contains('AI-powered security'));
        $this->assertFalse($titles->contains('Email delivery notes'));
        $this->assertFalse($titles->contains('Available resources'));
    }

    public function test_featured_publications_sort_by_newest_date_across_types(): void
    {
        Page::factory()->published()->create([
            'title' => 'FeaturedDate older page',
            'slug' => 'featureddate-older-page',
            'published_at' => now()->subDays(3),
        ]);

        Blog::factory()->published()->create([
            'title' => 'FeaturedDate newer blog',
            'slug' => 'featureddate-newer-blog',
            'published_at' => now()->subDay(),
        ]);

        $titles = collect($this->getJson('/search/')->assertOk()->json('results'))->pluck('title');

        $this->assertSame('FeaturedDate newer blog', $titles->first());
        $this->assertTrue($titles->contains('FeaturedDate older page'));
        $this->assertLessThan(
            $titles->search('FeaturedDate older page'),
            $titles->search('FeaturedDate newer blog'),
        );
    }

    public function test_search_results_rank_pages_before_blogs_for_shared_terms(): void
    {
        Blog::factory()->published()->create([
            'title' => 'OrderRanktoken services blog',
            'slug' => 'orderranktoken-services-blog',
            'published_at' => now(),
        ]);

        Page::factory()->published()->create([
            'title' => 'OrderRanktoken services page',
            'slug' => 'orderranktoken-services-page',
            'published_at' => now()->subDay(),
        ]);

        $this->getJson('/search/?q=OrderRanktoken')
            ->assertOk()
            ->assertJsonPath('results.0.category', 'Pages')
            ->assertJsonPath('results.1.category', 'Blogs');
    }
}
