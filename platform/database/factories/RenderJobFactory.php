<?php

namespace Database\Factories;

use App\Models\Canvas;
use App\Models\RenderJob;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RenderJob>
 */
class RenderJobFactory extends Factory
{
    public function definition(): array
    {
        $workspace = Workspace::factory();

        return [
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace,
            'canvas_id' => Canvas::factory(['workspace_id' => $workspace]),
            'type' => RenderJob::TYPE_THUMBNAIL,
            'status' => RenderJob::STATUS_QUEUED,
            'target_url' => 'https://example.com/',
            'payload' => [
                'viewport' => [
                    'width' => 1440,
                    'height' => 1200,
                    'device_scale_factor' => 1,
                ],
                'timeout_ms' => 30000,
            ],
            'retryable' => true,
            'attempts' => 0,
            'available_at' => now(),
        ];
    }
}
