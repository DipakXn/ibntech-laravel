<?php

namespace Tests\Unit;

use App\Models\Blog;
use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\Page;
use App\Models\SeoAuditRecord;
use App\Models\SeoMeta;
use App\Models\WebsiteSetting;
use App\Support\EditorialPublication;
use App\Support\Seo\SeoAuditCatalog;
use App\Support\Seo\SeoAuditQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoAuditQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SeoAuditQuery::clearCachedSummary();
    }

    public function test_published_records_are_flagged_without_length_or_duplicate_title_checks(): void
    {
        $longTitle = str_repeat('A', 80);

        $blank = Blog::factory()->published()->create(['title' => 'Blank SEO']);
        $blank->seoMeta()->create([
            'meta_title' => '   ',
            'meta_description' => '   ',
            'og_image' => '   ',
            'robots_index' => 'index',
        ]);
        $blank->forceFill(['featured_image' => 'https://example.com/featured.jpg'])->saveQuietly();
        $this->insertMedia((new Blog)->getMorphClass(), $blank->id, 'featured_image');
        $this->insertMedia((new WebsiteSetting)->getMorphClass(), 1, 'default_og_image');

        $clean = Blog::factory()->published()->create(['title' => 'Clean SEO']);
        $clean->seoMeta()->create($this->completeSeo([
            'meta_title' => $longTitle,
        ]));

        $duplicate = Blog::factory()->published()->create(['title' => 'Duplicate SEO']);
        $duplicate->seoMeta()->create($this->completeSeo([
            'meta_title' => $longTitle,
        ]));

        $missingRow = Page::factory()->published()->create([
            'title' => 'No SEO row',
            'published_at' => now()->addYear(),
        ]);

        $nullTitle = Page::factory()->published()->create(['title' => 'Null title']);
        $nullTitle->seoMeta()->create($this->completeSeo([
            'meta_title' => null,
        ]));

        $externalOg = Blog::factory()->published()->create(['title' => 'External OG']);
        $externalOg->seoMeta()->create($this->completeSeo([
            'og_image' => 'https://example.com/broken-og.jpg',
        ]));

        $assignedMedia = Blog::factory()->published()->create(['title' => 'Assigned OG']);
        $assignedSeo = $assignedMedia->seoMeta()->create($this->completeSeo([
            'og_image' => null,
        ]));
        $this->insertMedia((new SeoMeta)->getMorphClass(), $assignedSeo->id, 'og_image', 'seo/og-images/missing.webp');
        $this->insertMedia((new SeoMeta)->getMorphClass(), $assignedSeo->id, 'twitter_image', 'seo/twitter/missing.webp');

        $blankRow = $this->record('blog', $blank->id);
        $this->assertSame('blog:'.$blank->id, $blankRow->audit_key);
        $this->assertTrue($blankRow->missing_meta_description);
        $this->assertFalse($blankRow->missing_og_image);
        $this->assertTrue($blankRow->invalid_seo_title);
        $this->assertFalse($blankRow->missing_seo_title);
        $this->assertFalse($blankRow->unexpected_noindex);
        $this->assertSame((new Blog)->getMorphClass(), $blank->seoMeta->metable_type);

        $pageRow = $this->record('page', $missingRow->id);
        $this->assertSame('page:'.$missingRow->id, $pageRow->audit_key);
        $this->assertNotSame($blankRow->audit_key, $pageRow->audit_key);
        $this->assertTrue($pageRow->missing_meta_description);
        $this->assertTrue($pageRow->missing_og_image);
        $this->assertTrue($pageRow->missing_seo_title);
        $this->assertFalse($pageRow->invalid_seo_title);
        $this->assertFalse($pageRow->unexpected_noindex);

        $nullTitleRow = $this->record('page', $nullTitle->id);
        $this->assertTrue($nullTitleRow->missing_seo_title);
        $this->assertFalse($nullTitleRow->invalid_seo_title);

        $this->assertNull(SeoAuditRecord::audited()->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$clean->id)->where(SeoAuditRecord::qualifiedColumn('has_issue'), 1)->first());
        $this->assertNull(SeoAuditRecord::audited()->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$duplicate->id)->where(SeoAuditRecord::qualifiedColumn('has_issue'), 1)->first());
        $this->assertNull(SeoAuditRecord::audited()->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$externalOg->id)->where(SeoAuditRecord::qualifiedColumn('has_issue'), 1)->first());
        $this->assertNull(SeoAuditRecord::audited()->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$assignedMedia->id)->where(SeoAuditRecord::qualifiedColumn('has_issue'), 1)->first());

        $summary = SeoAuditQuery::summary();
        $this->assertSame(7, $summary['published']);
        $this->assertSame(3, $summary['with_issues']);
        $this->assertSame(2, $summary['missing_meta_description']);
        $this->assertSame(1, $summary['missing_og_image']);
        $this->assertSame(0, $summary['unexpected_noindex']);
        $this->assertSame(3, $summary['seo_title']);
        $this->assertSame(2, $summary['missing_seo_title']);
        $this->assertSame(1, $summary['invalid_seo_title']);
        $this->assertSame(1, $summary['no_seo_meta']);
    }

    public function test_featured_image_clears_missing_open_graph_without_custom_seo_assignment(): void
    {
        $mediaOnly = Blog::factory()->published()->create(['title' => 'Featured media only']);
        $mediaOnly->seoMeta()->create($this->completeSeo([
            'og_image' => null,
        ]));
        $this->insertMedia((new Blog)->getMorphClass(), $mediaOnly->id, 'featured_image', 'blogs/featured/example.webp');

        $columnOnly = Blog::factory()->published()->create([
            'title' => 'Featured column only',
            'featured_image' => 'blogs/featured/column-only.webp',
        ]);
        $columnOnly->seoMeta()->create($this->completeSeo([
            'og_image' => null,
        ]));

        $this->assertFalse($this->record('blog', $mediaOnly->id)->missing_og_image);
        $this->assertFalse($this->record('blog', $columnOnly->id)->missing_og_image);
    }

    public function test_unpublished_records_are_excluded_and_noindex_follows_the_rendered_directive(): void
    {
        Blog::factory()->create(['status' => EditorialPublication::DRAFT]);
        Blog::factory()->create([
            'status' => EditorialPublication::SCHEDULED,
            'published_at' => now()->addDay(),
        ]);
        Blog::factory()->create([
            'status' => EditorialPublication::PUBLISHED,
            'published_at' => now()->addDay(),
        ]);
        $trashed = Blog::factory()->published()->create();
        $trashed->delete();

        $robotsNoindex = Blog::factory()->published()->create(['title' => 'Robots noindex']);
        $robotsNoindex->seoMeta()->create($this->completeSeo([
            'robots_index' => 'noindex',
            'custom_meta_robots' => null,
        ]));

        $customNoindex = Blog::factory()->published()->create(['title' => 'Custom noindex']);
        $customNoindex->seoMeta()->create($this->completeSeo([
            'robots_index' => 'index',
            'custom_meta_robots' => 'nofollow, noindex, nosnippet',
        ]));

        $customOverride = Blog::factory()->published()->create(['title' => 'Custom index override']);
        $customOverride->seoMeta()->create($this->completeSeo([
            'robots_index' => 'noindex',
            'custom_meta_robots' => 'index, follow',
        ]));

        $this->assertTrue($this->record('blog', $robotsNoindex->id)->unexpected_noindex);
        $this->assertTrue($this->record('blog', $customNoindex->id)->unexpected_noindex);
        $this->assertFalse($this->record('blog', $customOverride->id)->unexpected_noindex);
        $this->assertSame(3, SeoAuditQuery::summary()['published']);
        $this->assertSame(2, SeoAuditQuery::summary()['unexpected_noindex']);
    }

    public function test_noindex_exemptions_apply_only_to_known_thank_you_records(): void
    {
        $landing = LandingPage::query()->create([
            'title' => 'Campaign thank you',
            'slug' => 'campaign-thank-you',
            'template' => 'default',
            'status' => 'published',
        ]);
        $landing->seoMeta()->create($this->completeSeo([
            'meta_description' => null,
            'robots_index' => 'noindex',
        ]));

        $knownPage = Page::factory()->published()->create([
            'title' => 'Known thank you',
            'slug' => 'thank-you-download',
        ]);
        $knownPage->seoMeta()->create($this->completeSeo([
            'robots_index' => 'noindex',
            'custom_meta_robots' => 'noindex, nofollow',
        ]));

        $unknownPage = Page::factory()->published()->create([
            'title' => 'Unknown thank you',
            'slug' => 'thank-you-not-listed',
        ]);
        $unknownPage->seoMeta()->create($this->completeSeo([
            'robots_index' => 'noindex',
        ]));

        $blog = Blog::factory()->published()->create([
            'title' => 'Thank you blog',
            'slug' => 'thank-you',
        ]);
        $blog->seoMeta()->create($this->completeSeo([
            'robots_index' => 'noindex',
        ]));

        $industry = Industry::query()->create([
            'title' => 'Thank you industry',
            'slug' => 'thank-you',
            'template' => 'thank-you',
            'status' => 'published',
        ]);
        $industry->seoMeta()->create($this->completeSeo([
            'robots_index' => 'noindex',
        ]));

        $landingRow = $this->record('landing-page', $landing->id);
        $this->assertFalse($landingRow->unexpected_noindex);
        $this->assertTrue($landingRow->missing_meta_description);

        $this->assertFalse($this->record('page', $knownPage->id)->unexpected_noindex);
        $this->assertTrue($this->record('page', $unknownPage->id)->unexpected_noindex);
        $this->assertTrue($this->record('blog', $blog->id)->unexpected_noindex);
        $this->assertTrue($this->record('industry', $industry->id)->unexpected_noindex);
        $this->assertSame(3, SeoAuditQuery::summary()['unexpected_noindex']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function completeSeo(array $overrides = []): array
    {
        return array_merge([
            'meta_title' => 'A real SEO title',
            'meta_description' => 'A real meta description.',
            'og_image' => 'https://example.com/og.jpg',
            'robots_index' => 'index',
            'custom_meta_robots' => null,
        ], $overrides);
    }

    private function record(string $type, int $id): SeoAuditRecord
    {
        $record = SeoAuditRecord::audited()->where(SeoAuditRecord::qualifiedColumn('audit_key'), $type.':'.$id)->first();

        $this->assertInstanceOf(SeoAuditRecord::class, $record);
        $this->assertContains($record->content_type, array_keys(SeoAuditCatalog::typeOptions()));

        return $record;
    }

    private function insertMedia(string $modelType, int $modelId, string $collection, string $path = 'content/missing.webp'): void
    {
        $columns = array_flip(Schema::getColumnListing('media'));
        $now = now();
        $row = [
            'model_type' => $modelType,
            'model_id' => $modelId,
            'collection_name' => $collection,
            'uuid' => (string) Str::uuid(),
            'name' => 'missing',
            'file_name' => 'missing.webp',
            'path' => $path,
            'disk' => 'media',
            'mediable_type' => $modelType,
            'mediable_id' => $modelId,
            'mime_type' => 'image/webp',
            'size' => 0,
            'manipulations' => '{}',
            'custom_properties' => '{}',
            'generated_conversions' => '{}',
            'responsive_images' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ];

        DB::table('media')->insert(array_intersect_key($row, $columns));
    }
}
