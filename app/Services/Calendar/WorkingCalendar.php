<?php

namespace App\Services\Calendar;

use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use LogicException;

/**
 * Working days of one branch: not a weekly off day (setting `calendar.weekly_off_days`, PHP weekday numbers 0 = Sunday,
 * branch value overrides company, default [0]) and not a CLOSED holiday of the company (branch_id NULL) or of the branch.
 * New weekly off days count from the day they were set: days before it keep the rule of that time (setting `calendar.weekly_off_history`,
 * written by HolidayService::changeWeeklyOff), so classes already held stay counted.
 * Holidays are loaded once per calendar year (one indexed query) and kept in memory.
 *
 *     $cal = WorkingCalendar::for($companyId, $branchId);
 *     $cal->isWorkingDay('2027-02-05');      // false (Kashmir Day)
 *     $cal->nextWorkingDay('2027-02-04');    // 2027-02-06 (first working day AFTER the date)
 *     $cal->firstWorkingDayFrom('2027-02-05'); // the date itself when it is a working day, else the next one
 *     $cal->addWorkingDays('2027-02-01', 25); // 25 working days after (negative goes back)
 *     $cal->runEnd($start, 26);               // last day of a 26-working-day course run starting on $start
 */
final class WorkingCalendar
{
    private const MAX_SCAN_DAYS = 3660;

    /** @var array<int, array<string, true>> year => [Y-m-d => true] */
    private array $closedDays = [];

    /** @var array<int, true> */
    private array $offDays;

    /** @var list<array{0: string, 1: list<int>}> earlier rules, oldest first: [valid before this day, off days] */
    private array $earlier;

    /** @param list<int>|null $weeklyOffDays override the setting (tests, previews) */
    public function __construct(private readonly string $companyId, private readonly ?string $branchId = null, ?array $weeklyOffDays = null)
    {
        $days = $weeklyOffDays ?? (array) Setting::lookup('calendar.weekly_off_days', [0], $companyId, $branchId);
        $this->offDays = [];
        $this->earlier = $weeklyOffDays !== null ? [] : self::history($companyId, $branchId);

        foreach ($days as $day) {
            $day = (int) $day;
            if ($day < 0 || $day > 6) {
                throw new InvalidArgumentException("Weekly off day must be 0..6 (0 = Sunday), got {$day}.");
            }
            $this->offDays[$day] = true;
        }

        if (count($this->offDays) === 7) {
            throw new LogicException('Every weekday is an off day: no working day exists.');
        }
    }

    public static function for(string $companyId, ?string $branchId = null): self
    {
        return new self($companyId, $branchId);
    }

    /** Calendar of the current tenant company and branch. */
    public static function current(): self
    {
        $tenant = app(CurrentTenant::class);

        return new self($tenant->companyId() ?? throw new LogicException('No company in context for WorkingCalendar.'), $tenant->branchId());
    }

    /** @return list<int> */
    public function weeklyOffDays(): array
    {
        return array_keys($this->offDays);
    }

    public function isWeeklyOff(CarbonInterface|string $date): bool
    {
        $day = self::day($date);
        foreach ($this->earlier as [$before, $days]) {
            if ($day->toDateString() < $before) {
                return in_array($day->dayOfWeek, $days, true);
            }
        }

        return isset($this->offDays[$day->dayOfWeek]);
    }

    /** @return list<array{0: string, 1: list<int>}> kept per branch in one company-wide setting ('' = the institute itself) */
    public static function history(string $companyId, ?string $branchId): array
    {
        return ((array) (Setting::allFor($companyId)['calendar.weekly_off_history'] ?? []))[$branchId ?? ''] ?? [];
    }

    public function isHoliday(CarbonInterface|string $date): bool
    {
        $day = self::day($date);

        return isset($this->closedDaysOf($day->year)[$day->toDateString()]);
    }

    public function isWorkingDay(CarbonInterface|string $date): bool
    {
        return ! $this->isWeeklyOff($date) && ! $this->isHoliday($date);
    }

    /** First working day strictly after $date. */
    public function nextWorkingDay(CarbonInterface|string $date): CarbonImmutable
    {
        return $this->scan(self::day($date)->addDay(), 1);
    }

    /** $date itself when it is a working day, otherwise the next working day (holidays shift forward). */
    public function firstWorkingDayFrom(CarbonInterface|string $date): CarbonImmutable
    {
        return $this->scan(self::day($date), 1);
    }

    /** Last working day strictly before $date. */
    public function previousWorkingDay(CarbonInterface|string $date): CarbonImmutable
    {
        return $this->scan(self::day($date)->subDay(), -1);
    }

    /** Move $days working days from $date ($date itself is not counted); negative moves back; 0 returns $date. */
    public function addWorkingDays(CarbonInterface|string $date, int $days): CarbonImmutable
    {
        $day = self::day($date);
        $step = $days < 0 ? -1 : 1;

        for ($left = abs($days); $left > 0; $left--) {
            $day = $this->scan($day->addDays($step), $step);
        }

        return $day;
    }

    /** Last day of a run of $workingDays working days that starts on the first working day on/after $start. */
    public function runEnd(CarbonInterface|string $start, int $workingDays): CarbonImmutable
    {
        if ($workingDays < 1) {
            throw new InvalidArgumentException('A run lasts at least one working day.');
        }

        return $this->addWorkingDays($this->firstWorkingDayFrom($start), $workingDays - 1);
    }

    /** Working days in [from, to], both inclusive (0 when to < from). */
    public function workingDaysBetween(CarbonInterface|string $from, CarbonInterface|string $to): int
    {
        $day = self::day($from);
        $end = self::day($to);
        $count = 0;

        for (; $day->lte($end); $day = $day->addDay()) {
            $count += $this->isWorkingDay($day) ? 1 : 0;
        }

        return $count;
    }

    /** Forget loaded holidays (after a holiday was added or moved in the same request). */
    public function flush(): void
    {
        $this->closedDays = [];
    }

    private function scan(CarbonImmutable $day, int $step): CarbonImmutable
    {
        for ($i = 0; $i < self::MAX_SCAN_DAYS; $i++, $day = $day->addDays($step)) {
            if ($this->isWorkingDay($day)) {
                return $day;
            }
        }

        throw new LogicException('No working day found within ten years: check holidays and weekly off days.');
    }

    /** @return array<string, true> */
    private function closedDaysOf(int $year): array
    {
        if (! isset($this->closedDays[$year])) {
            $dates = Holiday::withoutGlobalScopes()
                ->where('company_id', $this->companyId)
                ->forBranch($this->branchId)
                ->where('is_closed', true)
                ->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"])
                ->pluck('date');

            $this->closedDays[$year] = [];
            foreach ($dates as $date) {
                $this->closedDays[$year][CarbonImmutable::parse($date)->toDateString()] = true;
            }
        }

        return $this->closedDays[$year];
    }

    private static function day(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date instanceof CarbonInterface ? $date->toDateString() : $date)->startOfDay();
    }
}
