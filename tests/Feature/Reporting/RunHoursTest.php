<?php

use App\Models\Academic\Enrollment;
use App\Services\Collections\DeskQuery;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Services\Messaging\WeeklyFeeSummary;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RunHoursHelpers::class);

/** Ali comes at 09:00 and 12:00 (one run, two hours with a gap): every screen finds him at both hours and counts him once. */
beforeEach(function () {
    DefaultRoles::sync();
    $this->teacher = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->book([0, 3]);
});

test('strength and occupancy list every hour and total each student once', function () {
    foreach (['strength', 'occupancy'] as $key) {
        $p = $this->actingAs($this->owner)->get("/reports/{$key}?filter[as_of]=2027-03-01")->assertOk()->viewData('page')['props'];
        expect(array_column($p['rows'], 'slot'))->toEqualCanonicalizing([$this->slots[0]->label, $this->slots[3]->label])
            ->and($p['totals']['students'])->toBe(1);
    }
    $p = $this->actingAs($this->owner)->get('/reports/strength?'.http_build_query(['filter' => ['as_of' => '2027-03-01', 'slot' => $this->slots[3]->label]]))->viewData('page')['props'];
    expect($p['rows'])->toHaveCount(1)->and($p['totals']['runs'])->toBe(1);
});

test('the desk finds a student at any hour but counts and groups the money once', function () {
    $this->as($this->branchA, function () {
        $all = DeskQuery::make();
        $base = fn (array $only = []) => $all->base(null, '2027-03-01', only: $only);
        $n = $base()->count();
        expect($n)->toBeGreaterThan(0)
            ->and($base(['slot' => [$this->slots[3]->id]])->count())->toBe($n)
            ->and($base(['slot' => [$this->slots[0]->id, $this->slots[3]->id]])->count())->toBe($n)
            ->and($base(['slot' => [$this->slots[1]->id]])->count())->toBe(0)
            ->and(array_column($all->choices()['slot'], 'value'))->toBe([$this->slots[0]->id, $this->slots[3]->id])
            ->and($all->groups($base(), 'slot'))->toHaveCount(1);
    });
});

test('the fee day finds a document at any class hour and totals it once', function () {
    $day = fn (string $hour = '') => $this->actingAs($this->owner)->get('/reporting/fee-day?filter[date]=2027-03-01'.$hour)->assertOk()->viewData('page')['props'];
    $all = $day();
    $noon = $day('&filter[hour]=12:00');
    expect($all['rows'])->not->toBeEmpty()
        ->and(array_column($all['hours'], 'hour'))->toBe(['09:00'])
        ->and($noon['totals'])->toBe($all['totals'])
        ->and(array_unique(array_column($noon['rows'], 'hour')))->toBe(['12:00'])
        ->and($day('&filter[hour]=10:00')['rows'])->toBe([]);
});

test('the teacher sees the class at both hours and is told before each start', function () {
    DB::table('enrollment_items')->where('sequence', 1)->update(['status' => 'running']);
    $p = $this->actingAs($this->teacher)->get('/teaching')->assertOk()->viewData('page')['props'];
    $first = collect($p['classes'])->where('course', 'Test One');
    expect($first->pluck('slot_id')->all())->toBe([$this->slots[0]->id, $this->slots[3]->id])->and($p['students'])->toBe(1);

    $c = $first->last();
    $roster = $this->actingAs($this->teacher)->get("/teaching/classes/{$c['course_id']}?".http_build_query(['room' => $c['room_id'], 'slot' => $c['slot_id']]))->assertOk()->viewData('page')['props'];
    expect($roster['students'])->toHaveCount(1);

    foreach (['08:50' => 1, '09:50' => 1, '11:50' => 2] as $at => $sent) {
        Artisan::call('ims:teachers:class-soon', ['--at' => "2027-03-01 {$at}"]);
        expect($this->soon())->toBe($sent);
    }
});

test('dashboard, report builder and weekly fee mail show every hour and count the run once', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $d = $this->actingAs($this->teacher)->get('/dashboard')->assertOk()->viewData('page')['props']['dashboard'];
    expect(array_column($d['classes'], 'starts_at'))->toBe(['09:00', '12:00'])->and(array_column($d['classes'], 'students'))->toBe([1, 1])
        ->and($d['kpis']['students_today'])->toBe(1);

    $preview = fn (array $d) => $this->actingAs($this->owner)->postJson('/reporting/builder/preview', ['definition' => ['source' => 'classes'] + $d])->assertOk()->json('rows');
    $rows = $preview(['columns' => ['student', 'time', 'hours']]);
    expect(array_values(array_unique(array_column($rows, 'time'))))->toBe(['09:00, 12:00'])->and($rows)->toHaveCount(DB::table('enrollment_items')->count());
    expect($preview(['group' => [['field' => 'time']], 'aggregates' => [['fn' => 'count']]]))->toHaveCount(1);

    DB::table('enrollment_items')->update(['status' => 'planned']);
    $week = app(WeeklyFeeSummary::class)->build($this->company->id, CarbonImmutable::parse('2027-03-01'));
    expect(array_values(array_unique(array_column($week['groups'], 'slot'))))->toBe(['09:00-10:00, 12:00-13:00']);
});

test('back to back hours are one class start', function () {
    DB::table('enrollment_items')->update(['status' => 'done']);
    $this->book([1, 2]);
    DB::table('enrollment_items')->where('sequence', 1)->where('status', 'planned')->update(['status' => 'running']);
    Artisan::call('ims:teachers:class-soon', ['--at' => '2027-03-01 09:50']);
    Artisan::call('ims:teachers:class-soon', ['--at' => '2027-03-01 10:50']);
    expect($this->soon())->toBe(1);
});

test('a manual shift locks all rooms of the branch in id order before it checks a seat', function () {
    $e = $this->as($this->branchA, fn () => Enrollment::query()->firstOrFail());
    $locks = [];
    DB::listen(function ($q) use (&$locks) {
        if (str_contains($sql = str_replace('`', '"', $q->sql), 'from "rooms"') && str_contains($sql, 'for update')) {
            $locks[] = $sql;
        }
    });
    $this->as($this->branchA, fn () => app(ScheduleRebuilder::class)->shiftFrom($e, CarbonImmutable::parse('2027-03-08'), 'Travelling'));
    expect($locks[0])->toContain('"branch_id" = ?')->toContain('order by "id" asc');
});

trait RunHoursHelpers
{
    private $teacher;

    /** @param list<int> $index */
    private function book(array $index): void
    {
        $ids = array_map(fn (int $i) => $this->slots[$i]->id, $index);
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(), $this->input(['pace_plan_id' => $this->fast->id,
            'slot_id' => $ids[0], 'slot_ids' => $ids, 'teacher_id' => $this->teacher->id]), $this->owner));
    }

    private function soon(): int
    {
        return DB::table('notifications')->where('notifiable_id', (string) $this->teacher->id)->where('data', 'like', '%Class starts soon%')->count();
    }
}
