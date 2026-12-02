<?php

namespace App\Http\Controllers;

use App\Domain\Activity\ActivityLabels;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasReviewDecision;
use App\Models\CanvasVersion;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $workspace = $this->currentWorkspace($request);

        return Inertia::render('activity', [
            'activities' => fn () => $workspace ? $this->activities($workspace, $request->user()) : [],
            'activityCount' => fn () => $workspace ? $workspace->activities()->count() : 0,
        ]);
    }

    private function currentWorkspace(Request $request): ?Workspace
    {
        $membership = $request->user()
            ?->workspaceMemberships()
            ->with('workspace')
            ->oldest('workspace_members.id')
            ->first();

        return $membership?->workspace;
    }

    /**
     * @return array<int, array{id: string, eventType: string, label: string, createdAt: string|null, actor: array{name: string, email: string|null}|null, context: array<string, string|null>|null, properties: array<string, mixed>}>
     */
    private function activities(Workspace $workspace, User $viewer): array
    {
        $activities = $workspace->activities()
            ->with(['actor:id,name,email', 'guestActor:id,display_name'])
            ->latest('created_at')
            // Over-fetch: rows the viewer may not see are dropped below, and the feed still shows 50.
            ->limit(200)
            ->get(['id', 'public_id', 'workspace_id', 'actor_user_id', 'guest_identity_id', 'event_type', 'subject_type', 'subject_id', 'properties', 'created_at']);

        // Security review 2026-12-02: the feed used to list every activity in the workspace, including
        // restricted projects and other people's "Only me" canvases. Each activity is resolved to the
        // canvas (or project) it concerns, deleted ones included, and kept only if the viewer can see it.
        $canvasIdBySubject = $this->canvasIdsBySubject($activities);
        $canvasPublicIds = $activities->pluck('properties.canvas_public_id')->filter()->unique();
        $allCanvases = Canvas::withTrashed()
            ->with(['project' => fn ($query) => $query->withTrashed()])
            ->where('workspace_id', $workspace->id)
            ->where(fn ($query) => $query->whereIn('id', collect($canvasIdBySubject)->flatten()->filter()->unique())
                ->orWhereIn('public_id', $canvasPublicIds))
            ->get();
        $canvasesById = $allCanvases->keyBy('id');
        $canvases = $allCanvases->keyBy('public_id');
        $projectIds = $activities->where('subject_type', (new Project)->getMorphClass())->pluck('subject_id')->unique();
        $projects = $projectIds->isNotEmpty()
            ? Project::withTrashed()->where('workspace_id', $workspace->id)->whereIn('id', $projectIds)->get()->keyBy('id')
            : collect();

        $activities = $activities->filter(function (Activity $activity) use ($canvases, $canvasesById, $canvasIdBySubject, $projects, $viewer): bool {
            if ($activity->subject_type === (new Project)->getMorphClass()) {
                $project = $projects->get($activity->subject_id);

                return $project !== null && $viewer->can('view', $project);
            }
            $publicId = $activity->properties['canvas_public_id'] ?? null;
            $canvas = $publicId !== null
                ? $canvases->get($publicId)
                : $canvasesById->get($canvasIdBySubject[$activity->subject_type][$activity->subject_id] ?? null);
            $concernsCanvas = $publicId !== null || array_key_exists((string) $activity->subject_type, $canvasIdBySubject);

            return $concernsCanvas ? ($canvas !== null && $viewer->can('view', $canvas)) : true;
        })->take(50)->values();

        return $activities->map(function (Activity $activity) use ($canvases): array {
            $canvasId = $activity->properties['canvas_public_id'] ?? null;
            $canvas = $canvasId ? $canvases->get($canvasId) : null;

            $context = null;
            if ($canvas) {
                $context = [
                    'canvas_title' => $canvas->title ?: parse_url($canvas->source_url, PHP_URL_HOST) ?: $canvas->source_url,
                    'project_name' => $canvas->project?->name,
                    'canvas_public_id' => $canvas->public_id,
                    'thread_public_id' => $activity->properties['thread_public_id'] ?? null,
                ];
            }

            $actor = $activity->actor
                ? ['name' => $activity->actor->name, 'email' => $activity->actor->email]
                : ($activity->guestActor
                    ? ['name' => $activity->guestActor->display_name, 'email' => null]
                    : null);

            return [
                'id' => $activity->public_id,
                'eventType' => $activity->event_type,
                'label' => $this->labelFor($activity->event_type),
                'createdAt' => $activity->created_at?->toISOString(),
                'actor' => $actor,
                'context' => $context,
                'properties' => $this->safeProperties($activity),
            ];
        })->all();
    }

    /**
     * The canvas id behind each activity subject, per subject type. Every subject type except projects
     * belongs to a canvas; a missing row (purged) maps to null, which hides the activity.
     *
     * @param  Collection<int, Activity>  $activities
     * @return array<string, array<int, int|null>>
     */
    private function canvasIdsBySubject($activities): array
    {
        $tables = [
            (new Canvas)->getMorphClass() => ['canvases', 'id'],
            (new CommentThread)->getMorphClass() => ['comment_threads', 'canvas_id'],
            (new CanvasVersion)->getMorphClass() => ['canvas_versions', 'canvas_id'],
            (new CanvasInvitation)->getMorphClass() => ['canvas_invitations', 'canvas_id'],
            (new CanvasReviewDecision)->getMorphClass() => ['canvas_review_decisions', 'canvas_id'],
        ];
        $map = [];
        foreach ($activities->groupBy('subject_type') as $type => $rows) {
            $ids = $rows->pluck('subject_id')->unique()->values();
            if (isset($tables[$type])) {
                [$table, $column] = $tables[$type];
                $found = DB::table($table)->whereIn('id', $ids)->pluck($column, 'id');
            } elseif ($type === (new Comment)->getMorphClass()) {
                $found = DB::table('comments')
                    ->join('comment_threads', 'comment_threads.id', '=', 'comments.comment_thread_id')
                    ->whereIn('comments.id', $ids)
                    ->pluck('comment_threads.canvas_id', 'comments.id');
            } else {
                continue;
            }
            $map[$type] = $ids->mapWithKeys(fn ($id) => [$id => $found[$id] ?? null])->all();
        }

        return $map;
    }

    private function labelFor(string $eventType): string
    {
        return ActivityLabels::for($eventType);
    }

    /**
     * @return array<string, mixed>
     */
    private function safeProperties(Activity $activity): array
    {
        $properties = $activity->properties ?? [];
        $allowedKeys = [
            'previous_status',
            'status',
            'previous_priority',
            'priority',
            'project_name',
            'previous_visibility',
            'visibility',
            'outcome',
            'invited_email',
            'role',
            'previous_feedback_deadline_at',
            'feedback_deadline_at',
            'reminder_count',
            'recipient_count',
            'schedule_count',
            'version_number',
        ];

        return collect($properties)
            ->only($allowedKeys)
            ->all();
    }
}
