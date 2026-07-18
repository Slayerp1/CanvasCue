<?php

use App\Domain\Canvases\Actions\ProcessThumbnailRenderJob;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Models\RenderJob;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function thumbnailProcessorWithIps(array $ips): ProcessThumbnailRenderJob
{
    app()->instance(TargetHttpClient::class, new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? [])));

    return app(ProcessThumbnailRenderJob::class);
}

test('thumbnail render processor uses guarded target client and marks job succeeded', function () {
    Http::fake([
        'https://example.com/' => Http::response('<html><head><title> Example &amp; Review </title></head></html>', 200),
    ]);

    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'target_url' => 'https://example.com/',
        'attempts' => 0,
    ]);

    thumbnailProcessorWithIps(['example.com' => ['93.184.216.34']])->handle($renderJob);

    $renderJob->refresh();

    expect($renderJob->status)->toBe(RenderJob::STATUS_SUCCEEDED)
        ->and($renderJob->attempts)->toBe(1)
        ->and($renderJob->started_at)->not->toBeNull()
        ->and($renderJob->finished_at)->not->toBeNull()
        ->and($renderJob->result['final_url'])->toBe('https://example.com/')
        ->and($renderJob->result['title'])->toBe('Example & Review')
        ->and($renderJob->result)->not->toHaveKey('body')
        ->and($renderJob->error_code)->toBeNull();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://example.com/');
});

test('thumbnail render processor revalidates redirects before succeeding', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'https://www.example.com/final']),
        'https://www.example.com/final' => Http::response('<title>Final</title>', 200),
    ]);

    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'target_url' => 'https://example.com/',
    ]);

    thumbnailProcessorWithIps([
        'example.com' => ['93.184.216.34'],
        'www.example.com' => ['93.184.216.34'],
    ])->handle($renderJob);

    expect($renderJob->refresh()->status)->toBe(RenderJob::STATUS_SUCCEEDED)
        ->and($renderJob->result['final_url'])->toBe('https://www.example.com/final');
});

test('thumbnail render processor fails safely for blocked redirect targets', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        'http://169.254.169.254/*' => Http::response('secret metadata', 200),
    ]);

    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'target_url' => 'https://example.com/',
    ]);

    thumbnailProcessorWithIps(['example.com' => ['93.184.216.34']])->handle($renderJob);

    $renderJob->refresh();

    expect($renderJob->status)->toBe(RenderJob::STATUS_FAILED)
        ->and($renderJob->error_code)->toBe('TARGET_BLOCKED_IP_RANGE')
        ->and($renderJob->safe_message)->toBe('The target URL resolves to a blocked network range.')
        ->and($renderJob->retryable)->toBeFalse()
        ->and($renderJob->result)->toBeNull();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '169.254.169.254'));
});

test('thumbnail render processor marks non-success target responses failed', function () {
    Http::fake([
        'https://example.com/' => Http::response('Server error body must not persist', 503),
    ]);

    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'target_url' => 'https://example.com/',
    ]);

    thumbnailProcessorWithIps(['example.com' => ['93.184.216.34']])->handle($renderJob);

    $renderJob->refresh();

    expect($renderJob->status)->toBe(RenderJob::STATUS_FAILED)
        ->and($renderJob->error_code)->toBe('TARGET_HTTP_503')
        ->and($renderJob->safe_message)->toBe('The target page returned HTTP 503.')
        ->and($renderJob->retryable)->toBeTrue()
        ->and($renderJob->result)->toBeNull();
});
