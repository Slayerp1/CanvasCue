<?php

use App\Http\Controllers\Settings\BrowserExtensionController;
use App\Models\Canvas;
use App\Models\CommentThread;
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
