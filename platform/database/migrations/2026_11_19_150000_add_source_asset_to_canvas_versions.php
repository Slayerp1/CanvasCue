<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each version of an image/PDF canvas reviews its own uploaded file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canvas_versions', function (Blueprint $table): void {
            $table->foreignId('source_asset_id')->nullable()->after('normalized_url')->constrained('assets')->nullOnDelete();
        });

        // Existing versions of image/PDF canvases keep reviewing the canvas's current file.
        DB::table('canvases')->whereNotNull('source_asset_id')->orderBy('id')->each(function (object $canvas): void {
            DB::table('canvas_versions')->where('canvas_id', $canvas->id)->whereNull('source_asset_id')
                ->update(['source_asset_id' => $canvas->source_asset_id]);
        });
    }

    public function down(): void
    {
        Schema::table('canvas_versions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_asset_id');
        });
    }
};
