<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Canvas;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $workspace = $this->currentWorkspace($request);

        return Inertia::render('activity', [
            'activities' => fn () => $workspace ? $this->activities($workspace) : [],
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
    private function activities(Workspace $workspace): array
    {
        $activities = $workspace->activities()
            ->with(['actor:id,name,email', 'guestActor:id,display_name'])
            ->latest('created_at')
            ->limit(50)
            ->get(['id', 'public_id', 'workspace_id', 'actor_user_id', 'guest_identity_id', 'event_type', 'properties', 'created_at']);

        $canvasPublicIds = $activities->pluck('properties.canvas_public_id')->filter()->unique();
        $canvases = $canvasPublicIds->isNotEmpty()
            ? Canvas::with('project:id,name')
                ->where('workspace_id', $workspace->id)
                ->whereIn('public_id', $canvasPublicIds)
                ->get(['id', 'public_id', 'project_id', 'title', 'source_url'])
                ->keyBy('public_id')
            : collect();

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

    private function labelFor(string $eventType): string
    {
        return match ($eventType) {
            'canvas.created' => 'Created a canvas',
            'canvas.archived' => 'Archived a canvas',
            'canvas.restored' => 'Restored a canvas',
            'canvas.deleted' => 'Deleted a canvas',
            'canvas.access_settings_changed' => 'Updated canvas access settings',
            'canvas.share_link_created' => 'Created a canvas share link',
            'canvas.share_link_revoked' => 'Revoked a canvas share link',
            'canvas.invitation_sent' => 'Sent a canvas invitation',
            'canvas.invitation_revoked' => 'Revoked a canvas invitation',
            'canvas.invitation_accepted' => 'Accepted a canvas invitation',
            'canvas.feedback_deadline_changed' => 'Changed the feedback deadline',
            'canvas.reminders_scheduled' => 'Scheduled canvas reminders',
            'canvas.reminder_deleted' => 'Deleted a scheduled reminder',
            'canvas.version_created' => 'Created a canvas version',
            'canvas.renamed' => 'Renamed a canvas',
            'canvas.owner_changed' => 'Changed the canvas owner',
            'canvas.source_changed' => 'Changed the canvas source',
            'canvas.moved' => 'Moved a canvas',
            'project.created' => 'Created a project',
            'project.updated' => 'Updated a project',
            'project.archived' => 'Archived a project',
            'project.restored' => 'Restored a project',
            'workspace.invitation_sent' => 'Sent a workspace invitation',
            'workspace.invitation_revoked' => 'Revoked a workspace invitation',
            'workspace_member_joined' => 'Joined the workspace',
            'comment_thread.created' => 'Created a comment thread',
            'comment.created' => 'Replied to a comment thread',
            'comment.updated' => 'Edited a comment',
            'comment.deleted' => 'Deleted a comment',
            'comment_thread.status_updated' => 'Updated thread status',
            'comment_thread.triage_updated' => 'Updated assignment or priority',
            'review.approved' => 'Approved the canvas review',
            'review.changes_requested' => 'Requested changes on the canvas review',
            'review.reopened' => 'Reopened the canvas review',
            default => 'Recorded activity',
        };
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
