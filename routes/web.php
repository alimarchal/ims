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
use App\Mail\WeeklyFeeSchedule;
use App\Models\FeeSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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


Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');

    // Student Management
    Route::group(['prefix' => 'student', 'as' => 'admission.'], function () {
        Route::get('create', [StudentController::class, 'create'])->name('create');
        Route::post('/', [StudentController::class, 'store'])->name('store');
        Route::get('{student}/edit', [StudentController::class, 'edit'])->name('edit');
        Route::get('{student}/generate-schedule', [StudentController::class, 'generateSchedule'])->name('generate-schedule');
        Route::post('{student}/submit-schedule', [StudentController::class, 'submitSchedule'])->name('submit-schedule');
        Route::put('{student}', [StudentController::class, 'update'])->name('update');
    });

    Route::get('students', [StudentController::class, 'index'])->name('students.index');

    // Schedule Cart
    Route::post('student/{student}/generate-schedule-cart', [ScheduleCartController::class, 'generateScheduleCart'])->name('admission-student.generate-schedule-cart');
    Route::delete('student/{student}/schedule-cart/{scheduleCart}/destroy', [ScheduleCartController::class, 'destroy'])->name('schedule-cart.destroy');

    // Fee Schedule
    Route::group(['prefix' => 'student/{student}/fee-schedule', 'as' => 'admission.'], function () {
        Route::get('/', [FeeScheduleController::class, 'feeSchedule'])->name('fee-schedule');
        Route::put('{feeSchedule}', [FeeScheduleController::class, 'feeScheduleUpdate'])->name('fee-schedule.update');
        Route::get('thermal-print/{feeSchedule}', [FeeScheduleController::class, 'feeScheduleThermalPrint'])->name('fee-schedule-thermal-print');
        Route::delete('{feeSchedule}/destroy', [FeeScheduleController::class, 'destroy'])->name('fee-destroy');
        Route::post('pay-fee/{feeSchedule}', [FeeScheduleController::class, 'payFee'])->name('pay-fee');
    });

    // Student Marks
    Route::get('student/{student}/course-marks', [StudentMarksController::class, 'courseMarks'])->name('admission.course-marks');
    Route::post('student/{student}/course-marks-store', [StudentMarksController::class, 'store'])->name('admission.course-marks-store');

    // Student Notes
    Route::get('student/{student}/note', [NoteController::class, 'note'])->name('admission.note');
    Route::post('student/{student}/note-post', [NoteController::class, 'store'])->name('admission.submit-note');

    // Student Profile and Certificates
    Route::group(['prefix' => 'student/{student}', 'as' => 'student.'], function () {
        Route::get('profile-print', [StudentController::class, 'print'])->name('profile-print');
        Route::get('issue-certificate', [StudentController::class, 'issue_certificate'])->name('issue_certificate');
        Route::post('make-certificate', [IssuedCertificateController::class, 'make_certificate'])->name('make-certificate');
        Route::get('issued-certificate', [StudentController::class, 'issued_certificate'])->name('issued_certificate');
        Route::get('logs', [StudentController::class, 'logs'])->name('logs');
        Route::get('audit', [StudentController::class, 'audit'])->name('audit');
        Route::get('settings', [StudentController::class, 'settings'])->name('settings');
        Route::post('settings', [StudentController::class, 'settings_store'])->name('settings_store');
        Route::delete('settings/{teacherStudent}', [StudentController::class, 'settings_destroy'])->name('settings_destroy');
    });

    // Certificates
    Route::group(['prefix' => 'student/{student}', 'as' => 'student.'], function () {
        Route::get('certificate-show-3-months-cp', [StudentController::class, 'certificate_show_three_month_cp'])->name('certificate-show-3-months-cp');
        Route::get('certificate-show-six-months-cp-diploma', [StudentController::class, 'six_cp_diploma'])->name('six_cp_diploma');
        Route::get('certificate-show-one-year-cp-diploma', [StudentController::class, 'one_year_cp_diploma'])->name('certificate-show-one-year-cp-diploma');
        Route::get('certificate-show-three-month-english', [StudentController::class, 'three_month_english_certificate'])->name('three_month_english_certificate');
    });

    // Class Timing and Labs
    Route::get('institute-class-time/{instituteClassTime}', [InstituteClassTimeController::class, 'getClassTime'])->name('institute-class-time.get-class-time');
    Route::get('/get-labs/{branchId}', [InstituteClassTimeController::class, 'getLabs']);
    Route::get('/get-class-times/{classId}', [InstituteClassTimeController::class, 'getClassTimes']);

    // Reports
    Route::group(['prefix' => 'reports', 'as' => 'reports.'], function () {
        Route::get('/', [ReportsController::class, 'index'])->name('index');
        Route::get('fee-schedule', [ReportsController::class, 'student_fees_schedules'])->name('student_fees_schedules');
        Route::get('mcsit-ledger-account', [ReportsController::class, 'mcsit_ledger_account'])->name('mcsit_ledger_account');
        Route::get('final-students-summary-all-teachers', [ReportsController::class, 'student_summary_all_teacher'])->name('student_summary_all_teacher');
        Route::get('teacher-wise-student-timing', [ReportsController::class, 'teacher_wise_student_timing'])->name('teacher_wise_student_timing');
        Route::get('download-student-information-excel', [ReportsController::class, 'download_student_information_excel'])->name('download_student_information_excel');
    });

    // Administration
    Route::get('administration', [SettingController::class, 'settings'])->name('settings');

    // Resources
    Route::group(['middleware' => 'role:Super-Admin'], function () {
        Route::resources([
            'users' => UserController::class,
            'roles' => RoleController::class,
            'permissions' => PermissionController::class,
        ]);
    });

    Route::resources([
        'branch' => BranchController::class,
        'course' => CourseController::class,
        'certificateCategory' => CertificateCategoryController::class,
        'instituteClass' => InstituteClassController::class,
        'note-register' => NoteRegisterController::class,
        'audit-observation' => AuditObservationController::class,
        'account-category' => AccountCategoryController::class,
        'transactions' => TransactionController::class,
        'bank-deposit' => BankDepositController::class,
    ]);

    // Misc Routes
    Route::put('audit-observation/{auditObservation}', [NoteRegisterController::class, 'update_audit_observation'])->name('audit-observation.update_audit_observation');
    Route::get('/invoice', DownloadInvoiceController::class)->name('pdf.invoice');
});
