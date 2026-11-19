<?php

use App\Http\Controllers\Api\Internal\RendererJobController;
use App\Http\Controllers\Api\V1\ExtensionController;
use App\Http\Middleware\EnsureExtensionToken;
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
Route::prefix('v1/extension')->middleware(['auth:sanctum', EnsureExtensionToken::class, 'throttle:120,1'])->group(function () {
    Route::get('/session', [ExtensionController::class, 'session'])->name('api.extension.session');
    Route::get('/canvases', [ExtensionController::class, 'canvases'])->name('api.extension.canvases');
    Route::get('/canvases/{canvas:public_id}/threads', [ExtensionController::class, 'threads'])->name('api.extension.threads');
    Route::post('/canvases/{canvas:public_id}/threads', [ExtensionController::class, 'storeThread'])
        ->middleware('throttle:30,1')
        ->name('api.extension.threads.store');
});
