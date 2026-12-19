<?php

use App\Http\Controllers\Online\InboxController;
use App\Http\Controllers\Online\LinkController;
use App\Http\Controllers\Online\SettingsController;
use Illuminate\Support\Facades\Route;

// Staff side of the public pages (manifest: config/modules/online.php). Loaded inside web + auth + password.current; branch scoped models, uuid binding.
Route::prefix('online')->name('online.')->group(function () {
    Route::get('/', [InboxController::class, 'index'])->middleware('permission:online.view')->name('index');
    Route::get('/settings', [SettingsController::class, 'show'])->middleware('permission:online.settings')->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('permission:online.settings')->name('settings.update');

    Route::get('/links', [LinkController::class, 'index'])->middleware('permission:online.settings')->name('links.index');
    Route::post('/links', [LinkController::class, 'store'])->middleware('permission:online.settings')->name('links.store');
    Route::prefix('links/{link}')->whereUuid('link')->name('links.')->group(function () {
        Route::put('/', [LinkController::class, 'update'])->middleware('permission:online.settings')->name('update');
        Route::get('/qr', [LinkController::class, 'qr'])->middleware(['permission:online.settings', 'throttle:60,1,online-qr'])->name('qr');
        Route::get('/poster', [LinkController::class, 'poster'])->middleware(['permission:online.settings', 'throttle:30,1,online-poster'])->name('poster');
    });

    Route::prefix('{registration}')->whereUuid('registration')->group(function () {
        Route::get('/', [InboxController::class, 'show'])->middleware('permission:online.view')->name('show');
        Route::get('/photo', [InboxController::class, 'photo'])->middleware('permission:online.view')->name('photo');
        Route::put('/', [InboxController::class, 'update'])->middleware('permission:online.review')->name('update');
        Route::post('/approve', [InboxController::class, 'approve'])->middleware('permission:online.review')->name('approve');
        Route::post('/reject', [InboxController::class, 'reject'])->middleware('permission:online.review')->name('reject');
    });
});
