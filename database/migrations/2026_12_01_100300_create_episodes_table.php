<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('episodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('series_id')->constrained('series')->restrictOnDelete();
            $table->foreignId('season_id')->nullable()->constrained('seasons')->nullOnDelete();
            $table->unsignedSmallInteger('number_in_season')->nullable();
            $table->unsignedSmallInteger('number_overall');
            $table->string('title');
            $table->string('original_title')->nullable();
            $table->string('slug');
            $table->longText('synopsis')->nullable();
            $table->longText('content')->nullable();
            $table->longText('critique')->nullable();
            $table->longText('verdict')->nullable();
            $table->decimal('rating', 3, 1)->nullable();
            $table->string('director')->nullable();
            $table->string('story_by')->nullable();
            $table->string('written_by')->nullable();
            $table->text('guest_stars')->nullable();
            $table->date('aired_de')->nullable();
            $table->date('aired_us')->nullable();
            $table->timestamps();

            $table->unique(['series_id', 'slug']);
            $table->index(['series_id', 'number_overall']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episodes');
    }
};
