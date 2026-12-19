<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\PdfFactory;
use App\Services\Reporting\PrintLayout;
use App\Services\Reporting\SlotMatrix;
use App\Services\Reports\ReportRunner;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Teacher x hour matrix and the capacity matrices (permission reports.matrix; the capacity views also need reports.capacity).
 * On screen, A4 PDF (auto portrait / landscape, fitted to the page width, header row repeated, black & white) and CSV.
 */
class MatrixController extends Controller
{
    public function index(Request $request): Response
    {
        $m = $this->matrix($request);
        $user = $request->user();

        return Inertia::render('Reporting/Matrix', [
            'view' => $m->view,
            'views' => $this->views($request, $m),
            'applied' => $m->applied(),
            'options' => $m->options(),
            'own_only' => $m->ownOnly,
            'data' => $m->build(),
            'teacher_capacity' => $m->teacherCapacity(count($m->branchIds()) === 1 ? $m->branchIds()[0] : null),
            'can' => [
                'export' => $user->can('reports.export') || $m->ownOnly || $user->can('reports.capacity'),
                'book' => $user->can('enrollments.create'),
                'settings' => $user->can('settings.manage'),
                'period' => $user->can('reports.teacher'),
            ],
        ]);
    }

    /** Students behind one cell (drill-down modal). */
    public function cell(Request $request): JsonResponse
    {
        $m = $this->matrix($request);
        // malformed cell coordinates are a bad request (422), not a missing page
        ['row' => $row, 'slot' => $slot] = $request->validate([
            'row' => ['required', 'string', 'regex:/^[0-9a-f-]{1,36}$/i'],
            'slot' => ['required', 'string', 'regex:/^\d{2}:\d{2}-\d{2}:\d{2}$/'],
        ]);

        return response()->json(['students' => $m->cell($row, $slot)]);
    }

    public function pdf(Request $request, PdfFactory $pdf): HttpResponse
    {
        $m = $this->matrix($request);
        $data = $m->build();
        $layout = PrintLayout::forColumns(count($data['columns']) + 2, (string) $request->query('orient', 'auto'));
        $names = $request->boolean('names') ? $this->names($m, $data) : [];
        $tenant = app(CurrentTenant::class);
        $branch = count($m->branchIds()) === 1 ? Branch::query()->find($m->branchIds()[0]) : null;

        $bytes = $pdf->fromView('reporting.matrix-pdf', [
            'data' => $data, 'view' => $m->view, 'title' => self::titles()[$m->view], 'date' => $m->date, 'layout' => $layout, 'names' => $names,
            'company' => Company::query()->find($tenant->companyId()), 'branch' => $branch, 'printedBy' => $request->user()->name,
            'teacher' => $m->ownOnly ? $request->user()->name : null, 'filters' => $this->filterLine($m),
        ], $layout['format'], true, self::titles()[$m->view]);
        app(AuditLogger::class)->log('report.printed', null, ['report' => 'matrix.'.$m->view, 'filters' => $m->applied()]);

        return PdfFactory::inline($bytes, 'matrix-'.$m->view.'-'.$m->date->toDateString().'.pdf');
    }

    public function export(Request $request): StreamedResponse
    {
        $m = $this->matrix($request);
        $d = $m->build();
        app(AuditLogger::class)->log('report.exported', null, ['report' => 'matrix.'.$m->view, 'filters' => $m->applied()]);
        $cap = $d['mode'] === 'capacity';

        return response()->streamDownload(function () use ($d, $cap) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(['Name'], array_column($d['columns'], 'key'), ['Students']), ',', '"', '\\');
            foreach ($d['rows'] as $r) {
                $cells = array_map(function ($c) use ($r, $cap) {
                    $cell = $r['cells'][$c['key']] ?? null;
                    if ($cell === null) {
                        return $cap ? '' : 0;
                    }

                    return $cap ? $cell['n'].'/'.$cell['cap'].' free '.$cell['free'] : $cell['n'];
                }, $d['columns']);
                fputcsv($out, array_merge([ReportRunner::csvCell($r['label'], 'text')], $cells, [$r['total']]), ',', '"', '\\');
            }
            fputcsv($out, array_merge(['Total'], array_map(fn ($c) => $cap ? ($d['totals'][$c['key']]['n'] ?? 0).' free '.($d['totals'][$c['key']]['free'] ?? 0) : ($d['totals'][$c['key']]['n'] ?? 0), $d['columns']), [$d['summary']['students']]), ',', '"', '\\');
            fclose($out);
        }, 'matrix-'.$m->view.'-'.$m->date->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** Students a teacher may take per hour (settings.manage). */
    public function settings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['teacher_capacity' => ['required', 'integer', 'min:1', 'max:500']]);
        $tenant = app(CurrentTenant::class);
        Setting::put('reporting.teacher_capacity', (int) $data['teacher_capacity'], 'reporting', $tenant->branchId(), $tenant->companyId());
        $audit->log('settings.updated', null, ['key' => 'reporting.teacher_capacity', 'value' => (int) $data['teacher_capacity'], 'branch' => $tenant->branchId()]);

        return back()->with('success', __('Saved.'));
    }

    /** @return array<string, string> */
    public static function titles(): array
    {
        return ['teachers' => 'Students per teacher and hour', 'teacher_capacity' => 'Free places per teacher and hour',
            'rooms' => 'Seats per class / lab and hour', 'courses' => 'Students and free seats per course and hour'];
    }

    private function matrix(Request $request): SlotMatrix
    {
        $view = (string) $request->query('view', 'teachers');
        if (! $request->user()->can('reports.capacity') && $view !== 'teachers') {
            $view = 'teachers';
        }

        return new SlotMatrix($request->user(), (array) $request->query('filter', []), $view);
    }

    /** @return list<string> */
    private function views(Request $request, SlotMatrix $m): array
    {
        return $m->ownOnly || ! $request->user()->can('reports.capacity') ? ['teachers'] : SlotMatrix::VIEWS;
    }

    private function filterLine(SlotMatrix $m): string
    {
        $a = $m->applied();
        $o = $m->options();
        $find = fn (string $k, string $list) => collect($o[$list] ?? [])->firstWhere('value', $a[$k] ?? null)['label'] ?? null;
        $parts = array_filter([
            isset($a['teacher']) && ! $m->ownOnly ? 'Teacher: '.$find('teacher', 'teachers') : null,
            isset($a['course']) ? 'Course: '.$find('course', 'courses') : null,
            isset($a['room']) ? 'Room: '.$find('room', 'rooms') : null,
            isset($a['room_kind']) ? 'Room type: '.str_replace('_', ' ', $a['room_kind']) : null,
        ]);

        return implode(' · ', $parts);
    }

    /** Names appendix of the print: row -> hour -> students. @param array<string, mixed> $data @return list<array{label: string, slots: list<array{slot: string, students: list<string>}>}> */
    private function names(SlotMatrix $m, array $data): array
    {
        $out = [];
        foreach ($data['rows'] as $r) {
            $slots = [];
            foreach ($data['columns'] as $c) {
                if (($r['cells'][$c['key']]['n'] ?? 0) > 0) {
                    $slots[] = ['slot' => $c['key'], 'students' => array_map(fn ($s) => $s['admission_no'].' '.$s['name'].' ('.$s['course'].')', $m->cell($r['key'], $c['key']))];
                }
            }
            if ($slots !== []) {
                $out[] = ['label' => $r['label'], 'slots' => $slots];
            }
        }

        return $out;
    }
}
