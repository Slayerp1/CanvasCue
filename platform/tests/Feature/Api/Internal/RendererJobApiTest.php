<?php

namespace Tests\Feature\Api\Internal;

use App\Models\Canvas;
use App\Models\RenderJob;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RendererJobApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.renderer.token' => 'secret-test-token']);
    }

    public function test_requires_valid_token(): void
    {
        $response = $this->getJson('/api/internal/renderer/jobs/next', [
            'X-Renderer-Token' => 'invalid-token',
        ]);

        $response->assertStatus(401);
    }

    public function test_fetches_next_ready_job(): void
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $canvas = Canvas::factory()->create(['workspace_id' => $workspace->id]);

        $job = RenderJob::create([
            'workspace_id' => $workspace->id,
            'canvas_id' => $canvas->id,
            'type' => 'thumbnail',
            'target_url' => 'https://example.com',
            'status' => RenderJob::STATUS_QUEUED,
            'payload' => ['width' => 1280],
        ]);

        $response = $this->getJson('/api/internal/renderer/jobs/next', [
            'X-Renderer-Token' => 'secret-test-token',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'job_id' => $job->public_id,
            'workspace_id' => $workspace->public_id,
            'canvas_id' => $canvas->public_id,
            'type' => 'thumbnail',
            'url' => 'https://example.com',
            'payload' => ['width' => 1280],
        ]);

        $this->assertEquals(RenderJob::STATUS_RUNNING, $job->fresh()->status);
    }

    public function test_uploads_asset(): void
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $canvas = Canvas::factory()->create(['workspace_id' => $workspace->id]);

        $job = RenderJob::create([
            'workspace_id' => $workspace->id,
            'canvas_id' => $canvas->id,
            'type' => 'thumbnail',
            'target_url' => 'https://example.com',
            'status' => RenderJob::STATUS_RUNNING,
        ]);

        Storage::fake('public');

        $file = File::image('screenshot.jpg');

        $response = $this->postJson("/api/internal/renderer/jobs/{$job->public_id}/upload-asset", [
            'file' => $file,
        ], [
            'X-Renderer-Token' => 'secret-test-token',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'asset' => [
                'disk',
                'path',
                'mime_type',
                'size_bytes',
                'checksum',
            ],
        ]);

        Storage::disk('public')->assertExists("thumbnails/{$workspace->public_id}/{$canvas->public_id}.jpg");
    }

    public function test_marks_job_as_succeeded(): void
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $canvas = Canvas::factory()->create(['workspace_id' => $workspace->id]);

        $job = RenderJob::create([
            'workspace_id' => $workspace->id,
            'canvas_id' => $canvas->id,
            'type' => 'thumbnail',
            'target_url' => 'https://example.com',
            'status' => RenderJob::STATUS_RUNNING,
        ]);

        $response = $this->postJson("/api/internal/renderer/jobs/{$job->public_id}/success", [
            'final_url' => 'https://example.com/final',
            'title' => 'Example',
            'timing_ms' => 1500,
            'asset' => [
                'disk' => 'public',
                'path' => 'thumbnails/test.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1234,
                'checksum' => 'fakechecksum',
            ],
        ], [
            'X-Renderer-Token' => 'secret-test-token',
        ]);

        $response->assertStatus(200);
        $this->assertEquals(RenderJob::STATUS_SUCCEEDED, $job->fresh()->status);
    }

    public function test_page_title_replaces_the_default_domain_name_but_not_a_chosen_name(): void
    {
        $workspace = Workspace::factory()->create();
        $named = Canvas::factory()->create(['workspace_id' => $workspace->id, 'source_url' => 'https://example.com/home', 'title' => 'example.com']);
        $chosen = Canvas::factory()->create(['workspace_id' => $workspace->id, 'source_url' => 'https://example.com/home', 'title' => 'Client homepage']);

        foreach ([$named, $chosen] as $canvas) {
            $job = RenderJob::create([
                'workspace_id' => $workspace->id,
                'canvas_id' => $canvas->id,
                'type' => 'thumbnail',
                'target_url' => 'https://example.com/home',
                'status' => RenderJob::STATUS_RUNNING,
            ]);
            $this->postJson("/api/internal/renderer/jobs/{$job->public_id}/success", [
                'final_url' => 'https://example.com/home',
                'title' => 'Home - Example',
                'timing_ms' => 100,
            ], ['X-Renderer-Token' => 'secret-test-token'])->assertOk();
        }

        $this->assertSame('Home - Example', $named->fresh()->title);
        $this->assertSame('Client homepage', $chosen->fresh()->title);
    }

    public function test_marks_job_as_failed(): void
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $canvas = Canvas::factory()->create(['workspace_id' => $workspace->id]);

        $job = RenderJob::create([
            'workspace_id' => $workspace->id,
            'canvas_id' => $canvas->id,
            'type' => 'thumbnail',
            'target_url' => 'https://example.com',
            'status' => RenderJob::STATUS_RUNNING,
        ]);

        $response = $this->postJson("/api/internal/renderer/jobs/{$job->public_id}/fail", [
            'error_code' => 'timeout',
            'safe_message' => 'The page took too long to load.',
            'retryable' => true,
        ], [
            'X-Renderer-Token' => 'secret-test-token',
        ]);

        $response->assertStatus(200);
        $this->assertEquals(RenderJob::STATUS_FAILED, $job->fresh()->status);
    }
}
