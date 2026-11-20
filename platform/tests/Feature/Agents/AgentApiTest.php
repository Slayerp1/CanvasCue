<?php

use App\Http\Controllers\Settings\BrowserExtensionController;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;

function personalToken($test, User $user, bool $write = false, string $label = 'Claude Code'): string
{
    return $test->actingAs($user)->postJson(route('integrations.tokens.store'), ['label' => $label, 'write' => $write])->assertCreated()->json('token');
}

function agentApi($test, string $token)
{
    auth()->forgetGuards();

    return $test->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
}

function agentThread($canvas, User $author, array $attributes = [], string $body = 'The hero button is cut off on mobile.'): CommentThread
{
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'canvas_version_id' => $canvas->versions()->orderByDesc('version_number')->value('id'),
        'created_by_user_id' => $author->id,
        'anchor' => [
            'normalized' => ['x' => 0.4, 'y' => 0.2],
            'viewport' => ['width' => 390, 'height' => 844],
            'route' => ['path' => '/pricing', 'title' => 'Pricing'],
            'element' => ['selector' => 'main > a.cta', 'offset' => ['x' => 0.5, 'y' => 0.5], 'text' => 'Start free trial'],
            'document' => ['x' => 156, 'y' => 980],
            'client' => ['browser' => 'Safari 18', 'os' => 'iOS', 'device' => 'mobile'],
        ],
        ...$attributes,
    ]);
    Comment::factory()->create(['workspace_id' => $canvas->workspace_id, 'comment_thread_id' => $thread->id, 'author_user_id' => $author->id, 'body' => $body, 'visibility' => $thread->visibility]);

    return $thread;
}

test('tokens are personal, scoped, hashed, expiring and listed by opaque ids', function () {
    [, , , , $owner] = createCommentableCanvas();

    $readOnly = personalToken($this, $owner);
    $readWrite = personalToken($this, $owner, true, 'Cursor');

    expect(PersonalAccessToken::findToken($readOnly)->abilities)->toBe(['comments:read', 'use:api'])
        ->and(PersonalAccessToken::findToken($readWrite)->abilities)->toBe(['comments:read', 'comments:write', 'use:api'])
        ->and(PersonalAccessToken::findToken($readWrite)->expires_at->isAfter(now()->addDays(89)))->toBeTrue();

    $this->actingAs($owner)->get(route('integrations.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/integrations')
        ->has('tokens', 2)
        ->where('tokens.0.id', fn (string $id) => preg_match('/^[a-f0-9]{24}$/', $id) === 1));
});

test('agents read canvases and unresolved comments with everything needed to fix them', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['normalized_url' => 'https://example.com/'])->save();
    $open = agentThread($canvas, $owner);
    agentThread($canvas, $owner, ['status' => CommentThread::STATUS_RESOLVED, 'resolved_at' => now()], 'Done already');
    $token = personalToken($this, $owner);

    agentApi($this, $token)->getJson(route('api.v1.canvases.index'))
        ->assertOk()->assertJsonPath('canvases.0.id', $canvas->public_id)->assertJsonPath('canvases.0.unresolvedComments', 1);

    $response = agentApi($this, $token)->getJson(route('api.v1.canvases.comments', $canvas->public_id))->assertOk();
    expect($response->json('comments'))->toHaveCount(1);
    $response->assertJsonPath('comments.0.id', $open->public_id)
        ->assertJsonPath('comments.0.page.url', 'https://example.com/pricing')
        ->assertJsonPath('comments.0.element.selector', 'main > a.cta')
        ->assertJsonPath('comments.0.position.viewport.width', 390)
        ->assertJsonPath('comments.0.client.device', 'mobile')
        ->assertJsonPath('comments.0.comments.0.body', 'The hero button is cut off on mobile.');

    agentApi($this, $token)->getJson(route('api.v1.canvases.comments', [$canvas->public_id, 'status' => 'all']))->assertJsonCount(2, 'comments');
    agentApi($this, $token)->getJson(route('api.v1.comments.show', $open->public_id))->assertOk()->assertJsonPath('comment.number', 1);
});

test('read-only tokens cannot write; write tokens reply and resolve following the status rules', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $thread = agentThread($canvas, $owner);
    $readOnly = personalToken($this, $owner);
    $readWrite = personalToken($this, $owner, true);

    agentApi($this, $readOnly)->postJson(route('api.v1.comments.replies.store', $thread->public_id), ['body' => 'Fixed'])
        ->assertForbidden()->assertJsonPath('error', 'insufficient_scope');

    agentApi($this, $readWrite)->postJson(route('api.v1.comments.replies.store', $thread->public_id), ['body' => 'Fixed in 4f2a1c: the CTA now wraps.'])
        ->assertCreated()->assertJsonPath('comment.comments.1.body', 'Fixed in 4f2a1c: the CTA now wraps.');
    agentApi($this, $readWrite)->patchJson(route('api.v1.comments.status', $thread->public_id), ['status' => 'in_review'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    agentApi($this, $readWrite)->patchJson(route('api.v1.comments.status', $thread->public_id), ['status' => 'resolved'])
        ->assertOk()->assertJsonPath('comment.status', 'resolved');
});

test('other token kinds and sessions are refused; revoked tokens stop working', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();

    auth()->forgetGuards();
    $this->getJson(route('api.v1.canvases.index'))->assertUnauthorized();

    $extension = $owner->createToken(BrowserExtensionController::TOKEN_NAME, [BrowserExtensionController::ABILITY])->plainTextToken;
    agentApi($this, $extension)->getJson(route('api.v1.canvases.index'))->assertForbidden()->assertJsonPath('error', 'personal_token_required');

    $token = personalToken($this, $owner);
    // And a personal token is not accepted by the extension API.
    agentApi($this, $token)->getJson(route('api.extension.session'))->assertForbidden();

    $id = BrowserExtensionController::publicId(PersonalAccessToken::findToken($token));
    $this->actingAs($owner)->deleteJson(route('integrations.tokens.destroy', $id))->assertOk();
    agentApi($this, $token)->getJson(route('api.v1.canvases.index'))->assertUnauthorized();
});

test('tokens never reach another workspace or archived comments', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    [, , $foreignCanvas, , $foreignOwner] = createCommentableCanvas();
    $foreign = agentThread($foreignCanvas, $foreignOwner);
    $archived = agentThread($canvas, $owner, ['archived_at' => now()]);
    $token = personalToken($this, $owner, true);

    agentApi($this, $token)->getJson(route('api.v1.canvases.index'))->assertJsonMissing(['id' => $foreignCanvas->public_id]);
    agentApi($this, $token)->getJson(route('api.v1.canvases.comments', $foreignCanvas->public_id))->assertForbidden();
    agentApi($this, $token)->getJson(route('api.v1.comments.show', $foreign->public_id))->assertForbidden();
    agentApi($this, $token)->postJson(route('api.v1.comments.replies.store', $foreign->public_id), ['body' => 'x'])->assertForbidden();
    agentApi($this, $token)->getJson(route('api.v1.comments.show', $archived->public_id))->assertNotFound();
    expect($foreign->comments()->count())->toBe(1);
});
