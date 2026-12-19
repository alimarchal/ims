<?php

namespace App\Http\Controllers\Certificates;

use App\Models\Academic\Enrollment;
use App\Models\Academic\Program;
use App\Services\Certificates\EligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Students who finished a programme and have no valid certificate yet (ready, or blocked with the reason). */
class EligibleController extends CertificatesController
{
    public function __construct(private readonly EligibilityService $eligibility) {}

    public function index(Request $request): Response
    {
        $lastEnd = DB::table('enrollment_items as li')->selectRaw('max(li.ends_on)')->whereColumn('li.enrollment_id', 'enrollments.id');

        $rows = QueryBuilder::for($this->eligibility->candidates()->select('enrollments.*')->selectSub($lastEnd, 'last_end'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->whereHas('student', fn ($s) => $s->search((string) $v))),
                AllowedFilter::callback('program', fn ($q, $v) => $q->whereIn('enrollments.program_id', array_filter((array) $v, fn ($id) => Str::isUuid($id)))),
            ])
            ->allowedSorts(['enrolled_on'])
            ->defaultSort('enrollments.id')
            ->with(['student', 'program'])
            ->orderByDesc('last_end')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $eval = $this->eligibility->evaluate(collect($rows->items()));

        return Inertia::render('Certificates/Eligible/Index', [
            'rows' => [
                'data' => collect($rows->items())->map(fn (Enrollment $e) => [
                    'id' => $e->id,
                    'student' => $e->student->full_name,
                    'admission_no' => $e->student->admission_no,
                    'program' => $e->program->name,
                    'program_id' => $e->program_id,
                    'finished_on' => $e->getAttribute('last_end'),
                    'ready' => $eval[$e->id]['ok'],
                    'reasons' => $eval[$e->id]['reasons'],
                    'percent' => $eval[$e->id]['result']['percent'],
                    'grade' => $eval[$e->id]['result']['grade'],
                    'fees_due' => $eval[$e->id]['fees_due'],
                ])->all(),
                'meta' => $this->meta($rows),
            ],
            'filters' => (object) (array) $request->query('filter', []),
            'options' => ['programs' => Program::query()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all()],
        ]);
    }
}
