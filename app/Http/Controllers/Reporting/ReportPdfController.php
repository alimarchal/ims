<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\PdfFactory;
use App\Services\Reporting\PrintLayout;
use App\Services\Reports\ReportContext;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\ReportRunner;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Any report of the registry (Overview > Reports) as an A4 PDF: same filters, sort and permission as its CSV; portrait or landscape
 * picked from the column count (or ?orient=), fitted to one page width, header row repeated, black & white, totals row last.
 */
class ReportPdfController extends Controller
{
    public const MAX_ROWS = 5000;

    public function __invoke(Request $request, string $report, PdfFactory $pdf): Response
    {
        $def = ReportRegistry::find($report);
        abort_if($def === null || ! $request->user()->can($def->permission()) || ! $request->user()->can('reports.view'), 404);
        $runner = new ReportRunner($def);
        $ctx = $runner->context($request->user(), (array) $request->query('filter', []));
        $sort = $request->query('sort');
        $cols = $def->columns($ctx);
        $rows = $runner->ordered($ctx, is_string($sort) ? $sort : null)->limit(self::MAX_ROWS)->get()->map(fn ($r) => (array) $r)->all();
        $layout = PrintLayout::forColumns(count($cols), (string) $request->query('orient', 'auto'));
        $tenant = app(CurrentTenant::class);
        $branchId = $ctx->scope()->branchId;
        $ur = app()->getLocale() === 'ur' ? 'ur' : 'en';

        $bytes = $pdf->fromView('reporting.table-pdf', [
            'title' => $def->title()['en'], 'subtitle' => $def->description()['en'], 'period' => $def->period($ctx)['en'] ?? null,
            'columns' => array_map(fn ($c) => $c + ['text' => $c['label']['en']], $cols), 'rows' => $rows, 'totals' => $runner->totals($ctx),
            'truncated' => count($rows) >= self::MAX_ROWS, 'layout' => $layout, 'filters' => $this->filterLine($def->filters($ctx), $ctx->filters),
            'company' => Company::query()->find($tenant->companyId()), 'branch' => $branchId && $branchId !== ReportContext::NO_BRANCH ? Branch::query()->find($branchId) : null,
            'printedBy' => $request->user()->name,
        ], $layout['format'], true, $def->title()['en']);
        app(AuditLogger::class)->log('report.printed', null, ['report' => $def->key(), 'filters' => $ctx->filters]);

        return PdfFactory::inline($bytes, $def->key().'-'.$ctx->today()->toDateString().'.pdf');
    }

    /** @param list<array<string, mixed>> $schema @param array<string, string> $applied */
    private function filterLine(array $schema, array $applied): string
    {
        $parts = [];
        foreach ($schema as $f) {
            $v = $applied[$f['key']] ?? null;
            if ($v === null) {
                continue;
            }
            $labels = isset($f['options']) ? collect($f['options'])->whereIn('value', explode(',', $v))->pluck('label')->implode(', ') : $v;
            $parts[] = $f['label']['en'].': '.$labels;
        }
        foreach (['from' => 'From', 'to' => 'To', 'as_of' => 'As of'] as $k => $label) {
            if (isset($applied[$k]) && ! collect($schema)->contains('key', $k)) {
                $parts[] = $label.': '.$applied[$k];
            }
        }

        return implode(' · ', $parts);
    }
}
