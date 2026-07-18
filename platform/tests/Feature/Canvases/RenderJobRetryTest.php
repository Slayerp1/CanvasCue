<?php

use App\Domain\Canvases\Actions\InvalidRenderJobTransition;
use App\Domain\Canvases\Actions\ScheduleRenderJobRetry;
use App\Models\RenderJob;

test('failed retryable render job can be scheduled for retry', function () {
    $availableAt = now()->addMinutes(10);
    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_FAILED,
        'retryable' => true,
        'attempts' => 1,
        'error_code' => 'TARGET_CONNECTION_FAILED',
        'safe_message' => 'The target page could not be reached.',
        'finished_at' => now(),
    ]);

    app(ScheduleRenderJobRetry::class)->handle($renderJob, $availableAt);

    $renderJob->refresh();

    expect($renderJob->status)->toBe(RenderJob::STATUS_QUEUED)
        ->and($renderJob->retryable)->toBeTrue()
        ->and($renderJob->attempts)->toBe(1)
        ->and($renderJob->error_code)->toBe('TARGET_CONNECTION_FAILED')
        ->and($renderJob->safe_message)->toBe('The target page could not be reached.')
        ->and($renderJob->available_at?->timestamp)->toBe($availableAt->timestamp)
        ->and($renderJob->started_at)->toBeNull()
        ->and($renderJob->finished_at)->toBeNull();
});

test('retry scheduling applies deterministic backoff from attempts', function (int $attempts, int $expectedMinutes) {
    $this->freezeTime();

    $renderJob = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_FAILED,
        'retryable' => true,
        'attempts' => $attempts,
    ]);

    app(ScheduleRenderJobRetry::class)->handle($renderJob);

    expect($renderJob->refresh()->available_at?->timestamp)->toBe(now()->addMinutes($expectedMinutes)->timestamp);
})->with([
    'first retry' => [1, 1],
    'second retry' => [2, 5],
]);

test('retry scheduling rejects invalid jobs', function (array $attributes) {
    $renderJob = RenderJob::factory()->create($attributes);

    expect(fn () => app(ScheduleRenderJobRetry::class)->handle($renderJob))
        ->toThrow(InvalidRenderJobTransition::class);
})->with([
    'queued job' => [[
        'status' => RenderJob::STATUS_QUEUED,
        'retryable' => true,
        'attempts' => 1,
    ]],
    'non retryable failed job' => [[
        'status' => RenderJob::STATUS_FAILED,
        'retryable' => false,
        'attempts' => 1,
    ]],
    'max attempts reached' => [[
        'status' => RenderJob::STATUS_FAILED,
        'retryable' => true,
        'attempts' => 3,
    ]],
]);

test('ready to run scope returns queued jobs whose availability has arrived', function () {
    $ready = RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'available_at' => now()->subSecond(),
    ]);
    RenderJob::factory()->create([
        'status' => RenderJob::STATUS_QUEUED,
        'available_at' => now()->addMinute(),
    ]);
    RenderJob::factory()->create([
        'status' => RenderJob::STATUS_FAILED,
        'available_at' => now()->subSecond(),
    ]);

    expect(RenderJob::query()->readyToRun()->pluck('id')->all())->toBe([$ready->id]);
});
