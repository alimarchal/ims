<?php

namespace App\Services\Catalog;

use App\Events\Calendar\CalendarChanged;
use App\Exceptions\RuleViolation;
use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Database\Seeders\HolidaySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Holiday and weekly-off changes. Every change fires CalendarChanged(fromDate) after commit so billing can shift not-started
 * course runs and unpaid invoices. branch_id NULL = every branch of the company.
 */
class HolidayService
{
    public function __construct(private readonly AuditLogger $audit, private readonly CurrentTenant $tenant) {}

    /** @param array{date:string,name:string,name_ur?:?string,kind:string,is_closed?:bool,branch_id?:?string} $data */
    public function create(array $data): Holiday
    {
        $this->assertFreeDay($data['date'], $data['branch_id'] ?? null);

        return DB::transaction(function () use ($data) {
            $holiday = new Holiday;
            $holiday->fill($data + ['is_closed' => true])->save();
            $this->audit->log('holiday.created', $holiday, $holiday->only(['date', 'name', 'kind', 'branch_id', 'is_closed']));
            $this->changed($holiday->date->toDateString(), $holiday->branch_id);

            return $holiday;
        });
    }

    public function update(Holiday $holiday, array $data): Holiday
    {
        $oldDate = $holiday->date->toDateString();
        if ($data['date'] !== $oldDate) {
            $this->assertFreeDay($data['date'], $holiday->branch_id, $holiday->getKey());
        }

        return DB::transaction(function () use ($holiday, $data, $oldDate) {
            $before = $holiday->only(['date', 'name', 'kind', 'is_closed']);
            // the scope (all branches / one branch) is part of the identity: it is not editable, delete and add instead
            $holiday->fill(collect($data)->except('branch_id')->all())->save();
            $this->audit->log('holiday.updated', $holiday, ['old' => $before, 'new' => $holiday->only(['date', 'name', 'kind', 'is_closed'])]);
            $this->changed(min($oldDate, $holiday->date->toDateString()), $holiday->branch_id);

            return $holiday;
        });
    }

    public function delete(Holiday $holiday): void
    {
        DB::transaction(function () use ($holiday) {
            $holiday->delete();
            $this->audit->log('holiday.deleted', $holiday, $holiday->only(['date', 'name', 'kind', 'branch_id']));
            $this->changed($holiday->date->toDateString(), $holiday->branch_id);
        });
    }

    /**
     * Weekly off days (PHP weekday numbers 0 = Sunday .. 6 = Saturday). branchId null = company default.
     *
     * @param  list<int>  $days
     */
    public function setWeeklyOff(array $days, ?string $branchId): void
    {
        $days = array_values(array_unique(array_map('intval', $days)));
        sort($days);

        if ($days === [] ) {
            Setting::put('calendar.weekly_off_days', [], branchId: $branchId);
        } else {
            Setting::put('calendar.weekly_off_days', $days, branchId: $branchId);
        }

        $this->audit->log('calendar.weekly_off_changed', null, ['days' => $days, 'branch_id' => $branchId]);
        $this->changed(today()->toDateString(), $branchId);
    }

    /**
     * Fixed public holidays of Pakistan plus religious ESTIMATES (moon sighting) for one year, from the same data as
     * HolidaySeeder. Existing days are never overwritten (a manual edit wins). Returns the number of days added.
     */
    public function loadPakistan(int $year, ?string $branchId): int
    {
        $companyId = $this->tenant->companyId() ?? throw new RuleViolation('no_company', __('No institute selected.'));

        $days = [];
        foreach (HolidaySeeder::PUBLIC as [$md, $name, $ur]) {
            $days["{$year}-{$md}"] = ['name' => $name, 'name_ur' => $ur, 'kind' => 'public'];
        }
        foreach (HolidaySeeder::RELIGIOUS as [$date, $name, $ur]) {
            if (! str_starts_with($date, (string) $year)) {
                continue;
            }
            if (isset($days[$date])) {
                $days[$date]['name'] .= ' / '.$name;
                $days[$date]['name_ur'] .= ' / '.$ur;

                continue;
            }
            $days[$date] = ['name' => $name, 'name_ur' => $ur, 'kind' => 'religious'];
        }

        $now = now();
        $rows = [];
        foreach ($days as $date => $d) {
            $rows[] = ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => $branchId, 'date' => $date,
                'name' => mb_substr($d['name'], 0, 120), 'name_ur' => mb_substr($d['name_ur'], 0, 120), 'kind' => $d['kind'],
                'is_closed' => true, 'created_at' => $now, 'updated_at' => $now];
        }

        return DB::transaction(function () use ($rows, $year, $branchId) {
            $added = $rows === [] ? 0 : DB::table('holidays')->insertOrIgnore($rows);
            $this->audit->log('holiday.pakistan_loaded', null, ['year' => $year, 'branch_id' => $branchId, 'added' => $added]);
            if ($added > 0) {
                $this->changed("{$year}-01-01", $branchId);
            }

            return $added;
        });
    }

    /** "Confirm" a moon-sighting estimate: drop the "(estimate)" marker (the date itself is edited separately when it moved). */
    public function confirm(Holiday $holiday): Holiday
    {
        $name = trim((string) preg_replace('/\s*\((estimate|estimated)\)/i', '', $holiday->name));
        $nameUr = $holiday->name_ur === null ? null : trim((string) preg_replace('/\s*\(متوقع\)/u', '', $holiday->name_ur));
        $holiday->forceFill(['name' => $name, 'name_ur' => $nameUr])->save();
        $this->audit->log('holiday.confirmed', $holiday, ['date' => $holiday->date->toDateString()]);

        return $holiday;
    }

    /** True while a religious day is still a moon-sighting estimate. */
    public static function isEstimate(Holiday $holiday): bool
    {
        return $holiday->kind->value === 'religious' && (bool) preg_match('/estimate|متوقع/iu', $holiday->name.' '.($holiday->name_ur ?? ''));
    }

    private function assertFreeDay(string $date, ?string $branchId, ?string $ignoreId = null): void
    {
        $exists = Holiday::query()->whereDate('date', $date)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();

        if ($exists) {
            throw ValidationException::withMessages(['date' => __('A holiday is already set on this date.')]);
        }
    }

    private function changed(string $fromDate, ?string $branchId): void
    {
        $companyId = $this->tenant->companyId();
        if ($companyId !== null) {
            CalendarChanged::dispatch(CarbonImmutable::parse($fromDate)->toDateString(), $companyId, $branchId);
        }
    }
}
