<?php

use App\Http\Controllers\Api\Internal\RendererJobController;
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
