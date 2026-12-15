<?php

namespace App\Support\Media;

use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaImageMetadata
{
    public const CUSTOM_WIDTH = 'width';

    public const CUSTOM_HEIGHT = 'height';

    public const CUSTOM_IMAGE_TYPE = 'image_type';

    /**
     * Collections whose dimensions are used for Open Graph meta tags.
     *
     * @var list<string>
     */
    public const SEO_COLLECTIONS = [
        'og_image',
        'twitter_image',
        'featured_image',
        'default_og_image',
    ];

    /**
     * @return array{width?: int, height?: int, type?: string}
     */
    public function readFromMedia(Media $media): array
    {
        $width = $this->positiveInt(data_get($media->custom_properties, self::CUSTOM_WIDTH));
        $height = $this->positiveInt(data_get($media->custom_properties, self::CUSTOM_HEIGHT));
        $type = $this->nonEmptyString(data_get($media->custom_properties, self::CUSTOM_IMAGE_TYPE))
            ?? $this->nonEmptyString($media->mime_type);

        if ($width !== null && $height !== null) {
            $meta = [
                'width' => $width,
                'height' => $height,
            ];

            if ($type !== null) {
                $meta['type'] = $type;
            }

            return $meta;
        }

        return $this->readFromDisk($media);
    }

    public function syncToMedia(Media $media): bool
    {
        if (! $this->isSeoImageCollection($media->collection_name)) {
            return false;
        }

        $mime = (string) $media->mime_type;

        if ($mime === '' || ! str_starts_with($mime, 'image/')) {
            return false;
        }

        $fromDisk = $this->readFromDisk($media);

        if ($fromDisk === []) {
            return false;
        }

        $changed = false;

        foreach ([
            self::CUSTOM_WIDTH => $fromDisk['width'] ?? null,
            self::CUSTOM_HEIGHT => $fromDisk['height'] ?? null,
            self::CUSTOM_IMAGE_TYPE => $fromDisk['type'] ?? $mime,
        ] as $key => $value) {
            if ($value === null) {
                continue;
            }

            $current = data_get($media->custom_properties, $key);

            if ($current !== $value) {
                $media->setCustomProperty($key, $value);
                $changed = true;
            }
        }

        if ($changed) {
            $media->saveQuietly();
        }

        return $changed;
    }

    public function isSeoImageCollection(?string $collection): bool
    {
        return in_array($collection, self::SEO_COLLECTIONS, true);
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public function dimensionsFromAbsolutePath(string $path): ?array
    {
        $meta = $this->fileMetaFromAbsolutePath($path);

        if (! isset($meta['width'], $meta['height'])) {
            return null;
        }

        return [
            'width' => $meta['width'],
            'height' => $meta['height'],
        ];
    }

    /**
     * @return array{width?: int, height?: int, type?: string}
     */
    public function readFromDisk(Media $media, ?string $conversion = null): array
    {
        $path = $this->mediaPath($media, $conversion);

        if ($path === null) {
            Log::warning('SEO image metadata: media file missing.', [
                'media_id' => $media->getKey(),
                'collection' => $media->collection_name,
            ]);

            return [];
        }

        return $this->fileMetaFromAbsolutePath($path);
    }

    /**
     * @return array{width?: int, height?: int, type?: string}
     */
    public function fileMetaFromAbsolutePath(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $size = @getimagesize($path);

        if ($size === false) {
            Log::warning('SEO image metadata: getimagesize failed.', [
                'path' => basename($path),
            ]);

            return [];
        }

        $meta = [];

        if (! empty($size[0])) {
            $meta['width'] = (int) $size[0];
        }

        if (! empty($size[1])) {
            $meta['height'] = (int) $size[1];
        }

        if (! empty($size['mime']) && is_string($size['mime'])) {
            $meta['type'] = $size['mime'];
        }

        return $meta;
    }

    private function mediaPath(Media $media, ?string $conversion): ?string
    {
        if ($conversion && $media->hasGeneratedConversion($conversion)) {
            $conversionPath = $media->getPath($conversion);

            if (is_file($conversionPath)) {
                return $conversionPath;
            }
        }

        $path = $media->getPath();

        return is_file($path) ? $path : null;
    }

    private function nonEmptyString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private function positiveInt(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? $value : null;
    }
}