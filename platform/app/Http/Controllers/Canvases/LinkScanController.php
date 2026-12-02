<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Comments\Actions\CreateCommentThread;
use App\Http\Controllers\Controller;
use App\Jobs\ScanCanvasLinks;
use App\Models\Canvas;
use App\Models\LinkIssue;
use App\Models\LinkScan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Broken-link scanner for website canvases (workspace members only; never guests). */
class LinkScanController extends Controller
{
    public function show(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::authorize('view', $canvas);
        abort_unless($canvas->serverMayFetch(), 404);

        return response()->json($this->state($request, $canvas));
    }

    public function store(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::authorize('update', $canvas);
        abort_unless($canvas->serverMayFetch(), 404);

        $running = LinkScan::query()->where('canvas_id', $canvas->id)->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>', now()->subMinutes(20))->exists();
        if ($running) {
            return response()->json(['code' => 'scan_in_progress', 'message' => 'A scan is already running.'], 409);
        }

        $scan = LinkScan::query()->create([
            'workspace_id' => $canvas->workspace_id,
            'canvas_id' => $canvas->id,
            'requested_by_user_id' => $request->user()->id,
            'status' => 'queued',
        ]);
        // Keep only the latest few scans per canvas.
        LinkScan::query()->where('canvas_id', $canvas->id)->where('id', '<', $scan->id)
            ->whereNotIn('id', LinkScan::query()->where('canvas_id', $canvas->id)->where('id', '<', $scan->id)->latest('id')->limit(4)->pluck('id'))
            ->delete();

        ScanCanvasLinks::dispatch($scan->id);

        return response()->json($this->state($request, $canvas), 202);
    }

    /** Turn a broken link into a comment pinned to it, with the suggested replacement URL. */
    public function fix(Request $request, LinkIssue $linkIssue, CreateCommentThread $createCommentThread): JsonResponse
    {
        $canvas = $linkIssue->canvas;
        Gate::authorize('update', $canvas);
        abort_if($linkIssue->fixed_at !== null, 409, 'Already handled.');

        $data = $request->validate([
            'suggested_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $label = $linkIssue->text ? "“{$linkIssue->text}”" : 'This link';
        $problem = $linkIssue->status_code ? "returns HTTP {$linkIssue->status_code}" : 'cannot be reached ('.($linkIssue->error ?? 'error').')';
        $body = "Broken link: {$label} points to {$linkIssue->url}, which {$problem}.";
        if (! empty($data['suggested_url'])) {
            $body .= "\nSuggested fix: change it to {$data['suggested_url']}";
        }
        if (! empty($data['note'])) {
            $body .= "\n\n".trim($data['note']);
        }

        // The action commits and broadcasts the thread itself; the issue is marked handled afterwards.
        $thread = $createCommentThread->handle(
            canvas: $canvas,
            author: $request->user(),
            anchor: [
                'normalized' => ['x' => 0.5, 'y' => 0.5],
                'viewport' => ['width' => 1280, 'height' => 800],
                'route' => ['path' => $linkIssue->page_path],
                'selection' => $linkIssue->selector ? ['selector' => $linkIssue->selector, 'offset' => ['x' => 0.5, 'y' => 0.5], 'text' => $linkIssue->text] : null,
            ],
            body: $body,
            title: 'Broken link',
            labels: ['Broken link'],
        );
        $linkIssue->update(['comment_thread_id' => $thread->id, 'fixed_at' => now()]);

        return response()->json(['threadId' => $thread->public_id, ...$this->state($request, $canvas)]);
    }

    /** Hide an issue that is not really broken (for example, a site that blocks automated checks). */
    public function dismiss(Request $request, LinkIssue $linkIssue): JsonResponse
    {
        $canvas = $linkIssue->canvas;
        Gate::authorize('update', $canvas);
        $linkIssue->update(['fixed_at' => $linkIssue->fixed_at ?? now()]);

        return response()->json($this->state($request, $canvas));
    }

    /** @return array<string, mixed> */
    private function state(Request $request, Canvas $canvas): array
    {
        $latest = LinkScan::query()->where('canvas_id', $canvas->id)->latest('id')->first();
        $finished = LinkScan::query()->where('canvas_id', $canvas->id)->where('status', 'done')->latest('id')->first();
        $issues = $finished
            ? $finished->issues()->whereNull('fixed_at')->orderBy('page_path')->orderBy('id')->limit(200)->get()
            : collect();

        return [
            'canManage' => $request->user()->can('update', $canvas),
            'scan' => $latest ? [
                'id' => $latest->public_id,
                'status' => $latest->status,
                'error' => $latest->error,
                'pagesScanned' => $latest->pages_scanned,
                'linksChecked' => $latest->links_checked,
                'finishedAt' => $latest->finished_at?->toIso8601String(),
            ] : null,
            'lastCompletedAt' => $finished?->finished_at?->toIso8601String(),
            'issues' => $issues->map(fn (LinkIssue $issue): array => [
                'id' => $issue->public_id,
                'pagePath' => $issue->page_path,
                'url' => $issue->url,
                'text' => $issue->text,
                'selector' => $issue->selector,
                'statusCode' => $issue->status_code,
                'error' => $issue->error,
            ])->values(),
        ];
    }
}
