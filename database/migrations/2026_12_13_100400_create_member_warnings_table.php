<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warnings of members (level 1–5), issued by moderators at a post or imported from
 * stvc.users_delikte. issued_by_name keeps a legacy moderator without account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('issued_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('issued_by_name')->nullable();
            $table->foreignId('post_id')->nullable()->constrained('forum_posts')->nullOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('reason', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->index(['user_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_warnings');
    }
};
