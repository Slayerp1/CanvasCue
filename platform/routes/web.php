<?php

use App\Domain\Comments\Actions\CreateCommentThread;
use App\Domain\Projects\Actions\UpdateProject;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Api\ProjectCanvasesController;
use App\Http\Controllers\Canvases\AssetCanvasController;
use App\Http\Controllers\Canvases\CanvasBulkController;
use App\Http\Controllers\Canvases\CanvasController;
use App\Http\Controllers\Canvases\CanvasImageController;
use App\Http\Controllers\Canvases\CanvasReminderController;
use App\Http\Controllers\Canvases\CanvasSettingsDetailsController;
use App\Http\Controllers\Canvases\CanvasShareController;
use App\Http\Controllers\Canvases\CanvasShortLinkController;
use App\Http\Controllers\Canvases\CanvasUnsubscribeController;
use App\Http\Controllers\Canvases\CanvasVersionController;
use App\Http\Controllers\Canvases\ExportController;
use App\Http\Controllers\Canvases\GuestAccessController;
use App\Http\Controllers\Canvases\LinkScanController;
use App\Http\Controllers\Canvases\QuickCreateController;
use App\Http\Controllers\Canvases\ResourceProxyController;
use App\Http\Controllers\Canvases\SendToWebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Workspaces\AcceptWorkspaceInvitationController;
use App\Http\Controllers\Workspaces\CreateWorkspaceController;
use App\Http\Controllers\Workspaces\WorkspaceController;
use App\Http\Controllers\Workspaces\WorkspaceInvitationController;
use App\Http\Controllers\Workspaces\WorkspaceSwitchController;
use App\Http\Controllers\WorkspaceSearchController;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::get('_proxy/resource', [ResourceProxyController::class, 'show'])
    ->middleware(['signed', 'throttle:120,1'])
    ->name('proxy.resource');

Route::middleware(['auth'])->group(function () {
    Route::get('workspaces/onboarding', function () {
        return Inertia::render('workspaces/onboarding');
    })->name('workspaces.onboarding');

    Route::post('workspaces', [CreateWorkspaceController::class, 'store'])->name('workspaces.store');
    Route::put('workspaces/{workspace:public_id}', [WorkspaceController::class, 'update'])->name('workspaces.update');
    Route::delete('workspaces/{workspace:public_id}', [WorkspaceController::class, 'destroy'])->name('workspaces.destroy');
    Route::post('workspaces/{workspace:public_id}/switch', WorkspaceSwitchController::class)->name('workspaces.switch');

    Route::middleware(['active_workspace'])->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('activity', ActivityController::class)->name('activity');
        Route::get('notifications', [NotificationsController::class, 'index'])->name('notifications.index');
        Route::post('notifications/{notification}/read', [NotificationsController::class, 'markRead'])->name('notifications.read');
        Route::post('notifications/read-all', [NotificationsController::class, 'markAllRead'])->name('notifications.read-all');

        Route::get('canvases/{canvas:public_id}/review/proxy', [CanvasController::class, 'proxyPreview'])->name('canvases.review.proxy');
        Route::post('canvases/{canvas:public_id}/review/comment-threads', [CanvasController::class, 'storeCommentThread'])
            ->middleware('throttle:member-comments')
            ->name('canvases.review.comment-threads.store');
        // Realtime events carry only IDs; clients fetch the changed thread here (authorized per request).
        Route::get('review/comment-threads/{commentThread:public_id}', [CanvasController::class, 'showCommentThread'])
            ->middleware('throttle:240,1')
            ->name('review.comment-threads.show');
        Route::post('review/comment-threads/{commentThread:public_id}/read', [CanvasController::class, 'markCommentThreadRead'])
            ->middleware('throttle:240,1')
            ->name('review.comment-threads.read');
        Route::post('review/comments/{comment:public_id}/reactions', [CanvasController::class, 'toggleCommentReaction'])
            ->middleware('throttle:120,1')
            ->name('review.comments.reactions.toggle');
        Route::get('review/attachments/{attachment:public_id}', [CanvasController::class, 'downloadCommentAttachment'])
            ->middleware('throttle:240,1')
            ->name('review.attachments.show');
        Route::get('review/comment-threads/{commentThread:public_id}/activity', [CanvasController::class, 'commentThreadActivity'])
            ->middleware('throttle:240,1')
            ->name('review.comment-threads.activity');
        Route::get('review/comment-threads/{commentThread:public_id}/screenshot', [CanvasController::class, 'commentThreadScreenshot'])
            ->middleware('throttle:240,1')
            ->name('review.comment-threads.screenshot');
        Route::post('canvases/{canvas:public_id}/review/comment-threads/bulk', [CanvasController::class, 'bulkUpdateCommentThreads'])
            ->middleware('throttle:30,1')
            ->name('canvases.review.comment-threads.bulk');
        Route::get('canvases/{canvas:public_id}/link-scan', [LinkScanController::class, 'show'])
            ->middleware('throttle:60,1')
            ->name('canvases.link-scan.show');
        Route::post('canvases/{canvas:public_id}/link-scan', [LinkScanController::class, 'store'])
            ->middleware('throttle:link-scan')
            ->name('canvases.link-scan.store');
        Route::post('link-issues/{linkIssue:public_id}/fix', [LinkScanController::class, 'fix'])
            ->middleware('throttle:30,1')
            ->name('link-issues.fix');
        Route::post('link-issues/{linkIssue:public_id}/dismiss', [LinkScanController::class, 'dismiss'])
            ->middleware('throttle:60,1')
            ->name('link-issues.dismiss');
        Route::get('canvases/{canvas:public_id}/viewers', [CanvasController::class, 'viewers'])
            ->middleware('throttle:60,1')
            ->name('canvases.viewers');
        Route::get('canvases/{canvas:public_id}/review/next-steps', [CanvasController::class, 'nextSteps'])
            ->middleware('throttle:60,1')
            ->name('canvases.review.next-steps');
        Route::post('canvases/{canvas:public_id}/review/read-all', [CanvasController::class, 'markCanvasThreadsRead'])
            ->middleware('throttle:60,1')
            ->name('canvases.review.read-all');
        Route::post('review/comment-threads/{commentThread:public_id}/comments', [CanvasController::class, 'storeCommentReply'])
            ->middleware('throttle:member-comments')
            ->name('review.comment-threads.comments.store');
        Route::patch('review/comments/{comment:public_id}', [CanvasController::class, 'updateComment'])
            ->name('review.comments.update');
        Route::delete('review/comments/{comment:public_id}', [CanvasController::class, 'deleteComment'])
            ->name('review.comments.delete');
        Route::post('review/comment-threads/{commentThread:public_id}/status', [CanvasController::class, 'updateCommentThreadStatus'])
            ->name('review.comment-threads.status.update');
        Route::post('review/comment-threads/{commentThread:public_id}/triage', [CanvasController::class, 'updateCommentThreadTriage'])
            ->name('review.comment-threads.triage.update');
        Route::post('review/comment-threads/{commentThread:public_id}/visibility', [CanvasController::class, 'updateCommentThreadVisibility'])
            ->middleware('throttle:60,1')
            ->name('review.comment-threads.visibility.update');
        Route::post('canvases/{canvas:public_id}/review/fixture-iframe', [CanvasController::class, 'refreshFixtureIframeCompatibility'])
            ->name('canvases.review.fixture-iframe.refresh');
        Route::post('canvases/{canvas:public_id}/review/public-iframe', [CanvasController::class, 'refreshPublicIframeCompatibility'])
            ->name('canvases.review.public-iframe.refresh');
        Route::get('workspaces/{workspace:public_id}/search', WorkspaceSearchController::class)->middleware('throttle:search')->name('workspaces.search');

        // Workspace Invitations
        Route::post('workspaces/{workspace:public_id}/invitations', [WorkspaceInvitationController::class, 'store'])->middleware('throttle:invitations')->name('workspaces.invitations.store');
        Route::delete('workspaces/{workspace:public_id}/invitations/{invitation:public_id}', [WorkspaceInvitationController::class, 'destroy'])->name('workspaces.invitations.destroy');
        Route::post('workspaces/{workspace:public_id}/invitations/{invitation:public_id}/resend', [WorkspaceInvitationController::class, 'resend'])->name('workspaces.invitations.resend');

        Route::post('workspaces/{workspace:public_id}/projects', [ProjectController::class, 'store'])->name('workspaces.projects.store');
        Route::post('workspaces/{workspace:public_id}/canvases', [CanvasController::class, 'storeGlobal'])->name('workspaces.canvases.store');
        // Quick create (bookmarklet / typed link): GET confirms, POST creates and opens the canvas.
        Route::get('on', [QuickCreateController::class, 'show'])->middleware('throttle:60,1')->name('quick-create.show');
        Route::post('on', [QuickCreateController::class, 'store'])->middleware('throttle:20,1')->name('quick-create.store');
        Route::get('on/{target}', [QuickCreateController::class, 'show'])->where('target', '.*')->middleware('throttle:60,1')->name('quick-create.path');
        Route::post('workspaces/{workspace:public_id}/canvases/bulk', CanvasBulkController::class)
            ->middleware('throttle:30,1')
            ->name('workspaces.canvases.bulk');
        Route::get('projects/{project:public_id}/canvases', [ProjectCanvasesController::class, 'index'])->name('projects.canvases.index');
        Route::post('projects/{project:public_id}/canvases', [CanvasController::class, 'store'])->name('projects.canvases.store');
        // Image and PDF canvases (uploaded file instead of a website URL).
        Route::post('workspaces/{workspace:public_id}/canvases/upload', [AssetCanvasController::class, 'storeGlobal'])
            ->middleware('throttle:20,1')
            ->name('workspaces.canvases.upload');
        Route::post('projects/{project:public_id}/canvases/upload', [AssetCanvasController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('projects.canvases.upload');
        // Multi-image canvases (ADR-009).
        Route::post('canvases/{canvas:public_id}/images', [CanvasImageController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('canvases.images.store');
        Route::post('canvases/{canvas:public_id}/images/reorder', [CanvasImageController::class, 'reorder'])
            ->name('canvases.images.reorder');
        Route::post('canvases/{canvas:public_id}/images/{image:public_id}/replace', [CanvasImageController::class, 'replace'])
            ->middleware('throttle:20,1')
            ->name('canvases.images.replace');
        Route::patch('canvases/{canvas:public_id}/images/{image:public_id}', [CanvasImageController::class, 'update'])
            ->name('canvases.images.update');
        Route::delete('canvases/{canvas:public_id}/images/{image:public_id}', [CanvasImageController::class, 'destroy'])
            ->name('canvases.images.destroy');
        Route::post('canvases/{canvas:public_id}/thumbnail/refresh', [AssetCanvasController::class, 'refreshThumbnail'])
            ->middleware('throttle:10,1')
            ->name('canvases.thumbnail.refresh');
        Route::post('canvases/{canvas:public_id}/thumbnail', [AssetCanvasController::class, 'storeThumbnail'])
            ->middleware('throttle:20,1')
            ->name('canvases.thumbnail.store');
        Route::post('canvases/{canvas:public_id}/archive', [CanvasController::class, 'archive'])->name('canvases.archive');
        Route::post('canvases/{canvas:public_id}/restore', [CanvasController::class, 'restore'])->name('canvases.restore');
        Route::patch('canvases/{canvas:public_id}/move', [CanvasController::class, 'move'])->name('canvases.move');
        Route::delete('canvases/{canvas:public_id}', [CanvasController::class, 'destroy'])->name('canvases.destroy');

        Route::patch('projects/{project:public_id}', [ProjectController::class, 'update'])->name('projects.update');
        Route::post('projects/{project:public_id}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
        Route::post('projects/{project:public_id}/restore', [ProjectController::class, 'restore'])->name('projects.restore');
        Route::delete('projects/{project:public_id}', [ProjectController::class, 'destroy'])->name('projects.destroy');

        // Canvas Sharing & Approvals
        Route::post('canvases/{canvas:public_id}/settings', [CanvasShareController::class, 'updateSettings'])->name('canvases.settings.update');
        Route::post('canvases/{canvas:public_id}/share-links', [CanvasShareController::class, 'generateLink'])->middleware('throttle:share-links')->name('canvases.share-links.generate');
        Route::post('canvases/{canvas:public_id}/share-links/current', [CanvasShareController::class, 'currentLink'])
            ->middleware('throttle:30,1')
            ->name('canvases.share-links.current');
        Route::delete('share-links/{link:public_id}', [CanvasShareController::class, 'revokeLink'])->name('canvases.share-links.revoke');
        Route::post('canvases/{canvas:public_id}/invitations', [CanvasShareController::class, 'inviteGuest'])->middleware('throttle:invitations')->name('canvases.invitations.store');
        Route::delete('invitations/{invitation:public_id}', [CanvasShareController::class, 'revokeInvitation'])->name('canvases.invitations.revoke');

        // Canvas Reminders
        Route::get('canvases/{canvas:public_id}/reminders', [CanvasReminderController::class, 'index'])->name('canvases.reminders.index');
        Route::post('canvases/{canvas:public_id}/reminders', [CanvasReminderController::class, 'store'])->name('canvases.reminders.store');
        Route::delete('canvases/reminders/{reminder}', [CanvasReminderController::class, 'destroy'])->name('canvases.reminders.destroy');
        Route::post('canvases/{canvas:public_id}/review/nudge', [CanvasReminderController::class, 'nudge'])
            ->middleware('throttle:10,1')
            ->name('canvases.review.nudge');

        Route::post('canvases/{canvas:public_id}/finish-review', [CanvasController::class, 'finishReview'])->name('canvases.review.finish');
        Route::post('canvases/{canvas:public_id}/reopen-review', [CanvasController::class, 'reopenReview'])->name('canvases.review.reopen');
        Route::post('canvases/{canvas:public_id}/refresh-public-iframe', [CanvasController::class, 'refreshPublicIframeCompatibility'])->name('canvases.refresh-public-iframe');
        Route::post('canvases/{canvas:public_id}/versions', [CanvasVersionController::class, 'store'])->name('canvases.versions.store');
        Route::patch('canvases/{canvas:public_id}/versions/{version:public_id}', [CanvasVersionController::class, 'update'])
            ->middleware('throttle:30,1')
            ->name('canvases.versions.update');
        Route::delete('canvases/{canvas:public_id}/versions/{version:public_id}', [CanvasVersionController::class, 'destroy'])
            ->middleware('throttle:10,1')
            ->name('canvases.versions.destroy');

        // Settings details (tabs)
        Route::get('canvases/{canvas:public_id}/settings-details', [CanvasSettingsDetailsController::class, 'getDetails'])->name('canvases.settings-details.get');
        Route::post('canvases/{canvas:public_id}/settings-details', [CanvasSettingsDetailsController::class, 'update'])->name('canvases.settings-details.update');

        // Export Routes
        Route::get('canvases/{canvas:public_id}/webhook-targets', [SendToWebhookController::class, 'index'])
            ->name('canvases.webhook-targets.index');
        Route::post('canvases/{canvas:public_id}/review/comment-threads/send-to-webhook', [SendToWebhookController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('canvases.review.comment-threads.send-to-webhook');
        Route::get('canvases/{canvas:public_id}/export/csv', [ExportController::class, 'csv'])->name('canvases.export.csv');
        Route::get('canvases/{canvas:public_id}/export/pdf', [ExportController::class, 'pdf'])->name('canvases.export.pdf');
    }); // End active_workspace middleware
});

// Public Project & Canvas Routes
Route::middleware(['web', 'active_workspace'])->group(function () {
    Route::get('projects/{project:public_id}', [ProjectController::class, 'show'])->name('projects.show');

    // Canvas public access via project visibility
    Route::get('canvases/{canvas:public_id}', [CanvasController::class, 'show'])->name('canvases.show');
    Route::get('canvases/{canvas:public_id}/review', [CanvasController::class, 'review'])->name('canvases.review');
    Route::get('canvases/{canvas:public_id}/asset', [AssetCanvasController::class, 'show'])
        ->middleware('throttle:240,1')
        ->name('canvases.asset');
    Route::get('canvases/{canvas:public_id}/thumbnail', [AssetCanvasController::class, 'thumbnail'])
        ->middleware('throttle:240,1')
        ->name('canvases.thumbnail');
    Route::get('canvases/{canvas:public_id}/compare', [CanvasController::class, 'compare'])->name('canvases.compare');
});

// Guest Access Routes
Route::middleware(['web'])->group(function () {
    Route::get('guest/c/{token}', [GuestAccessController::class, 'show'])->name('guest.canvases.show');
    // One short link for team and guests: /l/{code}#/page/path
    Route::get('l/{code}', CanvasShortLinkController::class)
        ->middleware('throttle:60,1')
        ->name('canvases.short-link');
    // A link to one comment: /l/{code}/comment/{thread}#/page/path opens the review on that comment.
    Route::get('l/{code}/comment/{thread}', [CanvasShortLinkController::class, 'comment'])
        ->middleware('throttle:60,1')
        ->name('canvases.short-link.comment');
    Route::get('unsubscribe/c/{canvas:public_id}/{recipient}', [CanvasUnsubscribeController::class, 'show'])
        ->middleware(['signed', 'throttle:30,1'])
        ->name('canvases.unsubscribe');
    Route::post('unsubscribe/c/{canvas:public_id}/{recipient}', [CanvasUnsubscribeController::class, 'store'])
        ->middleware(['signed', 'throttle:30,1'])
        ->name('canvases.unsubscribe.store');
    Route::post('guest/c/{token}/unlock', [GuestAccessController::class, 'unlock'])->middleware('throttle:guest-unlock')->name('guest.canvases.unlock');
    Route::post('guest/c/{token}/identify', [GuestAccessController::class, 'identify'])->middleware('throttle:guest-identify')->name('guest.canvases.identify');
    Route::post('guest/c/{token}/threads', [GuestAccessController::class, 'storeThread'])
        ->middleware('throttle:10,1')
        ->name('guest.canvases.comment-threads.store');
    Route::post('guest/c/{token}/threads/{thread}/comments', [GuestAccessController::class, 'storeReply'])
        ->middleware('throttle:10,1')
        ->name('guest.canvases.comment-replies.store');
    Route::patch('guest/c/{token}/comments/{comment}', [GuestAccessController::class, 'updateComment'])
        ->middleware('throttle:20,1')
        ->name('guest.canvases.comments.update');
    Route::delete('guest/c/{token}/comments/{comment}', [GuestAccessController::class, 'destroyComment'])
        ->middleware('throttle:20,1')
        ->name('guest.canvases.comments.destroy');
    Route::get('guest/c/{token}/asset', [GuestAccessController::class, 'asset'])
        ->middleware('throttle:240,1')
        ->name('guest.canvases.asset');
    Route::get('guest/c/{token}/attachments/{attachment}', [GuestAccessController::class, 'downloadAttachment'])
        ->middleware('throttle:120,1')
        ->name('guest.canvases.attachments.show');
    Route::get('guest/c/{token}/threads/{thread}/screenshot', [GuestAccessController::class, 'threadScreenshot'])
        ->middleware('throttle:120,1')
        ->name('guest.canvases.threads.screenshot');
    Route::post('guest/c/{token}/comments/{comment}/reactions', [GuestAccessController::class, 'toggleCommentReaction'])
        ->middleware('throttle:60,1')
        ->name('guest.canvases.comments.reactions.toggle');
    Route::post('guest/c/{token}/finish-review', [GuestAccessController::class, 'finishReview'])
        ->middleware('throttle:10,1')
        ->name('guest.canvases.finish-review');
});

Route::middleware(['web'])->group(function () {
    Route::get('workspaces/invitations/{invitation:public_id}/accept', AcceptWorkspaceInvitationController::class)
        ->name('workspaces.invitations.accept')
        ->middleware('signed');
});

if (app()->environment('local', 'testing')) {
    Route::post('/_testing/setup-canvas', function (Request $request) {
        $user = User::factory()->create();

        $workspace = Workspace::factory()->create([
            'owner_user_id' => $user->id,
        ]);

        $workspace->members()->create([
            'user_id' => $user->id,
            'role' => WorkspaceMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        $project = Project::factory()->create([
            'workspace_id' => $workspace->id,
            'created_by_user_id' => $user->id,
        ]);

        $canvas = Canvas::factory()->create([
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'created_by_user_id' => $user->id,
            'title' => 'E2E Target Bridge Canvas',
            'source_url' => 'http://127.0.0.1:8787/bridge-target?canvascue_parent_origin=http%3A%2F%2F127.0.0.1%3A8000',
            'normalized_url' => 'http://127.0.0.1:8787/bridge-target?canvascue_parent_origin=http%3A%2F%2F127.0.0.1%3A8000',
            'settings' => [
                'review_surface' => [
                    'iframe' => [
                        'state' => 'candidate',
                        'canAttempt' => true,
                        'src' => 'http://127.0.0.1:8787/bridge-target?canvascue_parent_origin=http%3A%2F%2F127.0.0.1%3A8000',
                        'checkedUrl' => 'http://127.0.0.1:8787/bridge-target?canvascue_parent_origin=http%3A%2F%2F127.0.0.1%3A8000',
                        'reason' => 'fixture_test_setup',
                        'safeMessage' => 'Deterministic fixture compatibility is enabled for this test canvas.',
                        'sandbox' => ['allow-scripts', 'allow-forms', 'allow-same-origin'],
                    ],
                ],
            ],
        ]);

        Auth::login($user);

        return response()->json([
            'canvas_id' => $canvas->public_id,
        ]);
    });

    Route::post('/_testing/setup-realtime-canvas', function (Request $request) {
        // "live-bridge" points the frame at the page carrying the real injected bridge (live pin tests).
        $targetPath = $request->input('target') === 'live-bridge' ? '/live-bridge-target' : '/bridge-target';
        $targetUrl = 'http://127.0.0.1:8787'.$targetPath.'?canvascue_parent_origin=http%3A%2F%2F127.0.0.1%3A8765';
        $owner = User::factory()->create(['name' => 'Realtime E2E Owner']);
        $reviewer = User::factory()->create(['name' => 'Realtime E2E Reviewer']);
        $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

        $workspace->members()->createMany([
            [
                'user_id' => $owner->id,
                'role' => WorkspaceMember::ROLE_OWNER,
                'joined_at' => now(),
            ],
            [
                'user_id' => $reviewer->id,
                'role' => WorkspaceMember::ROLE_MEMBER,
                'joined_at' => now(),
            ],
        ]);

        $project = Project::factory()->create([
            'workspace_id' => $workspace->id,
            'created_by_user_id' => $owner->id,
            'name' => 'Realtime E2E Project',
            // "public" lets anyone with the canvas address read it (view-only tests).
            'visibility' => $request->input('project_visibility') === 'public' ? Project::VISIBILITY_PUBLIC : Project::VISIBILITY_WORKSPACE,
        ]);
        $guestToken = Str::random(48);
        $guestPassword = 'guest-review-secret';
        $canvas = Canvas::factory()->create([
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'created_by_user_id' => $owner->id,
            'title' => 'Realtime E2E Canvas',
            'status' => Canvas::STATUS_ACTIVE,
            'guest_access_mode' => Canvas::GUEST_ACCESS_INVITED,
            // "off" pauses guest commenting (read-only guest tests).
            'guest_commenting_enabled' => $request->input('guest_commenting') !== 'off',
            'password_hash' => Hash::make($guestPassword),
            'source_url' => $targetUrl,
            'normalized_url' => $targetUrl,
            'settings' => [
                'review_surface' => [
                    'iframe' => [
                        'state' => 'candidate',
                        'canAttempt' => true,
                        'src' => $targetUrl,
                        'checkedUrl' => $targetUrl,
                        'reason' => 'realtime_e2e_setup',
                        'safeMessage' => 'Deterministic fixture compatibility is enabled for this realtime test canvas.',
                        'sandbox' => ['allow-scripts', 'allow-forms', 'allow-same-origin'],
                    ],
                ],
            ],
        ]);
        $invitation = CanvasInvitation::query()->create([
            'canvas_id' => $canvas->id,
            'email' => 'guest-e2e@canvascue.test',
            'token_hash' => hash('sha256', $guestToken),
            'message' => 'Realtime guest journey invitation.',
            'invited_by_user_id' => $owner->id,
            'expires_at' => now()->addDay(),
        ]);

        Auth::login($owner);
        $request->session()->regenerate();

        return response()->json([
            'canvas_id' => $canvas->public_id,
            'project_id' => $project->public_id,
            'owner_id' => $owner->public_id,
            'reviewer_id' => $reviewer->public_id,
            'invitation_id' => $invitation->public_id,
            'guest_token' => $guestToken,
            'guest_password' => $guestPassword,
        ]);
    });

    Route::post('/_testing/login-user/{user:public_id}', function (Request $request, User $user) {
        Auth::login($user);
        $request->session()->regenerate();

        return response()->noContent();
    });

    Route::post('/_testing/projects/{project:public_id}/restrict-to-owner', function (
        Request $request,
        Project $project,
        UpdateProject $updateProject,
    ) {
        $actor = $request->user();

        abort_unless($actor !== null && $actor->id === $project->created_by_user_id, 403);

        $updateProject->handle($project, $actor, [
            'name' => $project->name,
            'description' => $project->description,
            'color' => $project->color,
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'member_ids' => [$actor->public_id],
        ]);

        return response()->noContent();
    });

    Route::post('/_testing/canvases/{canvas:public_id}/comment', function (
        Request $request,
        Canvas $canvas,
        CreateCommentThread $createCommentThread,
    ) {
        $actor = $request->user();

        abort_unless($actor !== null && $actor->id === $canvas->created_by_user_id, 403);

        $createCommentThread->handle(
            canvas: $canvas,
            author: $actor,
            anchor: [
                'normalized' => ['x' => 0.25, 'y' => 0.25],
                'viewport' => [
                    'width' => max(240, min(1600, (int) $request->input('width', 1440))),
                    'height' => 900,
                    'mode' => in_array($request->input('mode'), ['desktop', 'tablet', 'mobile'], true) ? $request->input('mode') : null,
                ],
                'route' => ['path' => '/bridge-target', 'title' => 'Bridge Target Fixture'],
                'scroll' => ['x' => 0, 'y' => 0],
            ],
            body: $request->string('body')->toString(),
        );

        return response()->noContent();
    });

    Route::post('/_testing/invitations/{invitation:public_id}/revoke', function (Request $request, CanvasInvitation $invitation) {
        $actor = $request->user();

        abort_unless($actor !== null && $actor->id === $invitation->canvas->created_by_user_id, 403);

        $invitation->forceFill(['revoked_at' => now()])->save();

        return response()->noContent();
    });

    Route::delete('/_testing/realtime-canvas/{canvas:public_id}', function (Request $request, Canvas $canvas) {
        $actor = $request->user();

        abort_unless($actor !== null && $actor->id === $canvas->created_by_user_id, 403);

        $workspace = $canvas->workspace;
        $testUserIds = $workspace->members()->pluck('user_id');

        $workspace->forceDelete();
        Auth::logout();
        User::query()->whereIn('id', $testUserIds)->delete();
        $request->session()->invalidate();

        return response()->noContent();
    });
}

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
