<?php

use App\Models\Canvas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canvases', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default(Canvas::TYPE_WEBSITE);
            $table->string('title');
            $table->text('source_url');
            $table->text('normalized_url');
            $table->string('status')->default(Canvas::STATUS_DRAFT);
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('thumbnail_asset_id')->nullable();
            $table->string('guest_access_mode')->default(Canvas::GUEST_ACCESS_DISABLED);
            $table->boolean('guest_commenting_enabled')->default(false);
            $table->string('password_hash')->nullable();
            $table->timestamp('feedback_deadline_at')->nullable();
            $table->timestamp('review_finished_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['workspace_id', 'status']);
            $table->index(['project_id', 'status']);
            $table->index(['created_by_user_id', 'workspace_id']);
            $table->index(['archived_at', 'review_finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvases');
    }
};
