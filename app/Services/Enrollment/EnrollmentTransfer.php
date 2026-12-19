<?php

namespace App\Services\Enrollment;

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
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A student moved to another branch (StudentTransferred). Rule:
 *  - ISSUED invoices (and their receipts) stay with the branch that issued them (its books, its cash).
 *  - At the old branch every open enrolment becomes `transferred`; its not-started course runs are `skipped` and its not-yet-issued
 *    (scheduled) invoices are removed (any advance allocated to them goes back to the receipt as credit, refundable there).
 *  - At the new branch a new enrolment continues with the remaining courses (same program, pace, price lock and discounts), from
 *    the later of today and the next planned start, WITHOUT a room/slot (the new branch assigns a seat) and without a second
 *    admission fee. Its fee schedule is priced with the new branch's rates.
 */
class EnrollmentTransfer
{
    public function __construct(private readonly ScheduleGenerator $generator, private readonly CurrentTenant $tenant, private readonly AuditLogger $audit) {}

    /** @return list<string> ids of the new enrolments */
    public function handle(string $companyId, string $studentId, string $fromBranchId, string $toBranchId): array
    {
        if ($fromBranchId === $toBranchId) {
            return [];
        }

        // one transaction for both sides: if the new branch cannot take the enrolment, the old one is not closed either
        return DB::transaction(fn () => $this->move($companyId, $studentId, $fromBranchId, $toBranchId));
    }

    /** @return list<string> */
    private function move(string $companyId, string $studentId, string $fromBranchId, string $toBranchId): array
    {
        $carry = $this->tenant->runAs($companyId, $fromBranchId, fn () => DB::transaction(function () use ($studentId) {
            $carry = [];
            $enrollments = Enrollment::query()->where('student_id', $studentId)->open()->with(['discounts'])->lockForUpdate()->get();

            foreach ($enrollments as $e) {
                $planned = EnrollmentItem::query()->where('enrollment_id', $e->id)->whereIn('status', [EnrollmentItemStatus::Planned->value, EnrollmentItemStatus::Paused->value])
                    ->orderBy('sequence')->get();

                $scheduled = Invoice::query()->where('enrollment_id', $e->id)->where('status', InvoiceStatus::Scheduled->value)->lockForUpdate()->get();
                // certificate/diploma charges already issued here are not charged again at the new branch
                $closingPending = ! Invoice::query()->where('enrollment_id', $e->id)->whereNotIn('status', ['scheduled', 'void'])
                    ->whereIn('id', InvoiceLine::query()->select('invoice_lines.invoice_id')->join('fee_types', 'fee_types.id', '=', 'invoice_lines.fee_type_id')
                        ->whereIn('fee_types.kind', ['diploma', 'exam', 'other']))->exists();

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
                        'program_id' => $e->program_id, 'pace_plan_id' => $e->pace_plan_id, 'teacher_id' => null,
                        'course_ids' => $planned->pluck('course_id')->all(), 'first_start' => $planned->first()->starts_on->toDateString(),
                        'price_locked_as_of' => $e->price_locked_as_of?->toDateString(),
                        'discount_scheme_ids' => $e->discounts->pluck('discount_scheme_id')->all(), 'charge_closing' => $closingPending,
                        'from_enrollment' => $e->id,
                    ];
                }
            }

            return $carry;
        }));

        $created = [];
        foreach ($carry as $c) {
            $created[] = $this->tenant->runAs($companyId, $toBranchId, function () use ($c, $studentId, $toBranchId) {
                $student = Student::allBranches()->findOrFail($studentId);
                $today = CarbonImmutable::today()->toDateString();
                $enrollment = $this->generator->create($student, [
                    'program_id' => $c['program_id'], 'pace_plan_id' => $c['pace_plan_id'], 'branch_id' => $toBranchId,
                    'joining_date' => max($today, $c['first_start']), 'enrolled_on' => $today, 'course_ids' => $c['course_ids'],
                    'price_locked_as_of' => $c['price_locked_as_of'], 'discount_scheme_ids' => $c['discount_scheme_ids'],
                    'charge_registration' => false, 'charge_closing' => $c['charge_closing'], 'skip_discount_checks' => true,
                ]);
                $this->audit->log('enrollment.transferred_in', $enrollment, ['from_enrollment' => $c['from_enrollment']]);

                return $enrollment->id;
            });
        }

        return $created;
    }
}
