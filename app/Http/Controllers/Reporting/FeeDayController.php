<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Services\Pdf\PdfFactory;
use App\Services\Reporting\FeeDay;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Daily fee print desk (permission reports.fee_day; sending needs reports.fee_day_send). */
class FeeDayController extends Controller
{
    public function index(Request $request): Response
    {
        $d = new FeeDay($request->user(), (array) $request->query('filter', []));

        return Inertia::render('Reporting/FeeDay', [
            'applied' => $d->applied(),
            'rows' => $d->rows()->all(),
            'hours' => $d->hours(),
            'totals' => $d->totals(),
            'options' => $d->options(),
            'can' => ['send' => $request->user()->can('reports.fee_day_send'), 'collect' => $request->user()->can('payments.collect')],
            'max' => FeeDay::MAX_PRINT,
        ]);
    }

    /** One PDF of every (or the ticked) document of the day, ordered by hour. */
    public function print(Request $request): HttpResponse
    {
        $data = $request->validate([
            'docs' => ['nullable', Rule::in(['all', 'invoices', 'receipts'])],
            'format' => ['nullable', Rule::in(['a4', 'thermal'])],
            'ids' => ['nullable', 'string', 'max:20000'],
        ]);
        $d = new FeeDay($request->user(), (array) $request->query('filter', []));
        $bytes = $d->printAll($data['docs'] ?? 'all', $data['format'] ?? 'a4', $this->ids($data['ids'] ?? null));

        return PdfFactory::inline($bytes, 'fee-documents-'.$d->date->toDateString().'.pdf');
    }

    /** A4 list of the day (one table, hour sub-totals) for the cashier's file. */
    public function list(Request $request, PdfFactory $pdf): HttpResponse
    {
        $d = new FeeDay($request->user(), (array) $request->query('filter', []));
        $tenant = app(CurrentTenant::class);
        $bytes = $pdf->fromView('reporting.fee-day-pdf', [
            'rows' => $d->rows(), 'hours' => $d->hours(), 'totals' => $d->totals(), 'date' => $d->date,
            'company' => Company::query()->find($tenant->companyId()), 'branch' => $tenant->branchId() ? Branch::query()->find($tenant->branchId()) : null,
            'printedBy' => $request->user()->name,
        ], PdfFactory::A4, true, 'Fee desk '.$d->date->format('d-M-Y'));

        return PdfFactory::inline($bytes, 'fee-desk-'.$d->date->toDateString().'.pdf');
    }

    /** preview=1: counts only (the confirmation modal); otherwise queues the messages. */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['whatsapp', 'sms', 'email'])],
            'docs' => ['nullable', Rule::in(['all', 'invoices', 'receipts'])],
            'ids' => ['nullable', 'array', 'max:'.FeeDay::MAX_PRINT], 'ids.*' => ['uuid'],
            'filter' => ['nullable', 'array'],
            'preview' => ['nullable', 'boolean'],
        ]);
        $d = new FeeDay($request->user(), (array) ($data['filter'] ?? []));
        $ids = isset($data['ids']) ? array_values($data['ids']) : null;

        return response()->json($request->boolean('preview')
            ? $d->sendPreview($data['channel'], $data['docs'] ?? 'all', $ids)
            : $d->send($data['channel'], $data['docs'] ?? 'all', $ids));
    }

    /** @return list<string>|null */
    private function ids(?string $csv): ?array
    {
        if ($csv === null || trim($csv) === '') {
            return null;
        }

        return array_values(array_filter(explode(',', $csv), fn ($x) => preg_match('/^[0-9a-f-]{36}$/i', $x) === 1));
    }
}
