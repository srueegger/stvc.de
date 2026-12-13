<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Set when the backend saves a category; the import then keeps its name, description and
 * position (ForumStructureImporter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_categories', function (Blueprint $table) {
            $table->timestamp('locally_modified_at')->nullable()->after('position');
        });
    }

    public function down(): void
    {
        Schema::table('forum_categories', function (Blueprint $table) {
            $table->dropColumn('locally_modified_at');
        });
    }
};
