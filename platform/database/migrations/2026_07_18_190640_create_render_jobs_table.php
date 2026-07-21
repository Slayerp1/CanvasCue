<?php

use App\Models\RenderJob;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('render_jobs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default(RenderJob::TYPE_THUMBNAIL);
            $table->string('status')->default(RenderJob::STATUS_QUEUED);
            $table->text('target_url');
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->string('error_code')->nullable();
            $table->string('safe_message')->nullable();
            $table->boolean('retryable')->default(true);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
            $table->index(['canvas_id', 'type', 'status']);
            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('render_jobs');
    }
};
