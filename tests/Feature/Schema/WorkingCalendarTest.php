<?php

namespace Tests\Feature\Schema;

use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Calendar\WorkingCalendar;

/**
 * Calendar facts used: 2027-02-01 is a Monday; 2027-02-05 (Friday) is Kashmir Solidarity Day (seeded); 2027-02-07 is a Sunday.
 */
class WorkingCalendarTest extends SchemaTestCase
{
    public function test_sunday_and_seeded_public_holiday_are_not_working_days(): void
    {
        $i = $this->institute();
        $cal = WorkingCalendar::for($i['company']->id, $i['branch']->id);

        $this->assertSame([0], $cal->weeklyOffDays());
        $this->assertTrue($cal->isWorkingDay('2027-02-04'));
        $this->assertFalse($cal->isWorkingDay('2027-02-05'), 'Kashmir Day');
        $this->assertTrue($cal->isHoliday('2027-02-05'));
        $this->assertFalse($cal->isWorkingDay('2027-02-07'), 'Sunday');
        $this->assertTrue($cal->isWeeklyOff('2027-02-07'));

        $this->assertSame('2027-02-06', $cal->nextWorkingDay('2027-02-04')->toDateString());
        $this->assertSame('2027-02-08', $cal->nextWorkingDay('2027-02-06')->toDateString());
        $this->assertSame('2027-02-04', $cal->firstWorkingDayFrom('2027-02-04')->toDateString());
        $this->assertSame('2027-02-06', $cal->firstWorkingDayFrom('2027-02-05')->toDateString());
        $this->assertSame('2027-02-04', $cal->previousWorkingDay('2027-02-06')->toDateString());

        // Thu 4 -> Sat 6 (1), Mon 8 (2), Tue 9 (3)
        $this->assertSame('2027-02-09', $cal->addWorkingDays('2027-02-04', 3)->toDateString());
        $this->assertSame('2027-02-04', $cal->addWorkingDays('2027-02-09', -3)->toDateString());
        $this->assertSame('2027-02-04', $cal->addWorkingDays('2027-02-04', 0)->toDateString());
    }

    public function test_course_run_length_in_working_days(): void
    {
        $i = $this->institute();
        $cal = WorkingCalendar::for($i['company']->id, $i['branch']->id);

        // regular pace: 26 contact hours at 1 h/day = 26 working days (about one month)
        $end = $cal->runEnd('2027-02-01', 26);
        $this->assertSame(26, $cal->workingDaysBetween('2027-02-01', $end));
        $this->assertTrue($cal->isWorkingDay($end));
        // starting on a holiday shifts the start forward
        $this->assertSame($cal->runEnd('2027-02-06', 13)->toDateString(), $cal->runEnd('2027-02-05', 13)->toDateString());
        $this->assertSame(0, $cal->workingDaysBetween('2027-02-07', '2027-02-05'));
    }

    public function test_branch_holidays_open_days_and_weekly_off_override(): void
    {
        $i = $this->institute();
        $branchB = $this->branch($i['company'], 'B2');

        $this->as($i['company'], $branchB, function () use ($branchB) {
            $h = new Holiday;
            $h->forceFill(['branch_id' => $branchB->id, 'date' => '2027-02-08', 'name' => 'Local event', 'kind' => 'custom', 'is_closed' => true])->save();
            $open = new Holiday;
            $open->forceFill(['branch_id' => null, 'date' => '2027-02-10', 'name' => 'Observance, institute open', 'kind' => 'custom', 'is_closed' => false])->save();
        });

        $a = WorkingCalendar::for($i['company']->id, $i['branch']->id);
        $b = WorkingCalendar::for($i['company']->id, $branchB->id);
        $this->assertTrue($a->isWorkingDay('2027-02-08'));
        $this->assertFalse($b->isWorkingDay('2027-02-08'), 'branch-only holiday');
        $this->assertTrue($a->isWorkingDay('2027-02-10'), 'is_closed = false keeps the day working');

        Setting::put('calendar.weekly_off_days', [5], branchId: $branchB->id, companyId: $i['company']->id);
        $b = WorkingCalendar::for($i['company']->id, $branchB->id);
        $this->assertSame([5], $b->weeklyOffDays());
        $this->assertFalse($b->isWorkingDay('2027-02-12'), 'Friday off for this branch');
        $this->assertTrue($b->isWorkingDay('2027-02-14'), 'Sunday is a working day there');
        $this->assertTrue(WorkingCalendar::for($i['company']->id, $i['branch']->id)->isWorkingDay('2027-02-12'));
    }

    public function test_another_companys_holidays_are_ignored(): void
    {
        $one = $this->institute('One');
        $two = $this->institute('Two', catalog: false);

        $this->assertFalse(WorkingCalendar::for($one['company']->id)->isWorkingDay('2027-02-05'));
        $this->assertTrue(WorkingCalendar::for($two['company']->id)->isWorkingDay('2027-02-05'), 'company two has no holidays seeded');
    }
}
