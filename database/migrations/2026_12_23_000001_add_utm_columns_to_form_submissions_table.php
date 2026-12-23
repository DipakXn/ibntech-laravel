<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_submissions') || Schema::hasColumn('form_submissions', 'utm_source')) {
            return;
        }

        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->string('utm_source', 255)->nullable()->after('page_url');
            $table->string('utm_medium', 255)->nullable()->after('utm_source');
            $table->string('utm_campaign', 255)->nullable()->after('utm_medium');
            $table->string('utm_term', 255)->nullable()->after('utm_campaign');
            $table->string('utm_content', 255)->nullable()->after('utm_term');
            $table->index('utm_source');
            $table->index('utm_campaign');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('form_submissions') || ! Schema::hasColumn('form_submissions', 'utm_source')) {
            return;
        }

        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->dropIndex(['utm_source']);
            $table->dropIndex(['utm_campaign']);
            $table->dropColumn([
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'utm_term',
                'utm_content',
            ]);
        });
    }
};
