<?php

namespace Tests\Feature\Catalog;

use App\Events\Calendar\CalendarChanged;
use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Calendar\WorkingCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class CalendarTest extends CatalogTestCase
{
    public function test_adding_editing_and_deleting_a_holiday_fires_calendar_changed(): void
    {
        Event::fake([CalendarChanged::class]);
        $u = $this->staff(['head_office_admin']);

        $this->actingAs($u)->post('/calendar/holidays', ['date' => '2027-04-15', 'name' => 'Founders day', 'kind' => 'custom', 'is_closed' => true])->assertSessionHas('success');
        $holiday = Holiday::withoutGlobalScopes()->where('company_id', $this->company->id)->whereDate('date', '2027-04-15')->firstOrFail();
        Event::assertDispatched(CalendarChanged::class, fn ($e) => $e->fromDate === '2027-04-15' && $e->companyId === $this->company->id && $e->branchId === null);

        $this->actingAs($u)->put("/calendar/holidays/{$holiday->id}", ['date' => '2027-04-12', 'name' => 'Founders day', 'kind' => 'custom'])->assertSessionHas('success');
        Event::assertDispatched(CalendarChanged::class, fn ($e) => $e->fromDate === '2027-04-12', 'the earliest affected date is announced');

        $this->actingAs($u)->delete("/calendar/holidays/{$holiday->id}")->assertSessionHas('success');
        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
        Event::assertDispatchedTimes(CalendarChanged::class, 3);
    }

    public function test_the_working_calendar_sees_the_new_holiday(): void
    {
        $this->actingAs($this->owner)->post('/calendar/holidays', ['date' => '2027-04-15', 'name' => 'Closed', 'kind' => 'custom'])->assertSessionHas('success');
        $cal = WorkingCalendar::for($this->company->id, $this->branch->id);
        $this->assertFalse($cal->isWorkingDay('2027-04-15'));
        $this->assertTrue($cal->isWorkingDay('2027-04-14'));
    }

    public function test_one_holiday_per_day_and_scope(): void
    {
        $this->actingAs($this->owner)->post('/calendar/holidays', ['date' => '2027-04-15', 'name' => 'A', 'kind' => 'custom'])->assertSessionHas('success');
        $this->actingAs($this->owner)->post('/calendar/holidays', ['date' => '2027-04-15', 'name' => 'B', 'kind' => 'custom'])->assertSessionHasErrors('date');
        // the same day for a single branch is a different row
        $this->actingAs($this->owner)->post('/calendar/holidays', ['date' => '2027-04-15', 'name' => 'B', 'kind' => 'custom', 'branch_id' => $this->branch->id])->assertSessionHas('success');
        $this->actingAs($this->owner)->post('/calendar/holidays', ['date' => 'not-a-date', 'name' => 'B', 'kind' => 'custom'])->assertSessionHasErrors('date');
    }

    public function test_branch_manager_manages_own_branch_only(): void
    {
        $mgr = $this->staff(['branch_manager']);
        $other = $this->otherBranch();

        $this->actingAs($mgr)->post('/calendar/holidays', ['date' => '2027-05-05', 'name' => 'Branch day', 'kind' => 'custom', 'branch_id' => $this->branch->id])->assertSessionHas('success');
        $this->actingAs($mgr)->post('/calendar/holidays', ['date' => '2027-05-06', 'name' => 'Company day', 'kind' => 'custom'])->assertForbidden();
        $this->actingAs($mgr)->post('/calendar/holidays', ['date' => '2027-05-07', 'name' => 'Other branch', 'kind' => 'custom', 'branch_id' => $other->id])->assertForbidden();
        $this->actingAs($mgr)->put('/calendar/weekly-off', ['days' => [0, 5]])->assertForbidden();
        $this->actingAs($mgr)->put('/calendar/weekly-off', ['days' => [0, 5], 'branch_id' => $this->branch->id])->assertSessionHas('success');
        $this->assertSame([0, 5], Setting::lookup('calendar.weekly_off_days', null, $this->company->id, $this->branch->id));

        // a company-wide holiday (seeded) cannot be deleted by a branch manager
        $seeded = Holiday::withoutGlobalScopes()->where('company_id', $this->company->id)->whereNull('branch_id')->first();
        $this->actingAs($mgr)->delete("/calendar/holidays/{$seeded->id}")->assertForbidden();
    }

    public function test_permissions(): void
    {
        foreach (['receptionist', 'accountant', 'viewer', 'teacher'] as $role) {
            $u = $this->staff([$role]);
            $this->actingAs($u)->post('/calendar/holidays', ['date' => '2027-06-01', 'name' => 'X', 'kind' => 'custom'])->assertForbidden();
            $this->actingAs($u)->post('/calendar/load-pakistan', ['year' => 2027])->assertForbidden();
            $this->actingAs($u)->put('/calendar/weekly-off', ['days' => [0]])->assertForbidden();
        }
        $this->actingAs($this->staff(['receptionist']))->get('/calendar')->assertOk();
        $this->actingAs($this->staff(['accountant']))->get('/calendar')->assertForbidden();
    }

    public function test_load_pakistan_holidays_flags_religious_days_as_estimates(): void
    {
        Event::fake([CalendarChanged::class]);
        DB::table('holidays')->where('company_id', $this->company->id)->delete();

        $this->actingAs($this->owner)->post('/calendar/load-pakistan', ['year' => 2027])->assertSessionHas('success');

        $rows = DB::table('holidays')->where('company_id', $this->company->id)->get();
        $this->assertTrue($rows->every(fn ($r) => str_starts_with($r->date, '2027')));
        $this->assertGreaterThanOrEqual(15, $rows->count());
        $religious = $rows->where('kind', 'religious');
        $this->assertTrue($religious->isNotEmpty());
        $this->assertTrue($religious->every(fn ($r) => str_contains(strtolower($r->name), 'estimate')), 'religious dates say they are estimates');
        Event::assertDispatched(CalendarChanged::class, fn ($e) => $e->fromDate === '2027-01-01');

        // idempotent, and a manual edit survives a second load
        $eid = $religious->first();
        DB::table('holidays')->where('id', $eid->id)->update(['name' => 'Eid (confirmed)']);
        $this->actingAs($this->owner)->post('/calendar/load-pakistan', ['year' => 2027])->assertSessionHas('success');
        $this->assertSame($rows->count(), DB::table('holidays')->where('company_id', $this->company->id)->count());
        $this->assertSame('Eid (confirmed)', DB::table('holidays')->where('id', $eid->id)->value('name'));

        // confirming drops the marker
        $other = $religious->skip(1)->first();
        $this->actingAs($this->owner)->post("/calendar/holidays/{$other->id}/confirm")->assertSessionHas('success');
        $this->assertStringNotContainsString('estimate', strtolower(DB::table('holidays')->where('id', $other->id)->value('name')));
    }

    public function test_weekly_off_days_are_validated_and_saved(): void
    {
        Event::fake([CalendarChanged::class]);
        $this->actingAs($this->owner)->put('/calendar/weekly-off', ['days' => [0, 6]])->assertSessionHas('success');
        $this->assertSame([0, 6], Setting::lookup('calendar.weekly_off_days', null, $this->company->id));
        $this->assertFalse(WorkingCalendar::for($this->company->id)->isWorkingDay('2027-02-06'), 'Saturday is off now');
        Event::assertDispatched(CalendarChanged::class);

        $this->actingAs($this->owner)->put('/calendar/weekly-off', ['days' => [0, 1, 2, 3, 4, 5, 6]])->assertSessionHasErrors('days');
        $this->actingAs($this->owner)->put('/calendar/weekly-off', ['days' => [9]])->assertSessionHasErrors('days.0');
    }

    public function test_calendar_page_is_scoped_to_the_company(): void
    {
        $other = app(\App\Actions\CreateCompanyWithDefaults::class)(['name' => 'Other', 'short_name' => 'OTH3', 'owner_name' => 'O', 'owner_email' => 'o3@other.test', 'owner_password' => 'secret-123']);
        \Database\Seeders\HolidaySeeder::seedFor($other['company']->id);
        $foreign = Holiday::withoutGlobalScopes()->where('company_id', $other['company']->id)->first();

        $this->actingAs($this->owner)->put("/calendar/holidays/{$foreign->id}", ['date' => '2027-01-01', 'name' => 'x', 'kind' => 'custom'])->assertNotFound();
        $this->actingAs($this->owner)->get('/calendar?year=2027')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Catalog/Calendar/Index')->where('year', 2027)->has('holidays'));
    }
}
