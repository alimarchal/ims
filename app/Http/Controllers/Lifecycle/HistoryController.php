<?php

namespace App\Http\Controllers\Lifecycle;

use App\Http\Controllers\Controller;
use App\Models\Academic\Enrollment;
use App\Models\Company;
use App\Services\Audit\AuditLogger;
use App\Services\Lifecycle\LifecycleService;
use App\Services\Lifecycle\StudentHistory;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\StudentAccess;
use App\Services\Teaching\TeacherWorkload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Student timeline, marks + dues history (JSON for the profile tabs) and the printable A4 history report. */
class HistoryController extends Controller
{
    public function __construct(private readonly StudentHistory $history) {}

    public function timeline(Request $request, string $student): JsonResponse
    {
        $s = StudentAccess::find($student, $request->user(), withTrashed: true);

        return response()->json(['events' => $this->history->timeline($s, $request->user(), $this->filters($request))]);
    }

    public function academics(Request $request, string $student): JsonResponse
    {
        $s = StudentAccess::find($student, $request->user(), withTrashed: true);
        $user = $request->user();
        $enrolments = Enrollment::allBranches()->where('student_id', $s->id)->with(['program:id,name', 'branch:id,code'])->orderByDesc('enrolled_on')->get();
        $manage = $user->can('lifecycle.manage');

        return response()->json($this->history->academics($s, $user) + [
            'enrolments' => $enrolments->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'program' => $e->program?->name,
                'branch' => $e->branch?->code,
                'status' => $e->status->value,
                'enrolled_on' => $e->enrolled_on->toDateString(),
                'expected_return_on' => $e->expected_return_on?->toDateString(),
                // only enrolments of the user's current branch can be changed here
                'actions' => $manage && Enrollment::query()->whereKey($e->id)->exists() ? LifecycleService::allowedActions($e) : [],
            ])->all(),
            'can' => ['fees' => TeacherWorkload::canSee($user, 'fees'), 'manage' => $manage],
        ]);
    }

    public function pdf(Request $request, string $student, PdfFactory $pdf): Response
    {
        $user = $request->user();
        $s = StudentAccess::find($student, $user, withTrashed: true);
        $s->load(['status:id,code,label_en', 'branch:id,name,code,address,phone']);
        $data = [
            'student' => $s,
            'company' => Company::query()->find($s->company_id),
            'events' => $this->history->timeline($s, $user, $this->filters($request)),
            'academics' => $this->history->academics($s, $user),
            'enrolments' => DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->join('branches as b', 'b.id', '=', 'e.branch_id')
                ->where('e.company_id', $s->company_id)->where('e.student_id', $s->id)->orderBy('e.enrolled_on')
                ->get(['p.name as program', 'b.code as branch', 'e.enrolled_on', 'e.joining_date', 'e.status', 'e.status_changed_at']),
            'printedBy' => $user->name,
            'showIds' => TeacherWorkload::canSee($user, 'contacts'),
        ];
        app(AuditLogger::class)->log('student.history_printed', $s);
        $bytes = $pdf->fromView('lifecycle.history', $data, PdfFactory::A4, true, 'Student history '.$s->admission_no);

        return PdfFactory::inline($bytes, 'student-history-'.$s->admission_no.'.pdf');
    }

    /** @return array{types?: list<string>, enrollment?: ?string, from?: ?string, to?: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'types' => ['nullable', 'string', 'max:200'],
            'enrollment' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $out = ['enrollment' => $data['enrollment'] ?? null, 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null];
        if (! empty($data['types'])) {
            $out['types'] = array_values(array_filter(explode(',', $data['types'])));
        }

        return $out;
    }
}
