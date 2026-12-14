<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_library_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->morphs('referencer');
            $table->string('kind', 32);
            $table->timestamps();

            $table->unique(
                ['media_id', 'referencer_type', 'referencer_id', 'kind'],
                'media_library_references_unique',
            );
            $table->index('media_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_library_references');
    }
};