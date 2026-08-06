<?php

use App\Domain\Canvases\Actions\InvalidRenderJobTransition;
use App\Domain\Canvases\Actions\MarkRenderJobFailed;
use App\Domain\Canvases\Actions\MarkRenderJobRunning;
use App\Domain\Canvases\Actions\MarkRenderJobSucceeded;
use App\Models\RenderJob;

test('queued render job can be marked running', function () {
    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'attempts' => 0,
        'started_at' => null,
        'finished_at' => null,
    ]);

    app(MarkRenderJobRunning::class)->handle($renderJob);

    expect($renderJob->refresh()->status)->toBe(RenderJob::STATUS_RUNNING)
        ->and($renderJob->attempts)->toBe(1)
        ->and($renderJob->started_at)->not->toBeNull()
        ->and($renderJob->finished_at)->toBeNull();
});

test('running render job can be marked succeeded with sanitized result', function () {
    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_RUNNING,
        'error_code' => 'OLD_ERROR',
        'safe_message' => 'Old message',
        'retryable' => true,
        'started_at' => now()->subSecond(),
    ]);

    app(MarkRenderJobSucceeded::class)->handle($renderJob, [
        'job_id' => $renderJob->public_id,
        'status' => RenderJob::STATUS_SUCCEEDED,
        'final_url' => 'https://example.com/final',
        'title' => 'Example page',
        'asset' => [
            'disk' => 'local',
            'path' => 'rendered/'.$renderJob->public_id.'/thumbnail.png',
            'mime_type' => 'image/png',
            'size_bytes' => '123456',
            'checksum' => 'sha256:abc123',
            'cookies' => ['secret' => 'must-not-persist'],
        ],
        'timing_ms' => '1200',
        'raw_html' => '<html>must-not-persist</html>',
        'debug' => ['token' => 'must-not-persist'],
    ]);

    $renderJob->refresh();

    expect($renderJob->status)->toBe(RenderJob::STATUS_SUCCEEDED)
        ->and($renderJob->result)->toEqual([
            'final_url' => 'https://example.com/final',
            'title' => 'Example page',
            'asset' => [
                'disk' => 'local',
                'path' => 'rendered/'.$renderJob->public_id.'/thumbnail.png',
                'mime_type' => 'image/png',
                'size_bytes' => 123456,
                'checksum' => 'sha256:abc123',
            ],
            'timing_ms' => 1200,
        ])
        ->and($renderJob->error_code)->toBeNull()
        ->and($renderJob->safe_message)->toBeNull()
        ->and($renderJob->retryable)->toBeFalse()
        ->and($renderJob->finished_at)->not->toBeNull();
});

test('queued or running render job can be marked failed with safe fields', function () {
    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_RUNNING,
        'result' => ['old' => 'result'],
        'retryable' => true,
        'started_at' => now()->subSecond(),
    ]);

    app(MarkRenderJobFailed::class)->handle(
        $renderJob,
        'target blocked private-ip',
        str_repeat('The target URL resolves to a blocked network range. ', 10),
        retryable: false,
    );

    $renderJob->refresh();

    expect($renderJob->status)->toBe(RenderJob::STATUS_FAILED)
        ->and($renderJob->result)->toBeNull()
        ->and($renderJob->error_code)->toBe('TARGET_BLOCKED_PRIVATE_IP')
        ->and(strlen($renderJob->safe_message))->toBeLessThanOrEqual(255)
        ->and($renderJob->retryable)->toBeFalse()
        ->and($renderJob->finished_at)->not->toBeNull()
        ->and($renderJob->isTerminal())->toBeTrue();
});

test('invalid render job transitions are rejected', function (string $initialStatus, string $action) {
    $renderJob = RenderJob::factory()->create([
        'status' => $initialStatus,
    ]);

    expect(fn () => match ($action) {
        'running' => app(MarkRenderJobRunning::class)->handle($renderJob),
        'succeeded' => app(MarkRenderJobSucceeded::class)->handle($renderJob, []),
        'failed' => app(MarkRenderJobFailed::class)->handle($renderJob, 'FAILED', 'Failure'),
    })->toThrow(InvalidRenderJobTransition::class);
})->with([
    'cannot start running job' => [RenderJob::STATUS_RUNNING, 'running'],
    'cannot start succeeded job' => [RenderJob::STATUS_SUCCEEDED, 'running'],
    'cannot succeed queued job' => [RenderJob::STATUS_QUEUED, 'succeeded'],
    'cannot fail succeeded job' => [RenderJob::STATUS_SUCCEEDED, 'failed'],
    'cannot fail cancelled job' => [RenderJob::STATUS_CANCELLED, 'failed'],
]);
