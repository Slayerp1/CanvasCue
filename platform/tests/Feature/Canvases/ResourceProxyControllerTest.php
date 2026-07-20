<?php

namespace Tests\Feature\Canvases;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResourceProxyControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_proxy(): void
    {
        $response = $this->get(route('proxy.resource', ['url' => 'http://example.com/style.css']));

        $response->assertRedirect(route('login'));
    }

    public function test_missing_url_returns_bad_request(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('proxy.resource'));

        $response->assertStatus(400);
    }

    public function test_unsafe_url_returns_forbidden(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('proxy.resource', ['url' => 'http://169.254.169.254/latest/meta-data']));

        $response->assertStatus(403);
    }

    public function test_proxy_fetches_and_returns_safe_resource(): void
    {
        $user = User::factory()->create();

        Http::fake([
            'example.com/style.css' => Http::response('body { color: red; }', 200, ['Content-Type' => 'text/css']),
        ]);

        $response = $this->actingAs($user)
            ->get(route('proxy.resource', ['url' => 'http://example.com/style.css']));

        $response->assertStatus(200);
        $this->assertStringStartsWith('text/css', $response->headers->get('Content-Type'));
        $this->assertEquals('body { color: red; }', $response->getContent());
    }

    public function test_proxy_blocks_html_responses(): void
    {
        $user = User::factory()->create();

        Http::fake([
            'example.com/page' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $response = $this->actingAs($user)
            ->get(route('proxy.resource', ['url' => 'http://example.com/page']));

        $response->assertStatus(403);
        $this->assertEquals('HTML proxying not allowed here', $response->getContent());
    }
}
