<?php

use App\Http\Controllers\AccountCategoryController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditObservationController;
use App\Http\Controllers\BankDepositController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DownloadInvoiceController;
use App\Http\Controllers\IssuedCertificateController;
use App\Http\Controllers\NoteRegisterController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CertificateCategoryController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\FeeScheduleController;
use App\Http\Controllers\InstituteClassController;
use App\Http\Controllers\InstituteClassTimeController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ScheduleCartController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentMarksController;
use App\Http\Controllers\UserController;

Route::get('/', function () {

//    return view('welcome');
    return to_route('login');
});


Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified',])->group(function () {

    Route::get('dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');

    //
    Route::get('admission/create', [StudentController::class, 'create'])->name('admission.create');
    Route::post('admission', [StudentController::class, 'store'])->name('admission.store');
    Route::get('student/{student}/edit', [StudentController::class, 'edit'])->name('admission.edit');
    Route::get('students', [StudentController::class, 'index'])->name('students.index');
    Route::get('student/{student}/generate-schedule', [StudentController::class, 'generateSchedule'])->name('admission.generate-schedule');
    Route::post('student/{student}/submit-schedule', [StudentController::class, 'submitSchedule'])->name('admission.submit-schedule');
    Route::put('student/{student}', [StudentController::class, 'update'])->name('admission.update');

    // cart
    Route::post('student/{student}/generate-schedule-cart', [ScheduleCartController::class, 'generateScheduleCart'])->name('admission-student.generate-schedule-cart');
    Route::delete('student/{student}/schedule-cart/{scheduleCart}/destroy', [ScheduleCartController::class, 'destroy'])->name('schedule-cart.destroy');

    Route::get('student/{student}/fee-schedule', [FeeScheduleController::class, 'feeSchedule'])->name('admission.fee-schedule');
    Route::put('student/{student}/fee-schedule/{feeSchedule}', [FeeScheduleController::class, 'feeScheduleUpdate'])->name('fee-schedule.update');
    Route::get('student/{student}/fee-schedule/thermal-print/{feeSchedule}', [FeeScheduleController::class, 'feeScheduleThermalPrint'])->name('admission.fee-schedule-thermal-print');
    Route::delete('student/{student}/fee-schedule/{feeSchedule}/destroy', [FeeScheduleController::class, 'destroy'])->name('admission.fee-destroy');
    Route::post('student/{student}/pay-fee/{feeSchedule}', [FeeScheduleController::class, 'payFee'])->name('admission.pay-fee');


    Route::get('student/{student}/course-marks', [StudentMarksController::class, 'courseMarks'])->name('admission.course-marks');
    Route::post('student/{student}/course-marks-store', [StudentMarksController::class, 'store'])->name('admission.course-marks-store');

    // Student Marks
    Route::get('student/{student}/fee-schedule', [FeeScheduleController::class, 'feeSchedule'])->name('admission.fee-schedule');

    Route::get('student/{student}/note', [NoteController::class, 'note'])->name('admission.note');
    Route::post('student/{student}/note-post', [NoteController::class, 'store'])->name('admission.submit-note');


    Route::get('student/{student}/profile-print', [StudentController::class, 'print'])->name('student.profile-print');
    Route::get('student/{student}/issue-certificate', [StudentController::class, 'issue_certificate'])->name('student.issue_certificate');
    Route::post('student/{student}/make-certificate', [IssuedCertificateController::class, 'make_certificate'])->name('student.make-certificate');
    Route::get('student/{student}/issued-certificate', [StudentController::class, 'issued_certificate'])->name('student.issued_certificate');
    Route::get('student/{student}/logs', [StudentController::class, 'logs'])->name('student.logs');
    Route::get('student/{student}/audit', [StudentController::class, 'audit'])->name('student.audit');

    Route::get('student/{student}/settings', [StudentController::class, 'settings'])->name('student.settings');
    Route::post('student/{student}/settings', [StudentController::class, 'settings_store'])->name('student.settings_store');
    Route::delete('student/{student}/settings/{teacherStudent}', [StudentController::class, 'settings_destroy'])->name('student.settings_destroy');


    // certificates starting....
    Route::get('student/{student}/certificate-show-3-months-cp', [StudentController::class, 'certificate_show_three_month_cp'])->name('student.certificate-show-3-months-cp');
    Route::get('student/{student}/certificate-show-six-months-cp-diploma', [StudentController::class, 'six_cp_diploma'])->name('student.six_cp_diploma');
    Route::get('student/{student}/certificate-show-one-year-cp-diploma', [StudentController::class, 'one_year_cp_diploma'])->name('student.certificate-show-one-year-cp-diploma');
    Route::get('student/{student}/certificate-show-three-month-english', [StudentController::class, 'three_month_english_certificate'])->name('student.three_month_english_certificate');
    // certificates ending....


    // get class timing
    Route::get('institute-class-time/{instituteClassTime}', [InstituteClassTimeController::class, 'getClassTime'])->name('institute-class-time.get-class-time');


    Route::get('/get-labs/{branchId}',  [InstituteClassTimeController::class, 'getLabs']);
    Route::get('/get-class-times/{classId}',  [InstituteClassTimeController::class, 'getClassTimes']);


    // reports...

    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/fee-schedule', [ReportsController::class, 'student_fees_schedules'])->name('reports.student_fees_schedules');
//    Route::get('/reports/students-teacher-wise', [ReportsController::class, 'student_teacher_wise'])->name('reports.student_teacher_wise');
    Route::get('/reports/mcsit-ledger-account', [ReportsController::class, 'mcsit_ledger_account'])->name('reports.mcsit_ledger_account');
    Route::get('/reports/final-students-summary-all-teachers', [ReportsController::class, 'student_summary_all_teacher'])->name('reports.student_summary_all_teacher');
    Route::get('/reports/teacher-wise-student-timing', [ReportsController::class, 'teacher_wise_student_timing'])->name('reports.teacher_wise_student_timing');

    // end reor

    // Administration
    // Setting & Other Routes Inside Settings
    Route::get('administration', [SettingController::class, 'settings'])->name('settings');
    // Roles & Permission & User
    Route::resource('users', UserController::class)->middleware('role:Super-Admin');
    Route::resource('roles', RoleController::class)->middleware('role:Super-Admin');
    Route::resource('permissions', PermissionController::class)->middleware('role:Super-Admin');
    Route::resource('branch', BranchController::class);
    Route::resource('course', CourseController::class);
    Route::resource('certificateCategory', CertificateCategoryController::class);
    Route::resource('instituteClass', InstituteClassController::class);

    Route::resource('note-register', NoteRegisterController::class)->names('noteRegister');
    Route::put('audit-observation/{auditObservation}', [NoteRegisterController::class,'update_audit_observation'])->name('audit-observation.update_audit_observation');

    Route::resource('audit-observation', AuditObservationController::class)->names('auditObservation');

    Route::resource('account-category', AccountCategoryController::class)->names('accountCategory');
    Route::resource('transactions', TransactionController::class);
    Route::resource('bank-deposit', BankDepositController::class)->names('bankDeposit');

    Route::get('/invoice', DownloadInvoiceController::class)->name('pdf.invoice');


});


