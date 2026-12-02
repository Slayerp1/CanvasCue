<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake();
    config(['queue.default' => 'database', 'canvascue.health.token' => 'health-secret']);
});

test('the public health response shows only the overall status', function () {
    $this->getJson('/health')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['status' => 'ok']);
});

test('a wrong token gets the same summary, never the details', function () {
    $this->getJson('/health?token=wrong')->assertOk()->assertExactJson(['status' => 'ok']);
    $this->getJson('/health', ['X-Health-Token' => ''])->assertOk()->assertExactJson(['status' => 'ok']);
});

test('the health token unlocks every check', function () {
    $this->getJson('/health', ['X-Health-Token' => 'health-secret'])
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.status', 'ok')
        ->assertJsonPath('checks.cache.status', 'ok')
        ->assertJsonPath('checks.storage.status', 'ok')
        ->assertJsonPath('checks.queue.status', 'ok');

    expect(Storage::allFiles('health-checks'))->toBe([]);
});

test('with no token configured the details stay hidden even for an empty token', function () {
    config(['canvascue.health.token' => null]);

    $this->getJson('/health?token=')->assertOk()->assertExactJson(['status' => 'ok']);
});

test('a queue backlog or recent failures report degraded but stay 200', function () {
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->subMinutes(30)->getTimestamp(),
        'created_at' => now()->subMinutes(30)->getTimestamp(),
    ]);

    $this->getJson('/health?token=health-secret')
        ->assertOk()
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('checks.queue.status', 'degraded')
        ->assertJsonPath('checks.queue.message', '1 job(s) waiting longer than 10 minutes.');

    DB::table('jobs')->delete();
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'RuntimeException: boom',
        'failed_at' => now()->subMinutes(5),
    ]);

    $this->getJson('/health?token=health-secret')
        ->assertOk()
        ->assertJsonPath('checks.queue.status', 'degraded')
        ->assertJsonPath('checks.queue.message', '1 job(s) failed in the last 60 minutes.');
});

test('a failing check reports down with 503 and no exception details', function () {
    Storage::shouldReceive('disk')->andThrow(new RuntimeException('secret-host:6379 refused'));

    $response = $this->getJson('/health?token=health-secret')
        ->assertStatus(503)
        ->assertJsonPath('status', 'down')
        ->assertJsonPath('checks.storage.status', 'down')
        ->assertJsonPath('checks.storage.message', 'Check failed.');

    expect($response->getContent())->not->toContain('secret-host');
});

test('the health check creates no session cookie', function () {
    $response = $this->get('/health');

    expect(collect($response->headers->getCookies())->map->getName()->all())->toBe([]);
});
