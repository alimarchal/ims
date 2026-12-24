<?php

use App\Http\Controllers\Payroll\AbsenceController;
use App\Http\Controllers\Payroll\AdvanceController;
use App\Http\Controllers\Payroll\MyPayslipController;
use App\Http\Controllers\Payroll\PaySetupController;
use App\Http\Controllers\Payroll\ReportController;
use App\Http\Controllers\Payroll\RunController;
use App\Http\Controllers\Payroll\SettingsController;
use App\Http\Controllers\Payroll\StaffController;
use Illuminate\Support\Facades\Route;

// Payroll & teacher pay (module manifest: config/modules/payroll.php). Loaded inside web + auth + password.current.
// Every model is bound by uuid under the tenant scopes (another branch / company = 404); a run's line must belong to the run.

Route::prefix('payroll')->name('payroll.')->group(function () {
    // a teacher's own payslips (approved payrolls only)
    Route::get('/my', [MyPayslipController::class, 'index'])->middleware('permission:payroll.own')->name('my');
    Route::get('/my/{line}/pdf', [MyPayslipController::class, 'pdf'])->middleware('permission:payroll.own')->whereUuid('line')->name('my.pdf');

    Route::get('/', [RunController::class, 'index'])->middleware('permission:payroll.view')->name('runs.index');
    Route::post('/runs', [RunController::class, 'store'])->middleware(['permission:payroll.manage', 'throttle:20,1,payroll-runs-store'])->name('runs.store');
    Route::post('/settings', [SettingsController::class, 'update'])->middleware('permission:payroll.rules.manage')->name('settings');

    Route::prefix('runs/{run}')->name('runs.')->whereUuid('run')->group(function () {
        Route::get('/', [RunController::class, 'show'])->middleware('permission:payroll.view')->name('show');
        Route::get('/lines/{line}/basis', [RunController::class, 'basis'])->middleware('permission:payroll.view')->whereUuid('line')->scopeBindings()->name('basis');
        Route::post('/recalculate', [RunController::class, 'recalculate'])->middleware(['permission:payroll.manage', 'throttle:20,1,payroll-recalculate'])->name('recalculate');
        Route::post('/lines/{line}/adjust', [RunController::class, 'adjust'])->middleware('permission:payroll.manage')->whereUuid('line')->scopeBindings()->name('adjust');
        Route::post('/lines/{line}/leave-out', [RunController::class, 'leaveOut'])->middleware('permission:payroll.manage')->whereUuid('line')->scopeBindings()->name('leave-out');
        Route::delete('/lines/{line}/leave-out/{student}', [RunController::class, 'putBack'])->middleware('permission:payroll.manage')->whereUuid(['line', 'student'])->scopeBindings()->name('put-back');
        Route::post('/by-hand', [RunController::class, 'addByHand'])->middleware('permission:payroll.manage')->name('by-hand');
        Route::post('/lines/{line}/hand', [RunController::class, 'byHand'])->middleware('permission:payroll.manage')->whereUuid('line')->scopeBindings()->name('hand');
        Route::delete('/lines/{line}/hand', [RunController::class, 'automatic'])->middleware('permission:payroll.manage')->whereUuid('line')->scopeBindings()->name('hand.destroy');
        Route::post('/lines/{line}/approve-alone', [RunController::class, 'approveAlone'])->middleware(['permission:payroll.approve', 'throttle:20,1,payroll-post'])->whereUuid('line')->scopeBindings()->name('approve-alone');
        Route::delete('/items/{item}', [RunController::class, 'removeAdjustment'])->middleware('permission:payroll.manage')->whereUuid('item')->name('items.destroy');
        Route::post('/post', [RunController::class, 'post'])->middleware(['permission:payroll.approve', 'throttle:20,1,payroll-post'])->name('post');
        Route::post('/unpost', [RunController::class, 'unpost'])->middleware(['permission:payroll.approve', 'throttle:20,1,payroll-unpost'])->name('unpost');
        Route::delete('/', [RunController::class, 'destroy'])->middleware('permission:payroll.manage')->name('destroy');
        Route::post('/lines/{line}/pay', [RunController::class, 'pay'])->middleware(['permission:payroll.pay', 'throttle:60,1,payroll-pay'])->whereUuid('line')->scopeBindings()->name('pay');
        Route::post('/pay-all', [RunController::class, 'payAll'])->middleware(['permission:payroll.pay', 'throttle:10,1,payroll-pay-all'])->name('pay-all');
        Route::get('/payslips.pdf', [RunController::class, 'payslips'])->middleware('permission:payroll.view')->name('payslips');
        Route::get('/summary.pdf', [RunController::class, 'summary'])->middleware('permission:payroll.view')->name('summary');
        Route::get('/export.csv', [RunController::class, 'export'])->middleware('permission:payroll.view')->name('export');
    });

    Route::get('/weights/{item}', [SettingsController::class, 'weights'])->middleware('permission:payroll.rules.manage')->whereUuid('item')->name('weights');
    Route::post('/weights/{item}', [SettingsController::class, 'saveWeights'])->middleware('permission:payroll.rules.manage')->whereUuid('item')->name('weights.save');

    Route::get('/staff', [StaffController::class, 'index'])->middleware('permission:payroll.view')->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->middleware('permission:payroll.rules.manage')->name('staff.store');
    Route::prefix('staff/{profile}')->name('staff.')->whereUuid('profile')->group(function () {
        Route::get('/', [StaffController::class, 'show'])->middleware('permission:payroll.view')->name('show');
        Route::put('/', [StaffController::class, 'update'])->middleware('permission:payroll.rules.manage')->name('update');
        Route::post('/setup', [PaySetupController::class, 'save'])->middleware('permission:payroll.rules.manage')->name('setup');
        Route::post('/example', [PaySetupController::class, 'example'])->middleware(['permission:payroll.rules.manage', 'throttle:240,1,payroll-example'])->name('example');
        Route::get('/students', [PaySetupController::class, 'students'])->middleware('permission:payroll.rules.manage')->name('students');
        Route::post('/absences', [StaffController::class, 'storeAbsence'])->middleware('permission:payroll.manage')->name('absences.store');
        Route::post('/advances', [StaffController::class, 'storeAdvance'])->middleware(['permission:payroll.pay', 'throttle:30,1,payroll-advances-store'])->name('advances.store');
        Route::post('/security-refund', [StaffController::class, 'refundSecurity'])->middleware(['permission:payroll.pay', 'throttle:20,1,payroll-security-refund'])->name('security.refund');
        Route::get('/statement.pdf', [StaffController::class, 'statement'])->middleware('permission:payroll.view')->name('statement');
    });
    Route::post('/item-types', [PaySetupController::class, 'storeType'])->middleware('permission:payroll.rules.manage')->name('item-types.store');
    Route::put('/item-types/{type}', [PaySetupController::class, 'updateType'])->middleware('permission:payroll.rules.manage')->whereUuid('type')->name('item-types.update');
    Route::post('/advances/{advance}/void', [StaffController::class, 'voidAdvance'])->middleware('permission:payroll.pay')->whereUuid('advance')->name('advances.void');

    Route::get('/advances', [AdvanceController::class, 'index'])->middleware('permission:payroll.view')->name('advances.index');
    Route::get('/absences', [AbsenceController::class, 'index'])->middleware('permission:payroll.view')->name('absences.index');
    Route::post('/absences', [AbsenceController::class, 'store'])->middleware('permission:payroll.manage')->name('absences.store');
    Route::delete('/absences/{absence}', [AbsenceController::class, 'destroy'])->middleware('permission:payroll.manage')->whereUuid('absence')->name('absences.destroy');

    Route::post('/leaves', [AbsenceController::class, 'storeLeave'])->middleware('permission:payroll.manage')->name('leaves.store');
    Route::delete('/leaves/{leave}', [AbsenceController::class, 'destroyLeave'])->middleware('permission:payroll.manage')->whereUuid('leave')->name('leaves.destroy');

    Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:payroll.view')->name('reports');
    Route::get('/reports/export.csv', [ReportController::class, 'export'])->middleware('permission:payroll.view')->name('reports.export');
});
