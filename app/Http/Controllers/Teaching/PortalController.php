<?php

namespace App\Http\Controllers\Teaching;

use App\Http\Controllers\Controller;
use App\Models\Academic\Course;
use App\Services\Teaching\TeacherWorkload;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Teacher portal: "My classes" (own classes, today, pending work, timetable, payslips) and one class with its students. */
class PortalController extends Controller
{
    public function __construct(private readonly TeacherWorkload $work) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Teaching/Index', [
            'today' => CarbonImmutable::today()->toDateString(),
            'classes' => $this->work->classes($user),
            'students' => $this->work->students($user),
            'pending' => $this->work->pending($user),
            'can' => $this->can($request),
        ]);
    }

    public function show(Request $request, string $course): Response
    {
        $data = $request->validate(['room' => ['nullable', 'uuid'], 'slot' => ['nullable', 'uuid']]);
        $user = $request->user();
        $model = Course::query()->whereKey($course)->firstOrFail();
        $can = $this->can($request);
        $roster = $this->work->roster($user, $model->id, $data['room'] ?? null, $data['slot'] ?? null, $can['contacts'], $can['fees']);
        // a class the teacher does not teach looks exactly like a missing one
        abort_if($roster === [], 404);
        $class = collect($this->work->classes($user))->first(fn ($c) => $c['course_id'] === $model->id && $c['room_id'] === ($data['room'] ?? null) && $c['slot_id'] === ($data['slot'] ?? null));

        return Inertia::render('Teaching/Class', [
            'today' => CarbonImmutable::today()->toDateString(),
            'class' => $class ?? ['course_id' => $model->id, 'course' => $model->name, 'room_id' => $data['room'] ?? null, 'slot_id' => $data['slot'] ?? null],
            'students' => $roster,
            'can' => $can,
        ]);
    }

    /** @return array<string, bool> */
    private function can(Request $request): array
    {
        $u = $request->user();

        return [
            'marks' => $u->can('marks.enter'),
            'attendance' => $u->can('attendance.mark'),
            'contacts' => TeacherWorkload::canSee($u, 'contacts'),
            'fees' => TeacherWorkload::canSee($u, 'fees'),
            'payslip' => Route::has('payroll.my') && $u->can('payroll.own'),
            'reports' => $u->can('reports.teacher'),
        ];
    }
}
