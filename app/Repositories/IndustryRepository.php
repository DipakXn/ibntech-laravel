<?php

namespace App\Repositories;

use App\Models\Industry;
use App\Services\PublicContent\PublicContentCacheService;
use Illuminate\Support\Facades\Cache;

class IndustryRepository
{
    public function __construct(private readonly PublicContentCacheService $cache) {}

    public function findPublishedBySlug(string $slug): ?Industry
    {
        $key = $this->cache->keyFor(Industry::class, $slug);

        if ($key === null) {
            return null;
        }

        return Cache::remember($key, now()->addMinutes(10), function () use ($slug) {
            return Industry::query()
                ->published()
                ->with('seoMeta')
                ->where('slug', $slug)
                ->first();
        });
    }
}
