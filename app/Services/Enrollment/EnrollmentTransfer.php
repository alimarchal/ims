<?php

namespace App\Services\Enrollment;

use App\Enums\DiscountType;
use App\Enums\EnrollmentItemStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Billing\PaymentAllocation;
use App\Models\Student\Student;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PaymentService;
use App\Services\Lifecycle\LifecycleService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A student moved to another branch (StudentTransferred). Rule:
 *  - ISSUED invoices (and their receipts) stay with the branch that issued them (its books, its cash).
 *  - At the old branch every open enrolment becomes `transferred`; its not-started course runs are `skipped` and its not-yet-issued
 *    (scheduled) invoices are removed (any advance allocated to them goes back to the receipt as credit).
 *  - At the new branch a new enrolment continues with the remaining courses (same program, pace, price lock and discounts), from
 *    the later of today and the next planned start, WITHOUT a room/slot (the new branch assigns a seat) and without a second
 *    admission fee. Its fee schedule is priced with the new branch's rates; fees that were on the removed invoices are charged even
 *    when their fee type was switched off meanwhile. A fee billed before the move is not charged again.
 *  - The student's advance follows (PaymentService::moveCredit): it first settles what the old branch issued, the rest pays the new fees.
 */
class EnrollmentTransfer
{
    public function __construct(private readonly ScheduleGenerator $generator, private readonly LifecycleService $lifecycle, private readonly PaymentService $payments, private readonly CurrentTenant $tenant, private readonly AuditLogger $audit) {}

    /** @return list<string> ids of the new enrolments */
    public function handle(string $companyId, string $studentId, string $fromBranchId, string $toBranchId): array
    {
        if ($fromBranchId === $toBranchId) {
            return [];
        }

        // one transaction for both sides: if the new branch cannot take the enrolment, the old one is not closed either
        return DB::transaction(function () use ($companyId, $studentId, $fromBranchId, $toBranchId) {
            $created = $this->move($companyId, $studentId, $fromBranchId, $toBranchId);
            $this->payments->moveCredit($companyId, $studentId, $fromBranchId, $toBranchId, Auth::user());

            return $created;
        });
    }

    /** @return list<string> */
    private function move(string $companyId, string $studentId, string $fromBranchId, string $toBranchId): array
    {
        $carry = $this->tenant->runAs($companyId, $fromBranchId, fn () => DB::transaction(function () use ($studentId) {
            $carry = [];
            $enrollments = Enrollment::query()->where('student_id', $studentId)->open()->with(['discounts'])->lockForUpdate()->get();

            foreach ($enrollments as $e) {
                $was = $e->status;
                $planned = EnrollmentItem::query()->where('enrollment_id', $e->id)->whereIn('status', [EnrollmentItemStatus::Planned->value, EnrollmentItemStatus::Paused->value])
                    ->orderBy('sequence')->get();

                $scheduled = Invoice::query()->where('enrollment_id', $e->id)->where('status', InvoiceStatus::Scheduled->value)->lockForUpdate()->get();
                // certificate/diploma charges already issued here are not charged again at the new branch
                $closingPending = ! Invoice::query()->where('enrollment_id', $e->id)->whereNotIn('status', ['scheduled', 'void'])
                    ->whereIn('id', InvoiceLine::query()->select('invoice_lines.invoice_id')->join('fee_types', 'fee_types.id', '=', 'invoice_lines.fee_type_id')
                        ->whereIn('fee_types.kind', ['diploma', 'exam', 'other']))->exists();
                // nor is a course: its bill was issued here, or (no line at all) by the branch the student came from earlier
                $bills = InvoiceLine::query()->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')->whereIn('invoice_lines.enrollment_item_id', $planned->pluck('id'))
                    ->get(['invoice_lines.enrollment_item_id as item', 'invoices.status as state'])->groupBy('item');
                $billed = $planned->filter(fn ($i) => ! isset($bills[$i->id]) || $bills[$i->id]->whereNotIn('state', ['scheduled', 'void'])->isNotEmpty());
                // a "one invoice" programme billed elsewhere: its certificate was on that invoice too
                $closingPending = $closingPending && ! ($scheduled->isEmpty() && $billed->contains(fn ($i) => ! isset($bills[$i->id])));

                $manual = self::manualDiscount($e, $scheduled->pluck('id')->all());
                $pendingTypes = InvoiceLine::query()->whereIn('invoice_id', $scheduled->pluck('id'))->distinct()->pluck('fee_type_id')->all();

                foreach ($scheduled as $inv) {
                    PaymentAllocation::query()->where('invoice_id', $inv->id)->delete();
                    InvoiceLine::query()->where('invoice_id', $inv->id)->delete();   // lines first: the totals trigger must not touch a row being deleted
                    $inv->refresh()->delete();
                }

                EnrollmentItem::query()->whereIn('id', $planned->pluck('id'))->update(['status' => EnrollmentItemStatus::Skipped->value, 'updated_at' => now()]);
                $e->forceFill(['status' => EnrollmentStatus::Transferred->value])->save();
                $this->audit->log('enrollment.transferred_out', $e, ['skipped_runs' => $planned->count(), 'removed_scheduled_invoices' => $scheduled->count()]);

                if ($planned->isNotEmpty()) {
                    $carry[] = [
                        'was' => $was, 'return_on' => $e->expected_return_on?->toDateString(),
                        'program_id' => $e->program_id, 'pace_plan_id' => $e->pace_plan_id, 'teacher_id' => null,
                        'course_ids' => $planned->pluck('course_id')->all(), 'billed_course_ids' => $billed->pluck('course_id')->all(), 'first_start' => $planned->first()->starts_on->toDateString(),
                        'price_locked_as_of' => $e->price_locked_as_of?->toDateString(),
                        'discount_scheme_ids' => $e->discounts->pluck('discount_scheme_id')->filter()->values()->all(), 'manual_discount' => $manual, 'charge_closing' => $closingPending, 'fee_type_ids' => $pendingTypes,
                        'from_enrollment' => $e->id,
                    ];
                }
            }

            return $carry;
        }));

        $created = [];
        foreach ($carry as $c) {
            $created[] = $this->tenant->handOver($companyId, $toBranchId, function () use ($c, $studentId, $toBranchId) {
                $student = Student::allBranches()->findOrFail($studentId);
                $today = CarbonImmutable::today()->toDateString();
                $enrollment = $this->generator->create($student, [
                    'program_id' => $c['program_id'], 'pace_plan_id' => $c['pace_plan_id'], 'branch_id' => $toBranchId,
                    'joining_date' => max($today, $c['first_start']), 'enrolled_on' => $today, 'course_ids' => $c['course_ids'], 'billed_course_ids' => $c['billed_course_ids'],
                    'price_locked_as_of' => $c['price_locked_as_of'], 'discount_scheme_ids' => $c['discount_scheme_ids'], 'manual_discount' => $c['manual_discount'],
                    'charge_registration' => false, 'charge_closing' => $c['charge_closing'], 'skip_discount_checks' => true, 'carried_fee_type_ids' => $c['fee_type_ids'],
                    'leave_unissued' => $c['was'] !== EnrollmentStatus::Active,
                ]);
                if ($c['was'] !== EnrollmentStatus::Active) {   // frozen / inactive stays so: no invoice falls due until the student re-joins
                    $this->lifecycle->apply($enrollment, $c['was'] === EnrollmentStatus::Frozen ? 'freeze' : 'inactive',
                        ['reason' => __('Moved from another branch'), 'return_on' => $c['return_on']], Auth::user() ?? $enrollment->creator);
                }
                $this->audit->log('enrollment.transferred_in', $enrollment, ['from_enrollment' => $c['from_enrollment']]);

                return $enrollment->id;
            });
        }

        return $created;
    }

    /**
     * The manual discount for the rest of the programme. A percentage and an amount per course go on unchanged; of an amount "once
     * over the whole plan" only the part on the fees not yet issued moves along (the rest was already given at the old branch).
     *
     * @param  list<string>  $scheduledInvoiceIds
     * @return array{type: string, value: string, scope: string, note: ?string}|null
     */
    private static function manualDiscount(Enrollment $e, array $scheduledInvoiceIds): ?array
    {
        $d = $e->discounts->first(fn ($d) => $d->isManual());
        if ($d === null) {
            return null;
        }
        $value = $d->type === DiscountType::Flat && $d->manual_scope === 'plan'
            ? (string) InvoiceLine::query()->whereIn('invoice_id', $scheduledInvoiceIds)->where('enrollment_discount_id', $d->id)->sum('discount_amount')
            : (string) $d->value;

        return ['type' => $d->type->value, 'value' => $value, 'scope' => $d->manual_scope, 'note' => $d->note];
    }
}
