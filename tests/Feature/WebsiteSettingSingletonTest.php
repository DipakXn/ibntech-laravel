<?php

namespace Tests\Feature;

use App\Models\WebsiteSetting;
use App\Services\WebsiteSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WebsiteSettingSingletonTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_and_get_persist_a_single_row(): void
    {
        WebsiteSetting::query()->delete();

        $service = app(WebsiteSettingService::class);
        $first = $service->current();
        $second = $service->get();

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, WebsiteSetting::query()->count());
    }

    public function test_forever_cache_holds_the_singleton_id(): void
    {
        WebsiteSetting::query()->delete();

        $service = app(WebsiteSettingService::class);
        $settings = $service->get();
        $cached = Cache::get(WebsiteSettingService::CACHE_KEY);

        $this->assertInstanceOf(WebsiteSetting::class, $cached);
        $this->assertSame($settings->getKey(), $cached->getKey());
    }
}
