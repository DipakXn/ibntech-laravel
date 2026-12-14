<?php

namespace App\Observers;

use App\Services\PublicContent\PublicContentCacheService;
use Illuminate\Database\Eloquent\Model;

class PublicContentCacheObserver
{
    public function __construct(private readonly PublicContentCacheService $cache) {}

    public function saved(Model $model): void
    {
        $this->cache->forgetFor($model);
    }

    public function deleted(Model $model): void
    {
        $this->cache->forgetOnDelete($model);
    }

    public function restored(Model $model): void
    {
        $this->cache->forgetFor($model);
    }

    public function forceDeleted(Model $model): void
    {
        $this->cache->forgetOnDelete($model);
    }
}
