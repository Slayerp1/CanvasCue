<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ArchiveCanvas;
use App\Domain\Canvases\Actions\CreateWebsiteCanvas;
use App\Domain\Canvases\Actions\RestoreCanvas;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\StoreCanvasRequest;
use App\Models\Canvas;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CanvasController extends Controller
{
    public function show(Request $request, Canvas $canvas): Response
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $canvas->load([
            'project:id,public_id,name',
            'workspace:id,public_id,name',
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(10)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'created_at', 'started_at', 'finished_at']),
        ]);

        return Inertia::render('canvases/show', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'type' => $canvas->type,
                'status' => $canvas->status,
                'sourceUrl' => $canvas->source_url,
                'normalizedUrl' => $canvas->normalized_url,
                'archivedAt' => $canvas->archived_at?->toISOString(),
                'createdAt' => $canvas->created_at?->toISOString(),
                'project' => [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ],
                'workspace' => [
                    'id' => $canvas->workspace->public_id,
                    'name' => $canvas->workspace->name,
                ],
                'renderJobs' => $canvas->renderJobs->map(fn ($renderJob): array => [
                    'id' => $renderJob->public_id,
                    'type' => $renderJob->type,
                    'status' => $renderJob->status,
                    'targetUrl' => $renderJob->target_url,
                    'errorCode' => $renderJob->error_code,
                    'safeMessage' => $renderJob->safe_message,
                    'createdAt' => $renderJob->created_at?->toISOString(),
                    'startedAt' => $renderJob->started_at?->toISOString(),
                    'finishedAt' => $renderJob->finished_at?->toISOString(),
                ])->all(),
            ],
        ]);
    }

    public function review(Request $request, Canvas $canvas): Response
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $canvas->load([
            'project:id,public_id,name',
            'workspace:id,public_id,name',
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(1)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'result', 'created_at', 'started_at', 'finished_at']),
        ]);

        $latestRenderJob = $canvas->renderJobs->first();

        return Inertia::render('canvases/review', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'status' => $canvas->status,
                'sourceUrl' => $canvas->source_url,
                'normalizedUrl' => $canvas->normalized_url,
                'project' => [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ],
                'workspace' => [
                    'id' => $canvas->workspace->public_id,
                    'name' => $canvas->workspace->name,
                ],
                'review' => [
                    'mode' => 'browse',
                    'viewport' => 'desktop',
                    'target' => [
                        'strategy' => 'direct_iframe_pending',
                        'status' => $latestRenderJob?->status ?? 'not_checked',
                        'message' => $latestRenderJob?->safe_message,
                        'finalUrl' => $latestRenderJob?->result['final_url'] ?? null,
                    ],
                    'counts' => [
                        'totalThreads' => 0,
                        'active' => 0,
                        'inProgress' => 0,
                        'inReview' => 0,
                        'resolved' => 0,
                    ],
                    'viewportPresets' => [
                        ['id' => 'desktop', 'label' => 'Desktop', 'width' => 1440, 'height' => 900],
                        ['id' => 'tablet', 'label' => 'Tablet', 'width' => 768, 'height' => 1024],
                        ['id' => 'mobile', 'label' => 'Mobile', 'width' => 390, 'height' => 844],
                    ],
                ],
            ],
        ]);
    }

    public function store(
        StoreCanvasRequest $request,
        Project $project,
        WebsiteUrlSafety $websiteUrlSafety,
        CreateWebsiteCanvas $createWebsiteCanvas,
    ): RedirectResponse {
        try {
            $safeUrl = $websiteUrlSafety->validate($request->string('source_url')->toString());
        } catch (UnsafeWebsiteUrlException $exception) {
            throw ValidationException::withMessages([
                'source_url' => $this->messageForUnsafeUrl($exception->reason),
            ]);
        }

        $createWebsiteCanvas->handle($project, $request->user(), $safeUrl, $request->validated('title'));

        return to_route('dashboard')->with('status', 'canvas-created');
    }

    public function archive(Request $request, Canvas $canvas, ArchiveCanvas $archiveCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('archive', $canvas);

        $archiveCanvas->handle($canvas);

        return to_route('dashboard')->with('status', 'canvas-archived');
    }

    public function restore(Request $request, Canvas $canvas, RestoreCanvas $restoreCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('restore', $canvas);

        $restoreCanvas->handle($canvas);

        return to_route('dashboard')->with('status', 'canvas-restored');
    }

    private function messageForUnsafeUrl(string $reason): string
    {
        return match ($reason) {
            'empty_url' => 'Enter a website URL.',
            'invalid_url' => 'Enter a valid absolute website URL.',
            'unsupported_scheme' => 'Only HTTP and HTTPS website URLs are supported.',
            'credentials_not_allowed' => 'Website URLs cannot contain usernames or passwords.',
            'unsupported_port' => 'Only standard HTTP and HTTPS ports are supported.',
            'host_not_resolved' => 'The website host could not be resolved.',
            'blocked_ip_range' => 'This website resolves to a private or reserved network address.',
            default => 'This website URL is not safe to review.',
        };
    }
}
