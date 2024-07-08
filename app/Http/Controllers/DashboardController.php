<?php

namespace App\Http\Controllers;

use App\Models\AuditObservation;
use App\Models\FeeSchedule;
use App\Models\Income;
use App\Models\NoteRegister;
use App\Models\Status;
use App\Models\Student;
use App\Models\StudentStatusHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function dashboard()
    {
/*
        $teacher = User::find($teacherId); // Make sure $teacherId is set
        $students = $teacher->students; // Gets all students for the teacher
        $student = Student::find(13001); // Make sure $studentId is set
        $teachers = $student->teachers; // Gets all teachers for the student

*/


        $subQuery = DB::table('student_status_histories')
            ->select('student_id', DB::raw('MAX(id) AS max_id'))
            ->groupBy('student_id');

        $results = DB::table('student_status_histories AS s')
            ->joinSub($subQuery, 't', function ($join) {
                $join->on('s.id', '=', 't.max_id');
            })
            ->rightJoin('statuses', 's.status_id', '=', 'statuses.id')
            ->select('statuses.id', DB::raw('COALESCE(COUNT(s.student_id), 0) AS student_count'))
            ->groupBy('statuses.id')
            ->get();

        $status_count = [];
        foreach ($results as $result) {
            $status_count[$result->id] = $result->student_count;
        }


        $today_income = Income::where('created_at', Carbon::today())->sum('amount');
        $today_forecast_income = FeeSchedule::with('student')
            ->where('status', 'Un-Paid')
            ->where('fee_schedules.issue_date', Carbon::today())
            ->whereHas('student.latestStatus', function ($query) {
                $query->where('status_id', 2)->latest();
            })
            ->sum('fee_schedules.fee_amount');

        $today_new_admission = Student::where('created_at', Carbon::today())->count();
        $today_pending_notes = NoteRegister::where('status', 'Pending')->count();
        $today_open_notes = NoteRegister::where('status', 'Open')->count();
        $today_closed_notes = NoteRegister::where('status', 'Closed')->count();


        $audit_observation_high = AuditObservation::where('priority', 'HIGH')->where('status','Open')->count();
        $audit_observation_medium = AuditObservation::where('priority', 'MEDIUM')->where('status','Open')->count();
        $audit_observation_low = AuditObservation::where('priority', 'LOW')->where('status','Open')->count();
        $audit_observation_closed = AuditObservation::where('status','Closed')->count();


        // Gender-wise count
        $male_count = Student::where('gender', 'Male')->count();
        $female_count = Student::where('gender', 'Female')->count();
        $other_gender_count = Student::where('gender', 'Other')->count();

        // Age-wise count
        $now = Carbon::now();
        $age_15_20 = Student::whereBetween('dob', [$now->copy()->subYears(20), $now->copy()->subYears(15)])->count();
        $age_20_25 = Student::whereBetween('dob', [$now->copy()->subYears(25), $now->copy()->subYears(20)])->count();
        $age_25_30 = Student::whereBetween('dob', [$now->copy()->subYears(30), $now->copy()->subYears(25)])->count();
        $age_30_35 = Student::whereBetween('dob', [$now->copy()->subYears(35), $now->copy()->subYears(30)])->count();
        $age_35_plus = Student::where('dob', '<', $now->copy()->subYears(35))->count();

        // Daily admissions for the last 13 days
        $daily_admissions = [];
        $admission_dates = [];
        for ($i = 0; $i < 13; $i++) {
            $date = Carbon::today()->subDays($i);
            $admissions = Student::whereDate('created_at', $date)->count();
            $daily_admissions[] = $admissions;
            $admission_dates[] = $date->format('d-M-y');
        }
        $daily_admissions = array_reverse($daily_admissions);
        $admission_dates = array_reverse($admission_dates);


        return view('dashboard', compact(
            'status_count',
            'today_income',
            'today_forecast_income',
            'today_new_admission',
            'today_pending_notes',
            'today_open_notes',
            'today_closed_notes',
            'audit_observation_high',
            'audit_observation_medium',
            'audit_observation_low',
            'audit_observation_closed',
        ));
    }
}
