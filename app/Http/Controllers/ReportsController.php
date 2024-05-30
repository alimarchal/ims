<?php

namespace App\Http\Controllers;

use App\Models\AccountCategory;
use App\Models\BankDeposit;
use App\Models\FeeSchedule;
use App\Models\InstituteClassTime;
use App\Models\Student;
use App\Models\Transaction;
use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $branch_id = $request->input('branch_id', 1);

        // Initialize start_date and end_date with checks for empty values
        $start_date = $request->input('start_date') && !empty($request->input('start_date'))
            ? Carbon::parse($request->input('start_date'))
            : Carbon::now()->startOfMonth(); // Default to the start of the current month if start_date is empty

        $end_date = $request->input('end_date') && !empty($request->input('end_date'))
            ? Carbon::parse($request->input('end_date'))
            : Carbon::now()->endOfMonth(); // Default to the end of the current month if end_date is empty



        // Initialize the data array
        $data = [];

        // Get the current month's first and last days
        // $start_date = Carbon::now()->startOfMonth();
        // $end_date = Carbon::now()->endOfMonth();


        // Retrieve categories from the database
        $incomeCategories = AccountCategory::where('category_type', 'Income')->where('id' ,'<=', 2)->get();
        $expenseCategories = AccountCategory::where('category_type', 'Expense')->where('id' ,'>=', 2)->where('id','<=', 12)->get();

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
//            foreach ($dailyTransactions as $transaction) {
//                if ($transaction->transaction_type === 'credit') {
//                    // Credits should generally increase income
//                    if (array_key_exists($transaction->account_category_id, $dailyIncomeTotals)) {
//                        $dailyIncomeTotals[$transaction->account_category_id] += $transaction->amount;
//                    }
//                } elseif ($transaction->transaction_type === 'debit') {
//                    // Debits should generally increase expenses
//                    if (array_key_exists($transaction->account_category_id, $dailyExpenseTotals)) {
//                        $dailyExpenseTotals[$transaction->account_category_id] += $transaction->amount;
//                    }
//
//                    // If debits need to decrease income (e.g., for returns or refunds)
//                    if (array_key_exists($transaction->account_category_id, $dailyIncomeTotals)) {
//                        // Subtract the amount from income if it represents a refund or return
//                        $dailyIncomeTotals[$transaction->account_category_id] -= $transaction->amount;
//                    }
//                }
//            }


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
        // Set default branch_id and check for 'branch_id' in the request
        $branch_id = $request->input('branch_id', 1);

        // Initialize start_date and end_date with checks for empty values
        $start_date = $request->input('start_date') && !empty($request->input('start_date'))
            ? Carbon::parse($request->input('start_date'))
            : Carbon::now()->startOfMonth(); // Default to the start of the current month if start_date is empty

        $end_date = $request->input('end_date') && !empty($request->input('end_date'))
            ? Carbon::parse($request->input('end_date'))
            : Carbon::now()->endOfMonth(); // Default to the end of the current month if end_date is empty

        // Initialize the data array
        $data = [];

        // get all the teachers whose status is active
        $teachers = User::role('teacher')->where('branch_id', $branch_id)->get();

        foreach ($teachers as $teacher) {

            // Dynamic SQL query with placeholders

            $result = Student::query()
                ->selectRaw('count(teacher_id) as total')
                ->join(DB::raw('(
                    SELECT ssh.student_id, ssh.status_id, ssh.created_at
                    FROM student_status_histories ssh
                    INNER JOIN (
                        SELECT student_id, MAX(created_at) AS max_created_at
                        FROM student_status_histories
                        GROUP BY student_id
                    ) max_dates ON ssh.student_id = max_dates.student_id AND ssh.created_at = max_dates.max_created_at
                ) latest_status'), 'students.id', '=', 'latest_status.student_id')
                ->join('fee_schedules', 'students.id', '=', 'fee_schedules.student_id')
                ->whereBetween('students.created_at', [$start_date->format('Y-m-d 00:00:00'), $end_date->format('Y-m-d 23:59:59')])
                ->where('fee_schedules.teacher_id', $teacher->id)
                ->where('fee_schedules.course_id', 1)
                ->groupBy('students.id')
                ->first();

            $newStudentsCount = $result ? $result->total : 0;


            $result_gender_wise = $query = DB::table('students as s')
                ->select('s.gender', 'fs.teacher_id', DB::raw('COUNT(s.gender) as total'))
                ->join(DB::raw('(SELECT ssh.student_id, ssh.status_id, ssh.created_at
                     FROM student_status_histories ssh
                     INNER JOIN (SELECT student_id, MAX(created_at) AS max_created_at
                                 FROM student_status_histories
                                 GROUP BY student_id) max_dates
                     ON ssh.student_id = max_dates.student_id
                     AND ssh.created_at = max_dates.max_created_at) latest_status'), 's.id', '=', 'latest_status.student_id')
                ->join('fee_schedules as fs', 's.id', '=', 'fs.student_id')
                ->where('fs.teacher_id', $teacher->id)
                ->where('fs.course_id', 1)
                ->groupBy('s.id')
                ->groupBy('s.gender', 'fs.teacher_id')
                ->get();



            $total_boys = 0;
            $total_girls = 0;
            foreach ($result_gender_wise as $t) {
                if ($t->gender === "Male") {
                    $total_boys += $t->total;
                } elseif ($t->gender === "Female") {
                    $total_girls += $t->total;
                }
            }

            $data[$teacher->id][$teacher->name] = [
                'COMPLETED STUDENTS' => [
                    '03 MONTHS COMPLETE' => 0,
                    '06 MONTHS COMPLETE' => 0,
                    '01 YEAR COMPLETE' => 0
                ],
                'NEW STUDENTS' => $newStudentsCount,
                'FREE STUDENTS' => 0,
                'DISCOUNTED STUDENTS' => [
                    'UP TO 10%' => 0,
                    'UP TO 20%' => 0,
                    'UP TO 50%' => 0,
                    'SPECIAL DISCOUNT' => 0
                ],
                'FULL FEE' => 0,
                'CRASH PROGRAM' => 0,
                'FAST TRACK' => 0,
                'REGULAR STUDENTS' => 0,
                'TOTAL BOYS' => $total_boys,
                'TOTAL GIRLS' => $total_girls,
            ];
        }

        dd($data);
        // Get the current month's first and last days
        // $start_date = Carbon::now()->startOfMonth();
        // $end_date = Carbon::now()->endOfMonth();


        // Retrieve categories from the database
        $incomeCategories = AccountCategory::where('category_type', 'Income')->where('id' ,'<=', 2)->get();
        $expenseCategories = AccountCategory::where('category_type', 'Expense')->where('id' ,'>=', 2)->where('id','<=', 12)->get();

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
//            foreach ($dailyTransactions as $transaction) {
//                if ($transaction->transaction_type === 'credit') {
//                    // Credits should generally increase income
//                    if (array_key_exists($transaction->account_category_id, $dailyIncomeTotals)) {
//                        $dailyIncomeTotals[$transaction->account_category_id] += $transaction->amount;
//                    }
//                } elseif ($transaction->transaction_type === 'debit') {
//                    // Debits should generally increase expenses
//                    if (array_key_exists($transaction->account_category_id, $dailyExpenseTotals)) {
//                        $dailyExpenseTotals[$transaction->account_category_id] += $transaction->amount;
//                    }
//
//                    // If debits need to decrease income (e.g., for returns or refunds)
//                    if (array_key_exists($transaction->account_category_id, $dailyIncomeTotals)) {
//                        // Subtract the amount from income if it represents a refund or return
//                        $dailyIncomeTotals[$transaction->account_category_id] -= $transaction->amount;
//                    }
//                }
//            }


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


}
