<?php

use App\Support\Seo\SeoMetaDuplicateResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $resolver = app(SeoMetaDuplicateResolver::class);
        $remaining = $resolver->audit()['duplicate_groups'];

        if ($remaining > 0) {
            $resolver->resolve(dryRun: false);
            $remaining = $resolver->audit()['duplicate_groups'];
        }

        if ($remaining > 0) {
            throw new RuntimeException(
                'seo_meta still has duplicate metable groups after automatic resolution. '
                .'Run php artisan seo-meta:audit-duplicates and php artisan seo-meta:audit-duplicates --fix --force before migrating.',
            );
        }

        DB::table('seo_meta')
            ->whereNotNull('article_author_id')
            ->whereNotIn('article_author_id', DB::table('users')->select('id'))
            ->update(['article_author_id' => null]);

        Schema::table('seo_meta', function (Blueprint $table) {
            $table->dropIndex(['metable_type', 'metable_id']);
            $table->unique(['metable_type', 'metable_id'], 'seo_meta_metable_unique');
        });

        Schema::table('seo_meta', function (Blueprint $table) {
            $table->foreign('article_author_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seo_meta', function (Blueprint $table) {
            $table->dropForeign(['article_author_id']);
        });

        Schema::table('seo_meta', function (Blueprint $table) {
            $table->dropUnique('seo_meta_metable_unique');
            $table->index(['metable_type', 'metable_id']);
        });
    }
};