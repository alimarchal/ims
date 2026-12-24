<?php

use App\Http\Controllers\Collections\DeskController;
use App\Http\Controllers\Collections\PromiseController;
use App\Http\Controllers\Collections\ReminderController;
use Illuminate\Support\Facades\Route;

// Today desk (module manifest: config/modules/collections.php). Loaded inside web + auth + password.current.
Route::prefix('collections')->name('collections.')->group(function () {
    Route::get('/', [DeskController::class, 'index'])->middleware('permission:collections.view')->name('index');
    Route::get('/upcoming', [DeskController::class, 'upcoming'])->middleware('permission:collections.view')->name('upcoming');
    Route::get('/sheet.pdf', [DeskController::class, 'sheet'])->middleware(['permission:collections.view', 'throttle:60,1,collections-sheet'])->name('sheet');
    Route::post('/remind', [ReminderController::class, 'store'])->middleware(['permission:collections.remind', 'throttle:20,1,collections-remind'])->name('remind');
    Route::post('/promises', [PromiseController::class, 'store'])->middleware(['permission:collections.promise', 'throttle:60,1,collections-promises-store'])->name('promises.store');
    Route::delete('/promises/{promise}', [PromiseController::class, 'destroy'])->middleware('permission:collections.promise')->whereUuid('promise')->name('promises.destroy');
});
