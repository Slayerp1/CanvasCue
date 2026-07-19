<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Canvases\CanvasController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\Projects\ProjectController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('activity', ActivityController::class)->name('activity');
    Route::get('notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{notification}/read', [NotificationsController::class, 'markRead'])->name('notifications.read');
    Route::get('canvases/{canvas:public_id}', [CanvasController::class, 'show'])->name('canvases.show');
    Route::get('canvases/{canvas:public_id}/review', [CanvasController::class, 'review'])->name('canvases.review');
    Route::get('canvases/{canvas:public_id}/review/proxy', [CanvasController::class, 'proxyPreview'])->name('canvases.review.proxy');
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
    Route::post('workspaces/{workspace:public_id}/projects', [ProjectController::class, 'store'])->name('workspaces.projects.store');
    Route::post('projects/{project:public_id}/canvases', [CanvasController::class, 'store'])->name('projects.canvases.store');
    Route::post('canvases/{canvas:public_id}/archive', [CanvasController::class, 'archive'])->name('canvases.archive');
    Route::post('canvases/{canvas:public_id}/restore', [CanvasController::class, 'restore'])->name('canvases.restore');
    Route::patch('projects/{project:public_id}', [ProjectController::class, 'update'])->name('projects.update');
    Route::post('projects/{project:public_id}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::post('projects/{project:public_id}/restore', [ProjectController::class, 'restore'])->name('projects.restore');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
