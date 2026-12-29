<?php

namespace Tests\Unit;

use App\Models\Blog;
use App\Models\MediaLibrary;
use App\Support\MediaLibrary\MediaLibraryContentScanner;
use App\Support\MediaLibrary\MediaLibraryPathIndex;
use App\Support\MediaLibrary\MediaLibraryUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaLibraryContentScannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    public function test_it_collects_library_media_id_from_block_json(): void
    {
        $library = MediaLibrary::singleton();
        $media = $library
            ->addMedia(UploadedFile::fake()->image('scan.jpg'))
            ->toMediaCollection('library');

        $blog = Blog::query()->create([
            'title' => 'Scan post',
            'slug' => 'scan-post',
            'template' => 'default',
            'content' => [
                [
                    'type' => 'image',
                    'data' => [
                        'block_id' => 'block-1',
                        MediaLibraryUsage::LIBRARY_MEDIA_ID => $media->getKey(),
                    ],
                ],
            ],
            'status' => 'draft',
        ]);

        $scanner = new MediaLibraryContentScanner(new MediaLibraryPathIndex);
        $ids = $scanner->libraryMediaIdsFor($blog);

        $this->assertSame([(int) $media->getKey()], $ids);
    }

    public function test_it_finds_embedded_library_paths_like_legacy_like(): void
    {
        $library = MediaLibrary::singleton();
        $media = $library
            ->addMedia(UploadedFile::fake()->image('legacy.jpg'))
            ->toMediaCollection('library');
        $relative = $media->getPathRelativeToRoot();

        $blog = Blog::query()->create([
            'title' => 'Legacy path',
            'slug' => 'legacy-path',
            'template' => 'default',
            'content' => [
                ['type' => 'image', 'data' => ['url' => '/uploads/'.$relative, 'alt' => 'Legacy']],
            ],
            'status' => 'draft',
        ]);

        $scanner = new MediaLibraryContentScanner(new MediaLibraryPathIndex);
        $ids = $scanner->libraryMediaIdsFor($blog);

        $this->assertContains((int) $media->getKey(), $ids);
    }
}