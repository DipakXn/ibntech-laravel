<?php

namespace Tests\Feature;

use App\Filament\Actions\MoveToTrashAction;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Support\ContentTemplateDeleteCopy;
use App\Models\Ebook;
use App\Models\Page;
use App\Models\User;
use App\Services\ListingHubSeoBackfillService;
use App\Support\ListingHubs\ListingHub;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

class ListingHubSeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_listing_pages_keep_todays_seo_when_hub_pages_are_missing_or_draft(): void
    {
        Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);

        $this->get('/ebook/')
            ->assertOk()
            ->assertSee('<title>eBooks | '.config('app.name').'</title>', false)
            ->assertSee('Explore free finance and accounting eBooks from IBN Tech', false)
            ->assertSee('property="og:title" content="eBooks"', false)
            ->assertSee('property="og:type" content="website"', false);

        $this->get('/blog/')
            ->assertOk()
            ->assertSee('<title>Blog | '.config('app.name').'</title>', false)
            ->assertSee('Explore expert insights, tips, and updates on accounting, finance, automation, and outsourcing from IBN Tech Blog.', false)
            ->assertSee('name="twitter:description" content="Explore expert insights, tips, and updates on accounting, finance, automation, and outsourcing from IBN Tech Blog."', false)
            ->assertSee('name="twitter:title" content="Blog"', false);
    }

    public function test_published_hub_seo_overrides_filled_fields_and_keeps_empty_fields(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $page->seoMeta()->create([
            'meta_title' => 'Custom eBook Library | '.config('app.name'),
            'twitter_title' => 'Ebooks',
            'og_type' => 'article',
            'robots_index' => 'index',
            'robots_follow' => 'follow',
        ]);

        $this->get('/ebook/')
            ->assertOk()
            ->assertSee('<title>Custom eBook Library | '.config('app.name').'</title>', false)
            ->assertSee('Explore free finance and accounting eBooks from IBN Tech', false)
            ->assertSee('property="og:title" content="Custom eBook Library | '.config('app.name').'"', false)
            ->assertSee('property="og:type" content="website"', false)
            ->assertDontSee('property="og:type" content="article"', false)
            ->assertDontSee('name="twitter:title" content="Ebooks"', false);

        $fallbackRobots = $this->robotsContent($this->get('/blog/')->assertOk()->getContent());
        $publishedRobots = $this->robotsContent($this->get('/ebook/')->assertOk()->getContent());

        $this->assertNotNull($fallbackRobots);
        $this->assertSame($fallbackRobots, $publishedRobots);
    }

    public function test_published_hub_outputs_article_metadata_and_social_image_dimensions(): void
    {
        $page = Page::query()->create([
            'title' => 'White Papers',
            'slug' => 'whitepapers',
            'template' => 'whitepapers',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $page->seoMeta()->create([
            'meta_title' => 'White Papers | '.config('app.name'),
            'article_author' => 'IBN Technologies',
            'article_section' => 'Resources',
            'article_tags' => ['White Papers', 'Finance'],
            'og_image_alt' => 'White Papers',
        ]);

        $response = $this->get('/whitepapers/')->assertOk();

        $response
            ->assertSee('property="article:author" content="IBN Technologies"', false)
            ->assertSee('property="article:section" content="Resources"', false)
            ->assertSee('property="article:tag" content="White Papers"', false)
            ->assertSee('property="article:tag" content="Finance"', false)
            ->assertSee('name="twitter:description" content="Read articles on Assistance to CFO', false);

        $html = $response->getContent();

        if (str_contains($html, 'property="og:image"')) {
            $this->assertStringContainsString('property="og:image:width"', $html);
            $this->assertStringContainsString('name="twitter:image:alt"', $html);
        }
    }

    public function test_published_hub_outputs_article_published_and_modified_times(): void
    {
        $pagePublishedAt = Carbon::parse('2024-06-10 09:00:00', 'UTC');
        $pageUpdatedAt = Carbon::parse('2025-01-20 11:00:00', 'UTC');
        $seoModifiedAt = Carbon::parse('2025-03-15 14:30:00', 'UTC');

        $page = Page::query()->create([
            'title' => 'Articles',
            'slug' => 'article',
            'template' => 'article',
            'status' => 'published',
            'published_at' => $pagePublishedAt,
            'updated_at' => $pageUpdatedAt,
        ]);
        $page->seoMeta()->create([
            'meta_title' => 'Articles | '.config('app.name'),
            'modified_at' => $seoModifiedAt,
        ]);

        $this->get('/article/')
            ->assertOk()
            ->assertSee('property="article:published_time" content="'.$pagePublishedAt->toIso8601String().'"', false)
            ->assertSee('property="article:modified_time" content="'.$seoModifiedAt->toIso8601String().'"', false)
            ->assertSee('property="og:updated_time" content="'.$seoModifiedAt->toIso8601String().'"', false);
    }

    public function test_draft_or_missing_hub_does_not_output_article_timing_meta(): void
    {
        Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
            'published_at' => now(),
        ]);

        $html = $this->get('/ebook/')->assertOk()->getContent();

        $this->assertStringNotContainsString('property="article:published_time"', $html);
        $this->assertStringNotContainsString('property="article:modified_time"', $html);
    }

    public function test_published_hub_pagination_keeps_page_suffix_and_canonical(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $page->seoMeta()->create(ListingHub::currentSeo('ebook'));

        for ($i = 1; $i <= 10; $i++) {
            Ebook::query()->create([
                'title' => "Published ebook {$i}",
                'slug' => "published-ebook-{$i}",
                'template' => 'default',
                'content' => [],
                'status' => 'published',
            ]);
        }

        $this->get('/ebook/page/2/')
            ->assertOk()
            ->assertSee('eBooks - Page 2 | '.config('app.name'), false)
            ->assertSee('rel="canonical"', false)
            ->assertSee('http://localhost/ebook/page/2/', false);
    }

    public function test_existing_listing_hub_page_can_be_saved_and_new_reserved_slug_is_rejected(): void
    {
        $this->actingAs($this->administrator());
        Filament::setCurrentPanel('admin');

        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);
        $page->seoMeta()->create([]);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertSee('Draft listing SEO')
            ->assertSee('still uses the built-in SEO')
            ->fillForm([
                'title' => 'Ebooks listing SEO',
                'status' => 'published',
                'seoMeta' => [
                    'meta_title' => 'Saved eBook SEO | '.config('app.name'),
                    'meta_description' => 'Saved listing description.',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('published', $page->refresh()->status);
        $this->assertSame('Saved eBook SEO | '.config('app.name'), $page->seoMeta()->first()?->meta_title);

        Livewire::test(CreatePage::class)
            ->fillForm([
                'title' => 'Should fail',
                'slug' => 'ebook',
                'status' => 'draft',
            ])
            ->call('create')
            ->assertHasFormErrors(['slug']);
    }

    public function test_listing_hub_delete_and_restore_copy_warns_about_listing_seo(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->assertStringContainsString('stores SEO for', ContentTemplateDeleteCopy::trashDescription($page));
        $this->assertStringContainsString('/ebook/', ContentTemplateDeleteCopy::trashDescription($page));
        $this->assertStringContainsString('will use its SEO', ContentTemplateDeleteCopy::restoreDescription($page));

        $normal = Page::query()->create([
            'title' => 'About',
            'slug' => 'about-ibn-hub-test',
            'template' => 'about-ibn-hub-test',
            'status' => 'draft',
        ]);

        $this->assertStringNotContainsString('stores SEO for', ContentTemplateDeleteCopy::trashDescription($normal));
    }

    public function test_saving_hub_seo_clears_page_cache_and_updates_the_listing(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $page->seoMeta()->create([
            'meta_title' => 'First eBook SEO | '.config('app.name'),
            'meta_description' => ListingHub::currentSeo('ebook')['meta_description'],
            'og_title' => 'eBooks',
            'og_description' => ListingHub::currentSeo('ebook')['og_description'],
        ]);

        $this->get('/ebook/')
            ->assertSee('<title>First eBook SEO | '.config('app.name').'</title>', false);

        $page->seoMeta()->first()?->update([
            'meta_title' => 'Second eBook SEO | '.config('app.name'),
        ]);

        $this->get('/ebook/')
            ->assertSee('<title>Second eBook SEO | '.config('app.name').'</title>', false);
    }

    public function test_draft_hub_does_not_remove_the_listing_from_the_sitemap(): void
    {
        Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);

        $this->get('/page-sitemap.xml')
            ->assertOk()
            ->assertSee('/ebook/', false);
    }

    public function test_published_hub_noindex_removes_the_listing_from_the_sitemap(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $page->seoMeta()->create([
            'robots_index' => 'noindex',
        ]);

        $this->get('/page-sitemap.xml')
            ->assertOk()
            ->assertDontSee(url('/ebook/'), false);
    }

    public function test_backfill_command_is_dry_run_by_default_and_does_not_overwrite_filled_seo(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);
        $page->seoMeta()->create([
            'meta_title' => 'Keep this title',
        ]);

        Artisan::call('pages:backfill-listing-hub-seo');

        $this->assertSame('Keep this title', $page->seoMeta()->first()?->meta_title);
        $this->assertNull(Page::query()->where('slug', 'blog')->first());

        Artisan::call('pages:backfill-listing-hub-seo', ['--apply' => true]);

        $page->refresh();
        $this->assertSame('Keep this title', $page->seoMeta()->first()?->meta_title);
        $this->assertSame(
            ListingHub::currentSeo('ebook')['meta_description'],
            $page->seoMeta()->first()?->meta_description
        );
        $this->assertNotNull(Page::query()->where('slug', 'blog')->first());
        $this->assertSame('draft', $page->status);
    }

    public function test_ebook_detail_seo_is_unchanged_by_listing_hub_seo(): void
    {
        $hub = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $hub->seoMeta()->create([
            'meta_title' => 'Listing only title',
        ]);

        $ebook = Ebook::query()->create([
            'title' => 'Cash Flow Guide',
            'slug' => 'cash-flow-guide',
            'template' => 'default',
            'content' => [],
            'status' => 'published',
            'published_at' => now(),
        ]);
        $ebook->seoMeta()->create([
            'meta_title' => 'Cash Flow Guide SEO',
            'meta_description' => 'Detail description.',
        ]);

        $this->get('/ebook/cash-flow-guide/')
            ->assertOk()
            ->assertSee('Cash Flow Guide SEO', false)
            ->assertDontSee('Listing only title', false);
    }

    public function test_administrator_listing_toolbar_includes_edit_listing_seo(): void
    {
        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);

        $this->actingAs($this->administrator())
            ->get('/ebook/')
            ->assertOk()
            ->assertSee('Manage eBooks', false)
            ->assertSee('Edit listing SEO', false)
            ->assertSee(PageResource::getUrl('edit', ['record' => $page]), false);
    }

    public function test_preview_for_a_listing_hub_opens_the_live_listing(): void
    {
        $this->actingAs($this->administrator());
        Filament::setCurrentPanel('admin');

        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertActionHasUrl('preview', ListingHub::publicUrl('ebook'));
    }

    public function test_trash_action_is_available_on_a_listing_hub(): void
    {
        $this->actingAs($this->administrator());
        Filament::setCurrentPanel('admin');

        $page = Page::query()->create([
            'title' => 'Ebooks',
            'slug' => 'ebook',
            'template' => 'ebook',
            'status' => 'draft',
        ]);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertActionExists(MoveToTrashAction::class);
    }

    public function test_backfill_service_audit_reports_missing_hubs(): void
    {
        $report = app(ListingHubSeoBackfillService::class)->audit();

        $this->assertSame(6, $report['created_pages']);
        $this->assertGreaterThan(0, $report['filled_fields']);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);
    }

    private function robotsContent(string $html): ?string
    {
        if (preg_match('/<meta name="robots" content="([^"]*)"/', $html, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
