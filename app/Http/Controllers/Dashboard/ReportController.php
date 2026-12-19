<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Dashboard\DashboardScope;
use App\Services\Reports\Report;
use App\Services\Reports\ReportRegistry;
use App\Services\Reports\ReportRunner;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $list = collect(ReportRegistry::visibleTo($request->user()))->map(fn (Report $r) => [
            'key' => $r->key(), 'title' => $r->title(), 'description' => $r->description(), 'icon' => $r->icon(),
        ])->values()->all();

        return Inertia::render('Reports/Index', ['reports' => $list]);
    }

    public function show(Request $request, string $report): Response
    {
        $def = $this->resolve($request, $report);
        $runner = new ReportRunner($def);
        $ctx = $runner->context($request->user(), (array) $request->query('filter', []));
        $perPage = max(5, min(200, (int) $request->query('per_page', 25)));
        $sort = $request->query('sort');
        $result = $runner->page($ctx, is_string($sort) ? $sort : null, max(1, (int) $request->query('page', 1)), $perPage);

        return Inertia::render('Reports/Show', [
            'report' => [
                'key' => $def->key(), 'title' => $def->title(), 'description' => $def->description(),
                'columns' => $def->columns($ctx), 'filters' => $def->filters($ctx), 'period' => $def->period($ctx),
                'default_sort' => $def->defaultSort(), 'can_export' => $request->user()->can('reports.export'),
            ],
            'rows' => $result['rows'],
            'meta' => $result['meta'],
            'totals' => $result['totals'],
            'applied' => $ctx->filters,
        ]);
    }

    /** Streamed CSV (UTF-8 BOM for Excel, formula-safe text cells, totals row last). */
    public function export(Request $request, string $report): StreamedResponse
    {
        $def = $this->resolve($request, $report);
        $runner = new ReportRunner($def);
        $ctx = $runner->context($request->user(), (array) $request->query('filter', []));
        $sort = $request->query('sort');
        $cols = $def->columns($ctx);
        $ur = app()->getLocale() === 'ur' ? 'ur' : 'en';
        $name = $def->key().'-'.DashboardScope::forUser($request->user())->today->toDateString().'.csv';

        app(AuditLogger::class)->log('report.exported', null, ['report' => $def->key(), 'filters' => $ctx->filters]);

        return response()->streamDownload(function () use ($runner, $ctx, $sort, $cols, $ur) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => $c['label'][$ur], $cols), ',', '"', '\\');

            foreach ($runner->ordered($ctx, is_string($sort) ? $sort : null)->cursor() as $row) {
                $row = (array) $row;
                fputcsv($out, array_map(fn ($c) => ReportRunner::csvCell($row[$c['key']] ?? '', $c['type']), $cols), ',', '"', '\\');
            }

            $totals = $runner->totals($ctx);
            if ($totals !== []) {
                $label = $ur === 'ur' ? 'کل' : 'Total';
                fputcsv($out, array_map(fn ($c, $i) => $i === 0 ? $label : (string) ($totals[$c['key']] ?? ''), $cols, array_keys($cols)), ',', '"', '\\');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function resolve(Request $request, string $key): Report
    {
        $def = ReportRegistry::find($key);
        $user = $request->user();
        abort_if($def === null || ! $user->can($def->permission()), 404);

        return $def;
    }
}
