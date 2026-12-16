<?php

use App\Services\WebsiteSettingService;
use App\Support\Singleton\CookieConsentMetricSingletonResolver;
use App\Support\Singleton\MediaLibrarySingletonResolver;
use App\Support\Singleton\WebsiteSettingSingletonResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'media_libraries' => MediaLibrarySingletonResolver::class,
        'cookie_consent_metrics' => CookieConsentMetricSingletonResolver::class,
        'website_settings' => WebsiteSettingSingletonResolver::class,
    ];

    public function up(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            if (! Schema::hasColumn($table, 'singleton_key')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->string('singleton_key', 32)->default('default');
                });
            }
        }

        foreach (self::TABLES as $table => $resolverClass) {
            /** @var MediaLibrarySingletonResolver|CookieConsentMetricSingletonResolver|WebsiteSettingSingletonResolver $resolver */
            $resolver = app($resolverClass);

            if ($resolver->audit()['has_duplicates']) {
                $resolver->resolve(dryRun: false);
            }

            if ($resolver->audit()['has_duplicates']) {
                throw new RuntimeException(
                    "{$table} still has duplicate singleton rows after automatic resolution. "
                    ."Run php artisan singleton:audit-rows {$table} --fix before migrating.",
                );
            }
        }

        foreach (array_keys(self::TABLES) as $table) {
            $index = "{$table}_singleton_key_unique";

            Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                $blueprint->unique('singleton_key', $index);
            });
        }

        app(WebsiteSettingService::class)->forget();
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $index = "{$table}_singleton_key_unique";

            Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                $blueprint->dropUnique($index);
            });

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('singleton_key');
            });
        }
    }
};
