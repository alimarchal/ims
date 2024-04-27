<?php

namespace App\Http\Controllers;

use App\Models\FeeSchedule;
use App\Models\Student;
use Carbon\Carbon;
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
            ->get();

        return view('reports.fee-schedules', compact('fee_schedules'));
    }

}
