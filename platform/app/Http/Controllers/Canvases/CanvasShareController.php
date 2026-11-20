<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\GenerateCanvasShareLink;
use App\Domain\Canvases\Actions\InviteGuestToCanvas;
use App\Domain\Canvases\Actions\RevokeCanvasInvitation;
use App\Domain\Canvases\Actions\RevokeCanvasShareLink;
use App\Domain\Canvases\Actions\UpdateCanvasAccessSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\InviteGuestRequest;
use App\Http\Requests\Canvases\UpdateCanvasAccessSettingsRequest;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CanvasShareController extends Controller
{
    public function updateSettings(
        UpdateCanvasAccessSettingsRequest $request,
        Canvas $canvas,
        UpdateCanvasAccessSettings $action
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $action->handle(
            canvas: $canvas,
            actor: $request->user(),
            guestAccessMode: $request->validated('guest_access_mode'),
            guestCommentingEnabled: $request->validated('guest_commenting_enabled'),
            password: $request->validated('password'),
            feedbackDeadlineAt: $request->validated('feedback_deadline_at') ? new \DateTimeImmutable($request->validated('feedback_deadline_at')) : null,
            private: $request->has('private') ? $request->boolean('private') : null,
        );

        if ($request->input('reminders_updated')) {
            return back()->with('success', 'Successfully updated automated reminders.');
        }

        if ($request->has('feedback_deadline_at')) {
            if ($request->input('feedback_deadline_at')) {
                $tzName = $request->input('timezone_name', 'India Standard Time');
                $tzIdentifier = $request->input('timezone_identifier', 'UTC');
                $dateObj = new \DateTime($request->input('feedback_deadline_at'));
                try {
                    $dateObj->setTimezone(new \DateTimeZone($tzIdentifier));
                } catch (\Exception $e) {
                    // Fallback to default
                }
                // Format matching "Friday, July 24th 2026, at 9:57pm, India Standard Time"
                $formatted = $dateObj->format('l, F jS Y, \a\t g:ia').', '.$tzName;

                return back()->with('success', 'Successfully set commenting to be paused on '.$formatted.'.');
            } else {
                return back()->with('success', 'Successfully removed comment feedback deadline.');
            }
        }

        return back()->with('success', 'Successfully updated project.');
    }

    public function generateLink(
        Request $request,
        Canvas $canvas,
        GenerateCanvasShareLink $action
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $expiresAt = $request->input('expires_in_days') ? now()->addDays((int) $request->input('expires_in_days')) : null;

        $action->handle($canvas, $request->user(), $expiresAt);

        return back()->with('status', 'share-link-generated');
    }

    /**
     * The guest link for "Anyone with the link" canvases, reused across copies. JSON for the share dialog.
     */
    public function currentLink(Request $request, Canvas $canvas, GenerateCanvasShareLink $action): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        if ($canvas->guest_access_mode !== Canvas::GUEST_ACCESS_LINK) {
            return response()->json([
                'code' => 'share_link_unavailable',
                'message' => 'Set access to "Anyone with the link" to share a guest link.',
            ], 422);
        }

        $token = DB::transaction(function () use ($canvas, $request, $action): string {
            Canvas::query()->whereKey($canvas->id)->lockForUpdate()->first();

            return $action->current($canvas, $request->user());
        });

        return response()->json(['url' => route('guest.canvases.show', $token)])->header('Cache-Control', 'no-store');
    }

    public function revokeLink(
        Request $request,
        CanvasShareLink $link,
        RevokeCanvasShareLink $action
    ): RedirectResponse {
        $link->loadMissing('canvas');
        Gate::forUser($request->user())->authorize('update', $link->canvas);

        $action->handle($link, $request->user());

        return back()->with('status', 'share-link-revoked');
    }

    public function inviteGuest(
        InviteGuestRequest $request,
        Canvas $canvas,
        InviteGuestToCanvas $action
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $expiresAt = $request->validated('expires_in_days') ? now()->addDays((int) $request->validated('expires_in_days')) : now()->addDays(7);

        $action->handle(
            canvas: $canvas,
            inviter: $request->user(),
            email: $request->validated('email'),
            message: $request->validated('message'),
            expiresAt: $expiresAt
        );

        return back()->with('status', 'guest-invited');
    }

    public function revokeInvitation(
        Request $request,
        CanvasInvitation $invitation,
        RevokeCanvasInvitation $action
    ): RedirectResponse {
        $invitation->loadMissing('canvas');
        Gate::forUser($request->user())->authorize('update', $invitation->canvas);

        $action->handle($invitation, $request->user());

        return back()->with('status', 'invitation-revoked');
    }
}
