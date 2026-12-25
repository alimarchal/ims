<?php

namespace App\Services\Catalog;

use App\Events\Billing\InvoiceRepriced;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeRevision;
use App\Models\Fee\FeeRevisionRate;
use App\Models\Fee\FeeType;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Fees\FeeRateResolver;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fee revision: "from <date>, fee X becomes Y (or +p%)", for a chosen audience, previewed first, applied atomically, reversible.
 *
 *  plan()    pure read: which rates change and which invoice lines would be re-priced (nothing is written). Its fingerprint
 *            identifies exactly that result.
 *  apply()   one transaction: re-plans under row locks, refuses when the fingerprint differs from the one the user previewed
 *            ("preview == applied"), closes the old rates, opens the new ones, re-prices the lines, records every old/new
 *            value (fee_revision_rates / fee_revision_items), fires InvoiceRepriced per changed invoice, audit-logs.
 *  undo()    restores every line and rate while no affected invoice received a payment since.
 *
 * Audience (apply_to): new_admissions = rates only; unissued = + lines of scheduled invoices; issued_unpaid = + issued invoices with
 * nothing paid; selected_students = scheduled + issued-unpaid lines of the chosen students only. Only lines of invoices DUE ON OR AFTER
 * the effective date are touched; partially/fully paid and void invoices never. Price-locked (grandfathered) enrolments are skipped
 * when honour_price_lock is on.
 */
class FeeRevisionService
{
    public const ROUND_STEPS = [1, 5, 10, 50, 100];

    public function __construct(private readonly AuditLogger $audit, private readonly CurrentTenant $tenant) {}

    /**
     * @param  array<string, mixed>  $in  validated wizard input (see FeeRevisionRequest)
     * @return array<string, mixed> plan: input, changes, skipped, rows, totals, fingerprint, locked_skipped, later_rates, _items, _changes
     */
    public function plan(array $in, bool $lock = false): array
    {
        $in = $this->normalise($in);
        $x = $in['effective_from'];
        $branch = $in['branch_id'];
        $companyId = $this->tenant->companyId() ?? throw new RuleViolation('no_company', __('No institute selected.'));

        // ---------------------------------------------------------------- 1. which rates change
        $query = FeeRate::query()->effectiveOn($x)->forActiveItems()
            ->when($branch, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch)))
            ->when($in['from_amount'] !== null, fn ($q) => $q->where('amount', $in['from_amount']))
            ->when($in['fee_type_ids'] !== [], fn ($q) => $q->whereIn('fee_type_id', $in['fee_type_ids']))
            ->when($in['scope'] === 'course', fn ($q) => $q->whereIn('course_id', $in['course_ids']))
            ->when($in['scope'] === 'program', fn ($q) => $q->where(fn ($w) => $w->whereIn('program_id', $in['program_ids'])
                ->orWhereIn('course_id', DB::table('program_courses')->where('company_id', $companyId)->whereIn('program_id', $in['program_ids'])->select('course_id'))))
            ->orderBy('fee_type_id')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $candidates = $query->get();

        // a branch override beats the all-branches rate of the same item
        if ($branch !== null) {
            $overridden = $candidates->filter(fn (FeeRate $r) => $r->branch_id !== null)->map(fn (FeeRate $r) => $this->itemKey($r))->flip();
            $candidates = $candidates->reject(fn (FeeRate $r) => $r->branch_id === null && $overridden->has($this->itemKey($r)))->values();
        }

        $typeIds = $candidates->pluck('fee_type_id')->unique()->values()->all();
        $allOfTypes = $typeIds === [] ? collect() : FeeRate::query()->whereIn('fee_type_id', $typeIds)->get();
        $later = $allOfTypes->filter(fn (FeeRate $r) => $r->effective_from->toDateString() > $x)->groupBy(fn (FeeRate $r) => RateKey::of($r));
        $names = $this->names();

        $changes = [];
        $skipped = [];
        $laterCount = 0;
        foreach ($candidates as $rate) {
            $new = $this->newAmount((string) $rate->amount, $in);
            $override = $branch !== null && $rate->branch_id === null;
            $label = $this->label($rate, $names, $override ? $branch : null);

            if (Dec::cmp($new, (string) $rate->amount) === 0) {
                $skipped[] = ['rate_id' => $rate->id, 'label' => $label, 'old' => (string) $rate->amount, 'reason' => 'unchanged'];

                continue;
            }
            if (! $override && $rate->effective_from->toDateString() === $x) {
                $skipped[] = ['rate_id' => $rate->id, 'label' => $label, 'old' => (string) $rate->amount, 'reason' => 'starts_same_day'];

                continue;
            }

            $laterOfKey = $later->get(RateKey::of($rate)) ?? collect();
            $laterCount += $laterOfKey->count();
            $nextStart = $laterOfKey->sortBy(fn (FeeRate $r) => $r->effective_from->toDateString())->first()?->effective_from;
            $newTo = $override ? $nextStart?->subDay()->toDateString() : $rate->effective_to?->toDateString();

            $changes[] = [
                'rate_id' => $rate->id, 'key' => RateKey::of($rate), 'fee_type_id' => $rate->fee_type_id, 'course_id' => $rate->course_id,
                'program_id' => $rate->program_id, 'pace_plan_id' => $rate->pace_plan_id, 'branch_id' => $override ? $branch : $rate->branch_id,
                'old' => (string) $rate->amount, 'new' => $new, 'override' => $override, 'new_to' => $newTo,
                'old_from' => $rate->effective_from->toDateString(), 'label' => $label,
            ];
        }

        // ---------------------------------------------------------------- 2. which invoice lines are re-priced
        $items = [];
        $rows = [];
        $lockedSkipped = 0;
        if ($changes !== [] && $in['apply_to'] !== 'new_admissions') {
            [$items, $rows, $lockedSkipped] = $this->lines($in, $changes, $allOfTypes, $companyId, $lock);
        }

        $oldTotal = '0';
        $newTotal = '0';
        foreach ($rows as $r) {
            $oldTotal = Dec::add($oldTotal, $r['old_amount']);
            $newTotal = Dec::add($newTotal, $r['new_amount']);
        }

        $fingerprint = hash('sha256', json_encode([
            $x, $in['apply_to'], $in['honour_price_lock'], $branch,
            array_map(fn ($c) => [$c['rate_id'], $c['new'], $c['override']], $changes),
            array_map(fn ($i) => [$i['line_id'], $i['new_unit'], $i['new_discount']], $items),
        ], JSON_THROW_ON_ERROR));

        return [
            'input' => $in,
            'changes' => $changes,
            'skipped' => $skipped,
            'rows' => $rows,
            'totals' => [
                'rates' => count($changes), 'lines' => count($rows), 'invoices' => count(array_unique(array_column($rows, 'invoice_id'))),
                'students' => count(array_unique(array_column($rows, 'student_id'))), 'old_total' => $oldTotal, 'new_total' => $newTotal,
                'difference' => Dec::sub($newTotal, $oldTotal),
            ],
            'locked_skipped' => $lockedSkipped,
            'later_rates' => $laterCount,
            'fingerprint' => $fingerprint,
            '_items' => $items,
        ];
    }

    public function apply(array $in, string $fingerprint, ?string $reason, User $actor): FeeRevision
    {
        $this->allowTime();
        if ($in['branch_id'] ?? null) {
            $this->assertBranchAllowed($in['branch_id'], $actor);
        } elseif (! $actor->can('branches.view_all')) {
            throw new RuleViolation('revision_all_branches', __('Only head office can change the fees of all branches. Choose one of your branches.'), status: 403);
        }

        $revision = DB::transaction(function () use ($in, $fingerprint, $reason, $actor) {
            $plan = $this->plan($in, lock: true);

            if (! hash_equals($plan['fingerprint'], $fingerprint)) {
                throw new RuleViolation('preview_stale', __('Fees or invoices changed since you previewed this revision. Please review the preview again.'));
            }
            if ($plan['changes'] === []) {
                throw new RuleViolation('revision_nothing', __('Nothing would change: every selected rate already has this amount.'));
            }

            $i = $plan['input'];
            $revision = new FeeRevision;
            $revision->fill([
                'title' => Str::limit($i['title'] ?: $this->autoTitle($plan), 120, ''), 'reason' => $reason, 'effective_from' => $i['effective_from'],
                'apply_to' => $i['apply_to'], 'honour_price_lock' => $i['honour_price_lock'],
            ]);
            $revision->forceFill(['status' => 'applied', 'created_by' => $actor->getKey(), 'applied_by' => $actor->getKey(), 'applied_at' => now()])->save();

            // rates: close the old one the day before (unless this is a branch override), open the new one
            $newRateIds = [];
            $x = CarbonImmutable::parse($i['effective_from']);
            foreach ($plan['changes'] as $c) {
                if (! $c['override']) {
                    FeeRate::query()->whereKey($c['rate_id'])->first()->forceFill(['effective_to' => $x->subDay()->toDateString()])->save();
                }
                $new = new FeeRate;
                $new->fill([
                    'fee_type_id' => $c['fee_type_id'], 'course_id' => $c['course_id'], 'program_id' => $c['program_id'], 'pace_plan_id' => $c['pace_plan_id'],
                    'branch_id' => $c['branch_id'], 'amount' => $c['new'], 'effective_from' => $i['effective_from'], 'effective_to' => $c['new_to'],
                    'reason' => Str::limit($revision->title, 255, ''),
                ]);
                $new->forceFill(['fee_revision_id' => $revision->id, 'created_by' => $actor->getKey()])->save();
                $newRateIds[$c['rate_id']] = $new->id;

                $link = new FeeRevisionRate;
                $link->fill(['fee_revision_id' => $revision->id, 'previous_rate_id' => $c['rate_id'], 'new_amount' => $c['new']]);
                $link->forceFill(['new_rate_id' => $new->id])->save();
            }

            // lines: re-price in place, remember old and new values
            $now = now();
            $cid = $revision->company_id;
            $itemRows = [];
            $invoices = [];
            foreach ($plan['_items'] as $it) {
                $newRate = $newRateIds[$it['change_rate_id']];
                $itemRows[] = ['id' => (string) Str::uuid7(), 'company_id' => $cid, 'fee_revision_id' => $revision->id, 'invoice_line_id' => $it['line_id'],
                    'old_fee_rate_id' => $it['old_rate_id'], 'old_unit_amount' => $it['old_unit'], 'old_discount_amount' => $it['old_discount'],
                    'new_fee_rate_id' => $newRate, 'new_unit_amount' => $it['new_unit'], 'new_discount_amount' => $it['new_discount'],
                    'is_selected' => true, 'created_at' => $now, 'updated_at' => $now];
                $invoices[$it['invoice_id']] = $it['invoice_old_total'];
            }
            $this->writeLines($cid, collect($plan['_items'])->map(fn ($it) => [
                'id' => $it['line_id'], 'unit' => $it['new_unit'], 'discount' => $it['new_discount'], 'rate' => $newRateIds[$it['change_rate_id']],
            ])->all());
            foreach (array_chunk($itemRows, 500) as $chunk) {
                DB::table('fee_revision_items')->insert($chunk);
            }

            $this->fireRepriced($cid, $invoices);
            $this->audit->log('fee_revision.applied', $revision, [
                'title' => $revision->title, 'effective_from' => $i['effective_from'], 'apply_to' => $i['apply_to'], 'reason' => $reason,
                'rates' => count($plan['changes']), 'lines' => $plan['totals']['lines'], 'invoices' => $plan['totals']['invoices'],
                'difference' => $plan['totals']['difference'],
            ]);

            return $revision;
        });

        app(FeeRateResolver::class)->flush();

        return $revision;
    }

    /** @return string|null why the revision cannot be undone (null = it can) */
    public function undoBlocker(FeeRevision $revision): ?string
    {
        if ($revision->status->value !== 'applied') {
            return __('Only an applied revision can be undone.');
        }

        $cid = $revision->company_id;
        $paid = DB::table('fee_revision_items as ri')
            ->join('invoice_lines as l', 'l.id', '=', 'ri.invoice_line_id')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('ri.company_id', $cid)->where('ri.fee_revision_id', $revision->id)
            ->where('i.status', '!=', 'void')->where('i.paid_amount', '>', 0)->count();
        if ($paid > 0) {
            return trans_choice('{1} :n invoice of this revision has received a payment since, so it can no longer be undone.|[2,*] :n invoices of this revision have received payments since, so it can no longer be undone.', $paid, ['n' => $paid]);
        }

        $voided = DB::table('fee_revision_items as ri')
            ->join('invoice_lines as l', 'l.id', '=', 'ri.invoice_line_id')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('ri.company_id', $cid)->where('ri.fee_revision_id', $revision->id)->where('i.status', 'void')->count();
        if ($voided > 0) {
            return __(':n invoices of this revision were voided since (their lines are frozen), so it cannot be undone. Add a corrective revision instead.', ['n' => $voided]);
        }

        $newRates = DB::table('fee_revision_rates')->where('company_id', $cid)->where('fee_revision_id', $revision->id)->whereNotNull('new_rate_id')->pluck('new_rate_id')->all();
        $strangers = $newRates === [] ? 0 : DB::table('invoice_lines')->where('company_id', $cid)->whereIn('fee_rate_id', $newRates)
            ->whereNotIn('id', DB::table('fee_revision_items')->where('company_id', $cid)->where('fee_revision_id', $revision->id)->select('invoice_line_id'))->count();
        if ($strangers > 0) {
            return __('The new rates were already used on :n other invoice lines (new admissions), so the revision cannot be undone. Add a corrective revision instead.', ['n' => $strangers]);
        }

        return null;
    }

    public function undo(FeeRevision $revision, string $reason, User $actor): FeeRevision
    {
        $this->allowTime();
        DB::transaction(function () use ($revision, $reason, $actor) {
            $locked = FeeRevision::query()->whereKey($revision->id)->lockForUpdate()->firstOrFail();
            if ($blocker = $this->undoBlocker($locked)) {
                throw new RuleViolation('revision_not_undoable', $blocker);
            }

            $cid = $locked->company_id;
            $items = DB::table('fee_revision_items as ri')
                ->join('invoice_lines as l', 'l.id', '=', 'ri.invoice_line_id')
                ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->where('ri.company_id', $cid)->where('ri.fee_revision_id', $locked->id)->where('i.status', '!=', 'void')
                ->select('ri.*', 'l.invoice_id', 'i.total as invoice_total')->orderBy('ri.id')->lock(self::lineLock())->get();

            $invoices = [];
            $lines = [];
            foreach ($items as $it) {
                $invoices[$it->invoice_id] = (string) $it->invoice_total;
                $lines[] = ['id' => $it->invoice_line_id, 'unit' => (string) $it->old_unit_amount, 'discount' => (string) $it->old_discount_amount, 'rate' => $it->old_fee_rate_id];
            }
            $this->writeLines($cid, $lines);

            // detach the new rates from the audit rows, delete them, then reopen the previous ones
            $links = DB::table('fee_revision_rates')->where('company_id', $cid)->where('fee_revision_id', $locked->id)->get();
            $newRateIds = $links->pluck('new_rate_id')->filter()->all();
            DB::table('fee_revision_items')->where('company_id', $cid)->where('fee_revision_id', $locked->id)->update(['new_fee_rate_id' => null]);
            DB::table('fee_revision_rates')->where('company_id', $cid)->where('fee_revision_id', $locked->id)->update(['new_rate_id' => null]);
            $newRates = FeeRate::query()->whereIn('id', $newRateIds)->get()->keyBy('id');
            DB::table('fee_rates')->where('company_id', $cid)->whereIn('id', $newRateIds)->delete();
            foreach ($links as $link) {
                $new = $newRates->get($link->new_rate_id);
                $prev = FeeRate::query()->whereKey($link->previous_rate_id)->first();
                if ($new !== null && $prev !== null && $prev->branch_id === $new->branch_id) {
                    $prev->forceFill(['effective_to' => $new->effective_to?->toDateString()])->save();
                }
            }

            $locked->forceFill(['status' => 'reversed', 'reversed_by' => $actor->getKey(), 'reversed_at' => now(), 'reversal_reason' => Str::limit($reason, 255, '')])->save();
            $this->fireRepriced($cid, $invoices);
            $this->audit->log('fee_revision.reversed', $locked, ['reason' => $reason, 'lines' => count($lines), 'invoices' => count($invoices)]);
        });

        app(FeeRateResolver::class)->flush();

        return $revision->refresh();
    }

    // ================================================================== internals

    /** Hundreds of invoices, then one ledger job each after the commit: the 30 seconds of a web request must not stop it halfway. */
    private function allowTime(): void
    {
        if (! app()->runningInConsole() && ! app()->runningUnitTests()) {
            set_time_limit(300);
        }
    }

    /** @return array<string, mixed> */
    private function normalise(array $in): array
    {
        $branch = ($in['branch_id'] ?? null) ?: null;
        $scope = $in['scope'] ?? 'all';

        return [
            'scope' => $scope,
            'fee_type_ids' => array_values(array_filter((array) ($in['fee_type_ids'] ?? []))),
            'program_ids' => array_values(array_filter((array) ($in['program_ids'] ?? []))),
            'course_ids' => array_values(array_filter((array) ($in['course_ids'] ?? []))),
            'from_amount' => isset($in['from_amount']) && $in['from_amount'] !== '' ? number_format((float) $in['from_amount'], 2, '.', '') : null,
            'mode' => $in['mode'] ?? 'amount',
            'amount' => isset($in['amount']) && $in['amount'] !== '' ? number_format((float) $in['amount'], 2, '.', '') : null,
            'percent' => isset($in['percent']) && $in['percent'] !== '' ? (string) $in['percent'] : null,
            'round_to' => (int) ($in['round_to'] ?? 1),
            'effective_from' => CarbonImmutable::parse($in['effective_from'])->toDateString(),
            'branch_id' => $branch,
            'apply_to' => $in['apply_to'] ?? 'new_admissions',
            'student_ids' => array_values(array_filter((array) ($in['student_ids'] ?? []))),
            'honour_price_lock' => (bool) ($in['honour_price_lock'] ?? true),
            'title' => $in['title'] ?? null,
        ];
    }

    private function newAmount(string $old, array $in): string
    {
        if ($in['mode'] === 'amount') {
            return $in['amount'] ?? $old;
        }

        $step = in_array($in['round_to'], self::ROUND_STEPS, true) ? $in['round_to'] : 1;

        return Dec::raise($old, (string) ($in['percent'] ?? '0'), $step);
    }

    private function itemKey(FeeRate $r): string
    {
        return implode('|', [$r->fee_type_id, $r->course_id ?? '-', $r->program_id ?? '-', $r->pace_plan_id ?? '-']);
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: int} items (for apply), rows (preview), price-locked skipped
     */
    private function lines(array $in, array $changes, $allOfTypes, string $companyId, bool $lock): array
    {
        $x = $in['effective_from'];
        $byRateId = [];
        foreach ($changes as $c) {
            // every rate of the same item that started on/before X may have priced a line due on/after X
            $branches = $c['override'] ? [null, $c['branch_id']] : [$c['branch_id']];
            foreach ($allOfTypes as $r) {
                if ($r->fee_type_id === $c['fee_type_id'] && $r->course_id === $c['course_id'] && $r->program_id === $c['program_id']
                    && $r->pace_plan_id === $c['pace_plan_id'] && in_array($r->branch_id, $branches, true) && $r->effective_from->toDateString() <= $x) {
                    $byRateId[$r->id] ??= $c;
                }
            }
        }
        if ($byRateId === []) {
            return [[], [], 0];
        }

        $statuses = $in['apply_to'] === 'unissued' ? ['scheduled'] : ['scheduled', 'issued'];
        $query = DB::table('invoice_lines as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->join('students as s', 's.id', '=', 'i.student_id')
            ->leftJoin('enrollments as e', 'e.id', '=', 'i.enrollment_id')
            ->leftJoin('enrollment_discounts as ed', 'ed.id', '=', 'l.enrollment_discount_id')
            ->forCompany($companyId)
            ->where('i.company_id', $companyId)
            ->whereIn('l.fee_rate_id', array_keys($byRateId))
            ->where('i.due_date', '>=', $x)->where('i.paid_amount', 0)->whereIn('i.status', $statuses)
            ->when($in['branch_id'], fn ($q) => $q->where('i.branch_id', $in['branch_id']))
            ->when($in['apply_to'] === 'selected_students', fn ($q) => $q->whereIn('i.student_id', $in['student_ids'] === [] ? ['00000000-0000-0000-0000-000000000000'] : $in['student_ids']))
            ->select([
                'l.id as line_id', 'l.invoice_id', 'l.fee_rate_id', 'l.qty', 'l.unit_amount', 'l.discount_amount', 'l.description',
                'ed.type as discount_type', 'ed.value as discount_value',
                'i.student_id', 'i.number', 'i.due_date', 'i.status', 'i.branch_id', 'i.subtotal', 'i.discount_total', 'i.fine_total',
                's.first_name', 's.last_name', 's.admission_no', 'e.price_locked_as_of',
            ])->orderBy('i.due_date')->orderBy('l.id');
        if ($lock) {
            $query->lock(self::lineLock());
        }

        $items = [];
        $rows = [];
        $locked = 0;
        foreach ($query->get() as $l) {
            if ($in['honour_price_lock'] && $l->price_locked_as_of !== null) {
                $locked++;

                continue;
            }
            $c = $byRateId[$l->fee_rate_id];
            if (! $c['override'] && $c['branch_id'] !== null && $l->branch_id !== $c['branch_id']) {
                continue;
            }

            $oldUnit = (string) $l->unit_amount;
            $oldDisc = (string) $l->discount_amount;
            $newUnit = $c['new'];
            $gross = Dec::mul($newUnit, (int) $l->qty);
            $newDisc = match (true) {
                $l->discount_type === 'percent' => Dec::percentOf($gross, (string) $l->discount_value),
                Dec::cmp($oldDisc, '0') > 0 => $oldDisc,
                default => '0.00',
            };
            if (Dec::cmp($newDisc, $gross) > 0) {
                $newDisc = $gross;
            }
            if (Dec::cmp($oldUnit, $newUnit) === 0 && Dec::cmp($oldDisc, $newDisc) === 0) {
                continue;
            }

            $oldAmount = Dec::sub(Dec::mul($oldUnit, (int) $l->qty), $oldDisc);
            $newAmount = Dec::sub($gross, $newDisc);
            $items[] = [
                'line_id' => $l->line_id, 'invoice_id' => $l->invoice_id, 'change_rate_id' => $c['rate_id'], 'old_rate_id' => $l->fee_rate_id,
                'old_unit' => $oldUnit, 'new_unit' => $newUnit, 'old_discount' => $oldDisc, 'new_discount' => $newDisc,
                'invoice_old_total' => Dec::add(Dec::sub((string) $l->subtotal, (string) $l->discount_total), (string) $l->fine_total),
            ];
            $rows[] = [
                'line_id' => $l->line_id, 'invoice_id' => $l->invoice_id, 'student_id' => $l->student_id, 'student' => trim($l->first_name.' '.$l->last_name),
                'admission_no' => $l->admission_no, 'invoice' => $l->number, 'due_date' => $l->due_date, 'status' => $l->status, 'description' => $l->description,
                'old_unit' => $oldUnit, 'new_unit' => $newUnit, 'old_amount' => $oldAmount, 'new_amount' => $newAmount, 'difference' => Dec::sub($newAmount, $oldAmount),
            ];
        }

        return [$items, $rows, $locked];
    }

    /** @param list<array{id:string, unit:string, discount:string, rate:?string}> $lines */
    private function writeLines(string $companyId, array $lines): void
    {
        // a revision has few different prices: one update for all lines that get the same
        foreach (collect($lines)->groupBy(fn (array $l) => implode('|', [$l['unit'], $l['discount'], $l['rate']])) as $same) {
            $to = $same->first();
            foreach ($same->pluck('id')->chunk(1000) as $ids) {
                DB::table('invoice_lines')->where('company_id', $companyId)->whereIn('id', $ids)
                    ->update(['unit_amount' => $to['unit'], 'discount_amount' => $to['discount'], 'fee_rate_id' => $to['rate'], 'updated_at' => DB::raw('now()')]);
            }
        }
    }

    /** Lock the lines (l) and their invoices (i) of a join; MariaDB can only lock every joined table. */
    private static function lineLock(): string
    {
        return Sql::pick('for update of l, i', 'for update');
    }

    /** @param array<string, string> $oldTotals invoice id => total before */
    private function fireRepriced(string $companyId, array $oldTotals): void
    {
        if ($oldTotals === []) {
            return;
        }
        $now = DB::table('invoices')->where('company_id', $companyId)->whereIn('id', array_keys($oldTotals))->get(['id', 'branch_id', 'total'])->keyBy('id');
        foreach ($oldTotals as $invoiceId => $old) {
            $inv = $now->get($invoiceId);
            if ($inv !== null && Dec::cmp($old, (string) $inv->total) !== 0) {
                InvoiceRepriced::dispatch($invoiceId, $old, (string) $inv->total, $companyId, $inv->branch_id);
            }
        }
    }

    public function assertBranchAllowed(string $branchId, User $actor): void
    {
        if (! in_array($branchId, $this->tenant->accessibleBranchIds($actor), true)) {
            throw new RuleViolation('branch_forbidden', __('You cannot change fees of this branch.'), status: 403);
        }
    }

    private function autoTitle(array $plan): string
    {
        $i = $plan['input'];

        return __('Fee revision from :date', ['date' => CarbonImmutable::parse($i['effective_from'])->format('d-M-Y')]);
    }

    /** @return array<string, array<string, string>> */
    private function names(): array
    {
        return [
            'type' => FeeType::query()->pluck('name', 'id')->all(),
            'course' => Course::query()->pluck('name', 'id')->all(),
            'program' => Program::query()->pluck('name', 'id')->all(),
            'pace' => PacePlan::query()->pluck('name', 'id')->all(),
            'branch' => Branch::query()->pluck('name', 'id')->all(),
        ];
    }

    /** @return array{fee_type:string, target:string|null, pace:string|null, branch:string|null} */
    private function label(FeeRate $r, array $names, ?string $overrideBranch): array
    {
        return [
            'fee_type' => $names['type'][$r->fee_type_id] ?? '?',
            'target' => $r->course_id ? ($names['course'][$r->course_id] ?? '?') : ($r->program_id ? ($names['program'][$r->program_id] ?? '?') : null),
            'pace' => $r->pace_plan_id ? ($names['pace'][$r->pace_plan_id] ?? '?') : null,
            'branch' => ($overrideBranch ?? $r->branch_id) ? ($names['branch'][$overrideBranch ?? $r->branch_id] ?? '?') : null,
        ];
    }
}
