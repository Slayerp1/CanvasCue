<?php

use App\Models\Activity;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

function createCanvasReminderSetup(string $role = WorkspaceMember::ROLE_OWNER): array
{
    $owner = User::factory()->create();
    $user = $role === WorkspaceMember::ROLE_OWNER ? $owner : User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    $workspace->members()->create([
        'user_id' => $owner->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    if ($user->isNot($owner)) {
        $workspace->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
    ]);

    return [$workspace, $project, $user, $canvas];
}

test('authorized workspace owner can create, list, and delete canvas reminders', function () {
    [$workspace, $project, $user, $canvas] = createCanvasReminderSetup();

    // 1. List reminders (empty initially)
    $response = $this
        ->actingAs($user)
        ->getJson(route('canvases.reminders.index', $canvas->public_id));

    $response->assertStatus(200)->assertJsonCount(0);

    // 2. Create reminders
    $sendAt = now()->addDays(2)->toIso8601String();
    $createResponse = $this
        ->actingAs($user)
        ->post(route('canvases.reminders.store', $canvas->public_id), [
            'emails' => ['john@example.com', 'doe@example.com'],
            'send_ats' => [$sendAt],
        ]);

    $createResponse->assertRedirect();
    $this->assertDatabaseCount('canvas_reminders', 2);
    $scheduledActivity = Activity::query()->where('event_type', 'canvas.reminders_scheduled')->sole();
    expect($scheduledActivity->properties)->toMatchArray([
        'reminder_count' => 2,
        'recipient_count' => 2,
        'schedule_count' => 1,
    ])->and(json_encode($scheduledActivity->properties))
        ->not->toContain('john@example.com')
        ->not->toContain('doe@example.com');

    // 3. List reminders (populated)
    $response = $this
        ->actingAs($user)
        ->getJson(route('canvases.reminders.index', $canvas->public_id));

    $response->assertStatus(200)->assertJsonCount(2);

    expect($response->json()[0]['id'])->not->toBe((string) $canvas->reminders()->oldest('id')->value('id'))
        ->and($response->json()[0]['canvas_id'])->toBe($canvas->public_id);

    $reminderId = $response->json()[0]['id'];

    // 4. Delete reminder
    $deleteResponse = $this
        ->actingAs($user)
        ->delete(route('canvases.reminders.destroy', $reminderId));

    $deleteResponse->assertRedirect();
    $this->assertDatabaseCount('canvas_reminders', 1);
    $deletedActivity = Activity::query()->where('event_type', 'canvas.reminder_deleted')->sole();
    expect($deletedActivity->properties['reminder_public_id'])->toBe($reminderId)
        ->and(json_encode($deletedActivity->properties))->not->toContain('john@example.com')
        ->not->toContain('doe@example.com');
});

test('outsider cannot view, create, or delete reminders in another workspace canvas', function () {
    [$workspace, $project, $user, $canvas] = createCanvasReminderSetup();
    $outsider = User::factory()->create();
    $outsiderWorkspace = Workspace::factory()->create(['owner_user_id' => $outsider->id]);
    $outsiderWorkspace->members()->create([
        'user_id' => $outsider->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    // Create a reminder first
    $reminder = $canvas->reminders()->create([
        'email' => 'test@example.com',
        'send_at' => now()->addDays(2),
        'created_by_user_id' => $user->id,
    ]);

    // Attempt list
    $this
        ->actingAs($outsider)
        ->withSession(['active_workspace_id' => $outsiderWorkspace->id])
        ->getJson(route('canvases.reminders.index', $canvas->public_id))
        ->assertStatus(403);

    // Attempt create
    $this
        ->actingAs($outsider)
        ->withSession(['active_workspace_id' => $outsiderWorkspace->id])
        ->post(route('canvases.reminders.store', $canvas->public_id), [
            'emails' => ['test@example.com'],
            'send_ats' => [now()->addDays(2)->toIso8601String()],
        ])
        ->assertStatus(403);

    // Attempt delete
    $this
        ->actingAs($outsider)
        ->withSession(['active_workspace_id' => $outsiderWorkspace->id])
        ->delete(route('canvases.reminders.destroy', $reminder->public_id))
        ->assertStatus(403);
});

test('reminders require valid future dates and correct format', function () {
    [$workspace, $project, $user, $canvas] = createCanvasReminderSetup();

    // Past date should fail validation
    $response = $this
        ->actingAs($user)
        ->from(route('projects.show', $project->public_id))
        ->post(route('canvases.reminders.store', $canvas->public_id), [
            'emails' => ['invalid-email'],
            'send_ats' => [now()->subDays(1)->toIso8601String()],
        ]);

    $response->assertRedirect(route('projects.show', $project->public_id));
    $response->assertSessionHasErrors(['emails.0', 'send_ats.0']);
    $this->assertDatabaseCount('canvas_reminders', 0);
});
