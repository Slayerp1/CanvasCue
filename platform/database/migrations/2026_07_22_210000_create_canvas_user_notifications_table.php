<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canvas_user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('notification_preference')->default('all'); // all, replies
            $table->timestamps();
            $table->unique(['canvas_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_user_notifications');
    }
};
