<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('forum_notifications')->default(true);
            $table->dateTime('forum_marked_read_at')->nullable();
            $table->dateTime('forum_legacy_subscriptions_imported_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['forum_notifications', 'forum_marked_read_at', 'forum_legacy_subscriptions_imported_at']);
        });
    }
};
