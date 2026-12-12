<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Der Nickname ist `name`; die Kollation (utf8mb4_unicode_ci) macht ihn case-insensitiv eindeutig.
            $table->unique('name');
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();

            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('legacy_registered_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->json('pending_roles')->nullable();
            $table->dateTime('anonymized_at')->nullable();

            // Altwerte, die 2c in die neue Punkte- und Rangberechnung uebernimmt.
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('bonus_points')->default(0);
            $table->unsignedInteger('family_points')->default(0);
            $table->unsignedInteger('activity_rate')->default(0);
            $table->unsignedInteger('legacy_character_points')->default(0);
            $table->string('legacy_rank')->nullable();
        });

        $this->verifyTeamAccounts();
    }

    /** MustVerifyEmail: bestehende Team-Konten gelten als verifiziert. */
    public function verifyTeamAccounts(): void
    {
        $teamUserIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->whereIn('roles.name', ['admin', 'chefredaktion', 'redakteur'])
            ->pluck('model_has_roles.model_id');

        DB::table('users')
            ->whereIn('id', $teamUserIds)
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'claimed_at', 'legacy_registered_at', 'last_login_at', 'last_seen_at',
                'pending_roles', 'anonymized_at', 'points', 'bonus_points',
                'family_points', 'activity_rate', 'legacy_character_points', 'legacy_rank',
            ]);
            $table->dropUnique(['name']);
        });

        // email/password bleiben nullable: ein Zurueck auf NOT NULL scheitert an importierten Altkonten.
    }
};
