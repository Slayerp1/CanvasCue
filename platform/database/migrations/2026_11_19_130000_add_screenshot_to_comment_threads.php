<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Comment left on" screenshot captured by the renderer for each thread (private asset).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comment_threads', function (Blueprint $table): void {
            $table->foreignId('screenshot_asset_id')->nullable()->after('anchor')->constrained('assets')->nullOnDelete();
        });

        Schema::table('render_jobs', function (Blueprint $table): void {
            $table->foreignId('comment_thread_id')->nullable()->after('canvas_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('render_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('comment_thread_id');
        });

        Schema::table('comment_threads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('screenshot_asset_id');
        });
    }
};
