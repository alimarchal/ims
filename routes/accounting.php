<?php

use App\Http\Controllers\Accounting\ChartController;
use App\Http\Controllers\Accounting\EntryController;
use App\Http\Controllers\Accounting\HomeController;
use App\Http\Controllers\Accounting\PeriodController;
use App\Http\Controllers\Accounting\ReportController;
use App\Http\Controllers\Accounting\VoucherController;
use Illuminate\Support\Facades\Route;

// Accounting module (manifest: config/modules/accounting.php). Loaded inside web + auth + password.current.
// Branch isolation is enforced by App\Services\Accounting\AccountingScope in every controller (other branch = 404).

$voucher = '[A-Z0-9][A-Z0-9-]{3,40}';

Route::prefix('accounting')->name('accounting.')->group(function () use ($voucher) {
    Route::get('/', HomeController::class)->middleware('permission:accounting.view')->name('home');

    Route::get('/money-in/create', [EntryController::class, 'createIn'])->middleware('permission:accounting.entries.create')->name('money-in.create');
    Route::post('/money-in', [EntryController::class, 'storeIn'])->middleware(['permission:accounting.entries.create', 'throttle:60,1,accounting-money-in-store'])->name('money-in.store');
    Route::get('/money-out/create', [EntryController::class, 'createOut'])->middleware('permission:accounting.entries.create')->name('money-out.create');
    Route::post('/money-out', [EntryController::class, 'storeOut'])->middleware(['permission:accounting.entries.create', 'throttle:60,1,accounting-money-out-store'])->name('money-out.store');
    Route::get('/transfers/create', [EntryController::class, 'createTransfer'])->middleware('permission:accounting.entries.create')->name('transfers.create');
    Route::post('/transfers', [EntryController::class, 'storeTransfer'])->middleware(['permission:accounting.entries.create', 'throttle:30,1,accounting-transfers-store'])->name('transfers.store');
    Route::get('/journals/create', [EntryController::class, 'createJournal'])->middleware('permission:accounting.vouchers.create')->name('journals.create');
    Route::post('/journals', [EntryController::class, 'storeJournal'])->middleware(['permission:accounting.vouchers.create', 'throttle:30,1,accounting-journals-store'])->name('journals.store');

    Route::get('/vouchers', [VoucherController::class, 'index'])->middleware('permission:accounting.view')->name('vouchers.index');
    Route::get('/vouchers/{voucher}', [VoucherController::class, 'show'])->middleware('permission:accounting.view')->where('voucher', $voucher)->name('vouchers.show');
    Route::get('/vouchers/{voucher}/pdf', [VoucherController::class, 'pdf'])->middleware('permission:accounting.view')->where('voucher', $voucher)->name('vouchers.pdf');
    Route::post('/vouchers/{voucher}/reverse', [VoucherController::class, 'reverse'])->middleware('permission:accounting.vouchers.reverse')->where('voucher', $voucher)->name('vouchers.reverse');
    Route::get('/vouchers/{voucher}/attachments/{file}', [VoucherController::class, 'attachment'])->middleware('permission:accounting.view')->where('voucher', $voucher)->whereNumber('file')->name('vouchers.attachment');

    Route::get('/chart', [ChartController::class, 'index'])->middleware('permission:accounting.view')->name('chart.index');
    Route::post('/chart', [ChartController::class, 'store'])->middleware('permission:accounting.chart.manage')->name('chart.store');

    Route::get('/periods', [PeriodController::class, 'index'])->middleware('permission:accounting.periods.manage')->name('periods.index');
    Route::post('/periods/{month}/close', [PeriodController::class, 'close'])->middleware('permission:accounting.periods.manage')->where('month', '\d{4}-\d{2}')->name('periods.close');
    Route::post('/periods/{month}/reopen', [PeriodController::class, 'reopen'])->middleware('permission:accounting.periods.manage')->where('month', '\d{4}-\d{2}')->name('periods.reopen');

    Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:accounting.reports.view')->name('reports.index');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->middleware('permission:accounting.reports.view')->where('report', '[a-z-]+')->name('reports.show');
    Route::get('/reports/{report}/export.{format}', [ReportController::class, 'export'])->middleware(['permission:accounting.reports.view', 'throttle:60,1,accounting-reports-export'])->where(['report' => '[a-z-]+', 'format' => 'csv|pdf'])->name('reports.export');
});
