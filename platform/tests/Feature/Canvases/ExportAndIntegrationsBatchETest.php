<?php

use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Models\WorkspaceMember;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;

/** Batch E: export picker, "Send to webhook", token use and expiry. */
function exportThread($canvas, $author, string $status, string $body, string $visibility = 'public'): CommentThread
{
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $author->id,
        'status' => $status,
        'visibility' => $visibility,
    ]);
    Comment::factory()->create([
        'comment_thread_id' => $thread->id,
        'workspace_id' => $canvas->workspace_id,
        'author_user_id' => $author->id,
        'body' => $body,
        'visibility' => $visibility,
    ]);

    return $thread;
}

function makeWebhook($workspace, $owner, array $attributes = []): Webhook
{
    return Webhook::query()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'url' => 'https://hooks.example.com/catch/secret-path',
        'secret' => 'whsec_test',
        'events' => ['comment.created'],
        'include_team_only' => false,
        'active' => true,
        ...$attributes,
    ]);
}

test('export can be limited to some statuses or to selected comments, never another canvas', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    exportThread($canvas, $owner, CommentThread::STATUS_OPEN, 'Open one');
    $resolved = exportThread($canvas, $owner, CommentThread::STATUS_RESOLVED, 'Resolved one');
    [, , $otherCanvas, , $otherOwner] = createCommentableCanvas();
    $foreign = exportThread($otherCanvas, $otherOwner, CommentThread::STATUS_OPEN, 'Foreign secret');

    $this->actingAs($owner)->get(route('canvases.export.csv', ['canvas' => $canvas->public_id, 'status' => 'resolved']))
        ->assertOk()->assertSee('Resolved one')->assertDontSee('Open one')
        ->assertHeader('Content-Disposition', 'attachment; filename="'.Str::slug($canvas->title).'-resolved.csv"');

    $this->actingAs($owner)->get(route('canvases.export.csv', ['canvas' => $canvas->public_id, 'threads' => $resolved->public_id.','.$foreign->public_id]))
        ->assertOk()->assertSee('Resolved one')->assertDontSee('Open one')->assertDontSee('Foreign secret');

    $this->actingAs($owner)->get(route('canvases.export.csv', $canvas->public_id))
        ->assertOk()->assertSee('Resolved one')->assertSee('Open one');

    $this->actingAs($owner)->get(route('canvases.export.pdf', ['canvas' => $canvas->public_id, 'status' => 'open']))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($owner)->getJson(route('canvases.export.csv', ['canvas' => $canvas->public_id, 'status' => 'bogus']))
        ->assertUnprocessable()->assertJsonValidationErrors('status');
});

test('members send selected comments to a webhook; team-only ones stay out unless the webhook includes them', function () {
    bindCanvasUrlSafety(['hooks.example.com' => ['93.184.216.34']]);
    Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $public = exportThread($canvas, $owner, CommentThread::STATUS_OPEN, 'Button is misaligned');
    Comment::factory()->create(['comment_thread_id' => $public->id, 'workspace_id' => $workspace->id, 'author_user_id' => $owner->id, 'body' => 'Fixed on staging']);
    Comment::factory()->create(['comment_thread_id' => $public->id, 'workspace_id' => $workspace->id, 'author_user_id' => $owner->id, 'body' => 'Internal note', 'visibility' => 'team']);
    $team = exportThread($canvas, $owner, CommentThread::STATUS_OPEN, 'Team only remark', 'team');
    $webhook = makeWebhook($workspace, $owner);

    $this->actingAs($owner)->getJson(route('canvases.webhook-targets.index', $canvas->public_id))
        ->assertOk()->assertJsonPath('webhooks.0.host', 'hooks.example.com')
        ->assertJsonMissing(['url' => $webhook->url]);

    $this->actingAs($owner)->postJson(route('canvases.review.comment-threads.send-to-webhook', $canvas->public_id), [
        'webhook_id' => $webhook->public_id, 'thread_ids' => [$public->public_id, $team->public_id],
    ])->assertStatus(202)->assertJson(['sent' => 1, 'skipped' => 1]);

    Http::assertSent(function (ClientRequest $request) use ($public, $canvas) {
        $body = json_decode($request->body(), true);
        [$t, $v1] = array_map(fn ($part) => explode('=', $part, 2)[1], explode(',', $request->header('X-CanvasCue-Signature')[0]));

        return $request->header('X-CanvasCue-Event')[0] === 'comments.exported'
            && hash_equals(hash_hmac('sha256', $t.'.'.$request->body(), 'whsec_test'), $v1)
            && $body['canvas']['id'] === $canvas->public_id
            && count($body['comments']) === 1
            && $body['comments'][0]['id'] === $public->public_id
            && $body['comments'][0]['body'] === 'Button is misaligned'
            && array_column($body['comments'][0]['replies'], 'body') === ['Fixed on staging'];
    });
    expect(WebhookDelivery::query()->sole()->event)->toBe('comments.exported');

    // Only team-only comments selected → nothing to send for a public-only webhook.
    $this->actingAs($owner)->postJson(route('canvases.review.comment-threads.send-to-webhook', $canvas->public_id), [
        'webhook_id' => $webhook->public_id, 'thread_ids' => [$team->public_id],
    ])->assertUnprocessable()->assertJsonPath('code', 'nothing_to_send');
});

test('send to webhook is limited to the canvas workspace and its members', function () {
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $thread = exportThread($canvas, $owner, CommentThread::STATUS_OPEN, 'Hello');
    [$otherWorkspace, , , , $otherOwner] = createCommentableCanvas();
    $foreignHook = makeWebhook($otherWorkspace, $otherOwner);
    $inactive = makeWebhook($workspace, $owner, ['active' => false]);

    // Another workspace's webhook or an inactive one is not available.
    foreach ([$foreignHook, $inactive] as $hook) {
        $this->actingAs($member)->postJson(route('canvases.review.comment-threads.send-to-webhook', $canvas->public_id), [
            'webhook_id' => $hook->public_id, 'thread_ids' => [$thread->public_id],
        ])->assertNotFound()->assertJsonPath('code', 'webhook_not_found');
    }
    $this->actingAs($member)->getJson(route('canvases.webhook-targets.index', $canvas->public_id))->assertOk()->assertJsonCount(0, 'webhooks');

    $hook = makeWebhook($workspace, $owner);
    $outsider = createOutsider();
    $this->actingAs($outsider)->getJson(route('canvases.webhook-targets.index', $canvas->public_id))->assertForbidden();
    $this->actingAs($outsider)->postJson(route('canvases.review.comment-threads.send-to-webhook', $canvas->public_id), [
        'webhook_id' => $hook->public_id, 'thread_ids' => [$thread->public_id],
    ])->assertForbidden();
    expect(WebhookDelivery::query()->count())->toBe(0);
});

test('tokens record their use and the chosen expiry; invalid choices are refused', function () {
    [, , , , $owner] = createCommentableCanvas();

    $this->actingAs($owner)->postJson(route('integrations.tokens.store'), ['label' => 'CLI on laptop', 'write' => false, 'use' => 'cli', 'expires_in_days' => 7])
        ->assertCreated();
    $token = PersonalAccessToken::query()->latest('id')->first();
    expect($token->abilities)->toBe(['comments:read', 'use:cli'])
        ->and($token->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();

    $this->actingAs($owner)->postJson(route('integrations.tokens.store'), ['label' => 'Default'])->assertCreated();
    expect(PersonalAccessToken::query()->latest('id')->first()->expires_at->isSameDay(now()->addDays(90)))->toBeTrue();

    $this->actingAs($owner)->postJson(route('integrations.tokens.store'), ['label' => 'x', 'use' => 'ftp'])->assertUnprocessable();
    $this->actingAs($owner)->postJson(route('integrations.tokens.store'), ['label' => 'x', 'expires_in_days' => 3650])->assertUnprocessable();

    $this->actingAs($owner)->get(route('integrations.edit'))
        ->assertInertia(function ($page): void {
            expect(collect($page->toArray()['props']['tokens'])->pluck('use', 'label')->sortKeys()->all())
                ->toBe(['CLI on laptop' => 'cli', 'Default' => 'api']);
        });
});
