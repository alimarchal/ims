<?php

namespace App\Http\Controllers\Accounting;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Chart of accounts (tree with balances in the selected branch scope) and "add account" under a group. */
class ChartController extends AccountingController
{
    public function index(Request $request): Response
    {
        $scope = $this->scope($request);
        $manage = $this->user($request)->can('accounting.chart.manage');

        return Inertia::render('Accounting/Chart', [
            'accounts' => $this->books->chart($scope),
            'groups' => $manage ? $this->books->groupAccounts($this->companyId()) : [],
            'can' => $this->can($request),
        ] + $this->branchProps($request, $scope));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'parent' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Z.-]+$/'],
        ]);
        $code = $this->books->addAccount($this->companyId(), $data);

        return back()->with('success', __('Account :c added.', ['c' => $code]));
    }
}
