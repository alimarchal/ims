<?php

use App\Http\Controllers\HelpController;
use Illuminate\Support\Facades\Route;

/*
 | Help inside the app: topics (JSON per language), pictures and the printable manual. Every signed-in user may read it.
 */
Route::prefix('help')->name('help.')->controller(HelpController::class)->group(function () {
    Route::get('/topics', 'topics')->name('topics');
    Route::get('/picture', 'picture')->name('picture');
    Route::get('/manual', 'manual')->name('manual');
});
