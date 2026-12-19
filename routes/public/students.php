<?php

use App\Http\Controllers\Students\CardController;
use Illuminate\Support\Facades\Route;

// Public student-card check (QR on the card). No personal data; malformed or forged tokens get the same "not found" page.
Route::get('/s/{token}', [CardController::class, 'check'])->where('token', '[A-Za-z0-9._-]{1,80}')->middleware('throttle:60,1')->name('students.card.check');
