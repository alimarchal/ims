<?php

namespace App\Http\Controllers\Accounting;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Accounting home: cash / bank balances, this month's income vs expense, receivable, 6-month trend, branch comparison (head office). */
class HomeController extends AccountingController
{
    public function __invoke(Request $request): Response
    {
        $scope = $this->scope($request);

        return Inertia::render('Accounting/Home', $this->books->home($scope) + $this->branchProps($request, $scope) + ['can' => $this->can($request)]);
    }
}
