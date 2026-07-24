<?php

use App\Jobs\SendCanvasReminderJob;
use App\Mail\CanvasFeedbackReminderMail;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Mail;

test('it sends email and updates sent_at', function () {
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $project = Project::factory()->create(['workspace_id' => $workspace->id]);
    $canvas = Canvas::factory()->create(['project_id' => $project->id, 'created_by_user_id' => $user->id]);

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
               $mail->reminder->id === $reminder->id;
    });

    expect($reminder->fresh()->sent_at)->not->toBeNull();
});

test('it does not send if already sent', function () {
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $project = Project::factory()->create(['workspace_id' => $workspace->id]);
    $canvas = Canvas::factory()->create(['project_id' => $project->id, 'created_by_user_id' => $user->id]);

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
