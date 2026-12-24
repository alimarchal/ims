<?php

namespace App\Http\Controllers\Accounting;

use App\Services\Pdf\Figure;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Voucher list (branch-scoped), detail, A4 print/PDF, reversal (manual vouchers only), attachment download. */
class VoucherController extends AccountingController
{
    public function index(Request $request): Response
    {
        $scope = $this->scope($request);
        $filters = $this->dates($request) + array_filter([
            'q' => is_string($q = $this->param($request, 'q')) ? mb_substr(trim($q), 0, 60) : null,
            'type' => in_array($t = $this->param($request, 'type'), ['CRV', 'CPV', 'BRV', 'BPV', 'JV'], true) ? $t : null,
            'origin' => in_array($o = $this->param($request, 'origin'), ['manual', 'fees'], true) ? $o : null,
        ]);
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(10, min(100, (int) $request->query('per_page', 25)));

        return Inertia::render('Accounting/Vouchers/Index', [
            'vouchers' => $this->books->vouchers($scope, $filters, $page, $perPage),
            'filters' => $filters,
            'can' => $this->can($request),
        ] + $this->branchProps($request, $scope));
    }

    public function show(Request $request, string $voucher): Response
    {
        $scope = $this->objectScope($request);

        return Inertia::render('Accounting/Vouchers/Show', [
            'voucher' => $this->books->voucher($scope, $voucher),
            'can' => $this->can($request),
            'selection' => $scope->selection(),
        ]);
    }

    public function pdf(Request $request, string $voucher, PdfFactory $pdf, ListDocument $list): HttpResponse
    {
        $scope = $this->objectScope($request);
        $data = $this->books->voucher($scope, $voucher);
        $letterhead = Letterhead::data($data['branch_id'] ?? null);
        $bytes = PdfFactory::paper($request->query('format')) === PdfFactory::RECEIPT_80MM ? $list->render($this->slip($data), $letterhead, PdfFactory::RECEIPT_80MM)
            : $pdf->fromView('accounting.pdf.voucher', ['v' => $data] + $letterhead, PdfFactory::A4, $request->boolean('bw', true), 'Voucher '.$voucher);

        return PdfFactory::inline($bytes, 'voucher-'.$voucher.'.pdf');
    }

    /** @param array<string, mixed> $v @return array<string, mixed> */
    private function slip(array $v): array
    {
        $rs = ['type' => 'money', 'decimals' => 2];

        return [
            'title' => $v['type_name'] ?: $v['type'], 'period' => $v['number'], 'signs' => ['Prepared by', 'Received by'],
            'details' => array_filter([$v['reversed_by'] ? 'REVERSED BY '.$v['reversed_by'] : null]),
            'pairs' => [['Date', Carbon::parse($v['date'])->format('d-M-Y')], ['Being', $v['description']], ['Reference', $v['reference']], ['Reverses', $v['reverses']], ['Amount Rs', Figure::money($v['amount'])]],
            'note' => 'Amount in words: '.$v['amount_words'],
            'sections' => [ListDocument::section([['key' => 'account', 'text' => 'Account'], ['key' => 'code', 'text' => 'Code'], ['key' => 'description', 'text' => 'Narration'], ['key' => 'side', 'text' => 'Side'], ['key' => 'amount', 'text' => 'Rs'] + $rs],
                array_map(fn ($l) => (array) $l + ['side' => (float) $l['debit'] ? 'Debit' : 'Credit', 'amount' => (float) $l['debit'] ? $l['debit'] : $l['credit']], $v['lines']))],
        ];
    }

    public function reverse(Request $request, string $voucher): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $number = $this->books->reverse($this->objectScope($request), $voucher, $data['reason']);

        return to_route('accounting.vouchers.show', $number)->with('success', __('Voucher :v reversed by :n.', ['v' => $voucher, 'n' => $number]));
    }

    public function attachment(Request $request, string $voucher, int $file): HttpResponse
    {
        $doc = $this->books->attachment($this->objectScope($request), $voucher, $file);
        abort_unless(Storage::disk($doc['disk'])->exists($doc['path']), 404);

        return Storage::disk($doc['disk'])->response($doc['path'], $doc['name'], ['Content-Type' => $doc['mime'] ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }
}
