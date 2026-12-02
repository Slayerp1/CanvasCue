<?php

use App\Models\Asset;
use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(fn () => Storage::fake('local'));

/** A file-backed asset in the workspace. */
function purgeAsset(int $workspaceId, string $folder): Asset
{
    $path = "workspaces/{$workspaceId}/{$folder}/".strtolower((string) Str::ulid()).'.png';
    Storage::disk('local')->put($path, 'bytes');

    return Asset::query()->create([
        'workspace_id' => $workspaceId, 'disk' => 'local', 'path' => $path,
        'original_name' => 'file.png', 'mime_type' => 'image/png', 'size_bytes' => 5,
    ]);
}

/** A canvas with a thread, a comment, a screenshot and an attachment. */
function purgeGraph(): array
{
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $screenshot = purgeAsset($workspace->id, 'comment-screenshots');
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id, 'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id, 'screenshot_asset_id' => $screenshot->id,
    ]);
    $comment = Comment::factory()->create(['workspace_id' => $workspace->id, 'comment_thread_id' => $thread->id, 'author_user_id' => $owner->id, 'body' => 'Live comment']);
    $attachment = purgeAsset($workspace->id, 'comment-attachments');
    CommentAttachment::query()->create(['workspace_id' => $workspace->id, 'comment_id' => $comment->id, 'asset_id' => $attachment->id]);

    return compact('workspace', 'project', 'canvas', 'thread', 'comment', 'screenshot', 'attachment');
}

test('a canvas deleted over 30 days ago is purged with its threads, and prune-storage removes its files', function () {
    $old = purgeGraph();
    $old['canvas']->delete();
    $this->travel(31)->days();

    $this->artisan('canvascue:purge-deleted')->assertSuccessful();

    expect(Canvas::withTrashed()->find($old['canvas']->id))->toBeNull()
        ->and(CommentThread::query()->find($old['thread']->id))->toBeNull()
        ->and(Comment::query()->find($old['comment']->id))->toBeNull()
        ->and(Project::query()->find($old['project']->id))->not->toBeNull();

    $this->artisan('canvascue:prune-storage --grace-hours=1')->assertSuccessful();

    expect(Asset::withTrashed()->find($old['screenshot']->id))->toBeNull()
        ->and(Asset::withTrashed()->find($old['attachment']->id))->toBeNull();
    Storage::disk('local')->assertMissing($old['screenshot']->path);
    Storage::disk('local')->assertMissing($old['attachment']->path);
});

test('recent deletions, live data and other workspaces are untouched', function () {
    $recent = purgeGraph();
    $recent['canvas']->delete();
    $live = purgeGraph();
    $this->travel(29)->days();

    $this->artisan('canvascue:purge-deleted')->assertSuccessful();
    $this->artisan('canvascue:prune-storage --grace-hours=1')->assertSuccessful();

    expect(Canvas::withTrashed()->find($recent['canvas']->id)?->trashed())->toBeTrue()
        ->and(CommentThread::query()->find($recent['thread']->id))->not->toBeNull()
        ->and(Canvas::query()->find($live['canvas']->id))->not->toBeNull()
        ->and(Comment::query()->find($live['comment']->id)->body)->toBe('Live comment');
    Storage::disk('local')->assertExists($recent['screenshot']->path);
    Storage::disk('local')->assertExists($live['attachment']->path);
});

test('deleted projects and workspaces are purged with everything in them', function () {
    $inProject = purgeGraph();
    $inProject['project']->delete();
    $inWorkspace = purgeGraph();
    $inWorkspace['workspace']->delete();
    $this->travel(31)->days();

    $this->artisan('canvascue:purge-deleted')->assertSuccessful();

    expect(Project::withTrashed()->find($inProject['project']->id))->toBeNull()
        ->and(Canvas::withTrashed()->find($inProject['canvas']->id))->toBeNull()
        ->and(Workspace::withTrashed()->find($inWorkspace['workspace']->id))->toBeNull()
        ->and(Canvas::withTrashed()->find($inWorkspace['canvas']->id))->toBeNull()
        ->and(Asset::withTrashed()->where('workspace_id', $inWorkspace['workspace']->id)->count())->toBe(0);
});

test('comments deleted over 30 days ago lose their text and attachments but keep their row', function () {
    $graph = purgeGraph();
    $graph['comment']->forceFill(['deleted_at' => now()])->save();
    $kept = Comment::factory()->create(['workspace_id' => $graph['workspace']->id, 'comment_thread_id' => $graph['thread']->id, 'author_user_id' => $graph['comment']->author_user_id, 'body' => 'Still here']);
    $this->travel(31)->days();

    $this->artisan('canvascue:purge-deleted')->assertSuccessful();

    expect(Comment::query()->find($graph['comment']->id)->body)->toBe('')
        ->and(CommentAttachment::query()->where('comment_id', $graph['comment']->id)->count())->toBe(0)
        ->and($kept->fresh()->body)->toBe('Still here');
});

test('a dry run changes nothing and the purge runs nightly before prune-storage', function () {
    $old = purgeGraph();
    $old['canvas']->delete();
    $this->travel(31)->days();

    $this->artisan('canvascue:purge-deleted --dry-run')
        ->expectsOutputToContain('Would purge (deleted more than 30 days ago): 0 workspace(s), 0 project(s), 1 canvas(es)')
        ->assertSuccessful();

    expect(Canvas::withTrashed()->find($old['canvas']->id))->not->toBeNull();

    $events = collect(app(Schedule::class)->events());
    $purge = $events->first(fn ($event) => str_contains((string) $event->command, 'canvascue:purge-deleted'));
    expect($purge?->expression)->toBe('0 3 * * *');
});
