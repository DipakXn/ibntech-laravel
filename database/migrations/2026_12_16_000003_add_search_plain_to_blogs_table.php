<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('blogs')) {
            return;
        }

        if (Schema::hasColumn('blogs', 'search_plain')) {
            return;
        }

        Schema::table('blogs', function (Blueprint $table): void {
            $table->text('search_plain')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('blogs') || ! Schema::hasColumn('blogs', 'search_plain')) {
            return;
        }

        Schema::table('blogs', function (Blueprint $table): void {
            $table->dropColumn('search_plain');
        });
    }
};