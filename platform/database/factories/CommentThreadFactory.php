<?php

namespace Database\Factories;

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CommentThread>
 */
class CommentThreadFactory extends Factory
{
    public function definition(): array
    {
        $workspace = Workspace::factory();
        $project = Project::factory(['workspace_id' => $workspace]);

        return [
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace,
            'project_id' => $project,
            'canvas_id' => Canvas::factory([
                'workspace_id' => $workspace,
                'project_id' => $project,
            ]),
            'created_by_user_id' => User::factory(),
            'status' => CommentThread::STATUS_OPEN,
            'title' => fake()->sentence(4),
            'anchor' => [
                'schemaVersion' => 1,
                'strategy' => 'viewport_normalized',
                'normalized' => ['x' => 0.425, 'y' => 0.375],
                'viewport' => ['width' => 1440, 'height' => 900],
                'route' => ['path' => '/bridge-target', 'title' => 'Bridge Target Fixture'],
                'scroll' => ['x' => 0, 'y' => 240],
            ],
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (CommentThread $thread) {
            if (! $thread->canvas_version_id && $thread->canvas_id) {
                // Ensure canvas has a version
                $canvas = $thread->canvas;
                $version = $canvas->versions()->first();
                if ($version) {
                    $thread->canvas_version_id = $version->id;
                }
            }
        });
    }
}
