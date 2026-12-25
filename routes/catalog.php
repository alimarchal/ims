<?php

use App\Http\Controllers\Catalog\AcademicsController;
use App\Http\Controllers\Catalog\CalendarController;
use App\Http\Controllers\Catalog\CatalogImportController;
use App\Http\Controllers\Catalog\CourseController;
use App\Http\Controllers\Catalog\DiscountSchemeController;
use App\Http\Controllers\Catalog\FeeRateController;
use App\Http\Controllers\Catalog\FeeRevisionController;
use App\Http\Controllers\Catalog\FeeTypeController;
use App\Http\Controllers\Catalog\PacePlanController;
use App\Http\Controllers\Catalog\PriceListController;
use App\Http\Controllers\Catalog\ProgramController;
use App\Http\Controllers\Catalog\RoomController;
use Illuminate\Support\Facades\Route;

// Catalog, fees and calendar (manifest: config/modules/catalog.php). Loaded inside web + auth + password.current.
// Every route names its permission; models bind by uuid and are tenant scoped (a foreign id is a 404).

Route::prefix('academics')->name('catalog.')->group(function () {
    Route::get('/', [AcademicsController::class, 'index'])->middleware('permission:catalog.view')->name('home');

    Route::get('/courses', [CourseController::class, 'index'])->middleware('permission:catalog.view')->name('courses.index');
    Route::post('/courses', [CourseController::class, 'store'])->middleware('permission:catalog.manage')->name('courses.store');
    Route::put('/courses/{course}', [CourseController::class, 'update'])->middleware('permission:catalog.manage')->whereUuid('course')->name('courses.update');
    Route::patch('/courses/{course}/status', [CourseController::class, 'status'])->middleware('permission:catalog.manage')->whereUuid('course')->name('courses.status');

    Route::get('/programs', [ProgramController::class, 'index'])->middleware('permission:catalog.view')->name('programs.index');
    Route::post('/programs', [ProgramController::class, 'store'])->middleware('permission:catalog.manage')->name('programs.store');
    Route::get('/programs/{program}', [ProgramController::class, 'show'])->middleware('permission:catalog.view')->whereUuid('program')->name('programs.show');
    Route::put('/programs/{program}', [ProgramController::class, 'update'])->middleware('permission:catalog.manage')->whereUuid('program')->name('programs.update');
    Route::put('/programs/{program}/composition', [ProgramController::class, 'composition'])->middleware('permission:catalog.manage')->whereUuid('program')->name('programs.composition');
    Route::put('/programs/{program}/courses', [ProgramController::class, 'courses'])->middleware('permission:catalog.manage')->whereUuid('program')->name('programs.courses');
    Route::patch('/programs/{program}/status', [ProgramController::class, 'status'])->middleware('permission:catalog.manage')->whereUuid('program')->name('programs.status');

    Route::get('/pace-plans', [PacePlanController::class, 'index'])->middleware('permission:catalog.view')->name('pace-plans.index');
    Route::post('/pace-plans', [PacePlanController::class, 'store'])->middleware('permission:catalog.manage')->name('pace-plans.store');
    Route::put('/pace-plans/{pacePlan}', [PacePlanController::class, 'update'])->middleware('permission:catalog.manage')->whereUuid('pacePlan')->name('pace-plans.update');
    Route::patch('/pace-plans/{pacePlan}/status', [PacePlanController::class, 'status'])->middleware('permission:catalog.manage')->whereUuid('pacePlan')->name('pace-plans.status');

    Route::get('/import', [CatalogImportController::class, 'index'])->middleware('permission:catalog.manage')->name('import');
    Route::get('/import/template', [CatalogImportController::class, 'download'])->middleware('permission:catalog.manage')->name('import.template');
    Route::post('/import/preview', [CatalogImportController::class, 'preview'])->middleware('permission:catalog.manage')->name('import.preview');
    Route::get('/import/{token}', [CatalogImportController::class, 'show'])->middleware('permission:catalog.manage')->where('token', '[a-z0-9]{40}')->name('import.show');
    Route::post('/import/{token}/apply', [CatalogImportController::class, 'apply'])->middleware('permission:catalog.manage')->where('token', '[a-z0-9]{40}')->name('import.apply');
    Route::delete('/import/{token}', [CatalogImportController::class, 'cancel'])->middleware('permission:catalog.manage')->where('token', '[a-z0-9]{40}')->name('import.cancel');
    Route::get('/export', [CatalogImportController::class, 'download'])->middleware('permission:catalog.view')->name('export');

    Route::put('/rooms/rules', [RoomController::class, 'saveRules'])->middleware('permission:catalog.manage')->name('rooms.rules');
    Route::get('/rooms', [RoomController::class, 'index'])->middleware('permission:catalog.view')->name('rooms.index');
    Route::post('/rooms', [RoomController::class, 'storeRoom'])->middleware('permission:catalog.manage')->name('rooms.store');
    Route::put('/rooms/{room}', [RoomController::class, 'updateRoom'])->middleware('permission:catalog.manage')->whereUuid('room')->name('rooms.update');
    Route::patch('/rooms/{room}/status', [RoomController::class, 'roomStatus'])->middleware('permission:catalog.manage')->whereUuid('room')->name('rooms.status');
    Route::post('/slots', [RoomController::class, 'storeSlot'])->middleware('permission:catalog.manage')->name('slots.store');
    Route::put('/slots/{slot}', [RoomController::class, 'updateSlot'])->middleware('permission:catalog.manage')->whereUuid('slot')->name('slots.update');
    Route::patch('/slots/{slot}/status', [RoomController::class, 'slotStatus'])->middleware('permission:catalog.manage')->whereUuid('slot')->name('slots.status');
});

Route::prefix('calendar')->name('calendar.')->group(function () {
    Route::get('/', [CalendarController::class, 'index'])->middleware('permission:calendar.view')->name('index');
    Route::post('/preview', [CalendarController::class, 'preview'])->middleware('permission:calendar.manage')->name('preview');
    Route::post('/holidays', [CalendarController::class, 'store'])->middleware('permission:calendar.manage')->name('holidays.store');
    Route::put('/holidays/{holiday}', [CalendarController::class, 'update'])->middleware('permission:calendar.manage')->whereUuid('holiday')->name('holidays.update');
    Route::delete('/holidays/{holiday}', [CalendarController::class, 'destroy'])->middleware('permission:calendar.manage')->whereUuid('holiday')->name('holidays.destroy');
    Route::post('/holidays/{holiday}/confirm', [CalendarController::class, 'confirm'])->middleware('permission:calendar.manage')->whereUuid('holiday')->name('holidays.confirm');
    Route::put('/weekly-off', [CalendarController::class, 'weeklyOff'])->middleware('permission:calendar.manage')->name('weekly-off');
    Route::post('/load-pakistan', [CalendarController::class, 'loadPakistan'])->middleware('permission:calendar.manage')->name('load-pakistan');
});

Route::prefix('fees')->name('fees.')->group(function () {
    Route::get('/rates', [FeeRateController::class, 'index'])->middleware('permission:fees.view')->name('rates.index');
    Route::post('/rates', [FeeRateController::class, 'store'])->middleware('permission:fees.rates.manage')->name('rates.store');
    Route::put('/rates/{rate}', [FeeRateController::class, 'update'])->middleware('permission:fees.rates.manage')->whereUuid('rate')->name('rates.update');
    Route::delete('/rates/{rate}', [FeeRateController::class, 'destroy'])->middleware('permission:fees.rates.manage')->whereUuid('rate')->name('rates.destroy');

    Route::get('/types', [FeeTypeController::class, 'index'])->middleware('permission:fees.view')->name('types.index');
    Route::post('/types', [FeeTypeController::class, 'store'])->middleware('permission:fees.rates.manage')->name('types.store');
    Route::put('/types/{feeType}', [FeeTypeController::class, 'update'])->middleware('permission:fees.rates.manage')->whereUuid('feeType')->name('types.update');
    Route::patch('/types/{feeType}/status', [FeeTypeController::class, 'status'])->middleware('permission:fees.rates.manage')->whereUuid('feeType')->name('types.status');
    Route::post('/late-fee-rules', [FeeTypeController::class, 'storeLateRule'])->middleware('permission:fees.rates.manage')->name('late-rules.store');

    Route::get('/discounts', [DiscountSchemeController::class, 'index'])->middleware('permission:fees.view')->name('discounts.index');
    Route::post('/discounts', [DiscountSchemeController::class, 'store'])->middleware('permission:fees.discounts.manage')->name('discounts.store');
    Route::put('/discounts/{scheme}', [DiscountSchemeController::class, 'update'])->middleware('permission:fees.discounts.manage')->whereUuid('scheme')->name('discounts.update');
    Route::patch('/discounts/{scheme}/status', [DiscountSchemeController::class, 'status'])->middleware('permission:fees.discounts.manage')->whereUuid('scheme')->name('discounts.status');

    Route::get('/price-list', [PriceListController::class, 'index'])->middleware('permission:fees.view')->name('price-list');

    Route::get('/revisions', [FeeRevisionController::class, 'index'])->middleware('permission:fees.view')->name('revisions.index');
    Route::get('/revisions/new', [FeeRevisionController::class, 'create'])->middleware('permission:fees.revise')->name('revisions.create');
    Route::post('/revisions/preview', [FeeRevisionController::class, 'preview'])->middleware('permission:fees.revise')->name('revisions.preview');
    Route::get('/revisions/students', [FeeRevisionController::class, 'students'])->middleware('permission:fees.revise')->name('revisions.students');
    Route::post('/revisions', [FeeRevisionController::class, 'store'])->middleware('permission:fees.revise')->name('revisions.store');
    Route::get('/revisions/{revision}', [FeeRevisionController::class, 'show'])->middleware('permission:fees.view')->whereUuid('revision')->name('revisions.show');
    Route::post('/revisions/{revision}/undo', [FeeRevisionController::class, 'undo'])->middleware('permission:fees.revise')->whereUuid('revision')->name('revisions.undo');
});
