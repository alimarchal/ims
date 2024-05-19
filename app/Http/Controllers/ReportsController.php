<?php

namespace App\Http\Controllers;

use App\Models\FeeSchedule;
use App\Models\InstituteClassTime;
use App\Models\Student;
use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ReportsController extends Controller
{
    public function index()
    {
        return view('reports.index');
    }


    public function student_fees_schedules(Request $request)
    {

        $start_date = Carbon::parse($request->start_date)->format('Y-m-d');
        $end_date = Carbon::parse($request->end_date)->format('Y-m-d');

        $date_start_at = $start_date . ' 00:00:00';
        $date_end_at = $end_date . ' 23:59:59';


        $payment_start_date = Carbon::parse($request->payment_start_date)->format('Y-m-d');
        $payment_end_date = Carbon::parse($request->payment_end_date)->format('Y-m-d');

        $payment_date_start_at = $payment_start_date . ' 00:00:00';
        $payment_date_end_at = $payment_end_date . ' 23:59:59';


        $fee_schedules = QueryBuilder::for(FeeSchedule::class)
            ->allowedIncludes([
                'branch',
                'student.latestStatus',
                'sessionYear.session',
                'applied_for_certificates.certificate_category_id',
                'adt',
                'blood_group',
                'cfs',
                'schedules',
                'fee_schedules',
                'student_balance',
                'payment_date',
                'exam_marks',
                'notes',
                'issued_certificates',
            ])
            ->allowedFilters([
                AllowedFilter::exact('student_id'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('institute_class_id'),
                AllowedFilter::exact('institute_class_time_id'),
                AllowedFilter::exact('student.cnic'),
                AllowedFilter::exact('student.mobile_no'),
                AllowedFilter::exact('student.gender'),
                AllowedFilter::exact('course_id'),
                AllowedFilter::exact('institute_class_id'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('student.latestStatus.status_id'),
            ])
//            ->defaultSort('firstname')
            ->with([
                'branch',
                'student',
                'course',
                'institute_class',
                'student',
            ])
            ->whereBetween('issue_date', [$date_start_at, $date_end_at])
            ->orWhereBetween('payment_date', [$date_start_at, $date_end_at])
            ->get();

//        dd($date_end_at);

        return view('reports.fee-schedules', compact('fee_schedules'));
    }

    public function student_teacher_wise(Request $request)
    {
        $users = User::all();

        $data = [];
        foreach ($users as $user) {
            $data[$user->id] = 0;
        }
        foreach ($users as $teacher) {
            $data[$teacher->id] = $teacher->students->count();
        }


        dd($data);

        $start_date = Carbon::parse($request->start_date)->format('Y-m-d');
        $end_date = Carbon::parse($request->end_date)->format('Y-m-d');

        $date_start_at = $start_date . ' 00:00:00';
        $date_end_at = $end_date . ' 23:59:59';


        $payment_start_date = Carbon::parse($request->payment_start_date)->format('Y-m-d');
        $payment_end_date = Carbon::parse($request->payment_end_date)->format('Y-m-d');

        $payment_date_start_at = $payment_start_date . ' 00:00:00';
        $payment_date_end_at = $payment_end_date . ' 23:59:59';


        $fee_schedules = QueryBuilder::for(FeeSchedule::class)
            ->allowedIncludes([
                'branch',
                'student.latestStatus',
                'sessionYear.session',
                'applied_for_certificates.certificate_category_id',
                'adt',
                'blood_group',
                'cfs',
                'schedules',
                'fee_schedules',
                'student_balance',
                'payment_date',
                'exam_marks',
                'notes',
                'issued_certificates',
            ])
            ->allowedFilters([
                AllowedFilter::exact('student_id'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('institute_class_id'),
                AllowedFilter::exact('institute_class_time_id'),
                AllowedFilter::exact('student.cnic'),
                AllowedFilter::exact('student.mobile_no'),
                AllowedFilter::exact('student.gender'),
                AllowedFilter::exact('course_id'),
                AllowedFilter::exact('institute_class_id'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('student.latestStatus.status_id'),
            ])
//            ->defaultSort('firstname')
            ->with([
                'branch',
                'student',
                'course',
                'institute_class',
                'student',
            ])
            ->whereBetween('issue_date', [$date_start_at, $date_end_at])
            ->orWhereBetween('payment_date', [$date_start_at, $date_end_at])
            ->get();

//        dd($date_end_at);

        return view('reports.fee-schedules', compact('fee_schedules'));
    }

}
