<?php

namespace Tests\Feature\Catalog;

use App\Models\Academic\Course;
use App\Models\Academic\CourseTeacher;
use App\Models\Academic\Program;
use App\Models\Academic\ProgramCourse;
use App\Models\Fee\FeeRate;

/** Courses and programmes designable from the catalogue screens (fixed length, teachers, first price, electives). */
class CourseDesignTest extends CatalogTestCase
{
    public function test_a_language_course_with_fixed_length_default_teachers_and_price(): void
    {
        $admin = $this->staff(['head_office_admin']);
        $lead = $this->staff(['teacher']);
        $co = $this->staff(['teacher']);

        $this->actingAs($admin)->post('/academics/courses', [
            'code' => 'ielts15', 'name' => 'IELTS crash 15 days', 'credit_hours' => 30, 'category' => 'exam_prep',
            'duration_value' => 15, 'duration_unit' => 'days', 'hours_per_day' => 2, 'room_kind' => 'classroom',
            'teachers' => [['id' => $lead->uuid, 'role' => 'Reading'], ['id' => $co->uuid, 'role' => 'Speaking']], 'tuition_amount' => 6000,
        ])->assertSessionHas('success');

        $this->as(null, function () use ($lead, $co) {
            $c = Course::query()->where('code', 'IELTS15')->firstOrFail();
            $this->assertSame(['exam_prep', 15, 'days', '2.0', 'classroom'], [$c->category->value, $c->duration_value, $c->duration_unit->value, (string) $c->hours_per_day, $c->room_kind->value]);
            $this->assertSame([$lead->id, $co->id], CourseTeacher::query()->where('course_id', $c->id)->orderBy('sort')->pluck('teacher_id')->all());
            $this->assertSame('6000.00', (string) FeeRate::query()->where('course_id', $c->id)->sole()->amount);
        });

        // back to "hours and pace": clearing the length clears the unit too
        $c = $this->as(null, fn () => Course::query()->where('code', 'IELTS15')->firstOrFail());
        $this->actingAs($admin)->put("/academics/courses/{$c->id}", ['code' => 'IELTS15', 'name' => 'IELTS', 'credit_hours' => 30, 'duration_value' => null, 'duration_unit' => null, 'teachers' => []])
            ->assertSessionHas('success');
        $this->as(null, fn () => $this->assertSame([null, null, 0], [$c->refresh()->duration_value, $c->duration_unit, CourseTeacher::query()->where('course_id', $c->id)->count()]));

        // a non-teacher cannot be a default teacher; a teacher cannot design courses
        $this->actingAs($admin)->put("/academics/courses/{$c->id}", ['code' => 'IELTS15', 'name' => 'IELTS', 'credit_hours' => 30, 'teachers' => [['id' => $admin->uuid]]])
            ->assertSessionHas('rule.reason', 'teacher_invalid');
        $this->actingAs($lead)->post('/academics/courses', ['code' => 'NOPE', 'name' => 'x', 'credit_hours' => 1])->assertForbidden();
    }

    public function test_program_elective_groups_and_lengths_are_saved_and_validated(): void
    {
        $admin = $this->staff(['head_office_admin']);
        $p = $this->as(null, fn () => Program::query()->has('programCourses', '>=', 3)->firstOrFail());
        $ids = $this->as(null, fn () => ProgramCourse::query()->where('program_id', $p->id)->orderBy('sequence')->pluck('course_id')->all());

        $this->actingAs($admin)->put("/academics/programs/{$p->id}/composition", [
            'groups' => [['key' => 'g1', 'name' => 'Design pick', 'min' => 1, 'max' => 2]],
            'courses' => [$ids[1] => ['group' => 'g1'], $ids[2] => ['group' => 'g1', 'duration_value' => 2, 'duration_unit' => 'weeks']],
        ])->assertSessionHas('success');
        $this->as(null, function () use ($p, $ids) {
            $rows = ProgramCourse::query()->where('program_id', $p->id)->get()->keyBy('course_id');
            $this->assertNull($rows[$ids[0]]->elective_group_id);
            $this->assertNotNull($rows[$ids[1]]->elective_group_id);
            $this->assertSame([2, 'weeks'], [$rows[$ids[2]]->duration_value, $rows[$ids[2]]->duration_unit->value]);
        });

        // a group cannot ask for more courses than it offers
        $this->actingAs($admin)->put("/academics/programs/{$p->id}/composition", [
            'groups' => [['key' => 'g1', 'name' => 'Too many', 'min' => 3, 'max' => 3]], 'courses' => [$ids[1] => ['group' => 'g1']],
        ])->assertSessionHas('rule.reason', 'elective_group_invalid');

        $this->actingAs($admin)->get("/academics/programs/{$p->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->has('groups', 1)->where('program.billing_mode', 'per_course'));
    }
}
