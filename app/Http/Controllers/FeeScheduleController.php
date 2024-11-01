<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFeeScheduleRequest;
use App\Http\Requests\UpdateFeeScheduleRequest;
use App\Models\Account;
use App\Models\FeeSchedule;
use App\Models\Income;
use App\Models\Student;
use App\Models\StudentBalance;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

class FeeScheduleController extends Controller implements HasMiddleware
{

    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:student-invoicing-access', only: ['feeSchedule']),
        ];
    }

    public function feeSchedule(Student $student)
    {
        return view('students.fee-schedule', compact('student'));
    }

    public function feeScheduleUpdate(Request $request, Student $student, FeeSchedule $feeSchedule)
    {
        $validatedData = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'course_selection' => 'required|in:Regular,Fast Track,Crash Program',
            'course_start_date' => 'required|date',
            'course_end_date' => 'required|date|after_or_equal:course_start_date',
            'course_start_time' => 'required|date_format:H:i:s',
            'course_end_time' => 'required|date_format:H:i:s|after:course_start_time',
            'teacher_id' => 'required|exists:users,id',
        ]);

        $feeSchedule->update($validatedData);

        return redirect()->route('admission.fee-schedule', $student->id)->with('success', 'Fee schedule updated successfully.');

    }

    public function feeScheduleThermalPrint(Student $student, FeeSchedule $feeSchedule)
    {

        return view('students.fee-schedule-thermal-print', compact('student','feeSchedule'));
    }

    public function payFee(Request $request, Student $student, FeeSchedule $feeSchedule)
    {

        DB::beginTransaction();

        try {

            if ($request->hasFile('scanned_receipts')) {
                $cnicFrontPic = $request->file('scanned_receipts')->store('scanned_receipts', 'public');
                $request->merge(['payment_scanned_path' => $cnicFrontPic]);
            }

            $payment_amount = $request->payment_amount;
            $check_income_type = 'credit';
            $type = "CREDIT";
            if ($feeSchedule->is_return_voucher === "Yes") {
                $payment_amount = -$payment_amount;
                $type = "DEBIT";
                $check_income_type = 'debit';
            }

            $payment_date = $request->payment_date;
            $day_pass_overdue = 0;
            $issue_date = $feeSchedule->issue_date;
            $due_date = $feeSchedule->due_date;


            // Calculate day_pass_overdue
            // Ensure $due_date and $payment_date are instances of Carbon. If not, convert them.
            $due_date = Carbon::parse($due_date);
            $payment_date = Carbon::parse($payment_date);


            // Compare dates
            if ($payment_date->gt($due_date)) { // If payment_date is greater than due_date
                $day_pass_overdue = $due_date->diffInDays($payment_date);
            }
            else {
                // Payment is early or on time, calculate as negative or zero
                $day_pass_overdue = -1 * $payment_date->diffInDays($due_date);
            }

            $feeSchedule->payment_date = $payment_date;
            $feeSchedule->comments = $request->comments;
            $feeSchedule->teacher_id = $request->teacher_id;
            $feeSchedule->payment_amount = $payment_amount;
            $feeSchedule->day_pass_overdue = $day_pass_overdue;
            $feeSchedule->fee_collected_by_id = auth()->user()->id;
            $feeSchedule->payment_scanned_path = $request->payment_scanned_path;
            $feeSchedule->status = 'Paid';
            $feeSchedule->save();




            StudentBalance::create([
                'student_id' => $student->id,
                'fee_schedule_id' => $feeSchedule->id,
                'balance' => $payment_amount,
                'type' => $type,
            ]);

            $lastTransactionRecord = Transaction::where('branch_id', $feeSchedule->branch_id)
                ->orderByDesc('id')
                ->first();

            $newBalance = $lastTransactionRecord?->balance + $payment_amount;

            $transaction = Transaction::create([
                'user_id' => auth()->user()->id,
                'branch_id' => $feeSchedule->branch_id,
                'student_id' => $student->id,
                'fee_schedule_id' => $feeSchedule->id,
                'transaction_date' => $payment_date,
                'description' => $request->comments,
                'instrument_number' => $request->instrument_number,
                'amount' => $payment_amount,
                'transaction_type' => $check_income_type,
                'balance' => $newBalance,
                'account_category_id' => 1,
                'path_attachment' => $request->payment_scanned_path,
            ]);

            DB::commit();
            session()->flash('success', 'Fee received successfully.');
            // Redirect to a relevant route upon success
            return to_route('admission.fee-schedule', $student->id);
            // all good
        } catch (\Exception $e) {
            DB::rollback();

            report($e);
            return back()->withErrors('Error processing payment: ' . $e->getMessage());
            // something went wrong
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreFeeScheduleRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(FeeSchedule $feeSchedule)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(FeeSchedule $feeSchedule)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateFeeScheduleRequest $request, FeeSchedule $feeSchedule)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Student $student, FeeSchedule $feeSchedule)
    {
        if ($feeSchedule->status == "Paid") {
            session()->flash('error', 'You cannot delete paid fee schedule.');
            // Redirect to a relevant route upon success
            return to_route('admission.fee-schedule', $student->id);
        }

        $feeSchedule->delete();
        // Optionally, add a success message
        session()->flash('success', 'Schedule deleted successfully.');
        // Redirect to a relevant route upon success
        return to_route('admission.fee-schedule', $student->id);
    }
}
