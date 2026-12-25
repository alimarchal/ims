<?php

namespace App\Models\Academic;

use App\Enums\DurationUnit;
use App\Enums\EnrollmentItemStatus;
use App\Models\Billing\InvoiceLine;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use App\Services\Calendar\WorkingCalendar;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One course run of an enrolment: room + daily hours, teacher, dates. The hours are exactly slot_ids
 * (slot_id = the first, slot_count = their number): always read them through App\Services\Enrollment\ItemSlots.
 *
 * Table `enrollment_items`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class EnrollmentItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'enrollment_items';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'enrollment_id',
        'course_id',
        'sequence',
        'room_id',
        'slot_id',
        'slot_count',
        'slot_ids',
        'teacher_id',
        'starts_on',
        'ends_on',
        'planned_from',
        'length_value',
        'length_unit',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'slot_count' => 'integer',
            'slot_ids' => 'array',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'planned_from' => 'immutable_date',
            'length_value' => 'integer',
            'length_unit' => DurationUnit::class,
            'status' => EnrollmentItemStatus::class,
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class, 'slot_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** Co-teachers (the lead is teacher_id). */
    public function coTeachers(): HasMany
    {
        return $this->hasMany(EnrollmentItemTeacher::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(EnrollmentMark::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** Last class day when the run starts on $start: the length agreed at enrolment, else what the course says today. */
    public function lastDay(PacePlan $pace, WorkingCalendar $calendar, CarbonImmutable $start, ?Course $course = null): CarbonImmutable
    {
        return $this->length_value !== null
            ? Course::endAfter($calendar, $start, $this->length_value, $this->length_unit)
            : ($course ?? $this->course)->runEnd($pace, $calendar, $start);
    }

    /** Items that hold a seat (planned or running). */
    public function scopeOccupying(Builder $query): Builder
    {
        return $query->whereIn('status', [EnrollmentItemStatus::Planned->value, EnrollmentItemStatus::Running->value]);
    }

    /** Overlapping [from, to] (inclusive) - matches the GiST capacity index. */
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query->whereRaw(Sql::pick("daterange(starts_on, ends_on, '[]') && daterange(?::date, ?::date, '[]')", 'ends_on >= ? AND starts_on <= ?'), [$from, $to]);
    }
}
