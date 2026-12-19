<?php

namespace Tests\Feature\Billing;

use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;

/** Teacher-wise reports: counts per teacher and slot (co-teachers count), grid, load, unassigned, occupancy; access; PDF; CSV. */
class TeacherReportsTest extends BillingTestCase
{
    private User $t1;

    private User $t2;

    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
        $this->t1 = $this->staff($this->company, ['teacher'], [$this->branchA]);
        $this->t2 = $this->staff($this->company, ['teacher'], [$this->branchA]);
    }

    private function enrol(Student $s, array $extra = []): void
    {
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input($extra), $this->owner));
    }

    /** Ali + Bilal with t1 in slot 0 (t2 co-teaches Ali's runs), Chand without a teacher in slot 1. */
    private function world2(): void
    {
        $ali = $this->student(first: 'Ali');
        $this->enrol($ali, ['teacher_id' => $this->t1->id]);
        $this->enrol($this->student(first: 'Bilal'), ['teacher_id' => $this->t1->id]);
        $this->enrol($this->student(first: 'Chand'), ['slot_id' => $this->slots[1]->id]);
        $this->as($this->branchA, function () use ($ali) {
            foreach (EnrollmentItem::query()->whereHas('enrollment', fn ($q) => $q->where('student_id', $ali->id))->get() as $item) {
                EnrollmentItemTeacher::query()->create(['enrollment_item_id' => $item->id, 'teacher_id' => $this->t2->id, 'role' => 'Practical']);
            }
        });
    }

    private function url(string $view, string $extra = ''): string
    {
        return '/teacher-reports?view='.$view.'&filter[from]=2027-03-01&filter[to]=2027-03-31'.$extra;
    }

    public function test_office_sees_counts_per_teacher_and_slot_with_co_teachers(): void
    {
        $this->world2();
        $res = $this->actingAs($this->owner)->get($this->url('slots'))->assertOk();
        $rows = collect($res->viewData('page')['props']['data']['rows'])->keyBy('teacher_id');

        $this->assertSame(2, $rows[$this->t1->id]['students']);
        $this->assertSame(1, $rows[$this->t2->id]['students'], 'a co-teacher counts the student too');
        $slot = $rows[$this->t1->id]['slots'][0];
        $this->assertSame(2, $slot['students']);
        $this->assertEqualsCanonicalizing(['Ali Khan', 'Bilal Khan'], array_values(array_unique(array_column($slot['list'], 'name'))));
        $this->assertSame('Practical', $rows[$this->t2->id]['slots'][0]['list'][0]['role']);

        $grid = $this->actingAs($this->owner)->get($this->url('timetable'))->assertOk()->viewData('page')['props']['data'];
        $this->assertNotEmpty($grid['slots']);
        $this->assertSame(2, collect($grid['rows'])->firstWhere('teacher', $this->t1->name)['total']);

        $load = $this->actingAs($this->owner)->get($this->url('load'))->assertOk()->viewData('page')['props']['data']['rows'];
        $this->assertSame(2, $load[0]['students']);

        $un = $this->actingAs($this->owner)->get($this->url('unassigned'))->assertOk()->viewData('page')['props']['data']['rows'];
        $this->assertSame(['Chand Khan'], array_values(array_unique(array_column($un, 'student'))));

        $occ = $this->actingAs($this->owner)->get($this->url('occupancy'))->assertOk()->viewData('page')['props']['data']['rows'];
        $lab = collect($occ)->firstWhere('slot', collect($occ)->pluck('slot')->sort()->first());
        $this->assertSame(2, $lab['capacity']);
        $this->assertGreaterThanOrEqual(1, $lab['students']);
    }

    public function test_filter_by_teacher_and_teacher_sees_only_own_classes(): void
    {
        $this->world2();
        $rows = $this->actingAs($this->owner)->get($this->url('slots', '&filter[teacher]='.$this->t2->id))->assertOk()->viewData('page')['props']['data']['rows'];
        $this->assertCount(1, $rows);

        // a teacher cannot widen the scope with filter[teacher]
        $page = $this->actingAs($this->t2)->get($this->url('slots', '&filter[teacher]='.$this->t1->id))->assertOk()->viewData('page')['props'];
        $this->assertTrue($page['own_only']);
        $this->assertSame([$this->t2->id], array_column($page['data']['rows'], 'teacher_id'));
        $this->assertNotContains('unassigned', $page['views']);
        $this->assertSame([], $page['options']['teachers']);
    }

    public function test_roles_without_the_permission_are_refused(): void
    {
        $this->actingAs($this->cashier('receptionist'))->get('/teacher-reports')->assertForbidden();
        $this->actingAs($this->cashier('accountant'))->get('/teacher-reports')->assertOk();
        $this->actingAs($this->cashier('branch_manager'))->get('/teacher-reports')->assertOk();
    }

    public function test_pdf_and_csv(): void
    {
        $this->world2();
        foreach (['slots', 'timetable', 'load', 'unassigned', 'occupancy'] as $v) {
            $this->actingAs($this->owner)->get(str_replace('/teacher-reports?', '/teacher-reports/pdf?', $this->url($v)))
                ->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $csv = $this->actingAs($this->owner)->get(str_replace('/teacher-reports?', '/teacher-reports/export?', $this->url('slots')))->assertOk()->streamedContent();
        $this->assertStringContainsString('Teacher,Time,"Admission no"', $csv);
        $this->assertStringContainsString('Bilal Khan', $csv);

        $own = $this->actingAs($this->t2)->get(str_replace('/teacher-reports?', '/teacher-reports/export?', $this->url('slots')))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Bilal Khan', $own);
    }
}
