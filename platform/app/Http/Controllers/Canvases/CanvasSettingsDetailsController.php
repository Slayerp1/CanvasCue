<?php

namespace App\Http\Controllers\Canvases;

use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasUserNotification;
use App\Models\User;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CanvasSettingsDetailsController extends Controller
{
    public function getDetails(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $canvas->loadMissing('project.workspace.members.user');
        
        $members = $canvas->project->workspace->members->map(fn ($member) => [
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
        ]);
    }

    public function update(Request $request, Canvas $canvas, WebsiteUrlSafety $websiteUrlSafety): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'source_url' => ['required', 'string'],
            'owner_id' => ['required', 'string', 'exists:users,public_id'],
            'notification_preference' => ['required', 'string', 'in:all,replies'],
        ]);

        // Validate URL Safety
        try {
            $safeUrl = $websiteUrlSafety->validate($validated['source_url']);
        } catch (UnsafeWebsiteUrlException $exception) {
            throw ValidationException::withMessages([
                'source_url' => 'This website URL is not safe to review.',
            ]);
        }

        // Find Owner User
        $owner = User::where('public_id', $validated['owner_id'])->firstOrFail();

        // Check if owner is a member of the workspace
        if (!$canvas->workspace->hasMember($owner)) {
            throw ValidationException::withMessages([
                'owner_id' => 'The selected owner must be a member of the workspace.',
            ]);
        }

        // Update Canvas Details
        $canvas->update([
            'title' => $validated['title'],
            'source_url' => $safeUrl,
            'normalized_url' => $safeUrl,
            'created_by_user_id' => $owner->id,
        ]);

        // Update User Notification settings for the acting user on this canvas
        CanvasUserNotification::updateOrCreate(
            ['canvas_id' => $canvas->id, 'user_id' => $request->user()->id],
            ['notification_preference' => $validated['notification_preference']]
        );

        return response()->json([
            'success' => true,
            'message' => 'Canvas settings successfully saved.',
        ]);
    }
}
