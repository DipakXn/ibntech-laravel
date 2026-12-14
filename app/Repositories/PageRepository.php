<?php

namespace App\Repositories;

use App\Models\Page;
use App\Services\PublicContent\PublicContentCacheService;
use Illuminate\Support\Facades\Cache;

class PageRepository
{
    public function __construct(private readonly PublicContentCacheService $cache) {}

    public function getHomePage(): ?Page
    {
        return Cache::remember($this->cache->pageHomeKey(), now()->addMinutes(10), function () {
            return Page::query()
                ->published()
                ->with('seoMeta')
                ->where('slug', PublicContentCacheService::PAGE_HOME_SLUG)
                ->first();
        });
    }

    public function findPublishedBySlug(string $slug): ?Page
    {
        $key = $this->cache->keyFor(Page::class, $slug);

        if ($key === null) {
            return null;
        }

        return Cache::remember($key, now()->addMinutes(10), function () use ($slug) {
            return Page::query()
                ->published()
                ->with('seoMeta')
                ->where('slug', $slug)
                ->first();
        });
    }
}
