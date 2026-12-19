<?php

use App\Http\Controllers\Auth\AccountSettingsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:login')->name('two-factor.verify');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:login')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:login')->name('password.change.update');

    Route::middleware('password.current')->group(function () {
        // "My settings" (starter-kit style sub-navigation): /settings/profile|password|two-factor|appearance|notifications
        Route::redirect('/settings', '/settings/profile')->name('settings.home');
        Route::get('/settings/profile', [AccountSettingsController::class, 'profile'])->name('settings.profile');
        Route::put('/settings/profile', [AccountSettingsController::class, 'updateProfile'])->name('settings.profile.update');
        Route::get('/settings/password', [PasswordController::class, 'edit'])->name('settings.password');
        Route::get('/settings/two-factor', [TwoFactorController::class, 'show'])->name('settings.two-factor');
        Route::get('/settings/appearance', [AccountSettingsController::class, 'appearance'])->name('settings.appearance');
        Route::get('/settings/notifications', [AccountSettingsController::class, 'notifications'])->name('settings.notifications');
        Route::redirect('/profile', '/settings/profile');

        Route::get('/account/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
        Route::post('/account/two-factor', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
        Route::post('/account/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:login')->name('two-factor.confirm');
        Route::delete('/account/two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.disable');
    });
});
