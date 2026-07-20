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
        Schema::create('canvas_versions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->integer('version_number');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            
            $table->text('source_url')->nullable();
            $table->text('normalized_url')->nullable();
            $table->string('status', 32)->default('active'); // active, review_finished
            $table->timestamp('review_finished_at')->nullable();
            
            $table->timestamps();
            
            $table->unique(['canvas_id', 'version_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('canvas_versions');
    }
};
