<?php

namespace Database\Factories;

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Canvas>
 */
class CanvasFactory extends Factory
{
    public function definition(): array
    {
        $workspace = Workspace::factory();

        return [
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace,
            'project_id' => Project::factory(['workspace_id' => $workspace]),
            'type' => Canvas::TYPE_WEBSITE,
            'title' => fake()->sentence(3),
            'source_url' => 'https://example.com/',
            'normalized_url' => 'https://example.com/',
            'status' => Canvas::STATUS_DRAFT,
            'created_by_user_id' => User::factory(),
            'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED,
            'guest_commenting_enabled' => false,
            'settings' => [],
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Canvas $canvas) {
            if ($canvas->versions()->count() === 0) {
                $canvas->versions()->create([
                    'workspace_id' => $canvas->workspace_id,
                    'project_id' => $canvas->project_id,
                    'version_number' => 1,
                    'status' => 'active',
                    'created_by_user_id' => $canvas->created_by_user_id,
                ]);
            }
        });
    }
}
