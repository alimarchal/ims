<?php

use App\Http\Controllers\Billing\CashBookController;
use App\Http\Controllers\Billing\DefaulterController;
use App\Http\Controllers\Billing\EnrollmentController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\PaymentAttachmentController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\StatementController;
use Illuminate\Support\Facades\Route;

// Enrolment, scheduling & billing (module manifest: config/modules/billing.php). Loaded inside web + auth + password.current.
// Every model is bound by uuid under the tenant scopes (another branch / company = 404).

Route::prefix('enrollments')->name('enrollments.')->group(function () {
    Route::get('/', [EnrollmentController::class, 'index'])->middleware('permission:enrollments.view|schedule.view')->name('index');
    Route::get('/create', [EnrollmentController::class, 'create'])->middleware('permission:enrollments.create')->name('create');
    Route::get('/students', [EnrollmentController::class, 'students'])->middleware('permission:enrollments.create|payments.collect|invoices.view')->name('students');
    Route::get('/seats', [EnrollmentController::class, 'seats'])->middleware(['permission:enrollments.create', 'throttle:120,1'])->name('seats');
    Route::post('/preview', [EnrollmentController::class, 'preview'])->middleware(['permission:enrollments.create', 'throttle:120,1'])->name('preview');
    Route::post('/', [EnrollmentController::class, 'store'])->middleware('permission:enrollments.create')->name('store');
    Route::get('/{enrollment}', [EnrollmentController::class, 'show'])->middleware('permission:enrollments.view|schedule.view')->whereUuid('enrollment')->name('show');
    Route::post('/{enrollment}/shift', [EnrollmentController::class, 'shift'])->middleware('permission:schedule.shift')->whereUuid('enrollment')->name('shift');
    Route::get('/{enrollment}/schedule.pdf', [EnrollmentController::class, 'schedulePdf'])->middleware('permission:enrollments.view|schedule.view')->whereUuid('enrollment')->name('schedule-pdf');
});

Route::prefix('invoices')->name('invoices.')->group(function () {
    Route::get('/', [InvoiceController::class, 'index'])->middleware('permission:invoices.view')->name('index');
    Route::get('/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:invoices.view')->whereUuid('invoice')->name('show');
    Route::put('/{invoice}', [InvoiceController::class, 'update'])->middleware('permission:invoices.create')->whereUuid('invoice')->name('update');
    Route::post('/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('permission:invoices.create')->whereUuid('invoice')->name('issue');
    Route::post('/{invoice}/void', [InvoiceController::class, 'void'])->middleware('permission:invoices.void')->whereUuid('invoice')->name('void');
    Route::post('/{invoice}/waive-fine', [InvoiceController::class, 'waiveFine'])->middleware('permission:invoices.void')->whereUuid('invoice')->name('waive-fine');
    Route::post('/{invoice}/due-date', [InvoiceController::class, 'dueDate'])->middleware('permission:invoices.void')->whereUuid('invoice')->name('due-date');
    Route::get('/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware('permission:invoices.view')->whereUuid('invoice')->name('pdf');
});

Route::prefix('payments')->name('payments.')->group(function () {
    Route::get('/', [PaymentController::class, 'index'])->middleware('permission:payments.view')->name('index');
    Route::get('/collect', [PaymentController::class, 'collect'])->middleware('permission:payments.collect')->name('collect');
    Route::get('/dues/{student}', [PaymentController::class, 'duesJson'])->middleware('permission:payments.collect')->whereUuid('student')->name('dues');
    Route::post('/', [PaymentController::class, 'store'])->middleware(['permission:payments.collect', 'throttle:60,1'])->name('store');
    Route::post('/apply-credit/{student}', [PaymentController::class, 'applyCredit'])->middleware('permission:payments.collect')->whereUuid('student')->name('apply-credit');
    Route::get('/{payment}', [PaymentController::class, 'show'])->middleware('permission:payments.view')->whereUuid('payment')->name('show');
    Route::post('/{payment}/void', [PaymentController::class, 'void'])->middleware('permission:payments.void')->whereUuid('payment')->name('void');
    Route::post('/{payment}/refund', [PaymentController::class, 'refund'])->middleware('permission:payments.refund')->whereUuid('payment')->name('refund');
    Route::post('/{payment}/refunds/{refund}/void', [PaymentController::class, 'voidRefund'])->middleware('permission:payments.void')->whereUuid(['payment', 'refund'])->name('refunds.void');
    Route::post('/{payment}/attachments', [PaymentAttachmentController::class, 'store'])->middleware(['permission:payments.collect', 'throttle:60,1'])->whereUuid('payment')->name('attachments.store');
    Route::get('/{payment}/attachments/{attachment}', [PaymentAttachmentController::class, 'show'])->middleware('permission:payments.view|payments.collect')->whereUuid(['payment', 'attachment'])->name('attachments.show');
    Route::get('/{payment}/pdf', [PaymentController::class, 'pdf'])->middleware('permission:payments.view|payments.collect')->whereUuid('payment')->name('pdf');
});

Route::prefix('billing')->name('billing.')->group(function () {
    Route::get('/students/{student}/statement', [StatementController::class, 'show'])->middleware('permission:invoices.view|payments.view')->whereUuid('student')->name('statement');
    Route::get('/students/{student}/statement.pdf', [StatementController::class, 'pdf'])->middleware('permission:invoices.view|payments.view')->whereUuid('student')->name('statement-pdf');
    Route::get('/defaulters', [DefaulterController::class, 'index'])->middleware('permission:invoices.view')->name('defaulters');
    Route::post('/defaulters/{student}/remind', [DefaulterController::class, 'remind'])->middleware(['permission:invoices.view', 'throttle:30,1'])->whereUuid('student')->name('remind');
});

Route::prefix('cashbook')->name('cashbook.')->group(function () {
    Route::get('/', [CashBookController::class, 'index'])->middleware('permission:cashbook.view')->name('index');
    Route::post('/close', [CashBookController::class, 'close'])->middleware('permission:cashbook.close')->name('close');
    Route::post('/reopen', [CashBookController::class, 'reopen'])->middleware('permission:cashbook.reopen')->name('reopen');
    Route::get('/pdf', [CashBookController::class, 'pdf'])->middleware('permission:cashbook.view')->name('pdf');
});
