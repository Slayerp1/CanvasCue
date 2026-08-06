<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ProjectCanvasesController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $project);

        $user = $request->user();

        $canvases = $project->canvases()
            ->withCount(['versions', 'commentThreads'])
            ->with('thumbnailAsset')
            ->latest()
            ->get([
                'id', 'public_id', 'project_id', 'title', 'normalized_url', 'status',
                'archived_at', 'created_at', 'thumbnail_asset_id', 'guest_access_mode',
                'guest_commenting_enabled', 'feedback_deadline_at',
            ])
            ->map(fn (Canvas $canvas) => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'normalizedUrl' => $canvas->normalized_url,
                'thumbnailUrl' => $canvas->thumbnailAsset
                    ? ($canvas->thumbnailAsset->disk === 'public'
                        ? "/storage/{$canvas->thumbnailAsset->path}"
                        : Storage::disk($canvas->thumbnailAsset->disk)->url($canvas->thumbnailAsset->path))
                    : null,
                'status' => $canvas->status,
                'versionsCount' => $canvas->versions_count ?? 1,
                'commentsCount' => $canvas->comment_threads_count ?? 0,
                'archivedAt' => $canvas->archived_at?->toISOString(),
                'createdAt' => $canvas->created_at?->toISOString(),
                'canArchive' => $user ? Gate::forUser($user)->allows('archive', $canvas) : false,
                'canRestore' => $user ? Gate::forUser($user)->allows('restore', $canvas) : false,
                'guestAccessMode' => $canvas->guest_access_mode,
                'guestCommentingEnabled' => $canvas->guest_commenting_enabled,
                'feedbackDeadlineAt' => $canvas->feedback_deadline_at?->toISOString(),
                'canUpdate' => $user ? Gate::forUser($user)->allows('update', $canvas) : false,
            ])
            ->all();

        return response()->json($canvases);
    }
}
