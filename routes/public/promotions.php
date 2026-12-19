<?php

use App\Http\Controllers\Promotions\PublicOfferController;
use Illuminate\Support\Facades\Route;

// Public offer page (no login): validity only, never any person's data. Already under throttle:public.
Route::get('/o/{code}', [PublicOfferController::class, 'show'])->where('code', '[A-Za-z0-9_\-]{1,40}')->middleware('throttle:60,1')->name('promotions.public');
