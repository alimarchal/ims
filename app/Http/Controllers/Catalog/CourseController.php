<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\CourseCategory;
use App\Enums\DurationUnit;
use App\Enums\RoomKind;
use App\Http\Requests\Catalog\CourseRequest;
use App\Models\Academic\Course;
use App\Models\Academic\Program;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\CourseDesigner;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class CourseController extends CatalogController
{
    public function index(Request $request): Response
    {
        $courses = QueryBuilder::for(Course::query()->withCount('programs')->with('defaultTeachers.teacher:id,uuid,name'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('name', Sql::ilike(), '%'.$v.'%')->orWhere('code', Sql::ilike(), '%'.$v.'%')->orWhere('name_ur', Sql::ilike(), '%'.$v.'%'))),
                $this->statusFilter(),
                AllowedFilter::callback('category', fn ($q, $v) => $q->whereIn('category', array_intersect((array) $v, CourseCategory::values()))),
                AllowedFilter::callback('room_kind', fn ($q, $v) => $q->whereIn('room_kind', array_intersect((array) $v, RoomKind::values()))),
                AllowedFilter::callback('nvqf', fn ($q, $v) => $q->whereIn('nvqf_level', array_map('intval', (array) $v))),
                AllowedFilter::callback('teacher', fn ($q, $v) => $q->whereHas('defaultTeachers.teacher', fn ($w) => $w->whereIn('uuid', array_filter((array) $v, fn ($id) => Str::isUuid($id))))),
                AllowedFilter::callback('program', fn ($q, $v) => $q->whereHas('programs', fn ($w) => $w->whereIn('programs.id', array_filter((array) $v, fn ($id) => Str::isUuid($id))))),
            ])
            ->allowedSorts(['name', 'code', 'credit_hours'])->defaultSort('name')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Catalog/Courses/Index', [
            'courses' => $this->page($courses, fn (Course $c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'name_ur' => $c->name_ur, 'credit_hours' => $c->credit_hours,
                'is_active' => $c->is_active, 'programs_count' => $c->programs_count,
                'category' => $c->category?->value, 'duration_value' => $c->duration_value, 'duration_unit' => $c->duration_unit?->value,
                'hours_per_day' => $c->hours_per_day !== null ? (string) $c->hours_per_day : null, 'room_kind' => $c->room_kind?->value,
                'nvqf_level' => $c->nvqf_level, 'software_version' => $c->software_version,
                'teachers' => $c->defaultTeachers->map(fn ($t) => ['id' => $t->teacher?->uuid, 'name' => $t->teacher?->name, 'role' => $t->role])->values()->all(),
            ]),
            'options' => [
                'programs' => Program::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all(),
                'categories' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], CourseCategory::cases()),
                'units' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], DurationUnit::cases()),
                'room_kinds' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], RoomKind::cases()),
                'teachers' => User::query()->where('company_id', $this->companyId())->where('is_active', true)
                    ->where(fn ($q) => $q->where('account_type', 'teacher')->orWhereHas('roles', fn ($r) => $r->where('name', 'teacher')))
                    ->orderBy('name')->limit(300)->get(['uuid', 'name'])->map(fn ($u) => ['value' => $u->uuid, 'label' => $u->name])->all(),
            ],
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function store(CourseRequest $request, AuditLogger $audit, CourseDesigner $designer): RedirectResponse
    {
        $course = DB::transaction(function () use ($request, $audit, $designer) {
            $course = new Course;
            $course->fill($request->course() + ['is_active' => true])->save();
            $audit->log('course.created', $course, $request->course());
            if ($request->has('teachers')) {
                $designer->syncTeachers($course, $request->validated('teachers') ?? []);
            }
            if ((float) $request->validated('tuition_amount') > 0) {
                $designer->firstPrice($course, (string) $request->validated('tuition_amount'), $request->user());
            }

            return $course;
        });

        return back()->with('success', __('Course :name added.', ['name' => $course->name]));
    }

    public function update(CourseRequest $request, Course $course, AuditLogger $audit, CourseDesigner $designer): RedirectResponse
    {
        $old = $course->only(['code', 'name', 'credit_hours', 'is_active', 'duration_value', 'hours_per_day', 'room_kind', 'nvqf_level', 'software_version']);
        DB::transaction(function () use ($request, $course, $audit, $designer, $old) {
            $course->fill($request->course())->save();
            $audit->log('course.updated', $course, ['old' => $old, 'new' => $request->course()]);
            if ($request->has('teachers')) {
                $designer->syncTeachers($course, $request->validated('teachers') ?? []);
            }
        });

        return back()->with('success', __('Course saved.'));
    }

    public function status(Request $request, Course $course, AuditLogger $audit): RedirectResponse
    {
        return $this->setActive($request, $course, 'course', $audit);
    }
}
