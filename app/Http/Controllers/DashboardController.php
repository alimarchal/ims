<?php

namespace App\Http\Controllers;

use App\Mail\PendingFeeNotification;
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
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;

class DashboardController extends Controller
{
    public function dashboard()
    {

        $districts = [
            'MUZAFFARABAD'     => 0,
            'JHELUM VALLEY'    => 0,
            'NEELUM'           => 0,
            'MIRPUR'           => 0,
            'BHIMBER'          => 0,
            'KOTLI'            => 0,
            'POONCH'           => 0,
            'BAGH'             => 0,
            'HAVELI'           => 0,
            'SUDHNATI'         => 0,
            'OTHER/PAKISTAN'   => 0,
        ];

        // Define the active status name
        $activeStatusName = 'Active';

        // Perform the optimized query
        $activeStudents = DB::table('students as s')
            // Join to get the latest status time per student
            ->join(DB::raw('(SELECT student_id, MAX(created_at) as latest_time FROM student_status_histories GROUP BY student_id) as latest_status'), function($join) {
                $join->on('latest_status.student_id', '=', 's.id');
            })
            // Join to get the latest status record
            ->join('student_status_histories as ssh', function($join) {
                $join->on('ssh.student_id', '=', 's.id')
                    ->on('ssh.created_at', '=', 'latest_status.latest_time');
            })
            // Join to get the status name
            ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
            // Filter where the latest status is 'Active'
            ->where('sts.name', $activeStatusName)
            // Select district and count of active students
            ->select('s.district', DB::raw('COUNT(*) as active_count'))
            // Group by district to get counts per district
            ->groupBy('s.district')
            // Execute the query and get the results
            ->get();

        foreach ($activeStudents as $student) {
            // Ensure the district exists in the predefined array
            if(array_key_exists($student->district, $districts)){
                $districts[$student->district] = $student->active_count;
            }
        }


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


        $startOfMonth = Carbon::now()->startOfMonth();
        $endOfMonth = Carbon::now()->endOfMonth();


        $this_month_forecast_income = FeeSchedule::whereBetween('fee_schedules.issue_date', [$startOfMonth, $endOfMonth])->sum('fee_amount');
        $this_month_income = FeeSchedule::with('student')
            ->where('status', 'Paid')
            ->whereBetween('fee_schedules.issue_date', [$startOfMonth, $endOfMonth])
//            ->whereHas('student.latestStatus', function ($query) {
//                $query->where('status_id', 2)->latest();
//            })
            ->sum('fee_schedules.fee_amount');




        // Start and end of the current day
        $startOfDay = Carbon::today()->startOfDay();  // 2024-08-01 00:00:00
        $endOfDay = Carbon::today()->endOfDay();      // 2024-08-01 23:59:59
        $this_month_new_admission = Student::whereBetween('created_at', [$startOfMonth, $endOfMonth])->count();
        $today_pending_notes = NoteRegister::where('status', 'Pending')->count();
        $today_open_notes = NoteRegister::where('status', 'Open')->count();
        $today_closed_notes = NoteRegister::where('status', 'Closed')->count();


        $audit_observation_high = AuditObservation::where('priority', 'HIGH')->where('status','Open')->count();
        $audit_observation_medium = AuditObservation::where('priority', 'MEDIUM')->where('status','Open')->count();
        $audit_observation_low = AuditObservation::where('priority', 'LOW')->where('status','Open')->count();
        $audit_observation_closed = AuditObservation::where('status','Closed')->count();


        // Gender-wise count
        $result_gender_wise = DB::table('students as s')
            ->join(DB::raw('(SELECT student_id, status_id, MAX(created_at) AS latest_time FROM student_status_histories GROUP BY student_id) latest_status'), 'latest_status.student_id', '=', 's.id')
            ->join('student_status_histories as ssh', function ($join) {
                $join->on('ssh.student_id', '=', 's.id')
                    ->on('ssh.created_at', '=', 'latest_status.latest_time');
            })
            ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
            ->where('sts.name', '=', 'Active')
            ->groupBy('s.gender')
            ->orderBy('s.gender')
            ->select('s.gender', DB::raw('COUNT(s.gender) as student_count'), DB::raw("'Active' AS student_status"))
            ->get();
        $gender_wise_count = ['Male' => 0, 'Female' => 0, 'Other' => 0];
        foreach ($result_gender_wise as $item) {
            $gender_wise_count[$item->gender] = $item->student_count;
        };



        // start $orderedAgeDistribution
        $query_age_dist = DB::table('students as s')
            ->join(DB::raw('(SELECT student_id, status_id, MAX(created_at) AS latest_time FROM student_status_histories GROUP BY student_id) latest_status'), 'latest_status.student_id', '=', 's.id')
            ->join('student_status_histories as ssh', function ($join) {
                $join->on('ssh.student_id', '=', 's.id')
                    ->on('ssh.created_at', '=', 'latest_time');
            })
            ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
            ->where('sts.name', '=', 'Active')
            ->select(
                's.id',
                's.dob',
                DB::raw("CONCAT(s.firstname, ' ', s.lastname) AS NAME"),
                'ssh.status_id',
                'sts.name AS student_status',
                DB::raw("
                CASE
                    WHEN TIMESTAMPDIFF(YEAR, s.dob, CURDATE()) BETWEEN 15 AND 19 THEN '15 to 20 Years'
                    WHEN TIMESTAMPDIFF(YEAR, s.dob, CURDATE()) BETWEEN 20 AND 24 THEN '20 to 25 Years'
                    WHEN TIMESTAMPDIFF(YEAR, s.dob, CURDATE()) BETWEEN 25 AND 29 THEN '25 to 30 Years'
                    WHEN TIMESTAMPDIFF(YEAR, s.dob, CURDATE()) BETWEEN 30 AND 34 THEN '30 to 35 Years'
                    ELSE '35Years+'
                END AS age_group
            ")
            );

        $results = $query_age_dist->get();

        // Define all possible age groups
        $allAgeGroups = [
            '15 to 20 Years',
            '20 to 25 Years',
            '25 to 30 Years',
            '30 to 35 Years',
            '35Years+'
        ];

        // Initialize age distribution with 0 counts
        $ageDistribution = array_fill_keys($allAgeGroups, 0);

        // Count students in each age group
        foreach ($results as $student) {
            if (isset($ageDistribution[$student->age_group])) {
                $ageDistribution[$student->age_group]++;
            }
        }

        // Ensure the age distribution is in the correct order
        $orderedAgeDistribution = [];
        foreach ($allAgeGroups as $group) {
            $orderedAgeDistribution[$group] = $ageDistribution[$group];
        }


        // end $orderedAgeDistribution



        // start admission statistics
        $endDate = Carbon::today();
        $startDate = $endDate->copy()->subDays(14); // 14 days including today

        $dailyCounts = Student::select(DB::raw('DATE(created_at) as date'), DB::raw('COUNT(*) as count'))
            ->where('created_at', '>=', $startDate)
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->keyBy('date')
            ->map(function ($item) {
                return $item->count;
            });

        $result_admission_statistics  = [];
        for ($date = $startDate; $date <= $endDate; $date->addDay()) {
            $dateString = $date->toDateString();
            $result_admission_statistics[$dateString] = $dailyCounts[$dateString] ?? 0;
        }


        // end admission statistics

        // Get branch ID from request, or use a default
        $branchIds = [1];
        $statusTypes = ['Active'];
        $multiBranchSummary = $this->getCertificateSummary($branchIds);
        // For multiple branches, counting Active and Enrolled students
        $categoryWiseStudents = $this->getCategoryWiseStudents($branchIds, $statusTypes);
        $certificatePopularity = $this->getCertificatePopularity($branchIds);


        $startDate = '2024-01-01';
        $endDate ='2024-07-30';

        $trendsData = $this->getStudentEnrollmentTrends($branchIds, $startDate, $endDate);



        return view('dashboard', compact(
            'startOfMonth',
            'endOfMonth',
            'status_count',
            'this_month_forecast_income',
            'this_month_income',
            'this_month_new_admission',
            'today_pending_notes',
            'today_open_notes',
            'today_closed_notes',
            'audit_observation_high',
            'audit_observation_medium',
            'audit_observation_low',
            'audit_observation_closed',
            'gender_wise_count',
            'orderedAgeDistribution',
            'result_admission_statistics',
            'multiBranchSummary',
            'categoryWiseStudents',
            'certificatePopularity',
            'trendsData',
            'districts',
        ));
    }



    public function getCertificateSummary($branchIds)
    {
        // Ensure $branchIds is always an array
        $branchIds = is_array($branchIds) ? $branchIds : [$branchIds];

        $results = DB::table('certificate_categories as cc')
            ->leftJoin('applied_for_certificates as afc', function ($join) {
                $join->on('cc.id', '=', 'afc.certificate_category_id')
                    ->whereNull('afc.deleted_at');
            })
            ->leftJoin('students as s', function ($join) use ($branchIds) {
                $join->on('afc.student_id', '=', 's.id')
                    ->whereIn('s.branch_id', $branchIds);
            })
            ->leftJoin('student_status_histories as ssh', function ($join) {
                $join->on('s.id', '=', 'ssh.student_id')
                    ->whereRaw('ssh.id = (SELECT MAX(id) FROM student_status_histories WHERE student_id = s.id)');
            })
            ->leftJoin('statuses as st', 'ssh.status_id', '=', 'st.id')
            ->select('cc.name as certificate_name', 'cc.id as certificate_id')
            ->selectRaw('COALESCE(COUNT(DISTINCT CASE WHEN st.name IN (\'Active\', \'Enrolled\') THEN afc.student_id END), 0) as count')
            ->groupBy('cc.id', 'cc.name')
            ->orderBy('cc.name')
            ->get();

        // Convert to the desired array format
        $certificate_wise_active_students = $results->pluck('count', 'certificate_name')->toArray();

        return $certificate_wise_active_students;
    }

    public function getCategoryWiseStudents($branchIds, $statusTypes)
    {
        // Ensure $branchIds and $statusTypes are always arrays
        $branchIds = is_array($branchIds) ? $branchIds : [$branchIds];
        $statusTypes = is_array($statusTypes) ? $statusTypes : [$statusTypes];

        $results = DB::table('categories as c')
            ->leftJoin('students as s', function ($join) use ($branchIds) {
                $join->on('c.id', '=', 's.admission_type')
                    ->whereIn('s.branch_id', $branchIds);
            })
            ->leftJoin('student_status_histories as ssh', function ($join) {
                $join->on('s.id', '=', 'ssh.student_id')
                    ->whereRaw('ssh.id = (SELECT MAX(id) FROM student_status_histories WHERE student_id = s.id)');
            })
            ->leftJoin('statuses as st', 'ssh.status_id', '=', 'st.id')
            ->where('c.category_type', '=', 'Admission Type')
            ->select('c.name as category_name', 'c.id as category_id')
            ->selectRaw('COALESCE(COUNT(DISTINCT CASE WHEN st.name IN (\'' . implode("','", $statusTypes) . '\') THEN s.id END), 0) as count')
            ->groupBy('c.id', 'c.name')
            ->orderBy('c.name')
            ->get();

        // Convert to the desired array format
        $category_wise_students = $results->pluck('count', 'category_name')->toArray();

        return $category_wise_students;
    }

    public function getCertificatePopularity($branchIds = [1])
    {
        // Ensure $branchIds is always an array
        $branchIds = is_array($branchIds) ? $branchIds : [$branchIds];

        return DB::table('applied_for_certificates as afc')
            ->join('certificate_categories as cc', 'afc.certificate_category_id', '=', 'cc.id')
            ->join('students as s', 'afc.student_id', '=', 's.id')
            ->select('cc.name as certificate_name', DB::raw('COUNT(DISTINCT afc.id) as count'))
            ->whereNull('afc.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->groupBy('cc.id', 'cc.name')
            ->orderByDesc('count')
            ->get();
    }

    public function getStudentEnrollmentTrends($branchIds = [1], $startDate = null, $endDate = null)
    {
        // Ensure $branchIds is always an array
        $branchIds = is_array($branchIds) ? $branchIds : [$branchIds];

        // Set default date range to last 12 months if not provided
        $endDate = $endDate ? Carbon::parse($endDate) : Carbon::now();
        $startDate = $startDate ? Carbon::parse($startDate) : $endDate->copy()->subMonths(11)->startOfMonth();

        $query = DB::table('student_status_histories as ssh')
            ->join('students as s', 's.id', '=', 'ssh.student_id')
            ->join('statuses as st', 'st.id', '=', 'ssh.status_id')
            ->whereIn('s.branch_id', $branchIds)
            ->whereBetween('ssh.created_at', [$startDate, $endDate])
            ->where(function ($query) {
                $query->where('st.name', '=', 'Enrolled')
                    ->orWhere('st.name', '=', 'Active');
            })
            ->select(
                DB::raw('DATE_FORMAT(ssh.created_at, "%Y-%m-%d") as date'),
                DB::raw('COUNT(DISTINCT ssh.student_id) as count')
            )
            ->groupBy('date')
            ->orderBy('date');

        $results = $query->get();

        // Fill in missing dates with zero counts
        $filledResults = [];
        $currentDate = $startDate->copy();
        while ($currentDate <= $endDate) {
            $dateKey = $currentDate->format('Y-m-d');
            $filledResults[$dateKey] = 0;
            $currentDate->addDay();
        }

        foreach ($results as $result) {
            $filledResults[$result->date] = $result->count;
        }

        // Convert to the format needed for ApexCharts
        $trendsData = [
            'dates' => array_keys($filledResults),
            'counts' => array_values($filledResults)
        ];

        return $trendsData;
    }
}
