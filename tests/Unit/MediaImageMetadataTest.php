<?php

namespace Tests\Unit;

use App\Services\SeoService;
use App\Support\Media\MediaImageMetadata;
use ReflectionMethod;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class MediaImageMetadataTest extends TestCase
{
    public function test_it_reads_dimensions_from_custom_properties_without_disk_access(): void
    {
        $media = new class extends Media
        {
            public function getPath(string $conversionName = ''): string
            {
                return '/nonexistent/seo-fixture.jpg';
            }
        };
        $media->mime_type = 'image/jpeg';
        $media->custom_properties = [
            MediaImageMetadata::CUSTOM_WIDTH => 1200,
            MediaImageMetadata::CUSTOM_HEIGHT => 630,
            MediaImageMetadata::CUSTOM_IMAGE_TYPE => 'image/jpeg',
        ];

        $meta = app(MediaImageMetadata::class)->readFromMedia($media);

        $this->assertSame(1200, $meta['width']);
        $this->assertSame(630, $meta['height']);
        $this->assertSame('image/jpeg', $meta['type']);
    }

    public function test_seo_service_image_meta_uses_stored_media_properties(): void
    {
        $media = new class extends Media
        {
            public function getPath(string $conversionName = ''): string
            {
                return '/nonexistent/seo-fixture.jpg';
            }
        };
        $media->mime_type = 'image/jpeg';
        $media->custom_properties = [
            MediaImageMetadata::CUSTOM_WIDTH => 800,
            MediaImageMetadata::CUSTOM_HEIGHT => 418,
        ];

        $service = new SeoService;
        $method = new ReflectionMethod(SeoService::class, 'imageMeta');
        $result = $method->invoke($service, 'https://cdn.example.com/og.jpg', $media);

        $this->assertSame(800, $result['og_image_width']);
        $this->assertSame(418, $result['og_image_height']);
        $this->assertSame('image/jpeg', $result['og_image_type']);
    }
}