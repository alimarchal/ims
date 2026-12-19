<?php

namespace App\Http\Controllers\Accounting;

use App\Services\Accounting\AccountingBridge;
use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Financial reports in the branch scope (one branch, or consolidated for head office) + CSV / PDF export. */
class ReportController extends AccountingController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Accounting/Reports/Index', ['reports' => AccountingBridge::REPORTS]);
    }

    public function show(Request $request, string $report): Response
    {
        abort_unless(in_array($report, AccountingBridge::REPORTS, true), 404);
        $scope = $this->scope($request);
        $filters = $this->filters($request);

        return Inertia::render('Accounting/Reports/Show', [
            'report' => $report,
            'result' => $this->books->report($scope, $report, $filters),
            'filters' => $filters,
            'accounts' => $report === 'general-ledger' ? $this->books->postingAccounts($this->companyId()) : [],
        ] + $this->branchProps($request, $scope));
    }

    public function export(Request $request, string $report, string $format, PdfFactory $pdf): HttpResponse
    {
        abort_unless(in_array($report, AccountingBridge::REPORTS, true), 404);
        $scope = $this->scope($request);
        $result = $this->books->report($scope, $report, $this->filters($request));
        $branch = $scope->consolidated ? __('All branches') : (string) DB::table('branches')->where('company_id', $scope->companyId)->where('id', $scope->branchIds[0])->value('name');
        $file = $report.'-'.$result['to'];

        if ($format === 'csv') {
            return new StreamedResponse(function () use ($result): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $result['columns']);
                foreach ($result['rows'] as $row) {
                    fputcsv($out, array_map(fn ($c) => self::cell($row[$c] ?? ''), $result['columns']));
                }
                foreach ($result['totals'] ?? [] as $k => $v) {
                    fputcsv($out, ['total: '.$k, $v]);
                }
                fclose($out);
            }, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$file.'.csv"']);
        }

        $company = DB::table('companies')->where('id', app(CurrentTenant::class)->companyId())->value('name');
        $bytes = $pdf->fromView('accounting.pdf.report', ['report' => $report, 'r' => $result, 'company' => $company, 'branch' => $branch, 'printed_at' => now()->format('d-M-Y H:i')],
            count($result['columns']) > 6 ? PdfFactory::A4_LANDSCAPE : PdfFactory::A4, true, $report);

        return PdfFactory::inline($bytes, $file.'.pdf');
    }

    /** Neutralise spreadsheet formulas in exported text cells. */
    private static function cell(mixed $v): string
    {
        $v = (string) $v;

        return $v !== '' && in_array($v[0], ['=', '+', '@', "\t", "\r"], true) || ($v !== '' && $v[0] === '-' && ! is_numeric($v)) ? "'".$v : $v;
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        $account = $this->param($request, 'account');

        return $this->dates($request) + (is_string($account) && preg_match('/^[0-9A-Z.-]{1,30}$/', $account) === 1 ? ['account' => $account] : []);
    }
}
