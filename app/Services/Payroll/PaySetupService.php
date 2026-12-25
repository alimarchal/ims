<?php

namespace App\Services\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Payroll\PayrollExtra;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRule;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Pay setup": everything about one person's pay as ONE form. The form is the complete list of pay components that should hold from
 * a date; saving compares it with the effective-dated rules and writes only the differences (changed = the old rule ends the day
 * before, removed = ends the day before, same = untouched), so the history and approved payrolls stay as they are.
 */
final class PaySetupService
{
    /** What makes a component "the same rule, changed" and not another rule (the key of the database's no-overlap constraint). */
    private const KEY = ['kind', 'branch_id', 'course_id', 'program_id', 'student_id', 'enrollment_id', 'label'];

    public function __construct(private readonly CurrentTenant $tenant, private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function current(PayrollProfile $profile): array
    {
        $from = $this->defaultFrom($profile);
        $rules = $this->rules($profile)->filter(fn (PayrollRule $r) => $r->effective_to === null || $r->effective_to->toDateString() >= $from);
        $approved = $this->approved($profile);
        $paid = array_flip(PayrollCalculator::paidExtras($profile->company_id, $profile->id));
        $names = self::studentNames($profile->company_id, $rules->pluck('student_id')->filter()->unique()->values()->all());
        $programs = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->whereIn('e.id', $rules->pluck('enrollment_id')->filter())->pluck('p.name', 'e.id');

        return [
            // the newest rule of each key (a change that starts later is the one the form shows)
            'components' => $rules->groupBy(fn (PayrollRule $r) => $this->keyOf($r->getAttributes()))->map(fn ($g) => $g->last())->values()
                ->map(fn (PayrollRule $r) => ['kind' => $r->kind, 'amount' => $r->amount, 'percent' => $r->percent, 'unit' => $r->unit, 'cap' => $r->cap, 'label' => $r->label,
                    'branch_id' => $r->branch_id, 'course_id' => $r->course_id, 'program_id' => $r->program_id, 'student_id' => $r->student_id, 'enrollment_id' => $r->enrollment_id,
                    'student' => $r->student_id === null ? null : ($names[$r->student_id] ?? '?').($r->enrollment_id === null ? '' : ' - '.($programs[$r->enrollment_id] ?? '?')),
                    'time_from' => self::time($r->time_from), 'time_to' => self::time($r->time_to)])->all(),
            'extras' => DB::table('payroll_extras as x')->leftJoin('students as s', 's.id', '=', 'x.student_id')
                ->where('x.company_id', $profile->company_id)->where('x.profile_id', $profile->id)->orderByDesc('x.period')->orderBy('x.created_at')->limit(60)
                ->get(['x.*', 's.first_name', 's.last_name'])
                ->map(fn ($x) => ['id' => $x->id, 'direction' => $x->direction, 'label' => $x->label, 'amount' => (string) $x->amount, 'month' => substr($x->period, 0, 7),
                    'student' => $x->student_id ? trim($x->first_name.' '.$x->last_name) : null, 'reason' => $x->reason, 'locked' => isset($paid[$x->id]),
                    'due' => ! isset($paid[$x->id]) && CarbonImmutable::parse($x->period)->endOfMonth()->isPast()])->all(),
            'effective_from' => $from,
            'approved_until' => $approved === [] ? null : end($approved)->ends_on,
            'version' => $this->version($profile),
        ];
    }

    /**
     * @param  array{effective_from: string, reason?: ?string, version?: ?string, components: list<array<string, mixed>>, extras?: list<array<string, mixed>>, removed_extras?: list<string>}  $data
     * @return int number of changes written
     */
    public function save(PayrollProfile $profile, array $data, ?User $actor): int
    {
        return $this->tenant->runAs($profile->company_id, $profile->branch_id, fn () => DB::transaction(function () use ($profile, $data, $actor) {
            // same lock as the payroll run: an approval cannot slip between the checks and the writes
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['payroll:'.$profile->branch_id]);
            PayrollProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if (! empty($data['version']) && $data['version'] !== $this->version($profile)) {
                throw new RuleViolation('payroll_setup_stale', __('Somebody changed this pay setup meanwhile. Reload the page and try again.'));
            }

            $changes = $this->saveComponents($profile, $data['components'], (string) $data['effective_from'], $data['reason'] ?? null, $actor);
            if (array_filter($changes, fn (array $c) => ($c['kind'] ?? null) === 'fee_share') !== []) {
                // two setups naming the same student at the same moment must see each other
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['payroll-shares:'.$profile->company_id]);
                $over = ShareTotals::over($profile->company_id, self::companyBook($profile->company_id), (string) $data['effective_from'], $profile->id);
                if ($over !== []) {
                    throw ShareTotals::violation($over[0]);
                }
            }
            foreach ($data['removed_extras'] ?? [] as $id) {
                $x = PayrollExtra::query()->whereKey($id)->where('profile_id', $profile->id)->firstOrFail();
                if (in_array($x->id, PayrollCalculator::paidExtras($profile->company_id, $profile->id), true)) {
                    throw new RuleViolation('payroll_extra_paid', __('An approved payroll already holds this item: undo the approval first.'));
                }
                $x->delete();
                $changes[] = ['extra' => $x->label, 'amount' => (string) $x->amount, 'month' => $x->period->format('Y-m'), 'removed' => true];
            }
            foreach ($data['extras'] ?? [] as $x) {
                $changes[] = $this->addExtra($profile, $x, $actor);
            }
            if ($changes !== []) {
                $this->audit->log('payroll.setup_saved', $profile, ['name' => $profile->name, 'from' => $data['effective_from'], 'reason' => $data['reason'] ?? null, 'changes' => $changes]);
            }

            return count($changes);
        }));
    }

    /** Fees that would be shared for more than 100 % with these typed components. @param list<array<string, mixed>> $components @return list<array{student: string, course: string, percent: string}> */
    public function overShared(PayrollProfile $profile, array $components, string $from): array
    {
        return ShareTotals::over($profile->company_id, self::companyBook($profile->company_id)->with($profile->id, PayExample::rows($components, $from)), $from, $profile->id);
    }

    /** @param list<string> $ids @return array<string, string> */
    public static function studentNames(string $companyId, array $ids): array
    {
        return $ids === [] ? [] : DB::table('students')->where('company_id', $companyId)->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'admission_no'])
            ->mapWithKeys(fn ($s) => [$s->id => trim($s->first_name.' '.$s->last_name).' ('.$s->admission_no.')'])->all();
    }

    private static function companyBook(string $companyId): RuleBook
    {
        return new RuleBook($companyId, DB::table('payroll_profiles')->where('company_id', $companyId)->pluck('id')->all());
    }

    /** @param list<array<string, mixed>> $components @return list<array<string, mixed>> */
    private function saveComponents(PayrollProfile $profile, array $components, string $from, ?string $reason, ?User $actor): array
    {
        $wanted = [];
        foreach ($components as $c) {
            $key = $this->keyOf($c);
            if (isset($wanted[$key])) {
                throw new RuleViolation('payroll_setup_duplicate', __('The same pay item is on the form twice: change the name, student, course or branch of one.'));
            }
            $wanted[$key] = $c;
        }
        $existing = $this->rules($profile)->groupBy(fn (PayrollRule $r) => $this->keyOf($r->getAttributes()));
        $before = CarbonImmutable::parse($from)->subDay()->toDateString();
        $changes = [];

        foreach ($existing->keys()->merge(array_keys($wanted))->unique() as $key) {
            $rules = $existing->get($key, collect());
            $want = $wanted[$key] ?? null;
            $later = $rules->first(fn ($r) => $r->effective_from->toDateString() > $from);
            $same = $rules->first(fn ($r) => $r->effective_from->toDateString() === $from);
            $active = $same ?? $rules->first(fn ($r) => $r->effective_from->toDateString() < $from && ($r->effective_to === null || $r->effective_to->toDateString() >= $from));

            if ($later !== null) {
                if ($want !== null && $this->equal($later, $want)) {
                    continue;   // planned already
                }
                throw new RuleViolation('payroll_rule_overlap', __('A change of this pay already starts on :d. Choose that date or a later one.', ['d' => $later->effective_from->format('d-M-Y')]));
            }
            if ($want === null ? $active === null : ($active !== null && $this->equal($active, $want))) {
                continue;
            }

            $changes[] = ['kind' => $want['kind'] ?? $active->kind, 'label' => $want['label'] ?? $active?->label, 'student_id' => $want['student_id'] ?? $active?->student_id,
                'old' => $active === null ? null : ($active->percent !== null ? $active->percent.'%' : $active->amount),
                'new' => $want === null ? null : ($want['percent'] !== null ? $want['percent'].'%' : $want['amount'])];

            if ($same !== null) {
                if (PayrollStaffService::ruleUsed((string) $same->id)) {
                    throw new RuleViolation('payroll_rule_used', __('An approved payroll already used the pay that starts on :d. Choose a later date.', ['d' => $same->effective_from->format('d-M-Y')]));
                }
                $want === null ? $same->delete() : $same->fill($want + ['reason' => $reason, 'effective_to' => null])->save();

                continue;
            }
            $active?->forceFill(['effective_to' => $before])->save();
            if ($want !== null) {
                $rule = new PayrollRule($want + ['profile_id' => $profile->id, 'effective_from' => $from, 'reason' => $reason]);
                $rule->forceFill(['created_by' => $actor?->id])->save();
            }
        }

        return $changes;
    }

    /** @param array<string, mixed> $x @return array<string, mixed> */
    private function addExtra(PayrollProfile $profile, array $x, ?User $actor): array
    {
        $period = CarbonImmutable::parse($x['month'].'-01');
        $this->assertOpen($profile, $period->toDateString());
        if ($profile->joined_on->gt($period->endOfMonth()) || ($profile->left_on !== null && $profile->left_on->lt($period))) {
            throw new RuleViolation('payroll_extra_month', __(':name did not work here in :m.', ['name' => $profile->name, 'm' => $period->format('F Y')]));
        }
        $e = new PayrollExtra(['profile_id' => $profile->id, 'period' => $period->toDateString(), 'direction' => $x['direction'], 'label' => $x['label'],
            'amount' => $x['amount'], 'student_id' => $x['student_id'] ?? null, 'reason' => $x['reason'] ?? null]);
        $e->forceFill(['created_by' => $actor?->id])->save();

        return ['extra' => $e->label, 'direction' => $e->direction, 'amount' => (string) $e->amount, 'month' => $x['month']];
    }

    /** The first day a change can still matter: after the last approved month, this month, or the joining day of a new person. */
    private function defaultFrom(PayrollProfile $profile): string
    {
        $approved = $this->approved($profile);
        $open = $approved === [] ? '' : CarbonImmutable::parse(end($approved)->ends_on)->addDay()->toDateString();
        $starts = $this->rules($profile)->map(fn (PayrollRule $r) => $r->effective_from->toDateString());

        return $starts->isEmpty()
            ? max($profile->joined_on->toDateString(), $open)
            : max(CarbonImmutable::today()->startOfMonth()->toDateString(), $open, $starts->max());
    }

    /** @var array<string, list<object>> profile id => approved payrolls that pay this person: share_from, ends_on */
    private array $approved = [];

    /** Is the payroll of a month's last day approved? New one-off items go to an open month; one entered in time is paid by the first payroll that ends on or after that day. */
    private function isClosed(PayrollProfile $profile, string $month): bool
    {
        $due = CarbonImmutable::parse($month)->endOfMonth()->toDateString();

        return array_filter($this->approved($profile), fn (object $r) => $r->share_from <= $due && $r->ends_on >= $due) !== [];
    }

    /** @return list<object> */
    private function approved(PayrollProfile $profile): array
    {
        return $this->approved[$profile->id] ??= DB::table('payroll_runs')->where('company_id', $profile->company_id)->where('branch_id', $profile->branch_id)->where('status', '<>', 'draft')
            ->where(fn ($q) => $q->whereNull('only_profile_id')->orWhere('only_profile_id', $profile->id))->orderBy('ends_on')->get(['share_from', 'ends_on'])->all();
    }

    private function assertOpen(PayrollProfile $profile, string $period): void
    {
        if ($this->isClosed($profile, $period)) {
            throw new RuleViolation('payroll_month_closed', __('The payroll of :m is approved. Choose a later month or undo the approval first.', ['m' => CarbonImmutable::parse($period)->format('F Y')]));
        }
    }

    /** @return Collection<int, PayrollRule> oldest first */
    private function rules(PayrollProfile $profile): Collection
    {
        return PayrollRule::query()->where('profile_id', $profile->id)->orderBy('effective_from')->orderBy('created_at')->get();
    }

    private function version(PayrollProfile $profile): string
    {
        return md5($this->rules($profile)->map(fn (PayrollRule $r) => implode('|', [$r->id, $r->amount, $r->percent, $r->unit, $r->cap, $r->time_from, $r->time_to,
            $r->effective_from->toDateString(), $r->effective_to?->toDateString()]))->implode(';'));
    }

    /** @param array<string, mixed> $c */
    private function keyOf(array $c): string
    {
        return implode('|', array_map(fn (string $k) => (string) ($c[$k] ?? ''), self::KEY));
    }

    /** @param array<string, mixed> $want */
    private function equal(PayrollRule $r, array $want): bool
    {
        $same = fn (?string $a, ?string $b) => ($a === null) === ($b === null) && Paisa::of($a) === Paisa::of($b);

        return $same($r->amount, $want['amount']) && $same($r->percent, $want['percent']) && $same($r->cap, $want['cap']) && $r->unit === $want['unit']
            && self::time($r->time_from) === $want['time_from'] && self::time($r->time_to) === $want['time_to'];
    }

    private static function time(?string $t): ?string
    {
        return $t === null ? null : substr($t, 0, 5);
    }
}
