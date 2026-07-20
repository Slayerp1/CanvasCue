<?php

namespace Database\Factories;

use App\Models\CanvasVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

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
            'public_id' => (string) \Illuminate\Support\Str::ulid(),
            'workspace_id' => \App\Models\Workspace::factory(),
            'project_id' => \App\Models\Project::factory(),
            'canvas_id' => \App\Models\Canvas::factory(),
            'version_number' => 1,
            'created_by_user_id' => \App\Models\User::factory(),
            'source_url' => 'https://example.com',
            'normalized_url' => 'https://example.com',
            'status' => \App\Models\Canvas::STATUS_ACTIVE,
        ];
    }
}
