<?php

namespace Tests\Unit;

use App\Models\Page;
use App\Models\SeoMeta;
use App\Support\Seo\SeoMetaDuplicateResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SeoMetaDuplicateResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_reports_no_duplicates_when_clean(): void
    {
        $page = $this->page();

        $page->seoMeta()->create([
            'meta_title' => 'Only one',
        ]);

        $audit = app(SeoMetaDuplicateResolver::class)->audit();

        $this->assertSame(0, $audit['duplicate_groups']);
    }

    public function test_resolve_merges_duplicates_and_keeps_highest_id(): void
    {
        Schema::table('seo_meta', function ($table): void {
            $table->dropUnique('seo_meta_metable_unique');
        });

        $page = $this->page();

        $older = $this->createSeoMetaRow($page, [
            'meta_title' => null,
            'meta_description' => 'From older row',
        ]);

        $keeper = $this->createSeoMetaRow($page, [
            'meta_title' => 'Keeper title',
            'meta_description' => null,
        ]);

        $this->assertNotSame($older->id, $keeper->id);

        $report = app(SeoMetaDuplicateResolver::class)->resolve(dryRun: false);

        $this->assertSame(1, $report['duplicate_groups']);
        $this->assertSame(1, $report['rows_deleted']);
        $this->assertGreaterThan(0, $report['rows_merged']);

        $this->assertSame(1, SeoMeta::query()->where('metable_type', Page::class)->where('metable_id', $page->id)->count());

        $keeper->refresh();
        $this->assertSame('Keeper title', $keeper->meta_title);
        $this->assertSame('From older row', $keeper->meta_description);
    }

    private function page(): Page
    {
        return Page::query()->create([
            'title' => 'SEO dedupe test page',
            'slug' => 'seo-dedupe-test-'.uniqid(),
            'template' => 'default',
            'status' => 'draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createSeoMetaRow(Page $page, array $attributes): SeoMeta
    {
        $seo = new SeoMeta($attributes);
        $seo->forceFill([
            'metable_type' => Page::class,
            'metable_id' => $page->id,
        ])->save();

        return $seo;
    }
}