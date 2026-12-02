<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Image and PDF canvases review an uploaded file (private asset) instead of a website URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canvases', function (Blueprint $table): void {
            $table->foreignId('source_asset_id')->nullable()->after('normalized_url')->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('canvases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_asset_id');
        });
    }
};
