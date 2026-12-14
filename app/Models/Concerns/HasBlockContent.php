<?php

namespace App\Models\Concerns;

use App\Casts\BlockContentCast;
use App\Support\BlockContent;
use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\HasMedia;

trait HasBlockContent
{
    /**
     * @var array<string, true>
     */
    private static array $mediaLibraryReferenceSyncLocks = [];

    protected static function bootHasBlockContent(): void
    {
        static::saved(function (Model $model): void {
            if (! $model instanceof HasMedia || ! method_exists($model, 'getMedia')) {
                return;
            }

            $lockKey = $model::class.':'.$model->getKey();

            if (isset(self::$mediaLibraryReferenceSyncLocks[$lockKey])) {
                return;
            }

            $activeBlockIds = collect(BlockContent::normalize($model->content))
                ->map(fn (array $block): ?string => data_get($block, 'data.block_id'))
                ->filter()
                ->all();

            $model->unsetRelation('media');

            $model
                ->getMedia('content_blocks')
                ->filter(fn ($media): bool => ! in_array(data_get($media, 'custom_properties.block_id'), $activeBlockIds, true))
                ->each(fn ($media) => $media->delete());

            $sync = app(MediaLibraryReferenceSync::class);
            $normalized = $sync->normalizeLibraryMediaIdsInContent($model);

            if ($normalized !== null) {
                self::$mediaLibraryReferenceSyncLocks[$lockKey] = true;
                $model->forceFill(['content' => $normalized])->saveQuietly();
                unset(self::$mediaLibraryReferenceSyncLocks[$lockKey]);
                $model->unsetRelation('media');
            }

            $sync->syncReferencedIn($model);
        });
    }

    protected function casts(): array
    {
        return [
            'content' => BlockContentCast::class,
        ];
    }

    public function plainTextContent(): string
    {
        return BlockContent::toPlainText($this->content);
    }

    public function estimatedReadTime(int $wordsPerMinute = 220): int
    {
        $wordCount = str_word_count($this->plainTextContent());

        return max(1, (int) ceil($wordCount / $wordsPerMinute));
    }

    public function contentBlockMedia(string $blockId, string $collection = 'content_blocks'): Collection
    {
        if (blank($blockId) || ! method_exists($this, 'getMedia')) {
            return collect();
        }

        return $this
            ->getMedia($collection)
            ->filter(fn ($media): bool => data_get($media, 'custom_properties.block_id') === $blockId)
            ->values();
    }
}
