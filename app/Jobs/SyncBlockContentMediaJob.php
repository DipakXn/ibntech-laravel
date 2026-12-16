<?php

namespace App\Jobs;

use App\Models\Concerns\SoftDeletesContent;
use App\Support\BlockContent\BlockContentMediaMaintenance;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\MediaLibrary\HasMedia;

class SyncBlockContentMediaJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 60;

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function __construct(
        public string $modelClass,
        public int $modelId,
    ) {
        $this->onQueue((string) config('cms.block_content_media_queue', 'media'));
    }

    public function uniqueId(): string
    {
        return $this->modelClass.':'.$this->modelId;
    }

    public function handle(BlockContentMediaMaintenance $maintenance): void
    {
        $model = $this->resolveModel();

        if (! $model instanceof HasMedia || ! method_exists($model, 'getMedia')) {
            return;
        }

        $maintenance->maintain($model);
    }

    private function resolveModel(): ?Model
    {
        if (! class_exists($this->modelClass)) {
            return null;
        }

        $query = $this->modelClass::query();

        if (in_array(SoftDeletesContent::class, class_uses_recursive($this->modelClass), true)
            || in_array(SoftDeletes::class, class_uses_recursive($this->modelClass), true)) {
            $query->withTrashed();
        }

        $model = $query->find($this->modelId);

        return $model instanceof Model ? $model : null;
    }
}
