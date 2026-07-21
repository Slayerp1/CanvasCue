<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    public function definition(): array
    {
        $workspace = Workspace::factory();
        $thread = CommentThread::factory(['workspace_id' => $workspace]);

        return [
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace,
            'comment_thread_id' => $thread,
            'author_user_id' => User::factory(),
            'body' => fake()->sentence(),
            'metadata' => [],
        ];
    }
}
