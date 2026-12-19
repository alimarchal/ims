<?php

namespace App\Services\Reporting;

use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Messaging\ReminderRule;
use App\Models\User;
use App\Services\Dashboard\DashboardScope;
use App\Services\Messaging\RuleDefaults;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The fee-reminder screen: the rules (institute / branch / programme), what the scheduler WILL send in the next days (computed from
 * the same rules + ReminderPolicy as ims:messages:schedule-reminders, nothing is written), what WAS sent, and muted students.
 */
final class ReminderPlan
{
    public const EVENTS = ['fee_due', 'fee_overdue', 'class_start'];

    public const MAX_PLANNED = 400;

    private DashboardScope $scope;

    public function __construct(private readonly User $user)
    {
        $this->scope = DashboardScope::forUser($user);
        RuleDefaults::ensure($this->scope->companyId);
    }

    /** @return list<array<string, mixed>> rules visible here: company-wide + the branches in scope */
    public function rules(): array
    {
        $branches = $this->branchIds();

        return ReminderRule::query()->whereIn('event', self::EVENTS)->with('channels')
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branches))
            ->orderByRaw('program_id IS NOT NULL, branch_id IS NOT NULL')->orderBy('event')->orderBy('offset_days')->get()
            ->map(fn (ReminderRule $r) => [
                'id' => $r->id, 'event' => $r->event->value, 'offset_days' => $r->offset_days, 'send_time' => substr((string) $r->getRawOriginal('send_time'), 0, 5),
                'is_active' => $r->is_active, 'branch_id' => $r->branch_id, 'program_id' => $r->getAttribute('program_id'),
                'channels' => $r->channels->map(fn ($c) => $c->channel->value)->values()->all(),
            ])->all();
    }

    /**
     * Reminders the scheduler will queue from today for $days days (fee rules only; class-start by the run's start date).
     *
     * @return list<array<string, mixed>>
     */
    public function planned(int $days = 14): array
    {
        $today = $this->scope->today;
        $until = $today->addDays($days);
        $out = [];
        $rules = ReminderRule::query()->whereIn('event', self::EVENTS)->where('is_active', true)->with('channels')
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $this->branchIds()))->get();
        $programs = DB::table('programs')->where('company_id', $this->scope->companyId)->pluck('name', 'id');

        foreach ($rules as $rule) {
            $channels = $rule->channels->map(fn ($c) => $c->channel->value)->values()->all();
            if ($channels === []) {
                continue;
            }
            $offset = (int) $rule->offset_days;
            $time = substr((string) $rule->getRawOriginal('send_time'), 0, 5);
            [$from, $to] = [$today->subDays($offset), $until->subDays($offset)];

            if ($rule->event->value === 'class_start') {
                $q = EnrollmentItem::query()->whereBetween('starts_on', [$from->toDateString(), $to->toDateString()])->where('status', 'planned')
                    ->whereHas('enrollment', fn ($e) => $e->where('status', 'active')->whereIn('branch_id', $rule->branch_id ? [$rule->branch_id] : $this->branchIds()));
                ReminderPolicy::programScope($q, $rule);
                $q->whereHas('enrollment', fn ($e) => ReminderPolicy::notMuted($e, 'enrollments.student_id', $today));
                foreach ($q->with(['enrollment.student:id,admission_no,first_name,last_name', 'enrollment:id,student_id,program_id', 'course:id,name'])->limit(self::MAX_PLANNED)->get() as $item) {
                    $s = $item->enrollment->student;
                    $out[] = $this->row($rule, $item->starts_on->toImmutable()->addDays($offset), $time, $channels, $s->id, $s->admission_no, trim($s->first_name.' '.$s->last_name),
                        $item->course?->name, null, null, $item->starts_on->toDateString(), $programs[$item->enrollment->program_id] ?? null);
                }

                continue;
            }

            $q = Invoice::query()->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
                ->whereIn('status', $rule->event->value === 'fee_due' ? ['scheduled', 'issued', 'partial'] : ['issued', 'partial'])
                ->where('balance', '>', 0)->whereNull('voided_at')->whereIn('branch_id', $rule->branch_id ? [$rule->branch_id] : $this->branchIds());
            ReminderPolicy::programScope($q, $rule);
            ReminderPolicy::notMuted($q, 'invoices.student_id', $today);
            foreach ($q->with(['student:id,admission_no,first_name,last_name', 'enrollment:id,program_id'])->limit(self::MAX_PLANNED)->get() as $inv) {
                $sendOn = $inv->due_date->toImmutable()->addDays($offset);
                if ($sendOn->lt($today)) {
                    continue;
                }
                $out[] = $this->row($rule, $sendOn, $time, $channels, $inv->student_id, $inv->student->admission_no, trim($inv->student->first_name.' '.$inv->student->last_name),
                    $inv->number, (string) $inv->balance, $inv->id, $inv->due_date->toDateString(), $programs[$inv->enrollment?->program_id] ?? null);
            }
        }

        $limits = ReminderPolicy::channelLimits(array_values(array_unique(array_column($out, 'student_id'))));
        $reach = [];
        foreach (['whatsapp', 'sms', 'email'] as $ch) {
            $reach[$ch] = $this->reachable(array_values(array_unique(array_column($out, 'student_id'))), $ch);
        }
        foreach ($out as &$r) {
            $r['channels'] = ReminderPolicy::channelsFor($r['student_id'], $r['channels'], $limits);
            $r['reachable'] = array_values(array_filter($r['channels'], fn ($ch) => isset($reach[$ch][$r['student_id']])));
        }
        unset($r);
        $out = array_values(array_filter($out, fn ($r) => $r['channels'] !== []));
        usort($out, fn ($a, $b) => [$a['send_on'], $a['time'], $a['student']] <=> [$b['send_on'], $b['time'], $b['student']]);

        return array_slice($out, 0, self::MAX_PLANNED);
    }

    /** Automatic fee / class reminders already queued or sent (last $days days). @return list<array<string, mixed>> */
    public function sent(int $days = 14): array
    {
        return DB::table('message_outbox as m')->where('m.company_id', $this->scope->companyId)
            ->where(fn ($q) => $q->whereNull('m.branch_id')->orWhereIn('m.branch_id', $this->branchIds()))
            ->whereIn('m.template_key', ['fee_due_soon', 'fee_overdue', 'class_start'])
            ->where('m.created_at', '>=', $this->scope->today->subDays($days)->startOfDay())
            ->leftJoin('students as s', fn ($j) => $j->on('s.id', '=', 'm.related_id')->where('m.related_type', 'student'))
            ->orderByDesc('m.created_at')->limit(300)
            ->get(['m.id', 'm.channel', 'm.to_address', 'm.status', 'm.error', 'm.template_key', 'm.scheduled_at', 'm.sent_at', 'm.created_at',
                's.id as student_id', 's.admission_no', DB::raw("trim(coalesce(s.first_name, '') || ' ' || coalesce(s.last_name, '')) as student")])
            ->map(fn ($r) => (array) $r)->all();
    }

    /** @return list<array<string, mixed>> students with their own reminder settings */
    public function students(): array
    {
        return DB::table('student_reminder_settings as r')->where('r.company_id', $this->scope->companyId)->whereIn('r.branch_id', $this->branchIds())
            ->join('students as s', 's.id', '=', 'r.student_id')->orderBy('s.first_name')->limit(300)
            ->get(['s.id as student_id', 's.admission_no', DB::raw("trim(s.first_name || ' ' || coalesce(s.last_name, '')) as student"), 'r.muted', 'r.muted_until', 'r.channels', 'r.note'])
            ->map(fn ($r) => array_merge((array) $r, ['channels' => $r->channels ? explode(',', $r->channels) : null]))->all();
    }

    /** @return list<string> */
    public function branchIds(): array
    {
        return $this->scope->branchId !== null ? [$this->scope->branchId] : $this->scope->branchIds;
    }

    /** @param list<string> $channels @return array<string, mixed> */
    private function row(ReminderRule $rule, CarbonImmutable $sendOn, string $time, array $channels, string $studentId, ?string $adm, string $name, ?string $what, ?string $balance, ?string $invoiceId, string $due, ?string $program): array
    {
        return ['send_on' => $sendOn->toDateString(), 'time' => $time, 'event' => $rule->event->value, 'offset_days' => (int) $rule->offset_days, 'rule_id' => $rule->id,
            'student_id' => $studentId, 'admission_no' => $adm, 'student' => $name, 'what' => $what, 'balance' => $balance, 'invoice_id' => $invoiceId,
            'due_date' => $due, 'program' => $program, 'channels' => $channels];
    }

    /** @param list<string> $studentIds @return array<string, true> */
    private function reachable(array $studentIds, string $channel): array
    {
        if ($studentIds === []) {
            return [];
        }
        $flag = $channel.'_opt_in';
        $kind = $channel === 'email' ? 'email' : 'mobile';
        $own = DB::table('contact_points')->whereIn('student_id', $studentIds)->where('kind', $kind)->where('is_active', true)->where($flag, true)->pluck('student_id');
        $guard = DB::table('student_guardians as sg')->join('contact_points as cp', 'cp.guardian_id', '=', 'sg.guardian_id')
            ->whereIn('sg.student_id', $studentIds)->where('cp.kind', $kind)->where('cp.is_active', true)->where("cp.$flag", true)->pluck('sg.student_id');

        return array_fill_keys($own->concat($guard)->unique()->all(), true);
    }
}
