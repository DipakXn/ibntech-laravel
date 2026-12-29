<?php

namespace Tests\Unit;

use App\Models\Page;
use App\Models\SeoMeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoMetableComputedMetadataObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_page_backfills_missing_seo_reading_time(): void
    {
        $page = Page::query()->create([
            'title' => 'Observer Page',
            'slug' => 'observer-page-'.uniqid('', true),
            'template' => 'vapt-services',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $seoMeta = $page->seoMeta()->create([
            'meta_title' => 'Observer Page',
            'reading_time' => null,
        ]);

        $page->touch();

        $seoMeta->refresh();

        $this->assertNotNull($seoMeta->reading_time);
        $this->assertGreaterThanOrEqual(1, (int) $seoMeta->reading_time);
    }

    public function test_manual_reading_time_is_preserved_when_body_fields_are_unchanged(): void
    {
        $page = Page::query()->create([
            'title' => 'Manual RT',
            'slug' => 'manual-rt-'.uniqid('', true),
            'template' => 'about',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $seoMeta = $page->seoMeta()->create([
            'meta_title' => 'Manual RT',
            'reading_time' => 99,
        ]);

        $page->update(['title' => 'Manual RT Updated']);

        $seoMeta->refresh();

        $this->assertSame(99, (int) $seoMeta->reading_time);
    }
}