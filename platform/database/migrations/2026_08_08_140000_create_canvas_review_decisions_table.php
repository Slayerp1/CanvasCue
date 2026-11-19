<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canvas_review_decisions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('guest_identity_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 32);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['canvas_id', 'created_at']);
            $table->index(['canvas_version_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_review_decisions');
    }
};
