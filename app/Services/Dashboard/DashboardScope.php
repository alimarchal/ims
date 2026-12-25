<?php

namespace App\Services\Dashboard;

use App\Models\Platform\Setting;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who is looking and at what: the tenant (company, current branch or "all"), the dashboard kind and "today" in the institute's time zone.
 * Every dashboard / report query starts from `q()` (branch tables) or `c()` (company tables) so that NO query can leave the tenant:
 * `forCompany()` fails closed without a company and `forBranch()` pins the current branch (or returns nothing for a branch-locked user).
 */
final class DashboardScope
{
    public const KINDS = ['owner', 'manager', 'accountant', 'reception', 'teacher'];

    /** @param list<string> $branchIds every branch the user may see (accessible), whatever branch is currently selected */
    public function __construct(
        public readonly string $companyId,
        public readonly ?string $branchId,
        public readonly array $branchIds,
        public readonly int $userId,
        public readonly string $kind,
        public readonly CarbonImmutable $today,
        public readonly int $fiscalStartMonth = 7,
    ) {}

    public static function forUser(User $user): self
    {
        $tenant = app(CurrentTenant::class);
        $companyId = $tenant->companyId() ?? abort(403, __('No institute selected.'));
        $ids = $tenant->accessibleBranchIds($user);
        $branch = $tenant->branchId();

        return new self(
            companyId: $companyId,
            branchId: $branch,
            branchIds: $tenant->isBranchLocked() ? [] : $ids,
            userId: (int) $user->id,
            kind: self::kindFor($user),
            today: CarbonImmutable::now((string) config('ims.defaults.timezone', 'Asia/Karachi'))->startOfDay(),
            fiscalStartMonth: max(1, min(12, (int) Setting::lookup('finance.fiscal_year_start_month', 7, $companyId))),
        );
    }

    /** Role -> dashboard. The most powerful role wins; a user without a recognised role gets the reception view. */
    public static function kindFor(User $user): string
    {
        $roles = $user->loadMissing('roles')->roles->pluck('name')->all();
        $has = fn (string ...$names) => array_intersect($names, $roles) !== [];

        return match (true) {
            $has('owner', 'super_admin', 'head_office_admin') => 'owner',
            $has('branch_manager', 'viewer') => 'manager',
            $has('accountant') => 'accountant',
            $has('teacher') && ! $has('receptionist', 'certificate_officer') => 'teacher',
            default => 'reception',
        };
    }

    /** Branch table (has company_id and branch_id), e.g. `q('invoices as i')`. */
    public function q(string $table): Builder
    {
        return DB::table($table)->forCompany($this->companyId)->forBranch($this->branchId);
    }

    /** Company-level table (no branch_id), e.g. `c('programs as p')`. */
    public function c(string $table): Builder
    {
        return DB::table($table)->forCompany($this->companyId);
    }

    /** Branch table across ALL branches the user may see (head office views): confined to the accessible ids, never to "any branch". */
    public function across(string $table): Builder
    {
        $q = DB::table($table)->forCompany($this->companyId);
        $alias = preg_split('/\s+as\s+/i', $table)[1] ?? $table;

        return $this->branchIds === [] ? $q->whereRaw('1 = 0') : $q->whereIn($alias.'.branch_id', $this->branchIds);
    }

    /**
     * Sub-query for the mobile number of student $st: contacts are shown only of students who are in one of the branches on screen now.
     *
     * @return array{0: string, 1: list<string>} SQL and its bindings
     */
    public function phoneOf(string $st): array
    {
        $ids = $this->branchId !== null ? [$this->branchId] : $this->branchIds;
        $in = $ids === [] ? 'null' : implode(', ', array_fill(0, count($ids), '?'));

        return ["(select cp.value from contact_points cp where cp.company_id = $st.company_id and cp.student_id = $st.id and $st.branch_id in ($in)
            and cp.kind = 'mobile' and cp.is_active order by cp.is_primary desc, cp.created_at limit 1)", $ids];
    }

    public function cacheKey(string $suffix = ''): string
    {
        $personal = in_array($this->kind, ['reception', 'teacher'], true) ? ':u'.$this->userId : '';

        return sprintf('dash:v1:%s:%s:%s%s:%s%s', $this->companyId, $this->branchId ?? 'all', $this->kind, $personal, $this->today->toDateString(), $suffix);
    }

    public function monthStart(): CarbonImmutable
    {
        return $this->today->startOfMonth();
    }

    public function yearStart(): CarbonImmutable
    {
        $start = $this->today->setMonth($this->fiscalStartMonth)->startOfMonth();

        return $start->greaterThan($this->today) ? $start->subYear() : $start;
    }

    /** First day of the 12-month window (11 whole months back, plus the running month). */
    public function windowStart(): CarbonImmutable
    {
        return $this->today->startOfMonth()->subMonths(11);
    }
}
