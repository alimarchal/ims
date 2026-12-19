<?php

namespace App\Http\Controllers\Accounting;

use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function pdf(Request $request, string $voucher, PdfFactory $pdf): HttpResponse
    {
        $scope = $this->objectScope($request);
        $data = $this->books->voucher($scope, $voucher);
        $company = DB::table('companies')->where('id', app(CurrentTenant::class)->companyId())->first(['name', 'address', 'city', 'phone', 'email']);
        $bytes = $pdf->fromView('accounting.pdf.voucher', ['v' => $data, 'company' => $company, 'printed_at' => now()->format('d-M-Y H:i')], PdfFactory::A4, $request->boolean('bw', true), 'Voucher '.$voucher);

        return PdfFactory::inline($bytes, 'voucher-'.$voucher.'.pdf');
    }

    public function reverse(Request $request, string $voucher): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $number = $this->books->reverse($this->objectScope($request), $voucher, $data['reason']);

        return to_route('accounting.vouchers.show', $number)->with('success', __('Voucher :v reversed by :n.', ['v' => $voucher, 'n' => $number]));
    }

    public function attachment(Request $request, string $voucher, int $attachment): HttpResponse
    {
        $file = $this->books->attachment($this->objectScope($request), $voucher, $attachment);
        abort_unless(Storage::disk($file['disk'])->exists($file['path']), 404);

        return Storage::disk($file['disk'])->response($file['path'], $file['name'], ['Content-Type' => $file['mime'] ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }
}
