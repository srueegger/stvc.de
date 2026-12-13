<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When an admin confirmed the forum moderator assignment. Assignments from the legacy
     * import stay null (pending) and grant nothing until an admin confirms them in the
     * backend; assignments made by an admin are confirmed at once.
     */
    public function up(): void
    {
        Schema::table('forum_moderator', function (Blueprint $table) {
            $table->dateTime('confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forum_moderator', function (Blueprint $table) {
            $table->dropColumn('confirmed_at');
        });
    }
};
