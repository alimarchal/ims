<?php

namespace App\Http\Controllers;

use App\Models\AccountCategory;
use App\Models\BankDeposit;
use App\Models\FeeSchedule;
use App\Models\InstituteClassTime;
use App\Models\Student;
use App\Models\TeacherStudent;
use App\Models\Transaction;
use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        // Fetch and handle branch_id, casting to integer if it's not empty
        $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : 1;

        // Handle teacherIds input
        $teacherIds = $request->input('teacherIds', []);
        if (!empty($teacherIds)) {
            $teacherIds = is_array($teacherIds) ? $teacherIds : [$teacherIds];
            $teacherIds = array_map('intval', $teacherIds);
        } else {
            $teacherIds = User::where('status', 'active')->pluck('id')->toArray();
        }
        $teacherIdsString = implode(',', $teacherIds);

        // Similar handling for statusTypes if needed, though usually these would be strings
        $statusTypes = $request->has('statusTypes') ? (array) $request->input('statusTypes') : ['Active', 'Enrolled'];

        // Initialize start_date and end_date with checks for empty values
        $start_date = $request->input('start_date') && !empty($request->input('start_date'))
            ? Carbon::parse($request->input('start_date'))
            : Carbon::now()->startOfMonth(); // Default to the start of the current month if start_date is empty

        $end_date = $request->input('end_date') && !empty($request->input('end_date'))
            ? Carbon::parse($request->input('end_date'))
            : Carbon::now()->endOfMonth(); // Default to the end of the current month if end_date is empty

        $statusList = "'" . implode("','", $statusTypes) . "'";

        $query = "
    WITH StudentCounts AS (
        SELECT 
            u.id AS teacher_id,
            u.name AS teacher_name,
            COUNT(DISTINCT CASE 
                WHEN s.created_at BETWEEN ? AND ? THEN s.id 
            END) AS new_admission_students,
            COUNT(DISTINCT CASE 
                WHEN fs.discount_type = 'PERCENTAGE' AND fs.discounted_number <= 10 THEN s.id 
            END) AS `10%`,
            COUNT(DISTINCT CASE 
                WHEN fs.discount_type = 'PERCENTAGE' AND fs.discounted_number > 10 AND fs.discounted_number <= 20 THEN s.id 
            END) AS `20%`,
            COUNT(DISTINCT CASE 
                WHEN fs.discount_type = 'PERCENTAGE' AND fs.discounted_number > 20 AND fs.discounted_number <= 50 THEN s.id 
            END) AS `50%`,
            COUNT(DISTINCT CASE 
                WHEN fs.discount_type = 'PERCENTAGE' AND fs.discounted_number > 50 AND fs.discounted_number <= 100 THEN s.id 
            END) AS `100%`,
            COUNT(DISTINCT CASE 
                WHEN fs.discount_type = 'FLAT' AND fs.discounted_number > 90 THEN s.id 
            END) AS special_students,
            COUNT(DISTINCT CASE 
                WHEN fs.course_selection = 'Crash Program' THEN s.id 
            END) AS crash_program,
            COUNT(DISTINCT CASE 
                WHEN fs.course_selection = 'Fast Track' THEN s.id 
            END) AS fast_track,
            COUNT(DISTINCT CASE 
                WHEN fs.course_selection = 'Regular' THEN s.id 
            END) AS regular,
            COUNT(DISTINCT CASE WHEN s.gender = 'Male' THEN s.id END) AS boys,
            COUNT(DISTINCT CASE WHEN s.gender = 'Female' THEN s.id END) AS girls,
            COUNT(DISTINCT CASE WHEN s.gender = 'Male' THEN s.id END) +
            COUNT(DISTINCT CASE WHEN s.gender = 'Female' THEN s.id END) AS total
        FROM 
            users u
        LEFT JOIN 
            fee_schedules fs ON u.id = fs.teacher_id
        LEFT JOIN 
            students s ON fs.student_id = s.id
        LEFT JOIN (
            SELECT student_id, MAX(created_at) AS latest_status_date
            FROM student_status_histories
            GROUP BY student_id
        ) latest ON s.id = latest.student_id
        LEFT JOIN 
            student_status_histories ssh ON ssh.student_id = latest.student_id 
            AND ssh.created_at = latest.latest_status_date
        LEFT JOIN 
            statuses st ON ssh.status_id = st.id
        WHERE 
            u.id IN ({$teacherIdsString})
            AND u.status = 'active'
            AND (st.name IN ({$statusList}) OR st.name IS NULL)
            AND (fs.course_start_date <= ? OR fs.course_start_date IS NULL)
            AND (fs.course_end_date >= ? OR fs.course_end_date IS NULL)
            AND (s.branch_id = ? OR s.branch_id IS NULL)
            AND (fs.deleted_at IS NULL OR fs.deleted_at IS NULL)
        GROUP BY 
            u.id, u.name
    )
    SELECT 
        teacher_name,
        new_admission_students,
        `10%`,
        `20%`,
        `50%`,
        `100%`,
        special_students,
        crash_program,
        fast_track,
        regular,
        boys,
        girls,
        total
    FROM 
        StudentCounts
    UNION ALL
    SELECT 
        'Total' AS teacher_name,
        SUM(new_admission_students) AS new_admission_students,
        SUM(`10%`) AS `10%`,
        SUM(`20%`) AS `20%`,
        SUM(`50%`) AS `50%`,
        SUM(`100%`) AS `100%`,
        SUM(special_students) AS special_students,
        SUM(crash_program) AS crash_program,
        SUM(fast_track) AS fast_track,
        SUM(regular) AS regular,
        SUM(boys) AS boys,
        SUM(girls) AS girls,
        SUM(boys)+SUM(girls) AS grand_total
    FROM 
        StudentCounts
    ORDER BY 
        CASE WHEN teacher_name = 'Total' THEN 1 ELSE 0 END, 
        teacher_name
    ";

        $results = DB::select($query, [
            $start_date->format('Y-m-d'),
            $end_date->format('Y-m-d'),
            $end_date->format('Y-m-d'),
            $start_date->format('Y-m-d'),
            $branchId
        ]);

        $defaultKeys = [
            'teacher_name', 'new_admission_students',
            '10%', '20%', '50%', '100%', 'special_students',
            'crash_program', 'fast_track', 'regular', 'boys', 'girls','total'
        ];

        $results = collect($results)->map(function ($item) use ($defaultKeys) {
            $itemArray = (array) $item;
            foreach ($defaultKeys as $key) {
                if (!isset($itemArray[$key])) {
                    $itemArray[$key] = 0;
                }
            }
            return (object) $itemArray;
        });

        return view('reports.summary-all-teacher', ['studentCounts' => $results]);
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
            ->whereBetween('fs.course_start_date', ['2024-10-01', '2024-10-30'])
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

// Now, $teacher array contains counts per time slot and total unique courses per teacher

// Example output structure:
// $teacher = [
//     1 => [ // Teacher ID
//         '09:00:00-10:00:00' => 2,
//         '10:00:00-11:00:00' => 1,
//         // ... other time slots
//         'total' => 3, // Total unique courses for teacher 1
//     ],
//     2 => [ // Teacher ID
//         '11:00:00-12:00:00' => 3,
//         '12:00:00-13:00:00' => 1,
//         // ... other time slots
//         'total' => 4, // Total unique courses for teacher 2
//     ],
//     // ... other teachers
// ];

// You can print or use the $teacher array as needed
//        dd($teacher);
//
//
//
//        $query = "
//    WITH TeacherCounts AS (
//        SELECT
//            u.id AS teacher_id,
//            u.name AS teacher_name,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '10:00:00' AND TIME(fs.course_end_time) > '09:00:00' THEN fs.student_id END) AS `09:00-10:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '11:00:00' AND TIME(fs.course_end_time) > '10:00:00' THEN fs.student_id END) AS `10:00-11:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '12:00:00' AND TIME(fs.course_end_time) > '11:00:00' THEN fs.student_id END) AS `11:00-12:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '13:00:00' AND TIME(fs.course_end_time) > '12:00:00' THEN fs.student_id END) AS `12:00-13:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '14:00:00' AND TIME(fs.course_end_time) > '13:00:00' THEN fs.student_id END) AS `13:00-14:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '15:00:00' AND TIME(fs.course_end_time) > '14:00:00' THEN fs.student_id END) AS `14:00-15:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '16:00:00' AND TIME(fs.course_end_time) > '15:00:00' THEN fs.student_id END) AS `15:00-16:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '17:00:00' AND TIME(fs.course_end_time) > '16:00:00' THEN fs.student_id END) AS `16:00-17:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '18:00:00' AND TIME(fs.course_end_time) > '17:00:00' THEN fs.student_id END) AS `17:00-18:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '19:00:00' AND TIME(fs.course_end_time) > '18:00:00' THEN fs.student_id END) AS `18:00-19:00`,
//            COUNT(DISTINCT CASE WHEN TIME(fs.course_start_time) < '20:00:00' AND TIME(fs.course_end_time) > '19:00:00' THEN fs.student_id END) AS `19:00-20:00`
//        FROM
//            users u
//        LEFT JOIN
//            fee_schedules fs ON u.id = fs.teacher_id
//        LEFT JOIN
//            students s ON fs.student_id = s.id
//        LEFT JOIN (
//            SELECT student_id, MAX(created_at) AS latest_status_date
//            FROM student_status_histories
//            GROUP BY student_id
//        ) latest ON s.id = latest.student_id
//        LEFT JOIN
//            student_status_histories ssh ON ssh.student_id = latest.student_id AND ssh.created_at = latest.latest_status_date
//        LEFT JOIN
//            statuses st ON ssh.status_id = st.id
//        WHERE
//            u.id IN (".implode(',', $teacherIds).")
//            AND u.status = 'active'
//            AND (fs.branch_id = ? OR fs.branch_id IS NULL)
//            AND (st.name IN ($statusList) OR st.name IS NULL)
//            AND (fs.course_start_date <= ? OR fs.course_start_date IS NULL)
//            AND (fs.course_end_date >= ? OR fs.course_end_date IS NULL)
//            AND fs.deleted_at IS NULL
//        GROUP BY
//            u.id, u.name
//    )
//    SELECT
//        teacher_id,
//        teacher_name,
//        `09:00-10:00`,
//        `10:00-11:00`,
//        `11:00-12:00`,
//        `12:00-13:00`,
//        `13:00-14:00`,
//        `14:00-15:00`,
//        `15:00-16:00`,
//        `16:00-17:00`,
//        `17:00-18:00`,
//        `18:00-19:00`,
//        `19:00-20:00`,
//        (`09:00-10:00` + `10:00-11:00` + `11:00-12:00` + `12:00-13:00` +
//         `13:00-14:00` + `14:00-15:00` + `15:00-16:00` + `16:00-17:00` +
//         `17:00-18:00` + `18:00-19:00` + `19:00-20:00`) AS Total
//    FROM
//        TeacherCounts
//    UNION ALL
//    SELECT
//     NULL AS teacher_id,
//        'Total' AS teacher_name,
//        SUM(`09:00-10:00`) AS `09:00-10:00`,
//        SUM(`10:00-11:00`) AS `10:00-11:00`,
//        SUM(`11:00-12:00`) AS `11:00-12:00`,
//        SUM(`12:00-13:00`) AS `12:00-13:00`,
//        SUM(`13:00-14:00`) AS `13:00-14:00`,
//        SUM(`14:00-15:00`) AS `14:00-15:00`,
//        SUM(`15:00-16:00`) AS `15:00-16:00`,
//        SUM(`16:00-17:00`) AS `16:00-17:00`,
//        SUM(`17:00-18:00`) AS `17:00-18:00`,
//        SUM(`18:00-19:00`) AS `18:00-19:00`,
//        SUM(`19:00-20:00`) AS `19:00-20:00`,
//        SUM(`09:00-10:00` + `10:00-11:00` + `11:00-12:00` + `12:00-13:00` +
//            `13:00-14:00` + `14:00-15:00` + `15:00-16:00` + `16:00-17:00` +
//            `17:00-18:00` + `18:00-19:00` + `19:00-20:00`) AS Total
//    FROM
//        TeacherCounts
//    ORDER BY
//        CASE WHEN teacher_name = 'Total' THEN 1 ELSE 0 END,
//        teacher_name
//    ";
//
//            $results = DB::select($query, [$branchId, $end_date, $start_date]);
//
//        $time_slot = [
//            '09-10am', '10-11am', '11-12pm', '12-01pm', '01-02pm',
//            '02-03pm', '03-04pm', '04-05pm', '05-06pm', '06-07pm', '07-08pm',
//        ];
//
////        dd($start_date);
//        return view('reports.teacher-wise-student-timing', compact('results', 'time_slot','start_date','end_date'));
//        return view('reports.teacher-wise-student-timing', compact('teacher'));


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

}
