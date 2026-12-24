<?php

use App\Http\Controllers\Certificates\AttendanceController;
use App\Http\Controllers\Certificates\EligibleController;
use App\Http\Controllers\Certificates\GradingSettingsController;
use App\Http\Controllers\Certificates\IssueController;
use App\Http\Controllers\Certificates\IssuedController;
use App\Http\Controllers\Certificates\MarksController;
use App\Http\Controllers\Certificates\SettingsController;
use App\Http\Controllers\Certificates\SpecialController;
use App\Http\Controllers\Certificates\TemplateController;
use App\Http\Controllers\Certificates\VerifyController;
use Illuminate\Support\Facades\Route;

// Assessment (marks, attendance) and certificates. Manifest: config/modules/certificates.php. web + auth + password.current.
Route::name('certificates.')->group(function () {
    Route::get('/marks', [MarksController::class, 'index'])->middleware('permission:marks.view')->name('marks.index');
    Route::get('/marks/items/{item}', [MarksController::class, 'sheet'])->middleware('permission:marks.view')->whereUuid('item')->name('marks.sheet');
    Route::get('/marks/result-card/{enrollment}', [MarksController::class, 'resultCard'])->middleware(['permission:marks.view', 'throttle:60,1'])->whereUuid('enrollment')->name('marks.result-card');
    Route::post('/marks/items/{item}/retake', [MarksController::class, 'retake'])->middleware(['permission:marks.enter', 'throttle:30,1'])->whereUuid('item')->name('marks.retake');
    Route::put('/marks/items/{item}', [MarksController::class, 'save'])->middleware('permission:marks.enter')->whereUuid('item')->name('marks.save');

    Route::get('/attendance', [AttendanceController::class, 'index'])->middleware('permission:attendance.mark')->name('attendance.index');
    Route::post('/attendance/mark', [AttendanceController::class, 'mark'])->middleware(['permission:attendance.mark', 'throttle:240,1'])->name('attendance.mark');
    Route::post('/attendance/mark-all', [AttendanceController::class, 'markAll'])->middleware(['permission:attendance.mark', 'throttle:60,1'])->name('attendance.mark-all');

    Route::prefix('certificates')->group(function () {
        Route::get('/', [IssuedController::class, 'index'])->middleware('permission:certificates.view')->name('index');
        Route::get('/eligible', [EligibleController::class, 'index'])->middleware('permission:certificates.issue')->name('eligible');

        Route::get('/issue', [IssueController::class, 'wizard'])->middleware('permission:certificates.issue')->name('issue');
        Route::get('/issue/preview', [IssueController::class, 'preview'])->middleware(['permission:certificates.issue', 'throttle:60,1'])->name('issue.preview');
        Route::post('/issue', [IssueController::class, 'store'])->middleware(['permission:certificates.issue', 'throttle:30,1'])->name('issue.store');

        Route::get('/special', [SpecialController::class, 'wizard'])->middleware('permission:certificates.issue')->name('special');
        Route::get('/special/students', [SpecialController::class, 'students'])->middleware(['permission:certificates.issue', 'throttle:120,1'])->name('special.students');
        Route::post('/special/preview', [SpecialController::class, 'preview'])->middleware(['permission:certificates.issue', 'throttle:60,1'])->name('special.preview');
        Route::post('/special', [SpecialController::class, 'store'])->middleware(['permission:certificates.issue', 'throttle:20,1'])->name('special.store');
        Route::put('/special/fields', [SpecialController::class, 'fields'])->middleware('permission:certificates.settings')->name('special.fields');

        Route::get('/templates', [TemplateController::class, 'index'])->middleware('permission:certificates.view')->name('templates');
        Route::put('/templates/default', [TemplateController::class, 'setDefault'])->middleware('permission:certificates.settings')->name('templates.default');
        Route::get('/templates/{key}/thumbnail', [TemplateController::class, 'thumbnail'])->middleware('permission:certificates.view')->where('key', '[a-z0-9_-]+')->name('templates.thumbnail');

        Route::get('/settings', [SettingsController::class, 'edit'])->middleware('permission:certificates.settings')->name('settings');
        Route::get('/settings/grading', [GradingSettingsController::class, 'show'])->middleware('permission:certificates.settings')->name('settings.grading');
        Route::put('/settings/grading', [GradingSettingsController::class, 'update'])->middleware('permission:certificates.settings')->name('settings.grading.update');
        Route::post('/settings/preview', [SettingsController::class, 'preview'])->middleware(['permission:certificates.settings', 'throttle:40,1'])->name('settings.preview');
        Route::post('/settings', [SettingsController::class, 'update'])->middleware('permission:certificates.settings')->name('settings.update');
        Route::get('/branding/{file}', [SettingsController::class, 'branding'])->middleware('permission:certificates.view')->where('file', '[0-9a-f-]{36}\.(png|jpg|webp)')->name('branding');

        Route::get('/verify', [VerifyController::class, 'show'])->middleware(['permission:certificates.verify', 'throttle:60,1'])->name('verify');

        Route::get('/{issue}/pdf', [IssuedController::class, 'pdf'])->middleware(['permission:certificates.view', 'throttle:60,1,certificates-pdf'])->whereUuid('issue')->name('pdf');
        Route::post('/{issue}/revoke', [IssuedController::class, 'revoke'])->middleware('permission:certificates.revoke')->whereUuid('issue')->name('revoke');
        Route::post('/{issue}/reissue', [IssuedController::class, 'reissue'])->middleware('permission:certificates.issue')->whereUuid('issue')->name('reissue');
    });
});
