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
        $canvases = \App\Models\Canvas::all();

        foreach ($canvases as $canvas) {
            $version = \App\Models\CanvasVersion::create([
                'workspace_id' => $canvas->workspace_id,
                'project_id' => $canvas->project_id,
                'canvas_id' => $canvas->id,
                'version_number' => 1,
                'created_by_user_id' => $canvas->created_by_user_id,
                'source_url' => $canvas->source_url,
                'normalized_url' => $canvas->normalized_url,
                'status' => $canvas->status,
                'review_finished_at' => $canvas->review_finished_at,
            ]);

            \App\Models\CommentThread::where('canvas_id', $canvas->id)
                ->update(['canvas_version_id' => $version->id]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No down migration needed as dropping the table removes the data
    }
};
