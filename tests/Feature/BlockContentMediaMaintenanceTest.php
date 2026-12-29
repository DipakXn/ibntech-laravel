<?php

namespace Tests\Feature;

use App\Jobs\SyncBlockContentMediaJob;
use App\Models\Blog;
use App\Models\MediaLibrary;
use App\Support\BlockContent\BlockContentMediaMaintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlockContentMediaMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        BlockContentMediaMaintenance::resetDeferStateForTesting();
    }

    public function test_editorial_save_dispatches_block_content_media_job(): void
    {
        Queue::fake();

        $blog = Blog::factory()->create([
            'content' => [
                ['type' => 'paragraph', 'data' => ['content' => '<p>Hello</p>']],
            ],
        ]);

        $blog->update([
            'content' => [
                ['type' => 'paragraph', 'data' => ['content' => '<p>Updated</p>']],
            ],
        ]);

        Queue::assertPushed(SyncBlockContentMediaJob::class, function (SyncBlockContentMediaJob $job) use ($blog): bool {
            return $job->modelClass === Blog::class && $job->modelId === $blog->getKey();
        });
    }

    public function test_defer_skips_maintenance_until_flush_after_media_ready(): void
    {
        $blog = Blog::factory()->create([
            'content' => [
                ['type' => 'image', 'data' => ['block_id' => 'block-active', 'alt' => 'Active']],
            ],
        ]);

        $active = $blog
            ->addMedia(UploadedFile::fake()->image('active.jpg'))
            ->withCustomProperties(['block_id' => 'block-active'])
            ->toMediaCollection('content_blocks');

        $orphan = $blog
            ->addMedia(UploadedFile::fake()->image('orphan.jpg'))
            ->withCustomProperties(['block_id' => 'block-removed'])
            ->toMediaCollection('content_blocks');

        $maintenance = app(BlockContentMediaMaintenance::class);

        $maintenance->defer(function () use ($blog, $orphan): void {
            $blog->update([
                'content' => [
                    ['type' => 'image', 'data' => ['block_id' => 'block-active', 'alt' => 'Active']],
                ],
            ]);

            $stale = $orphan->fresh();

            $this->assertNotNull($stale);
            $this->assertSame(Blog::class, $stale->model_type);
        });

        $this->assertNotNull($active->fresh());
        $this->assertSame(1, $blog->fresh()->getMedia('content_blocks')->count());

        $retained = $orphan->fresh();

        $this->assertNotNull($retained);
        $this->assertSame(MediaLibrary::class, $retained->model_type);
    }
}
