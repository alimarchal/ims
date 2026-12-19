<?php

use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\GlobalSearchController;
use App\Http\Controllers\Dashboard\ReportController;
use App\Http\Controllers\Dashboard\ReportViewController;
use Illuminate\Support\Facades\Route;

/*
 | Dashboard, reports and global search (module "dashboard"). Loaded inside web + auth + password.current.
 | The `dashboard` name defined here replaces the core fallback (routes/web.php only registers it when missing).
 */
Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');
Route::get('/dashboard/insights', [DashboardController::class, 'insights'])->middleware(['permission:dashboard.view', 'throttle:20,1'])->name('dashboard.insights');

Route::get('/search', GlobalSearchController::class)->middleware(['permission:search.use', 'throttle:60,1'])->name('search');

Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->middleware('permission:reports.view')->name('index');

    Route::get('/views', [ReportViewController::class, 'index'])->middleware('permission:reports.view')->name('views.index');
    Route::post('/views', [ReportViewController::class, 'store'])->middleware('permission:reports.view')->name('views.store');
    Route::delete('/views/{id}', [ReportViewController::class, 'destroy'])->middleware('permission:reports.view')->where('id', '[A-Za-z0-9._-]+')->name('views.destroy');

    Route::get('/{report}/export', [ReportController::class, 'export'])->middleware(['permission:reports.export', 'throttle:20,1'])->where('report', '[a-z0-9-]+')->name('export');
    Route::get('/{report}', [ReportController::class, 'show'])->middleware('permission:reports.view')->where('report', '[a-z0-9-]+')->name('show');
});
