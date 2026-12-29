<?php

namespace App\Support\MediaLibrary;

use App\Models\MediaLibraryReference;
use App\Models\SeoMeta;
use App\Support\BlockContent;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryReferenceSync
{
    public function __construct(private MediaLibraryContentScanner $scanner) {}

    public function syncCopiedToFromMedia(Media $copy): void
    {
        $libraryMediaId = $this->libraryMediaIdFromCopy($copy);
        $referencer = $copy->model;

        if ($libraryMediaId === null || ! $referencer instanceof Model) {
            $this->removeCopiedToFromMedia($copy);

            return;
        }

        MediaLibraryReference::query()->updateOrCreate(
            [
                'media_id' => $libraryMediaId,
                'referencer_type' => $referencer::class,
                'referencer_id' => $referencer->getKey(),
                'kind' => MediaLibraryReference::KIND_COPIED_TO,
            ],
            [],
        );
    }

    public function removeCopiedToFromMedia(Media $copy): void
    {
        $libraryMediaId = $this->libraryMediaIdFromCopy($copy);
        $referencer = $copy->model;

        if ($libraryMediaId === null || ! $referencer instanceof Model) {
            return;
        }

        $stillUsed = Media::query()
            ->where('model_type', $referencer::class)
            ->where('model_id', $referencer->getKey())
            ->whereKeyNot($copy->getKey())
            ->where('custom_properties->'.MediaLibraryUsage::COPIED_FROM, $libraryMediaId)
            ->exists();

        if ($stillUsed) {
            return;
        }

        MediaLibraryReference::query()
            ->where('media_id', $libraryMediaId)
            ->where('referencer_type', $referencer::class)
            ->where('referencer_id', $referencer->getKey())
            ->where('kind', MediaLibraryReference::KIND_COPIED_TO)
            ->delete();
    }

    public function syncReferencedIn(Model $model): void
    {
        if (! $this->supportsReferencedInSync($model)) {
            return;
        }

        $desired = $this->referencedInMediaIds($model);

        $existing = MediaLibraryReference::query()
            ->where('referencer_type', $model::class)
            ->where('referencer_id', $model->getKey())
            ->where('kind', MediaLibraryReference::KIND_REFERENCED_IN)
            ->pluck('media_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach (array_diff($existing, $desired) as $mediaId) {
            MediaLibraryReference::query()
                ->where('media_id', $mediaId)
                ->where('referencer_type', $model::class)
                ->where('referencer_id', $model->getKey())
                ->where('kind', MediaLibraryReference::KIND_REFERENCED_IN)
                ->delete();
        }

        foreach (array_diff($desired, $existing) as $mediaId) {
            MediaLibraryReference::query()->create([
                'media_id' => $mediaId,
                'referencer_type' => $model::class,
                'referencer_id' => $model->getKey(),
                'kind' => MediaLibraryReference::KIND_REFERENCED_IN,
            ]);
        }
    }

    public function purgeReferencer(Model $model): void
    {
        MediaLibraryReference::query()
            ->where('referencer_type', $model::class)
            ->where('referencer_id', $model->getKey())
            ->delete();
    }

    /**
     * @return array<int, array<string, mixed>>|null null when unchanged
     */
    public function normalizeLibraryMediaIdsInContent(Model&HasMedia $model): ?array
    {
        $blocks = BlockContent::normalize($model->getAttribute('content'));
        $changed = false;

        $mediaByBlockId = $model
            ->getMedia('content_blocks')
            ->keyBy(fn (Media $media): string => (string) data_get($media, 'custom_properties.block_id'));

        foreach ($blocks as $index => $block) {
            $type = $block['type'] ?? null;

            if (! in_array($type, ['image', 'gallery'], true)) {
                continue;
            }

            $blockId = (string) data_get($block, 'data.block_id', '');
            $copy = $mediaByBlockId->get($blockId);

            if (! $copy instanceof Media) {
                continue;
            }

            $libraryMediaId = $copy->getCustomProperty(MediaLibraryUsage::COPIED_FROM);

            if (! is_numeric($libraryMediaId)) {
                continue;
            }

            $data = is_array($block['data'] ?? null) ? $block['data'] : [];

            if ((int) ($data[MediaLibraryUsage::LIBRARY_MEDIA_ID] ?? 0) === (int) $libraryMediaId) {
                continue;
            }

            $data[MediaLibraryUsage::LIBRARY_MEDIA_ID] = (int) $libraryMediaId;
            $blocks[$index]['data'] = $data;
            $changed = true;
        }

        return $changed ? $blocks : null;
    }

    /**
     * @return list<int>
     */
    private function referencedInMediaIds(Model $model): array
    {
        if (in_array($model::class, MediaLibraryUsage::contentModels(), true)) {
            return $this->scanner->libraryMediaIdsFor($model);
        }

        if ($model instanceof SeoMeta) {
            $text = implode("\n", array_filter([
                $model->getAttribute('og_image'),
                $model->getAttribute('twitter_image'),
            ], fn ($value): bool => is_string($value) && trim($value) !== ''));

            return app(MediaLibraryPathIndex::class)->libraryMediaIdsInText($text);
        }

        return [];
    }

    private function supportsReferencedInSync(Model $model): bool
    {
        return in_array($model::class, MediaLibraryUsage::contentModels(), true)
            || $model instanceof SeoMeta;
    }

    private function libraryMediaIdFromCopy(Media $copy): ?int
    {
        $id = $copy->getCustomProperty(MediaLibraryUsage::COPIED_FROM);

        if (! is_numeric($id) || (int) $id <= 0) {
            return null;
        }

        $exists = Media::query()
            ->whereKey((int) $id)
            ->exists();

        return $exists ? (int) $id : null;
    }

    public function syncAllCopiedToFromExistingMedia(): int
    {
        $count = 0;

        Media::query()
            ->whereNotNull('custom_properties')
            ->orderBy('id')
            ->each(function (Media $copy) use (&$count): void {
                if ($this->libraryMediaIdFromCopy($copy) === null) {
                    return;
                }

                $this->syncCopiedToFromMedia($copy);
                $count++;
            });

        return $count;
    }
}