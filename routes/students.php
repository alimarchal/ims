<?php

use App\Http\Controllers\Students\CardController;
use App\Http\Controllers\Students\DocumentController;
use App\Http\Controllers\Students\ExportController;
use App\Http\Controllers\Students\NoteController;
use App\Http\Controllers\Students\PrintController;
use App\Http\Controllers\Students\StudentController;
use App\Http\Controllers\Students\TransferController;
use Illuminate\Support\Facades\Route;

// Students & admissions (manifest: config/modules/students.php). Loaded inside web + auth + password.current (tenant resolved).
// Every route declares its permission; students are bound by uuid and resolved through StudentAccess (tenant + teacher scope).

Route::prefix('students')->name('students.')->group(function () {
    Route::get('/', [StudentController::class, 'index'])->middleware('permission:students.view')->name('index');
    Route::get('/export', ExportController::class)->middleware('permission:students.export')->name('export');
    Route::get('/create', [StudentController::class, 'create'])->middleware('permission:students.create')->name('create');
    Route::post('/check-duplicates', [StudentController::class, 'checkDuplicates'])->middleware(['permission:students.create|students.update', 'throttle:60,1'])->name('check-duplicates');
    Route::post('/', [StudentController::class, 'store'])->middleware('permission:students.create')->name('store');
    Route::get('/cards', [CardController::class, 'sheet'])->middleware(['permission:students.view', 'throttle:20,1'])->name('cards.sheet');
    Route::get('/cards/settings', [CardController::class, 'edit'])->middleware('permission:settings.manage')->name('cards.settings');
    Route::put('/cards/settings', [CardController::class, 'update'])->middleware('permission:settings.manage')->name('cards.settings.update');
    Route::delete('/cards/settings', [CardController::class, 'reset'])->middleware('permission:settings.manage')->name('cards.settings.reset');
    Route::post('/cards/settings/preview', [CardController::class, 'preview'])->middleware(['permission:settings.manage', 'throttle:90,1'])->name('cards.settings.preview');
    Route::get('/card/{token}', [StudentController::class, 'card'])->middleware('permission:students.view')->where('token', 'S1\.[A-Za-z0-9_-]{22}\.[A-Za-z0-9_-]{16}')->name('card');

    Route::prefix('{student}')->whereUuid('student')->group(function () {
        Route::get('/', [StudentController::class, 'show'])->middleware('permission:students.view')->name('show');
        Route::get('/edit', [StudentController::class, 'edit'])->middleware('permission:students.update')->name('edit');
        Route::put('/', [StudentController::class, 'update'])->middleware('permission:students.update')->name('update');
        Route::put('/contacts', [StudentController::class, 'updateContacts'])->middleware('permission:students.update')->name('contacts.update');
        Route::put('/guardians', [StudentController::class, 'updateGuardians'])->middleware('permission:students.update')->name('guardians.update');
        Route::post('/status', [StudentController::class, 'changeStatus'])->middleware('permission:students.update')->name('status');
        Route::delete('/', [StudentController::class, 'destroy'])->middleware('permission:students.delete')->name('destroy');
        Route::post('/restore', [StudentController::class, 'restore'])->middleware('permission:students.delete')->name('restore');

        Route::get('/transfer', [TransferController::class, 'create'])->middleware('permission:students.transfer')->name('transfer.create');
        Route::post('/transfer', [TransferController::class, 'store'])->middleware('permission:students.transfer')->name('transfer.store');

        Route::post('/notes', [NoteController::class, 'store'])->middleware('permission:students.notes')->name('notes.store');
        Route::put('/notes/{note}', [NoteController::class, 'update'])->middleware('permission:students.notes')->whereUuid('note')->name('notes.update');
        Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->middleware('permission:students.notes')->whereUuid('note')->name('notes.destroy');

        Route::post('/documents', [DocumentController::class, 'store'])->middleware('permission:students.documents')->name('documents.store');
        Route::get('/documents/{document}', [DocumentController::class, 'show'])->middleware('permission:students.view')->whereUuid('document')->name('documents.show');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->middleware('permission:students.documents')->whereUuid('document')->name('documents.destroy');

        Route::get('/profile.pdf', [PrintController::class, 'profile'])->middleware(['signed', 'permission:students.view'])->name('pdf.profile');
        Route::get('/card.pdf', [PrintController::class, 'card'])->middleware(['signed', 'permission:students.view'])->name('pdf.card');
        // same card with print-time choices (design, color, orientation, photo_shape, bleed) for the signed-in user
        Route::get('/id-card.pdf', [PrintController::class, 'card'])->middleware(['permission:students.view', 'throttle:60,1,students-id-card'])->name('pdf.id-card');
        Route::post('/share', [PrintController::class, 'share'])->middleware(['permission:students.view', 'throttle:20,1'])->name('share');
    });
});
