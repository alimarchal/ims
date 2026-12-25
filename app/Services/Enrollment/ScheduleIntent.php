<?php

namespace App\Services\Enrollment;

use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out the intended dates (enrollment_items.planned_from + length, invoices.due_anchor / due_offset) of schedules that were stored
 * without them: rows from before the columns existed, and the demo data. Reads the stored dates with today's calendar.
 */
final class ScheduleIntent
{
    private const OPEN = ['active', 'frozen', 'inactive'];

    /** @var array<string, array<string, list<string|null>>> company => closed date => branches (null = every branch) */
    private array $holidays = [];

    /** @var array<string, array<string, list<string>>> company => branch ('' = every branch) => weekly off days, 0 = Sunday */
    private array $offDays = [];

    private function __construct(private readonly ?string $companyId) {}

    public static function fill(?string $companyId = null): void
    {
        DB::transaction(function () use ($companyId) {
            $self = new self($companyId);
            $self->readCalendar();
            $self->fillRuns();
            $self->fillInvoices();
        });
    }

    private function readCalendar(): void
    {
        foreach ($this->ofCompany('holidays')->where('is_closed', true)->get(['company_id', 'branch_id', 'date']) as $h) {
            $this->holidays[$h->company_id][$h->date][] = $h->branch_id;
        }
        foreach ($this->ofCompany('settings')->whereNotNull('company_id')->where('key', 'calendar.weekly_off_days')->get(['company_id', 'branch_id', 'value']) as $s) {
            $this->offDays[$s->company_id][$s->branch_id ?? ''] = array_map(strval(...), (array) json_decode($s->value, true));
        }
    }

    /** A run in weeks / months keeps that length when its end agrees with it; every other run has its number of working days. */
    private function fillRuns(): void
    {
        $runs = $this->ofCompany('enrollment_items as i', 'e.company_id')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')->join('programs as p', 'p.id', '=', 'e.program_id')
            ->join('courses as k', 'k.id', '=', 'i.course_id')
            ->leftJoin('program_courses as pc', fn ($j) => $j->on('pc.program_id', '=', 'e.program_id')->on('pc.course_id', '=', 'i.course_id'))
            ->whereIn('e.status', self::OPEN)->orderBy('i.enrollment_id')->orderBy('i.sequence')
            ->get(['i.id', 'i.enrollment_id', 'i.starts_on', 'i.ends_on', 'i.status', 'i.length_value', 'e.company_id', 'e.branch_id', 'e.joining_date', 'p.course_mode',
                'k.duration_value', 'k.duration_unit', 'pc.duration_value as own_value', 'pc.duration_unit as own_unit']);

        $rows = [];
        $enrollment = $before = null; // $before = the last day of the courses before this one
        foreach ($runs as $r) {
            if ($r->enrollment_id !== $enrollment) {
                [$enrollment, $before] = [$r->enrollment_id, null];
            }
            if ($r->length_value === null && in_array($r->status, ['planned', 'running', 'paused'], true)) {
                $rows[] = ['id' => $r->id] + $this->length($r) + ['planned_from' => $this->plannedFrom($r, $before)];
            }
            $before = max($before ?? '', $r->ends_on);
        }
        Sql::updateRows('enrollment_items', ['length_value' => 'smallint', 'length_unit' => 'varchar', 'planned_from' => 'date'], $rows);
    }

    /** @return array{length_value: int, length_unit: string} */
    private function length(object $r): array
    {
        [$value, $unit] = $r->own_value === null ? [(int) $r->duration_value, $r->duration_unit] : [(int) $r->own_value, $r->own_unit];
        if ($value > 0 && in_array($unit, ['weeks', 'months'], true)) {
            $start = CarbonImmutable::parse($r->starts_on);
            $end = self::shift(($unit === 'weeks' ? $start->addWeeks($value) : $start->addMonthsNoOverflow($value))->toDateString(), -1);
            if ($r->ends_on <= $end && $this->openDays($r, self::shift($r->ends_on, 1), $end) === 0) {
                return ['length_value' => $value, 'length_unit' => $unit];
            }
        }

        return ['length_value' => max(1, $this->openDays($r, $r->starts_on, $r->ends_on)), 'length_unit' => 'days'];
    }

    /** Null = right after the course before it. */
    private function plannedFrom(object $r, ?string $before): ?string
    {
        $parallel = $r->course_mode === 'parallel';
        $dayBefore = self::shift($r->starts_on, -1);
        if ($before !== null && $before < $r->starts_on && ! $parallel && $this->openDays($r, self::shift($before, 1), $dayBefore) === 0) {
            return null;
        }
        $first = $before === null || $parallel;

        return $first && $r->joining_date < $r->starts_on && $this->openDays($r, $r->joining_date, $dayBefore) === 0 ? $r->joining_date : $r->starts_on;
    }

    /** An unpaid invoice that is due up to a month after its course starts (or, for closing fees, after the last one ends) follows it. */
    private function fillInvoices(): void
    {
        $open = fn (): Builder => $this->ofCompany('invoices as v', 'e.company_id')->join('enrollments as e', 'e.id', '=', 'v.enrollment_id')
            ->whereIn('v.status', ['scheduled', 'issued', 'partial'])->whereIn('e.status', self::OPEN)->whereNull('v.due_anchor');

        // the last row of a key wins: the first course of an invoice, the last one of an enrolment
        $starts = $open()->join('invoice_lines as l', 'l.invoice_id', '=', 'v.id')->join('enrollment_items as i', 'i.id', '=', 'l.enrollment_item_id')
            ->orderByDesc('i.sequence')->pluck('i.starts_on', 'v.id');
        $closing = $open()->join('invoice_lines as l', 'l.invoice_id', '=', 'v.id')->join('fee_types as f', 'f.id', '=', 'l.fee_type_id')
            ->whereIn('f.kind', ['diploma', 'exam', 'other'])->pluck('v.enrollment_id', 'v.id');
        $ends = $closing->unique()->chunk(1000)->reduce(fn (Collection $all, Collection $ids) => $all->union(DB::table('enrollment_items')
            ->whereIn('enrollment_id', $ids)->orderBy('sequence')->pluck('ends_on', 'enrollment_id')), collect());

        $rows = [];
        foreach ($open()->get(['v.id', 'v.due_date', 'e.company_id', 'e.branch_id']) as $v) {
            $follows = $starts[$v->id] ?? (isset($closing[$v->id]) ? $ends[$closing[$v->id]] ?? null : null);
            $days = $follows === null ? null : (int) CarbonImmutable::parse($follows)->diffInDays(CarbonImmutable::parse($v->due_date));
            $near = $days !== null && $days >= 0 && $days <= 31;
            $rows[] = ['id' => $v->id, 'due_anchor' => $near ? null : $v->due_date, 'due_offset' => $this->isHoliday($v, $v->due_date) ? null : ($near ? $days : 0)];
        }
        Sql::updateRows('invoices', ['due_anchor' => 'date', 'due_offset' => 'smallint'], $rows);
    }

    private function ofCompany(string $table, string $column = 'company_id'): Builder
    {
        return DB::table($table)->when($this->companyId !== null, fn ($q) => $q->where($column, $this->companyId));
    }

    private function openDays(object $of, string $from, string $to): int
    {
        $off = $this->offDays[$of->company_id][$of->branch_id] ?? $this->offDays[$of->company_id][''] ?? ['0'];
        $open = 0;
        for ($day = $from; $day <= $to; $day = self::shift($day, 1)) {
            $open += in_array(gmdate('w', strtotime($day.' UTC')), $off, true) || $this->isHoliday($of, $day) ? 0 : 1;
        }

        return $open;
    }

    private function isHoliday(object $of, string $day): bool
    {
        $branches = $this->holidays[$of->company_id][$day] ?? [];

        return in_array(null, $branches, true) || in_array($of->branch_id, $branches, true);
    }

    private static function shift(string $day, int $days): string
    {
        return gmdate('Y-m-d', strtotime($day.' UTC') + $days * 86400);
    }
}
