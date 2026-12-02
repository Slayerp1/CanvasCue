<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ADR-009: several images per image canvas, listed per version. Every existing image canvas gets one
 * row per version (anchor path "/"), so its comments keep pointing at the same image.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canvas_images', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 200)->nullable();
            $table->foreignId('source_asset_id')->constrained('assets');
            $table->string('anchor_path', 64);
            $table->timestamps();
            $table->index(['canvas_version_id', 'position']);
            $table->unique(['canvas_version_id', 'anchor_path']);
        });

        $now = now();
        DB::table('canvas_versions')
            ->join('canvases', 'canvases.id', '=', 'canvas_versions.canvas_id')
            ->where('canvases.type', 'image')
            ->select(['canvas_versions.id as version_id', 'canvases.id as canvas_id', 'canvases.workspace_id', 'canvas_versions.source_asset_id as version_asset', 'canvases.source_asset_id as canvas_asset'])
            ->orderBy('canvas_versions.id')
            ->chunk(500, function ($versions) use ($now): void {
                $rows = [];
                foreach ($versions as $version) {
                    $assetId = $version->version_asset ?? $version->canvas_asset;
                    if ($assetId === null) {
                        continue;
                    }
                    $name = DB::table('assets')->where('id', $assetId)->value('original_name');
                    $rows[] = [
                        'public_id' => (string) Str::ulid(),
                        'workspace_id' => $version->workspace_id,
                        'canvas_id' => $version->canvas_id,
                        'canvas_version_id' => $version->version_id,
                        'position' => 0,
                        'name' => $name !== null ? Str::limit((string) $name, 200, '') : null,
                        'source_asset_id' => $assetId,
                        'anchor_path' => '/',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                if ($rows !== []) {
                    DB::table('canvas_images')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_images');
    }
};
