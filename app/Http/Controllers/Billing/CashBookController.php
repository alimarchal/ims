<?php

namespace App\Http\Controllers\Billing;

use App\Services\Billing\BillingDocuments;
use App\Services\Billing\CashBook;
use App\Services\Pdf\PdfFactory;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Day book of the current branch (totals by method and cashier) and the end-of-day cash close. */
class CashBookController extends BillingController
{
    public function index(Request $request, CashBook $book): Response
    {
        $date = $this->date($request);
        $branchId = $this->tenant()->branchId();

        return Inertia::render('Billing/CashBook', [
            'date' => $date,
            'today' => CarbonImmutable::today()->toDateString(),
            'branch_ready' => $branchId !== null,
            'day' => $branchId ? $book->day($branchId, $date) : null,
            'can' => ['close' => $request->user()->can('cashbook.close'), 'reopen' => $request->user()->can('cashbook.reopen')],
        ]);
    }

    public function close(Request $request, CashBook $book): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $book->close($this->branchId(), $data['date'], $data['counted_cash'], $data['note'] ?? null, $request->user());

        return back()->with('success', __('Cash book closed for the day.'));
    }

    public function reopen(Request $request, CashBook $book): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $book->reopen($this->branchId(), $data['date'], $data['reason'], $request->user());

        return back()->with('success', __('The day is open again. Close it once more when you are done.'));
    }

    public function pdf(Request $request, CashBook $book, BillingDocuments $docs): HttpResponse
    {
        $branchId = $this->branchId();
        $date = $this->date($request);

        return PdfFactory::inline($docs->dayBook($branchId, $book->day($branchId, $date), $request->boolean('bw'), PdfFactory::paper($request->query('format'))), 'daybook-'.$date.'.pdf');
    }

    private function date(Request $request): string
    {
        $d = (string) $request->query('date', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? CarbonImmutable::parse($d)->toDateString() : CarbonImmutable::today()->toDateString();
    }
}
