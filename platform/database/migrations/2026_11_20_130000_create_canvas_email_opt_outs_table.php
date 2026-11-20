<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People outside the workspace who used the unsubscribe link in a canvas email. Only a SHA-256 hash of
 * the lower-cased address is kept, which is enough to skip them before sending.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canvas_email_opt_outs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->char('email_hash', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['canvas_id', 'email_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_email_opt_outs');
    }
};
