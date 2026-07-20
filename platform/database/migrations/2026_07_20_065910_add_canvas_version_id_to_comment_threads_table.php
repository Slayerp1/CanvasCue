<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('comment_threads', function (Blueprint $table) {
            $table->foreignId('canvas_version_id')->nullable()->after('canvas_id')->constrained('canvas_versions')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comment_threads', function (Blueprint $table) {
            $table->dropForeign(['canvas_version_id']);
            $table->dropColumn('canvas_version_id');
        });
    }
};
