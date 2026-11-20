<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\CreateWebsiteCanvas;
use App\Domain\Canvases\Services\QuotaExceeded;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quick create: `/on?url=…` or `/on/<address>` (bookmarklet and typed links). The GET only shows a
 * confirmation, so a link on another site can never create canvases; creating is a CSRF-protected POST.
 * Canvases already made for the same address are offered first.
 */
class QuickCreateController extends Controller
{
    public function show(Request $request, WebsiteUrlSafety $urlSafety, ?string $target = null): Response
    {
        $raw = $this->requestedUrl($request, $target);
        $workspace = $this->workspace($request);
        $error = null;
        $normalized = null;

        try {
            $normalized = $urlSafety->validate($raw)->normalized;
        } catch (UnsafeWebsiteUrlException $exception) {
            $error = $exception->userMessage();
        }

        return Inertia::render('canvases/quick-create', [
            'requestedUrl' => mb_substr($raw, 0, 2048),
            'normalizedUrl' => $normalized,
            'error' => $error,
            'workspaceId' => $workspace?->public_id,
            'canCreate' => $workspace !== null && Gate::forUser($request->user())->allows('createGlobal', [Canvas::class, $workspace]),
            'existing' => $normalized !== null && $workspace !== null ? $this->existing($request, $workspace, $normalized) : [],
        ]);
    }

    public function store(Request $request, WebsiteUrlSafety $urlSafety, CreateWebsiteCanvas $createWebsiteCanvas): RedirectResponse
    {
        $validated = $request->validate([
            'source_url' => ['required', 'string', 'max:2048'],
            'title' => ['nullable', 'string', 'max:160'],
            'project_id' => ['nullable', 'string', 'max:26'],
        ]);
        $workspace = $this->workspace($request);
        abort_if($workspace === null, 403);

        $project = null;
        if (filled($validated['project_id'] ?? null)) {
            $project = Project::query()->where('workspace_id', $workspace->id)->where('public_id', $validated['project_id'])->first();
            if ($project === null || $project->archived_at !== null) {
                throw ValidationException::withMessages(['project_id' => 'Choose one of your active projects.']);
            }
            Gate::forUser($request->user())->authorize('create', [Canvas::class, $project]);
        } else {
            Gate::forUser($request->user())->authorize('createGlobal', [Canvas::class, $workspace]);
        }

        try {
            $safeUrl = $urlSafety->validate($this->withScheme(trim($validated['source_url'])));
        } catch (UnsafeWebsiteUrlException $exception) {
            throw ValidationException::withMessages(['source_url' => $exception->userMessage()]);
        }

        try {
            $canvas = $createWebsiteCanvas->handle($workspace, $request->user(), $safeUrl, $validated['title'] ?? null, $project);
        } catch (QuotaExceeded) {
            throw ValidationException::withMessages(['source_url' => 'This workspace has reached its canvas limit.']);
        }

        return redirect()->to(route('canvases.review', $canvas->public_id, false));
    }

    /** `?url=` wins; otherwise the path after /on/ plus its query string. Adds https:// to bare domains. */
    private function requestedUrl(Request $request, ?string $target): string
    {
        $raw = trim((string) $request->query('url', ''));
        if ($raw === '' && $target !== null) {
            $raw = $target;
            $query = $request->getQueryString();
            if ($query !== null && $query !== '') {
                $raw .= '?'.$query;
            }
        }

        return $this->withScheme($raw);
    }

    /** Some servers fold "https://" in a path into "https:/"; bare domains get https://. */
    private function withScheme(string $raw): string
    {
        $raw = (string) preg_replace('#^(https?):/+#i', '$1://', $raw);
        // Only "scheme://" counts as a scheme, so "example.com:443/x" is still a bare host with a port.
        if ($raw !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $raw)) {
            $raw = 'https://'.$raw;
        }

        return $raw;
    }

    /** Same rule as the rest of the app: the active workspace, else the first one joined. */
    private function workspace(Request $request): ?Workspace
    {
        $memberships = $request->user()->workspaceMemberships()->with('workspace');
        $activeId = $request->session()->get('active_workspace_id');
        $membership = $activeId
            ? (clone $memberships)->where('workspace_id', $activeId)->first()
            : null;
        $membership ??= $memberships->oldest('workspace_members.id')->first();

        return $membership?->workspace;
    }

    /** @return list<array{id: string, title: string, project: string|null, createdAt: string|null}> */
    private function existing(Request $request, Workspace $workspace, string $normalized): array
    {
        return Canvas::query()
            ->where('workspace_id', $workspace->id)
            ->where('normalized_url', $normalized)
            ->whereNull('archived_at')
            ->visibleTo($request->user())
            ->with('project:id,name,visibility,archived_at,workspace_id')
            ->latest()
            ->limit(10)
            ->get()
            ->filter(fn (Canvas $canvas): bool => Gate::forUser($request->user())->allows('view', $canvas))
            ->take(5)
            ->map(fn (Canvas $canvas): array => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'project' => $canvas->project?->name,
                'createdAt' => $canvas->created_at?->toISOString(),
            ])
            ->values()
            ->all();
    }
}
