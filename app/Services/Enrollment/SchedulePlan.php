<?php

namespace App\Services\Enrollment;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Result of ScheduleGenerator::preview(): the whole plan of an enrolment like a bank amortization schedule
 * (course runs with dates and seats, one row per fee event with due date, amount, discount and running balance). Nothing is
 * written. Money values are strings with 2 decimals.
 *
 * @phpstan-type Line array{fee_type_id: string, fee_kind: string, description: string, qty: int, unit_amount: string, discount_amount: string, amount: string, fee_rate_id: ?string, discount_scheme_id: ?string, manual_discount: bool, item_sequence: ?int}
 * @phpstan-type Inv array{key: string, kind: string, title: string, issue_date: string, due_date: string, item_sequence: ?int, lines: list<Line>, subtotal: string, discount: string, total: string, balance_after: string}
 */
final class SchedulePlan implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $program
     * @param  array<string, mixed>  $pace
     * @param  list<array<string, mixed>>  $items
     * @param  list<Inv>  $invoices
     * @param  list<array<string, mixed>>  $discounts
     * @param  list<array<string, mixed>>  $optionalFees
     * @param  array<string, mixed>|null  $suggestion
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly string $branchId,
        public readonly ?array $clash,
        public readonly array $program,
        public readonly array $pace,
        public readonly int $slotCount,
        public readonly string $enrolledOn,
        public readonly string $joiningDate,
        public readonly ?string $priceLockedAsOf,
        public readonly array $items,
        public readonly array $invoices,
        public readonly array $discounts,
        public readonly array $optionalFees,
        public readonly string $gross,
        public readonly string $discount,
        public readonly string $net,
        public readonly bool $full,
        public readonly ?array $suggestion,
        public readonly array $warnings = [],
    ) {}

    public function endsOn(): ?string
    {
        return $this->items === [] ? null : $this->items[array_key_last($this->items)]['ends_on'];
    }

    public function toArray(): array
    {
        return [
            'program' => $this->program,
            'pace' => $this->pace,
            'slot_count' => $this->slotCount,
            'enrolled_on' => $this->enrolledOn,
            'joining_date' => $this->joiningDate,
            'ends_on' => $this->endsOn(),
            'price_locked_as_of' => $this->priceLockedAsOf,
            'items' => $this->items,
            'invoices' => $this->invoices,
            'discounts' => $this->discounts,
            'optional_fees' => $this->optionalFees,
            'totals' => ['gross' => $this->gross, 'discount' => $this->discount, 'net' => $this->net],
            'full' => $this->full,
            'suggestion' => $this->suggestion,
            'warnings' => $this->warnings,
            'clash' => $this->clash,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
