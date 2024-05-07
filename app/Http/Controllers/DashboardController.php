<?php

namespace App\Http\Controllers;

use App\Models\FeeSchedule;
use App\Models\Income;
use App\Models\NoteRegister;
use App\Models\Status;
use App\Models\Student;
use App\Models\StudentStatusHistory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function dashboard()
    {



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

        return view('dashboard', compact(
            'status_count',
            'today_income',
            'today_forecast_income',
            'today_new_admission',
            'today_pending_notes',
            'today_open_notes',
            'today_closed_notes',
        ));
    }
}
