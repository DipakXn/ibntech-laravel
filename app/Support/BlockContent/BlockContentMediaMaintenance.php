<?php

namespace App\Support\BlockContent;

use App\Jobs\SyncBlockContentMediaJob;
use App\Models\Concerns\SoftDeletesContent;
use App\Support\BlockContent;
use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

class BlockContentMediaMaintenance
{
    private static int $deferDepth = 0;

    /**
     * @var array<string, true>
     */
    private static array $pending = [];

    /**
     * @var array<string, true>
     */
    private static array $mediaLibraryReferenceSyncLocks = [];

    public static function resetDeferStateForTesting(): void
    {
        self::$deferDepth = 0;
        self::$pending = [];
        self::$mediaLibraryReferenceSyncLocks = [];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function defer(callable $callback): mixed
    {
        self::$deferDepth++;

        try {
            return $callback();
        } finally {
            self::$deferDepth--;

            if (self::$deferDepth === 0) {
                $this->flush();
            }
        }
    }

    public function schedule(Model $model): void
    {
        if (! $model instanceof HasMedia || ! method_exists($model, 'getMedia')) {
            return;
        }

        $key = $this->pendingKey($model);

        if ($key === null) {
            return;
        }

        if (self::$deferDepth > 0) {
            self::$pending[$key] = true;

            return;
        }

        SyncBlockContentMediaJob::dispatch($model::class, (int) $model->getKey())->afterCommit();
    }

    public function flush(): void
    {
        if (self::$pending === []) {
            return;
        }

        $keys = array_keys(self::$pending);
        self::$pending = [];

        foreach ($keys as $key) {
            $model = $this->resolvePending($key);

            if ($model instanceof Model) {
                $this->maintain($model);
            }
        }
    }

    public function maintain(Model $model): void
    {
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
    }

    private function pendingKey(Model $model): ?string
    {
        $id = $model->getKey();

        if ($id === null) {
            return null;
        }

        return $model::class.':'.$id;
    }

    private function resolvePending(string $key): ?Model
    {
        [$class, $id] = explode(':', $key, 2);

        if (! class_exists($class) || ! is_numeric($id)) {
            return null;
        }

        $query = $class::query();

        if (in_array(SoftDeletesContent::class, class_uses_recursive($class), true)
            || in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withTrashed();
        }

        $model = $query->find((int) $id);

        return $model instanceof Model ? $model : null;
    }
}
