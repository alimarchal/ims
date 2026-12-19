<?php

use App\Http\Controllers\Certificates\Api\VerifyApiController;
use Illuminate\Support\Facades\Route;

// Public JSON verification API (non-sensitive fields only, CORS open, throttled). No authentication by design.
Route::prefix('v1/certificates')->group(function () {
    Route::get('/verify/{code}', [VerifyApiController::class, 'show'])->where('code', '[A-Za-z0-9_\-]{1,40}')->middleware('throttle:60,1')->name('certificates.api.verify');
    Route::options('/verify/{code}', [VerifyApiController::class, 'options'])->where('code', '[A-Za-z0-9_\-]{1,40}');
});
