<?php

namespace App\Services\Catalog;

use App\Events\Calendar\CalendarChanged;
use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Enrollment\CalendarMove;
use App\Services\Enrollment\CalendarReschedule;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\HolidaySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Holiday and weekly-off changes. Every change fires CalendarChanged(fromDate) in its own transaction so billing can move the course runs and
 * unpaid invoices (forward, or back when a closed day is opened again). branch_id NULL = every branch of the company.
 */
class HolidayService
{
    /** @var array{0: string, 1: ?string}|null while previewing: the change (first day, branch) that would be announced */
    private ?array $trial = null;

    public function __construct(private readonly AuditLogger $audit, private readonly CurrentTenant $tenant, private readonly CalendarReschedule $schedules) {}

    /**
     * What a change would do to the schedules: makes it, looks, and takes it back.
     *
     * @param  Closure(self): mixed  $change  e.g. fn ($s) => $s->delete($holiday)
     */
    public function preview(Closure $change): CalendarMove
    {
        $this->trial = ['', null];
        DB::beginTransaction();
        try {
            $change($this);

            return $this->trial[0] === '' ? new CalendarMove : $this->schedules->preview((string) $this->tenant->companyId(), $this->trial[1], $this->trial[0]);
        } finally {
            DB::rollBack();
            $this->trial = null;
        }
    }

    /** What the last change moved, in one line for the user; '' = nobody's dates. */
    public function result(): string
    {
        $move = $this->schedules->last;

        return $move === null || $move->isEmpty() ? '' : ' '.$move->message(true);
    }

    /** @param array{date:string,name:string,name_ur?:?string,kind:string,is_closed?:bool,branch_id?:?string} $data */
    public function create(array $data): Holiday
    {
        return $this->write(function () use ($data) {
            $this->assertFreeDay($data['date'], $data['branch_id'] ?? null);
            $holiday = new Holiday;
            $holiday->fill($data + ['is_closed' => true])->save();
            $this->audit->log('holiday.created', $holiday, $holiday->only(['date', 'name', 'kind', 'branch_id', 'is_closed']));
            if ($holiday->is_closed) {
                $this->changed($holiday->date->toDateString(), $holiday->branch_id, 'holiday: '.$holiday->name);
            }

            return $holiday;
        });
    }

    public function update(Holiday $holiday, array $data): Holiday
    {
        return $this->write(function () use ($holiday, $data) {
            $oldDate = $holiday->refresh()->date->toDateString();
            if ($data['date'] !== $oldDate) {
                $this->assertFreeDay($data['date'], $holiday->branch_id, $holiday->getKey());
            }
            $before = $holiday->only(['date', 'name', 'kind', 'is_closed']);
            // the scope (all branches / one branch) is part of the identity: it is not editable, delete and add instead
            $holiday->fill(collect($data)->except('branch_id')->all())->save();
            $this->audit->log('holiday.updated', $holiday, ['old' => $before, 'new' => $holiday->only(['date', 'name', 'kind', 'is_closed'])]);
            $other = $oldDate !== $holiday->date->toDateString() || $before['is_closed'] !== $holiday->is_closed;
            if ($other || $holiday->is_closed) { // the same day saved once more repeats a move that failed, without telling the teachers
                $this->changed(min($oldDate, $holiday->date->toDateString()), $holiday->branch_id, ($holiday->is_closed ? 'holiday: ' : 'open again: ').$holiday->name, $other);
            }

            return $holiday;
        });
    }

    public function delete(Holiday $holiday): void
    {
        $this->write(function () use ($holiday) {
            $holiday = Holiday::query()->find($holiday->getKey());
            if ($holiday === null) {
                return; // somebody else has just removed it
            }
            $holiday->delete();
            $this->audit->log('holiday.deleted', $holiday, $holiday->only(['date', 'name', 'kind', 'branch_id']));
            if ($holiday->is_closed) {
                $this->changed($holiday->date->toDateString(), $holiday->branch_id, 'open again: '.$holiday->name);
            }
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

        $this->changeWeeklyOff($branchId, fn () => Setting::put('calendar.weekly_off_days', $days, branchId: $branchId));
        $this->audit->log('calendar.weekly_off_changed', null, ['days' => $days, 'branch_id' => $branchId]);
    }

    /**
     * Runs $save and, when it stores other off days, announces the change. The new rule counts from today; the rule until now is kept for
     * the days before, else the classes already held on a day that is off from now on would be counted again.
     */
    public function changeWeeklyOff(?string $branchId, Closure $save): void
    {
        $this->write(function () use ($branchId, $save) {
            Setting::flush();
            $companyId = (string) $this->tenant->companyId();
            $today = today()->toDateString();
            $rule = fn (?string $id) => array_map('intval', (array) (Setting::allFor($companyId, $id)['calendar.weekly_off_days'] ?? [0]));
            $scopes = $branchId !== null ? [$branchId] : ['', ...Branch::query()->pluck('id')->all()];
            $old = array_map(fn ($id) => $rule($id ?: null), array_combine($scopes, $scopes));
            $begun = DB::table('enrollments')->forCompany($companyId)->distinct()->pluck('branch_id')->push('')->flip(); // the first setup has no past to keep
            $save();

            $old = array_filter($old, fn ($days, $id) => $days !== $rule($id ?: null), ARRAY_FILTER_USE_BOTH);
            if ($old === []) {
                return;
            }
            $history = (array) (Setting::allFor($companyId)['calendar.weekly_off_history'] ?? []);
            foreach (array_intersect_key($old, $begun->all()) as $id => $days) {
                $mine = $history[$id] ?? [];
                if ((end($mine)[0] ?? '') !== $today) {
                    $history[$id] = [...$mine, [$today, $days]];
                }
            }
            Setting::put('calendar.weekly_off_history', (object) $history);
            $this->changed($today, $branchId, 'weekly off days changed');
        });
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

        return $this->write(function () use ($rows, $year, $branchId) {
            $added = $rows === [] ? 0 : DB::table('holidays')->insertOrIgnore($rows);
            $this->audit->log('holiday.pakistan_loaded', null, ['year' => $year, 'branch_id' => $branchId, 'added' => $added]);
            if ($added > 0) {
                $this->changed("{$year}-01-01", $branchId, "holiday: {$year}");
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

    /**
     * One calendar change of the institute at a time: the second one sees the first. $change may run again after a deadlock, so it reads
     * what it changes afresh.
     */
    private function write(Closure $change): mixed
    {
        return DB::transaction(function () use ($change) {
            Sql::lock('calendar:'.$this->tenant->companyId());

            return $change();
        }, 3);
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

    private function changed(string $fromDate, ?string $branchId, string $reason, bool $announce = true): void
    {
        if ($this->trial !== null) {
            $this->trial = [$fromDate, $branchId];

            return;
        }
        $companyId = $this->tenant->companyId();
        if ($companyId !== null && ! $announce) {
            $this->schedules->apply($companyId, $branchId, $fromDate, $reason);
        } elseif ($companyId !== null) {
            CalendarChanged::dispatch(CarbonImmutable::parse($fromDate)->toDateString(), $companyId, $branchId, $reason);
        }
    }
}
