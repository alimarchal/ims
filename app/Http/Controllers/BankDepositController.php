<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBankDepositRequest;
use App\Http\Requests\UpdateBankDepositRequest;
use App\Models\BankDeposit;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class BankDepositController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:bank-deposit-access', only: ['index']),
            new Middleware('role_or_permission:bank-deposit-add', only: ['create']),
        ];
    }
    public function index()
    {

        $bank_deposit = QueryBuilder::for(BankDeposit::class)
            ->allowedFilters([
                AllowedFilter::exact('id'),
                AllowedFilter::exact('user_id'),
                AllowedFilter::exact('instrument_number'),
                AllowedFilter::exact('branch_id'),
                AllowedFilter::exact('bank_name'),
                AllowedFilter::exact('account_number'),
                AllowedFilter::exact('deposit_type'),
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
        $bankAccounts = $this->getBankAccountList();
        return view('bank-deposit.create', compact('bankAccounts'));
    }

    public function getBankAccountList(){
        return [
            ['bank_name' => 'Meezan Bank (Salahuddin) - Madina Market Branch Muzaffarabad AJK', 'account_number' => '34020100298708'],
            ['bank_name' => 'United Bank Limited (UBL) - MOON CREATIONS', 'account_number' => '1105202176468'],
            // Add more banks as needed
        ];
    }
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
            'bank_name' => $request->bank_name,
            'account_number' => $request->account_number,
            'deposit_type' => $request->deposit_type,
            'path_attachment' => $request->path_attachment,
        ]);
        session()->flash('success', 'Bank deposit has been created successfully...');
        return redirect()->route('bank-deposit.index');
    }

}
