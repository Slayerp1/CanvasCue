<?php

use App\Domain\Canvases\Services\ClientEmailPreferences;
use App\Jobs\SendCanvasReminderJob;
use App\Mail\CanvasFeedbackReminderMail;
use App\Models\Canvas;
use App\Models\CanvasEmailOptOut;
use App\Models\CanvasReminder;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/** Batch D: dashboard bulk actions and filters, creator search, archived status changes, client emails. */
function extraCanvas($workspace, $project, User $creator, array $attributes = []): Canvas
{
    return Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project?->id,
        'created_by_user_id' => $creator->id,
        'status' => Canvas::STATUS_ACTIVE,
        ...$attributes,
    ]);
}

function bulkCanvases($test, User $user, $workspace, array $canvases, string $action, array $extra = [])
{
    return $test->actingAs($user)->postJson(route('workspaces.canvases.bulk', $workspace->public_id), [
        'canvas_ids' => array_map(fn ($canvas) => is_string($canvas) ? $canvas : $canvas->public_id, $canvases),
        'action' => $action,
        ...$extra,
    ]);
}

test('bulk archive, unarchive, move and delete apply to every selected canvas', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $second = extraCanvas($workspace, $project, $owner);
    $target = Project::factory()->create(['workspace_id' => $workspace->id, 'created_by_user_id' => $owner->id]);

    bulkCanvases($this, $owner, $workspace, [$canvas, $second], 'archive')
        ->assertOk()->assertJson(['updated' => 2, 'skipped' => 0])->assertJsonPath('message', '2 canvases archived.');
    expect($canvas->fresh()->archived_at)->not->toBeNull()->and($second->fresh()->archived_at)->not->toBeNull();

    bulkCanvases($this, $owner, $workspace, [$canvas, $second], 'restore')->assertOk()->assertJson(['updated' => 2]);
    expect($canvas->fresh()->archived_at)->toBeNull();

    bulkCanvases($this, $owner, $workspace, [$canvas, $second], 'move', ['project_id' => $target->public_id])->assertOk()->assertJson(['updated' => 2]);
    expect($canvas->fresh()->project_id)->toBe($target->id)->and($second->fresh()->project_id)->toBe($target->id);

    bulkCanvases($this, $owner, $workspace, [$canvas, $second], 'move', ['project_id' => null])->assertOk();
    expect($canvas->fresh()->project_id)->toBeNull();

    bulkCanvases($this, $owner, $workspace, [$canvas, $second], 'delete')->assertOk()->assertJson(['updated' => 2]);
    expect(Canvas::query()->whereKey([$canvas->id, $second->id])->count())->toBe(0);
});

test('bulk actions skip canvases the user may not change and never touch another workspace', function () {
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $own = extraCanvas($workspace, null, $member);
    [$otherWorkspace, $otherProject, $otherCanvas] = createCommentableCanvas();

    // The member may archive their own loose canvas, not one in the owner's project; the foreign id is ignored.
    bulkCanvases($this, $member, $workspace, [$canvas, $own, $otherCanvas], 'archive')
        ->assertOk()->assertJson(['updated' => 1, 'skipped' => 2, 'notAllowed' => 1]);
    expect($own->fresh()->archived_at)->not->toBeNull()
        ->and($canvas->fresh()->archived_at)->toBeNull()
        ->and($otherCanvas->fresh()->archived_at)->toBeNull();

    // Someone outside the workspace is refused outright.
    bulkCanvases($this, createOutsider(), $workspace, [$canvas], 'delete')->assertForbidden();
    expect($canvas->fresh())->not->toBeNull();

    // Moving into another workspace's project or an archived project is refused.
    bulkCanvases($this, $owner, $workspace, [$canvas], 'move', ['project_id' => $otherProject->public_id])
        ->assertNotFound()->assertJsonPath('code', 'project_not_found');
    $archived = Project::factory()->create(['workspace_id' => $workspace->id, 'created_by_user_id' => $owner->id, 'archived_at' => now()]);
    bulkCanvases($this, $owner, $workspace, [$canvas], 'move', ['project_id' => $archived->public_id])
        ->assertUnprocessable()->assertJsonPath('code', 'project_archived');
    expect($canvas->fresh()->project_id)->toBe($project->id);

    bulkCanvases($this, $owner, $workspace, [], 'archive')->assertUnprocessable();
    bulkCanvases($this, $owner, $workspace, [$canvas], 'explode')->assertUnprocessable();
});

test('dashboard filters canvases by type and creation date and reports the real canvas type', function () {
    [$workspace, $project, $website, , $owner] = createCommentableCanvas();
    $website->forceFill(['created_at' => now()->subDays(40)])->save();
    $pdf = extraCanvas($workspace, $project, $owner, ['type' => Canvas::TYPE_PDF]);
    $image = extraCanvas($workspace, null, $owner, ['type' => Canvas::TYPE_IMAGE]);

    $ids = fn (Assert $page) => collect($page->toArray()['props']['projects'])->flatMap(fn ($p) => collect($p['canvases'])->pluck('id'))
        ->merge(collect($page->toArray()['props']['unassignedCanvases'])->pluck('id'))->sort()->values()->all();

    $this->actingAs($owner)->get(route('dashboard', ['canvas_type' => 'pdf']))
        ->assertInertia(function (Assert $page) use ($ids, $pdf) {
            expect($ids($page))->toBe([$pdf->public_id]);
            $page->where('canvasTypeFilter', 'pdf')
                ->where('projects.0.canvases.0.canvasType', 'pdf')
                ->where('projects.0.canvases.0.createdBy', $pdf->creator->name);
        });

    $this->actingAs($owner)->get(route('dashboard', ['created' => '30d']))
        ->assertInertia(fn (Assert $page) => expect($ids($page))->toBe(collect([$pdf->public_id, $image->public_id])->sort()->values()->all()));

    $this->actingAs($owner)->get(route('dashboard', ['canvas_type' => 'nonsense', 'created' => 'forever']))
        ->assertInertia(fn (Assert $page) => $page->where('canvasTypeFilter', 'all')->where('createdFilter', 'any'));
});

test('archived canvases in projects show in the archive view', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['archived_at' => now(), 'status' => Canvas::STATUS_ARCHIVED])->save();

    $this->actingAs($owner)->get(route('dashboard', ['canvas_filter' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('projects.0.canvases.0.id', $canvas->public_id)
            ->where('projects.0.canvases.0.canRestore', true));
});

test('workspace search matches canvases by their creator name, only within visible canvases', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $owner->forceFill(['name' => 'Quentin Marlowe'])->save();
    $canvas->forceFill(['title' => 'Pricing page'])->save();
    [, , $foreign, , $foreignOwner] = createCommentableCanvas();
    $foreignOwner->forceFill(['name' => 'Quentin Other'])->save();

    $this->actingAs($owner)->getJson(route('workspaces.search', [$workspace->public_id, 'q' => 'quentin']))
        ->assertOk()
        ->assertJsonCount(1, 'canvases')
        ->assertJsonPath('canvases.0.id', $canvas->public_id)
        ->assertJsonPath('canvases.0.created_by', 'Quentin Marlowe');
});

test('status changes stay possible on an archived canvas while replies and other edits stay blocked', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id, 'canvas_id' => $canvas->id, 'created_by_user_id' => $owner->id,
    ]);
    $second = CommentThread::factory()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id, 'canvas_id' => $canvas->id, 'created_by_user_id' => $owner->id,
    ]);
    $canvas->forceFill(['archived_at' => now(), 'status' => Canvas::STATUS_ARCHIVED])->save();

    $this->actingAs($owner)->post(route('review.comment-threads.status.update', $thread->public_id), ['status' => CommentThread::STATUS_RESOLVED])
        ->assertRedirect();
    expect($thread->fresh()->status)->toBe(CommentThread::STATUS_RESOLVED);

    $this->actingAs($owner)->post(route('review.comment-threads.comments.store', $thread->public_id), ['body' => 'Late reply'])
        ->assertForbidden();

    $this->actingAs($owner)->postJson(route('canvases.review.comment-threads.bulk', $canvas->public_id), [
        'thread_ids' => [$second->public_id], 'action' => 'status', 'status' => CommentThread::STATUS_RESOLVED,
    ])->assertOk()->assertJson(['updated' => 1]);
    $this->actingAs($owner)->postJson(route('canvases.review.comment-threads.bulk', $canvas->public_id), [
        'thread_ids' => [$second->public_id], 'action' => 'visibility', 'visibility' => CommentThread::VISIBILITY_TEAM,
    ])->assertOk()->assertJson(['updated' => 0, 'notAllowed' => 1]);

    // Someone outside the workspace still cannot.
    $this->actingAs(createOutsider())->post(route('review.comment-threads.status.update', $thread->public_id), ['status' => CommentThread::STATUS_OPEN])
        ->assertForbidden();
    expect($thread->fresh()->status)->toBe(CommentThread::STATUS_RESOLVED);
});

test('client emails can be switched off per canvas, which cancels reminders to people outside the workspace', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    bindCanvasUrlSafety(['example.com' => ['93.184.216.34']]);
    Mail::fake();

    $this->actingAs($owner)->getJson(route('canvases.settings-details.get', $canvas->public_id))->assertJsonPath('client_emails_enabled', true);
    $this->actingAs($owner)->postJson(route('canvases.settings-details.update', $canvas->public_id), [
        'title' => $canvas->title,
        'source_url' => 'https://example.com',
        'owner_id' => $owner->public_id,
        'notification_preference' => 'all',
        'client_emails_enabled' => false,
    ])->assertOk();
    expect(app(ClientEmailPreferences::class)->enabledFor($canvas->fresh()))->toBeFalse();

    $reminder = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);
    (new SendCanvasReminderJob($reminder))->handle();

    Mail::assertNothingSent();
    expect($reminder->fresh()->cancelled_at)->not->toBeNull();
});

test('a member without manage rights cannot change the client email setting', function () {
    [$workspace, $project, $canvas, $member] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);

    $this->actingAs($member)->postJson(route('canvases.settings-details.update', $canvas->public_id), [
        'title' => $canvas->title, 'source_url' => 'https://example.com', 'owner_id' => $member->public_id,
        'notification_preference' => 'all', 'client_emails_enabled' => false,
    ])->assertForbidden();
    expect(app(ClientEmailPreferences::class)->enabledFor($canvas->fresh()))->toBeTrue();
});

test('reminder emails carry a signed unsubscribe link; GET only confirms, POST opts out and stops later reminders', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    Mail::fake();

    $first = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'Client@Example.test', 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);
    (new SendCanvasReminderJob($first))->handle();

    $unsubscribeUrl = null;
    Mail::assertSent(CanvasFeedbackReminderMail::class, function (CanvasFeedbackReminderMail $mail) use (&$unsubscribeUrl) {
        $unsubscribeUrl = $mail->unsubscribeUrl;
        $headers = $mail->headers()->text;

        return str_contains((string) $headers['List-Unsubscribe'], (string) $mail->unsubscribeUrl)
            && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
    });
    expect($unsubscribeUrl)->not->toContain('client')->and($unsubscribeUrl)->toContain('signature=');

    // A tampered link is refused; GET (mail scanners) changes nothing.
    $this->get(str_replace('signature=', 'signature=x', $unsubscribeUrl))->assertForbidden();
    $this->get($unsubscribeUrl)->assertOk()->assertSee('Stop emails about this canvas?');
    expect(CanvasEmailOptOut::query()->count())->toBe(0);

    $this->post($unsubscribeUrl)->assertOk()->assertSee("You're unsubscribed", false);
    $this->post($unsubscribeUrl)->assertOk();
    expect(CanvasEmailOptOut::query()->count())->toBe(1)
        ->and(CanvasEmailOptOut::query()->sole()->email_hash)->toBe(hash('sha256', 'client@example.test'));

    $second = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);
    (new SendCanvasReminderJob($second))->handle();
    expect($second->fresh()->cancelled_at)->not->toBeNull();
    Mail::assertSentCount(1);
});

test('reminders to workspace members carry no unsubscribe link and ignore the client switch', function () {
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['settings' => [ClientEmailPreferences::SETTING => false]])->save();
    Notification::fake();

    $reminder = CanvasReminder::factory()->create(['canvas_id' => $canvas->id, 'email' => $member->email, 'send_at' => now()->subMinute(), 'created_by_user_id' => $owner->id]);
    (new SendCanvasReminderJob($reminder))->handle();

    expect($reminder->fresh()->sent_at)->not->toBeNull()->and($reminder->fresh()->cancelled_at)->toBeNull();
});
