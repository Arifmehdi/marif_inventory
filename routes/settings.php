<?php

use App\Http\Controllers\Settings\ApplicationController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SystemController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    // Application-wide settings. Viewing and saving are separate permissions
    // so a manager can read the configuration without being able to change it.
    Route::get('settings/application/{group?}', [ApplicationController::class, 'edit'])
        ->middleware('permission:settings.view')
        ->name('settings.application');

    Route::put('settings/application/{group}', [ApplicationController::class, 'update'])
        ->middleware('permission:settings.manage')
        ->name('settings.application.update');

    // Server housekeeping from the browser, for hosts without a terminal.
    // Only these two fixed operations are exposed.
    Route::get('settings/system', [SystemController::class, 'show'])
        ->middleware('permission:settings.view')
        ->name('settings.system');

    Route::middleware('permission:settings.manage')->group(function () {
        Route::post('settings/system/storage-link', [SystemController::class, 'link'])
            ->name('settings.system.link');
        Route::post('settings/system/clear-caches', [SystemController::class, 'clearCaches'])
            ->name('settings.system.caches');
    });
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
