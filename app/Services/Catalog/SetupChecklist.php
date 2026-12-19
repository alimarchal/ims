<?php

namespace App\Services\Catalog;

use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Models\Branch;
use App\Models\Calendar\Holiday;
use App\Models\Fee\DiscountScheme;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use App\Models\Fee\LateFeeRule;
use App\Models\Platform\Setting;
use Illuminate\Support\Facades\DB;

/** What a new institute still has to configure, in the order a receptionist would do it. */
class SetupChecklist
{
    /** @return list<array{key:string, done:bool, count:int, href:string, optional:bool, permission:string}> */
    public function steps(): array
    {
        $today = today()->toDateString();
        $year = (int) today()->format('Y');

        $programsWithCourses = DB::table('programs as p')->forCompany()->where('p.is_active', true)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('program_courses as pc')->whereColumn('pc.program_id', 'p.id'))->count();
        $holidays = Holiday::query()->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"])->count();
        $offDays = Setting::lookup('calendar.weekly_off_days', null);

        $rows = [
            ['branches', Branch::query()->where('is_active', true)->count(), '/admin/branches', false, 'branches.view'],
            ['courses', Course::query()->active()->count(), '/academics/courses', false, 'catalog.view'],
            ['programs', $programsWithCourses, '/academics/programs', false, 'catalog.view'],
            ['pace_plans', PacePlan::query()->where('is_active', true)->count(), '/academics/pace-plans', false, 'catalog.view'],
            ['rooms', Room::query()->active()->count(), '/academics/rooms', false, 'catalog.view'],
            ['slots', TimeSlot::query()->where('is_active', true)->count(), '/academics/rooms?tab=slots', false, 'catalog.view'],
            ['fee_types', FeeType::query()->where('is_active', true)->count(), '/fees/types', false, 'fees.view'],
            ['fee_rates', FeeRate::query()->effectiveOn($today)->count(), '/fees/rates', false, 'fees.view'],
            ['calendar', $holidays + ($offDays !== null ? 1 : 0), '/calendar', false, 'calendar.view'],
            ['discounts', DiscountScheme::query()->where('is_active', true)->count(), '/fees/discounts', true, 'fees.view'],
            ['late_fee', LateFeeRule::query()->count(), '/fees/types', true, 'fees.view'],
        ];

        return array_map(fn ($r) => ['key' => $r[0], 'done' => $r[1] > 0, 'count' => $r[1], 'href' => $r[2], 'optional' => $r[3], 'permission' => $r[4]], $rows);
    }
}
