<?php

use App\Http\Controllers\Messaging\RuleController;
use App\Http\Controllers\Reporting\BuilderController;
use App\Http\Controllers\Reporting\BusinessController;
use App\Http\Controllers\Reporting\FeeDayController;
use App\Http\Controllers\Reporting\MatrixController;
use App\Http\Controllers\Reporting\ReminderPlanController;
use App\Http\Controllers\Reporting\ReportPdfController;
use Illuminate\Support\Facades\Route;

/*
 | Reporting module (docs/guides/reports.md). Loaded inside web + auth + password.current; every route declares its permission.
 */
Route::prefix('reporting')->name('reporting.')->group(function () {
    Route::middleware('permission:reports.matrix')->group(function () {
        Route::get('/matrix', [MatrixController::class, 'index'])->name('matrix');
        Route::get('/matrix/cell', [MatrixController::class, 'cell'])->middleware('throttle:120,1,reporting-matrix-cell')->name('matrix.cell');
        Route::get('/matrix/pdf', [MatrixController::class, 'pdf'])->middleware('throttle:60,1,reporting-matrix-pdf')->name('matrix.pdf');
        Route::get('/matrix/export', [MatrixController::class, 'export'])->middleware('throttle:20,1,reporting-matrix-export')->name('matrix.export');
    });
    Route::post('/matrix/settings', [MatrixController::class, 'settings'])->middleware('permission:settings.manage')->name('matrix.settings');

    Route::middleware('permission:reports.fee_day')->group(function () {
        Route::get('/fee-day', [FeeDayController::class, 'index'])->name('fee-day');
        Route::get('/fee-day/print', [FeeDayController::class, 'print'])->middleware('throttle:60,1,reporting-fee-day-print')->name('fee-day.print');
        Route::post('/fee-day/print', [FeeDayController::class, 'prepare'])->middleware('throttle:60,1,reporting-fee-day-prepare')->name('fee-day.prepare');
        Route::get('/fee-day/list', [FeeDayController::class, 'list'])->middleware('throttle:60,1,reporting-fee-day-list')->name('fee-day.list');
    });
    Route::post('/fee-day/send', [FeeDayController::class, 'send'])->middleware(['permission:reports.fee_day_send', 'throttle:30,1,reporting-fee-day-send'])->name('fee-day.send');

    Route::get('/reminders', [ReminderPlanController::class, 'index'])->middleware('permission:reminders.plan')->name('reminders');
    // rule CRUD is the Messaging RuleController (same validation, branch checks); here with reminders.manage
    Route::middleware('permission:reminders.manage')->group(function () {
        Route::post('/reminders/rules', [RuleController::class, 'store'])->name('reminders.rules.store');
        Route::put('/reminders/rules/{rule}', [RuleController::class, 'update'])->whereUuid('rule')->name('reminders.rules.update');
        Route::delete('/reminders/rules/{rule}', [RuleController::class, 'destroy'])->whereUuid('rule')->name('reminders.rules.destroy');
        Route::put('/reminders/students/{student}', [ReminderPlanController::class, 'student'])->whereUuid('student')->name('reminders.student');
    });

    Route::middleware('permission:reports.finance')->group(function () {
        Route::get('/business', [BusinessController::class, 'index'])->name('business');
        Route::get('/business/pdf', [BusinessController::class, 'pdf'])->middleware('throttle:60,1,reporting-business-pdf')->name('business.pdf');
    });
    // any registry report (Overview > Reports) as an A4 PDF, auto-fitted; same permission as its CSV
    Route::get('/reports/{report}/pdf', ReportPdfController::class)->middleware(['permission:reports.export', 'throttle:60,1,reporting-reports-pdf'])->where('report', '[a-z0-9-]+')->name('reports.pdf');

    Route::middleware('permission:reports.builder')->group(function () {
        Route::get('/builder', [BuilderController::class, 'index'])->name('builder');
        Route::get('/builder/run/{saved}', [BuilderController::class, 'run'])->whereUuid('saved')->name('builder.run');
        Route::get('/builder/run/{saved}/pdf', [BuilderController::class, 'pdf'])->whereUuid('saved')->middleware('throttle:60,1,reporting-builder-pdf')->name('builder.pdf');
        Route::get('/builder/run/{saved}/csv', [BuilderController::class, 'csv'])->whereUuid('saved')->middleware('throttle:20,1,reporting-builder-csv')->name('builder.csv');
    });
    Route::middleware('permission:reports.builder_manage')->group(function () {
        Route::get('/builder/new', [BuilderController::class, 'create'])->name('builder.create');
        Route::get('/builder/{saved}/edit', [BuilderController::class, 'edit'])->whereUuid('saved')->name('builder.edit');
        Route::post('/builder/preview', [BuilderController::class, 'preview'])->middleware('throttle:60,1,reporting-builder-preview')->name('builder.preview');
        Route::post('/builder', [BuilderController::class, 'store'])->name('builder.store');
        Route::put('/builder/{saved}', [BuilderController::class, 'update'])->whereUuid('saved')->name('builder.update');
        Route::delete('/builder/{saved}', [BuilderController::class, 'destroy'])->whereUuid('saved')->name('builder.destroy');
    });
});
