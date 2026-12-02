<?php

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Models\WorkspaceMember;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => bindCanvasUrlSafety(['hooks.example.com' => ['93.184.216.34'], 'internal.corp' => ['10.0.0.5']]));

function addWebhook($test, $user, $workspace, array $overrides = [])
{
    return $test->actingAs($user)->postJson(route('webhooks.store', $workspace->public_id), [
        'url' => 'https://hooks.example.com/canvascue?team=design',
        'events' => ['comment.created', 'comment.replied', 'comment.status_changed'],
        ...$overrides,
    ]);
}

function postComment($test, $user, $canvas, string $visibility = 'public')
{
    return $test->actingAs($user)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'The CTA is cut off on mobile.',
        'visibility' => $visibility,
        'anchor' => ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 390, 'height' => 844], 'route' => ['path' => '/pricing']],
    ]);
}

test('owners add a webhook; the secret is shown once and stored encrypted', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();

    $response = addWebhook($this, $owner, $workspace)->assertCreated();
    $secret = $response->json('secret');

    expect($secret)->toStartWith('whsec_')
        ->and(DB::table('webhooks')->value('secret'))->not->toContain($secret)
        ->and(Webhook::query()->sole()->secret)->toBe($secret)
        ->and($response->json('webhook.url'))->toBe('https://hooks.example.com/canvascue?team=design');
});

test('new comments are delivered signed, with the comment, page and links', function () {
    Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    $secret = addWebhook($this, $owner, $workspace)->json('secret');

    postComment($this, $owner, $canvas)->assertSessionHasNoErrors();

    Http::assertSent(function (ClientRequest $request) use ($secret, $canvas) {
        [$t, $v1] = array_map(fn ($part) => explode('=', $part, 2)[1], explode(',', $request->header('X-CanvasCue-Signature')[0]));
        $body = json_decode($request->body(), true);

        return $request->url() === 'https://hooks.example.com/canvascue?team=design'
            && hash_equals(hash_hmac('sha256', $t.'.'.$request->body(), $secret), $v1)
            && $request->header('X-CanvasCue-Event')[0] === 'comment.created'
            && $body['event'] === 'comment.created'
            && $body['comment']['body'] === 'The CTA is cut off on mobile.'
            && $body['comment']['page'] === '/pricing'
            && $body['canvas']['id'] === $canvas->public_id
            && str_contains($body['comment']['url'], 'thread=');
    });
    expect(WebhookDelivery::query()->sole()->status)->toBe('succeeded');
});

test('team-only comments are not sent unless the webhook opts in', function () {
    Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    addWebhook($this, $owner, $workspace);

    postComment($this, $owner, $canvas, 'team');
    Http::assertNothingSent();

    Webhook::query()->update(['include_team_only' => true]);
    postComment($this, $owner, $canvas, 'team');
    Http::assertSentCount(1);
});

test('failed deliveries are logged, and a webhook pauses itself after repeated failures', function () {
    Http::fake(['hooks.example.com/*' => Http::response('nope', 500)]);
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    addWebhook($this, $owner, $workspace);
    Webhook::query()->update(['consecutive_failures' => Webhook::MAX_CONSECUTIVE_FAILURES - 1]);

    postComment($this, $owner, $canvas);

    $delivery = WebhookDelivery::query()->latest('id')->first();
    expect($delivery->status)->toBe('failed')
        ->and($delivery->response_status)->toBe(500)
        ->and(Webhook::query()->sole()->active)->toBeFalse();
});

test('only public HTTPS endpoints are accepted', function (string $url) {
    [$workspace, , , , $owner] = createCommentableCanvas();

    addWebhook($this, $owner, $workspace, ['url' => $url])->assertUnprocessable()->assertJsonValidationErrors('url');
    expect(Webhook::query()->count())->toBe(0);
})->with([
    'plain http' => 'http://hooks.example.com/x',
    'private network' => 'https://internal.corp/x',
    'loopback' => 'https://127.0.0.1/x',
    'credentials in URL' => 'https://user:pass@hooks.example.com/x',
]);

test('a send test reports the result; members and other workspaces cannot manage webhooks', function () {
    Http::fake(['hooks.example.com/*' => Http::response('ok', 204)]);
    [$workspace, , , $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $id = addWebhook($this, $owner, $workspace)->json('webhook.id');

    $this->actingAs($owner)->postJson(route('webhooks.test', $id))->assertOk()->assertJsonPath('delivery.status', 'succeeded')->assertJsonPath('delivery.responseStatus', 204);

    addWebhook($this, $member, $workspace)->assertForbidden();
    $this->actingAs($member)->deleteJson(route('webhooks.destroy', $id))->assertForbidden();
    $this->actingAs(createOutsider())->postJson(route('webhooks.test', $id))->assertForbidden();
    $this->actingAs(createOutsider())->getJson(route('webhooks.deliveries', $id))->assertForbidden();
    expect(Webhook::query()->count())->toBe(1);
});
