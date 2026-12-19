<?php

use App\Http\Controllers\Promotions\CardController;
use App\Http\Controllers\Promotions\CouponController;
use App\Http\Controllers\Promotions\OfferController;
use App\Http\Controllers\Promotions\SendController;
use Illuminate\Support\Facades\Route;

// Offers & coupons (manifest: config/modules/promotions.php). Loaded inside web + auth + password.current. The public offer page
// `/o/{code}` lives in routes/public/promotions.php.
Route::prefix('promotions')->name('promotions.')->group(function () {
    Route::get('/', [OfferController::class, 'index'])->middleware('permission:promotions.view')->name('index');
    Route::get('/offers/create', [OfferController::class, 'create'])->middleware('permission:promotions.manage')->name('create');
    Route::post('/offers', [OfferController::class, 'store'])->middleware('permission:promotions.manage')->name('store');
    Route::get('/offers/{offer}', [OfferController::class, 'show'])->middleware('permission:promotions.view')->whereUuid('offer')->name('show');
    Route::get('/offers/{offer}/edit', [OfferController::class, 'edit'])->middleware('permission:promotions.manage')->whereUuid('offer')->name('edit');
    Route::put('/offers/{offer}', [OfferController::class, 'update'])->middleware('permission:promotions.manage')->whereUuid('offer')->name('update');
    Route::post('/offers/{offer}/pause', [OfferController::class, 'pause'])->middleware('permission:promotions.manage')->whereUuid('offer')->name('pause');
    Route::delete('/offers/{offer}', [OfferController::class, 'destroy'])->middleware('permission:promotions.manage')->whereUuid('offer')->name('destroy');

    Route::post('/offers/{offer}/coupons', [CouponController::class, 'store'])->middleware('permission:promotions.manage')->whereUuid('offer')->name('coupons.store');
    Route::post('/coupons/{coupon}/void', [CouponController::class, 'void'])->middleware('permission:promotions.manage')->whereUuid('coupon')->name('coupons.void');
    Route::get('/coupons/check', [CouponController::class, 'check'])->middleware(['permission:enrollments.create', 'throttle:60,1'])->name('coupons.check');

    Route::get('/offers/{offer}/cards.pdf', [CardController::class, 'sheet'])->middleware('permission:promotions.view')->whereUuid('offer')->name('cards.sheet');
    Route::get('/offers/{offer}/card-preview.{ext}', [CardController::class, 'preview'])->middleware('permission:promotions.view')->whereUuid('offer')->whereIn('ext', ['png', 'pdf'])->name('cards.preview');
    Route::get('/coupons/{coupon}/card.{ext}', [CardController::class, 'single'])->middleware('permission:promotions.view')->whereUuid('coupon')->whereIn('ext', ['png', 'pdf'])->name('cards.single');

    Route::get('/send', [SendController::class, 'create'])->middleware('permission:promotions.send')->name('send');
    Route::get('/send/people', [SendController::class, 'people'])->middleware('permission:promotions.send')->name('send.people');
    Route::post('/send/preview', [SendController::class, 'preview'])->middleware('permission:promotions.send')->name('send.preview');
    Route::post('/send', [SendController::class, 'store'])->middleware('permission:promotions.send')->name('send.store');
});
