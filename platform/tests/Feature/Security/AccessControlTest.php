<?php

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\RevokeCanvasInvitation;
use App\Domain\Canvases\Services\GuestReminderLink;
use App\Jobs\SendCanvasReminderJob;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasReminder;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Notifications\CanvasReviewReopenedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A member who created a canvas, a thread and a comment, in a project then restricted without them.
 *
 * @return array{workspace: mixed, project: Project, canvas: Canvas, thread: CommentThread, comment: Comment, author: User, owner: User}
 */
function excludedAuthor(): array
{
    [$workspace, $project, $canvas, $author, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['created_by_user_id' => $author->id])->save();
    $thread = CommentThread::factory()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'canvas_id' => $canvas->id, 'created_by_user_id' => $author->id]);
    $comment = Comment::factory()->create(['workspace_id' => $workspace->id, 'comment_thread_id' => $thread->id, 'author_user_id' => $author->id, 'body' => 'Mine']);

    $project->forceFill(['visibility' => Project::VISIBILITY_RESTRICTED])->save();
    $project->members()->sync([$owner->id]);

    return ['workspace' => $workspace, 'project' => $project->fresh(), 'canvas' => $canvas->fresh(), 'thread' => $thread, 'comment' => $comment, 'author' => $author, 'owner' => $owner];
}

test('a canvas author loses control once a restricted project excludes them', function () {
    $s = excludedAuthor();

    expect(Gate::forUser($s['author'])->allows('view', $s['canvas']))->toBeFalse()
        ->and(Gate::forUser($s['author'])->allows('update', $s['canvas']))->toBeFalse();

    // Moving the canvas out of the project (which would expose it workspace-wide) is refused.
    $this->actingAs($s['author'])
        ->patchJson(route('canvases.move', $s['canvas']->public_id), ['project_id' => null])
        ->assertForbidden();
    expect($s['canvas']->fresh()->project_id)->toBe($s['project']->id);
});

test('authors cannot edit their comments or threads after losing access', function () {
    $s = excludedAuthor();

    expect(Gate::forUser($s['author'])->allows('update', $s['comment']))->toBeFalse()
        ->and(Gate::forUser($s['author'])->allows('delete', $s['comment']))->toBeFalse()
        ->and(Gate::forUser($s['author'])->allows('update', $s['thread']))->toBeFalse();

    // Still allowed while they can see the canvas.
    $s['project']->members()->attach($s['author']->id);
    expect(Gate::forUser($s['author'])->allows('update', $s['comment']->fresh()))->toBeTrue();
});

test('the activity feed hides restricted projects and other people\'s private canvases', function () {
    $s = excludedAuthor();
    app(RecordActivity::class)->handle($s['workspace']->id, $s['owner'], $s['canvas'], 'canvas.created', ['canvas_title' => 'Restricted launch']);
    $private = Canvas::factory()->create(['workspace_id' => $s['workspace']->id, 'project_id' => null, 'created_by_user_id' => $s['owner']->id, 'is_private' => true, 'title' => 'Owner only']);
    app(RecordActivity::class)->handle($s['workspace']->id, $s['owner'], $private, 'canvas.created', ['canvas_title' => 'Owner only']);
    app(RecordActivity::class)->handle($s['workspace']->id, $s['owner'], $s['project'], 'project.updated', ['project_name' => 'Restricted']);

    $this->actingAs($s['author'])->get(route('activity'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('activities', []))
        ->assertDontSee('Restricted launch')
        ->assertDontSee('Owner only');

    $this->actingAs($s['owner'])->get(route('activity'))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 3));
});

test('a private canvas is never open to guests, even with a link left in place', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'is_private' => true])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'private-token'), 'created_by_user_id' => $owner->id]);

    $this->get('/guest/c/private-token')->assertNotFound();
});

test('a settings request that leaves out "private" cannot reopen a private canvas to guests', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['is_private' => true, 'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED])->save();

    $this->actingAs($owner)->post(route('canvases.settings.update', $canvas->public_id), [
        'guest_access_mode' => 'link',
        'guest_commenting_enabled' => true,
    ]);

    expect($canvas->fresh()->guest_access_mode)->toBe(Canvas::GUEST_ACCESS_DISABLED)
        ->and($canvas->fresh()->is_private)->toBeTrue();
});

test('test-fixture routes answer only on development hosts, whatever APP_ENV says', function () {
    $user = User::factory()->create();

    $this->post("http://app.example.com/_testing/login-user/{$user->public_id}")->assertNotFound();
    $this->assertGuest();

    $this->post("http://localhost/_testing/login-user/{$user->public_id}")->assertNoContent();
    $this->assertAuthenticatedAs($user);
});

test('project members can only be people in the workspace', function () {
    [$workspace, $project, , , $owner] = createCommentableCanvas();
    $outsider = createOutsider();

    $this->actingAs($owner)->patch(route('projects.update', $project->public_id), [
        'name' => $project->name,
        'visibility' => Project::VISIBILITY_RESTRICTED,
        'member_ids' => [$owner->public_id, $outsider->public_id],
    ])->assertSessionHasNoErrors();

    $members = $project->fresh()->members()->pluck('users.id')->all();
    expect($members)->toContain($owner->id)->not->toContain($outsider->id);
});

test('a revoked guest does not get a working link back through reminders or the nudge button', function () {
    Mail::fake();
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED, 'feedback_deadline_at' => now()->addDays(3)])->save();
    $invitation = CanvasInvitation::query()->create([
        'canvas_id' => $canvas->id, 'email' => 'Client@Example.test', 'token_hash' => hash('sha256', 'invite-token'),
        'invited_by_user_id' => $owner->id, 'expires_at' => now()->addDays(7),
    ]);
    $pending = CanvasReminder::query()->create([
        'canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now()->addDay(), 'created_by_user_id' => $owner->id,
    ]);

    app(RevokeCanvasInvitation::class)->handle($invitation, $owner);

    expect($pending->fresh()->cancelled_at)->not->toBeNull()
        ->and(app(GuestReminderLink::class)->forEmail($canvas, 'client@example.test', $owner))->toBeNull()
        ->and(CanvasInvitation::query()->where('canvas_id', $canvas->id)->whereNull('revoked_at')->count())->toBe(0);

    // A reminder created after the revoke (the nudge button sends one immediately) is cancelled, not mailed.
    $nudge = CanvasReminder::query()->create([
        'canvas_id' => $canvas->id, 'email' => 'client@example.test', 'send_at' => now(), 'created_by_user_id' => $owner->id,
    ]);
    (new SendCanvasReminderJob($nudge))->handle();

    expect($nudge->fresh()->cancelled_at)->not->toBeNull();
    Mail::assertNothingSent();
    $this->get('/guest/c/invite-token')->assertNotFound();
});

test('a name shaped like a link stays plain text in notification emails', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $attacker = User::factory()->create(['name' => '[Reset your password](https://evil.example/login)']);

    $html = (string) (new CanvasReviewReopenedNotification($canvas, $canvas->versions()->firstOrFail(), $attacker))
        ->toMail($owner)
        ->render();

    expect($html)->not->toContain('href="https://evil.example/login"')
        ->and($html)->toContain('Reset your password');
});

test('changing the password signs out other devices and old remember-me cookies', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create(['password' => Hash::make('old-password-123'), 'remember_token' => 'old-remember-token']);
    DB::table('sessions')->insert([
        'id' => 'other-device-session', 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'Phone',
        'payload' => base64_encode('x'), 'last_activity' => now()->getTimestamp(),
    ]);

    $this->actingAs($user)->put(route('password.update'), [
        'current_password' => 'old-password-123',
        'password' => 'New-password-456!',
        'password_confirmation' => 'New-password-456!',
    ])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'other-device-session')->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe('old-remember-token');
});
