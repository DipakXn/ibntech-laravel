<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_audit_issue_remarks', function (Blueprint $table) {
            $table->id();
            $table->string('audit_key', 128);
            $table->string('content_type', 64);
            $table->unsignedBigInteger('record_id');
            $table->string('issue_key', 64);
            $table->text('body')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['audit_key', 'issue_key']);
            $table->index(['content_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_audit_issue_remarks');
    }
};