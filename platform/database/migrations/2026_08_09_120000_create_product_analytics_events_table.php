<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_analytics_events', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('event_name', 64);
            $table->json('properties');
            $table->dateTime('occurred_at');
            $table->dateTime('expires_at');

            $table->index(['workspace_id', 'event_name', 'occurred_at'], 'analytics_workspace_event_time');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_analytics_events');
    }
};
