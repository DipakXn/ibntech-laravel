<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'blogs',
        'articles',
        'case_studies',
        'ebooks',
        'press_releases',
        'white_papers',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)
                || ! Schema::hasColumn($tableName, 'status')
                || ! Schema::hasColumn($tableName, 'published_at')) {
                continue;
            }

            $compositeIndex = "{$tableName}_status_published_at_index";
            $publishedAtIndex = "{$tableName}_published_at_index";

            Schema::table($tableName, function (Blueprint $table) use ($compositeIndex, $publishedAtIndex, $tableName): void {
                if (! Schema::hasIndex($tableName, $compositeIndex)) {
                    $table->index(['status', 'published_at'], $compositeIndex);
                }

                if (Schema::hasIndex($tableName, $publishedAtIndex)) {
                    $table->dropIndex($publishedAtIndex);
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)
                || ! Schema::hasColumn($tableName, 'status')
                || ! Schema::hasColumn($tableName, 'published_at')) {
                continue;
            }

            $compositeIndex = "{$tableName}_status_published_at_index";
            $publishedAtIndex = "{$tableName}_published_at_index";

            Schema::table($tableName, function (Blueprint $table) use ($compositeIndex, $publishedAtIndex, $tableName): void {
                if (Schema::hasIndex($tableName, $compositeIndex)) {
                    $table->dropIndex($compositeIndex);
                }

                if (! Schema::hasIndex($tableName, $publishedAtIndex)) {
                    $table->index('published_at', $publishedAtIndex);
                }
            });
        }
    }
};