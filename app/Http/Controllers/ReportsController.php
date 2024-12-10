<?php

namespace App\Http\Controllers;

use App\Exports\StudentsExport;
use App\Models\AccountCategory;
use App\Models\BankDeposit;
use App\Models\FeeSchedule;
use App\Models\InstituteClassTime;
use App\Models\Student;
use App\Models\TeacherStudent;
use App\Models\Transaction;
use Carbon\Carbon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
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
//            ->orWhereBetween('payment_date', [$date_start_at, $date_end_at])
            ->get();

//        dd($date_end_at);

        return view('reports.fee-schedules', compact('fee_schedules'));
    }

    public function mcsit_ledger_account(Request $request)
    {
        // Set default branch_id and check for 'branch_id' in the request
        $branch_id = $request->input('filter.branch_id', 1);
        // Initialize start_date and end_date with checks for empty values
        $start_date = $request->input('start_date') && !empty($request->input('start_date'))
            ? Carbon::parse($request->input('start_date'))
            : Carbon::now()->startOfMonth(); // Default to the start of the current month if start_date is empty

        $end_date = $request->input('end_date') && !empty($request->input('end_date'))
            ? Carbon::parse($request->input('end_date'))
            : Carbon::now()->endOfMonth(); // Default to the end of the current month if end_date is empty



        // Initialize the data array
        $data = [];


        // Retrieve categories from the database
        $incomeCategories = AccountCategory::where('category_type', 'Income')->where('id' ,'<=', 3)->get();
        $expenseCategories = AccountCategory::where('category_type', 'Expense')->where('id' ,'>', 3)->where('id','<=', 12)->get();

        // Prepare a template for the income and expense categories with initial value 0
        $incomeTemplate = $incomeCategories->mapWithKeys(function ($category) {
            return [$category->id => 0];
        })->toArray();

        $expenseTemplate = $expenseCategories->mapWithKeys(function ($category) {
            return [$category->id => 0];
        })->toArray();

        // Loop over each day from the start to the end date
        for ($date = clone $start_date; $date->lte($end_date); $date->addDay()) {
            $formattedDate = $date->format('Y-m-d');

            // Fetch transactions for the current day
            $dailyTransactions = Transaction::whereDate('transaction_date', $formattedDate)->where('branch_id', $branch_id)->whereBetween('transaction_date', [$start_date->format('Y-m-d'), $end_date->format('Y-m-d')])->get();
            $dailyBankDeposits = BankDeposit::whereDate('deposit_date', $formattedDate)->where('branch_id', $branch_id)->whereBetween('deposit_date', [$start_date, $end_date->format('Y-m-d')])->sum('amount');

            // Initialize the arrays to store sums of transactions for each category
            $dailyIncomeTotals = $incomeTemplate;
            $dailyExpenseTotals = $expenseTemplate;


            // Aggregate transactions into their respective categories
            foreach ($dailyTransactions as $transaction) {
                if ($transaction->transaction_type === 'credit') {
                    // Credits increase income
                    if (array_key_exists($transaction->account_category_id, $dailyIncomeTotals)) {
                        $dailyIncomeTotals[$transaction->account_category_id] += $transaction->amount;
                    }
                } elseif ($transaction->transaction_type === 'debit') {
                    // Debits increase expenses, refunds (negative debits) decrease them
                    if (array_key_exists($transaction->account_category_id, $dailyExpenseTotals)) {
                        $dailyExpenseTotals[$transaction->account_category_id] += $transaction->amount;
                    }
                    // Negative debits (refunds) also decrease income if applicable
                    if (array_key_exists($transaction->account_category_id, $dailyIncomeTotals)) {
                        $dailyIncomeTotals[$transaction->account_category_id] += $transaction->amount;
                    }
                }
            }




            // Assign the aggregated totals to each date under 'Income', 'Expenses', and 'Bank Deposits'
            $data[$formattedDate] = [
                'Income' => $dailyIncomeTotals,
                'Expenses' => $dailyExpenseTotals,
                'Bank Deposits' => $dailyBankDeposits,
            ];

        }

        return view('reports.mcsit-ledger-account', compact('data', 'incomeCategories', 'expenseCategories','start_date', 'end_date','branch_id'));
    }

    public function student_summary_all_teacher(Request $request)
    {

        $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : 1;

        $requestedTeacherIds = $request->input('teacherIds', []);
        $teacherIds = !empty($requestedTeacherIds)
            ? $requestedTeacherIds
            : User::where('status', 'active')->pluck('id')->toArray();

        $statusTypes = $request->has('statusTypes') ? (array) $request->input('statusTypes') : [2];

        $start_date = $request->input('start_date') && !empty($request->input('start_date'))
            ? Carbon::parse($request->input('start_date'))
            : Carbon::now()->startOfMonth();

        $end_date = $request->input('end_date') && !empty($request->input('end_date'))
            ? Carbon::parse($request->input('end_date'))
            : Carbon::now()->endOfMonth();

        $statusList = "'" . implode("', '", $statusTypes) . "'";


        $latestStatusSubquery = DB::table('student_status_histories as ssh_latest')
            ->select('ssh_latest.student_id', DB::raw('MAX(ssh_latest.created_at) as latest_time'))
            ->groupBy('ssh_latest.student_id');

        $students = DB::table('students as s')
            ->joinSub($latestStatusSubquery, 'latest_status', function ($join) {
                $join->on('latest_status.student_id', '=', 's.id');
            })
            ->join('student_status_histories as ssh', function ($join) {
                $join->on('ssh.student_id', '=', 's.id')
                    ->on('ssh.created_at', '=', 'latest_status.latest_time');
            })
            ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
            ->join('fee_schedules as fs', 'fs.student_id', '=', 's.id')
            ->whereBetween('fs.course_start_date', [$start_date->format('Y-m-d'), $end_date->format('Y-m-d')])
            ->whereIn('ssh.status_id', $statusTypes)
            ->where('fs.branch_id', '=', $branchId)
            ->whereNotIn('fs.course_id', [1, 14, 15])
            ->whereIn('fs.teacher_id', $teacherIds)
            ->select(
                's.id',
                DB::raw("CONCAT(s.firstname, ' ', s.lastname) AS NAME"),
                's.gender',
                'ssh.status_id',
                'sts.name AS student_status',
                'fs.*'
            )
            ->get();

        $teachers = [];
        $users = User::role('teacher')->get();
        foreach ($users as $user) {
            $teachers[$user->id] = [
                'Discounted' => [
                    '10' => $students->where('teacher_id', $user->id)->where('discount_type', 'PERCENTAGE')->where('discounted_number','>=', 1)->where('discounted_number','<=', 10)->groupBy(['student_id','teacher_id'])->count(),
                    '20' => $students->where('teacher_id', $user->id)->where('discount_type', 'PERCENTAGE')->where('discounted_number','>=', 11)->where('discounted_number','<=', 20)->groupBy(['student_id','teacher_id'])->count(),
                    '50' => $students->where('teacher_id', $user->id)->where('discount_type', 'PERCENTAGE')->where('discounted_number','>=', 50)->where('discounted_number','<=', 100)->groupBy(['student_id','teacher_id'])->count(),
                    'SPECIAL' => $students->where('teacher_id', $user->id)->where('discount_type', 'FLAT')->count(),
                    'NO DISCOUNT' => $students->where('teacher_id', $user->id)->where('discount_type', 'NO DISCOUNT')->count(),
                ],
                'Category' => [
                    'Regular' => $students->where('teacher_id', $user->id)->where('course_selection', 'Regular')->groupBy('student_id')->count(),
                    'Fast Track' => $students->where('teacher_id', $user->id)->where('course_selection', 'Fast Track')->groupBy('student_id')->count(),
                    'Crash Program' => $students->where('teacher_id', $user->id)->where('course_selection', 'Crash Program')->groupBy('student_id')->count(),
                ],
                'Gender' => [
                    'Male' => $students->where('teacher_id', $user->id)->where('gender', 'Male')->groupBy('student_id')->count(),
                    'Female' => $students->where('teacher_id', $user->id)->where('gender', 'Female')->groupBy('student_id')->count(),
                ]
            ];
        }

//        dd($teachers);

        return view('reports.summary-all-teacher', ['teachers' => $teachers, 'start_date' => $start_date, 'end_date' => $end_date]);
    }


    public function teacher_wise_student_timing(Request $request)
    {
        $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : 1;

        $requestedTeacherIds = $request->input('teacherIds', []);
        $teacherIds = !empty($requestedTeacherIds)
            ? $requestedTeacherIds
            : User::where('status', 'active')->pluck('id')->toArray();

        $statusTypes = $request->has('statusTypes') ? (array) $request->input('statusTypes') : [2];

        $start_date = $request->input('start_date') && !empty($request->input('start_date'))
            ? Carbon::parse($request->input('start_date'))
            : Carbon::now()->startOfMonth();

        $end_date = $request->input('end_date') && !empty($request->input('end_date'))
            ? Carbon::parse($request->input('end_date'))
            : Carbon::now()->endOfMonth();

        $statusList = "'" . implode("', '", $statusTypes) . "'";




        $latestStatusSubquery = DB::table('student_status_histories as ssh_latest')
            ->select('ssh_latest.student_id', DB::raw('MAX(ssh_latest.created_at) as latest_time'))
            ->groupBy('ssh_latest.student_id');

        $students = DB::table('students as s')
            ->joinSub($latestStatusSubquery, 'latest_status', function ($join) {
                $join->on('latest_status.student_id', '=', 's.id');
            })
            ->join('student_status_histories as ssh', function ($join) {
                $join->on('ssh.student_id', '=', 's.id')
                    ->on('ssh.created_at', '=', 'latest_status.latest_time');
            })
            ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
            ->join('fee_schedules as fs', 'fs.student_id', '=', 's.id')
            ->whereBetween('fs.course_start_date', [$start_date->format('Y-m-d'), $end_date->format('Y-m-d')])
            ->whereIn('ssh.status_id', $statusTypes)
            ->where('fs.branch_id', '=', $branchId)
            ->whereNotIn('fs.course_id', [1, 14, 15])
            ->whereIn('fs.teacher_id', $teacherIds)
            ->select(
                's.id',
                DB::raw("CONCAT(s.firstname, ' ', s.lastname) AS NAME"),
                'ssh.status_id',
                'sts.name AS student_status',
                'fs.*'
            )
            ->get();



        // Define the time slots we're interested in
        $timeSlots = [
            '09:00:00-10:00:00',
            '10:00:00-11:00:00',
            '11:00:00-12:00:00',
            '12:00:00-13:00:00',
            '13:00:00-14:00:00',
            '14:00:00-15:00:00',
            '15:00:00-16:00:00',
            '16:00:00-17:00:00',
            '17:00:00-18:00:00',
            '18:00:00-19:00:00',
            '19:00:00-20:00:00',
            '20:00:00-21:00:00',
        ];

        // Initialize the array to hold counts for each teacher
        $teacher = [];

        // Initialize an array to track which courses have been counted for each teacher
        $coursesCounted = [];

        // Loop through each student record
        foreach ($students as $std) {
            // Get the teacher ID and course ID from the current student record
            $teacherId = $std->teacher_id;
            $courseId = $std->course_id;

            // If the teacher's array is not already initialized, do so
            if (!isset($teacher[$teacherId])) {
                // Initialize counts for each time slot to zero
                $teacher[$teacherId] = array_fill_keys($timeSlots, 0);
                // Initialize total count to zero
                $teacher[$teacherId]['total'] = 0;
            }

            // Create a unique key for the teacher-course combination
            $teacherCourseKey = $teacherId . '-' . $courseId;

            // Check if we've already counted this course for this teacher
            if (!isset($coursesCounted[$teacherCourseKey])) {
                // Mark this course as counted for this teacher
                $coursesCounted[$teacherCourseKey] = true;
                // Increment the total count for this teacher
                $teacher[$teacherId]['total']++;
            }

            // Get the course's start and end times
            $courseStartTime = $std->course_start_time; // e.g., '18:00:00'
            $courseEndTime = $std->course_end_time;     // e.g., '19:00:00'

            // Iterate over each time slot to check for overlaps
            foreach ($timeSlots as $slot) {
                // Split the time slot into start and end times
                list($slotStart, $slotEnd) = explode('-', $slot); // e.g., ['18:00:00', '19:00:00']

                // Check if the course overlaps with the current time slot
                if (
                    ($courseStartTime >= $slotStart && $courseStartTime < $slotEnd) || // Course starts within the slot
                    ($courseEndTime > $slotStart && $courseEndTime <= $slotEnd) ||     // Course ends within the slot
                    ($courseStartTime <= $slotStart && $courseEndTime >= $slotEnd)     // Course covers the entire slot
                ) {
                    // Increment the count for this time slot
                    $teacher[$teacherId][$slot]++;
                }
            }
        }

// Initialize grand totals
        $grandTotal = array_fill_keys($timeSlots, 0);
        $grandTotal['total'] = 0;

// Prepare data for each teacher and calculate totals
        $results = [];
        foreach ($teacher as $teacherId => $counts) {
            // Calculate the total for each teacher
            $teacherTotal = 0;
            foreach ($timeSlots as $slot) {
                $teacherTotal += $counts[$slot];
                $grandTotal[$slot] += $counts[$slot]; // Add to grand total per time slot
            }
            $counts['teacher_total'] = $teacherTotal;
            $grandTotal['total'] += $teacherTotal; // Add to overall grand total
            $results[$teacherId] = $counts;
        }

// Fetch teacher names
        $teacherNames = \App\Models\User::whereIn('id', array_keys($teacher))->pluck('name', 'id')->toArray();

// Pass data to the view
        return view('reports.teacher-wise-student-timing', [
            'results' => $results,
            'teacherNames' => $teacherNames,
            'time_slot' => $timeSlots,
            'start_date' => $start_date, // Your start date variable
            'end_date' => $end_date,     // Your end date variable
            'grandTotal' => $grandTotal,
        ]);

    }



    public function download_student_information_excel(Request $request)
    {
        $filters = $request->query('filter', []);
        $user = auth()->user();

        return Excel::download(new StudentsExport($filters, $user), 'students.xlsx');
    }


}
