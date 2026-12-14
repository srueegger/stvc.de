<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Polls of forum threads (`thread_id` set, one per thread) and of members (community polls, Task 8).
     * A hard-deleted thread takes its poll along (it must never turn into a community poll).
     * `user_id` is null only for legacy polls whose author has no account (name in `author_name`).
     * `author_hidden` serves HasForumAuthor, like on threads and posts. Counters (`votes_count`) are
     * kept in step by CastVote under a lock on the poll row. Unique (poll_id, user_id): one vote per member.
     */
    public function up(): void
    {
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->nullable()->unique()->constrained('forum_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->boolean('author_hidden')->default(false);
            $table->string('title', 255);
            $table->boolean('voters_public')->default(false);
            $table->timestamp('closes_at')->nullable();
            $table->unsignedInteger('votes_count')->default(0);
            $table->boolean('is_legacy')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'thread_id', 'created_at']);
        });

        Schema::create('poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->string('label', 255);
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('votes_count')->default(0);
            $table->boolean('needs_majority')->default(false);

            $table->index(['poll_id', 'position']);
        });

        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('poll_options')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('voter_name')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['poll_id', 'user_id']);
            $table->index('option_id');
        });

        Schema::create('poll_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->text('body');
            $table->boolean('is_legacy')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['poll_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_comments');
        Schema::dropIfExists('poll_votes');
        Schema::dropIfExists('poll_options');
        Schema::dropIfExists('polls');
    }
};
