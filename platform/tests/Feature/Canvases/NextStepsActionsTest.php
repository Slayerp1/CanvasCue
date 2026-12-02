<?php

use App\Domain\Canvases\Actions\CreateWebsiteCanvas;
use App\Domain\Canvases\Actions\InviteGuestToCanvas;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Domain\LinkScanner\ExtractPageLinks;
use App\Jobs\ScanCanvasLinks;
use App\Jobs\SendCanvasReminderJob;
use App\Mail\CanvasFeedbackReminderMail;
use App\Mail\LinkIssuesFoundMail;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasReminder;
use App\Models\LinkIssue;
use App\Models\LinkScan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/** Batch C: working reminder links, nudges, reminder queue states, Next steps actions, automatic scans. */
function invitedCanvas(string $mode = Canvas::GUEST_ACCESS_INVITED): array
{
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => $mode])->save();
    Mail::fake();
    app(InviteGuestToCanvas::class)->handle($canvas, $owner, 'client@example.test', null, now()->addDays(7));

    return [$canvas, $owner, $workspace, $project];
}

function sentReminderUrl(): string
{
    $url = null;
    Mail::assertSent(CanvasFeedbackReminderMail::class, function (CanvasFeedbackReminderMail $mail) use (&$url) {
        $url = $mail->reviewUrl;

        return true;
    });

    return (string) $url;
}

test('reminder emails to clients carry a guest link that opens the canvas; the original invitation keeps working', function () {
    [$canvas, $owner] = invitedCanvas();
    $originalHash = CanvasInvitation::query()->sole()->token_hash;
    $reminder = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);

    (new SendCanvasReminderJob($reminder))->handle();

    $url = sentReminderUrl();
    expect($url)->toContain('/guest/c/')
        ->and($reminder->fresh()->sent_at)->not->toBeNull()
        ->and(CanvasInvitation::query()->sole()->token_hash)->toBe($originalHash);
    $this->get($url)->assertOk();
    expect(json_encode(CanvasInvitation::query()->sole()->toArray()))->not->toContain('token_hash');
});

test('reminding a new address creates an invitation link; with guest access off the reminder is cancelled', function () {
    [$canvas, $owner] = invitedCanvas(Canvas::GUEST_ACCESS_LINK);
    $reminder = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'New.Person@Example.test', 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);
    (new SendCanvasReminderJob($reminder))->handle();
    $this->get(sentReminderUrl())->assertOk();
    expect(CanvasInvitation::query()->where('email', 'new.person@example.test')->exists())->toBeTrue();

    Mail::fake();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED])->save();
    $second = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);
    (new SendCanvasReminderJob($second))->handle();
    Mail::assertNothingSent();
    expect($second->fresh()->cancelled_at)->not->toBeNull();
});

test('nudge emails reviewers who have not responded, once an hour; outsiders are refused', function () {
    [$canvas, $owner] = invitedCanvas();

    $this->actingAs($owner)->postJson(route('canvases.review.nudge', $canvas->public_id))
        ->assertOk()->assertJsonPath('sent', 1);
    Mail::assertSent(CanvasFeedbackReminderMail::class, fn ($mail) => $mail->hasTo('client@example.test'));
    expect(CanvasReminder::query()->whereNotNull('sent_at')->count())->toBe(1);

    $this->actingAs($owner)->postJson(route('canvases.review.nudge', $canvas->public_id))
        ->assertStatus(429)->assertJsonPath('code', 'nudge_cooldown');
    $this->actingAs(createOutsider())->postJson(route('canvases.review.nudge', $canvas->public_id))->assertForbidden();
});

test('the reminder queue reports sent, pending and cancelled; a new deadline cancels pending reminders', function () {
    [$canvas, $owner] = invitedCanvas();
    $canvas->forceFill(['feedback_deadline_at' => now()->addDays(3)])->save();
    $pending = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->addDay(), 'created_by_user_id' => $owner->id]);
    CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->subDay(), 'sent_at' => now()->subDay(), 'created_by_user_id' => $owner->id]);

    $statuses = collect($this->actingAs($owner)->getJson(route('canvases.reminders.index', $canvas->public_id))->assertOk()->json())->pluck('status')->sort()->values()->all();
    expect($statuses)->toBe(['pending', 'sent']);

    $this->actingAs($owner)->post(route('canvases.settings.update', $canvas->public_id), [
        'guest_access_mode' => Canvas::GUEST_ACCESS_INVITED,
        'guest_commenting_enabled' => true,
        'feedback_deadline_at' => now()->addDays(10)->toIso8601String(),
    ])->assertRedirect();

    expect($pending->fresh()->cancelled_at)->not->toBeNull();
    $statuses = collect($this->actingAs($owner)->getJson(route('canvases.reminders.index', $canvas->public_id))->json())->pluck('status')->sort()->values()->all();
    expect($statuses)->toBe(['cancelled', 'sent']);
});

test('Next steps shows the approval tally and actionable suggestions', function () {
    [$canvas, $owner] = invitedCanvas();
    $scan = LinkScan::query()->create(['workspace_id' => $canvas->workspace_id, 'canvas_id' => $canvas->id, 'status' => 'done']);
    LinkIssue::query()->create(['link_scan_id' => $scan->id, 'canvas_id' => $canvas->id, 'page_path' => '/', 'url' => 'https://example.com/gone', 'status_code' => 404]);

    $json = $this->actingAs($owner)->getJson(route('canvases.review.next-steps', $canvas->public_id))->assertOk()->json();
    expect($json['approvals'])->toBe(['approved' => 0, 'total' => 1])
        ->and(collect($json['suggestions'])->pluck('action', 'key')->all())->toMatchArray([
            'links' => 'links', 'nudge' => 'nudge', 'invite' => 'share', 'deadline' => 'share',
        ])
        ->and($json['suggestions'][0]['label'])->toBe('Review 1 site issue');
});

test('automatic scans: queued on website canvas creation and on the first comment on a page, throttled', function () {
    config(['canvascue.link_scanner.auto' => true]);
    Queue::fake();
    bindCanvasUrlSafety(['site.example' => ['93.184.216.34']]);
    [$workspace, $project, , , $owner] = createCommentableCanvas();

    $canvas = app(CreateWebsiteCanvas::class)->handle($workspace, $owner, app(WebsiteUrlSafety::class)->validate('https://site.example/'), null, $project);
    expect(LinkScan::query()->where('canvas_id', $canvas->id)->whereNull('requested_by_user_id')->count())->toBe(1);
    Queue::assertPushed(ScanCanvasLinks::class);

    // Within the cooldown, a first comment on a new page does not queue another scan.
    $anchor = ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1280, 'height' => 800], 'route' => ['path' => '/pricing']];
    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), ['body' => 'Hi', 'anchor' => $anchor]);
    expect(LinkScan::query()->where('canvas_id', $canvas->id)->count())->toBe(1);

    cache()->forget('auto-link-scan:'.$canvas->id);
    LinkScan::query()->update(['status' => 'done']);
    $anchor['route']['path'] = '/about';
    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), ['body' => 'First on about', 'anchor' => $anchor]);
    expect(LinkScan::query()->where('canvas_id', $canvas->id)->count())->toBe(2);

    // A second comment on the same page does not.
    cache()->forget('auto-link-scan:'.$canvas->id);
    LinkScan::query()->update(['status' => 'done']);
    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), ['body' => 'Second on about', 'anchor' => $anchor]);
    expect(LinkScan::query()->where('canvas_id', $canvas->id)->count())->toBe(2);
});

test('automatic scans email the owner about newly broken links only, and handled issues stay handled', function () {
    Mail::fake();
    bindCanvasUrlSafety(['site.example' => ['93.184.216.34']]);
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->update(['type' => 'website', 'source_url' => 'https://site.example/', 'normalized_url' => 'https://site.example/']);
    Http::fake([
        'https://site.example/' => Http::response('<a href="/gone">Gone</a>', 200, ['Content-Type' => 'text/html']),
        'https://site.example/gone' => Http::response('', 404),
    ]);

    $first = LinkScan::query()->create(['workspace_id' => $canvas->workspace_id, 'canvas_id' => $canvas->id, 'status' => 'queued']);
    (new ScanCanvasLinks($first->id))->handle(app(TargetHttpClient::class), app(ExtractPageLinks::class));
    Mail::assertSent(LinkIssuesFoundMail::class, fn ($mail) => $mail->hasTo($owner->email) && $mail->issueCount === 1);

    LinkIssue::query()->update(['fixed_at' => now()]);
    Mail::fake();
    $second = LinkScan::query()->create(['workspace_id' => $canvas->workspace_id, 'canvas_id' => $canvas->id, 'status' => 'queued']);
    (new ScanCanvasLinks($second->id))->handle(app(TargetHttpClient::class), app(ExtractPageLinks::class));

    Mail::assertNothingSent();
    expect(LinkIssue::query()->where('link_scan_id', $second->id)->sole()->fixed_at)->not->toBeNull();
});
