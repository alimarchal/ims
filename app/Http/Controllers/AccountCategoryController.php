<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccountCategoryRequest;
use App\Http\Requests\UpdateAccountCategoryRequest;
use App\Models\AccountCategory;

class AccountCategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $categories = AccountCategory::all();
        return view('account-categories.index', compact('categories'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('account-categories.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAccountCategoryRequest $request)
    {
        AccountCategory::create($request->all());
        session()->flash('success', 'New account category has been created successfully...');
        return redirect()->route('accountCategory.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(AccountCategory $accountCategory)
    {
//        return view('account-categories.show', compact('accountCategory'));

    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(AccountCategory $accountCategory)
    {
        return view('account-categories.edit', compact('accountCategory'));

    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAccountCategoryRequest $request, AccountCategory $accountCategory)
    {
        session()->flash('success', 'Account category has been updated successfully...');
        $accountCategory->update($request->all());
        return redirect()->route('accountCategory.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AccountCategory $accountCategory)
    {
//        $accountCategory->delete();
//        return redirect()->route('account_categories.index');
    }
}
