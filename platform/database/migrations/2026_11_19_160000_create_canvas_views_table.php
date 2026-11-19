<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who opened a canvas's review page and when ("Previously viewed" in the Share dialog).
 * One row per member or guest identity per canvas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canvas_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('guest_identity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('last_viewed_at');
            $table->unsignedInteger('view_count')->default(1);
            $table->timestamps();

            $table->unique(['canvas_id', 'user_id']);
            $table->unique(['canvas_id', 'guest_identity_id']);
            $table->index(['canvas_id', 'last_viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_views');
    }
};
