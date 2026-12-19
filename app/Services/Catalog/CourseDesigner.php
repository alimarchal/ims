<?php

namespace App\Services\Catalog;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\CourseTeacher;
use App\Models\Academic\Program;
use App\Models\Academic\ProgramCourse;
use App\Models\Academic\ProgramElectiveGroup;
use App\Models\Fee\FeeType;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Settings-side design of courses and programmes beyond the basic fields: default teachers of a course, its first tuition price,
 * and a programme's elective groups ("choose N of these M") with per-programme course lengths.
 */
class CourseDesigner
{
    public function __construct(private readonly FeeRateService $rates, private readonly AuditLogger $audit) {}

    /**
     * Replace the default teachers of a course (first = lead). Teachers are users of this institute with the teacher role
     * or account type.
     *
     * @param  list<array{id: string, role?: ?string}>  $teachers  user uuids
     */
    public function syncTeachers(Course $course, array $teachers): void
    {
        $ids = [];
        foreach ($teachers as $t) {
            $user = User::query()->where('uuid', $t['id'])->where('company_id', $course->company_id)
                ->where(fn ($q) => $q->where('account_type', 'teacher')->orWhereHas('roles', fn ($r) => $r->where('name', 'teacher')))->first()
                ?? throw new RuleViolation('teacher_invalid', __('The chosen teacher was not found.'));
            $ids[$user->id] = trim((string) ($t['role'] ?? '')) ?: null;
        }

        DB::transaction(function () use ($course, $ids) {
            CourseTeacher::query()->where('course_id', $course->id)->delete();
            $sort = 1;
            foreach ($ids as $id => $role) {
                CourseTeacher::query()->create(['course_id' => $course->id, 'teacher_id' => $id, 'role' => $role, 'sort' => $sort++]);
            }
        });
        $this->audit->log('course.teachers', $course, ['teachers' => array_keys($ids)]);
    }

    /** First tuition price of a new course, effective today for all branches (later changes: Fees > Rates). */
    public function firstPrice(Course $course, string $amount, ?User $actor): void
    {
        $tuition = FeeType::query()->where('kind', 'tuition')->where('is_active', true)->orderBy('sort')->first();
        if ($tuition === null) {
            return;
        }
        $this->rates->add(['fee_type_id' => $tuition->id, 'course_id' => $course->id], number_format((float) $amount, 2, '.', ''),
            today()->toDateString(), null, __('Price set when the course was created'), $actor);
    }

    /**
     * Replace a programme's elective groups and the group / length of each of its courses.
     *
     * @param  list<array{key: string, name: string, min: int, max: int}>  $groups
     * @param  array<string, array{group?: ?string, duration_value?: ?int, duration_unit?: ?string}>  $courses  course id => settings
     */
    public function syncComposition(Program $program, array $groups, array $courses): void
    {
        DB::transaction(function () use ($program, $groups, $courses) {
            ProgramCourse::query()->where('program_id', $program->id)->update(['elective_group_id' => null]);
            ProgramElectiveGroup::query()->where('program_id', $program->id)->delete();
            $map = [];
            foreach (array_values($groups) as $i => $g) {
                if ($g['min'] > $g['max']) {
                    throw new RuleViolation('elective_group_invalid', __('":name": the minimum cannot be more than the maximum.', ['name' => $g['name']]));
                }
                $map[$g['key']] = ProgramElectiveGroup::query()->create(['program_id' => $program->id, 'name' => $g['name'],
                    'min_select' => $g['min'], 'max_select' => $g['max'], 'sort' => $i + 1])->id;
            }
            $counts = [];
            foreach (ProgramCourse::query()->where('program_id', $program->id)->get() as $pc) {
                $c = $courses[$pc->course_id] ?? [];
                $group = isset($c['group']) && $c['group'] !== '' ? ($map[$c['group']] ?? null) : null;
                $counts[$group ?? '-'] = ($counts[$group ?? '-'] ?? 0) + 1;
                $value = $c['duration_value'] ?? null;
                $pc->forceFill(['elective_group_id' => $group, 'duration_value' => $value ?: null,
                    'duration_unit' => $value ? ($c['duration_unit'] ?? 'days') : null])->save();
            }
            foreach ($groups as $g) {
                $n = $counts[$map[$g['key']]] ?? 0;
                if ($n < $g['max']) {
                    throw new RuleViolation('elective_group_invalid', __('":name" offers :n course(s) but asks for up to :max. Add courses to the group or lower the maximum.', ['name' => $g['name'], 'n' => $n, 'max' => $g['max']]));
                }
            }
        });
        $this->audit->log('program.composition', $program, ['groups' => count($groups)]);
    }
}
