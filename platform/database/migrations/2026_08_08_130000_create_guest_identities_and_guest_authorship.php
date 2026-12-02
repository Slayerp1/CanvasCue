<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_identities', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('canvas_id')->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('email')->nullable();
            $table->string('browser_token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['canvas_id', 'last_seen_at']);
        });

        Schema::table('comment_threads', function (Blueprint $table): void {
            $table->foreignId('created_by_user_id')->nullable()->change();
            $table->foreignId('guest_identity_id')->nullable()->after('created_by_user_id')->constrained()->nullOnDelete();
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->foreignId('author_user_id')->nullable()->change();
            $table->foreignId('guest_identity_id')->nullable()->after('author_user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('comment_threads')->whereNull('created_by_user_id')->exists()
            || DB::table('comments')->whereNull('author_user_id')->exists()) {
            throw new RuntimeException('Guest-authored feedback must be retained or reassigned before rolling back this migration.');
        }

        Schema::table('comments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('guest_identity_id');
            $table->foreignId('author_user_id')->nullable(false)->change();
        });

        Schema::table('comment_threads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('guest_identity_id');
            $table->foreignId('created_by_user_id')->nullable(false)->change();
        });

        Schema::dropIfExists('guest_identities');
    }
};
