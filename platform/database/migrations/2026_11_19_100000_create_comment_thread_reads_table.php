<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user read state for comment threads (unread tracking / "New activity").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comment_thread_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_thread_id')->constrained()->cascadeOnDelete();
            $table->timestamp('last_read_at');
            $table->timestamps();

            $table->unique(['user_id', 'comment_thread_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_thread_reads');
    }
};
