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
}
