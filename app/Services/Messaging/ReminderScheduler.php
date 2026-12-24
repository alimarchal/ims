<?php

namespace App\Services\Messaging;

use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Messaging\ReminderRule;
use App\Models\Student\Student;
use App\Services\Reporting\ReminderPolicy;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns reminder rules into outbox rows. Idempotent: every row carries a dedupe key (event:subject:offset[:date]:channel) that the
 * database makes unique per company, so running this any number of times a day never duplicates a reminder.
 * Overdue / due reminders only for invoices that are issued/partial (fee_due also scheduled) with a balance and not void.
 */
final class ReminderScheduler
{
    public function __construct(private readonly Messenger $messenger, private readonly CurrentTenant $tenant) {}

    /** @return array{companies: int, queued: int} */
    public function run(?CarbonImmutable $today = null, ?string $onlyCompany = null): array
    {
        $companies = $this->tenant->withoutTenancy(fn () => DB::table('companies')->where('is_active', true)->whereNull('deleted_at')
            ->when($onlyCompany, fn ($q) => $q->where('id', $onlyCompany))->pluck('id')->all());
        $queued = 0;

        foreach ($companies as $companyId) {
            $queued += $this->forCompany((string) $companyId, $today);
        }

        return ['companies' => count($companies), 'queued' => $queued];
    }

    public function forCompany(string $companyId, ?CarbonImmutable $today = null): int
    {
        RuleDefaults::ensure($companyId);
        $tz = MessagingSettings::timezone($companyId);
        $today = ($today ?? CarbonImmutable::now($tz))->setTimezone($tz)->startOfDay();

        return $this->tenant->runAs($companyId, null, function () use ($today): int {
            $count = 0;
            $rules = ReminderRule::query()->where('is_active', true)->with('channels')->orderByRaw('branch_id IS NULL')->get();

            foreach ($rules as $rule) {
                $channels = $rule->channels->map(fn ($c) => $c->channel->value)->values()->all();

                if ($channels === []) {
                    continue;
                }

                $at = $today->setTimeFromTimeString(substr((string) $rule->getRawOriginal('send_time'), 0, 8))->setTimezone(config('app.timezone'));
                $at = $at->isPast() ? null : $at;
                $event = $rule->event->value;

                $count += match ($event) {
                    'fee_due' => $this->invoices($rule, $channels, $today, $at, ['scheduled', 'issued', 'partial'], 'fee_due_soon'),
                    'fee_overdue' => $this->invoices($rule, $channels, $today, $at, ['issued', 'partial'], 'fee_overdue'),
                    'class_start' => $this->classStart($rule, $channels, $today, $at),
                    'birthday' => $this->birthdays($rule, $channels, $today, $at),
                    default => 0, // payment_received is event driven (PaymentPosted listener)
                };
            }

            return $count;
        });
    }

    /** @param  list<string>  $channels @param  list<string>  $statuses */
    private function invoices(ReminderRule $rule, array $channels, CarbonImmutable $today, ?CarbonImmutable $at, array $statuses, string $fallbackKey): int
    {
        // offset is relative to the due date: fee_due -3 = three days BEFORE; fee_overdue 7 = seven days AFTER
        $due = $today->subDays($rule->offset_days);
        $key = $rule->template_key ?: $fallbackKey;
        $n = 0;

        $query = Invoice::query()->whereDate('due_date', $due->toDateString())->whereIn('status', $statuses)->where('balance', '>', 0)->whereNull('voided_at')
            ->when($rule->branch_id, fn ($q) => $q->where('branch_id', $rule->branch_id))
            ->whereHas('student', fn ($q) => $q->whereIn('status_id', $this->activeStatusIds()));
        // programme rules and per-student mute / channel limits (reporting module, docs/guides/reports.md)
        ReminderPolicy::programScope($query, $rule);
        ReminderPolicy::notMuted($query, 'invoices.student_id', $today);

        $query->with(['student', 'enrollment.program'])->orderBy('id')
            ->chunkById(200, function ($invoices) use ($rule, $channels, $at, $key, &$n): void {
                $limits = ReminderPolicy::channelLimits($invoices->pluck('student_id')->unique()->values()->all());
                foreach ($invoices as $inv) {
                    $use = ReminderPolicy::channelsFor($inv->student_id, $channels, $limits);
                    if ($use === []) {
                        continue;
                    }
                    $rows = $this->messenger->queue($key, $inv->student, [
                        'amount' => $this->money((float) $inv->total), 'balance' => $this->money((float) $inv->balance),
                        'due_date' => $inv->due_date->format('d-M-Y'), 'course' => $inv->enrollment?->program?->name ?? '',
                        '_dedupe' => "{$rule->event->value}:{$inv->id}:{$rule->offset_days}", '_automated' => true,
                        '_extra' => ['invoice_id' => $inv->id, 'rule_id' => $rule->id],
                    ], $use, null, $at);
                    $n += count(array_filter($rows, fn ($r) => $r->status->value === 'queued'));
                }
            });

        return $n;
    }

    /** @param  list<string>  $channels */
    private function classStart(ReminderRule $rule, array $channels, CarbonImmutable $today, ?CarbonImmutable $at): int
    {
        $start = $today->subDays($rule->offset_days)->toDateString();
        $n = 0;

        $query = EnrollmentItem::query()->where('starts_on', $start)->where('status', 'planned')
            ->whereHas('enrollment', fn ($q) => $q->where('status', 'active')->when($rule->branch_id, fn ($q) => $q->where('branch_id', $rule->branch_id)));
        ReminderPolicy::programScope($query, $rule);
        $query->whereHas('enrollment', fn ($q) => ReminderPolicy::notMuted($q, 'enrollments.student_id', $today));

        $query->with(['enrollment.student', 'course'])->orderBy('id')
            ->chunkById(200, function ($items) use ($rule, $channels, $at, &$n): void {
                foreach ($items as $item) {
                    $rows = $this->messenger->queue($rule->template_key ?: 'class_start', $item->enrollment->student, [
                        'course' => $item->course?->name ?? '', 'start_date' => $item->starts_on->format('d-M-Y'),
                        '_dedupe' => "class_start:{$item->id}:{$rule->offset_days}", '_automated' => true, '_extra' => ['enrollment_item_id' => $item->id],
                    ], $channels, null, $at);
                    $n += count(array_filter($rows, fn ($r) => $r->status->value === 'queued'));
                }
            });

        return $n;
    }

    /** @param  list<string>  $channels */
    private function birthdays(ReminderRule $rule, array $channels, CarbonImmutable $today, ?CarbonImmutable $at): int
    {
        $n = 0;

        $students = Student::query()->whereIn('status_id', $this->activeStatusIds())->whereNotNull('dob');
        ReminderPolicy::notMuted($students, 'students.id', $today);
        $students
            ->whereRaw('EXTRACT(month FROM dob) = ? AND EXTRACT(day FROM dob) = ?', [$today->month, $today->day])
            ->when($rule->branch_id, fn ($q) => $q->where('branch_id', $rule->branch_id))
            ->orderBy('id')->chunkById(200, function ($students) use ($rule, $channels, $today, $at, &$n): void {
                foreach ($students as $s) {
                    $rows = $this->messenger->queue($rule->template_key ?: 'birthday', $s, ['_dedupe' => "birthday:{$s->id}:{$today->year}", '_automated' => true], $channels, null, $at);
                    $n += count(array_filter($rows, fn ($r) => $r->status->value === 'queued'));
                }
            });

        return $n;
    }

    /** @return list<string> */
    private function activeStatusIds(): array
    {
        return DB::table('student_statuses')->where('company_id', $this->tenant->companyId())->where('code', 'active')->pluck('id')->all();
    }

    private function money(float $v): string
    {
        return 'Rs '.number_format($v);
    }
}
