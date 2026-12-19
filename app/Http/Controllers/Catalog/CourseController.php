<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\CourseRequest;
use App\Models\Academic\Course;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class CourseController extends CatalogController
{
    public function index(Request $request): Response
    {
        $courses = QueryBuilder::for(Course::query()->withCount('programs'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'ilike', '%'.$v.'%')->orWhere('code', 'ilike', '%'.$v.'%')->orWhere('name_ur', 'ilike', '%'.$v.'%'))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->where('is_active', $v === 'active')),
            ])
            ->allowedSorts(['name', 'code', 'credit_hours'])->defaultSort('name')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Catalog/Courses/Index', [
            'courses' => $this->page($courses, fn (Course $c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'name_ur' => $c->name_ur, 'credit_hours' => $c->credit_hours,
                'is_active' => $c->is_active, 'programs_count' => $c->programs_count,
            ]),
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function store(CourseRequest $request, AuditLogger $audit): RedirectResponse
    {
        $course = new Course;
        $course->fill($request->validated() + ['is_active' => true])->save();
        $audit->log('course.created', $course, $request->validated());

        return back()->with('success', __('Course :name added.', ['name' => $course->name]));
    }

    public function update(CourseRequest $request, Course $course, AuditLogger $audit): RedirectResponse
    {
        $old = $course->only(['code', 'name', 'credit_hours', 'is_active']);
        $course->fill($request->validated())->save();
        $audit->log('course.updated', $course, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Course saved.'));
    }

    public function destroy(Course $course, AuditLogger $audit): RedirectResponse
    {
        try {
            $course->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                $this->inUse('course_in_use', __('This course is used by programs, fee rates or enrolments. Deactivate it instead so it disappears from new admissions.'));
            }
            throw $e;
        }
        $audit->log('course.deleted', $course, ['code' => $course->code]);

        return back()->with('success', __('Course deleted.'));
    }
}
