<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('birthday')->nullable();
            $table->string('birthday_visibility', 20)->default('private');
            $table->string('birthday_display', 20)->default('age');
            $table->string('location')->nullable();
            $table->string('location_visibility', 20)->default('private');
            $table->text('hobbies')->nullable();
            $table->string('favorite_series')->nullable();
            $table->string('favorite_film')->nullable();
            $table->string('favorite_character')->nullable();
            $table->string('favorite_music')->nullable();
            $table->string('homepage_url', 2048)->nullable();
            $table->string('homepage_name')->nullable();
            $table->text('motto')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
