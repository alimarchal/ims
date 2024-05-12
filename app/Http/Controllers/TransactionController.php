<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Models\Transaction;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class TransactionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {


        $transaction = QueryBuilder::for(Transaction::class)
            ->allowedIncludes([
                'account',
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
            ->defaultSort('id')
            ->with([
                'account',
                'account_category',
            ])->get();


        return view('transactions.index', compact('transaction'));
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
    public function store(StoreTransactionRequest $request)
    {
        //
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
