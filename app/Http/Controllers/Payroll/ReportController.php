<?php

namespace App\Http\Controllers\Payroll;

use App\Services\Payroll\Paisa;
use App\Services\Payroll\PayrollReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Payroll reports (approved payrolls only) for the visible branches, plus CSV download of the same table. */
class ReportController extends PayrollController
{
    public function index(Request $request, PayrollReports $reports): Response
    {
        [$report, $from, $to, $branches] = $this->filters($request);

        return Inertia::render('Payroll/Reports', [
            'filters' => ['report' => $report, 'from' => substr($from, 0, 7), 'to' => substr($to, 0, 7)],
            'table' => $reports->build($report, (string) $this->tenant()->companyId(), $branches, $from, $to),
        ]);
    }

    public function export(Request $request, PayrollReports $reports): StreamedResponse
    {
        [$report, $from, $to, $branches] = $this->filters($request);
        $table = $reports->build($report, (string) $this->tenant()->companyId(), $branches, $from, $to);

        return response()->streamDownload(function () use ($table) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_column($table['columns'], 'label'));
            foreach ($table['rows'] as $row) {
                fputcsv($out, array_map(fn ($c) => $this->cell($row[$c['key']] ?? ''), $table['columns']));
            }
            fputcsv($out, array_map(fn ($c) => $table['totals'][$c['key']] ?? '', $table['columns']));
            fclose($out);
        }, 'payroll-'.$report.'-'.substr($from, 0, 7).'-'.substr($to, 0, 7).'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Spreadsheet-safe cell (no formula injection). */
    private function cell(mixed $v): string
    {
        $v = (string) $v;

        return $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && ! is_numeric($v) ? "'".$v : $v;
    }

    /** @return array{0: string, 1: string, 2: string, 3: list<string>} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'report' => ['nullable', 'in:'.implode(',', PayrollReports::REPORTS)],
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m'],
        ]);
        $to = CarbonImmutable::createFromFormat('Y-m-d', ($data['to'] ?? now()->format('Y-m')).'-01');
        $from = CarbonImmutable::createFromFormat('Y-m-d', ($data['from'] ?? $to->subMonths(5)->format('Y-m')).'-01');
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        $current = $this->tenant()->branchId();
        $branches = $current !== null ? [$current] : $this->tenant()->accessibleBranchIds($request->user());

        return [$data['report'] ?? 'teachers', $from->toDateString(), $to->toDateString(), array_values($branches)];
    }
}
