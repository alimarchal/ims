<?php

use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Notifications\PreferenceController;
use App\Http\Controllers\Notifications\StreamController;
use Illuminate\Support\Facades\Route;

/*
 | Notifications are PER USER: no permission middleware (the only grant is "you are signed in"); every query is filtered by the
 | notifiable user AND company, so another user's / company's id is a 404. Loaded inside web + auth + password.current.
 */
Route::prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/settings', [NotificationController::class, 'settings'])->name('settings');
    Route::get('/stream', StreamController::class)->name('stream')->middleware('throttle:60,1');
    Route::get('/preferences', [PreferenceController::class, 'show'])->name('preferences.show');
    Route::put('/preferences', [PreferenceController::class, 'update'])->name('preferences.update');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
    Route::post('/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('read');
    Route::delete('/{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification')->name('destroy');
});
