<?php

use App\Http\Controllers\Admin\HomeController;
use App\Http\Controllers\Auth\LocaleController;
use Illuminate\Support\Facades\Route;

/*
 | Route loader (see docs/design/backend-core.md):
 |  - routes/auth.php            login, logout, password reset, 2FA (guest + auth)
 |  - routes/<module>.php         AUTHENTICATED module routes: web + auth + password.current (+ tenant resolved).
 |                               Every route still declares ->middleware('permission:x.y').
 |  - routes/public/<module>.php  PUBLIC web pages (e.g. certificate verification), web group only
 |  - routes/api/<module>.php     JSON API under /api (loaded in bootstrap/app.php)
 */

Route::get('/', fn () => redirect(auth()->check() ? config('ims.home', '/dashboard') : '/login'))->name('home');
Route::post('/locale', LocaleController::class)->name('locale.switch');

require __DIR__.'/auth.php';

Route::middleware(['auth', 'password.current'])->group(function () {
    $skip = ['web.php', 'console.php', 'auth.php', 'api.php', 'channels.php'];

    foreach (glob(__DIR__.'/*.php') ?: [] as $file) {
        if (! in_array(basename($file), $skip, true)) {
            require $file;
        }
    }

    // Fallback landing page until the dashboard module registers its own `dashboard` route.
    Route::getRoutes()->refreshNameLookups();
    if (! Route::has('dashboard')) {
        Route::get('/dashboard', HomeController::class)->name('dashboard');
    }
});

Route::middleware('throttle:public')->group(function () {
    foreach (glob(__DIR__.'/public/*.php') ?: [] as $file) {
        require $file;
    }
});
