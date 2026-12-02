<?php

namespace App\Http\Controllers\Canvases;

use App\Http\Controllers\Controller;
use App\Jobs\SendWebhook;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\Webhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * "Send to webhook" in the review sidebar: posts the selected comments to one of the workspace's
 * webhooks as a `comments.exported` event (signed, retried and logged like every delivery).
 * Any workspace member who can view the canvas may send; only owners and admins configure webhooks.
 */
class SendToWebhookController extends Controller
{
    /** Active webhooks of the canvas's workspace, by host only: the full URL can hold a secret. */
    public function index(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        return response()->json([
            'webhooks' => Webhook::query()
                ->where('workspace_id', $canvas->workspace_id)
                ->where('active', true)
                ->latest()
                ->get()
                ->map(fn (Webhook $webhook): array => [
                    'id' => $webhook->public_id,
                    'host' => (string) parse_url($webhook->url, PHP_URL_HOST),
                    'includesTeamOnly' => $webhook->include_team_only,
                ])->all(),
        ]);
    }

    public function store(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $validated = $request->validate([
            'webhook_id' => ['required', 'string', 'max:26'],
            'thread_ids' => ['required', 'array', 'min:1', 'max:100'],
            'thread_ids.*' => ['required', 'string', 'max:26'],
        ]);

        $webhook = Webhook::query()
            ->where('workspace_id', $canvas->workspace_id)
            ->where('public_id', $validated['webhook_id'])
            ->where('active', true)
            ->first();
        if ($webhook === null) {
            return response()->json(['code' => 'webhook_not_found', 'message' => 'That webhook is not available. Ask an admin to check Settings → Integrations.'], 404);
        }

        $threads = CommentThread::query()
            ->where('canvas_id', $canvas->id)
            ->whereIn('public_id', array_values(array_unique($validated['thread_ids'])))
            ->when(! $webhook->include_team_only, fn ($query) => $query->where('visibility', '!=', CommentThread::VISIBILITY_TEAM))
            ->pluck('id');
        if ($threads->isEmpty()) {
            return response()->json(['code' => 'nothing_to_send', 'message' => 'None of the selected comments can be sent to this webhook (team-only comments need a webhook that includes them).'], 422);
        }

        SendWebhook::dispatch($webhook->id, Webhook::MANUAL_EVENT, null, null, true, [
            'canvas_id' => $canvas->id,
            'thread_ids' => $threads->all(),
            'actor' => $request->user()->name,
        ]);

        $sent = $threads->count();
        $skipped = count(array_unique($validated['thread_ids'])) - $sent;

        return response()->json([
            'sent' => $sent,
            'skipped' => $skipped,
            'message' => "Sent {$sent} ".($sent === 1 ? 'comment' : 'comments').' to '.parse_url($webhook->url, PHP_URL_HOST).'.'
                .($skipped > 0 ? " {$skipped} skipped (team-only or not found)." : ''),
        ], 202);
    }
}
