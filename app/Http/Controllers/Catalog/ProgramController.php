<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\ProgramKind;
use App\Http\Requests\Catalog\ProgramCoursesRequest;
use App\Http\Requests\Catalog\ProgramRequest;
use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\ProgramCourseService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ProgramController extends CatalogController
{
    public function index(Request $request): Response
    {
        $programs = QueryBuilder::for(Program::query()->withCount('programCourses'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'ilike', '%'.$v.'%')->orWhere('code', 'ilike', '%'.$v.'%')->orWhere('name_ur', 'ilike', '%'.$v.'%'))),
                AllowedFilter::callback('kind', fn ($q, $v) => $q->whereIn('kind', array_intersect((array) $v, ProgramKind::values()))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->where('is_active', $v === 'active')),
            ])
            ->allowedSorts(['name', 'code', 'duration_months'])->defaultSort('name')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Catalog/Programs/Index', [
            'programs' => $this->page($programs, fn (Program $p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_ur' => $p->name_ur, 'kind' => $p->kind->value,
                'duration_months' => $p->duration_months, 'is_active' => $p->is_active, 'courses_count' => $p->program_courses_count,
            ]),
            'kinds' => ProgramKind::values(),
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function show(Request $request, Program $program): Response
    {
        $program->load('programCourses:id,program_id,course_id,sequence');
        $inProgram = $program->programCourses->pluck('course_id')->all();
        $courses = Course::query()->whereIn('id', $inProgram)->get(['id', 'code', 'name', 'name_ur', 'credit_hours', 'is_active'])->keyBy('id');

        return Inertia::render('Catalog/Programs/Show', [
            'program' => ['id' => $program->id, 'code' => $program->code, 'name' => $program->name, 'name_ur' => $program->name_ur, 'kind' => $program->kind->value,
                'duration_months' => $program->duration_months, 'is_active' => $program->is_active],
            'courses' => $program->programCourses->map(fn ($pc) => $courses[$pc->course_id]->only(['id', 'code', 'name', 'name_ur', 'credit_hours', 'is_active']))->values()->all(),
            'available' => Course::query()->active()->whereNotIn('id', $inProgram)->orderBy('name')->get(['id', 'code', 'name', 'name_ur', 'credit_hours']),
            'paces' => PacePlan::query()->active()->get(['id', 'name', 'name_ur', 'hours_per_day']),
            'kinds' => ProgramKind::values(),
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function store(ProgramRequest $request, AuditLogger $audit): RedirectResponse
    {
        $program = new Program;
        $program->fill($request->validated() + ['is_active' => true])->save();
        $audit->log('program.created', $program, $request->validated());

        return redirect()->route('catalog.programs.show', $program)->with('success', __('Program :name added. Now add its courses in order.', ['name' => $program->name]));
    }

    public function update(ProgramRequest $request, Program $program, AuditLogger $audit): RedirectResponse
    {
        $old = $program->only(['code', 'name', 'kind', 'duration_months', 'is_active']);
        $program->fill($request->validated())->save();
        $audit->log('program.updated', $program, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Program saved.'));
    }

    public function courses(ProgramCoursesRequest $request, Program $program, ProgramCourseService $service): RedirectResponse
    {
        $service->sync($program, $request->validated('course_ids'));

        return back()->with('success', __('Course order saved.'));
    }

    public function destroy(Program $program, AuditLogger $audit): RedirectResponse
    {
        try {
            $program->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                $this->inUse('program_in_use', __('This program has enrolments or fee rates. Deactivate it instead.'));
            }
            throw $e;
        }
        $audit->log('program.deleted', $program, ['code' => $program->code]);

        return redirect()->route('catalog.programs.index')->with('success', __('Program deleted.'));
    }
}
