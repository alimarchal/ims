<?php

use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Pdf\PdfFactory;
use App\Services\Reporting\PrintLayout;
use App\Support\Rbac\DefaultRoles;

uses(MatrixTestHelpers::class);

/*
 | Teacher x hour matrix and the capacity matrices on Monday 2027-03-01: Ali + Bilal with t1 at 09:00 in Lab 1 (2 seats, so full),
 | t2 co-teaches Ali, Chand without a teacher at 10:00.
 */
beforeEach(function () {
    DefaultRoles::sync();
    $this->t1 = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->t2 = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->world2();
});

test('teacher rows, hour columns and student counts', function () {
    $p = $this->actingAs($this->owner)->get('/reporting/matrix?filter[date]=2027-03-01')->assertOk()->viewData('page')['props'];
    $rows = collect($p['data']['rows'])->keyBy('key');
    $nine = $this->slotKey(0);

    expect($p['data']['columns'])->toHaveCount(10)
        ->and($rows[(string) $this->t1->id]['cells'][$nine]['n'])->toBe(2)
        ->and($rows[(string) $this->t2->id]['cells'][$nine]['n'])->toBe(1)   // co-teacher counts too
        ->and($rows[(string) $this->t1->id]['total'])->toBe(2)
        ->and($p['data']['totals'][$nine]['n'])->toBe(2)
        ->and($p['data']['summary']['students'])->toBe(3)
        ->and($p['views'])->toBe(['teachers', 'teacher_capacity', 'rooms', 'courses']);

    // drill-down names
    $names = $this->actingAs($this->owner)->getJson('/reporting/matrix/cell?filter[date]=2027-03-01&row='.$this->t1->id.'&slot='.$nine)->assertOk()->json('students');
    expect(array_column($names, 'name'))->toEqualCanonicalizing(['Ali Khan', 'Bilal Khan']);
});

test('strength and occupancy count the same live classes as the timetable', function () {
    $count = fn (string $url, string $col) => (int) $this->actingAs($this->owner)->get($url)->assertOk()->viewData('page')['props']['totals'][$col];
    $strength = '/reports/strength?filter[as_of]=2027-03-01';
    $before = $count($strength, 'students');
    Student::query()->where('first_name', 'Chand')->firstOrFail()->enrollments()->update(['status' => 'frozen']);

    $timetable = $this->actingAs($this->owner)->get('/reporting/matrix?filter[date]=2027-03-01')->viewData('page')['props']['data']['summary']['students'];
    expect($before)->toBe(3)->and($timetable)->toBe(2)->and($count($strength, 'students'))->toBe(2);
});

test('room capacity shows used, total and free and marks full hours', function () {
    $p = $this->actingAs($this->owner)->get('/reporting/matrix?view=rooms&filter[date]=2027-03-01')->assertOk()->viewData('page')['props'];
    $lab = collect($p['data']['rows'])->firstWhere('label', 'Lab 1');

    expect($lab['cells'][$this->slotKey(0)])->toMatchArray(['n' => 2, 'cap' => 2, 'free' => 0])
        ->and($lab['cells'][$this->slotKey(1)])->toMatchArray(['n' => 1, 'cap' => 2, 'free' => 1])
        ->and($lab['cells'][$this->slotKey(1)]['slot_id'])->toBe($this->slots[1]->id)
        ->and($p['data']['summary']['full'])->toBeGreaterThanOrEqual(1);

    $cap = $this->actingAs($this->owner)->get('/reporting/matrix?view=teacher_capacity&filter[date]=2027-03-01')->viewData('page')['props']['data'];
    $t1 = collect($cap['rows'])->firstWhere('key', (string) $this->t1->id);
    expect($t1['cells'][$this->slotKey(0)])->toMatchArray(['n' => 2, 'cap' => 15, 'free' => 13]);

    $courses = $this->actingAs($this->owner)->get('/reporting/matrix?view=courses&filter[date]=2027-03-01')->viewData('page')['props']['data'];
    expect(collect($courses['rows'])->firstWhere('label', 'Test One')['cells'][$this->slotKey(0)]['n'])->toBe(3 - 1); // Ali + Bilal at 09:00
});

test('teacher capacity setting is per branch and needs settings.manage', function () {
    $this->actingAs($this->cashier('receptionist'))->post('/reporting/matrix/settings', ['teacher_capacity' => 9])->assertForbidden();
    $this->actingAs($this->owner)->post('/reporting/matrix/settings', ['teacher_capacity' => 9])->assertRedirect();
    $cap = $this->actingAs($this->owner)->get('/reporting/matrix?view=teacher_capacity&filter[date]=2027-03-01')->viewData('page')['props'];
    expect($cap['teacher_capacity'])->toBe(9);
});

test('a teacher sees only their own row and no capacity views', function () {
    $p = $this->actingAs($this->t2)->get('/reporting/matrix?view=rooms&filter[date]=2027-03-01&filter[teacher]='.$this->t1->id)->assertOk()->viewData('page')['props'];

    expect($p['own_only'])->toBeTrue()->and($p['view'])->toBe('teachers')->and($p['views'])->toBe(['teachers'])
        ->and(array_column($p['data']['rows'], 'key'))->toBe([(string) $this->t2->id])
        ->and($p['options']['teachers'])->toBe([]);
    // drill-down of another teacher's row returns nothing
    expect($this->actingAs($this->t2)->getJson('/reporting/matrix/cell?filter[date]=2027-03-01&row='.$this->t1->id.'&slot='.$this->slotKey(0))->json('students'))->toBe([]);
});

test('permissions and branch isolation', function () {
    $this->actingAs($this->staff($this->company, ['certificate_officer'], [$this->branchA]))->get('/reporting/matrix')->assertForbidden();
    $this->actingAs($this->cashier('receptionist'))->get('/reporting/matrix?view=rooms')->assertOk();

    // a branch-B user sees none of branch A's classes, even when asking for branch A
    $b = $this->actingAs($this->cashier('receptionist', $this->branchB))
        ->get('/reporting/matrix?filter[date]=2027-03-01&filter[branch]='.$this->branchA->id)->assertOk()->viewData('page')['props']['data'];
    expect($b['summary']['students'])->toBe(0);
    expect($this->actingAs($this->cashier('receptionist', $this->branchB))
        ->getJson('/reporting/matrix/cell?view=rooms&filter[date]=2027-03-01&row='.$this->room->id.'&slot='.$this->slotKey(0))->json('students'))->toBe([]);
});

test('place a student here opens the booking wizard on that day and seat', function () {
    $q = http_build_query(['joining' => '2027-03-02', 'room' => $this->room->id, 'slot' => $this->slots[3]->id]);
    $prefill = $this->actingAs($this->owner)->get('/enrollments/create?'.$q)->assertOk()->viewData('page')['props']['prefill'];
    expect($prefill['joining'])->toBe('2027-03-02')->and($prefill['room'])->toBe($this->room->id)->and($prefill['slot'])->toBe($this->slots[3]->id);

    // a past day or garbage is ignored
    $bad = $this->actingAs($this->owner)->get('/enrollments/create?joining=2020-01-01&room=x&slot=1')->viewData('page')['props']['prefill'];
    expect($bad['joining'])->toBeNull()->and($bad['room'])->toBeNull()->and($bad['slot'])->toBeNull();
});

test('pdf fits A4 in both orientations and csv has the matrix', function () {
    foreach (['teachers', 'teacher_capacity', 'rooms', 'courses'] as $view) {
        foreach (['auto', 'portrait', 'landscape'] as $o) {
            $this->actingAs($this->owner)->get("/reporting/matrix/pdf?view={$view}&orient={$o}&filter[date]=2027-03-01")
                ->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }
    $this->actingAs($this->owner)->get('/reporting/matrix/pdf?names=1&filter[date]=2027-03-01')->assertOk();

    $csv = $this->actingAs($this->owner)->get('/reporting/matrix/export?filter[date]=2027-03-01')->assertOk()->streamedContent();
    expect($csv)->toContain('Name,09:00-10:00')->toContain($this->t1->name);
    $own = $this->actingAs($this->t2)->get('/reporting/matrix/export?filter[date]=2027-03-01')->assertOk()->streamedContent();
    expect($own)->not->toContain($this->t1->name);
});

test('print layout picks the orientation and font from the column count', function () {
    expect(PrintLayout::forColumns(6)['format'])->toBe(PdfFactory::A4)
        ->and(PrintLayout::forColumns(12)['format'])->toBe(PdfFactory::A4_LANDSCAPE)
        ->and(PrintLayout::forColumns(12, 'portrait')['format'])->toBe(PdfFactory::A4)
        ->and(PrintLayout::forColumns(30)['font'])->toBeLessThan(PrintLayout::forColumns(6)['font']);
});

trait MatrixTestHelpers
{
    private User $t1;

    private User $t2;

    private function enrol(Student $s, array $extra = []): void
    {
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input($extra), $this->owner));
    }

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

    private function slotKey(int $i): string
    {
        return substr((string) $this->slots[$i]->starts_at, 0, 5).'-'.substr((string) $this->slots[$i]->ends_at, 0, 5);
    }
}
