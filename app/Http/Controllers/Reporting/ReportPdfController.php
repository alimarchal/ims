<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Services\Reports\ReportContext;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\ReportRunner;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Any report of the registry (Overview > Reports) as a PDF, A4 or 80 mm: same filters, sort and permission as its CSV,
 * totals row last (see ListDocument for the paper).
 */
class ReportPdfController extends Controller
{
    public function __invoke(Request $request, string $report, ListDocument $list): Response
    {
        $def = ReportRegistry::find($report);
        abort_if($def === null || ! $request->user()->can($def->permission()) || ! $request->user()->can('reports.view'), 404);
        $runner = new ReportRunner($def);
        $ctx = $runner->context($request->user(), (array) $request->query('filter', []));
        $sort = $request->query('sort');
        $cols = $def->columns($ctx);
        $rows = $runner->ordered($ctx, is_string($sort) ? $sort : null)->limit(ListDocument::MAX_ROWS + 1)->get()->map($runner->named($ctx))->all();
        $branchId = $ctx->scope()->branchId;
        $ur = app()->getLocale() === 'ur' ? 'ur' : 'en';
        $columns = array_map(fn ($c) => $c + ['text' => $c['label'][$ur]], $cols);

        $bytes = $list->render([
            'title' => $def->title()[$ur], 'lang' => $ur, 'period' => $def->period($ctx)[$ur] ?? null, 'signs' => true,
            'details' => array_values(array_filter([$def->description()[$ur], $this->filterLine($def->filters($ctx), $ctx->filters, $ur)])),
            'currency' => collect($cols)->contains(fn ($c) => $c['type'] === 'money'),
            'sections' => [ListDocument::section($columns, $rows, $runner->totals($ctx), __('Total'))],
        ], Letterhead::data($branchId && $branchId !== ReportContext::NO_BRANCH ? $branchId : null), (string) $request->query('format'), (string) $request->query('orient', 'auto'), $request->boolean('bw'));
        app(AuditLogger::class)->log('report.printed', null, ['report' => $def->key(), 'filters' => $ctx->filters]);

        return PdfFactory::inline($bytes, $def->key().'-'.$ctx->today()->toDateString().'.pdf');
    }

    /** @param list<array<string, mixed>> $schema @param array<string, string> $applied */
    private function filterLine(array $schema, array $applied, string $lang): string
    {
        $parts = [];
        foreach ($schema as $f) {
            $v = $applied[$f['key']] ?? null;
            if ($v === null) {
                continue;
            }
            $labels = isset($f['options']) ? collect($f['options'])->whereIn('value', explode(',', $v))->pluck('label')->implode(', ') : $v;
            $parts[] = $f['label'][$lang].': '.$labels;
        }
        foreach (($lang === 'ur' ? ['from' => 'سے', 'to' => 'تک', 'as_of' => 'بتاریخ'] : ['from' => 'From', 'to' => 'To', 'as_of' => 'As of']) as $k => $label) {
            if (isset($applied[$k]) && ! collect($schema)->contains('key', $k)) {
                $parts[] = $label.': '.date('d-M-Y', strtotime((string) $applied[$k]));
            }
        }

        return implode(' · ', $parts);
    }
}
