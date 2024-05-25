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

    public function mcsit_ledger_account(Request $request)
    {
        // Initialize the data array
        $data = [];

        // Get the current month's first and last days
        $start_date = Carbon::now()->startOfMonth();
        $end_date = Carbon::now()->endOfMonth();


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
            $dailyTransactions = Transaction::whereDate('transaction_date', $formattedDate)->get();
            $dailyBankDeposits = BankDeposit::whereDate('deposit_date', $formattedDate)->sum('amount');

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
                'Bank Deposits' => $dailyBankDeposits
            ];

        }

        return view('reports.mcsit-ledger-account', compact('data', 'incomeCategories', 'expenseCategories','start_date', 'end_date'));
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
