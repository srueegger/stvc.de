<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Friendships (phase 2c, ruling E10): one row per pair with user_id < friend_id. `level` 0 is an open
     * first request, 1 to 5 a confirmed friendship; `pending_by_id` names who asked (first request or
     * deepening), the other side is the one who answers.
     */
    public function up(): void
    {
        Schema::create('friendships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('friend_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('level')->default(0);
            $table->foreignId('pending_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('requested_at')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'friend_id']);
            $table->index('friend_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('friendships');
    }
};
