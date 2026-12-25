<?php

namespace App\Models\Academic;

use App\Enums\CourseCategory;
use App\Enums\DurationUnit;
use App\Enums\RoomKind;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Fee\FeeRate;
use App\Services\Calendar\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A single subject (credit_hours = contact hours of one run).
 *
 * Table `courses`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Course extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'courses';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'credit_hours',
        'category',
        'duration_value',
        'duration_unit',
        'hours_per_day',
        'room_kind',
        'nvqf_level',
        'software_version',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_hours' => 'integer',
            'category' => CourseCategory::class,
            'duration_value' => 'integer',
            'duration_unit' => DurationUnit::class,
            'hours_per_day' => 'decimal:1',
            'room_kind' => RoomKind::class,
            'is_active' => 'boolean',
        ];
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'program_courses')->using(ProgramCourse::class)
            ->withPivot(['id', 'company_id', 'sequence'])->withTimestamps();
    }

    public function feeRates(): HasMany
    {
        return $this->hasMany(FeeRate::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function defaultTeachers(): HasMany
    {
        return $this->hasMany(CourseTeacher::class)->orderBy('sort');
    }

    public function hasFixedDuration(): bool
    {
        return $this->duration_value !== null && $this->duration_unit !== null;
    }

    /** Daily class hours of a run: the course's own fixed hours, else the pace's. */
    public function dailyHours(PacePlan $pace): float
    {
        return $this->hours_per_day !== null ? (float) $this->hours_per_day : (float) $pace->hours_per_day;
    }

    /**
     * Working days one run takes. Pace-driven courses: ceil(credit_hours / daily hours). Fixed-length courses in working days:
     * duration_value. (Weeks / months depend on the start date: use runEnd().)
     */
    public function runDays(PacePlan $pace): int
    {
        if ($this->hasFixedDuration() && $this->duration_unit === DurationUnit::Days) {
            return $this->duration_value;
        }

        return (int) ceil($this->credit_hours / $this->dailyHours($pace));
    }

    /**
     * Last class day of a run starting on $start (a working day). Fixed weeks/months: the last working day before
     * start + N weeks/months (calendar span, e.g. 1 month from 4 Jan ends on 3 Feb or the working day before it);
     * everything else: runDays() working days.
     */
    public function runEnd(PacePlan $pace, WorkingCalendar $calendar, CarbonImmutable $start): CarbonImmutable
    {
        return self::endAfter($calendar, $start, ...$this->runLength($pace));
    }

    /** Length of a run: [4, weeks], [1, months] or [26, days] (working days). @return array{0: int, 1: DurationUnit} */
    public function runLength(PacePlan $pace): array
    {
        return $this->hasFixedDuration() ? [$this->duration_value, $this->duration_unit] : [$this->runDays($pace), DurationUnit::Days];
    }

    public static function endAfter(WorkingCalendar $calendar, CarbonImmutable $start, int $length, DurationUnit $unit): CarbonImmutable
    {
        if ($unit === DurationUnit::Days) {
            return $calendar->runEnd($start, $length);
        }
        $limit = ($unit === DurationUnit::Weeks ? $start->addWeeks($length) : $start->addMonthsNoOverflow($length))->subDay();
        $end = $calendar->isWorkingDay($limit) ? $limit : $calendar->previousWorkingDay($limit);

        return $end->lt($start) ? $start : $end;
    }
}
