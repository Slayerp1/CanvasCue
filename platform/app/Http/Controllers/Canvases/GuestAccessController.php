<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasShareLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GuestAccessController extends Controller
{
    public function show(Request $request, string $token, BuildReviewSurfaceState $buildReviewSurfaceState): Response|RedirectResponse
    {
        $canvas = $this->resolveCanvasFromToken($token);

        if (! $canvas) {
            abort(404, 'Invalid or expired share link.');
        }

        if ($canvas->password_hash && ! $request->session()->has('unlocked_canvas_'.$canvas->id)) {
            return Inertia::render('guest/unlock', [
                'token' => $token,
                'title' => $canvas->title,
            ]);
        }

        $canvas->load([
            'project:id,public_id,workspace_id,name',
            'workspace:id,public_id,name',
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(1)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'result', 'created_at', 'started_at', 'finished_at']),
        ]);

        $latestRenderJob = $canvas->renderJobs->first();

        // Create a fake guest user for the review state if they identified
        $guestName = $request->session()->get('guest_name_'.$canvas->id);

        $review = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: $latestRenderJob,
            threadFilter: (string) $request->query('thread_filter', 'all'),
            highlightedThreadId: $request->query('thread') !== null ? (string) $request->query('thread') : null,
            threadSort: (string) $request->query('thread_sort', 'latest'),
            viewer: null, // Viewer is null for guests right now, or we can adapt BuildReviewSurfaceState
        );

        $review['capabilities'] = [
            'refreshFixtureIframe' => false,
            'refreshPublicIframe' => false,
        ];

        $review['guest'] = [
            'name' => $guestName,
            'canComment' => $canvas->guest_commenting_enabled && $canvas->status !== Canvas::STATUS_REVIEW_FINISHED,
        ];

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
                'review' => $review,
            ],
            'isGuest' => true,
            'guestToken' => $token,
        ]);
    }

    public function unlock(Request $request, string $token): RedirectResponse
    {
        $canvas = $this->resolveCanvasFromToken($token);

        if (! $canvas) {
            abort(404, 'Invalid or expired share link.');
        }

        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($request->input('password'), $canvas->password_hash)) {
            throw ValidationException::withMessages([
                'password' => 'Incorrect password.',
            ]);
        }

        $request->session()->put('unlocked_canvas_'.$canvas->id, true);

        return redirect()->route('guest.canvases.show', ['token' => $token]);
    }

    public function identify(Request $request, string $token): RedirectResponse
    {
        $canvas = $this->resolveCanvasFromToken($token);

        if (! $canvas) {
            abort(404, 'Invalid or expired share link.');
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $request->session()->put('guest_name_'.$canvas->id, $request->input('name'));

        return back();
    }

    private function resolveCanvasFromToken(string $token): ?Canvas
    {
        $hash = hash('sha256', $token);

        $link = CanvasShareLink::where('token_hash', $hash)
            ->whereNull('revoked_at')
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->first();

        if ($link) {
            $canvas = Canvas::find($link->canvas_id);
            if ($canvas && $canvas->guest_access_mode === Canvas::GUEST_ACCESS_LINK) {
                return $canvas;
            }
        }

        $invitation = CanvasInvitation::where('token_hash', $hash)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($invitation) {
            $canvas = Canvas::find($invitation->canvas_id);
            if ($canvas && $canvas->guest_access_mode === Canvas::GUEST_ACCESS_INVITED) {
                return $canvas;
            }
        }

        return null;
    }
}
