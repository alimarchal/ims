<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\BillingMode;
use App\Enums\CourseCategory;
use App\Enums\CourseMode;
use App\Enums\DurationUnit;
use App\Enums\ProgramKind;
use App\Http\Requests\Catalog\ProgramCoursesRequest;
use App\Http\Requests\Catalog\ProgramRequest;
use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\CourseDesigner;
use App\Services\Catalog\ProgramCourseService;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class ProgramController extends CatalogController
{
    public function index(Request $request): Response
    {
        $programs = QueryBuilder::for(Program::query()->withCount('programCourses'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('name', Sql::ilike(), '%'.$v.'%')->orWhere('code', Sql::ilike(), '%'.$v.'%')->orWhere('name_ur', Sql::ilike(), '%'.$v.'%'))),
                AllowedFilter::callback('kind', fn ($q, $v) => $q->whereIn('kind', array_intersect((array) $v, ProgramKind::values()))),
                AllowedFilter::callback('category', fn ($q, $v) => $q->whereIn('category', array_intersect((array) $v, CourseCategory::values()))),
                AllowedFilter::callback('nvqf', fn ($q, $v) => $q->whereIn('nvqf_level', array_map('intval', (array) $v))),
                $this->statusFilter(),
            ])
            ->allowedSorts(['name', 'code', AllowedSort::callback('duration_months', fn ($q, bool $desc) => $q->orderByRaw(Sql::order('duration_months', $desc)))])->defaultSort('name')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Catalog/Programs/Index', [
            'programs' => $this->page($programs, fn (Program $p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_ur' => $p->name_ur, 'kind' => $p->kind->value,
                'duration_months' => $p->duration_months, 'is_active' => $p->is_active, 'courses_count' => $p->program_courses_count,
                'category' => $p->category?->value, 'nvqf_level' => $p->nvqf_level,
            ]),
            'kinds' => ProgramKind::values(),
            'categories' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], CourseCategory::cases()),
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function show(Request $request, Program $program): Response
    {
        $program->load(['programCourses:id,program_id,course_id,sequence,elective_group_id,duration_value,duration_unit', 'electiveGroups']);
        $inProgram = $program->programCourses->pluck('course_id')->all();
        $courses = Course::query()->whereIn('id', $inProgram)->get(['id', 'code', 'name', 'name_ur', 'credit_hours', 'is_active'])->keyBy('id');

        return Inertia::render('Catalog/Programs/Show', [
            'program' => ['id' => $program->id, 'code' => $program->code, 'name' => $program->name, 'name_ur' => $program->name_ur, 'kind' => $program->kind->value,
                'duration_months' => $program->duration_months, 'is_active' => $program->is_active,
                'category' => $program->category?->value ?? 'computer', 'billing_mode' => $program->billing_mode?->value ?? 'per_course', 'course_mode' => $program->courseMode(),
                'nvqf_level' => $program->nvqf_level, 'note' => $program->note],
            'courses' => $program->programCourses->map(fn ($pc) => $courses[$pc->course_id]->only(['id', 'code', 'name', 'name_ur', 'credit_hours', 'is_active'])
                + ['group' => $pc->elective_group_id, 'duration_value' => $pc->duration_value, 'duration_unit' => $pc->duration_unit?->value])->values()->all(),
            'groups' => $program->electiveGroups->map(fn ($g) => ['key' => $g->id, 'name' => $g->name, 'min' => $g->min_select, 'max' => $g->max_select])->values()->all(),
            'categories' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], CourseCategory::cases()),
            'billing_modes' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], BillingMode::cases()),
            'units' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], DurationUnit::cases()),
            'course_modes' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], CourseMode::cases()),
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

    /** Elective groups ("choose N of M") and per-programme course lengths. */
    public function composition(Request $request, Program $program, CourseDesigner $designer): RedirectResponse
    {
        $data = $request->validate([
            'groups' => ['present', 'array', 'max:10'],
            'groups.*.key' => ['required', 'string', 'max:64'],
            'groups.*.name' => ['required', 'string', 'max:80'],
            'groups.*.min' => ['required', 'integer', 'between:0,20'],
            'groups.*.max' => ['required', 'integer', 'between:1,20'],
            'courses' => ['present', 'array', 'max:60'],
            'courses.*.group' => ['nullable', 'string', 'max:64'],
            'courses.*.duration_value' => ['nullable', 'integer', 'between:1,400'],
            'courses.*.duration_unit' => ['nullable', Rule::in(DurationUnit::values())],
        ]);
        $designer->syncComposition($program, $data['groups'], $data['courses']);

        return back()->with('success', __('Programme choices saved.'));
    }

    public function status(Request $request, Program $program, AuditLogger $audit): RedirectResponse
    {
        return $this->setActive($request, $program, 'program', $audit);
    }
}
