<?php

use App\Http\Controllers\Online\PublicPageController;
use App\Http\Controllers\Online\PublicSubmitController;
use Illuminate\Support\Facades\Route;

// PUBLIC campaign pages (no login; already under throttle:public). Each throttle has its own prefix: unnamed throttles
// otherwise share one counter per IP, so page views would use up the form-post allowance. The institute and branch come from the link code only.
// /j/{code}[/{page}] registration, booking, course list; /r/{token} registration status; /a/{token} manage a booked visit.
$code = '[A-Za-z0-9]{4,16}';
$token = '[A-Za-z0-9_\-]{32}';

Route::get('/j/{code}', [PublicPageController::class, 'show'])->where('code', $code)->middleware('throttle:60,1,online-page')->name('online.public.show');
Route::get('/j/{code}/slots', [PublicPageController::class, 'slots'])->where('code', $code)->middleware('throttle:60,1,online-slots')->name('online.public.slots');
Route::post('/j/{code}/coupon', [PublicPageController::class, 'coupon'])->where('code', $code)->middleware('throttle:20,1,online-coupon')->name('online.public.coupon');
Route::post('/j/{code}/register', [PublicSubmitController::class, 'register'])->where('code', $code)->middleware('throttle:10,1,online-post')->name('online.public.register');
Route::post('/j/{code}/book', [PublicSubmitController::class, 'book'])->where('code', $code)->middleware('throttle:10,1,online-post')->name('online.public.book');
Route::get('/j/{code}/{page}', [PublicPageController::class, 'show'])->where(['code' => $code, 'page' => 'register|book|courses'])->middleware('throttle:60,1,online-page')->name('online.public.page');

Route::get('/r/{token}', [PublicPageController::class, 'status'])->where('token', $token)->middleware('throttle:30,1,online-status')->name('online.public.status');
Route::get('/a/{token}', [PublicPageController::class, 'booking'])->where('token', $token)->middleware('throttle:30,1,online-status')->name('online.public.booking');
Route::get('/a/{token}/slots', [PublicPageController::class, 'bookingSlots'])->where('token', $token)->middleware('throttle:60,1,online-slots')->name('online.public.booking.slots');
Route::post('/a/{token}/reschedule', [PublicPageController::class, 'reschedule'])->where('token', $token)->middleware('throttle:10,1,online-manage')->name('online.public.booking.reschedule');
Route::post('/a/{token}/cancel', [PublicPageController::class, 'cancel'])->where('token', $token)->middleware('throttle:10,1,online-manage')->name('online.public.booking.cancel');
