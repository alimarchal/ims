<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\SaveMarksRequest;
use App\Models\Academic\Course;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Certificate\CertificateIssue;
use App\Services\Certificates\Assessment\ItemAccess;
use App\Services\Certificates\Assessment\MarksService;
use App\Services\Certificates\Assessment\ResultCalculator;
use App\Services\Certificates\Assessment\TranscriptService;
use App\Services\Certificates\CertificateSettings;
use App\Services\Pdf\PdfFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Marks per course run: list + entry sheet (JSON, opened in a modal). */
class MarksController extends CertificatesController
{
    public function __construct(private readonly MarksService $marks) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $filters = (array) $request->query('filter', []);
        $hasStatus = ! empty($filters['status']);

        $items = QueryBuilder::for(ItemAccess::query($user))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->whereHas('enrollment.student', fn ($s) => $s->search((string) $v))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('enrollment_items.status', array_intersect((array) $v, ['planned', 'running', 'done', 'skipped']))),
                AllowedFilter::callback('course', fn ($q, $v) => $q->whereIn('enrollment_items.course_id', array_filter((array) $v, fn ($id) => Str::isUuid($id)))),
                AllowedFilter::callback('marks', fn ($q, $v) => $v === 'none'
                    ? $q->whereDoesntHave('marks')
                    : ($v === 'entered' ? $q->whereHas('marks') : $q)),
                self::dateFilter('from', 'enrollment_items.ends_on', '>='),
                self::dateFilter('to', 'enrollment_items.starts_on', '<='),
            ])
            ->allowedSorts(['starts_on', 'ends_on', 'status'])
            ->defaultSort('-starts_on')->orderByDesc('enrollment_items.id')
            ->when(! $hasStatus, fn ($q) => $q->whereIn('enrollment_items.status', ['running', 'done']))
            ->with(['enrollment.student', 'enrollment.program', 'course', 'teacher', 'marks'])
            ->paginate($this->perPage($request))
            ->withQueryString();

        $calc = new ResultCalculator(new CertificateSettings);
        $locked = CertificateIssue::query()->whereIn('enrollment_id', collect($items->items())->pluck('enrollment_id'))->whereNull('revoked_at')->pluck('enrollment_id')->flip();

        return Inertia::render('Certificates/Marks/Index', [
            'items' => [
                'data' => collect($items->items())->map(fn (EnrollmentItem $i) => [
                    'id' => $i->id,
                    'student' => $i->enrollment->student->full_name,
                    'admission_no' => $i->enrollment->student->admission_no,
                    'program' => $i->enrollment->program->name,
                    'course' => $i->course->name,
                    'teacher' => $i->teacher?->name,
                    'status' => $i->status->value,
                    'starts_on' => $i->starts_on->toDateString(),
                    'ends_on' => $i->ends_on->toDateString(),
                    'result' => $calc->course($i),
                    'locked' => $locked->has($i->enrollment_id),
                ])->all(),
                'meta' => $this->meta($items),
            ],
            'filters' => (object) $filters,
            'options' => [
                'courses' => Course::query()->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name])->all(),
            ],
            'can' => ['enter' => $user->can('marks.enter')],
        ]);
    }

    /** The sheet as JSON for the dialog; a link ("My classes") opens the marks list with that sheet on top. */
    public function sheet(Request $request, string $item): JsonResponse|RedirectResponse
    {
        $run = ItemAccess::find($this->user($request), $item);
        if (! $request->expectsJson() || $request->header('X-Inertia')) {
            return redirect()->route('certificates.marks.index', ['item' => $run->id]);
        }

        return response()->json($this->marks->sheet($run));
    }

    /** A4 result card / transcript of one enrolment (?lang=en|ur|bilingual, ?bw=0 for colour). */
    public function resultCard(Request $request, string $enrollment): \Symfony\Component\HttpFoundation\Response
    {
        $user = $this->user($request);
        $e = Enrollment::query()->whereKey($enrollment)->firstOrFail();

        if (! $user->can('certificates.view') && ! $user->can('marks.any_teacher')) {
            abort_unless(ItemAccess::query($user)->where('enrollment_items.enrollment_id', $e->id)->exists(), 404);
        }

        $lang = in_array($request->query('lang'), ['en', 'ur', 'bilingual'], true) ? $request->query('lang') : 'en';
        $pdf = app(TranscriptService::class)->pdf($e, $lang, ! $request->has('bw') || $request->boolean('bw'));

        return PdfFactory::inline($pdf, 'result-card-'.$e->id.'.pdf');
    }

    public function retake(Request $request, string $item): JsonResponse
    {
        $user = $this->user($request);
        $model = ItemAccess::find($user, $item);
        $out = $this->marks->retake($model, $user, $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null);
        $model->unsetRelation('marks');

        return response()->json($out + ['sheet' => $this->marks->sheet($model)]);
    }

    public function save(SaveMarksRequest $request, string $item): JsonResponse
    {
        $user = $this->user($request);
        $model = ItemAccess::find($user, $item);
        $summary = $this->marks->save($model, $request->validated('marks'), $user);
        $model->unsetRelation('marks');

        return response()->json($summary + ['sheet' => $this->marks->sheet($model)]);
    }
}
