<?php

namespace App\Services\Catalog;

use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;

/**
 * Read-only price list as of a date: global fees, tuition per course (every pace that has its own price) and program charges,
 * plus the next scheduled change per line. One rate query for the date and one for the future (no per-line lookups).
 */
class PriceList
{
    /** @return array<string, mixed> */
    public function build(string $date, ?string $branchId): array
    {
        $book = RateBook::forDate($date, $branchId);
        $types = FeeType::query()->active()->get();
        $paces = PacePlan::query()->active()->get();
        $courses = Course::query()->active()->orderBy('name')->get();
        $programs = Program::query()->active()->with('programCourses:id,program_id,course_id,sequence')->orderBy('name')->get();

        $future = FeeRate::query()->where('effective_from', '>', $date)
            ->where(fn ($q) => $branchId === null ? $q->whereNull('branch_id') : $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->orderBy('effective_from')->get();
        $next = fn (FeeRate $now) => $future->first(fn (FeeRate $f) => RateKey::of($f) === RateKey::of($now));

        $tuition = $types->firstWhere('kind.value', 'tuition');

        $general = [];
        foreach ($types as $type) {
            if ($type->kind->value === 'fine') {
                continue;
            }
            $rate = $book->resolve($type->id, null, null, null);
            if ($rate === null || $rate->course_id !== null || $rate->program_id !== null) {
                continue;
            }
            $general[] = ['name' => $type->name, 'name_ur' => $type->name_ur, 'amount' => (string) $rate->amount, 'next' => $this->nextOf($next($rate))];
        }

        $courseRows = [];
        if ($tuition !== null) {
            foreach ($courses as $course) {
                $prices = [];
                foreach ($paces as $pace) {
                    $rate = $book->resolve($tuition->id, $course->id, null, $pace->id);
                    if ($rate !== null) {
                        $prices[$pace->id] = ['amount' => (string) $rate->amount, 'next' => $this->nextOf($next($rate))];
                    }
                }
                $courseRows[] = ['name' => $course->name, 'name_ur' => $course->name_ur, 'code' => $course->code, 'category' => $course->category?->value, 'hours' => $course->credit_hours, 'prices' => $prices];
            }
        }

        $programRows = [];
        foreach ($programs as $program) {
            $charges = [];
            foreach ($types as $type) {
                if (in_array($type->kind->value, ['tuition', 'fine'], true)) {
                    continue;
                }
                $rate = $book->resolve($type->id, null, $program->id, null);
                if ($rate !== null && $rate->program_id === $program->id) {
                    $charges[] = ['name' => $type->name, 'name_ur' => $type->name_ur, 'amount' => (string) $rate->amount];
                }
            }
            $perPace = [];
            if ($tuition !== null) {
                foreach ($paces as $pace) {
                    $sum = '0';
                    foreach ($program->programCourses as $pc) {
                        $rate = $book->resolve($tuition->id, $pc->course_id, $program->id, $pace->id);
                        $sum = Dec::add($sum, (string) ($rate?->amount ?? '0'));
                    }
                    $perPace[$pace->id] = $sum;
                }
            }
            $programRows[] = ['name' => $program->name, 'name_ur' => $program->name_ur, 'code' => $program->code, 'category' => $program->category?->value, 'kind' => $program->kind->value, 'courses' => $program->programCourses->count(),
                'duration_months' => $program->duration_months, 'charges' => $charges, 'tuition_total' => $perPace];
        }

        return [
            'date' => $date,
            'paces' => $paces->map(fn (PacePlan $p) => ['id' => $p->id, 'name' => $p->name, 'name_ur' => $p->name_ur, 'hours' => (string) $p->hours_per_day])->all(),
            'general' => $general,
            'courses' => $courseRows,
            'programs' => $programRows,
        ];
    }

    /** @return array{from:string, amount:string}|null */
    private function nextOf(?FeeRate $rate): ?array
    {
        return $rate === null ? null : ['from' => $rate->effective_from->toDateString(), 'amount' => (string) $rate->amount];
    }
}
