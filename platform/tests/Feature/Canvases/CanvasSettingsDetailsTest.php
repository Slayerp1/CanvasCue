<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

function createSettingsVisibleCanvas(): array
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    $workspace->members()->create([
        'user_id' => $owner->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Website Redesign',
    ]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Homepage Review',
        'normalized_url' => 'https://example.com/',
        'guest_access_mode' => 'disabled',
        'guest_commenting_enabled' => false,
    ]);

    return [$workspace, $project, $canvas, $owner];
}

test('authorized user can get canvas settings details', function () {
    [$workspace, $project, $canvas, $owner] = createSettingsVisibleCanvas();

    $response = $this->actingAs($owner)
        ->get(route('canvases.settings-details.get', $canvas->public_id));

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'members',
        'owner_id',
        'notification_preference',
    ]);
});

test('authorized user can update canvas settings details', function () {
    [$workspace, $project, $canvas, $owner] = createSettingsVisibleCanvas();

    $response = $this->actingAs($owner)
        ->postJson(route('canvases.settings-details.update', $canvas->public_id), [
            'title' => 'Updated Homepage Review',
            'source_url' => 'https://example.com/updated',
            'owner_id' => $owner->public_id,
            'notification_preference' => 'replies',
        ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
    ]);

    $canvas->refresh();
    expect($canvas->title)->toBe('Updated Homepage Review');
    expect($canvas->normalized_url)->toBe('https://example.com/updated');
    expect($canvas->created_by_user_id)->toBe($owner->id);
});
