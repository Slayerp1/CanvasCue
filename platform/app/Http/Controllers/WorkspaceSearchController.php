<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class WorkspaceSearchController extends Controller
{
    public function __invoke(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        $query = $request->input('q', '');

        if (strlen($query) < 2) {
            return response()->json([
                'projects' => [],
                'canvases' => [],
                'comment_threads' => [],
            ]);
        }

        $projects = Project::query()
            ->where('workspace_id', $workspace->id)
            ->where('name', 'LIKE', "%{$query}%")
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn ($p) => [
                'type' => 'project',
                'id' => $p->public_id,
                'name' => $p->name,
                'url' => route('dashboard', ['project' => $p->public_id]),
            ]);

        $canvases = Canvas::query()
            ->where('workspace_id', $workspace->id)
            ->where('title', 'LIKE', "%{$query}%")
            ->orderBy('title')
            ->limit(5)
            ->get()
            ->map(fn ($c) => [
                'type' => 'canvas',
                'id' => $c->public_id,
                'title' => $c->title,
                'url' => route('canvases.show', $c->public_id),
            ]);

        $threads = CommentThread::query()
            ->where('workspace_id', $workspace->id)
            ->whereHas('comments', function ($q) use ($query) {
                $q->where('body', 'LIKE', "%{$query}%")
                    ->whereNull('deleted_at');
            })
            ->with(['canvas', 'comments' => fn ($q) => $q->orderBy('created_at')->limit(1)])
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get()
            ->map(fn ($t) => [
                'type' => 'thread',
                'id' => $t->public_id,
                'title' => $t->title ?? Str::limit($t->comments->first()?->body ?? 'Untitled', 50),
                'canvas_title' => $t->canvas->title,
                'url' => route('canvases.review', ['canvas' => $t->canvas->public_id, 'thread' => $t->public_id]),
            ]);

        return response()->json([
            'projects' => $projects,
            'canvases' => $canvases,
            'comment_threads' => $threads,
        ]);
    }
}
