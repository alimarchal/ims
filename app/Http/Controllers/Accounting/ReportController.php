<?php

namespace App\Http\Controllers\Accounting;

use App\Models\Platform\Setting;
use App\Services\Accounting\AccountingBridge;
use App\Services\Pdf\Figure;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Financial reports in the branch scope (one branch, or consolidated for head office) + CSV / PDF export. */
class ReportController extends AccountingController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Accounting/Reports/Index', [
            'reports' => AccountingBridge::REPORTS,
            'fiscal_start' => max(1, min(12, (int) Setting::lookup('finance.fiscal_year_start_month', 7, $this->companyId(), null))),
        ]);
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

    public function export(Request $request, string $report, string $format, PdfFactory $pdf, ListDocument $list): HttpResponse
    {
        abort_unless(in_array($report, AccountingBridge::REPORTS, true), 404);
        $scope = $this->scope($request);
        $result = $this->books->report($scope, $report, $this->filters($request));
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

        $letterhead = Letterhead::data($scope->consolidated ? null : $scope->branchIds[0]);
        $wide = match ($request->query('orient')) {
            'landscape' => true, 'portrait' => false, default => count($result['columns']) > 6
        };
        $bytes = PdfFactory::paper($request->query('format')) === PdfFactory::RECEIPT_80MM ? $list->render(self::slip($report, $result), $letterhead, PdfFactory::RECEIPT_80MM)
            : $pdf->fromView('accounting.pdf.report', ['report' => $report, 'r' => $result] + $letterhead, $wide ? PdfFactory::A4_LANDSCAPE : PdfFactory::A4, true, $report);

        return PdfFactory::inline($bytes, $file.'.pdf');
    }

    /** The same figures for the roll. @param array<string, mixed> $r @return array<string, mixed> */
    private static function slip(string $report, array $r): array
    {
        $heads = ['voucher' => 'Voucher', 'description' => 'Particulars', 'not_due' => 'Not yet due', 'days_1_30' => '1-30 days', 'days_31_60' => '31-60 days', 'days_61_90' => '61-90 days', 'over_90' => 'Over 90 days', 'unapplied' => 'Advances'];
        $rows = array_map(fn ($x) => (array) $x, collect($r['rows'])->all());
        $tot = $r['totals'] ?? [];
        $day = fn (string $d) => Carbon::parse($d)->format('d-M-Y');
        $groups = ['income-statement' => ['income' => 'Income', 'expense' => 'Expenses'], 'balance-sheet' => ['assets' => 'Assets', 'liabilities' => 'Liabilities', 'equity' => 'Equity']][$report] ?? null;
        $columns = array_map(fn (string $c) => ['key' => $c, 'text' => $heads[$c] ?? ucfirst(str_replace('_', ' ', $c)), 'decimals' => 2,
            'type' => $c === 'date' ? 'date' : (in_array($c, ['code', 'account', 'student', 'voucher', 'description'], true) ? 'text' : 'money')], $r['columns']);
        // the name, not the code, heads a block
        usort($columns, fn ($a, $b) => in_array($b['key'], ['account', 'student', 'description'], true) <=> in_array($a['key'], ['account', 'student', 'description'], true));

        return [
            'title' => ucwords(str_replace('-', ' ', $report)), 'period' => empty($r['as_of']) ? $day($r['from']).' to '.$day($r['to']) : 'As at '.$day($r['to']),
            'details' => isset($r['account']) ? [$r['account']['code'].' '.$r['account']['name']] : [],
            'pairs' => array_map(fn (string $k) => [['net' => 'Net profit Rs', 'opening' => 'Opening balance Rs', 'closing' => 'Closing balance Rs', 'difference' => 'Difference Rs'][$k], Figure::money($tot[$k])],
                array_values(array_filter(['net', 'opening', 'closing', 'difference'], fn ($k) => array_key_exists($k, $tot) && ($k !== 'difference' || round((float) $tot[$k], 2) != 0.0)))),
            'sections' => $groups === null
                ? [ListDocument::section($columns, $rows, $tot)]
                : array_map(function (string $key, string $label) use ($rows) {
                    $own = array_values(array_filter($rows, fn ($x) => ($x['section'] ?? null) === $key));

                    return ['heading' => $label] + ListDocument::section([['key' => 'account', 'text' => 'Account'], ['key' => 'code', 'text' => 'Code'], ['key' => 'amount', 'text' => 'Rs', 'type' => 'money', 'decimals' => 2]], $own, ['amount' => Figure::sum($own, 'amount')]);
                }, array_keys($groups), $groups),
        ];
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
