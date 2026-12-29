<?php

namespace App\Repositories;

use App\Models\LandingPage;
use App\Services\PublicContent\PublicContentCacheService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

class LandingPageRepository
{
    public function __construct(private readonly PublicContentCacheService $cache) {}

    public function paginatePublishedCampaignPages(int $perPage = 9): LengthAwarePaginator
    {
        return LandingPage::query()
            ->published()
            ->excludingThankYouPages()
            ->with('seoMeta')
            ->latest()
            ->paginate($perPage);
    }

    public function findPublishedBySlug(string $slug): ?LandingPage
    {
        $key = $this->cache->keyFor(LandingPage::class, $slug);

        if ($key === null) {
            return null;
        }

        return Cache::remember($key, now()->addMinutes(10), function () use ($slug) {
            return LandingPage::query()
                ->published()
                ->with('seoMeta')
                ->where('slug', $slug)
                ->first();
        });
    }
}
