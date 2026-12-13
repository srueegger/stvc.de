<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the member last anonymized the own forum posts (AnonymizeOwnPosts). The forum
     * importers hide the author of legacy posts and threads of such members that arrive later.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dateTime('forum_posts_anonymized_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('forum_posts_anonymized_at');
        });
    }
};
