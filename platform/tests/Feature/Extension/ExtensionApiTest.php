<?php

use App\Http\Controllers\Settings\BrowserExtensionController;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\RenderJob;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

function extensionCode($test, User $user): string
{
    return $test->actingAs($user)->postJson(route('browser-extension.connections.store'))->assertCreated()->json('code');
}

function extensionApi($test, string $code)
{
    // Fresh guard state per call: API requests carry only the bearer token, never a session.
    auth()->forgetGuards();

    return $test->withHeaders(['Authorization' => 'Bearer '.$code, 'Accept' => 'application/json']);
}

function extensionAnchor(): array
{
    return [
        'normalized' => ['x' => 0.4, 'y' => 0.3],
        'viewport' => ['width' => 1280, 'height' => 800],
        'route' => ['path' => '/account/billing', 'title' => 'Billing'],
        'scroll' => ['x' => 0, 'y' => 600],
        'selection' => ['selector' => 'main > h1', 'offset' => ['x' => 0.5, 'y' => 0.5], 'document' => ['x' => 512, 'y' => 840], 'text' => 'Billing'],
        'client' => ['browser' => 'Chrome 149', 'os' => 'macOS', 'device' => 'desktop'],
    ];
}

test('connection codes are hashed, scoped to the extension ability, expire, and show opaque ids', function () {
    [, , , , $owner] = createCommentableCanvas();

    $code = extensionCode($this, $owner);
    $token = PersonalAccessToken::findToken($code);

    expect($token->name)->toBe(BrowserExtensionController::TOKEN_NAME)
        ->and($token->abilities)->toBe([BrowserExtensionController::ABILITY])
        ->and($token->expires_at->isAfter(now()->addDays(89)))->toBeTrue()
        ->and($token->token)->not->toContain(explode('|', $code)[1]);

    $this->actingAs($owner)->get(route('browser-extension.edit'))
        ->assertInertia(fn ($page) => $page
            ->component('settings/browser-extension')
            ->where('connections.0.id', fn (string $id) => preg_match('/^[a-f0-9]{24}$/', $id) === 1));
});

test('the API rejects missing, foreign and revoked tokens', function () {
    [, , , , $owner] = createCommentableCanvas();

    auth()->forgetGuards();
    $this->getJson(route('api.extension.session'))->assertUnauthorized();

    // A Sanctum token for something else is not an extension connection.
    $other = $owner->createToken('cli', ['*'])->plainTextToken;
    extensionApi($this, $other)->getJson(route('api.extension.session'))->assertForbidden()->assertJsonPath('error', 'extension_token_required');

    $code = extensionCode($this, $owner);
    extensionApi($this, $code)->getJson(route('api.extension.session'))->assertOk()->assertJsonPath('user.name', $owner->name);

    $id = BrowserExtensionController::publicId(PersonalAccessToken::findToken($code));
    $this->actingAs($owner)->deleteJson(route('browser-extension.connections.destroy', $id))->assertOk();
    extensionApi($this, $code)->getJson(route('api.extension.session'))->assertUnauthorized();
});

test('people cannot revoke someone else\'s connection', function () {
    [, , , , $owner] = createCommentableCanvas();
    $code = extensionCode($this, $owner);
    $id = BrowserExtensionController::publicId(PersonalAccessToken::findToken($code));

    $this->actingAs(createOutsider())->deleteJson(route('browser-extension.connections.destroy', $id))->assertNotFound();
    expect(PersonalAccessToken::findToken($code))->not->toBeNull();
});

test('canvases are matched to the page by origin and limited to the reviewer\'s workspaces', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['normalized_url' => 'https://app.example.com/', 'title' => 'Client app'])->save();
    [, , $foreign] = createCommentableCanvas();
    $foreign->forceFill(['normalized_url' => 'https://app.example.com/'])->save();
    [, , $otherSite] = createCommentableCanvas();

    $code = extensionCode($this, $owner);

    $response = extensionApi($this, $code)->getJson(route('api.extension.canvases', ['url' => 'https://app.example.com/account/billing?tab=2']))->assertOk();
    expect($response->json('canvases'))->toHaveCount(1)
        ->and($response->json('canvases.0.id'))->toBe($canvas->public_id)
        ->and($response->json('canvases.0.canComment'))->toBeTrue();

    // Different host, scheme or junk matches nothing.
    extensionApi($this, $code)->getJson(route('api.extension.canvases', ['url' => 'http://app.example.com/']))->assertJsonCount(0, 'canvases');
    extensionApi($this, $code)->getJson(route('api.extension.canvases', ['url' => 'https://app.example.com.evil.test/']))->assertJsonCount(0, 'canvases');
    extensionApi($this, $code)->getJson(route('api.extension.canvases', ['url' => 'javascript:alert(1)']))->assertJsonCount(0, 'canvases');
});

test('reviewers read and create threads on their canvases only', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    [, , $foreign] = createCommentableCanvas();
    $code = extensionCode($this, $owner);

    extensionApi($this, $code)->postJson(route('api.extension.threads.store', $canvas->public_id), [
        'body' => 'This total is wrong for annual plans.',
        'anchor' => extensionAnchor(),
    ])->assertCreated()
        ->assertJsonPath('thread.anchor.route.path', '/account/billing')
        ->assertJsonPath('thread.anchor.element.selector', 'main > h1');

    $thread = CommentThread::query()->where('canvas_id', $canvas->id)->sole();
    expect($thread->created_by_user_id)->toBe($owner->id);

    extensionApi($this, $code)->getJson(route('api.extension.threads', $canvas->public_id))
        ->assertOk()
        ->assertJsonPath('threads.0.id', $thread->public_id);

    // Cross-workspace: no reading, no writing.
    extensionApi($this, $code)->getJson(route('api.extension.threads', $foreign->public_id))->assertForbidden();
    extensionApi($this, $code)->postJson(route('api.extension.threads.store', $foreign->public_id), [
        'body' => 'Should not land.',
        'anchor' => extensionAnchor(),
    ])->assertForbidden();
    expect(CommentThread::query()->where('canvas_id', $foreign->id)->count())->toBe(0);
});

test('thread input is validated', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $code = extensionCode($this, $owner);

    extensionApi($this, $code)->postJson(route('api.extension.threads.store', $canvas->public_id), [
        'body' => '',
        'anchor' => ['normalized' => ['x' => 4, 'y' => 0.5]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['body', 'anchor.normalized.x', 'anchor.viewport']);
});

test('image canvases are not offered to the extension', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['type' => Canvas::TYPE_IMAGE])->save();
    $code = extensionCode($this, $owner);

    extensionApi($this, $code)->getJson(route('api.extension.threads', $canvas->public_id))->assertNotFound();
});

test('the session lists workspaces the reviewer can create canvases in', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    createCommentableCanvas(); // someone else's workspace

    extensionApi($this, extensionCode($this, $owner))->getJson(route('api.extension.session'))
        ->assertOk()
        ->assertJsonCount(1, 'workspaces')
        ->assertJsonPath('workspaces.0.id', $workspace->public_id);
});

test('public sites become normal website canvases, stored without path or query', function () {
    bindCanvasUrlSafety();
    [$workspace, , , , $owner] = createCommentableCanvas();
    $code = extensionCode($this, $owner);

    extensionApi($this, $code)->postJson(route('api.extension.canvases.store'), [
        'url' => 'https://example.com/account/billing?token=secret#top',
        'workspace' => $workspace->public_id,
        'title' => 'Billing app',
    ])->assertCreated()->assertJsonPath('canvas.extensionOnly', false)->assertJsonPath('canvas.title', 'Billing app');

    $canvas = Canvas::query()->where('title', 'Billing app')->sole();
    expect($canvas->normalized_url)->toBe('https://example.com/')
        ->and($canvas->isExtensionOnly())->toBeFalse()
        ->and($canvas->source_url)->not->toContain('secret');
});

test('private and intranet sites become extension-only canvases that the server never fetches', function () {
    bindCanvasUrlSafety(['intranet.corp' => ['10.0.0.12']]);
    [$workspace, , , , $owner] = createCommentableCanvas();
    $code = extensionCode($this, $owner);

    extensionApi($this, $code)->postJson(route('api.extension.canvases.store'), [
        'url' => 'http://intranet.corp:8080/wiki/page?id=7',
        'workspace' => $workspace->public_id,
    ])->assertCreated()->assertJsonPath('canvas.extensionOnly', true);

    $canvas = Canvas::query()->where('normalized_url', 'http://intranet.corp:8080/')->sole();
    expect($canvas->isExtensionOnly())->toBeTrue()
        ->and($canvas->serverMayFetch())->toBeFalse()
        ->and(RenderJob::query()->where('canvas_id', $canvas->id)->count())->toBe(0);

    // The extension finds it again for pages on that site.
    extensionApi($this, $code)->getJson(route('api.extension.canvases', ['url' => 'http://intranet.corp:8080/wiki/other']))
        ->assertJsonPath('canvases.0.id', $canvas->public_id);

    // No server-side preview, proxy or iframe check for it.
    auth()->forgetGuards();
    $this->actingAs($owner)->get(route('canvases.review.proxy', $canvas->public_id))->assertNotFound();
    $this->actingAs($owner)->post(route('canvases.refresh-public-iframe', $canvas->public_id))->assertNotFound();
    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn ($page) => $page
            ->where('canvas.extensionOnly', true)
            ->where('canvas.review.target.proxy.state', 'not_available')
            ->where('canvas.review.target.proxy.src', null));

    // Comments from the extension never queue a website screenshot.
    config(['services.renderer.token' => 'renderer-test-token']);
    extensionApi($this, $code)->postJson(route('api.extension.threads.store', $canvas->public_id), [
        'body' => 'Typo in the heading.',
        'anchor' => extensionAnchor(),
    ])->assertCreated();
    expect(RenderJob::query()->count())->toBe(0);

    // Renaming works without a (fetchable) URL.
    auth()->forgetGuards();
    $this->actingAs($owner)->postJson(route('canvases.settings-details.update', $canvas->public_id), [
        'title' => 'Wiki',
        'owner_id' => $owner->public_id,
        'notification_preference' => 'all',
    ])->assertOk();
    expect($canvas->fresh()->normalized_url)->toBe('http://intranet.corp:8080/');
});

test('only http(s) URLs without credentials, and only in the reviewer\'s own workspaces', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    [$foreign] = createCommentableCanvas();
    $code = extensionCode($this, $owner);

    foreach (['javascript:alert(1)', 'file:///etc/passwd', 'https://user:pass@example.com/', 'chrome://settings'] as $url) {
        extensionApi($this, $code)->postJson(route('api.extension.canvases.store'), ['url' => $url, 'workspace' => $workspace->public_id])
            ->assertUnprocessable();
    }
    extensionApi($this, $code)->postJson(route('api.extension.canvases.store'), ['url' => 'https://example.com/', 'workspace' => $foreign->public_id])
        ->assertForbidden();
});

test('reviewers reply and change status from the overlay, never on other workspaces', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    [, , $foreign, , $foreignOwner] = createCommentableCanvas();
    $code = extensionCode($this, $owner);

    $thread = extensionApi($this, $code)->postJson(route('api.extension.threads.store', $canvas->public_id), [
        'body' => 'Wrong total.',
        'anchor' => extensionAnchor(),
    ])->json('thread.id');

    extensionApi($this, $code)->postJson(route('api.extension.replies.store', $thread), ['body' => 'Fixed in staging.'])
        ->assertCreated()->assertJsonPath('thread.replyCount', 1);
    extensionApi($this, $code)->patchJson(route('api.extension.threads.status', $thread), ['status' => 'resolved'])
        ->assertOk()->assertJsonPath('thread.status', 'resolved');

    $foreignThread = CommentThread::factory()->create([
        'workspace_id' => $foreign->workspace_id, 'project_id' => $foreign->project_id, 'canvas_id' => $foreign->id, 'created_by_user_id' => $foreignOwner->id,
    ]);
    extensionApi($this, $code)->postJson(route('api.extension.replies.store', $foreignThread->public_id), ['body' => 'nope'])->assertForbidden();
    extensionApi($this, $code)->patchJson(route('api.extension.threads.status', $foreignThread->public_id), ['status' => 'resolved'])->assertForbidden();
});
