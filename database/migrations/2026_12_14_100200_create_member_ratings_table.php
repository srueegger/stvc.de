<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ratings of members by members (phase 2c, ruling E7: changeable). One row per rater and rated
     * member. `rater_id` is null only for legacy rows whose author has no account (name in `rater_name`).
     */
    public function up(): void
    {
        Schema::create('member_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rated_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rater_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rater_name')->nullable();
            $table->unsignedTinyInteger('score');
            $table->text('opinion');
            $table->boolean('is_legacy')->default(false);
            $table->timestamps();

            $table->unique(['rated_id', 'rater_id']);
            $table->index(['rated_id', 'updated_at']);
            $table->index('rater_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_ratings');
    }
};
