<?php

use App\Models\Comment;
use App\Models\CommentThread;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comment_threads', function (Blueprint $table): void {
            $table->string('visibility')->default(CommentThread::VISIBILITY_PUBLIC)->after('assigned_to_user_id');
            $table->index(['canvas_id', 'visibility', 'status']);
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->string('visibility')->default(Comment::VISIBILITY_PUBLIC)->after('author_user_id');
            $table->index(['comment_thread_id', 'visibility', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->dropIndex(['comment_thread_id', 'visibility', 'created_at']);
            $table->dropColumn('visibility');
        });

        Schema::table('comment_threads', function (Blueprint $table): void {
            $table->dropIndex(['canvas_id', 'visibility', 'status']);
            $table->dropColumn('visibility');
        });
    }
};
