<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Imported categories, forums, threads and posts keep their legacy id as primary key;
     * new records start far above it.
     */
    private const AUTO_INCREMENT_START = [
        'forum_categories' => 1_000,
        'forums' => 1_000,
        'forum_threads' => 100_000,
        'forum_posts' => 1_000_000,
    ];

    public function up(): void
    {
        Schema::create('forum_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('position')->default(0);
            $table->boolean('is_legacy')->default(false);
            $table->timestamps();
        });

        Schema::create('forums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('forum_categories')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->integer('position')->default(0);
            $table->unsignedSmallInteger('points_per_post')->default(50);
            $table->boolean('polls_allowed')->default(false);
            $table->string('access', 20)->default('all');
            $table->unsignedInteger('threads_count')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            // No foreign key: posts are imported after their forums (and refer back via threads).
            $table->unsignedBigInteger('last_post_id')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->timestamps();
        });

        Schema::create('forum_moderator', function (Blueprint $table) {
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->unique(['forum_id', 'user_id']);
        });

        Schema::create('forum_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->boolean('author_hidden')->default(false);
            $table->boolean('is_closed')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->unsignedSmallInteger('points_per_post')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->unsignedBigInteger('last_post_id')->nullable();
            $table->timestamp('last_posted_at')->nullable();
            $table->unsignedBigInteger('merged_into_id')->nullable()->index();
            $table->timestamp('locally_modified_at')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->char('legacy_hash', 40)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['forum_id', 'is_pinned', 'last_posted_at']);
        });

        Schema::create('forum_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->boolean('author_hidden')->default(false);
            $table->string('subject')->nullable();
            $table->longText('body');
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('edited_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locally_modified_at')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->char('legacy_hash', 40)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['thread_id', 'created_at', 'id']);
            $table->index('author_id');
        });

        Schema::create('forum_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->boolean('notify_by_email')->default(false);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'thread_id']);
        });

        Schema::create('forum_thread_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->timestamp('last_read_at');

            $table->unique(['user_id', 'thread_id']);
        });

        Schema::create('forum_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('forum_posts')->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 500);
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('handled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'reporter_id']);
        });

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (self::AUTO_INCREMENT_START as $table => $start) {
                DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = {$start}");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_reports');
        Schema::dropIfExists('forum_thread_reads');
        Schema::dropIfExists('forum_subscriptions');
        Schema::dropIfExists('forum_posts');
        Schema::dropIfExists('forum_threads');
        Schema::dropIfExists('forum_moderator');
        Schema::dropIfExists('forums');
        Schema::dropIfExists('forum_categories');
    }
};
