<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceLabel;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

function seedGuestReviewPrivacyState(string $projectVisibility = Project::VISIBILITY_WORKSPACE): array
{
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $project->forceFill(['visibility' => $projectVisibility])->save();
    $canvas->forceFill([
        'guest_access_mode' => Canvas::GUEST_ACCESS_LINK,
        'guest_commenting_enabled' => true,
    ])->save();

    $reviewer = User::factory()->create([
        'name' => 'Internal Reviewer',
        'email' => 'private.alias@canvascue.test',
    ]);
    $workspace->members()->create([
        'user_id' => $reviewer->id,
        'role' => 'member',
        'joined_at' => now(),
    ]);
    WorkspaceLabel::query()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Internal Roadmap',
        'color' => '#112233',
    ]);

    $publicThread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'canvas_id' => $canvas->id,
        'canvas_version_id' => $canvas->versions()->firstOrFail()->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Guest-visible feedback',
        'visibility' => CommentThread::VISIBILITY_PUBLIC,
    ]);
    Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $publicThread->id,
        'author_user_id' => $owner->id,
        'body' => 'Visible customer discussion.',
        'visibility' => Comment::VISIBILITY_PUBLIC,
    ]);
    Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $publicThread->id,
        'author_user_id' => $reviewer->id,
        'body' => 'Internal reply must remain hidden.',
        'visibility' => Comment::VISIBILITY_TEAM,
    ]);

    $teamThread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'canvas_id' => $canvas->id,
        'canvas_version_id' => $canvas->versions()->firstOrFail()->id,
        'created_by_user_id' => $reviewer->id,
        'assigned_to_user_id' => $reviewer->id,
        'title' => 'Internal launch plan',
        'visibility' => CommentThread::VISIBILITY_TEAM,
    ]);
    Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $teamThread->id,
        'author_user_id' => $reviewer->id,
        'body' => 'Internal thread body must remain hidden.',
        'visibility' => Comment::VISIBILITY_TEAM,
    ]);

    return compact('workspace', 'project', 'canvas', 'owner', 'reviewer', 'publicThread', 'teamThread');
}

function assertGuestSafeReviewResponse(TestResponse $response, CommentThread $publicThread): void
{
    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('canvases/review')
            ->where('isGuest', true)
            ->where('canvas.review.counts.totalThreads', 1)
            ->where('canvas.review.highlightedThreadId', null)
            ->has('canvas.review.threads', 1)
            ->where('canvas.review.threads.0.id', $publicThread->public_id)
            ->where('canvas.review.threads.0.assignee', null)
            ->has('canvas.review.threads.0.comments', 1)
            ->where('canvas.review.threads.0.comments.0.body', 'Visible customer discussion.')
            ->where('canvas.review.assignees', [])
            ->where('canvas.review.availableLabels', [])
            ->where('canvas.review.mentionSuggestions', []));

    $response
        ->assertDontSee('Internal reply must remain hidden.')
        ->assertDontSee('Internal thread body must remain hidden.')
        ->assertDontSee('Internal launch plan')
        ->assertDontSee('private.alias')
        ->assertDontSee('Internal Roadmap');
}

test('share-token guests receive only public discussion without reviewer directory metadata', function () {
    $state = seedGuestReviewPrivacyState();
    $token = 'guest-review-privacy-token';

    CanvasShareLink::query()->create([
        'canvas_id' => $state['canvas']->id,
        'token_hash' => hash('sha256', $token),
        'created_by_user_id' => $state['owner']->id,
    ]);

    assertGuestSafeReviewResponse(
        $this->get(route('guest.canvases.show', $token).'?thread='.$state['teamThread']->public_id),
        $state['publicThread'],
    );
});

test('anonymous public-project viewers receive the same guest-safe review payload', function () {
    $state = seedGuestReviewPrivacyState(Project::VISIBILITY_PUBLIC);

    assertGuestSafeReviewResponse(
        $this->get(route('canvases.review', $state['canvas']->public_id)),
        $state['publicThread'],
    );
});

test('authenticated outsiders remain guest-scoped on public projects', function () {
    $state = seedGuestReviewPrivacyState(Project::VISIBILITY_PUBLIC);

    assertGuestSafeReviewResponse(
        $this
            ->actingAs(createOutsider())
            ->get(route('canvases.review', $state['canvas']->public_id)),
        $state['publicThread'],
    );
});

test('authorized workspace members retain the complete team review payload', function () {
    $state = seedGuestReviewPrivacyState();

    $this
        ->actingAs($state['owner'])
        ->get(route('canvases.review', $state['canvas']->public_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isGuest', false)
            ->where('canvas.review.counts.totalThreads', 2)
            ->has('canvas.review.threads', 2)
            ->has('canvas.review.assignees', 2)
            ->has('canvas.review.mentionSuggestions', 2));
});
