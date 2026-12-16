<?php

namespace Tests\Unit;

use App\Models\MediaLibrary;
use App\Support\Singleton\MediaLibrarySingletonResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class MediaLibrarySingletonResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_reports_no_duplicates_when_only_one_row(): void
    {
        $audit = app(MediaLibrarySingletonResolver::class)->audit();

        $this->assertFalse($audit['has_duplicates']);
        $this->assertSame(1, $audit['row_count']);
    }

    public function test_resolve_merges_libraries_and_reassigns_media(): void
    {
        Schema::table('media_libraries', function ($table): void {
            $table->dropUnique('media_libraries_singleton_key_unique');
        });

        $first = MediaLibrary::query()->firstOrFail();
        $second = MediaLibrary::query()->create(['singleton_key' => 'default']);

        $firstMedia = $first
            ->addMedia(UploadedFile::fake()->image('one.jpg'))
            ->toMediaCollection('library');

        $secondMedia = $second
            ->addMedia(UploadedFile::fake()->image('two.jpg'))
            ->toMediaCollection('library');

        $report = app(MediaLibrarySingletonResolver::class)->resolve(dryRun: false);

        $this->assertSame(2, $report['row_count']);
        $this->assertSame(1, $report['rows_deleted']);
        $this->assertSame(1, $report['media_reassigned']);
        $this->assertSame(1, MediaLibrary::query()->count());

        $keeperId = MediaLibrary::query()->value('id');

        $this->assertSame($keeperId, (int) $firstMedia->fresh()->model_id);
        $this->assertSame($keeperId, (int) $secondMedia->fresh()->model_id);
        $this->assertSame(2, Media::query()->where('model_type', MediaLibrary::class)->count());
    }
}
