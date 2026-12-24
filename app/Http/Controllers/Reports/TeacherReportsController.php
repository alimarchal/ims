<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Services\Reports\ReportRunner;
use App\Services\Reports\Teachers\TeacherReports;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Teacher-wise reports (permission `reports.teacher`; a user who is only a teacher sees only their own classes). */
class TeacherReportsController extends Controller
{
    public function index(Request $request): Response
    {
        $r = $this->reports($request);
        $view = $this->view($request);

        return Inertia::render('Reports/Teachers', [
            'view' => $view,
            'views' => $r->ownOnly ? array_values(array_diff(TeacherReports::VIEWS, ['unassigned'])) : TeacherReports::VIEWS,
            'applied' => $r->applied(),
            'options' => $r->options(),
            'own_only' => $r->ownOnly,
            'data' => $this->data($r, $view),
            'can_export' => $request->user()->can('reports.export') || $r->ownOnly,
        ]);
    }

    /** A4 print (landscape for the grid), black & white friendly, page numbers. */
    public function pdf(Request $request, PdfFactory $pdf, ListDocument $list): HttpResponse
    {
        $r = $this->reports($request);
        $view = $this->view($request);
        $letterhead = Letterhead::data($r->applied()['branch'] ?? app(CurrentTenant::class)->branchId());
        $bytes = $request->query('format') === PdfFactory::RECEIPT_80MM ? $list->render($this->slip($r, $view), $letterhead, PdfFactory::RECEIPT_80MM) : $pdf->fromView('reports.teachers.pdf', [
            'view' => $view, 'data' => $this->data($r, $view), 'from' => $r->from, 'to' => $r->to,
            'title' => self::titles()[$view], 'teacher' => $r->ownOnly ? $request->user()->name : null,
        ] + $letterhead, $view === 'timetable' || $view === 'slots' ? PdfFactory::A4_LANDSCAPE : PdfFactory::A4, true, 'Teacher report');
        app(AuditLogger::class)->log('report.printed', null, ['report' => 'teachers.'.$view, 'filters' => $r->applied()]);

        return PdfFactory::inline($bytes, 'teacher-'.$view.'-'.$r->from->toDateString().'.pdf');
    }

    /** The same table (the CSV shape) for the roll. @return array<string, mixed> */
    private function slip(TeacherReports $r, string $view): array
    {
        [$head, $rows] = $this->table($r, $view);

        return ['title' => self::titles()[$view], 'period' => $r->from->format('d-M-Y').' to '.$r->to->format('d-M-Y'), 'sections' => [[
            'columns' => array_map(fn (string $h) => ['header' => $h, 'align' => $h === 'Students' ? 'end' : null], $head),
            'rows' => array_map(fn (array $row) => array_map(fn ($v) => preg_replace_callback('/^\d{4}-\d{2}-\d{2}$/', fn (array $m) => date('d-M-Y', strtotime($m[0])), (string) $v), array_values($row)), $rows),
        ]]];
    }

    public function export(Request $request): StreamedResponse
    {
        $r = $this->reports($request);
        $view = $this->view($request);
        [$head, $rows] = $this->table($r, $view);
        app(AuditLogger::class)->log('report.exported', null, ['report' => 'teachers.'.$view, 'filters' => $r->applied()]);

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head, ',', '"', '\\');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => ReportRunner::csvCell($v, is_numeric($v) ? 'number' : 'text'), $row), ',', '"', '\\');
            }
            fclose($out);
        }, 'teacher-'.$view.'-'.$r->from->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** @return array<string, string> */
    public static function titles(): array
    {
        return ['slots' => 'Students per teacher and time slot', 'timetable' => 'Teacher timetable (students per slot)', 'load' => 'Teacher load summary',
            'unassigned' => 'Classes without a teacher', 'occupancy' => 'Students per slot against room capacity'];
    }

    private function reports(Request $request): TeacherReports
    {
        return new TeacherReports($request->user(), (array) $request->query('filter', []));
    }

    private function view(Request $request): string
    {
        $v = (string) $request->query('view', 'slots');

        return in_array($v, TeacherReports::VIEWS, true) ? $v : 'slots';
    }

    private function data(TeacherReports $r, string $view): array
    {
        return match ($view) {
            'timetable' => $r->timetable(),
            'load' => ['rows' => $r->load()],
            'unassigned' => ['rows' => $r->unassigned()],
            'occupancy' => ['rows' => $r->occupancy()],
            default => ['rows' => $r->bySlot()],
        };
    }

    /** CSV shape of a view. @return array{0: list<string>, 1: list<list<mixed>>} */
    private function table(TeacherReports $r, string $view): array
    {
        $d = $this->data($r, $view);

        return match ($view) {
            'timetable' => [array_merge(['Teacher'], $d['slots'], ['Students']),
                array_merge(array_map(fn ($row) => array_merge([$row['teacher']], array_map(fn ($s) => $row['cells'][$s] ?? 0, $d['slots']), [$row['total']]), $d['rows']),
                    [array_merge(['Total'], array_values($d['totals']), [''])])],
            'load' => [['Teacher', 'Students', 'Running', 'Completed', 'Course runs', 'Courses', 'Slots', 'Hours per day'],
                array_map(fn ($x) => [$x['teacher'], $x['students'], $x['running'], $x['completed'], $x['runs'], $x['courses'], $x['slots'], $x['hours_per_day']], $d['rows'])],
            'unassigned' => [['Admission no', 'Student', 'Course', 'Room', 'Time', 'From', 'To', 'Status'],
                array_map(fn ($x) => [$x['admission_no'], $x['student'], $x['course'], $x['room'], $x['time'], $x['starts_on'], $x['ends_on'], $x['status']], $d['rows'])],
            'occupancy' => [['Room', 'Branch', 'Slot', 'Students', 'Capacity', 'Occupancy %', 'Teachers'],
                array_map(fn ($x) => [$x['room'], $x['branch'], $x['slot'], $x['students'], $x['capacity'], $x['percent'], implode(', ', $x['teachers'])], $d['rows'])],
            default => [['Teacher', 'Time', 'Admission no', 'Student', 'Course', 'Room', 'From', 'To', 'Status'],
                collect($d['rows'])->flatMap(fn ($t) => collect($t['slots'])->flatMap(fn ($s) => array_map(fn ($st) => [$t['teacher'], $s['time'], $st['admission_no'], $st['name'], $st['course'], $st['room'], $st['from'], $st['to'], $st['status'] === 'done' ? 'completed' : 'running'], $s['list'])))->all()],
        };
    }
}
