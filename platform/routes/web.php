<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Api\ProjectCanvasesController;
use App\Http\Controllers\Canvases\CanvasController;
use App\Http\Controllers\Canvases\CanvasReminderController;
use App\Http\Controllers\Canvases\CanvasSettingsDetailsController;
use App\Http\Controllers\Canvases\CanvasShareController;
use App\Http\Controllers\Canvases\CanvasVersionController;
use App\Http\Controllers\Canvases\ExportController;
use App\Http\Controllers\Canvases\GuestAccessController;
use App\Http\Controllers\Canvases\ResourceProxyController;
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
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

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
        Route::get('_proxy/resource', [ResourceProxyController::class, 'show'])->name('proxy.resource');
        Route::post('canvases/{canvas:public_id}/review/comment-threads', [CanvasController::class, 'storeCommentThread'])
            ->name('canvases.review.comment-threads.store');
        Route::post('review/comment-threads/{commentThread:public_id}/comments', [CanvasController::class, 'storeCommentReply'])
            ->name('review.comment-threads.comments.store');
        Route::patch('review/comments/{comment:public_id}', [CanvasController::class, 'updateComment'])
            ->name('review.comments.update');
        Route::delete('review/comments/{comment:public_id}', [CanvasController::class, 'deleteComment'])
            ->name('review.comments.delete');
        Route::post('review/comment-threads/{commentThread:public_id}/status', [CanvasController::class, 'updateCommentThreadStatus'])
            ->name('review.comment-threads.status.update');
        Route::post('review/comment-threads/{commentThread:public_id}/triage', [CanvasController::class, 'updateCommentThreadTriage'])
            ->name('review.comment-threads.triage.update');
        Route::post('canvases/{canvas:public_id}/review/fixture-iframe', [CanvasController::class, 'refreshFixtureIframeCompatibility'])
            ->name('canvases.review.fixture-iframe.refresh');
        Route::post('canvases/{canvas:public_id}/review/public-iframe', [CanvasController::class, 'refreshPublicIframeCompatibility'])
            ->name('canvases.review.public-iframe.refresh');
        Route::get('workspaces/{workspace:public_id}/search', WorkspaceSearchController::class)->name('workspaces.search');

        // Workspace Invitations
        Route::post('workspaces/{workspace:public_id}/invitations', [WorkspaceInvitationController::class, 'store'])->name('workspaces.invitations.store');
        Route::delete('workspaces/{workspace:public_id}/invitations/{invitation:public_id}', [WorkspaceInvitationController::class, 'destroy'])->name('workspaces.invitations.destroy');
        Route::post('workspaces/{workspace:public_id}/invitations/{invitation:public_id}/resend', [WorkspaceInvitationController::class, 'resend'])->name('workspaces.invitations.resend');

        Route::post('workspaces/{workspace:public_id}/projects', [ProjectController::class, 'store'])->name('workspaces.projects.store');
        Route::post('workspaces/{workspace:public_id}/canvases', [CanvasController::class, 'storeGlobal'])->name('workspaces.canvases.store');
        Route::get('projects/{project:public_id}/canvases', [ProjectCanvasesController::class, 'index'])->name('projects.canvases.index');
        Route::post('projects/{project:public_id}/canvases', [CanvasController::class, 'store'])->name('projects.canvases.store');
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
        Route::post('canvases/{canvas:public_id}/share-links', [CanvasShareController::class, 'generateLink'])->name('canvases.share-links.generate');
        Route::delete('share-links/{link:public_id}', [CanvasShareController::class, 'revokeLink'])->name('canvases.share-links.revoke');
        Route::post('canvases/{canvas:public_id}/invitations', [CanvasShareController::class, 'inviteGuest'])->name('canvases.invitations.store');
        Route::delete('invitations/{invitation:public_id}', [CanvasShareController::class, 'revokeInvitation'])->name('canvases.invitations.revoke');

        // Canvas Reminders
        Route::get('canvases/{canvas:public_id}/reminders', [CanvasReminderController::class, 'index'])->name('canvases.reminders.index');
        Route::post('canvases/{canvas:public_id}/reminders', [CanvasReminderController::class, 'store'])->name('canvases.reminders.store');
        Route::delete('canvases/reminders/{reminder}', [CanvasReminderController::class, 'destroy'])->name('canvases.reminders.destroy');

        Route::post('canvases/{canvas:public_id}/finish-review', [CanvasController::class, 'finishReview'])->name('canvases.review.finish');
        Route::post('canvases/{canvas:public_id}/reopen-review', [CanvasController::class, 'reopenReview'])->name('canvases.review.reopen');
        Route::post('canvases/{canvas:public_id}/refresh-public-iframe', [CanvasController::class, 'refreshPublicIframeCompatibility'])->name('canvases.refresh-public-iframe');
        Route::post('canvases/{canvas:public_id}/versions', [CanvasVersionController::class, 'store'])->name('canvases.versions.store');

        // Settings details (tabs)
        Route::get('canvases/{canvas:public_id}/settings-details', [CanvasSettingsDetailsController::class, 'getDetails'])->name('canvases.settings-details.get');
        Route::post('canvases/{canvas:public_id}/settings-details', [CanvasSettingsDetailsController::class, 'update'])->name('canvases.settings-details.update');

        // Export Routes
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
    Route::get('canvases/{canvas:public_id}/compare', [CanvasController::class, 'compare'])->name('canvases.compare');
});

// Guest Access Routes
Route::middleware(['web'])->group(function () {
    Route::get('guest/c/{token}', [GuestAccessController::class, 'show'])->name('guest.canvases.show');
    Route::post('guest/c/{token}/unlock', [GuestAccessController::class, 'unlock'])->name('guest.canvases.unlock');
    Route::post('guest/c/{token}/identify', [GuestAccessController::class, 'identify'])->name('guest.canvases.identify');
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
}

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
