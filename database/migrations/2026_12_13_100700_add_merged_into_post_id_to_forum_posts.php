<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The post a soft-deleted post was merged into (MergePosts): its permalink, also from
     * links in legacy posts, leads there instead of to a 404.
     */
    public function up(): void
    {
        Schema::table('forum_posts', function (Blueprint $table) {
            // No foreign key, like last_post_id: both rows are soft-deleted at most.
            $table->unsignedBigInteger('merged_into_post_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forum_posts', function (Blueprint $table) {
            $table->dropColumn('merged_into_post_id');
        });
    }
};
