<?php

use App\Http\Controllers\Api\Internal\RendererJobController;
use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\ExtensionController;
use App\Http\Middleware\EnsureExtensionToken;
use App\Http\Middleware\EnsurePersonalToken;
use App\Http\Middleware\VerifyRendererToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('internal/renderer')->middleware(VerifyRendererToken::class)->group(function () {
    Route::get('/jobs/next', [RendererJobController::class, 'next']);
    Route::post('/jobs/{job:public_id}/upload-asset', [RendererJobController::class, 'uploadAsset']);
    Route::post('/jobs/{job:public_id}/success', [RendererJobController::class, 'success']);
    Route::post('/jobs/{job:public_id}/fail', [RendererJobController::class, 'fail']);
});

// Browser extension (connection-code tokens only; see Settings -> Browser extension).
Route::prefix('v1/extension')->middleware(['auth:sanctum', EnsureExtensionToken::class])->group(function () {
    Route::get('/session', [ExtensionController::class, 'session'])->middleware('throttle:extension-read')->name('api.extension.session');
    Route::get('/canvases', [ExtensionController::class, 'canvases'])->middleware('throttle:extension-read')->name('api.extension.canvases');
    Route::post('/canvases', [ExtensionController::class, 'storeCanvas'])
        ->middleware('throttle:extension-create-canvas')
        ->name('api.extension.canvases.store');
    Route::get('/canvases/{canvas:public_id}/threads', [ExtensionController::class, 'threads'])->middleware('throttle:extension-read')->name('api.extension.threads');
    Route::post('/canvases/{canvas:public_id}/threads', [ExtensionController::class, 'storeThread'])
        ->middleware('throttle:extension-write')
        ->name('api.extension.threads.store');
    Route::post('/threads/{commentThread:public_id}/replies', [ExtensionController::class, 'storeReply'])
        ->middleware('throttle:extension-write')
        ->name('api.extension.replies.store');
    Route::patch('/threads/{commentThread:public_id}/status', [ExtensionController::class, 'updateStatus'])
        ->middleware('throttle:extension-write')
        ->name('api.extension.threads.status');
});

// Agent API (ADR-008): personal access tokens from Settings → Integrations, used by the MCP server and CLI.
Route::prefix('v1')->middleware(['auth:sanctum'])->name('api.v1.')->group(function () {
    Route::middleware([EnsurePersonalToken::class.':comments:read', 'throttle:agent-read'])->group(function () {
        Route::get('/canvases', [AgentController::class, 'canvases'])->name('canvases.index');
        Route::get('/canvases/{canvas:public_id}/comments', [AgentController::class, 'comments'])->name('canvases.comments');
        Route::get('/comments/{commentThread:public_id}', [AgentController::class, 'show'])->name('comments.show');
        Route::get('/comments/{commentThread:public_id}/screenshot', [AgentController::class, 'screenshot'])->name('comments.screenshot');
        Route::get('/attachments/{attachment:public_id}', [AgentController::class, 'attachment'])->name('attachments.show');
    });
    Route::middleware([EnsurePersonalToken::class.':comments:write', 'throttle:agent-write'])->group(function () {
        Route::post('/comments/{commentThread:public_id}/replies', [AgentController::class, 'reply'])->name('comments.replies.store');
        Route::patch('/comments/{commentThread:public_id}/status', [AgentController::class, 'status'])->name('comments.status');
    });
});
