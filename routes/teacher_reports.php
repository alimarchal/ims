<?php

use App\Http\Controllers\Reports\TeacherReportsController;
use Illuminate\Support\Facades\Route;

/*
 | Teacher-wise reports (module "teacher_reports", docs/guides/teachers-and-courses.md). Loaded inside web + auth + password.current.
 | Own prefix: /reports/{report} of the dashboard module would otherwise swallow /reports/teachers.
 */
Route::prefix('teacher-reports')->name('teacher-reports.')->middleware('permission:reports.teacher')->group(function () {
    Route::get('/', [TeacherReportsController::class, 'index'])->name('index');
    Route::get('/pdf', [TeacherReportsController::class, 'pdf'])->middleware('throttle:60,1,teacher-reports-pdf')->name('pdf');
    Route::get('/export', [TeacherReportsController::class, 'export'])->middleware('throttle:20,1')->name('export');
});
