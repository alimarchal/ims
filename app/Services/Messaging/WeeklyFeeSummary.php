<?php

namespace App\Services\Messaging;

use App\Models\Platform\Setting;
use App\Services\Enrollment\ItemSlots;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Weekly fee-schedule summary e-mail (replaces the legacy hard-coded mail): unpaid invoice lines of active students whose course starts
 * in the next 7 days, grouped by teacher and time slot, with totals. Recipients/day/hour are company settings
 * (`messaging.weekly_summary` = {enabled, recipients[], weekday 0-6, hour 0-23}); one mail per recipient and ISO week.
 */
final class WeeklyFeeSummary
{
    public function __construct(private readonly Messenger $messenger, private readonly CurrentTenant $tenant) {}

    /** @return array{groups: list<array{teacher: string, slot: string, lines: list<array<string, mixed>>, total: float}>, total: float, count: int} */
    public function build(string $companyId, CarbonImmutable $from, ?string $branchId = null): array
    {
        $rows = $this->tenant->runAs($companyId, null, fn () => DB::table('enrollment_items as ei')->forCompany($companyId)
            ->join('enrollments as e', fn ($j) => $j->on('e.id', '=', 'ei.enrollment_id')->where('e.status', 'active'))
            ->join('students as s', fn ($j) => $j->on('s.id', '=', 'e.student_id')->whereNull('s.deleted_at'))
            ->join('student_statuses as st', fn ($j) => $j->on('st.id', '=', 's.status_id')->where('st.code', 'active'))
            ->join('invoice_lines as il', 'il.enrollment_item_id', '=', 'ei.id')
            ->join('invoices as i', fn ($j) => $j->on('i.id', '=', 'il.invoice_id')->whereIn('i.status', ['scheduled', 'issued', 'partial'])->whereNull('i.voided_at')->where('i.balance', '>', 0))
            ->leftJoin('users as u', 'u.id', '=', 'ei.teacher_id')
            ->leftJoin('time_slots as ts', 'ts.id', '=', 'ei.slot_id')
            ->leftJoin('courses as c', 'c.id', '=', 'ei.course_id')
            ->where('ei.status', 'planned')->whereBetween('ei.starts_on', [$from->toDateString(), $from->addDays(7)->toDateString()])
            ->when($branchId, fn ($q) => $q->where('e.branch_id', $branchId))
            ->orderByRaw(Sql::order('u.name'))->orderByRaw(Sql::order('ts.starts_at'))->orderBy('ei.starts_on')->orderBy('s.first_name')
            ->get(['u.name as teacher', 'e.branch_id', 'ei.slot_id', 'ei.slot_count', 'ei.slot_ids', 'ei.starts_on', 'c.name as course', 's.first_name', 's.last_name', 's.admission_no', 'il.description', 'il.amount', 'i.number as invoice_no', 'i.due_date']));

        $groups = [];
        $total = 0.0;
        $hours = app(ItemSlots::class);

        foreach ($rows as $r) {
            $r->slot = $hours->label($r->branch_id, $r);
            $k = ($r->teacher ?? '-').'|'.($r->slot ?? '-');
            $groups[$k] ??= ['teacher' => $r->teacher ?? '-', 'slot' => $r->slot ?? '-', 'lines' => [], 'total' => 0.0];
            $groups[$k]['lines'][] = ['student' => trim($r->first_name.' '.$r->last_name), 'admission_no' => $r->admission_no, 'course' => $r->course, 'starts_on' => (string) $r->starts_on,
                'description' => $r->description, 'amount' => (float) $r->amount, 'invoice_no' => $r->invoice_no, 'due_date' => $r->due_date];
            $groups[$k]['total'] += (float) $r->amount;
            $total += (float) $r->amount;
        }

        return ['groups' => array_values($groups), 'total' => $total, 'count' => $rows->count()];
    }

    /** Plain-text mail body. */
    public function render(array $summary, CarbonImmutable $from): string
    {
        $t = "Fee schedule: unpaid lines for courses starting {$from->format('d-M-Y')} to {$from->addDays(7)->format('d-M-Y')}\n";

        if ($summary['count'] === 0) {
            return $t."\nNothing unpaid. All students starting this week are settled.\n";
        }

        foreach ($summary['groups'] as $g) {
            $t .= "\n== Teacher: {$g['teacher']}  |  Slot: {$g['slot']} ==\n";
            foreach ($g['lines'] as $l) {
                $t .= sprintf("  %s  %-28s %-22s Rs %s  (%s, due %s)\n", $l['starts_on'], mb_substr($l['student'], 0, 28), mb_substr((string) $l['course'], 0, 22), number_format($l['amount']), $l['invoice_no'] ?? 'draft', $l['due_date'] ?? '-');
            }
            $t .= '  Subtotal: Rs '.number_format($g['total'])."\n";
        }

        return $t."\nGRAND TOTAL: Rs ".number_format($summary['total'])." ({$summary['count']} lines)\n";
    }

    /** Queue the mail for every enabled company whose configured weekday/hour is now. @return int mails queued */
    public function run(?CarbonImmutable $now = null, bool $force = false, ?string $onlyCompany = null): int
    {
        $companies = $this->tenant->withoutTenancy(fn () => DB::table('companies')->where('is_active', true)->whereNull('deleted_at')
            ->when($onlyCompany, fn ($q) => $q->where('id', $onlyCompany))->pluck('id')->all());
        $queued = 0;

        foreach ($companies as $companyId) {
            $cfg = (array) (Setting::allFor((string) $companyId, null)['messaging.weekly_summary'] ?? []);
            $recipients = array_values(array_filter((array) ($cfg['recipients'] ?? []), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

            if (! ($cfg['enabled'] ?? false) || $recipients === []) {
                continue;
            }

            $local = ($now ?? CarbonImmutable::now())->setTimezone(MessagingSettings::timezone((string) $companyId));

            if (! $force && ($local->dayOfWeek !== (int) ($cfg['weekday'] ?? 1) || $local->hour !== (int) ($cfg['hour'] ?? 8))) {
                continue;
            }

            $from = $local->startOfDay();
            $body = $this->render($this->build((string) $companyId, $from), $from);

            foreach ($recipients as $to) {
                $row = $this->messenger->queueRaw((string) $companyId, null, 'email', $to, 'Weekly fee schedule - '.$from->format('d-M-Y'), $body,
                    ['locale' => 'en', 'automated' => false], 'weekly_summary:'.$from->isoFormat('GGGG-WW').':'.$to, null, 'weekly_summary');
                $queued += $row ? 1 : 0;
            }
        }

        return $queued;
    }
}
