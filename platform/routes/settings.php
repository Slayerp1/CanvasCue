<?php

use App\Http\Controllers\Settings\AccountController;
use App\Http\Controllers\Settings\BrowserExtensionController;
use App\Http\Controllers\Settings\IntegrationsController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\WebhookController;
use App\Http\Controllers\Settings\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::post('settings/account/settings', [AccountController::class, 'updateSettings'])->name('account.settings.update');

    Route::get('settings/integrations', [IntegrationsController::class, 'edit'])->name('integrations.edit');
    Route::post('workspaces/{workspace:public_id}/webhooks', [WebhookController::class, 'store'])->middleware('throttle:20,1')->name('webhooks.store');
    Route::patch('webhooks/{webhook:public_id}', [WebhookController::class, 'update'])->name('webhooks.update');
    Route::delete('webhooks/{webhook:public_id}', [WebhookController::class, 'destroy'])->name('webhooks.destroy');
    Route::post('webhooks/{webhook:public_id}/test', [WebhookController::class, 'test'])->middleware('throttle:10,1')->name('webhooks.test');
    Route::get('webhooks/{webhook:public_id}/deliveries', [WebhookController::class, 'deliveries'])->name('webhooks.deliveries');
    Route::post('settings/integrations/tokens', [IntegrationsController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('integrations.tokens.store');
    Route::delete('settings/integrations/tokens/{token}', [IntegrationsController::class, 'destroy'])
        ->where('token', '[a-f0-9]{24}')
        ->name('integrations.tokens.destroy');
    Route::get('settings/browser-extension', [BrowserExtensionController::class, 'edit'])->name('browser-extension.edit');
    Route::post('settings/browser-extension/connections', [BrowserExtensionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('browser-extension.connections.store');
    Route::delete('settings/browser-extension/connections/{connection}', [BrowserExtensionController::class, 'destroy'])
        ->where('connection', '[a-f0-9]{24}')
        ->name('browser-extension.connections.destroy');

    Route::get('settings/workspace', [WorkspaceSettingsController::class, 'edit'])->name('workspace.settings.edit');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->name('appearance');
});
