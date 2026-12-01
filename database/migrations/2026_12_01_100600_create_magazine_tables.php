<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('bio')->nullable();
            $table->boolean('is_public_profile')->default(false);
            $table->boolean('is_anonymized')->default(false);
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('article_series', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('kicker')->nullable();
            $table->string('title');
            $table->string('slug');
            $table->unsignedSmallInteger('slug_year');
            $table->text('lead')->nullable();
            $table->longText('body')->nullable();
            $table->string('source_name')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->foreignId('article_series_id')->nullable()->constrained('article_series')->nullOnDelete();
            $table->unsignedSmallInteger('part_number')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->string('status', 20)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['type', 'slug_year', 'slug']);
            $table->index(['status', 'published_at']);
        });

        Schema::create('article_author', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('authors')->cascadeOnDelete();

            $table->unique(['article_id', 'author_id']);
        });

        Schema::create('article_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();

            $table->unique(['article_id', 'tag_id']);
        });

        Schema::create('article_series_link', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('series_id')->constrained('series')->cascadeOnDelete();

            $table->unique(['article_id', 'series_id']);
        });

        Schema::create('review_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->unique()->constrained('articles')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('title');
            $table->json('details')->nullable();
            $table->json('scores')->nullable();
            $table->decimal('overall_score', 3, 1)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_subjects');
        Schema::dropIfExists('article_series_link');
        Schema::dropIfExists('article_tag');
        Schema::dropIfExists('article_author');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('article_series');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('authors');
    }
};
