<?php

namespace Database\Factories;

use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CanvasVersion>
 */
class CanvasVersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::ulid(),
            'workspace_id' => Workspace::factory(),
            'project_id' => Project::factory(),
            'canvas_id' => Canvas::factory(),
            'version_number' => 1,
            'created_by_user_id' => User::factory(),
            'source_url' => 'https://example.com',
            'normalized_url' => 'https://example.com',
            'status' => Canvas::STATUS_ACTIVE,
        ];
    }
}
