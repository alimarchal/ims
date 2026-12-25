<?php

namespace Tests\Feature\Billing;

use App\Events\Calendar\CalendarChanged;
use App\Models\Academic\Attendance;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Branch;
use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\LateFeeService;
use App\Services\Billing\PaymentService;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Catalog\HolidayService;
use App\Services\Enrollment\CalendarMove;
use App\Services\Enrollment\CalendarReschedule;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Enrollment\ScheduleIntent;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Services\Lifecycle\LifecycleService;
use App\Services\Students\StudentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

uses(HolidayScheduleTestHelpers::class);

/*
 * Closed days and the fee schedule. Today is Monday 1 March 2027, Sunday is off, no holidays. The test programme: course 1 (4 days),
 * course 2 (4 days); joining on 15 March gives 15-18 and 19-23 March, fees due 15 and 19, certificate 23.
 */

test('a closed day moves the schedule and opening it again restores it exactly', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $h = $this->close('2027-03-16');

    $after = $this->dates($e);
    $this->assertSame([['2027-03-15', '2027-03-19'], ['2027-03-20', '2027-03-24']], $after['runs']);
    $this->assertSame([['2027-03-01', '2027-03-06'], ['2027-03-10', '2027-03-15'], ['2027-03-15', '2027-03-20'], ['2027-03-17', '2027-03-24']], $after['fees']);

    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('several closed days come back in any order', function (array $days, array $order) {
    $e = $this->enrol();
    $before = $this->dates($e);
    $holidays = array_map($this->close(...), $days);
    $this->assertNotSame($before, $this->dates($e));
    foreach ($order as $i) {
        $this->open($holidays[$i]);
    }
    $this->assertSame($before, $this->dates($e));
})->with([
    'first in, first out' => [['2027-03-16', '2027-03-20'], [0, 1]],
    'last in, first out' => [['2027-03-16', '2027-03-20'], [1, 0]],
    'adjacent, over a Sunday' => [['2027-03-13', '2027-03-15', '2027-03-16'], [1, 0, 2]],
    'the first day of both courses' => [['2027-03-15', '2027-03-19', '2027-03-16'], [2, 0, 1]],
]);

test('a closed day on a weekly off day changes nothing', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $this->assertTrue($this->preview(fn ($s) => $s->create(['date' => '2027-03-21', 'name' => 'Sunday', 'kind' => 'custom']))->isEmpty());
    $h = $this->close('2027-03-21');
    $this->assertSame($before, $this->dates($e));
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('moving a holiday to another date and switching it open and closed', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $h = $this->close('2027-03-15');
    $this->assertSame('2027-03-16', $this->dates($e)['runs'][0][0]);

    $this->change($h, ['date' => '2027-03-20']);
    $this->assertSame([['2027-03-15', '2027-03-18'], ['2027-03-19', '2027-03-24']], $this->dates($e)['runs']);
    $closed = $this->dates($e);
    $this->change($h, ['date' => '2027-03-20', 'is_closed' => false]);
    $this->assertSame($before, $this->dates($e));
    $this->change($h, ['date' => '2027-03-20', 'is_closed' => true]);
    $this->assertSame($closed, $this->dates($e));
    $this->change($h, ['date' => '2027-05-20']);
    $this->assertSame($before, $this->dates($e));
});

test('a holiday of one branch and of all branches', function () {
    $here = $this->enrol();
    $there = $this->enrol(['room_id' => null, 'slot_id' => null], $this->branchB);
    [$a, $b] = [$this->dates($here), $this->dates($there)];

    $h = $this->close('2027-03-16', $this->branchB->id);
    $this->assertSame($a, $this->dates($here));
    $this->assertNotSame($b, $this->dates($there));
    $all = $this->close('2027-03-16');
    $this->open($h);
    $this->assertNotSame($a, $this->dates($here));
    $this->assertNotSame($b, $this->dates($there), 'still closed for all branches');
    $this->open($all);
    $this->assertSame([$a, $b], [$this->dates($here), $this->dates($there)]);
});

test('the Pakistan list and the weekly off days move schedules both ways', function () {
    DB::table('holidays')->where('company_id', $this->company->id)->delete();
    $e = $this->enrol();
    $before = $this->dates($e);
    $this->as($this->branchA, fn () => app(HolidayService::class)->loadPakistan(2027, null));
    $this->assertSame('2027-03-24', $this->dates($e)['runs'][1][1], '23 March is closed now');
    foreach (Holiday::withoutGlobalScopes()->where('company_id', $this->company->id)->whereBetween('date', ['2027-03-01', '2027-04-30'])->get() as $h) {
        $this->open($h);
    }
    $this->assertSame($before, $this->dates($e));

    $this->as($this->branchA, fn () => app(HolidayService::class)->setWeeklyOff([0, 5], null));
    $this->assertSame([['2027-03-15', '2027-03-18'], ['2027-03-20', '2027-03-24']], $this->dates($e)['runs']);
    $this->as($this->branchA, fn () => app(HolidayService::class)->setWeeklyOff([0], null));
    $this->assertSame($before, $this->dates($e));
});

test('the general settings page moves schedules too when the weekly off days change', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $save = fn (array $off) => $this->actingAs($this->owner)->put('/admin/settings', ['branch_id' => '', 'values' => ['calendar.weekly_off_days' => $off] + config('ims.defaults.settings')]);
    $save([0, 5])->assertSessionHas('success', fn ($m) => str_contains($m, '1 student: fee dates moved'));
    $this->assertSame('2027-03-20', $this->dates($e)['runs'][1][0]);
    $save([0]);
    $this->assertSame($before, $this->dates($e));
});

test('courses side by side', function () {
    DB::table('programs')->where('id', $this->program->id)->update(['course_mode' => 'parallel']);
    $e = $this->enrol(['pace_plan_id' => $this->fast->id]);
    $before = $this->dates($e);
    $this->assertSame('2027-03-15', $before['runs'][1][0]);
    $first = $this->close('2027-03-15');
    $second = $this->close('2027-03-17');
    $this->assertSame([['2027-03-16', '2027-03-20'], ['2027-03-16', '2027-03-20']], $this->dates($e)['runs']);
    $this->open($first);
    $this->open($second);
    $this->assertSame($before, $this->dates($e));
});

test('a course that has begun keeps its first day, its end moves and comes back', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $this->goTo('2027-03-17');
    $this->artisan('ims:enrollments:progress');

    $h = $this->close('2027-03-15');   // entered late, for a past day
    $after = $this->dates($e);
    $this->assertSame([['2027-03-15', '2027-03-19'], ['2027-03-20', '2027-03-24']], $after['runs']);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('a course that began counts as begun before the nightly job marks it running', function () {
    $e = $this->enrol();                       // course 2 begins on Friday 19 March
    $this->artisan('ims:invoices:issue-due');
    $before = $this->dates($e);
    $this->goTo('2027-03-20');
    $h = $this->close('2027-03-16');
    $this->assertSame(['2027-03-19', '2027-03-23'], $this->dates($e)['runs'][1]);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('closed today: the course and the fee of today start tomorrow, open again: today', function () {
    $e = $this->enrol();
    $this->goTo('2027-03-15');
    $this->artisan('ims:invoices:issue-due');
    $this->artisan('ims:enrollments:progress');
    $before = $this->dates($e);

    $h = $this->close('2027-03-15');
    $this->assertSame(['2027-03-16', '2027-03-19'], $this->dates($e)['runs'][0]);
    $this->assertSame('2027-03-16', $this->dates($e)['fees'][1][1]);
    $this->assertSame('planned', $this->item($e, 1)->status->value);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
    $this->assertSame('running', $this->item($e, 1)->status->value);

    // once the class was held, the first day stays
    $this->as($this->branchA, fn () => Attendance::query()->create(['enrollment_item_id' => $this->item($e, 1)->id, 'date' => '2027-03-15', 'status' => 'present']));
    $this->close('2027-03-15');
    $this->assertSame(['2027-03-15', '2027-03-19'], $this->dates($e)['runs'][0]);
});

test('paid invoices never move, issued and part paid ones only change their due date', function () {
    $e = $this->enrol();
    $this->goTo('2027-03-15');
    $this->artisan('ims:invoices:issue-due');   // both courses and the admission fee are issued
    $student = $this->as($this->branchA, fn () => $e->student()->first());
    [$opening, $first, $second] = $this->invoices($e);
    $pay = fn ($inv, $amount) => $this->as($this->branchA, fn () => app(PaymentService::class)->collect($student, ['amount' => $amount, 'method' => 'cash', 'mode' => 'auto', 'invoice_ids' => [$inv->id]], $this->owner));
    $pay($first, 1000);
    $pay($second, 100);
    $before = $this->dates($e);

    $h = $this->close('2027-03-16');
    $after = $this->dates($e);
    $this->assertSame($before['fees'][1], $after['fees'][1], 'paid');
    $this->assertSame(['2027-03-14', '2027-03-20'], $after['fees'][2], 'part paid: same issue date, one day later');
    $pay($second, 5000);                    // paid while it was late: it stays as paid
    $this->open($h);
    $this->assertSame('2027-03-20', $this->dates($e)['fees'][2][1]);
    $this->assertSame($before['runs'], $this->dates($e)['runs']);
});

test('an invoice issued meanwhile comes back, but not before its issue date', function () {
    Setting::put('billing.invoice_lead_days', 0, companyId: $this->company->id);
    $e = $this->enrol();
    $h = $this->close('2027-03-15');
    $this->goTo('2027-03-15');
    $issued = $this->as($this->branchA, fn () => app(InvoiceService::class)->issue($this->invoices($e)[1]));
    $this->assertSame(['2027-03-16', '2027-03-16'], [$issued->issue_date->toDateString(), $issued->due_date->toDateString()]);
    $this->open($h);
    $this->assertSame('2027-03-15', $this->dates($e)['runs'][0][0]);
    $this->assertSame(['2027-03-16', '2027-03-16'], $this->dates($e)['fees'][1]);
});

test('coming back never makes a student late, unless the fee was late before', function () {
    $e = $this->enrol();   // admission fee due Saturday 6 March
    $h = $this->close('2027-03-06');
    $this->assertSame('2027-03-08', $this->dates($e)['fees'][0][1]);
    $this->goTo('2027-03-08');
    $this->open($h);
    $this->assertSame('2027-03-08', $this->dates($e)['fees'][0][1], 'the 6th has gone by: today');

    // late since the 6th when somebody enters a closed day for the 6th and removes it again
    $late = $this->enrol(['joining_date' => '2027-03-22', 'enrolled_on' => '2027-03-01', 'slot_id' => $this->slots[2]->id]);
    $before = $this->dates($late);
    $this->assertSame('2027-03-06', $before['fees'][0][1]);
    $h = $this->close('2027-03-06');
    $this->assertSame('2027-03-08', $this->dates($late)['fees'][0][1]);
    $this->open($h);
    $this->assertSame($before, $this->dates($late));
});

test('a late fine that was already added stays and is reported', function () {
    $e = $this->enrol();
    $this->goTo('2027-03-12');
    $this->as($this->branchA, fn () => app(LateFeeService::class)->applyForCurrentBranch('2027-03-12'));
    $total = $this->invoices($e)[0]->total;
    $this->assertSame('550.00', $total);

    $move = $this->preview(fn ($s) => $s->create(['date' => '2027-03-06', 'name' => 'x', 'kind' => 'custom']));
    $this->assertSame(1, $move->fined);
    $this->assertStringContainsString('late fine', $move->message(false));
    $this->close('2027-03-06');
    $this->assertSame($total, $this->invoices($e)[0]->total);
});

test('a manual shift made while the day was closed wins', function () {
    $e = $this->enrol();
    $h = $this->close('2027-03-16');
    $this->as($this->branchA, fn () => app(ScheduleRebuilder::class)->shiftFrom($e, CarbonImmutable::parse('2027-03-29'), 'travelling'));
    $shifted = $this->dates($e);
    $this->open($h);
    $this->assertSame($shifted, $this->dates($e));
    $h = $this->close('2027-03-30');
    $this->assertNotSame($shifted, $this->dates($e));
    $this->open($h);
    $this->assertSame($shifted, $this->dates($e));
});

test('a due date set by hand while the day was closed wins', function () {
    $e = $this->enrol();
    $h = $this->close('2027-03-16');
    $this->as($this->branchA, fn () => app(InvoiceService::class)->updateScheduled($this->invoices($e)[2], ['due_date' => '2027-03-27']));
    $this->open($h);
    $this->assertSame('2027-03-27', $this->invoices($e)->last()->due_date->toDateString());
    $h = $this->close('2027-03-27');
    $this->assertSame('2027-03-29', $this->invoices($e)->last()->due_date->toDateString(), 'the day itself is closed');
    $this->open($h);
    $this->assertSame('2027-03-27', $this->invoices($e)->last()->due_date->toDateString());
});

test('freeze and re-join between closing and opening win', function () {
    $e = $this->enrol();
    $this->goTo('2027-03-02');
    $h = $this->close('2027-03-16');
    $do = fn (string $action, array $in) => $this->as($this->branchA, fn () => app(LifecycleService::class)->apply($e->fresh(), $action, $in + ['reason' => 'test'], $this->owner));
    $do('freeze', ['effective_on' => '2027-03-02']);
    $frozen = $this->dates($e);
    $this->open($h);
    $this->assertSame($frozen, $this->dates($e), 'a frozen enrolment is left alone');

    $h = $this->close('2027-03-16');
    $do('rejoin', ['effective_on' => '2027-03-15']);
    $this->assertSame([['2027-03-15', '2027-03-19'], ['2027-03-20', '2027-03-24']], $this->dates($e)['runs']);
    $this->open($h);
    $this->assertSame([['2027-03-15', '2027-03-18'], ['2027-03-19', '2027-03-23']], $this->dates($e)['runs'], 'from the day of the return');
});

test('a transfer to another branch between closing and opening wins', function () {
    $e = $this->enrol();
    $h = $this->close('2027-03-15');
    $this->as($this->branchA, fn () => app(StudentService::class)->transfer($e->student->fresh(), $this->branchB->id, '2027-03-01', 'moving', $this->owner));
    $new = $this->as($this->branchB, fn () => Enrollment::query()->where('student_id', $e->student_id)->whereKeyNot($e->id)->firstOrFail());
    $old = $this->dates($e);
    $this->assertSame([['2027-03-16', '2027-03-19'], ['2027-03-20', '2027-03-24']], $this->dates($new)['runs']);
    $this->open($h);
    $this->assertSame([['2027-03-16', '2027-03-19'], ['2027-03-20', '2027-03-24']], $this->dates($new)['runs'], 'the new branch planned it from the 16th');
    $this->assertSame($old, $this->dates($e), 'the old branch has nothing left to move');
});

test('an enrolment made while the day was closed does not start before its joining date', function () {
    $h = $this->close('2027-03-15');
    $e = $this->enrol();
    $this->assertSame('2027-03-16', $this->dates($e)['runs'][0][0]);
    $before = $this->dates($e);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('a seat given away meanwhile keeps the later dates and the office is told', function () {
    DB::table('rooms')->where('id', $this->room->id)->update(['capacity' => 1]);
    $e = $this->enrol();
    $h = $this->close('2027-03-19');            // course 2 moves from the 19th to the 20th
    $single = $this->enrol(['joining_date' => '2027-03-18', 'slot_id' => $this->slots[3]->id]);
    // somebody gets the free seat of the 19th (booked by hand while the institute is open after all)
    $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $single->id)->where('sequence', 1)
        ->update(['slot_id' => $this->slots[0]->id, 'slot_ids' => json_encode([$this->slots[0]->id]), 'starts_on' => '2027-03-19', 'ends_on' => '2027-03-19', 'planned_from' => '2027-03-19', 'length_value' => 1]));

    $this->open($h);
    $this->assertSame('2027-03-20', $this->dates($e)['runs'][1][0], 'kept late');
    $this->assertSame('2027-03-20', $this->dates($e)['fees'][2][1], 'and so is its fee');
    $move = app(CalendarReschedule::class)->last;
    $this->assertCount(1, $move->kept);
    $this->assertStringContainsString('seat is taken: Ali Khan', $move->message(true));
    $this->assertSame(1, DB::table('notifications')->where('company_id', $this->company->id)->where('data', 'like', '%Seats to check%')->where('notifiable_id', (string) $this->owner->id)->count());
    $taken = $this->as($this->branchA, fn () => app(CapacityService::class)->taken($this->room->id, [$this->slots[0]->id], '2027-03-15', '2027-04-30'));
    $this->assertSame(1, max($taken));
});

test('a full room comes back as a whole', function () {
    DB::table('rooms')->where('id', $this->room->id)->update(['capacity' => 1]);
    $a = $this->enrol();
    $b = $this->enrol(['joining_date' => '2027-03-24']);   // takes the seat the day after
    $before = [$this->dates($a), $this->dates($b)];
    $h = $this->close('2027-03-16');
    $this->assertSame(['Lab 1'], array_values(app(CalendarReschedule::class)->last->overfull), 'one day with two students on one seat is reported');
    $this->open($h);
    $this->assertSame($before, [$this->dates($a), $this->dates($b)]);
    $this->assertSame([], app(CalendarReschedule::class)->last->kept);
});

test('fee dates stay when the settings say so', function (bool $moves, bool $returns) {
    Setting::put('billing.holiday_moves_due', $moves, companyId: $this->company->id);
    Setting::put('billing.holiday_returns_due', $returns, companyId: $this->company->id);
    $e = $this->enrol();
    $before = $this->dates($e);
    $h = $this->close('2027-03-16');
    $this->assertSame('2027-03-20', $this->dates($e)['runs'][1][0], 'courses follow the calendar in any case');
    $this->assertSame($moves, $before['fees'] !== $this->dates($e)['fees']);
    if (! $moves) {
        $this->assertStringContainsString('fee dates stay', app(CalendarReschedule::class)->last->message(true));
    }
    $moved = $this->dates($e)['fees'];
    $this->open($h);
    $this->assertSame($before['runs'], $this->dates($e)['runs']);
    $this->assertSame($returns ? $before['fees'] : $moved, $this->dates($e)['fees']);
})->with([[true, false], [false, true], [false, false]]);

test('the length agreed at enrolment counts, also when the course changes later', function () {
    DB::table('program_courses')->where('program_id', $this->program->id)->where('sequence', 1)->update(['duration_value' => 2, 'duration_unit' => 'weeks']);
    $e = $this->enrol();
    $before = $this->dates($e);
    $this->assertSame(['2027-03-15', '2027-03-27'], $before['runs'][0]);
    DB::table('courses')->where('code', 'T2')->update(['credit_hours' => 40]);
    $h = $this->close('2027-03-27');
    $this->assertSame(['2027-03-15', '2027-03-26'], $this->dates($e)['runs'][0]);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('all fees on one invoice follow the first course', function () {
    DB::table('programs')->where('id', $this->program->id)->update(['billing_mode' => 'single']);
    $e = $this->enrol();
    $before = $this->dates($e);
    $this->assertCount(1, $before['fees']);
    $h = $this->close('2027-03-15');
    $this->assertSame('2027-03-16', $this->dates($e)['fees'][0][1]);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('schedules from before the intended dates were stored are filled in from their dates', function () {
    $e = $this->enrol();
    $this->as($this->branchA, fn () => $this->invoices($e)[1]->forceFill(['due_date' => '2027-03-17'])->save());   // two days after the start
    $before = $this->dates($e);
    DB::table('enrollment_items')->update(['planned_from' => null, 'length_value' => null, 'length_unit' => null]);
    DB::table('invoices')->update(['due_anchor' => null, 'due_offset' => 0]);
    ScheduleIntent::fill();

    $this->assertSame([['2027-03-15', 4, 'days'], [null, 4, 'days']], $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get()
        ->map(fn ($i) => [$i->planned_from?->toDateString(), $i->length_value, $i->length_unit->value])->all()));
    $h = $this->close('2027-03-15');
    $this->assertSame(['2027-03-06', '2027-03-18', '2027-03-20', '2027-03-24'], array_column($this->dates($e)['fees'], 1));
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

test('the calendar page previews, tells the result once and writes the audit trail', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $this->actingAs($this->owner)->withSession(['branch_id' => $this->branchA->id]);

    $this->postJson('/calendar/preview', ['action' => 'save', 'date' => '2027-03-16'])->assertOk()->assertJson(['message' => '1 student: fee dates move 1 day later.']);
    $this->assertSame($before, $this->dates($e), 'nothing is written');
    $this->assertDatabaseMissing('holidays', ['company_id' => $this->company->id, 'date' => '2027-03-16']);

    $this->post('/calendar/holidays', ['date' => '2027-03-16', 'name' => 'Rain', 'kind' => 'custom'])->assertSessionHas('success', 'Rain added to the calendar. 1 student: fee dates moved 1 day later.');
    $h = Holiday::withoutGlobalScopes()->where('company_id', $this->company->id)->whereDate('date', '2027-03-16')->first();
    $this->get('/enrollments/'.$e->id)->assertInertia(fn ($p) => $p->where('enrollment.items.0.moved_reason', 'holiday: Rain'));

    $this->postJson('/calendar/preview', ['action' => 'delete', 'holiday_id' => $h->id])->assertJson(['message' => '1 student: fee dates come back by 1 day.']);
    $this->delete('/calendar/holidays/'.$h->id)->assertSessionHas('success', 'Holiday deleted. 1 student: fee dates came back by 1 day.');
    $this->assertSame($before, $this->dates($e));
    $this->get('/enrollments/'.$e->id)->assertInertia(fn ($p) => $p->where('enrollment.items.0.moved_reason', null));

    $this->assertSame(['calendar.schedules_shifted', 'calendar.schedules_returned'], Activity::query()->where('event', 'like', 'calendar.schedules_%')->orderBy('id')->pluck('event')->all());
    $this->actingAs($this->staff($this->company, ['receptionist'], [$this->branchA]))->postJson('/calendar/preview', ['action' => 'save', 'date' => '2027-03-16'])->assertForbidden();
});

test('the effect is told in Urdu to a user who works in Urdu', function () {
    $this->enrol();
    $this->owner->forceFill(['locale' => 'ur'])->save();
    $this->actingAs($this->owner->fresh())->withSession(['branch_id' => $this->branchA->id]);
    $this->postJson('/calendar/preview', ['action' => 'save', 'date' => '2027-03-16'])->assertJson(['message' => '1 طالب علم: فیس کی تاریخیں 1 دن آگے ہوں گی۔']);
    $this->post('/calendar/holidays', ['date' => '2027-03-16', 'name' => 'بارش', 'kind' => 'custom'])->assertSessionHas('success', 'بارش کیلنڈر میں شامل ہو گیا۔ 1 طالب علم: فیس کی تاریخیں 1 دن آگے ہو گئیں۔');
});

test('today on the calendar page for closed today and open again', function () {
    $this->actingAs($this->owner)->withSession(['branch_id' => $this->branchA->id]);
    $this->get('/calendar')->assertInertia(fn ($p) => $p->where('today.date', '2027-03-01')->where('today.weekly_off', false)->where('today.holiday', null));
    $h = $this->close('2027-03-01', $this->branchA->id);
    $this->get('/calendar?year=2028')->assertInertia(fn ($p) => $p->where('today.holiday.id', $h->id)->where('today.holiday.is_closed', true));
});

test('new weekly off days count from today on: classes already held stay counted', function (string $how) {
    $e = $this->enrol();                       // course 1: Monday 15 to Thursday 18 March
    $before = $this->dates($e);
    $this->goTo('2027-03-17');
    $this->artisan('ims:enrollments:progress');
    $set = fn (array $off) => $how === 'calendar' ? $this->as($this->branchA, fn () => app(HolidayService::class)->setWeeklyOff($off, null))
        : $this->actingAs($this->owner)->put('/admin/settings', ['branch_id' => '', 'values' => ['calendar.weekly_off_days' => $off] + config('ims.defaults.settings')])->assertSessionHasNoErrors();

    $set([0, 2]);                              // Tuesday off: the 16th was a class day, the 23rd is not
    $this->assertSame([['2027-03-15', '2027-03-18'], ['2027-03-19', '2027-03-24']], $this->dates($e)['runs']);
    $calendar = WorkingCalendar::for($this->company->id, $this->branchA->id);
    $this->assertSame([true, false], [$calendar->isWorkingDay('2027-03-16'), $calendar->isWorkingDay('2027-03-23')]);
    $set([0]);
    $this->assertSame($before, $this->dates($e));
})->with(['calendar', 'settings']);

test('a fee that comes back while today is closed is due on the next open day', function () {
    $e = $this->enrol();                       // admission fee due Saturday 6 March
    $back = $this->close('2027-03-06');
    $this->close('2027-03-08');
    $this->close('2027-03-09');
    $this->assertSame('2027-03-10', $this->dates($e)['fees'][0][1]);
    $this->goTo('2027-03-08');
    $this->open($back);
    $this->assertSame('2027-03-10', $this->dates($e)['fees'][0][1], 'nobody can pay on the 8th and 9th');
});

test('saving the day once more repeats a move that failed', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    $h = $this->close('2027-03-16');
    $after = $this->dates($e);
    DB::table('enrollment_items')->where('id', $this->item($e, 1)->id)->update(['ends_on' => $before['runs'][0][1]]);
    $this->change($h, ['date' => '2027-03-16']);
    $this->assertSame($after, $this->dates($e));
});

test('the day and the dates it moves are stored together, teachers hear of it once', function () {
    $e = $this->enrol();
    $before = $this->dates($e);
    Event::listen(CalendarChanged::class, fn () => throw new \RuntimeException('server stopped'));   // after the dates were moved
    try {
        $this->close('2027-03-16');
        $this->fail('the save should have stopped');
    } catch (\RuntimeException $x) {
        $this->assertSame('server stopped', $x->getMessage());
    }
    $this->assertSame($before, $this->dates($e));
    $this->assertDatabaseMissing('holidays', ['company_id' => $this->company->id, 'date' => '2027-03-16']);

    Event::forget(CalendarChanged::class);
    $h = $this->close('2027-03-17');
    Event::fake([CalendarChanged::class]);
    $this->change($h, ['date' => '2027-03-17', 'name' => 'Rain']);
    Event::assertNotDispatched(CalendarChanged::class);
});

test('a fee whose issue day has come keeps that day, only its due date moves', function () {
    $e = $this->enrol(['joining_date' => '2027-03-20']);   // issue 15 March, due Saturday 20 March
    $this->goTo('2027-03-16');                             // the nightly job was missed
    $before = $this->dates($e);
    $h = $this->close('2027-03-20');
    $this->assertSame(['2027-03-15', '2027-03-22'], $this->dates($e)['fees'][1]);
    $this->open($h);
    $this->assertSame($before, $this->dates($e));
});

trait HolidayScheduleTestHelpers
{
    private function enrol(array $extra = [], ?Branch $branch = null): Enrollment
    {
        $branch ??= $this->branchA;

        return $this->as($branch, fn () => app(ScheduleGenerator::class)->create($this->student($branch), $this->input($extra + ['joining_date' => '2027-03-15']), $this->owner));
    }

    private function close(string $date, ?string $branchId = null): Holiday
    {
        return $this->as($this->branchA, fn () => app(HolidayService::class)->create(['date' => $date, 'name' => 'Closed '.$date, 'kind' => 'custom', 'branch_id' => $branchId]));
    }

    private function open(Holiday $h): void
    {
        $this->as($this->branchA, fn () => app(HolidayService::class)->delete($h));
    }

    private function change(Holiday $h, array $data): void
    {
        $this->as($this->branchA, fn () => app(HolidayService::class)->update($h, $data));
    }

    private function preview(\Closure $change): CalendarMove
    {
        return $this->as($this->branchA, fn () => app(HolidayService::class)->preview($change));
    }

    private function item(Enrollment $e, int $sequence): EnrollmentItem
    {
        return $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $e->id)->where('sequence', $sequence)->first());
    }

    /** By creation: admission, course 1, course 2, certificate. */
    private function invoices(Enrollment $e)
    {
        return $this->as($this->branchA, fn () => Invoice::allBranches()->where('enrollment_id', $e->id)->orderBy('due_date')->orderBy('id')->get());
    }

    /** @return array{runs: list<array{0: string, 1: string}>, fees: list<array{0: string, 1: string}>} first/last day per course, issue/due date per invoice */
    private function dates(Enrollment $e): array
    {
        return [
            'runs' => DB::table('enrollment_items')->where('enrollment_id', $e->id)->orderBy('sequence')->get()->map(fn ($i) => [$i->starts_on, $i->ends_on])->all(),
            'fees' => DB::table('invoices')->where('enrollment_id', $e->id)->orderBy('id')->get()->map(fn ($i) => [$i->issue_date, $i->due_date])->all(),
        ];
    }

    private function goTo(string $date): void
    {
        CarbonImmutable::setTestNow($date.' 08:00:00');
        Carbon::setTestNow($date.' 08:00:00');
    }
}
