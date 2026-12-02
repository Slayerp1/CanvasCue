<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\BulkUpdateCanvases;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\BulkUpdateCanvasesRequest;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CanvasBulkController extends Controller
{
    public function __invoke(BulkUpdateCanvasesRequest $request, Workspace $workspace, BulkUpdateCanvases $bulkUpdate): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $workspace);

        $action = (string) $request->validated('action');
        $project = null;

        if ($action === 'move' && filled($request->validated('project_id'))) {
            $project = Project::query()
                ->where('workspace_id', $workspace->id)
                ->where('public_id', $request->validated('project_id'))
                ->first();

            if ($project === null || ! Gate::forUser($request->user())->allows('view', $project)) {
                return response()->json(['code' => 'project_not_found', 'message' => 'That project could not be found.'], 404);
            }
            if ($project->archived_at !== null) {
                return response()->json(['code' => 'project_archived', 'message' => 'Canvases cannot be moved into an archived project.'], 422);
            }
        }

        $result = $bulkUpdate->handle($workspace, $request->user(), $request->validated('canvas_ids'), $action, $project);

        return response()->json($result + ['message' => $this->message($action, $result)]);
    }

    /** @param  array{updated: int, skipped: int, notAllowed: int}  $result */
    private function message(string $action, array $result): string
    {
        $verb = ['move' => 'moved', 'archive' => 'archived', 'restore' => 'unarchived', 'delete' => 'deleted'][$action];
        $message = $result['updated'].' '.($result['updated'] === 1 ? 'canvas' : 'canvases').' '.$verb.'.';

        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' skipped (no permission or not found).';
        }

        return $message;
    }
}
