<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_sections', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('archive_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('archive_section_id')->constrained('archive_sections')->restrictOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->longText('body')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->string('status', 20)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['archive_section_id', 'slug']);
            $table->index(['status', 'published_at']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('commentable');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('legacy_nickname')->nullable();
            $table->unsignedBigInteger('legacy_user_id')->nullable();
            $table->text('body');
            $table->boolean('is_imported')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_hidden', 'is_imported']);
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 500)->unique();
            $table->string('to_url', 2048);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->unsignedInteger('hits')->default(0);
            $table->dateTime('last_hit_at')->nullable();
            $table->timestamps();
        });

        Schema::create('legacy_ids', function (Blueprint $table) {
            $table->id();
            $table->string('source', 100);
            $table->string('legacy_id', 191);
            $table->morphs('model');
            $table->timestamps();

            $table->unique(['source', 'legacy_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_ids');
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('archive_pages');
        Schema::dropIfExists('archive_sections');
    }
};
