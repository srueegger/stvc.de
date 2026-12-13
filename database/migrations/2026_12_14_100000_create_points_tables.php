<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Point bookings and period statistics (phase 2c). Every movement of `users.points` is a
     * booking; `users.points` is the running sum and may go below zero (deductions have no floor).
     */
    public function up(): void
    {
        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 30);
            $table->integer('amount');
            $table->integer('base_amount');
            $table->boolean('happy_hour')->default(false);
            $table->boolean('counts_toward_limit')->default(false);
            $table->nullableMorphs('subject');
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('point_transactions')->nullOnDelete();
            $table->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('point_statistics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('week', 8)->nullable();
            $table->integer('week_points')->default(0);
            $table->char('month', 7)->nullable();
            $table->integer('month_points')->default(0);
            $table->smallInteger('year')->nullable();
            $table->integer('year_points')->default(0);
            $table->integer('prev_week_points')->default(0);
            $table->integer('prev_month_points')->default(0);
            $table->integer('prev_year_points')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->integer('points')->default(0)->change();
            $table->decimal('activity_rate', 6, 3)->default(0)->change();
            $table->integer('character_points')->default(0);
            $table->string('rank', 30)->nullable();
            $table->date('last_visit_bonus_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['character_points', 'rank', 'last_visit_bonus_on']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('points')->default(0)->change();
            $table->unsignedInteger('activity_rate')->default(0)->change();
        });

        Schema::dropIfExists('point_statistics');
        Schema::dropIfExists('point_transactions');
    }
};
