<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Set when the backend saves a forum; the import then keeps its name, description,
 * access, position and moderators (ForumStructureImporter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forums', function (Blueprint $table) {
            $table->timestamp('locally_modified_at')->nullable()->after('last_post_id');
        });
    }

    public function down(): void
    {
        Schema::table('forums', function (Blueprint $table) {
            $table->dropColumn('locally_modified_at');
        });
    }
};
