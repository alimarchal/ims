<?php

namespace App\Http\Controllers\Accounting;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Accounting months (institute wide): close (no more postings) and reopen with a reason. */
class PeriodController extends AccountingController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Accounting/Periods', ['periods' => $this->books->periods($this->companyId())]);
    }

    public function close(Request $request, string $month): RedirectResponse
    {
        $this->books->closePeriod($this->companyId(), $month);

        return back()->with('success', __('Month :m closed.', ['m' => $month]));
    }

    public function reopen(Request $request, string $month): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->books->reopenPeriod($this->companyId(), $month, $data['reason']);

        return back()->with('success', __('Month :m reopened.', ['m' => $month]));
    }
}
