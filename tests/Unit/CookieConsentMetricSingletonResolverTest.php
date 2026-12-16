<?php

namespace Tests\Unit;

use App\Models\CookieConsentMetric;
use App\Support\Singleton\CookieConsentMetricSingletonResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CookieConsentMetricSingletonResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolve_sums_counters_into_the_canonical_row(): void
    {
        Schema::table('cookie_consent_metrics', function ($table): void {
            $table->dropUnique('cookie_consent_metrics_singleton_key_unique');
        });

        $canonical = CookieConsentMetric::query()->firstOrFail();

        CookieConsentMetric::query()->create([
            'singleton_key' => 'default',
            'accept_all_count' => 4,
            'reject_all_count' => 1,
            'custom_count' => 2,
            'withdrawal_count' => 3,
        ]);

        $canonical->update([
            'accept_all_count' => 1,
            'reject_all_count' => 0,
            'custom_count' => 0,
            'withdrawal_count' => 0,
        ]);

        $report = app(CookieConsentMetricSingletonResolver::class)->resolve(dryRun: false);

        $this->assertSame(2, $report['row_count']);
        $this->assertSame(1, $report['rows_deleted']);
        $this->assertSame(1, CookieConsentMetric::query()->count());

        $metric = CookieConsentMetric::query()->firstOrFail();
        $this->assertSame(5, $metric->accept_all_count);
        $this->assertSame(1, $metric->reject_all_count);
        $this->assertSame(2, $metric->custom_count);
        $this->assertSame(3, $metric->withdrawal_count);
    }
}
