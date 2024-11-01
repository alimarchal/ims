<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Models\AccountCategory;
use App\Models\Transaction;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class TransactionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [

            new Middleware('role_or_permission:transaction-access', only: ['index']),
            new Middleware('role_or_permission:transaction-create', only: ['create']),

        ];
    }
    public function index()
    {


        $transaction = QueryBuilder::for(Transaction::class)
            ->allowedIncludes([
                'account_category',
            ])
            ->allowedFilters([
                AllowedFilter::exact('id'),
                AllowedFilter::exact('user_id'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('student_id'),
                AllowedFilter::exact('fee_schedule_id'),
                AllowedFilter::exact('account_id'),
//                AllowedFilter::exact('transaction_date'),
                AllowedFilter::exact('transaction_type'),
                AllowedFilter::exact('account_category_id'),
                AllowedFilter::exact('description'),
                AllowedFilter::exact('amount'),
                AllowedFilter::scope('starts_between'),
//                'transaction_date',
            ])
            ->orderBy('transaction_date', 'DESC')
            ->with([
                'account_category',
            ])->paginate(50)->withQueryString();


        return view('transactions.index', compact('transaction'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('transactions.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTransactionRequest $request)
    {

        DB::beginTransaction();

        try {

            if ($request->hasFile('scanned_receipts')) {
                $scanned_attachment = $request->file('scanned_receipts')->store('scanned_transaction_receipts', 'public');
                $request->merge(['path_attachment' => $scanned_attachment, 'user_id' => auth()->user()->id]);
            }

            $account_category = AccountCategory::find($request->account_category_id);
            $transaction_type = $account_category->category_type == "Income"? 'credit' : 'debit';
            $amount =   $transaction_type == 'debit'? $request->amount * -1 : $request->amount;

            $lastTransactionRecord = Transaction::where('branch_id', $request->branch_id)
                ->orderByDesc('id')
                ->first();

            $newBalance = $lastTransactionRecord->balance + $amount;

            Transaction::create([
                'user_id' => $request->user_id,
                'branch_id' => $request->branch_id,
                'teacher_id' => $request->teacher_id,
                'transaction_date' => now(),
                'description' => $request->description,
                'instrument_number' => $request->instrument_number,
                'amount' => $amount,
                'transaction_type' => $transaction_type,
                'balance' => $newBalance,
                'account_category_id' => $account_category->id,
                'path_attachment' => $request->path_attachment,
            ]);

            DB::commit();
            session()->flash('success', 'Fee received successfully.');
            // Redirect to a relevant route upon success
            return to_route('transactions.index');
            // all good
        } catch (\Exception $e) {
            DB::rollback();

            report($e);
            return back()->withErrors('Error processing transaction: ' . $e->getMessage());
            // something went wrong
        }



    }

    /**
     * Display the specified resource.
     */
    public function show(Transaction $transaction)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Transaction $transaction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTransactionRequest $request, Transaction $transaction)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Transaction $transaction)
    {
        //
    }
}
