<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('actor_name')->nullable();
            $table->text('summary')->nullable();
            $table->longText('biography_character')->nullable();
            $table->longText('biography_actor')->nullable();
            $table->string('rank')->nullable();
            $table->string('birth_date_text')->nullable();
            $table->string('birth_place')->nullable();
            $table->date('actor_birth_date')->nullable();
            $table->string('actor_birth_place')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('character_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('characters')->cascadeOnDelete();
            $table->foreignId('series_id')->constrained('series')->cascadeOnDelete();

            $table->unique(['character_id', 'series_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_series');
        Schema::dropIfExists('characters');
    }
};
