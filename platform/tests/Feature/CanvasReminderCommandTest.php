<?php

use App\Jobs\SendCanvasReminderJob;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

test('it dispatches jobs for due reminders', function () {
    Queue::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $project = Project::factory()->create(['workspace_id' => $workspace->id]);
    $canvas = Canvas::factory()->create(['project_id' => $project->id, 'created_by_user_id' => $user->id]);

    $dueReminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'due@example.com',
        'send_at' => now()->subMinute(),
        'sent_at' => null,
        'created_by_user_id' => $user->id,
    ]);

    $futureReminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'future@example.com',
        'send_at' => now()->addHour(),
        'sent_at' => null,
        'created_by_user_id' => $user->id,
    ]);

    $sentReminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'sent@example.com',
        'send_at' => now()->subMinute(),
        'sent_at' => now(),
        'created_by_user_id' => $user->id,
    ]);

    $this->artisan('canvas:send-reminders')
        ->assertSuccessful();

    Queue::assertPushed(SendCanvasReminderJob::class, function ($job) use ($dueReminder) {
        return $job->reminder->id === $dueReminder->id;
    });

    Queue::assertNotPushed(SendCanvasReminderJob::class, function ($job) use ($futureReminder, $sentReminder) {
        return in_array($job->reminder->id, [$futureReminder->id, $sentReminder->id]);
    });
});
