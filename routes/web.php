<?php

use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
| The application is an internal tool, so the root URL is not a marketing
| page: signed-in users go straight to their dashboard, and everyone else
| lands on the login screen.
*/
Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('/clear', function () {
    Artisan::call('optimize:clear');

    return back();
})->name('clear_cache');

Route::get('/run-storage-link', function () {
    $link = public_path('storage');

    try {
        if (is_link($link) || is_file($link)) {
            unlink($link);
        } elseif (is_dir($link)) {
            File::deleteDirectory($link);
        }

        Artisan::call('storage:link');

        return '<pre>Storage link recreated successfully.</pre>';
    } catch (Throwable $e) {
        return response(
            '<pre>Error: '.$e->getMessage().'</pre>',
            500
        );
    }
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    require __DIR__.'/modules.php';

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])
            ->middleware('permission:users.view')
            ->name('users.index');

        Route::middleware('permission:users.manage')->group(function () {
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        });

        Route::get('roles', [RoleController::class, 'index'])
            ->middleware('permission:roles.view')
            ->name('roles.index');

        Route::middleware('permission:roles.manage')->group(function () {
            Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });
    });
});

require __DIR__.'/settings.php';
