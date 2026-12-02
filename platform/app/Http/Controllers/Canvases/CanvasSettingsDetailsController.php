<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\UpdateCanvasDetails;
use App\Domain\Canvases\Services\ClientEmailPreferences;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasUserNotification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CanvasSettingsDetailsController extends Controller
{
    public function getDetails(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $canvas->loadMissing('workspace.members.user');

        $members = $canvas->workspace->members->map(fn ($member) => [
            'id' => $member->user->public_id,
            'name' => $member->user->name,
            'email' => $member->user->email,
            'role' => $member->role,
            'avatar' => $member->user->avatar,
        ]);

        $notificationSetting = CanvasUserNotification::where('canvas_id', $canvas->id)
            ->where('user_id', $request->user()->id)
            ->first();

        return response()->json([
            'members' => $members,
            'owner_id' => $canvas->creator?->public_id,
            'notification_preference' => $notificationSetting?->notification_preference ?? 'all',
            'client_emails_enabled' => app(ClientEmailPreferences::class)->enabledFor($canvas),
            'can_manage' => Gate::forUser($request->user())->allows('update', $canvas),
        ]);
    }

    public function update(
        Request $request,
        Canvas $canvas,
        WebsiteUrlSafety $websiteUrlSafety,
        UpdateCanvasDetails $updateCanvasDetails,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            // Image/PDF canvases have no website URL to change.
            'source_url' => [$canvas->serverMayFetch() ? 'required' : 'nullable', 'string'],
            'owner_id' => ['required', 'string', 'exists:users,public_id'],
            'notification_preference' => ['required', 'string', 'in:all,replies'],
            'client_emails_enabled' => ['sometimes', 'boolean'],
        ]);

        // Validate URL Safety
        $safeUrl = null;
        if ($canvas->serverMayFetch()) {
            try {
                $safeUrl = $websiteUrlSafety->validate($validated['source_url']);
            } catch (UnsafeWebsiteUrlException $exception) {
                throw ValidationException::withMessages([
                    'source_url' => 'This website URL is not safe to review.',
                ]);
            }
        }

        // Find Owner User
        $owner = User::where('public_id', $validated['owner_id'])->firstOrFail();

        // Check if owner is a member of the workspace
        if (! $canvas->workspace->hasMember($owner)) {
            throw ValidationException::withMessages([
                'owner_id' => 'The selected owner must be a member of the workspace.',
            ]);
        }

        $updateCanvasDetails->handle(
            $canvas,
            $request->user(),
            $owner,
            $validated['title'],
            $safeUrl,
            $validated['notification_preference'],
            array_key_exists('client_emails_enabled', $validated) ? (bool) $validated['client_emails_enabled'] : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Canvas settings successfully saved.',
        ]);
    }
}
