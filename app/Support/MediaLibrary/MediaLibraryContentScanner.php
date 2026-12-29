<?php

namespace App\Support\MediaLibrary;

use App\Models\MediaLibrary;
use App\Support\BlockContent;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryContentScanner
{
    public function __construct(private MediaLibraryPathIndex $pathIndex) {}

    /**
     * @return list<int>
     */
    public function libraryMediaIdsFor(Model $model): array
    {
        $ids = $this->libraryMediaIdsFromBlocks(BlockContent::normalize($model->getAttribute('content')));

        foreach ($this->legacyUrlAttributeNames($model) as $attribute) {
            $value = $model->getAttribute($attribute);

            if (is_string($value) && trim($value) !== '') {
                $ids = array_merge($ids, $this->pathIndex->libraryMediaIdsInText($value));
            }
        }

        $encoded = BlockContent::encode($model->getAttribute('content'));

        if (is_string($encoded) && $encoded !== '') {
            $ids = array_merge($ids, $this->pathIndex->libraryMediaIdsInText($encoded));
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @return list<int>
     */
    public function libraryMediaIdsFromBlocks(array $blocks): array
    {
        $ids = [];

        foreach ($blocks as $block) {
            $type = $block['type'] ?? null;
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];

            if (! in_array($type, ['image', 'gallery'], true)) {
                continue;
            }

            $libraryMediaId = $data[MediaLibraryUsage::LIBRARY_MEDIA_ID] ?? null;

            if ($this->isValidLibraryMediaId($libraryMediaId)) {
                $ids[] = (int) $libraryMediaId;
            }

            $url = $data['url'] ?? null;

            if (is_string($url) && trim($url) !== '') {
                $ids = array_merge($ids, $this->pathIndex->libraryMediaIdsInText($url));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<string>
     */
    private function legacyUrlAttributeNames(Model $model): array
    {
        $attributes = [];

        if ($model->isFillable('featured_image') || array_key_exists('featured_image', $model->getAttributes())) {
            $attributes[] = 'featured_image';
        }

        return $attributes;
    }

    private function isValidLibraryMediaId(mixed $id): bool
    {
        if (! is_numeric($id) || (int) $id <= 0) {
            return false;
        }

        return Media::query()
            ->whereKey((int) $id)
            ->where('model_type', MediaLibrary::class)
            ->exists();
    }
}