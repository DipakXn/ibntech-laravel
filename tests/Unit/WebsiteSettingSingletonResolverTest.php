<?php

namespace Tests\Unit;

use App\Models\WebsiteSetting;
use App\Services\WebsiteSettingService;
use App\Support\Singleton\WebsiteSettingSingletonResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteSettingSingletonResolverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    public function test_resolve_keeps_newest_row_and_merges_missing_attributes(): void
    {
        Schema::table('website_settings', function ($table): void {
            $table->dropUnique('website_settings_singleton_key_unique');
        });

        $older = WebsiteSetting::query()->create(array_merge(
            app(WebsiteSettingService::class)->defaultAttributes(),
            [
                'singleton_key' => 'default',
                'site_name' => 'Older name',
                'tagline' => 'Older tagline',
            ],
        ));
        $older->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

        $newer = WebsiteSetting::query()->create(array_merge(
            app(WebsiteSettingService::class)->defaultAttributes(),
            [
                'singleton_key' => 'default',
                'site_name' => 'Current name',
                'tagline' => null,
            ],
        ));
        $newer->forceFill(['updated_at' => now()])->saveQuietly();

        $this->assertNotSame($older->id, $newer->id);

        $report = app(WebsiteSettingSingletonResolver::class)->resolve(dryRun: false);

        $this->assertSame(2, $report['row_count']);
        $this->assertSame(1, $report['rows_deleted']);
        $this->assertGreaterThan(0, $report['attributes_merged']);
        $this->assertSame(1, WebsiteSetting::query()->count());

        $keeper = WebsiteSetting::query()->firstOrFail();
        $this->assertSame($newer->id, $keeper->id);
        $this->assertSame('Current name', $keeper->site_name);
        $this->assertSame('Older tagline', $keeper->tagline);
    }

    public function test_resolve_reassigns_media_when_keeper_has_none(): void
    {
        Schema::table('website_settings', function ($table): void {
            $table->dropUnique('website_settings_singleton_key_unique');
        });

        $older = WebsiteSetting::query()->create(array_merge(
            app(WebsiteSettingService::class)->defaultAttributes(),
            [
                'singleton_key' => 'default',
            ],
        ));
        $older->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

        $newer = WebsiteSetting::query()->create(array_merge(
            app(WebsiteSettingService::class)->defaultAttributes(),
            [
                'singleton_key' => 'default',
            ],
        ));
        $newer->forceFill(['updated_at' => now()])->saveQuietly();

        $older
            ->addMedia(UploadedFile::fake()->image('og.jpg'))
            ->toMediaCollection('default_og_image');

        $report = app(WebsiteSettingSingletonResolver::class)->resolve(dryRun: false);

        $this->assertSame(1, $report['media_reassigned']);

        $newer->refresh();
        $this->assertNotNull($newer->defaultOgImageUrl());
    }
}
