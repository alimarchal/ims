<?php

namespace App\Services\Certificates;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Certificate\CertificateIssue;
use App\Services\Certificates\Assessment\ResultCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may receive a certificate: an enrolment whose course runs are all finished (done or skipped, at least one done),
 * that is active or completed, has no valid certificate yet and satisfies the institute's rules
 * (fees cleared, passing result, marks present). Rules live in settings, not in code.
 */
final class EligibilityService
{
    public function __construct(private readonly CertificateSettings $settings) {}

    /** Enrolments that finished all their course runs and hold no valid certificate. @return Builder<Enrollment> */
    public function candidates(): Builder
    {
        return Enrollment::query()
            ->whereIn('enrollments.status', ['active', 'completed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('enrollment_items as i')->whereColumn('i.enrollment_id', 'enrollments.id')->where('i.status', 'done'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('enrollment_items as i')->whereColumn('i.enrollment_id', 'enrollments.id')->whereIn('i.status', ['planned', 'running']))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('certificate_issues as c')->whereColumn('c.enrollment_id', 'enrollments.id')->whereNull('c.revoked_at'));
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments  any enrolments (the batch is evaluated with a fixed number of queries)
     * @return array<string, array{ok: bool, reasons: list<array{code: string, amount?: float}>, result: array<string, mixed>}> keyed by enrolment id
     */
    public function evaluate(Collection $enrollments, bool $strict = true): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $ids = $enrollments->pluck('id')->all();
        $items = EnrollmentItem::query()->whereIn('enrollment_id', $ids)->with(['marks', 'course'])->orderBy('sequence')->get()->groupBy('enrollment_id');
        $fees = $this->outstanding($ids);
        $issued = CertificateIssue::query()->whereIn('enrollment_id', $ids)->whereNull('revoked_at')->pluck('enrollment_id')->flip();
        $calc = new ResultCalculator($this->settings);
        $out = [];

        foreach ($enrollments as $e) {
            $its = $items->get($e->id, collect());
            $result = $calc->program($its);
            $reasons = [];

            if (! in_array($e->status->value, ['active', 'completed'], true)) {
                $reasons[] = ['code' => 'status'];
            }

            if ($its->whereIn('status', [\App\Enums\EnrollmentItemStatus::Planned, \App\Enums\EnrollmentItemStatus::Running])->isNotEmpty() || $its->where('status', \App\Enums\EnrollmentItemStatus::Done)->isEmpty()) {
                $reasons[] = ['code' => 'not_finished'];
            }

            if ($issued->has($e->id)) {
                $reasons[] = ['code' => 'already_issued'];
            }

            if ($strict) {
                if ($this->settings->requireFeeClearance() && ($fees[$e->id] ?? 0) > 0) {
                    $reasons[] = ['code' => 'fees_due', 'amount' => (float) $fees[$e->id]];
                }

                if ($this->settings->requirePass() && $result['passed'] === false) {
                    $reasons[] = ['code' => 'failed'];
                }

                if ($this->settings->requireMarks() && ($result['missing'] > 0 || $result['graded'] === 0)) {
                    $reasons[] = ['code' => 'marks_missing'];
                }
            }

            $out[$e->id] = ['ok' => $reasons === [], 'reasons' => $reasons, 'result' => $result] + ['fees_due' => (float) ($fees[$e->id] ?? 0)];
        }

        return $out;
    }

    /** @throws RuleViolation */
    public function assertEligible(Enrollment $enrollment, bool $strict = true): array
    {
        $r = $this->evaluate(new Collection([$enrollment]), $strict)[$enrollment->id];

        if (! $r['ok']) {
            $first = $r['reasons'][0];

            throw new RuleViolation('cert_'.$first['code'], match ($first['code']) {
                'status' => __('Only active or completed enrolments can receive a certificate.'),
                'not_finished' => __('This student has not finished all course runs yet.'),
                'already_issued' => __('A valid certificate already exists for this enrolment.'),
                'fees_due' => __('Outstanding fees of :amount must be cleared first.', ['amount' => number_format($first['amount'] ?? 0)]),
                'failed' => __('The recorded result is below the pass mark.'),
                'marks_missing' => __('Marks are missing for one or more completed courses.'),
                default => __('Not eligible for a certificate.'),
            }, ['reasons' => $r['reasons']]);
        }

        return $r;
    }

    /** Unpaid money on issued (or due) invoices per enrolment, one query. @param list<string> $enrollmentIds @return array<string, float> */
    public function outstanding(array $enrollmentIds): array
    {
        if ($enrollmentIds === []) {
            return [];
        }

        return DB::table('invoices')->forCompany()
            ->whereIn('enrollment_id', $enrollmentIds)
            ->where('status', '<>', 'void')
            ->where('balance', '>', 0)
            ->where(fn ($q) => $q->where('status', '<>', 'scheduled')->orWhere('issue_date', '<=', now()->toDateString()))
            ->groupBy('enrollment_id')
            ->selectRaw('enrollment_id, sum(balance) as due')
            ->pluck('due', 'enrollment_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }
}
