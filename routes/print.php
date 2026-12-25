<?php

use App\Http\Controllers\Printing\ListPrintController;
use Illuminate\Support\Facades\Route;

/*
 | Print of any list screen (docs: ListPrintController). Signed-in only: the rows come from the list page the user has open, which
 | has its own permission; nothing is read here.
 */
Route::prefix('print/list')->name('print.')->group(function () {
    Route::post('/', [ListPrintController::class, 'store'])->middleware('throttle:60,1,print-list-store')->name('list.store');
    Route::get('/{job}', [ListPrintController::class, 'show'])->middleware('throttle:240,1,print-list-show')->where('job', '[A-Za-z0-9]{40}')->name('list');
});
