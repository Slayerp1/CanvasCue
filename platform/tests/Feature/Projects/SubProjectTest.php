<?php

use App\Models\Project;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia as Assert;

function subProject($test, $user, $workspace, ?Project $parent, string $name = 'Child')
{
    return $test->actingAs($user)->post(route('workspaces.projects.store', $workspace->public_id), array_filter([
        'name' => $name,
        'parent_project_id' => $parent?->public_id,
    ]));
}

test('a sub-project is created under its parent and opens straight away', function () {
    [$workspace, $parent, , , $owner] = createCommentableCanvas();

    $response = subProject($this, $owner, $workspace, $parent, 'Landing pages');
    $child = Project::query()->where('name', 'Landing pages')->sole();

    $response->assertRedirect(route('projects.show', $child->public_id));
    expect($child->parent_project_id)->toBe($parent->id)
        ->and($child->visibility)->toBe($parent->visibility)
        ->and($child->depth())->toBe(2);

    $this->actingAs($owner)->get(route('projects.show', $child->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.ancestors.0.id', $parent->public_id)
            ->where('project.canCreateSubproject', true));
    $this->actingAs($owner)->get(route('projects.show', $parent->public_id))
        ->assertInertia(fn (Assert $page) => $page->where('project.children.0.id', $child->public_id));
    $this->actingAs($owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects', fn ($projects) => collect($projects)->firstWhere('id', $child->public_id)['parentId'] === $parent->public_id));
});

test('nesting stops at three levels', function () {
    [$workspace, $level1, , , $owner] = createCommentableCanvas();
    subProject($this, $owner, $workspace, $level1, 'Level 2');
    $level2 = Project::query()->where('name', 'Level 2')->sole();
    subProject($this, $owner, $workspace, $level2, 'Level 3')->assertSessionHasNoErrors();
    $level3 = Project::query()->where('name', 'Level 3')->sole();

    subProject($this, $owner, $workspace, $level3, 'Level 4')->assertSessionHasErrors('parent_project_id');
    expect(Project::query()->where('name', 'Level 4')->exists())->toBeFalse();
});

test('parents must be in the same workspace, active, and editable by the user', function () {
    [$workspace, $parent, , $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    [$otherWorkspace, $foreignParent, , , $otherOwner] = createCommentableCanvas();

    // Another workspace's project as parent: rejected (no cross-tenant nesting).
    subProject($this, $owner, $workspace, $foreignParent, 'Sneaky')->assertSessionHasErrors('parent_project_id');
    // Archived parent: rejected.
    $parent->forceFill(['archived_at' => now()])->save();
    subProject($this, $owner, $workspace, $parent, 'Archived child')->assertSessionHasErrors('parent_project_id');

    expect(Project::query()->whereIn('name', ['Sneaky', 'Archived child'])->count())->toBe(0);
});

test('restricted parents pass their members on to new sub-projects', function () {
    [$workspace, $parent, , $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $parent->forceFill(['visibility' => Project::VISIBILITY_RESTRICTED])->save();
    $parent->members()->sync([$owner->id, $member->id]);

    subProject($this, $owner, $workspace, $parent, 'Private child');
    $child = Project::query()->where('name', 'Private child')->sole();

    expect($child->visibility)->toBe(Project::VISIBILITY_RESTRICTED)
        ->and($child->members()->pluck('users.id')->sort()->values()->all())->toEqual(collect([$owner->id, $member->id])->sort()->values()->all());
});

test('the dashboard never lists restricted projects to members who are not on them', function () {
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $project->forceFill(['visibility' => Project::VISIBILITY_RESTRICTED, 'name' => 'Secret launch'])->save();
    $project->members()->sync([$owner->id]);

    $this->actingAs($member)->withSession(['active_workspace_id' => $workspace->id])->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects', fn ($projects) => collect($projects)->where('id', $project->public_id)->isEmpty()));
    $this->actingAs($owner)->withSession(['active_workspace_id' => $workspace->id])->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects', fn ($projects) => collect($projects)->where('id', $project->public_id)->isNotEmpty()));
});
