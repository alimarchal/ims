<?php

use App\Http\Controllers\Certificates\Verification\PublicVerifyController;
use Illuminate\Support\Facades\Route;

// Public certificate verification (no login, resolved by code across institutes). Already under throttle:public; misses are
// throttled harder inside the controller. Codes use the A-Z/2-7 alphabet; any other shape gets the same "not found" page.
Route::get('/c/{code}', [PublicVerifyController::class, 'show'])->where('code', '[A-Za-z0-9_\-]{1,40}')->middleware('throttle:60,1')->name('certificates.public.verify');
Route::get('/c/{code}/pdf', [PublicVerifyController::class, 'pdf'])->where('code', '[A-Za-z0-9_\-]{1,40}')->middleware('throttle:20,1')->name('certificates.public.pdf');
