<?php

use App\Jobs\SendCanvasReminderJob;
use App\Mail\CanvasFeedbackReminderMail;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Mail;

test('it sends email and updates sent_at', function () {
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $project = Project::factory()->create(['workspace_id' => $workspace->id]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $user->id,
        'status' => Canvas::STATUS_ACTIVE,
        'feedback_deadline_at' => now()->addDay(),
        // External recipients need guest access to open the reminder link.
        'guest_access_mode' => Canvas::GUEST_ACCESS_LINK,
    ]);

    $reminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'test@example.com',
        'sent_at' => null,
        'created_by_user_id' => $user->id,
    ]);

    $job = new SendCanvasReminderJob($reminder);
    $job->handle();

    Mail::assertSent(CanvasFeedbackReminderMail::class, function ($mail) use ($reminder) {
        return $mail->hasTo('test@example.com') &&
               $mail->reminder->id === $reminder->id &&
               str_contains((string) $mail->reviewUrl, '/guest/c/');
    });

    expect($reminder->fresh()->sent_at)->not->toBeNull();
});

test('it does not send if already sent', function () {
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $project = Project::factory()->create(['workspace_id' => $workspace->id]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $user->id,
        'status' => Canvas::STATUS_ACTIVE,
        'feedback_deadline_at' => now()->addDay(),
    ]);

    $reminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'test@example.com',
        'sent_at' => now(),
        'created_by_user_id' => $user->id,
    ]);

    $job = new SendCanvasReminderJob($reminder);
    $job->handle();

    Mail::assertNothingSent();
});
