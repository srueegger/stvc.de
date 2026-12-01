<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('episode_viewerships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('episode_id')->constrained('episodes')->cascadeOnDelete();
            $table->string('market', 2);
            $table->date('aired_on')->nullable();
            $table->unsignedInteger('viewers')->nullable();
            $table->decimal('share', 5, 2)->nullable();
            $table->unsignedInteger('viewers_14_49')->nullable();
            $table->decimal('share_14_49', 5, 2)->nullable();
            $table->decimal('rating', 5, 2)->nullable();
            $table->decimal('rating_share', 5, 2)->nullable();
            $table->unsignedInteger('rank')->nullable();
            $table->decimal('overnight_rating', 5, 2)->nullable();
            $table->decimal('overnight_share', 5, 2)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['episode_id', 'market']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episode_viewerships');
    }
};
