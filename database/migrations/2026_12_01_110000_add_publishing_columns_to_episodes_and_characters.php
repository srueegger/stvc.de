<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['episodes', 'characters'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('status', 20)->default('draft');
                $table->dateTime('published_at')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

                $table->index(['status', 'published_at']);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['status', 'published_at']);
                $table->dropConstrainedForeignId('reviewed_by');
                $table->dropConstrainedForeignId('created_by');
                $table->dropColumn(['status', 'published_at', 'submitted_at']);
            });
        }
    }
};
