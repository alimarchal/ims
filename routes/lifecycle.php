<?php

use App\Http\Controllers\Lifecycle\HistoryController;
use App\Http\Controllers\Lifecycle\LifecycleController;
use App\Http\Controllers\Lifecycle\ReportController;
use Illuminate\Support\Facades\Route;

// Student lifecycle (manifest: config/modules/lifecycle.php). web + auth + password.current; uuid binding; every route has a permission.
Route::get('/lifecycle', [ReportController::class, 'index'])->middleware('permission:lifecycle.view')->name('lifecycle.report');

Route::prefix('lifecycle/enrollments/{enrollment}')->whereUuid('enrollment')->name('lifecycle.')->group(function () {
    Route::post('/preview', [LifecycleController::class, 'preview'])->middleware(['permission:lifecycle.manage', 'throttle:60,1,life-preview'])->name('preview');
    Route::post('/{action}', [LifecycleController::class, 'apply'])->middleware(['permission:lifecycle.manage', 'throttle:30,1,life-apply'])
        ->whereIn('action', ['freeze', 'inactive', 'rejoin', 'drop', 'complete'])->name('apply');
});

Route::prefix('students/{student}')->whereUuid('student')->name('students.')->group(function () {
    Route::get('/timeline', [HistoryController::class, 'timeline'])->middleware(['permission:students.view', 'throttle:120,1,life-timeline'])->name('timeline');
    Route::get('/academics', [HistoryController::class, 'academics'])->middleware(['permission:students.view', 'throttle:120,1,life-academics'])->name('academics');
    Route::get('/history.pdf', [HistoryController::class, 'pdf'])->middleware(['permission:students.view', 'throttle:20,1,life-pdf'])->name('history.pdf');
});
