<?php

use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Models\GuestIdentity;
use App\Models\ProductAnalyticsEvent;
use App\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;

test('product analytics are disabled by default', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $event = app(RecordProductAnalyticsEvent::class)->handle(
        $workspace,
        $owner,
        ProductAnalyticsEventName::CanvasCreated,
        ['canvas_type' => 'website'],
    );

    expect($event)->toBeNull()
        ->and(ProductAnalyticsEvent::query()->count())->toBe(0);
});

test('enabled search analytics persist only anonymous bounded aggregates', function () {
    config()->set('canvascue.analytics.enabled', true);
    config()->set('canvascue.analytics.retention_days', 30);
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;
    Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Confidential Launch',
    ]);

    $this->actingAs($owner)
        ->getJson(route('workspaces.search', [
            'workspace' => $workspace->public_id,
            'q' => 'Confidential Launch',
        ]))
        ->assertOk();

    $event = ProductAnalyticsEvent::query()->sole();
    expect($event->event_name)->toBe(ProductAnalyticsEventName::WorkspaceSearchPerformed->value)
        ->and($event->properties)->toMatchArray([
            'result_count' => 1,
            'page' => 1,
            'per_page' => 5,
            'has_more' => false,
        ])
        ->and($event->occurred_at->diffInDays($event->expires_at))->toBeBetween(29.9, 30.1)
        ->and($event->toArray())->not->toHaveKeys([
            'id',
            'workspace_id',
            'actor_user_id',
            'guest_identity_id',
            'ip_address',
            'user_agent',
            'session_id',
        ]);

    $serialized = json_encode($event->toArray());
    expect($serialized)->not->toContain('Confidential Launch')
        ->not->toContain($owner->email)
        ->not->toContain($owner->public_id)
        ->not->toContain($workspace->public_id);
});

test('analytics boundary rejects cross-tenant recording', function () {
    config()->set('canvascue.analytics.enabled', true);
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;
    $outsider = createOutsider();

    expect(fn () => app(RecordProductAnalyticsEvent::class)->handle(
        $workspace,
        $outsider,
        ProductAnalyticsEventName::CanvasCreated,
        ['canvas_type' => 'website'],
    ))->toThrow(AuthorizationException::class);

    expect(ProductAnalyticsEvent::query()->count())->toBe(0);
});

test('analytics boundary rejects a guest identity from another workspace', function () {
    config()->set('canvascue.analytics.enabled', true);
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;
    [, , $otherCanvas] = createCommentableCanvas();
    $guest = GuestIdentity::query()->create([
        'canvas_id' => $otherCanvas->id,
        'display_name' => 'Cross Tenant Guest',
        'browser_token_hash' => hash('sha256', 'cross-tenant-guest-token'),
    ]);

    expect(fn () => app(RecordProductAnalyticsEvent::class)->handle(
        $workspace,
        $guest,
        ProductAnalyticsEventName::CommentThreadCreated,
        ['actor_type' => 'guest'],
    ))->toThrow(AuthorizationException::class);

    expect(ProductAnalyticsEvent::query()->count())->toBe(0);
});

test('analytics boundary rejects sensitive and identifying properties', function (string $property, mixed $value) {
    config()->set('canvascue.analytics.enabled', true);
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    expect(fn () => app(RecordProductAnalyticsEvent::class)->handle(
        $workspace,
        $owner,
        ProductAnalyticsEventName::CanvasCreated,
        ['canvas_type' => 'website', $property => $value],
    ))->toThrow(InvalidArgumentException::class, 'Unsupported analytics properties.');

    expect(ProductAnalyticsEvent::query()->count())->toBe(0);
})->with([
    'comment body' => ['body', 'Private comment text'],
    'email' => ['email', 'private@example.test'],
    'token' => ['token', 'raw-secret-token'],
    'raw url' => ['url', 'https://example.test/?secret=value'],
    'sequential id' => ['canvas_id', 123],
    'public id' => ['canvas_public_id', '01JIDENTIFIER'],
    'ip address' => ['ip_address', '203.0.113.2'],
    'user agent' => ['user_agent', 'Private browser fingerprint'],
]);

test('analytics retention is capped and workspace settings can opt out', function () {
    config()->set('canvascue.analytics.enabled', true);
    config()->set('canvascue.analytics.retention_days', 9999);
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $event = app(RecordProductAnalyticsEvent::class)->handle(
        $workspace,
        $owner,
        ProductAnalyticsEventName::CanvasCreated,
        ['canvas_type' => 'website'],
    );

    expect($event)->not->toBeNull()
        ->and($event->occurred_at->diffInDays($event->expires_at))->toBeBetween(364.9, 365.1);

    $workspace->forceFill(['settings' => [
        'privacy' => ['product_analytics_enabled' => false],
    ]])->save();

    expect(app(RecordProductAnalyticsEvent::class)->handle(
        $workspace->refresh(),
        $owner,
        ProductAnalyticsEventName::CanvasCreated,
        ['canvas_type' => 'website'],
    ))->toBeNull()
        ->and(ProductAnalyticsEvent::query()->count())->toBe(1);
});

test('analytics prune command deletes only expired events', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    foreach ([now()->subMinute(), now()->addDay()] as $expiresAt) {
        ProductAnalyticsEvent::query()->create([
            'workspace_id' => $workspace->id,
            'event_name' => ProductAnalyticsEventName::CanvasCreated->value,
            'properties' => ['canvas_type' => 'website'],
            'occurred_at' => now()->subDay(),
            'expires_at' => $expiresAt,
        ]);
    }

    $this->artisan('canvascue:analytics-prune')
        ->expectsOutput('Pruned 1 expired product analytics events.')
        ->assertSuccessful();

    expect(ProductAnalyticsEvent::query()->count())->toBe(1)
        ->and(ProductAnalyticsEvent::query()->sole()->expires_at->isFuture())->toBeTrue();
});

test('analytics schema intentionally omits direct identity and request fingerprint columns', function () {
    expect(Schema::getColumnListing('product_analytics_events'))->not->toContain(
        'actor_user_id',
        'guest_identity_id',
        'email',
        'ip_address',
        'user_agent',
        'session_id',
        'url',
    );
});
