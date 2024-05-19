<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBankDepositRequest;
use App\Http\Requests\UpdateBankDepositRequest;
use App\Models\BankDeposit;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class BankDepositController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {

        $bank_deposit = QueryBuilder::for(BankDeposit::class)
            ->allowedFilters([
                AllowedFilter::exact('id'),
                AllowedFilter::exact('user_id'),
                AllowedFilter::exact('instrument_number'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::scope('starts_between'),
            ])
            ->defaultSort('id')->get();
        return view('bank-deposit.index', compact('bank_deposit'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('bank-deposit.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreBankDepositRequest $request)
    {

        if ($request->hasFile('scanned_receipts')) {
            $scanned_attachment = $request->file('scanned_receipts')->store('scanned_receipts_bank_deposit', 'public');
            $request->merge(['path_attachment' => $scanned_attachment]);
        }

        BankDeposit::create([
            'user_id' => auth()->user()->id,
            'branch_id' => $request->branch_id,
            'deposit_date' => $request->deposit_date,
            'amount' => $request->amount,
            'instrument_number' => $request->instrument_number,
            'path_attachment' => $request->path_attachment,
        ]);
        session()->flash('success', 'Bank deposit has been created successfully...');
        return redirect()->route('bankDeposit.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(BankDeposit $bankDeposit)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(BankDeposit $bankDeposit)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateBankDepositRequest $request, BankDeposit $bankDeposit)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BankDeposit $bankDeposit)
    {
        //
    }
}
