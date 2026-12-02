<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Broken-link scanner: one scan per run, and the broken links it found. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_scans', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('queued'); // queued | running | done | failed
            $table->unsignedSmallInteger('pages_scanned')->default(0);
            $table->unsignedSmallInteger('links_checked')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['canvas_id', 'id']);
        });

        Schema::create('link_issues', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('link_scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->string('page_path', 2048);
            $table->text('url');
            $table->string('text', 160)->nullable();
            $table->string('selector', 1024)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('error', 160)->nullable();
            $table->foreignId('comment_thread_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('fixed_at')->nullable();
            $table->timestamps();
            $table->index(['canvas_id', 'link_scan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_issues');
        Schema::dropIfExists('link_scans');
    }
};
